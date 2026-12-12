<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentToolCallFork;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The children of one response run at most `AI.concurrency.maxConcurrentToolCallChildProcesses` at once; the further
 * calls start as a child ends, and the join returns only when every call had its child. Real short processes stand in
 * for the children.
 */
class AgentToolCallForkJoinServiceSlotCapTest extends UnitTestCase
{
    /** @var string[] */
    protected array $createdPaths = [];

    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        foreach (array_reverse($this->createdPaths) as $createdPath) {
            is_dir($createdPath) ? @rmdir($createdPath) : @unlink($createdPath);
        }
        parent::tearDown();
    }

    public function testAtMostTheCapRunsAtOnceAndEveryCallGetsItsChild(): void
    {
        Config::overrideSettingForTest(AgentToolCallForkJoinService::MAX_CONCURRENT_CHILD_PROCESSES_SETTING, 2);
        $agentToolCallForkJoinService = new AgentToolCallForkJoinServiceWithShortChildrenDouble($this->createProjectWithConsole());
        $agentToolCallFork = new AgentToolCallFork();
        foreach (range(1, 5) as $callNumber) {
            $toolCall = new ToolCall();
            $toolCall->toolCallId = 'call_' . $callNumber;
            $toolCall->name = 'generateImages';
            $agentToolCallFork->toolCalls[] = $toolCall;
            $agentToolCallFork->callMessageIdsByToolCallId['call_' . $callNumber] = 100 + $callNumber;
            $agentToolCallFork->declaredTimeoutSecondsByToolCallId['call_' . $callNumber] = 30;
        }
        /** @var AIConversation $conversation */
        $conversation = self::instantiateWithoutConstructor(AIConversation::class);

        $agentToolCallForkJoinService->startChildren($agentToolCallFork, $conversation);
        self::assertCount(2, $agentToolCallFork->processesByToolCallId, 'two start at once');
        self::assertSame(['call_3', 'call_4', 'call_5'], $agentToolCallFork->toolCallIdsWaitingForAChildSlot);

        $agentToolCallForkJoinService->waitForAllChildrenOfFork($agentToolCallFork, $conversation);
        self::assertSame([], $agentToolCallFork->toolCallIdsWaitingForAChildSlot);
        self::assertCount(5, $agentToolCallFork->processesByToolCallId, 'every call had its child');
        self::assertLessThanOrEqual(2, $agentToolCallForkJoinService->mostChildrenRunningAtOnce);
        self::assertTrue($agentToolCallFork->allChildrenExited);
    }

    public function testTheSettingIsAtLeastOne(): void
    {
        Config::overrideSettingForTest(AgentToolCallForkJoinService::MAX_CONCURRENT_CHILD_PROCESSES_SETTING, 0);
        self::assertSame(1, (new AgentToolCallForkJoinServiceWithShortChildrenDouble(null))->getMaxConcurrentChildProcesses());
    }

    protected function createProjectWithConsole(): string
    {
        $projectDirectory = sys_get_temp_dir() . '/agent-fork-slot-cap-' . bin2hex(random_bytes(6));
        mkdir($projectDirectory . '/bin', 0777, true);
        file_put_contents($projectDirectory . '/bin/console', "<?php\n");
        $this->createdPaths = [$projectDirectory, $projectDirectory . '/bin', $projectDirectory . '/bin/console'];
        return $projectDirectory;
    }
}
