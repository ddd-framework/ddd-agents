<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentTransientMessageIds;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AIConversationTurnOptions;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCall;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\ToolCalls\AgentBackgroundToolCalls;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Services\Conversations\Agent\AgentChildTurnRunnerInterface;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService;
use DDD\Presentation\Mcp\Agents\AgentConsoleStream;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The step head appends every result owed after a notification already read before the next model call:
 * the page of {@see AgentToolCallBackgroundJobsService::RESULT_ROWS_PER_STEP_LIMIT} is only the read size.
 */
class AllOwedResultRowsBeforeTheModelCallTest extends UnitTestCase
{
    public function testNineOwedResultsAreAllAppendedInOneStepHead(): void
    {
        $toolCallBackgroundJobsService = new class extends AgentToolCallBackgroundJobsService {
            /** @var int[] The owed rows, oldest first; a page takes them off */
            public array $owedRowIds = [];

            /** @var int[] The sizes of the pages appended */
            public array $appendedPageSizes = [];

            public function __construct()
            {
            }

            public function findToolCallsWithResultOwedAfterNotification(int $rootConversationId): AgentBackgroundToolCalls
            {
                $agentBackgroundToolCalls = AgentBackgroundToolCalls::newInstance();
                foreach (array_slice($this->owedRowIds, 0, self::RESULT_ROWS_PER_STEP_LIMIT) as $owedRowId) {
                    $agentBackgroundToolCall = AgentBackgroundToolCall::newInstance();
                    $agentBackgroundToolCall->id = $owedRowId;
                    $agentBackgroundToolCalls->add($agentBackgroundToolCall);
                }
                return $agentBackgroundToolCalls;
            }

            protected function appendResultRowsOfPage(
                AgentBackgroundToolCalls $agentBackgroundToolCalls,
                AgentRun $agentRun,
                AgentChildTurnRunnerInterface $agentChildTurnRunner,
                AIConversation $conversation,
                AgentTransientMessageIds $transientMessageIds,
                ?string $modelNameOverride,
                ?AgentConsoleStream $consoleStream,
                bool $emitRealtimeSignal,
                bool $asyncDelegations
            ): int {
                $this->appendedPageSizes[] = $agentBackgroundToolCalls->count();
                $this->owedRowIds = array_slice($this->owedRowIds, $agentBackgroundToolCalls->count());
                return $agentBackgroundToolCalls->count();
            }

            protected function messagesService(): AIConversationMessagesService
            {
                return new class extends AIConversationMessagesService {
                    public function __construct()
                    {
                    }

                    public function hasSignalWaitingForRunningTurn(AIConversation $conversation, int $aboveIndex = -1): bool
                    {
                        return false;
                    }
                };
            }
        };
        $toolCallBackgroundJobsService->owedRowIds = range(1, 9);
        $conversation = AIConversation::newInstance();
        $conversation->id = 10;
        $conversation->rootConversationId = null;
        $conversation->delegatedFromMessageId = null;
        $conversation->messages = new AIConversationMessages();
        $conversation->noteBackgroundJobStarted();
        $childTurnRunner = new class implements AgentChildTurnRunnerInterface {
            public function runInlineChildTurn(AIConversation $childConversation, AgentTransientMessageIds $transientMessageIds, ?string $modelNameOverride, ?AgentConsoleStream $consoleStream, ?AgentRun $parentRun = null): void
            {
            }
        };

        $appendedCount = $toolCallBackgroundJobsService->appendResultRowsOfReadJobEnds(
            AgentRun::outsideARun(new AIConversationTurnOptions()),
            $childTurnRunner,
            $conversation,
            AgentTransientMessageIds::startingAt(10),
            null,
            null,
            false,
            false
        );

        self::assertSame(9, $appendedCount);
        self::assertSame([8, 1], $toolCallBackgroundJobsService->appendedPageSizes);
    }
}
