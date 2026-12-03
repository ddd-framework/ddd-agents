<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Mandates;

use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionActions;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedules;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandateListItem;
use DDD\Domain\AI\Entities\Mandates\AgentMandateListItems;
use DDD\Domain\AI\Entities\Mandates\AgentMandates;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Reflection\ReflectionClass;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * The mandates of ONE account for a settings screen: the account lists every row it holds — the standing mandates of
 * the account and the rows of its scheduled tasks' approved orders (orders, their permissions, drafts) — and revokes
 * an active one. Ended rows stay listed as evidence.
 *
 * Unlike {@see AgentMandatesService::findMandatesForAccount()} (the agent's list), this read always includes the
 * schedule-bound rows: it lists, it never authorizes (rule 3 of the approved orders concerns lookups that decide).
 *
 * THE MANDATES OF EVERY ACCOUNT. An operator's view lists the rows of all accounts
 * ({@see self::findMandatesOfEveryAccount()}), and the revoke takes `$includesMandatesOfOtherAccounts`. It is false by
 * default; the caller sets it only after its own check that the signed-in account may administer every account's
 * mandates. Nobody approves an order here: approving stays the owner's click on the draft
 * ({@see AgentScheduleApprovalsService::approveDraft()}).
 *
 * The filters and order of a list come from the default query options of {@see AgentMandates}, which the caller sets
 * from its request ({@see AgentMandates::applyQueryOptionsFromRequestDto()}: newest first unless asked otherwise); the
 * account condition is always added here and cannot be lifted by a filter. A list holds at most
 * {@see self::MAX_LISTED_MANDATES} rows (a `top` of the request does not raise it).
 */
class AgentMandateAdministrationService extends Service
{
    /** @var int The most mandates one list returns */
    public const int MAX_LISTED_MANDATES = 200;

    /** @var string The answer for a mandate that is not one of the account's */
    public const string MANDATE_NOT_FOUND_MESSAGE = 'No such mandate.';

    /**
     * The account's mandates, newest first, the schedule-bound rows included; the default query options of
     * {@see AgentMandates} narrow the list (status, scope, action class, connection, schedule …).
     *
     * @param Account $account
     * @return AgentMandates at most {@see self::MAX_LISTED_MANDATES}
     */
    public function findMandatesOfAccount(Account $account): AgentMandates
    {
        $agentMandatesService = $this->getAgentMandatesService();
        $agentMandatesService->markExpiredMandates((int)$account->id);
        $repoClass = $agentMandatesService->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder();
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("{$baseModelAlias}.accountId = :mandateListAccountId")
            ->setParameter('mandateListAccountId', (int)$account->id)
            ->setMaxResults(static::MAX_LISTED_MANDATES);
        $this->applyListQueryOptions($queryBuilder, $repoClass);
        /** @var AgentMandates $agentMandates */
        $agentMandates = $repoClass->find($queryBuilder, false);
        return $agentMandates;
    }

    /**
     * The mandates of every account, newest first: the operator's view. Read with the read rights lifted — the caller
     * has checked that the signed-in account may see every account's mandates.
     *
     * @return AgentMandates at most {@see self::MAX_LISTED_MANDATES}
     */
    public function findMandatesOfEveryAccount(): AgentMandates
    {
        $agentMandatesService = $this->getAgentMandatesService();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentMandatesService->markExpiredMandates();
            $repoClass = $agentMandatesService->getEntitySetRepoClassInstance();
            $queryBuilder = $repoClass::createQueryBuilder();
            $queryBuilder->setMaxResults(static::MAX_LISTED_MANDATES);
            $this->applyListQueryOptions($queryBuilder, $repoClass);
            /** @var AgentMandates $agentMandates */
            $agentMandates = $repoClass->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentMandates;
    }

    /**
     * One mandate of the account; another account's only with `$includesMandatesOfOtherAccounts`.
     *
     * @param Account $account the signed-in account
     * @param int $mandateId
     * @param bool $includesMandatesOfOtherAccounts
     * @return AgentMandate
     * @throws NotFoundException for an unknown mandate and another account's without the right to see it
     */
    public function findMandateOfAccount(Account $account, int $mandateId, bool $includesMandatesOfOtherAccounts = false): AgentMandate
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentMandate = $this->getAgentMandatesService()->find($mandateId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if (!$agentMandate instanceof AgentMandate) {
            throw new NotFoundException(static::MANDATE_NOT_FOUND_MESSAGE);
        }
        if ((int)($agentMandate->accountId ?? 0) !== (int)$account->id && !$includesMandatesOfOtherAccounts) {
            throw new NotFoundException(static::MANDATE_NOT_FOUND_MESSAGE);
        }
        return $agentMandate;
    }

    /**
     * Revokes an ACTIVE mandate. A revoked ORDER of a scheduled task revokes its permissions with it and the task waits
     * for a new approval (with a draft of the same permissions as the way back); a revoked permission only narrows the
     * order ({@see AgentMandatesService::revokeMandate()}).
     *
     * @param Account $account the signed-in account
     * @param int $mandateId
     * @param bool $includesMandatesOfOtherAccounts
     * @return AgentMandate the revoked row
     * @throws BadRequestException for a row that is not ACTIVE (a draft, an ended row)
     * @throws NotFoundException
     */
    public function revokeMandate(Account $account, int $mandateId, bool $includesMandatesOfOtherAccounts = false): AgentMandate
    {
        $agentMandate = $this->findMandateOfAccount($account, $mandateId, $includesMandatesOfOtherAccounts);
        if ($agentMandate->status !== AgentMandate::STATUS_ACTIVE) {
            throw new BadRequestException(
                'Mandate ' . $mandateId . ' is ' . strtolower((string)$agentMandate->status) . ': only an active mandate can be revoked.'
            );
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            return $this->getAgentMandatesService()->revokeMandate($agentMandate);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The list items of mandates: each with its scheduled task and connection (read in one query each, the rights
     * lifted — the rows were read under the caller's scope) and the newest covered connection step.
     *
     * @param AgentMandates $agentMandates
     * @return AgentMandateListItems
     */
    public function buildListItems(AgentMandates $agentMandates): AgentMandateListItems
    {
        $scheduleIds = [];
        $agentConnectionIds = [];
        foreach ($agentMandates->getElements() as $agentMandate) {
            if (($agentMandate->scheduleId ?? null) !== null) {
                $scheduleIds[(int)$agentMandate->scheduleId] = (int)$agentMandate->scheduleId;
            }
            if (($agentMandate->agentConnectionId ?? null) !== null) {
                $agentConnectionIds[(int)$agentMandate->agentConnectionId] = (int)$agentMandate->agentConnectionId;
            }
        }
        $schedulesById = [];
        foreach ($this->findSchedulesByIds(array_values($scheduleIds))->getElements() as $schedule) {
            $schedulesById[(int)$schedule->id] = $schedule;
        }
        $agentConnectionsById = [];
        foreach ($this->findConnectionsByIds(array_values($agentConnectionIds))->getElements() as $agentConnection) {
            $agentConnectionsById[(int)$agentConnection->id] = $agentConnection;
        }
        $agentMandateListItems = new AgentMandateListItems();
        foreach ($agentMandates->getElements() as $agentMandate) {
            // add() takes its elements by reference: a call result passed straight in is a notice
            $agentMandateListItem = AgentMandateListItem::forMandate(
                $agentMandate,
                $schedulesById[(int)($agentMandate->scheduleId ?? 0)] ?? null,
                $agentConnectionsById[(int)($agentMandate->agentConnectionId ?? 0)] ?? null
            );
            $agentMandateListItems->add($agentMandateListItem);
        }
        $this->applyLastUsesOfConnectionSteps($agentMandateListItems);
        return $agentMandateListItems;
    }

    /**
     * The newest connection step each listed mandate covered ({@see \DDD\Domain\AI\Entities\Connections\AgentConnectionAction::$agentMandateId},
     * outcome DONE), in one grouped read. An application whose own action classes record their use elsewhere adds
     * those uses in its controller ({@see \DDD\Presentation\Api\Admin\Mandates\AdminAgentMandatesTrait::applyLastUsesOfAgentMandates()}).
     *
     * @param AgentMandateListItems $agentMandateListItems
     * @return void
     */
    public function applyLastUsesOfConnectionSteps(AgentMandateListItems $agentMandateListItems): void
    {
        $mandateIds = $agentMandateListItems->getMandateIds();
        if ($mandateIds === []) {
            return;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionActions::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->select("{$alias}.agentMandateId AS mandateId, MAX({$alias}.created) AS lastUsedAt")
                ->andWhere("{$alias}.agentMandateId IN (:mandateIds)")->setParameter('mandateIds', $mandateIds)
                ->andWhere("{$alias}.outcome = :done")->setParameter('done', AgentConnectionAction::OUTCOME_DONE)
                ->groupBy("{$alias}.agentMandateId");
            $lastUseRows = $queryBuilder->getQuery()->getArrayResult();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        foreach ($lastUseRows as $lastUseRow) {
            $agentMandateListItem = $agentMandateListItems->findItemOfMandateId((int)$lastUseRow['mandateId']);
            $lastUsedAt = $lastUseRow['lastUsedAt'] ?? null;
            if ($agentMandateListItem === null || $lastUsedAt === null) {
                continue;
            }
            $agentMandateListItem->lastUsedAt = $lastUsedAt instanceof \DateTimeInterface
                ? DateTime::fromTimestamp($lastUsedAt->getTimestamp())
                : DateTime::fromString((string)$lastUsedAt);
        }
    }

    /**
     * The filters and the order of the list's query options ({@see AgentMandates::getDefaultQueryOptions()}), applied
     * here when the set the repo reads does not apply them itself (an application's same-path set without
     * `QueryOptionsTrait`, whose other reads stay unpaged). Neither select nor page: the list is complete rows, at most
     * {@see self::MAX_LISTED_MANDATES}.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param DBEntitySet $repoClass
     * @return void
     */
    protected function applyListQueryOptions(DoctrineQueryBuilder $queryBuilder, DBEntitySet $repoClass): void
    {
        $entitySetClass = (string)$repoClass::BASE_ENTITY_SET_CLASS;
        if ($entitySetClass !== '' && ReflectionClass::instance($entitySetClass)->hasTrait(QueryOptionsTrait::class)) {
            return;
        }
        $queryOptions = AgentMandates::getDefaultQueryOptions();
        if ($filters = $queryOptions->getFilters()) {
            $filters->applyFiltersToDoctrineQueryBuilder(queryBuilder: $queryBuilder);
        }
        if ($orderBy = $queryOptions->getOrderBy()) {
            $orderBy->applyOrderByToDoctrineQueryBuilder(queryBuilder: $queryBuilder, baseModelClass: $repoClass::getBaseModel());
        }
    }

    /**
     * @param int[] $scheduleIds
     * @return AIConversationSchedules
     */
    protected function findSchedulesByIds(array $scheduleIds): AIConversationSchedules
    {
        if ($scheduleIds === []) {
            return AIConversationSchedules::newInstance();
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repoClass = AIConversationSchedules::getRepoClassInstance();
            $queryBuilder = $repoClass::createQueryBuilder();
            $baseModelAlias = $repoClass::getBaseModelAlias();
            $queryBuilder->andWhere("{$baseModelAlias}.id IN (:scheduleIds)")->setParameter('scheduleIds', $scheduleIds);
            /** @var AIConversationSchedules $schedules */
            $schedules = $repoClass->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $schedules;
    }

    /**
     * @param int[] $agentConnectionIds
     * @return AgentConnections
     */
    protected function findConnectionsByIds(array $agentConnectionIds): AgentConnections
    {
        if ($agentConnectionIds === []) {
            return AgentConnections::newInstance();
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repoClass = AgentConnections::getRepoClassInstance();
            $queryBuilder = $repoClass::createQueryBuilder();
            $baseModelAlias = $repoClass::getBaseModelAlias();
            $queryBuilder->andWhere("{$baseModelAlias}.id IN (:agentConnectionIds)")->setParameter('agentConnectionIds', $agentConnectionIds);
            /** @var AgentConnections $agentConnections */
            $agentConnections = $repoClass->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentConnections;
    }

    protected function getAgentMandatesService(): AgentMandatesService
    {
        /** @var AgentMandatesService $agentMandatesService */
        $agentMandatesService = DDDService::instance()->getService(AgentMandatesService::class);
        return $agentMandatesService;
    }
}
