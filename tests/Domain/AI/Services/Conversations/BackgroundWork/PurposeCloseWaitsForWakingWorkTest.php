<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AIConversationTurnOptions;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationPurposeRunsService;
use DDD\Domain\AI\Services\Conversations\Agent\SupervisorCheckpointRunsService;
use DDD\Domain\AI\Services\Conversations\AIConversationRealtimeSignalService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease\RunReleaseWakingWorkServiceDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use DDD\Infrastructure\Services\DDDService;

/**
 * The purpose close at its one place ({@see AIConversationPurposeRunsService::closeConversationIfPurposeGoalReached()}):
 * while work whose end wakes the conversation still runs (a sub-agent run, an unreported background job) the durable
 * goal is recorded but the conversation is not closed; the turn the last end starts settles again and closes. Every
 * caller of the close (release, no-work branch, late report, supervisor, eval) goes through this place. No database.
 */
class PurposeCloseWaitsForWakingWorkTest extends IntegrationTestCase
{
    protected const int CONVERSATION_ID = 5301;

    protected RunReleaseWakingWorkServiceDouble $wakingWorkService;

    protected PurposeCloseRunClaimsServiceDouble $runClaimsService;

    protected PurposeCloseRealtimeSignalServiceDouble $realtimeSignalService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wakingWorkService = new RunReleaseWakingWorkServiceDouble();
        $this->runClaimsService = new PurposeCloseRunClaimsServiceDouble();
        $this->realtimeSignalService = new PurposeCloseRealtimeSignalServiceDouble();
        $this->replaceService(AgentWakingWorkService::class, $this->wakingWorkService);
        $this->replaceService(AIConversationRunClaimsService::class, $this->runClaimsService);
        $this->replaceService(AIConversationRealtimeSignalService::class, $this->realtimeSignalService);
        $this->replaceService(SupervisorCheckpointRunsService::class, new PurposeCloseSupervisorCheckpointRunsServiceDouble());
    }

    public function testTheCloseIsHeldWhileWakingWorkRunsAndTakenAtTheNextSettledTurn(): void
    {
        $purpose = new PurposeCloseGoalReachedPurposeDouble();
        $conversation = $this->buildPurposedRoot($purpose);
        /** @var AIConversationPurposeRunsService $aIConversationPurposeRunsService */
        $aIConversationPurposeRunsService = DDDService::instance()->getService(AIConversationPurposeRunsService::class);

        $this->wakingWorkService->wakingWorkRuns = true;
        $aIConversationPurposeRunsService->closeConversationIfPurposeGoalReached(AgentRun::outsideARun(new AIConversationTurnOptions()), $conversation);
        self::assertSame(1, $purpose->goalRecordedCount, 'the durable goal is recorded before the hold');
        self::assertSame([], $this->runClaimsService->closedConversationIds, 'held: a background job still runs');
        self::assertSame([], $this->realtimeSignalService->publishedStatuses);
        self::assertSame(['hasUnfinishedWorkThatWakes ' . self::CONVERSATION_ID], $this->wakingWorkService->questions);

        // the job's end started a turn; its settle closes
        $this->wakingWorkService->wakingWorkRuns = false;
        $aIConversationPurposeRunsService->closeConversationIfPurposeGoalReached(AgentRun::outsideARun(new AIConversationTurnOptions()), $conversation);
        self::assertSame([self::CONVERSATION_ID], $this->runClaimsService->closedConversationIds);
        self::assertSame([AIConversationRealtimeSignalService::STATUS_IDLE], $this->realtimeSignalService->publishedStatuses);
    }

    public function testAConversationWithoutWakingWorkClosesAsBefore(): void
    {
        $conversation = $this->buildPurposedRoot(new PurposeCloseGoalReachedPurposeDouble());
        /** @var AIConversationPurposeRunsService $aIConversationPurposeRunsService */
        $aIConversationPurposeRunsService = DDDService::instance()->getService(AIConversationPurposeRunsService::class);

        $aIConversationPurposeRunsService->closeConversationIfPurposeGoalReached(AgentRun::outsideARun(new AIConversationTurnOptions()), $conversation);

        self::assertSame([self::CONVERSATION_ID], $this->runClaimsService->closedConversationIds);
    }

    public function testACloseTheCallerForbidsIsNotAskedAboutWakingWork(): void
    {
        $conversation = $this->buildPurposedRoot(new PurposeCloseGoalReachedPurposeDouble());
        /** @var AIConversationPurposeRunsService $aIConversationPurposeRunsService */
        $aIConversationPurposeRunsService = DDDService::instance()->getService(AIConversationPurposeRunsService::class);

        $aIConversationPurposeRunsService->closeConversationIfPurposeGoalReached(AgentRun::outsideARun(new AIConversationTurnOptions()), $conversation, false);

        self::assertSame([], $this->runClaimsService->closedConversationIds);
        self::assertSame([], $this->wakingWorkService->questions, 'the cheaper refusals come first');
    }

    protected function buildPurposedRoot(PurposeCloseGoalReachedPurposeDouble $purpose): PurposeCloseConversationDouble
    {
        $conversation = new PurposeCloseConversationDouble();
        $conversation->id = self::CONVERSATION_ID;
        $conversation->purposeName = 'Test.GoalReached';
        $conversation->runState = AIConversationRunState::IDLE;
        $conversation->purposeOfTheTest = $purpose;
        return $conversation;
    }
}
