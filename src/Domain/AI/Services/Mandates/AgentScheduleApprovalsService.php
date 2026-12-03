<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Mandates;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Purposes\ScheduleRunPurpose;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleTransition;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandates;
use DDD\Domain\AI\Entities\Mandates\Constraints\AgentMandateConstraints;
use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderApprovalOutcome;
use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderDraft;
use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderDraftPermission;
use DDD\Domain\AI\Repo\DB\Mandates\DBAgentMandateModel;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Domain\AI\Services\Conversations\Purposes\AIConversationPurposesService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * Approved orders of schedules: the draft a schedule waits with, its approval by the owner, the end of an order on a
 * change or a revoke, and the reads the gate of a run needs.
 *
 * An ORDER is one {@see AgentMandate} of class {@see AgentMandate::ACTION_SCHEDULED_ORDER} on the schedule
 * ({@see AgentMandate::SCOPE_SCHEDULE}) plus its PERMISSION rows (typed {@see AgentMandateConstraints}, each with
 * {@see AgentMandate::$orderMandateId}). A draft is the same rows in {@see AgentMandate::STATUS_PROPOSED}; its
 * {@see AgentMandate::$draftHash} binds the schedule's hashed fields and the proposed rows. One approval = the draft's
 * rows turn ACTIVE together, the previous order's rows SUPERSEDED together, the schedule ACTIVE — a compare-and-set on
 * the draft hash, by the schedule's owner only. Nothing here is decided by a model: the agent writes drafts, never
 * approvals.
 *
 * Every read and write lifts the entity rights: the callers decided the scope (the owner's route checks the session
 * account against the schedule's owner; the fire path runs in the cron context).
 */
class AgentScheduleApprovalsService extends Service
{
    /** @var string The heading of the seed section that names what the run may do ({@see buildRunSeedSection()}). */
    public const string RUN_SEED_SECTION_HEADING = 'This run may, without asking anyone:';

    /** @var string The closing line of the seed section. */
    public const string RUN_SEED_SECTION_CLOSING = 'Everything else waits for a person: a step outside these permissions (another recipient, another folder, another channel, a deletion) becomes an approval request and is not done in this run.';

    // ---- reads ----

    /** The schedule's order in force (ACTIVE order row), newest first; null = none. */
    public function findActiveOrderOfSchedule(int $scheduleId): ?AgentMandate
    {
        return $this->findOrderRowOfSchedule($scheduleId, AgentMandate::STATUS_ACTIVE);
    }

    /** The draft waiting for the owner (PROPOSED order row); null = none. */
    public function findProposedOrderOfSchedule(int $scheduleId): ?AgentMandate
    {
        return $this->findOrderRowOfSchedule($scheduleId, AgentMandate::STATUS_PROPOSED);
    }

    /** The ACTIVE permission rows of an order. */
    public function findActivePermissionRowsOfOrder(int $orderMandateId): AgentMandates
    {
        return $this->findPermissionRowsOfOrder($orderMandateId, AgentMandate::STATUS_ACTIVE);
    }

    /**
     * The permission rows of an order in one status.
     *
     * @param int $orderMandateId
     * @param string $status
     * @return AgentMandates
     */
    public function findPermissionRowsOfOrder(int $orderMandateId, string $status): AgentMandates
    {
        $agentMandatesService = $this->getAgentMandatesService();
        $repoClass = $agentMandatesService->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder();
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("{$baseModelAlias}.orderMandateId = :orderMandateId")
            ->andWhere("{$baseModelAlias}.scopeType = :scheduleScopeType")
            ->andWhere("{$baseModelAlias}.status = :status")
            ->setParameter('orderMandateId', $orderMandateId)
            ->setParameter('scheduleScopeType', AgentMandate::SCOPE_SCHEDULE)
            ->setParameter('status', $status)
            ->addOrderBy("{$baseModelAlias}.id", 'ASC');
        return $this->readWithoutEntityRights($repoClass, $queryBuilder);
    }

    /**
     * Whether the schedule ever had an approved order (a row that left PROPOSED): such a schedule is archived on a
     * delete, never removed — the approval is evidence.
     */
    public function hasApprovalEvidence(int $scheduleId): bool
    {
        return (int)EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM `' . DBAgentMandateModel::getTableName() . '`'
            . ' WHERE `scheduleId` = :scheduleId AND `scopeType` = :scheduleScopeType AND `status` <> :proposed',
            ['scheduleId' => $scheduleId, 'scheduleScopeType' => AgentMandate::SCOPE_SCHEDULE, 'proposed' => AgentMandate::STATUS_PROPOSED]
        ) > 0;
    }

    // ---- hashes ----

    /**
     * The draft hash: sha256 over the schedule's hashed fields ({@see AIConversationSchedule::buildOrderContentFields()})
     * and the proposed permissions (class + canonical constraints, sorted). What the owner saw is what is approved.
     *
     * @param AIConversationSchedule $schedule
     * @param AgentMandateConstraints[] $proposedConstraints
     * @return string
     */
    public function computeDraftHash(AIConversationSchedule $schedule, array $proposedConstraints): string
    {
        $canonicalPermissions = [];
        foreach ($proposedConstraints as $agentMandateConstraints) {
            $canonicalPermissions[] = json_encode(
                ['actionClass' => $agentMandateConstraints::ACTION_CLASS, 'constraints' => $agentMandateConstraints->toCanonicalArray()],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );
        }
        sort($canonicalPermissions);
        return hash('sha256', (string)json_encode(
            ['schedule' => $schedule->buildOrderContentFields(), 'permissions' => $canonicalPermissions],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        ));
    }

    // ---- drafts ----

    /**
     * Writes the draft of a schedule's order: replaces a waiting draft, never touches the order in force. The order
     * row and one PROPOSED row per constraint; the order row carries the draft hash.
     *
     * @param AIConversationSchedule $schedule a stored schedule
     * @param AgentMandateConstraints[] $proposedConstraints
     * @param AgentToolCallProvenance|null $callProvenance the tool call that proposed it (its conversation is stored)
     * @return AgentMandate the PROPOSED order row
     * @throws BadRequestException when a constraint names no action class
     */
    public function writeDraft(AIConversationSchedule $schedule, array $proposedConstraints, ?AgentToolCallProvenance $callProvenance = null): AgentMandate
    {
        foreach ($proposedConstraints as $agentMandateConstraints) {
            if (!$agentMandateConstraints instanceof AgentMandateConstraints || $agentMandateConstraints::ACTION_CLASS === null) {
                throw new BadRequestException('A permission of a scheduled task needs typed bounds (folder, recipients or channels).');
            }
        }
        $this->deleteProposedRowsOfSchedule((int)$schedule->id);
        $draftHash = $this->computeDraftHash($schedule, $proposedConstraints);
        $orderRow = $this->buildScheduleRow($schedule, AgentMandate::ACTION_SCHEDULED_ORDER, $callProvenance);
        $orderRow->draftHash = $draftHash;
        $orderRow = $this->persistRow($orderRow);
        foreach ($proposedConstraints as $agentMandateConstraints) {
            $permissionRow = $this->buildScheduleRow($schedule, (string)$agentMandateConstraints::ACTION_CLASS, $callProvenance);
            $permissionRow->orderMandateId = (int)$orderRow->id;
            $permissionRow->constraints = $agentMandateConstraints;
            $permissionRow->agentConnectionId = $agentMandateConstraints->getAgentConnectionId();
            $this->persistRow($permissionRow);
        }
        return $orderRow;
    }

    /**
     * The constraints a new draft carries over: those of the waiting draft, else those of the order in force (a
     * change of the task keeps the permissions the owner approved and asks again), else none.
     *
     * @param int $scheduleId
     * @return AgentMandateConstraints[]
     */
    public function findConstraintsToCarryOver(int $scheduleId): array
    {
        $sourceOrder = $this->findProposedOrderOfSchedule($scheduleId) ?? $this->findActiveOrderOfSchedule($scheduleId);
        if ($sourceOrder === null) {
            return [];
        }
        return $this->collectConstraints($this->findPermissionRowsOfOrder((int)$sourceOrder->id, (string)$sourceOrder->status));
    }

    // ---- approval ----

    /**
     * THE approval of a schedule's order, by its owner: a compare-and-set on the draft hash the approval screen showed.
     * Refused (with the current draft) when no draft waits, the draft changed since it was shown, or the schedule may
     * not be approved now (final, a one-time moment passed). On success the draft's rows are ACTIVE, the previous
     * order's rows SUPERSEDED, the schedule managed and ACTIVE (a PAUSED one stays PAUSED).
     *
     * @param int $scheduleId
     * @param string $draftHash the hash the owner's screen carries
     * @param Account $signedInAccount the account of the session — never an impersonated owner
     * @return ScheduleOrderApprovalOutcome
     * @throws ForbiddenException when the signed-in account is not the schedule's owner
     * @throws NotFoundException when the schedule does not exist
     */
    public function approveDraft(int $scheduleId, string $draftHash, Account $signedInAccount): ScheduleOrderApprovalOutcome
    {
        $schedule = $this->findScheduleWithoutEntityRights($scheduleId);
        if (!isset($signedInAccount->id) || (int)$signedInAccount->id !== (int)($schedule->accountId ?? 0)) {
            throw new ForbiddenException('Only the owner of the scheduled task approves its order.');
        }
        return $this->approveDraftOfSchedule($schedule, $draftHash, AgentMandate::GRANT_SOURCE_OWNER_CLICK, (int)$signedInAccount->id);
    }

    /**
     * The draft of the order of a LEGACY schedule (approved before the orders, `requiresApprovedOrder` false), for its
     * owner to approve in a screen. The permissions: those of a waiting draft, else the ones its run purpose proposes
     * ({@see ScheduleRunPurpose::proposeOrderConstraints()}). The schedule keeps running as before until the approval,
     * which makes it managed for good (rule 5). A managed schedule has its draft already: refused.
     *
     * @param AIConversationSchedule $schedule a stored schedule
     * @return ScheduleOrderDraft the draft as the approval shows it (with its hash)
     * @throws BadRequestException when the schedule is managed already or final
     */
    public function draftOrderOfLegacySchedule(AIConversationSchedule $schedule): ScheduleOrderDraft
    {
        if (!isset($schedule->id) || $schedule->isManagedByApprovedOrder()) {
            throw new BadRequestException('Task ' . ($schedule->id ?? '?') . ' runs under an approved order already: its draft is shown with the task.');
        }
        if (!in_array($schedule->status, AIConversationScheduleTransition::LIVE_STATUSES, true)) {
            throw new BadRequestException('Task ' . $schedule->id . ' is ' . $schedule->status . ': only a live task can be approved.');
        }
        $proposedOrder = $this->findProposedOrderOfSchedule((int)$schedule->id);
        $constraints = $proposedOrder !== null
            ? $this->collectConstraints($this->findPermissionRowsOfOrder((int)$proposedOrder->id, AgentMandate::STATUS_PROPOSED))
            : $this->findConstraintsProposedByRunPurpose($schedule);
        // written anew either way: the draft hash covers the stored fields as they are now
        $this->writeDraft($schedule, $constraints);
        return $this->buildDraftView($schedule);
    }

    /**
     * The permissions the schedule's run purpose proposes ({@see ScheduleRunPurpose::proposeOrderConstraints()}); none
     * for a purpose that is no schedule run purpose.
     *
     * @param AIConversationSchedule $schedule
     * @return AgentMandateConstraints[]
     */
    public function findConstraintsProposedByRunPurpose(AIConversationSchedule $schedule): array
    {
        /** @var AIConversationPurposesService $aIConversationPurposesService */
        $aIConversationPurposesService = DDDService::instance()->getService(AIConversationPurposesService::class);
        // the stored purpose: a proposal names what the task's runs are meant to do, whatever a run falls back to
        $runPurpose = $aIConversationPurposesService->getPurposeByName($schedule->getRunPurposeName());
        if (!$runPurpose instanceof ScheduleRunPurpose) {
            return [];
        }
        return array_values(array_filter(
            $runPurpose->proposeOrderConstraints($schedule),
            static fn(mixed $constraints): bool => $constraints instanceof AgentMandateConstraints && $constraints::ACTION_CLASS !== null
        ));
    }

    /**
     * The approval of a console installer (`--approvedByAccountId`, the owner's go given outside the screen): writes
     * the draft with `$constraints` and approves it at once as {@see AgentMandate::GRANT_SOURCE_CONSOLE_INSTALL}.
     *
     * @param AIConversationSchedule $schedule a stored schedule
     * @param int $approvedByAccountId the account whose go the installer records
     * @param AgentMandateConstraints[] $constraints
     * @return ScheduleOrderApprovalOutcome
     */
    public function grantOrderByConsole(AIConversationSchedule $schedule, int $approvedByAccountId, array $constraints = []): ScheduleOrderApprovalOutcome
    {
        if ($approvedByAccountId <= 0) {
            throw new BadRequestException('A console install of a scheduled task needs --approvedByAccountId (the account that gave the go).');
        }
        $orderRow = $this->writeDraft($schedule, $constraints);
        return $this->approveDraftOfSchedule($schedule, (string)$orderRow->draftHash, AgentMandate::GRANT_SOURCE_CONSOLE_INSTALL, $approvedByAccountId);
    }

    /**
     * The approval itself, after the caller checked who approves.
     */
    protected function approveDraftOfSchedule(AIConversationSchedule $schedule, string $draftHash, string $grantSource, int $grantedByAccountId): ScheduleOrderApprovalOutcome
    {
        $now = new DateTime();
        $proposedOrder = $this->findProposedOrderOfSchedule((int)$schedule->id);
        if ($proposedOrder === null) {
            return ScheduleOrderApprovalOutcome::refused(
                ScheduleOrderApprovalOutcome::REFUSAL_NO_DRAFT,
                'No draft of this task waits for an approval.',
                $this->buildDraftView($schedule)
            );
        }
        $proposedPermissionRows = $this->findPermissionRowsOfOrder((int)$proposedOrder->id, AgentMandate::STATUS_PROPOSED);
        $currentDraftHash = $this->computeDraftHash($schedule, $this->collectConstraints($proposedPermissionRows));
        if ($draftHash === '' || $draftHash !== ($proposedOrder->draftHash ?? null) || $draftHash !== $currentDraftHash) {
            return ScheduleOrderApprovalOutcome::refused(
                ScheduleOrderApprovalOutcome::REFUSAL_DRAFT_CHANGED,
                'The task changed since it was shown. Check the current version and approve that one.',
                $this->buildDraftView($schedule)
            );
        }
        $approveTransition = $schedule->buildTransitionTo(AIConversationScheduleTransition::OPERATION_APPROVE, $now);
        if (!$approveTransition->isAllowed) {
            return ScheduleOrderApprovalOutcome::refused(
                ScheduleOrderApprovalOutcome::REFUSAL_STATUS,
                'Task ' . $schedule->id . ' cannot be approved in status ' . $schedule->status
                . ($approveTransition->refusalReason !== null ? ' (' . strtolower(str_replace('_', ' ', $approveTransition->refusalReason)) . ')' : '') . '.',
                $this->buildDraftView($schedule)
            );
        }
        $previousOrder = $this->findActiveOrderOfSchedule((int)$schedule->id);
        if (!$this->commitApproval($schedule, $proposedOrder, $previousOrder, $draftHash, $grantSource, $grantedByAccountId, $approveTransition, $now)) {
            // another approval or a new draft won the race
            return ScheduleOrderApprovalOutcome::refused(
                ScheduleOrderApprovalOutcome::REFUSAL_DRAFT_CHANGED,
                'The task changed since it was shown. Check the current version and approve that one.',
                $this->buildDraftView($schedule)
            );
        }
        return ScheduleOrderApprovalOutcome::approvedWith((int)$proposedOrder->id, $this->buildDraftView($schedule));
    }

    /**
     * The writes of an approval in one transaction: the compare-and-set of the order row on its draft hash (false when
     * another approval or a new draft won the race; nothing is written then), its permission rows ACTIVE, the previous
     * order SUPERSEDED, the schedule managed and armed, the approved content hash on the order row.
     */
    protected function commitApproval(
        AIConversationSchedule $schedule,
        AgentMandate $proposedOrder,
        ?AgentMandate $previousOrder,
        string $draftHash,
        string $grantSource,
        int $grantedByAccountId,
        AIConversationScheduleTransition $approveTransition,
        DateTime $now
    ): bool {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $connection->beginTransaction();
        try {
            $activatedRows = (int)$connection->executeStatement(
                'UPDATE `' . DBAgentMandateModel::getTableName() . '`'
                . ' SET `status` = :active, `grantSource` = :grantSource, `grantedByAccountId` = :grantedBy, `validFrom` = :now'
                . ' WHERE `id` = :orderId AND `status` = :proposed AND `draftHash` = :draftHash',
                [
                    'active' => AgentMandate::STATUS_ACTIVE,
                    'grantSource' => $grantSource,
                    'grantedBy' => $grantedByAccountId,
                    'now' => $now->format('Y-m-d H:i:s'),
                    'orderId' => (int)$proposedOrder->id,
                    'proposed' => AgentMandate::STATUS_PROPOSED,
                    'draftHash' => $draftHash,
                ]
            );
            if ($activatedRows !== 1) {
                $connection->rollBack();
                return false;
            }
            $connection->executeStatement(
                'UPDATE `' . DBAgentMandateModel::getTableName() . '`'
                . ' SET `status` = :active, `grantSource` = :grantSource, `grantedByAccountId` = :grantedBy, `validFrom` = :now'
                . ' WHERE `orderMandateId` = :orderId AND `status` = :proposed',
                [
                    'active' => AgentMandate::STATUS_ACTIVE,
                    'grantSource' => $grantSource,
                    'grantedBy' => $grantedByAccountId,
                    'now' => $now->format('Y-m-d H:i:s'),
                    'orderId' => (int)$proposedOrder->id,
                    'proposed' => AgentMandate::STATUS_PROPOSED,
                ]
            );
            if ($previousOrder !== null) {
                $this->endOrderRows((int)$previousOrder->id, AgentMandate::STATUS_SUPERSEDED, (int)$proposedOrder->id);
            }
            $this->applyApprovalToSchedule($schedule, $approveTransition, $now);
            $connection->executeStatement(
                'UPDATE `' . DBAgentMandateModel::getTableName() . '` SET `approvedContentHash` = :contentHash, `customerApprovalExcerpt` = :task WHERE `id` = :orderId',
                ['contentHash' => $schedule->computeOrderContentHash(), 'task' => trim((string)($schedule->task ?? '')), 'orderId' => (int)$proposedOrder->id]
            );
            $connection->commit();
        } catch (\Throwable $approvalError) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $approvalError;
        }
        return true;
    }

    /**
     * The schedule side of an approval: managed for good, a task that starts on approval gets its moment now, the
     * status of the APPROVE rule (PENDING_APPROVAL → ACTIVE, armed from now).
     */
    protected function applyApprovalToSchedule(AIConversationSchedule $schedule, AIConversationScheduleTransition $approveTransition, DateTime $now): void
    {
        $writtenColumnNames = ['requiresApprovedOrder'];
        $schedule->requiresApprovedOrder = true;
        if (isset($schedule->runSettings) && $schedule->runSettings->startsOnApproval === true) {
            $schedule->runSettings->startsOnApproval = null;
            $schedule->oneTimeAt = clone $now;
            $writtenColumnNames[] = 'runSettings';
            $writtenColumnNames[] = 'oneTimeAt';
        }
        if ($approveTransition->targetStatus !== null) {
            $schedule->status = $approveTransition->targetStatus;
            $writtenColumnNames[] = 'status';
        }
        if ($approveTransition->reArmsFireAnchor || in_array('oneTimeAt', $writtenColumnNames, true)) {
            $schedule->nextRunAt = $schedule->computeNextRunAt($now);
            $writtenColumnNames[] = 'nextRunAt';
        }
        $schedule->updatePartialIgnoringRights(...$writtenColumnNames);
    }

    // ---- the end of an order ----

    /**
     * Rule 4 of the approved orders, called after every persisted edit of a schedule: when the stored fields no longer
     * hash to the order in force, the order ends (SUPERSEDED), its permissions are proposed again with the new fields
     * and the schedule waits for the owner (PENDING_APPROVAL; a PAUSED one stays PAUSED). A waiting draft is rewritten
     * with the new fields (an approval screen of the old draft then fails its hash). Nothing changes for a legacy
     * schedule or an edit of a field outside the hash (title, limits).
     */
    public function onScheduleEdited(AIConversationSchedule $schedule): void
    {
        if (!isset($schedule->id) || !$schedule->isManagedByApprovedOrder()) {
            return;
        }
        $activeOrder = $this->findActiveOrderOfSchedule((int)$schedule->id);
        $proposedOrder = $this->findProposedOrderOfSchedule((int)$schedule->id);
        $constraintsToCarryOver = $this->findConstraintsToCarryOver((int)$schedule->id);
        if ($activeOrder !== null && $schedule->computeOrderContentHash() === ($activeOrder->approvedContentHash ?? null)) {
            return;
        }
        if ($activeOrder === null && $proposedOrder !== null
            && $this->computeDraftHash($schedule, $constraintsToCarryOver) === ($proposedOrder->draftHash ?? null)
        ) {
            return;
        }
        if ($activeOrder !== null) {
            $this->endOrderRows((int)$activeOrder->id, AgentMandate::STATUS_SUPERSEDED, null);
        }
        $this->writeDraft($schedule, $constraintsToCarryOver);
        $this->requireApprovalOfSchedule($schedule);
    }

    /**
     * New permissions for a schedule (the task tool's `permissions` on an update): a draft with them. A managed schedule's
     * order in force ends at once (SUPERSEDED) and the schedule waits for the approval; a legacy schedule keeps running
     * as before until its owner approves the draft (which makes it managed).
     *
     * @param AIConversationSchedule $schedule
     * @param AgentMandateConstraints[] $constraints
     */
    public function proposeNewPermissions(AIConversationSchedule $schedule, array $constraints): AgentMandate
    {
        if ($schedule->isManagedByApprovedOrder()) {
            $activeOrder = $this->findActiveOrderOfSchedule((int)$schedule->id);
            if ($activeOrder !== null) {
                $this->endOrderRows((int)$activeOrder->id, AgentMandate::STATUS_SUPERSEDED, null);
            }
        }
        $orderRow = $this->writeDraft($schedule, $constraints);
        if ($schedule->isManagedByApprovedOrder()) {
            $this->requireApprovalOfSchedule($schedule);
        }
        return $orderRow;
    }

    /**
     * A revoked order (the owner, the admin; only an ACTIVE order is revoked, {@see AgentMandatesService::revokeMandate()}):
     * its permission rows are revoked with it, the schedule waits for an approval (PENDING_APPROVAL; PAUSED stays
     * PAUSED) and a draft with the same permissions is the way back. The schedule is touched only when the revoked
     * order was its order in force: another ACTIVE order of the schedule (a newer approval) keeps it running.
     */
    public function endOrderAfterRevoke(AgentMandate $revokedOrderRow): void
    {
        if (!$revokedOrderRow->isOrderRow() || ($revokedOrderRow->scheduleId ?? null) === null) {
            return;
        }
        $constraintsOfTheOrder = $this->collectConstraints($this->findActivePermissionRowsOfOrder((int)$revokedOrderRow->id));
        $this->endOrderRows((int)$revokedOrderRow->id, AgentMandate::STATUS_REVOKED, null);
        $schedule = $this->findScheduleOrNullWithoutEntityRights((int)$revokedOrderRow->scheduleId);
        if ($schedule === null || $this->findActiveOrderOfSchedule((int)$schedule->id) !== null) {
            return;
        }
        if ($this->findProposedOrderOfSchedule((int)$schedule->id) === null) {
            $this->writeDraft($schedule, $constraintsOfTheOrder);
        }
        $this->requireApprovalOfSchedule($schedule);
    }

    /**
     * A schedule reached a final status (archived, cancelled, expired, done): its order in force ends (EXPIRED, with its
     * permission rows) and a waiting draft is removed — a closed schedule is never approved again, and a run still in
     * progress is not covered from its next step on ({@see AgentMandatesService::decideScheduleStep()}). Called by the
     * schedules service on every final transition; a live status changes nothing here, nor does a legacy schedule
     * (no order; a waiting draft of it is never approved once the schedule is closed, the approval refuses a final row).
     */
    public function endOrderOfClosedSchedule(AIConversationSchedule $schedule): void
    {
        if (!isset($schedule->id) || !$schedule->isManagedByApprovedOrder()
            || in_array($schedule->status, AIConversationScheduleTransition::LIVE_STATUSES, true)
        ) {
            return;
        }
        $activeOrder = $this->findActiveOrderOfSchedule((int)$schedule->id);
        if ($activeOrder !== null) {
            $this->endOrderRows((int)$activeOrder->id, AgentMandate::STATUS_EXPIRED, null);
        }
        $this->deleteProposedRowsOfSchedule((int)$schedule->id);
    }

    /**
     * The schedule waits for an approval: ACTIVE → PENDING_APPROVAL (the REQUIRE_APPROVAL rule; PAUSED and
     * PENDING_APPROVAL keep their status, a final row stays final).
     */
    public function requireApprovalOfSchedule(AIConversationSchedule $schedule): void
    {
        $requireApprovalTransition = $schedule->buildTransitionTo(AIConversationScheduleTransition::OPERATION_REQUIRE_APPROVAL, new DateTime());
        if ($requireApprovalTransition->isAllowed && $requireApprovalTransition->targetStatus !== null) {
            $this->getSchedulesService()->transitionStatus($schedule, $requireApprovalTransition->targetStatus);
        }
    }

    /**
     * Ends the ACTIVE rows of an order (the order row and its permission rows) in one statement.
     */
    protected function endOrderRows(int $orderMandateId, string $endStatus, ?int $supersededByMandateId): void
    {
        $now = (new DateTime())->format('Y-m-d H:i:s');
        EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAgentMandateModel::getTableName() . '`'
            . ' SET `status` = :endStatus, `supersededByMandateId` = :supersededBy, `revokedAt` = :revokedAt'
            . ' WHERE (`id` = :orderId OR `orderMandateId` = :orderId) AND `scopeType` = :scheduleScopeType AND `status` = :active',
            [
                'endStatus' => $endStatus,
                'supersededBy' => $supersededByMandateId,
                'revokedAt' => $endStatus === AgentMandate::STATUS_REVOKED ? $now : null,
                'orderId' => $orderMandateId,
                'scheduleScopeType' => AgentMandate::SCOPE_SCHEDULE,
                'active' => AgentMandate::STATUS_ACTIVE,
            ]
        );
    }

    /** Removes the waiting draft of a schedule (its PROPOSED rows): a new draft replaces it, a hard delete removes it. */
    public function deleteProposedRowsOfSchedule(int $scheduleId): void
    {
        EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'DELETE FROM `' . DBAgentMandateModel::getTableName() . '`'
            . ' WHERE `scheduleId` = :scheduleId AND `scopeType` = :scheduleScopeType AND `status` = :proposed',
            ['scheduleId' => $scheduleId, 'scheduleScopeType' => AgentMandate::SCOPE_SCHEDULE, 'proposed' => AgentMandate::STATUS_PROPOSED]
        );
    }

    // ---- what the owner and the run read ----

    /**
     * The approval view of a schedule: its hashed fields, the waiting draft (rows and hash) and the order in force —
     * read from the stored rows only.
     */
    public function buildDraftView(AIConversationSchedule $schedule): ScheduleOrderDraft
    {
        $scheduleOrderDraft = new ScheduleOrderDraft();
        $scheduleOrderDraft->scheduleId = isset($schedule->id) ? (int)$schedule->id : null;
        $scheduleOrderDraft->scheduleStatus = $schedule->status;
        $scheduleOrderDraft->title = $schedule->title ?? null;
        $scheduleOrderDraft->task = $schedule->task ?? null;
        $scheduleOrderDraft->doneCriteria = $schedule->doneCriteria ?? null;
        $scheduleOrderDraft->cron = $schedule->schedule ?? null;
        $scheduleOrderDraft->oneTimeAt = $schedule->oneTimeAt ?? null;
        $scheduleOrderDraft->startsOnApproval = isset($schedule->runSettings) && $schedule->runSettings->startsOnApproval === true;
        $scheduleOrderDraft->timezone = $schedule->timezone ?? null;
        $scheduleOrderDraft->runPurpose = $schedule->getRunPurposeName();
        $scheduleOrderDraft->reportChannel = $schedule->reportChannel;
        $scheduleOrderDraft->ownerAccountId = isset($schedule->accountId) ? (int)$schedule->accountId : null;
        if ($scheduleOrderDraft->scheduleId === null) {
            return $scheduleOrderDraft;
        }
        $activeOrder = $this->findActiveOrderOfSchedule($scheduleOrderDraft->scheduleId);
        if ($activeOrder !== null) {
            $scheduleOrderDraft->activeOrderMandateId = (int)$activeOrder->id;
            $scheduleOrderDraft->activeOrderApprovedAt = $activeOrder->validFrom ?? null;
        }
        $proposedOrder = $this->findProposedOrderOfSchedule($scheduleOrderDraft->scheduleId);
        $shownOrder = $proposedOrder ?? $activeOrder;
        if ($shownOrder !== null) {
            foreach ($this->findPermissionRowsOfOrder((int)$shownOrder->id, (string)$shownOrder->status)->getElements() as $permissionRow) {
                $scheduleOrderDraft->permissions[] = $this->buildDraftPermission($permissionRow);
            }
        }
        if ($proposedOrder !== null) {
            $scheduleOrderDraft->draftOrderMandateId = (int)$proposedOrder->id;
            $scheduleOrderDraft->draftHash = $proposedOrder->draftHash;
            $scheduleOrderDraft->isApprovable = $schedule->buildTransitionTo(AIConversationScheduleTransition::OPERATION_APPROVE, new DateTime())->isAllowed;
        }
        return $scheduleOrderDraft;
    }

    protected function buildDraftPermission(AgentMandate $permissionRow): ScheduleOrderDraftPermission
    {
        $scheduleOrderDraftPermission = new ScheduleOrderDraftPermission();
        $scheduleOrderDraftPermission->mandateId = isset($permissionRow->id) ? (int)$permissionRow->id : null;
        $scheduleOrderDraftPermission->actionClass = $permissionRow->actionClass;
        $scheduleOrderDraftPermission->agentConnectionId = $permissionRow->agentConnectionId;
        $constraints = $permissionRow->constraints;
        $scheduleOrderDraftPermission->description = $constraints instanceof AgentMandateConstraints && $constraints->describeForOwner() !== ''
            ? $constraints->describeForOwner()
            : AgentMandate::describeActionClass((string)$permissionRow->actionClass);
        $scheduleOrderDraftPermission->containsExternalRecipients = ($constraints->containsExternalRecipients ?? false) === true;
        return $scheduleOrderDraftPermission;
    }

    /**
     * The seed section of a run of a managed schedule: what its order lets it do without asking, and that everything
     * else waits for a person. Appended to the seed at the spawn; the `Schedule.Run` purpose's send rule refers to it.
     */
    public function buildRunSeedSection(int $orderMandateId): string
    {
        $permissionLines = [];
        foreach ($this->findActivePermissionRowsOfOrder($orderMandateId)->getElements() as $permissionRow) {
            $permissionLines[] = '- ' . $this->buildDraftPermission($permissionRow)->description;
        }
        if ($permissionLines === []) {
            $permissionLines[] = '- nothing outward (no mail, no file, no post): report through the task\'s report channel only.';
        }
        return self::RUN_SEED_SECTION_HEADING . "\n" . implode("\n", $permissionLines) . "\n" . self::RUN_SEED_SECTION_CLOSING;
    }

    // ---- helpers ----

    /**
     * @param AgentMandates $permissionRows
     * @return AgentMandateConstraints[]
     */
    protected function collectConstraints(AgentMandates $permissionRows): array
    {
        $constraints = [];
        foreach ($permissionRows->getElements() as $permissionRow) {
            if ($permissionRow->constraints instanceof AgentMandateConstraints && $permissionRow->constraints::ACTION_CLASS !== null) {
                $constraints[] = $permissionRow->constraints;
            }
        }
        return $constraints;
    }

    protected function buildScheduleRow(AIConversationSchedule $schedule, string $actionClass, ?AgentToolCallProvenance $callProvenance): AgentMandate
    {
        $agentMandate = AgentMandate::newInstance();
        $agentMandate->accountId = (int)$schedule->accountId;
        $agentMandate->agentSpaceId = $schedule->agentSpaceId ?? null;
        $agentMandate->actionClass = $actionClass;
        $agentMandate->scopeType = AgentMandate::SCOPE_SCHEDULE;
        $agentMandate->scheduleId = (int)$schedule->id;
        $agentMandate->status = AgentMandate::STATUS_PROPOSED;
        $agentMandate->validFrom = new DateTime();
        $agentMandate->customerApprovalExcerpt = trim((string)($schedule->task ?? ''));
        $agentMandate->sourceConversationId = $callProvenance?->conversationId;
        $agentMandate->sourceUserMessageId = $callProvenance?->getSourceUserMessageId();
        $agentMandate->coveredToolName = $callProvenance?->toolName;
        return $agentMandate;
    }

    protected function persistRow(AgentMandate $agentMandate): AgentMandate
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            /** @var AgentMandate $persistedAgentMandate */
            $persistedAgentMandate = $agentMandate->update();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $persistedAgentMandate;
    }

    protected function findOrderRowOfSchedule(int $scheduleId, string $status): ?AgentMandate
    {
        $agentMandatesService = $this->getAgentMandatesService();
        $repoClass = $agentMandatesService->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder();
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("{$baseModelAlias}.scheduleId = :scheduleId")
            ->andWhere("{$baseModelAlias}.scopeType = :scheduleScopeType")
            ->andWhere("{$baseModelAlias}.actionClass = :orderClass")
            ->andWhere("{$baseModelAlias}.status = :status")
            ->setParameter('scheduleId', $scheduleId)
            ->setParameter('scheduleScopeType', AgentMandate::SCOPE_SCHEDULE)
            ->setParameter('orderClass', AgentMandate::ACTION_SCHEDULED_ORDER)
            ->setParameter('status', $status)
            ->addOrderBy("{$baseModelAlias}.id", 'DESC')
            ->setMaxResults(1);
        $orderRows = $this->readWithoutEntityRights($repoClass, $queryBuilder);
        $orderRow = $orderRows->first();
        return $orderRow instanceof AgentMandate ? $orderRow : null;
    }

    protected function readWithoutEntityRights(object $repoClass, object $queryBuilder): AgentMandates
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            /** @var AgentMandates $agentMandates */
            $agentMandates = $repoClass->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentMandates;
    }

    /**
     * @throws NotFoundException
     */
    public function findScheduleWithoutEntityRights(int $scheduleId): AIConversationSchedule
    {
        $schedule = $this->findScheduleOrNullWithoutEntityRights($scheduleId);
        if ($schedule === null) {
            throw new NotFoundException('Scheduled task ' . $scheduleId . ' not found.');
        }
        return $schedule;
    }

    protected function findScheduleOrNullWithoutEntityRights(int $scheduleId): ?AIConversationSchedule
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $schedule = AIConversationSchedule::getService()->find($scheduleId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $schedule instanceof AIConversationSchedule ? $schedule : null;
    }

    protected function getAgentMandatesService(): AgentMandatesService
    {
        /** @var AgentMandatesService $agentMandatesService */
        $agentMandatesService = DDDService::instance()->getService(AgentMandatesService::class);
        return $agentMandatesService;
    }

    protected function getSchedulesService(): AIConversationSchedulesService
    {
        /** @var AIConversationSchedulesService $aIConversationSchedulesService */
        $aIConversationSchedulesService = AIConversationSchedule::getService();
        return $aIConversationSchedulesService;
    }
}
