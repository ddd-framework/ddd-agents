<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\Conversations\BackgroundJobs;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\A2A\AIConversationTaskPushNotificationConfigMemo;
use DDD\Domain\AI\Services\Conversations\AIConversationRealtimeSignalService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentWakingWorkService;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobNotificationsServiceWithDoubles;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\AgentBackgroundJobsServiceWithInMemoryRows;
use DDD\Tests\Agents\Fixtures\BackgroundJobs\RecordingBackgroundJobProvider;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A notification that does not wake the root always publishes the root's status: IDLE once nothing wakes
 * it and no turn holds it (the owner stopped the last waking job), RUNNING while work wakes it or a turn holds it.
 */
class NotificationWithoutWakingPublishesStatusTest extends UnitTestCase
{
    public function testTheStatusFollowsTheWakingWorkAndTheClaim(): void
    {
        $notificationsService = new class (new AgentBackgroundJobsServiceWithInMemoryRows(new RecordingBackgroundJobProvider())) extends AgentBackgroundJobNotificationsServiceWithDoubles {
            public bool $hasWakingWork = false;

            /** @var string[] */
            public array $publishedStatuses = [];

            public function publish(AIConversation $rootConversation): void
            {
                $this->publishRunningStatusWhileWorkWakes($rootConversation);
            }

            protected function wakingWorkService(): AgentWakingWorkService
            {
                $notificationsService = $this;
                return new class ($notificationsService) extends AgentWakingWorkService {
                    public function __construct(public object $notificationsService)
                    {
                    }

                    public function hasUnfinishedWorkThatWakes(AIConversation $conversation): bool
                    {
                        return $this->notificationsService->hasWakingWork;
                    }
                };
            }

            protected function realtimeSignalService(): AIConversationRealtimeSignalService
            {
                $notificationsService = $this;
                return new class ($notificationsService) extends AIConversationRealtimeSignalService {
                    public function __construct(public object $notificationsService)
                    {
                    }

                    public function publishChangeSignal(AIConversation $conversation, string $runStatus, ?AIConversationTaskPushNotificationConfigMemo $pushConfigMemo = null): void
                    {
                        $this->notificationsService->publishedStatuses[] = $runStatus;
                    }
                };
            }
        };
        $rootConversation = AIConversation::newInstance();
        $rootConversation->id = 10;
        $rootConversation->runToken = null;
        $rootConversation->runState = AIConversationRunState::IDLE;
        $notificationsService->storedRootConversation = $rootConversation;

        $notificationsService->publish($rootConversation);
        $notificationsService->hasWakingWork = true;
        $notificationsService->publish($rootConversation);
        $notificationsService->hasWakingWork = false;
        $rootConversation->runToken = 'token-of-a-turn';
        $rootConversation->runState = AIConversationRunState::RUNNING;
        $notificationsService->publish($rootConversation);

        self::assertSame(
            [AIConversationRealtimeSignalService::STATUS_IDLE, AIConversationRealtimeSignalService::STATUS_RUNNING, AIConversationRealtimeSignalService::STATUS_RUNNING],
            $notificationsService->publishedStatuses
        );
    }
}
