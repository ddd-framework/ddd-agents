<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobProvidersService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentTimerBackgroundJobProviderService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobsServiceWithInMemoryRows;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\RecordingBackgroundJobProvider;
use DDD\Tests\Agents\Support\UnitTestCase;

/** The timer provider (a wake-up rings at its due time) and the register of the providers (one provider per kind). */
class AgentTimerAndProvidersTest extends UnitTestCase
{
    public function testAWakeUpRunsUntilItsDueTimeAndThenSucceedsWithItsNote(): void
    {
        $agentTimerBackgroundJobProviderService = new AgentTimerBackgroundJobProviderService();
        $wakeUp = AgentBackgroundJob::newInstance();
        $wakeUp->label = 'look at the deployment';
        $wakeUp->dueAt = DateTime::fromTimestamp(time() + 240);

        $readingBefore = $agentTimerBackgroundJobProviderService->readState($wakeUp);
        self::assertTrue($readingBefore->isRunning());
        self::assertSame($wakeUp->dueAt->getTimestamp(), $readingBefore->nextCheckNotBefore?->getTimestamp());
        self::assertMatchesRegularExpression('/^rings in (239|240) s$/', (string)$agentTimerBackgroundJobProviderService->describeLive($wakeUp));

        $wakeUp->dueAt = DateTime::fromTimestamp(time() - 1);
        $readingAfter = $agentTimerBackgroundJobProviderService->readState($wakeUp);
        self::assertTrue($readingAfter->hasEnded());
        self::assertSame(AgentBackgroundJob::STATE_SUCCEEDED, $readingAfter->endState);
        self::assertNull($agentTimerBackgroundJobProviderService->describeLive($wakeUp));
        self::assertSame('look at the deployment', $agentTimerBackgroundJobProviderService->collectOutcome($wakeUp)->text);
        $agentTimerBackgroundJobProviderService->cancel($wakeUp);
        self::assertSame('timer', $agentTimerBackgroundJobProviderService->getKind());
        self::assertTrue($agentTimerBackgroundJobProviderService->isObservedByReading());
    }

    public function testAWakeUpIsCheckedInTheLargestStepBeforeItsDueTimeAndEndsThere(): void
    {
        $agentTimerBackgroundJobProviderService = new AgentTimerBackgroundJobProviderService();
        $agentBackgroundJobsService = new AgentBackgroundJobsServiceWithInMemoryRows($agentTimerBackgroundJobProviderService);
        $agentBackgroundJobsService->now = DateTime::fromTimestamp(time());
        $wakeUp = $agentBackgroundJobsService->storeRunningJob(AgentTimerBackgroundJobProviderService::KIND);
        $wakeUp->dueAt = DateTime::fromTimestamp($agentBackgroundJobsService->now->getTimestamp() + 600);
        $agentBackgroundJobsService->storeRow($wakeUp);

        $agentBackgroundJobsService->checkJob($wakeUp, $agentBackgroundJobsService->formatMoment($wakeUp->nextCheckAt));

        self::assertSame(30, $agentBackgroundJobsService->dispatchedCheckMessages[0]['delaySeconds']);
    }

    public function testTheRegisterFindsAProviderByItsKind(): void
    {
        $recordingBackgroundJobProvider = new RecordingBackgroundJobProvider('test.one');
        $agentBackgroundJobProvidersService = new AgentBackgroundJobProvidersService();
        $agentBackgroundJobProvidersService->setAgentBackgroundJobProviders([$recordingBackgroundJobProvider, new AgentTimerBackgroundJobProviderService()]);

        self::assertSame($recordingBackgroundJobProvider, $agentBackgroundJobProvidersService->findProviderOfKind('test.one'));
        self::assertNull($agentBackgroundJobProvidersService->findProviderOfKind('module.not.installed'));
        self::assertSame(['test.one', 'timer'], $agentBackgroundJobProvidersService->getKinds());
    }

    public function testTwoProvidersOfOneKindFailAtTheFirstAccess(): void
    {
        $agentBackgroundJobProvidersService = new AgentBackgroundJobProvidersService();
        $agentBackgroundJobProvidersService->setAgentBackgroundJobProviders([new RecordingBackgroundJobProvider('test.same'), new RecordingBackgroundJobProvider('test.same')]);

        $this->expectException(InternalErrorException::class);
        $this->expectExceptionMessage('test.same');
        $agentBackgroundJobProvidersService->findProviderOfKind('timer');
    }
}
