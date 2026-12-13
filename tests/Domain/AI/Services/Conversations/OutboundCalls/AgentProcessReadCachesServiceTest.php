<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\OutboundCalls;

use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentToolCallFork;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService;
use DDD\Domain\AI\Services\Conversations\OutboundCalls\AgentProcessReadCachesService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The answers of outside services kept in the turn's process are forgotten when other processes may have written:
 * every invalidator is told (a failing one stops none), the join of a step's forked tool calls tells them, and the
 * step loop tells them at the start of every step
 */
class AgentProcessReadCachesServiceTest extends UnitTestCase
{
    public function testEveryInvalidatorIsToldAndAFailingOneStopsNone(): void
    {
        $failingInvalidator = new RecordingAgentProcessReadCachesInvalidator();
        $failingInvalidator->fails = true;
        $recordingInvalidator = new RecordingAgentProcessReadCachesInvalidator();
        $agentProcessReadCachesService = new AgentProcessReadCachesService();
        $agentProcessReadCachesService->setAgentProcessReadCachesInvalidators([$failingInvalidator, $recordingInvalidator]);
        $agentProcessReadCachesService->forgetProcessReadCaches(AgentProcessReadCachesService::REASON_STEP_START);
        self::assertSame([AgentProcessReadCachesService::REASON_STEP_START], $recordingInvalidator->reasons);
    }

    public function testTheJoinOfForkedToolCallsForgetsTheCachesOfTheProcess(): void
    {
        $recordingInvalidator = new RecordingAgentProcessReadCachesInvalidator();
        /** @var AgentProcessReadCachesService $agentProcessReadCachesService */
        $agentProcessReadCachesService = DDDService::instance()->getService(AgentProcessReadCachesService::class);
        $agentProcessReadCachesService->setAgentProcessReadCachesInvalidators([$recordingInvalidator]);
        try {
            $agentToolCallFork = new AgentToolCallFork();
            $agentToolCallForkJoinService = new AgentToolCallForkJoinService();
            $agentToolCallForkJoinService->waitForAllChildrenOfFork($agentToolCallFork, new AIConversation());
            self::assertTrue($agentToolCallFork->allChildrenExited);
            self::assertSame([AgentProcessReadCachesService::REASON_FORKED_TOOL_CALLS_JOINED], $recordingInvalidator->reasons);
            // joined once: a second wait of the same fork tells nobody again
            $agentToolCallForkJoinService->waitForAllChildrenOfFork($agentToolCallFork, new AIConversation());
            self::assertCount(1, $recordingInvalidator->reasons);
        } finally {
            $agentProcessReadCachesService->setAgentProcessReadCachesInvalidators([]);
        }
    }

    public function testTheStepLoopForgetsTheCachesAtTheStartOfEveryStep(): void
    {
        $agentServiceSource = (string)file_get_contents(dirname(__DIR__, 6) . '/src/Domain/AI/Services/Conversations/AIConversationAgentService.php');
        $stepLoopStart = strpos($agentServiceSource, 'for ($agentRun->invocationStep = 0;');
        $stepStartForget = strpos($agentServiceSource, 'AgentProcessReadCachesService::forgetProcessReadCachesWithoutThrowing(AgentProcessReadCachesService::REASON_STEP_START)');
        $firstModelCall = strpos($agentServiceSource, 'appendSignalsThatArrivedDuringTheTurn', (int)$stepLoopStart);
        self::assertNotFalse($stepLoopStart);
        self::assertNotFalse($stepStartForget);
        self::assertGreaterThan($stepLoopStart, $stepStartForget, 'forgotten inside the step loop');
        self::assertLessThan($firstModelCall, $stepStartForget, 'forgotten at the head of the step, before its model call');
    }
}
