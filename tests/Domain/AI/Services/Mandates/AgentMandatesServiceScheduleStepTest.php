<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Mandates;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandates;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStep;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStepDecision;
use DDD\Domain\AI\Entities\Mandates\Constraints\ConnectionFileWriteMandateConstraints;
use DDD\Domain\AI\Entities\Mandates\Constraints\ConnectionMailSendMandateConstraints;
use DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes\MandatesServiceWithScriptedRunDouble;
use DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes\ScheduleApprovalsServiceWithStoredRowsDouble;
use DDD\Tests\Agents\Support\UnitTestCase;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * THE gate of an owner-absent run of a managed schedule ({@see \DDD\Domain\AI\Services\Mandates\AgentMandatesService::decideScheduleStep()}), row by row: the run's order covers exactly the steps of its permission rows;
 * a replacement approval, a revoke or a changed task stop the next step of a run that is already running; a removal
 * is never covered; a legacy schedule keeps the rules before the orders; a turn a person started is no step of the
 * order; the eval run of a schedule reads the rows of its case.
 */
class AgentMandatesServiceScheduleStepTest extends UnitTestCase
{
    protected const int SCHEDULE_ID = 501;

    protected const int ACCOUNT_ID = 12;

    protected const int ORDER_ID = 700;

    protected const int MAIL_ROW_ID = 701;

    protected const int FILE_ROW_ID = 702;

    protected const int MAIL_CONNECTION_ID = 31;

    protected const int DRIVE_CONNECTION_ID = 32;

    protected const int RUN_CONVERSATION_ID = 900;

    protected ScheduleApprovalsServiceWithStoredRowsDouble $approvalsService;

    protected MandatesServiceWithScriptedRunDouble $mandatesService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->approvalsService = new ScheduleApprovalsServiceWithStoredRowsDouble();
        $this->mandatesService = new MandatesServiceWithScriptedRunDouble($this->approvalsService);
        $this->mandatesService->fixtureSchedule = static::buildManagedSchedule();
        $this->mandatesService->fixtureRootConversation = static::buildRunConversation(self::ORDER_ID);
        $this->approvalsService->activeOrderByScheduleId[self::SCHEDULE_ID] = static::buildOrderRow(self::ORDER_ID, $this->mandatesService->fixtureSchedule);
        $this->approvalsService->permissionRowsByOrderId[self::ORDER_ID] = [
            static::buildPermissionRow(self::MAIL_ROW_ID, self::ORDER_ID, ConnectionMailSendMandateConstraints::create(self::MAIL_CONNECTION_ID, ['ops@team.test'])),
            static::buildPermissionRow(self::FILE_ROW_ID, self::ORDER_ID, ConnectionFileWriteMandateConstraints::create(self::DRIVE_CONNECTION_ID, 'reports-folder')),
        ];
    }

    public function testAStepOfAPermissionRowRunsAndNamesTheRow(): void
    {
        $decision = $this->decide(static::buildMailStep(['ops@team.test']));

        self::assertSame(AgentMandateStepDecision::OUTCOME_COVERED, $decision->outcome);
        self::assertSame(self::MAIL_ROW_ID, $decision->mandateId);
        self::assertSame(self::ORDER_ID, $decision->orderMandateId);
        self::assertSame(self::FILE_ROW_ID, $this->decide(static::buildFileStep(['reports-folder', 'drive-root']))->mandateId);
    }

    public function testAnotherRecipientOrAnotherFolderIsNotCovered(): void
    {
        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $this->decide(static::buildMailStep(['ops@team.test', 'customer@elsewhere.test']))->outcome, 'one recipient more');
        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $this->decide(static::buildMailStep(['boss@team.test']))->outcome);
        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $this->decide(static::buildFileStep(['other-folder', 'drive-root']))->outcome);
        self::assertSame(
            AgentMandateStepDecision::OUTCOME_NOT_COVERED,
            $this->decide(static::buildFileStep(['sub-folder', 'reports-folder', 'drive-root']))->outcome,
            'a subfolder only with includesSubfolders'
        );
        $otherConnectionStep = static::buildMailStep(['ops@team.test']);
        $otherConnectionStep->agentConnectionId = 99;
        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $this->decide($otherConnectionStep)->outcome, 'another connection');
    }

    public function testARemovalIsNeverCovered(): void
    {
        $removal = static::buildFileStep(['reports-folder']);
        $removal->isRemoval = true;

        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $this->decide($removal)->outcome);
    }

    public function testARunThatStartedUnderTheOldOrderIsNotCoveredByAReplacementApproval(): void
    {
        $this->mandatesService->fixtureRootConversation = static::buildRunConversation(650);

        $decision = $this->decide(static::buildMailStep(['ops@team.test']));

        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $decision->outcome);
        self::assertStringContainsString('another order', (string)$decision->reason);
    }

    public function testARunWithoutAStampIsNotCovered(): void
    {
        $this->mandatesService->fixtureRootConversation = static::buildRunConversation(null);

        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $this->decide(static::buildMailStep(['ops@team.test']))->outcome);
    }

    public function testARevokedOrderStopsTheNextStep(): void
    {
        unset($this->approvalsService->activeOrderByScheduleId[self::SCHEDULE_ID]);

        $decision = $this->decide(static::buildMailStep(['ops@team.test']));

        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $decision->outcome);
        self::assertStringContainsString('no approved order', (string)$decision->reason);
    }

    public function testAChangedTaskIsNotCoveredByTheOldApproval(): void
    {
        $this->mandatesService->fixtureSchedule->task = 'Report on yesterday and mail it to everyone.';

        $decision = $this->decide(static::buildMailStep(['ops@team.test']));

        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $decision->outcome);
        self::assertStringContainsString('changed', (string)$decision->reason);
    }

    public function testATitleChangeKeepsTheOrder(): void
    {
        $this->mandatesService->fixtureSchedule->title = 'Another title';

        self::assertSame(AgentMandateStepDecision::OUTCOME_COVERED, $this->decide(static::buildMailStep(['ops@team.test']))->outcome);
    }

    public function testALegacyScheduleKeepsTheRulesBeforeTheOrders(): void
    {
        $this->mandatesService->fixtureSchedule->requiresApprovedOrder = false;

        $decision = $this->decide(static::buildMailStep(['anyone@elsewhere.test']));

        self::assertSame(AgentMandateStepDecision::OUTCOME_LEGACY, $decision->outcome);
        self::assertTrue($decision->keepsTheRulesBeforeOrders());
    }

    public function testATurnAPersonStartedInTheRunIsNoStepOfTheOrder(): void
    {
        $this->mandatesService->fixtureOwnerRowsUpToTheTurn = 2;

        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_APPLICABLE, $this->decide(static::buildMailStep(['ops@team.test']))->outcome);
    }

    public function testACallOutsideAScheduledRunAndAHarnessCallAreNotApplicable(): void
    {
        $chatCall = new AgentToolCallProvenance(conversationId: 5, toolName: 'sendMail');
        $harnessCall = static::buildProvenanceOfTheRun();
        $harnessCall->isEvalHarnessCall = true;

        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_APPLICABLE, $this->mandatesService->decideScheduleStep($chatCall, static::buildMailStep(['ops@team.test']))->outcome);
        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_APPLICABLE, $this->mandatesService->decideScheduleStep(null, static::buildMailStep(['ops@team.test']))->outcome);
        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_APPLICABLE, $this->mandatesService->decideScheduleStep($harnessCall, static::buildMailStep(['ops@team.test']))->outcome);
    }

    public function testAClosedScheduleWhoseRunIsOverIsNotApplicable(): void
    {
        $this->mandatesService->fixtureSchedule->status = AIConversationScheduleStatus::CANCELLED;

        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_APPLICABLE, $this->decide(static::buildMailStep(['ops@team.test']))->outcome);
    }

    public function testARunStillInProgressIsNotCoveredOnceItsScheduleIsClosed(): void
    {
        // an order row a closing before the end of orders left ACTIVE: the closed schedule alone stops the next step
        $this->mandatesService->fixtureSchedule->status = AIConversationScheduleStatus::ARCHIVED;
        $this->mandatesService->fixtureRootConversation->agentTurnOwedAt = new DateTime();

        $decision = $this->decide(static::buildMailStep(['ops@team.test']));

        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $decision->outcome);
        self::assertStringContainsString('closed (archived)', (string)$decision->reason);
    }

    public function testARunRestingWhileItsBackgroundJobRunsIsNotCoveredOnceItsScheduleIsClosed(): void
    {
        // the run rests IDLE between its turns (no turn, no handover) while a job whose end wakes it still runs: a step
        // of that job's work or of the strand its end opens is still a step of the run in progress
        $this->mandatesService->fixtureSchedule->status = AIConversationScheduleStatus::ARCHIVED;
        $this->mandatesService->fixtureRunHasWorkThatWakesIt = true;

        $decision = $this->decide(static::buildMailStep(['ops@team.test']));

        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $decision->outcome);
        self::assertStringContainsString('closed (archived)', (string)$decision->reason);
    }

    public function testAStrandABackgroundJobsEndOpenedIsTheTurnOfTheSeed(): void
    {
        // the end of a job writes a platform signal row, no owner row: up to the strand the run holds only its seed, so
        // the order's permission rows decide like in the first turn (a live schedule, its order in force)
        $this->mandatesService->fixtureRunHasWorkThatWakesIt = true;
        $this->mandatesService->fixtureOwnerRowsUpToTheTurn = 1;

        self::assertSame(AgentMandateStepDecision::OUTCOME_COVERED, $this->decide(static::buildMailStep(['ops@team.test']))->outcome);
    }

    public function testTheNextStepAfterTheScheduleClosedIsNotCovered(): void
    {
        $this->mandatesService->fixtureRootConversation->agentTurnOwedAt = new DateTime();
        self::assertSame(AgentMandateStepDecision::OUTCOME_COVERED, $this->decide(static::buildMailStep(['ops@team.test']))->outcome);

        $this->mandatesService->fixtureSchedule->status = AIConversationScheduleStatus::CANCELLED;
        $this->approvalsService->endOrderOfClosedSchedule($this->mandatesService->fixtureSchedule);

        self::assertNull($this->approvalsService->findActiveOrderOfSchedule(self::SCHEDULE_ID), 'the order ended with the schedule');
        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $this->decide(static::buildMailStep(['ops@team.test']))->outcome);
    }

    public function testTheEvalRunOfAScheduleReadsTheRowsOfItsCase(): void
    {
        $evalCall = static::buildProvenanceOfTheRun();
        $evalCall->scheduleId = AIConversation::EVAL_SCHEDULED_RUN_SCHEDULE_ID;

        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_APPLICABLE, $this->mandatesService->decideScheduleStep($evalCall, static::buildMailStep(['ops@team.test']))->outcome, 'no fixture rows: today\'s rules');
        $evalOrderRows = AgentMandates::newInstance();
        $evalPermissionRow = static::buildPermissionRow(801, 800, ConnectionMailSendMandateConstraints::create(self::MAIL_CONNECTION_ID, ['ops@team.test']));
        $evalOrderRows->add($evalPermissionRow);
        $this->mandatesService->fixtureEvalOrderRows = $evalOrderRows;
        self::assertSame(801, $this->mandatesService->decideScheduleStep($evalCall, static::buildMailStep(['ops@team.test']))->mandateId);
        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $this->mandatesService->decideScheduleStep($evalCall, static::buildMailStep(['x@elsewhere.test']))->outcome);
    }

    public function testAStepOfAClassNoRowCarriesIsNotCovered(): void
    {
        self::assertSame(
            AgentMandateStepDecision::OUTCOME_NOT_COVERED,
            $this->decide(AgentMandateStep::forToolCall('SUPPORT_REPLY', 'replyToSupportTicket'))->outcome,
            'no fallback to the account\'s mandates'
        );
        self::assertSame(AgentMandateStepDecision::OUTCOME_NOT_COVERED, $this->decide(AgentMandateStep::forToolCall(null, 'deleteEverything'))->outcome);
    }

    protected function decide(AgentMandateStep $agentMandateStep): AgentMandateStepDecision
    {
        return $this->mandatesService->decideScheduleStep(static::buildProvenanceOfTheRun(), $agentMandateStep);
    }

    protected static function buildProvenanceOfTheRun(): AgentToolCallProvenance
    {
        $seed = new AIConversationMessage();
        $seed->indexInConversation = 0;
        return new AgentToolCallProvenance(
            sourceUserMessage: $seed,
            conversationId: self::RUN_CONVERSATION_ID,
            rootConversationId: self::RUN_CONVERSATION_ID,
            scheduleId: self::SCHEDULE_ID,
            toolName: 'sendMail'
        );
    }

    public static function buildManagedSchedule(): AIConversationSchedule
    {
        $schedule = new AIConversationSchedule();
        $schedule->id = self::SCHEDULE_ID;
        $schedule->accountId = self::ACCOUNT_ID;
        $schedule->status = AIConversationScheduleStatus::ACTIVE;
        $schedule->requiresApprovedOrder = true;
        $schedule->title = 'Support report';
        $schedule->task = 'Report on yesterday\'s support state and mail it to ops@team.test.';
        $schedule->schedule = '0 7 * * *';
        $schedule->timezone = 'Europe/Berlin';
        $schedule->reportChannel = AIConversationSchedule::REPORT_CHANNEL_CHAT;
        return $schedule;
    }

    protected static function buildRunConversation(?int $stampedOrderMandateId): AIConversation
    {
        $runConversation = new AIConversation();
        $runConversation->id = self::RUN_CONVERSATION_ID;
        $runConversation->scheduleId = self::SCHEDULE_ID;
        $runConversation->runSettings = RunSettings::newInstance();
        $runConversation->runSettings->orderMandateId = $stampedOrderMandateId;
        return $runConversation;
    }

    public static function buildOrderRow(int $orderId, AIConversationSchedule $schedule): AgentMandate
    {
        $orderRow = new AgentMandate();
        $orderRow->id = $orderId;
        $orderRow->accountId = self::ACCOUNT_ID;
        $orderRow->scheduleId = (int)$schedule->id;
        $orderRow->scopeType = AgentMandate::SCOPE_SCHEDULE;
        $orderRow->actionClass = AgentMandate::ACTION_SCHEDULED_ORDER;
        $orderRow->status = AgentMandate::STATUS_ACTIVE;
        $orderRow->approvedContentHash = $schedule->computeOrderContentHash();
        return $orderRow;
    }

    public static function buildPermissionRow(int $rowId, int $orderId, ConnectionMailSendMandateConstraints|ConnectionFileWriteMandateConstraints $constraints): AgentMandate
    {
        $permissionRow = new AgentMandate();
        $permissionRow->id = $rowId;
        $permissionRow->accountId = self::ACCOUNT_ID;
        $permissionRow->scheduleId = self::SCHEDULE_ID;
        $permissionRow->scopeType = AgentMandate::SCOPE_SCHEDULE;
        $permissionRow->actionClass = $constraints::ACTION_CLASS;
        $permissionRow->status = AgentMandate::STATUS_ACTIVE;
        $permissionRow->orderMandateId = $orderId;
        $permissionRow->constraints = $constraints;
        $permissionRow->agentConnectionId = $constraints->getAgentConnectionId();
        return $permissionRow;
    }

    /** @param string[] $recipients */
    protected static function buildMailStep(array $recipients): AgentMandateStep
    {
        $mailStep = AgentMandateStep::forConnectionStep(AgentMandate::ACTION_CONNECTION_MAIL_SEND, 'sendMail', 'SEND', self::MAIL_CONNECTION_ID);
        $mailStep->recipients = $recipients;
        return $mailStep;
    }

    /** @param string[] $folderIdChain */
    protected static function buildFileStep(array $folderIdChain): AgentMandateStep
    {
        $fileStep = AgentMandateStep::forConnectionStep(AgentMandate::ACTION_CONNECTION_FILE_WRITE, 'createFile', 'CREATE', self::DRIVE_CONNECTION_ID);
        $fileStep->folderIdChain = $folderIdChain;
        return $fileStep;
    }
}
