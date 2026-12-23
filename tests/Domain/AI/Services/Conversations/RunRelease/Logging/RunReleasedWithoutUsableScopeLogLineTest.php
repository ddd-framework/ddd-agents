<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\RunRelease\Logging;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use DDD\Tests\Agents\Voice\Domain\AI\Services\Voice\Ring\RecordingLoggerDouble;
use Psr\Log\LogLevel;

/**
 * A run released without its turn because its space may not be worked in (or its scope is not eligible) writes one
 * info line to the application log, not only a trace line (which only a trace-enabled process writes): an operator
 * sees why a turn did not run.
 */
class RunReleasedWithoutUsableScopeLogLineTest extends IntegrationTestCase
{
    public function testARunReleasedBecauseTheSpaceIsNotUsableWritesAnInfoLine(): void
    {
        $recordingLogger = new RecordingLoggerDouble();
        static::getContainer()->set('logger', $recordingLogger);
        $this->replaceService(AgentSpaceAnchorsService::class, new AgentSpaceAnchorsServiceRefusingWorkDouble());
        $conversation = new AIConversation();
        $conversation->id = 77;
        $agentService = new AgentServiceWithoutReleaseWritesDouble();

        self::assertTrue($agentService->releaseRunOfUnusableAgentSpaceForTest(AgentRun::forTurnEntry(), $conversation, 'run-token'));

        self::assertSame(1, $agentService->releaseCount);
        $releaseLines = $recordingLogger->findMessagesContaining('conversation 77 was released without its turn');
        self::assertCount(1, $releaseLines);
        self::assertStringContainsString(AgentSpaceAnchorsServiceRefusingWorkDouble::REFUSAL_REASON, $releaseLines[0]);
        $levels = array_column(array_filter($recordingLogger->records, static fn (array $record): bool => str_contains($record['message'], 'was released without its turn')), 'level');
        self::assertSame([LogLevel::INFO], array_values($levels));
    }
}
