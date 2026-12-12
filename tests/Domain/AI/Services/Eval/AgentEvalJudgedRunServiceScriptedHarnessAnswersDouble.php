<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;

/**
 * The recording double whose harness completions answer in turn from a script (the last answer repeats) and which keeps
 * the request of every completion, not only the last.
 */
class AgentEvalJudgedRunServiceScriptedHarnessAnswersDouble extends AgentEvalJudgedRunServiceRecordingHarnessCompletionDouble
{
    /** @var string[] The answers of the completions, in order */
    public array $scriptedAnswers = [];

    /** @var ArgusAIAgentConversation[] The request of every completion, in order */
    public array $completionRequests = [];

    protected function loadHarnessCompletion(ArgusAIAgentConversation $argusAIAgentConversation): string
    {
        $this->completionRequests[] = $argusAIAgentConversation;
        $answerIndex = min(count($this->completionRequests), count($this->scriptedAnswers)) - 1;
        $this->completionAnswer = $this->scriptedAnswers[$answerIndex] ?? $this->completionAnswer;
        return parent::loadHarnessCompletion($argusAIAgentConversation);
    }
}
