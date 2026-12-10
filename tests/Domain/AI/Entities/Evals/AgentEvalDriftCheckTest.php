<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Evals\AgentEvalCase;
use DDD\Domain\AI\Entities\Evals\AgentEvalDriftCheck;
use DDD\Domain\AI\Entities\Evals\AgentEvalHarnessToolCall;
use DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReason;
use DDD\Domain\AI\Exceptions\Evals\AgentEvalPreconditionNotEstablishedException;
use PHPUnit\Framework\TestCase;

/**
 * The drift check of a case (`drift`): one structured harness call, and how its answer ends the case — skipped for
 * drift, a failed precondition for an error or no verdict, nothing for a source that holds.
 */
class AgentEvalDriftCheckTest extends TestCase
{
    public function testTheBlockBuildsOneStructuredCallAndABlockWithoutAToolIsNone(): void
    {
        $agentEvalCase = AgentEvalCase::fromArray(['prompt' => 'x', 'drift' => ['tool' => 'checkSourceDrift', 'args' => ['url' => 'https://example.com/', 'count' => 3]]]);
        $agentEvalDriftCheck = $agentEvalCase->getDriftCheck();
        self::assertNotNull($agentEvalDriftCheck);
        self::assertSame(AgentEvalHarnessToolCall::STEP_DRIFT, $agentEvalDriftCheck->harnessToolCall?->step);
        self::assertSame(['outputFormat' => 'structured', 'url' => 'https://example.com/', 'count' => 3], $agentEvalDriftCheck->harnessToolCall?->buildExecutedArguments());
        self::assertNull(AgentEvalCase::fromArray(['prompt' => 'x'])->getDriftCheck());
        self::assertNull(AgentEvalDriftCheck::fromDriftBlock(['args' => []]));
        self::assertNull(AgentEvalDriftCheck::fromDriftBlock('checkSourceDrift'));
    }

    public function testADriftedSourceSkipsTheCaseWithItsDetail(): void
    {
        $agentEvalDriftCheck = $this->buildCheckWithResult('{"structuredContent":{"drifted":true,"detail":"17 pictures expected, 21 found;\nhash differs"}}');
        try {
            $agentEvalDriftCheck->refuseCaseOfDriftedSource();
            self::fail('a drifted source must end the case');
        } catch (AgentEvalPreconditionNotEstablishedException $preconditionNotEstablished) {
            self::assertTrue($preconditionNotEstablished->isSourceDrift());
            $agentEvalNotApplicableReason = $preconditionNotEstablished->buildNotApplicableReason();
            self::assertSame(AgentEvalNotApplicableReason::REASON_SOURCE_DRIFTED, $agentEvalNotApplicableReason->getReason());
            self::assertTrue($agentEvalNotApplicableReason->isSourceDrift());
            self::assertSame('skipped (drift): checkSourceDrift: 17 pictures expected, 21 found; hash differs', $agentEvalNotApplicableReason->getDetail());
        }
    }

    public function testASourceThatHoldsLetsTheCaseRun(): void
    {
        $this->buildCheckWithResult('{"structuredContent":{"drifted":false,"detail":"17 pictures, hash equal"}}')->refuseCaseOfDriftedSource();
        $this->addToAssertionCount(1);
    }

    public function testAFailedCheckOrOneWithoutAVerdictIsAPreconditionNotEstablished(): void
    {
        foreach ([['{"content":[{"text":"renderer too old"}]}', true, 'failed, the agent was not run: renderer too old'], ['{"structuredContent":{"detail":"?"}}', false, 'answered no `drifted`']] as [$result, $isError, $expectedText]) {
            try {
                $this->buildCheckWithResult($result, $isError)->refuseCaseOfDriftedSource();
                self::fail('the case must end: ' . $result);
            } catch (AgentEvalPreconditionNotEstablishedException $preconditionNotEstablished) {
                self::assertFalse($preconditionNotEstablished->isSourceDrift());
                self::assertStringContainsString($expectedText, $preconditionNotEstablished->getMessage());
                self::assertSame(AgentEvalNotApplicableReason::REASON_PRECONDITION_NOT_ESTABLISHED, $preconditionNotEstablished->buildNotApplicableReason()->getReason());
            }
        }
    }

    protected function buildCheckWithResult(string $resultContent, bool $isError = false): AgentEvalDriftCheck
    {
        $agentEvalDriftCheck = AgentEvalDriftCheck::fromDriftBlock(['tool' => 'checkSourceDrift']);
        $agentEvalDriftCheck->harnessToolCall->recordResult($resultContent, $isError);
        return $agentEvalDriftCheck;
    }
}
