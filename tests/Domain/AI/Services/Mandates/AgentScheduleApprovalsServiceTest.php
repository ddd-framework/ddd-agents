<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Mandates;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\Constraints\ConnectionFileWriteMandateConstraints;
use DDD\Domain\AI\Entities\Mandates\Constraints\ConnectionMailSendMandateConstraints;
use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderApprovalOutcome;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes\ScheduleApprovalsServiceWithStoredRowsDouble;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The approval of a schedule's order (plan agent-approvals/01, sections 2 and 3): only the owner approves; the approval
 * is a compare-and-set on the draft hash the screen showed, so an old widget never approves a draft its owner did not
 * see; a new approval supersedes the order in force; a changed task ends the order; a revoke ends it and leaves a draft
 * as the way back; a legacy schedule is never touched by an edit.
 */
class AgentScheduleApprovalsServiceTest extends UnitTestCase
{
    protected const int SCHEDULE_ID = 501;

    protected const int OWNER_ACCOUNT_ID = 12;

    protected const int MAIL_CONNECTION_ID = 31;

    protected const int DRIVE_CONNECTION_ID = 32;

    protected ScheduleApprovalsServiceWithStoredRowsDouble $approvalsService;

    protected AIConversationSchedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->approvalsService = new ScheduleApprovalsServiceWithStoredRowsDouble();
        $this->schedule = AgentMandatesServiceScheduleStepTest::buildManagedSchedule();
        $this->schedule->status = AIConversationScheduleStatus::PENDING_APPROVAL;
        $this->approvalsService->schedulesById[self::SCHEDULE_ID] = $this->schedule;
    }

    public function testOnlyTheOwnerApproves(): void
    {
        $draftHash = (string)$this->approvalsService->writeDraft($this->schedule, static::buildConstraints())->draftHash;

        $this->expectException(ForbiddenException::class);
        try {
            $this->approvalsService->approveDraft(self::SCHEDULE_ID, $draftHash, static::buildAccount(99));
        } finally {
            self::assertNotContains('approve:', array_map(static::class . '::firstPartOfWrite', $this->approvalsService->recordedWrites));
            self::assertSame(AIConversationScheduleStatus::PENDING_APPROVAL, $this->schedule->status);
        }
    }

    public function testTheOwnerApprovesTheDraftTheScreenShowed(): void
    {
        $orderRow = $this->approvalsService->writeDraft($this->schedule, static::buildConstraints());

        $outcome = $this->approvalsService->approveDraft(self::SCHEDULE_ID, (string)$orderRow->draftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));

        self::assertTrue($outcome->approved);
        self::assertSame((int)$orderRow->id, $outcome->orderMandateId);
        self::assertSame(AIConversationScheduleStatus::ACTIVE, $this->schedule->status);
        self::assertTrue($this->schedule->requiresApprovedOrder);
        self::assertContains('approve:' . $orderRow->id . ':' . AgentMandate::GRANT_SOURCE_OWNER_CLICK . ':' . self::OWNER_ACCOUNT_ID, $this->approvalsService->recordedWrites);
        foreach ($this->approvalsService->permissionRowsByOrderId[(int)$orderRow->id] as $permissionRow) {
            self::assertSame(AgentMandate::STATUS_ACTIVE, $permissionRow->status);
        }
    }

    public function testAnOldWidgetNeverApprovesADraftItsOwnerDidNotSee(): void
    {
        $shownDraftHash = (string)$this->approvalsService->writeDraft($this->schedule, static::buildConstraints())->draftHash;
        // Rudi widens the recipients after the widget was shown: a new draft, a new hash
        $this->approvalsService->writeDraft($this->schedule, [
            ConnectionMailSendMandateConstraints::create(self::MAIL_CONNECTION_ID, ['ops@team.test', 'everyone@elsewhere.test']),
        ]);

        $outcome = $this->approvalsService->approveDraft(self::SCHEDULE_ID, $shownDraftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));

        self::assertFalse($outcome->approved);
        self::assertSame(ScheduleOrderApprovalOutcome::REFUSAL_DRAFT_CHANGED, $outcome->refusalReason);
        self::assertNotNull($outcome->draft, 'the screen gets the current draft to show');
        self::assertNotSame($shownDraftHash, $outcome->draft->draftHash);
        self::assertSame(AIConversationScheduleStatus::PENDING_APPROVAL, $this->schedule->status);
    }

    public function testAnEditOfTheTaskAfterTheDraftChangesItsHash(): void
    {
        $shownDraftHash = (string)$this->approvalsService->writeDraft($this->schedule, static::buildConstraints())->draftHash;
        $this->schedule->task = 'Report on yesterday and mail it to everyone.';

        $outcome = $this->approvalsService->approveDraft(self::SCHEDULE_ID, $shownDraftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));

        self::assertSame(ScheduleOrderApprovalOutcome::REFUSAL_DRAFT_CHANGED, $outcome->refusalReason, 'the stored row hash matches, the fields do not');
    }

    public function testALostRaceIsRefusedAsAChangedDraft(): void
    {
        $draftHash = (string)$this->approvalsService->writeDraft($this->schedule, static::buildConstraints())->draftHash;
        $this->approvalsService->fixtureCompareAndSetWins = false;

        $outcome = $this->approvalsService->approveDraft(self::SCHEDULE_ID, $draftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));

        self::assertSame(ScheduleOrderApprovalOutcome::REFUSAL_DRAFT_CHANGED, $outcome->refusalReason);
    }

    public function testWithoutADraftNothingIsApproved(): void
    {
        $outcome = $this->approvalsService->approveDraft(self::SCHEDULE_ID, str_repeat('a', 64), static::buildAccount(self::OWNER_ACCOUNT_ID));

        self::assertSame(ScheduleOrderApprovalOutcome::REFUSAL_NO_DRAFT, $outcome->refusalReason);
    }

    public function testANewApprovalSupersedesTheOrderInForce(): void
    {
        $firstOrder = $this->approvalsService->writeDraft($this->schedule, static::buildConstraints());
        $this->approvalsService->approveDraft(self::SCHEDULE_ID, (string)$firstOrder->draftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));
        $secondOrder = $this->approvalsService->proposeNewPermissions($this->schedule, static::buildConstraints());

        self::assertSame(AIConversationScheduleStatus::PENDING_APPROVAL, $this->schedule->status, 'new permissions of a managed schedule end the order at once');
        self::assertSame(AgentMandate::STATUS_SUPERSEDED, $firstOrder->status);
        $this->approvalsService->approveDraft(self::SCHEDULE_ID, (string)$secondOrder->draftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));
        self::assertSame($secondOrder, $this->approvalsService->findActiveOrderOfSchedule(self::SCHEDULE_ID));
        self::assertSame(AIConversationScheduleStatus::ACTIVE, $this->schedule->status);
    }

    public function testAChangedTaskEndsTheOrderAndAsksAgainWithTheSamePermissions(): void
    {
        $orderRow = $this->approvalsService->writeDraft($this->schedule, static::buildConstraints());
        $this->approvalsService->approveDraft(self::SCHEDULE_ID, (string)$orderRow->draftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));

        $this->schedule->title = 'Another title';
        $this->approvalsService->onScheduleEdited($this->schedule);
        self::assertSame(AIConversationScheduleStatus::ACTIVE, $this->schedule->status, 'a title is outside the hash');

        $this->schedule->task = 'Report on yesterday and mail it to everyone.';
        $this->approvalsService->onScheduleEdited($this->schedule);

        self::assertSame(AgentMandate::STATUS_SUPERSEDED, $orderRow->status);
        self::assertSame(AIConversationScheduleStatus::PENDING_APPROVAL, $this->schedule->status);
        $newDraft = $this->approvalsService->findProposedOrderOfSchedule(self::SCHEDULE_ID);
        self::assertNotNull($newDraft);
        self::assertCount(2, $this->approvalsService->permissionRowsByOrderId[(int)$newDraft->id], 'the approved permissions are proposed again');
    }

    public function testAPausedScheduleStaysPausedWhenItsOrderEnds(): void
    {
        $orderRow = $this->approvalsService->writeDraft($this->schedule, static::buildConstraints());
        $this->approvalsService->approveDraft(self::SCHEDULE_ID, (string)$orderRow->draftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));
        $this->schedule->status = AIConversationScheduleStatus::PAUSED;
        $this->schedule->task = 'Something else.';

        $this->approvalsService->onScheduleEdited($this->schedule);

        self::assertSame(AIConversationScheduleStatus::PAUSED, $this->schedule->status);
        self::assertSame(AgentMandate::STATUS_SUPERSEDED, $orderRow->status);
    }

    public function testARevokeEndsTheOrderAndLeavesADraftAsTheWayBack(): void
    {
        $orderRow = $this->approvalsService->writeDraft($this->schedule, static::buildConstraints());
        $this->approvalsService->approveDraft(self::SCHEDULE_ID, (string)$orderRow->draftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));

        $this->approvalsService->endOrderAfterRevoke($orderRow);

        self::assertSame(AgentMandate::STATUS_REVOKED, $orderRow->status);
        foreach ($this->approvalsService->permissionRowsByOrderId[(int)$orderRow->id] as $permissionRow) {
            self::assertSame(AgentMandate::STATUS_REVOKED, $permissionRow->status);
        }
        self::assertNull($this->approvalsService->findActiveOrderOfSchedule(self::SCHEDULE_ID));
        self::assertSame(AIConversationScheduleStatus::PENDING_APPROVAL, $this->schedule->status, 'a defined state: waits for the approval');
        $wayBack = $this->approvalsService->findProposedOrderOfSchedule(self::SCHEDULE_ID);
        self::assertNotNull($wayBack);
        self::assertCount(2, $this->approvalsService->permissionRowsByOrderId[(int)$wayBack->id]);
        $outcome = $this->approvalsService->approveDraft(self::SCHEDULE_ID, (string)$wayBack->draftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));
        self::assertTrue($outcome->approved, 'the owner approves the way back');
        self::assertSame(AIConversationScheduleStatus::ACTIVE, $this->schedule->status);
    }

    public function testARevokeOfAnOrderThatIsNoLongerInForceLeavesTheScheduleRunning(): void
    {
        $olderOrderRow = $this->approvalsService->writeDraft($this->schedule, static::buildConstraints());
        $this->approvalsService->approveDraft(self::SCHEDULE_ID, (string)$olderOrderRow->draftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));
        $orderInForce = clone $olderOrderRow;
        $orderInForce->id = 9500;
        $this->approvalsService->activeOrderByScheduleId[self::SCHEDULE_ID] = $orderInForce;
        $olderOrderRow->status = AgentMandate::STATUS_REVOKED;
        $this->approvalsService->recordedWrites = [];

        $this->approvalsService->endOrderAfterRevoke($olderOrderRow);

        self::assertSame(['endOrder:' . $olderOrderRow->id . ':' . AgentMandate::STATUS_REVOKED], $this->approvalsService->recordedWrites, 'its own rows end, nothing else');
        self::assertSame(AIConversationScheduleStatus::ACTIVE, $this->schedule->status, 'the order in force keeps the schedule running');
        self::assertSame($orderInForce, $this->approvalsService->findActiveOrderOfSchedule(self::SCHEDULE_ID));
        self::assertNull($this->approvalsService->findProposedOrderOfSchedule(self::SCHEDULE_ID), 'no draft beside the order in force');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideFinalStatuses(): iterable
    {
        yield 'archived' => [AIConversationScheduleStatus::ARCHIVED];
        yield 'cancelled' => [AIConversationScheduleStatus::CANCELLED];
        yield 'expired' => [AIConversationScheduleStatus::EXPIRED];
        yield 'done' => [AIConversationScheduleStatus::DONE];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideFinalStatuses')]
    public function testAClosedScheduleEndsItsOrderAndDropsItsDraft(string $finalStatus): void
    {
        $orderRow = $this->approvalsService->writeDraft($this->schedule, static::buildConstraints());
        $this->approvalsService->approveDraft(self::SCHEDULE_ID, (string)$orderRow->draftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));
        $this->approvalsService->writeDraft($this->schedule, static::buildConstraints());
        $this->schedule->status = $finalStatus;

        $this->approvalsService->endOrderOfClosedSchedule($this->schedule);

        self::assertSame(AgentMandate::STATUS_EXPIRED, $orderRow->status);
        foreach ($this->approvalsService->permissionRowsByOrderId[(int)$orderRow->id] as $permissionRow) {
            self::assertSame(AgentMandate::STATUS_EXPIRED, $permissionRow->status, 'the permissions end with the order');
        }
        self::assertNull($this->approvalsService->findActiveOrderOfSchedule(self::SCHEDULE_ID));
        self::assertNull($this->approvalsService->findProposedOrderOfSchedule(self::SCHEDULE_ID), 'a closed schedule is never approved again');
    }

    public function testALiveStatusKeepsTheOrder(): void
    {
        $orderRow = $this->approvalsService->writeDraft($this->schedule, static::buildConstraints());
        $this->approvalsService->approveDraft(self::SCHEDULE_ID, (string)$orderRow->draftHash, static::buildAccount(self::OWNER_ACCOUNT_ID));
        $this->schedule->status = AIConversationScheduleStatus::PAUSED;
        $this->approvalsService->recordedWrites = [];

        $this->approvalsService->endOrderOfClosedSchedule($this->schedule);

        self::assertSame([], $this->approvalsService->recordedWrites);
        self::assertSame(AgentMandate::STATUS_ACTIVE, $orderRow->status);
    }

    public function testALegacyScheduleIsNotTouchedByAnEdit(): void
    {
        $this->schedule->requiresApprovedOrder = false;
        $this->schedule->status = AIConversationScheduleStatus::ACTIVE;
        $this->schedule->task = 'Something else.';

        $this->approvalsService->onScheduleEdited($this->schedule);

        self::assertSame([], $this->approvalsService->recordedWrites);
        self::assertSame(AIConversationScheduleStatus::ACTIVE, $this->schedule->status);
    }

    public function testNewPermissionsOfALegacyScheduleWaitAsADraftWhileItRunsAsBefore(): void
    {
        $this->schedule->requiresApprovedOrder = false;
        $this->schedule->status = AIConversationScheduleStatus::ACTIVE;

        $this->approvalsService->proposeNewPermissions($this->schedule, static::buildConstraints());

        self::assertSame(AIConversationScheduleStatus::ACTIVE, $this->schedule->status);
        self::assertNotNull($this->approvalsService->findProposedOrderOfSchedule(self::SCHEDULE_ID));
    }

    public function testAConsoleInstallNeedsTheAccountThatGaveTheGo(): void
    {
        $this->expectException(BadRequestException::class);
        $this->approvalsService->grantOrderByConsole($this->schedule, 0);
    }

    public function testTheDraftHashCoversThePermissionsInAnyOrder(): void
    {
        $constraints = static::buildConstraints();

        self::assertSame(
            $this->approvalsService->computeDraftHash($this->schedule, $constraints),
            $this->approvalsService->computeDraftHash($this->schedule, array_reverse($constraints))
        );
        self::assertNotSame(
            $this->approvalsService->computeDraftHash($this->schedule, $constraints),
            $this->approvalsService->computeDraftHash($this->schedule, [$constraints[0]])
        );
    }

    /** @return array{0: ConnectionMailSendMandateConstraints, 1: ConnectionFileWriteMandateConstraints} */
    protected static function buildConstraints(): array
    {
        return [
            ConnectionMailSendMandateConstraints::create(self::MAIL_CONNECTION_ID, ['ops@team.test']),
            ConnectionFileWriteMandateConstraints::create(self::DRIVE_CONNECTION_ID, 'reports-folder'),
        ];
    }

    protected static function buildAccount(int $accountId): Account
    {
        $account = Account::newInstance();
        $account->id = $accountId;
        return $account;
    }

    public static function firstPartOfWrite(string $recordedWrite): string
    {
        return explode(':', $recordedWrite)[0] . ':';
    }
}
