<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WaitForSubAgentsTool;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentWakingWork;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * `wait_for_sub_agents` after every sub-agent ended: a request that declared its next step names it and
 * leaves the next step free for a tool — a research root had been forced into a tool-less answer and never closed
 * its research; without a declared step the turn answers, as before.
 */
class WaitForSubAgentsDeclaredNextStepTest extends UnitTestCase
{
    public function testADeclaredNextStepIsNamedAndNoToolLessAnswerIsForced(): void
    {
        $answer = WaitForSubAgentsTool::answerCall(true, AgentWakingWork::create(false, AgentBackgroundJobs::newInstance()), new DelegationSubAgentRecords(), null, 'The research is back. Call finishLocalSignalResearch ONCE now.');
        self::assertStringContainsString('Call finishLocalSignalResearch ONCE now.', $answer->text);
        self::assertFalse($answer->forcesToolLessAnswerStep);
    }

    public function testWithoutADeclaredNextStepTheTurnGoesOnWithTheTask(): void
    {
        $answer = WaitForSubAgentsTool::answerCall(true, AgentWakingWork::create(false, AgentBackgroundJobs::newInstance()), new DelegationSubAgentRecords());
        self::assertStringEndsWith(WaitForSubAgentsTool::ALL_ENDED_MEANWHILE_NEXT_STEP_TEXT, $answer->text);
        self::assertStringContainsString('Go on with the task with them; answer the owner when the task is done or when you need a decision.', $answer->text);
        self::assertStringNotContainsString('answer the owner now', $answer->text, 'never "reply now" while the task may be unfinished');
        self::assertFalse($answer->forcesToolLessAnswerStep, 'the next step keeps its tools');
        self::assertFalse($answer->failed, 'the sub-agents ended while the call was made: no refusal');
    }

    public function testTheNewestDeclaredNextStepIsFound(): void
    {
        $records = new DelegationSubAgentRecords();
        foreach ([null, 'first step', 'newest step'] as $position => $nextStep) {
            $record = new DelegationSubAgentRecord();
            $record->number = $position + 1;
            $record->nextStepWhenAllSubAgentsOfRequestEnded = $nextStep;
            $records->add($record);
        }
        self::assertSame('newest step', $records->findNewestDeclaredNextStep());
        self::assertNull((new DelegationSubAgentRecords())->findNewestDeclaredNextStep());
    }
}
