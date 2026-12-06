<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Eval;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Evals\AgentEvalJudgedRunOptions;
use DDD\Domain\AI\Entities\Evals\AgentEvalJudgeVerdict;
use DDD\Domain\AI\Entities\Evals\AgentEvalScope;
use DDD\Domain\AI\Entities\Evals\AgentEvalSimCase;
use DDD\Domain\AI\Entities\Evals\AgentEvalSimRunResult;
use DDD\Domain\AI\Services\Eval\AgentEvalJudgedRunService;

/** The judged run that drives nothing: every case ends DONE after one turn with the judge's PASS on an empty conversation. */
class AgentEvalJudgedRunServiceWithPassingVerdictDouble extends AgentEvalJudgedRunService
{
    public int $simRuns = 0;

    public function runSim(AgentEvalScope $agentEvalScope, AgentEvalSimCase $agentEvalSimCase, AgentEvalJudgedRunOptions $agentEvalJudgedRunOptions): AgentEvalSimRunResult
    {
        $this->simRuns++;
        $conversation = AIConversation::newInstance();
        $conversation->messages = new AIConversationMessages();
        return AgentEvalSimRunResult::forRun(
            AgentEvalJudgeVerdict::fromArray(['verdict' => 'PASS', 'goalMet' => true, 'reasons' => 'the goal was met']),
            AgentEvalSimRunResult::STOP_REASON_DONE,
            1,
            $conversation
        );
    }
}
