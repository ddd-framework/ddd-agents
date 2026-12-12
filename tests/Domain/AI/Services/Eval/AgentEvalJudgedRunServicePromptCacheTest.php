<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\Evals\AgentEvalScope;
use DDD\Domain\AI\Entities\Evals\AgentEvalSimCase;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Domain\AI\Services\Eval\AgentEvalJudgedRunService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;

/**
 * The judge's prompt and the prompt cache: the stable part of the verdict prompt (legend, rules, scoring, output format
 * — the same on every judge call) rides the system prompt, where the cache keeps it between calls, the case (goal,
 * rubric, trace) is the one message; the words and their instructions stay the same. No message of a harness call is
 * marked for the cache: none is ever sent again, so a write would be paid and never read.
 */
class AgentEvalJudgedRunServicePromptCacheTest extends IntegrationTestCase
{
    public function testTheStablePartOfTheVerdictPromptIsSplitOffAndTheSameForEveryCase(): void
    {
        $agentEvalJudgedRunService = new AgentEvalJudgedRunServiceScriptedModelsDouble();
        $agentEvalJudgedRunService->hostRules = '- the application\'s rule';
        $firstPromptText = $agentEvalJudgedRunService->buildVerdictPrompt($this->buildConversation(), $this->buildSimCase('the first goal'), "[1] TOOL search(q) [completed]\n    result: 42")->getPromptTextWithParametersApplied();
        $secondPromptText = $agentEvalJudgedRunService->buildVerdictPrompt($this->buildConversation(), $this->buildSimCase('the second goal'), 'another trace that quotes HOW TO READ THE TRACE inline')->getPromptTextWithParametersApplied();

        $firstHarnessPrompt = $agentEvalJudgedRunService->splitHarnessPrompt($firstPromptText, AgentAIUsageScope::AI_AGENT_JUDGE_EVALUATION);
        $secondHarnessPrompt = $agentEvalJudgedRunService->splitHarnessPrompt($secondPromptText, AgentAIUsageScope::AI_AGENT_JUDGE_EVALUATION);

        self::assertStringStartsWith('You are a strict evaluator', $firstHarnessPrompt->caseText);
        self::assertStringContainsString("OWNER'S GOAL: the first goal", $firstHarnessPrompt->caseText);
        self::assertStringEndsWith("result: 42", $firstHarnessPrompt->caseText, 'the case ends with its trace');
        self::assertStringStartsWith('HOW TO READ THE TRACE', $firstHarnessPrompt->cachedInstructions);
        self::assertStringContainsString("- the application's rule\n- REQUIRED vs ADVISORY", $firstHarnessPrompt->cachedInstructions);
        self::assertStringEndsWith('"reasons":"short reason"}', $firstHarnessPrompt->cachedInstructions);
        self::assertStringNotContainsString('the first goal', $firstHarnessPrompt->cachedInstructions);
        self::assertSame($firstHarnessPrompt->cachedInstructions, $secondHarnessPrompt->cachedInstructions, 'the cached part is the same for every case');
        self::assertSame(
            preg_replace('/\s+/', ' ', trim($firstPromptText)),
            preg_replace('/\s+/', ' ', $firstHarnessPrompt->caseText . "\n\n" . $firstHarnessPrompt->cachedInstructions),
            'the same words: only where they ride changes'
        );

        self::assertSame('', $agentEvalJudgedRunService->splitHarnessPrompt($firstPromptText, AgentAIUsageScope::AI_AGENT_SIMULATE_OWNER)->cachedInstructions, 'the driver\'s prompt is sent whole');
        self::assertSame('the verdict prompt', $agentEvalJudgedRunService->splitHarnessPrompt('the verdict prompt', AgentAIUsageScope::AI_AGENT_JUDGE_EVALUATION)->caseText, 'a prompt without the heading is sent whole');
    }

    public function testTheJudgesCallCarriesTheStablePartInItsSystemPromptAndMarksNoMessage(): void
    {
        $agentEvalJudgedRunService = new AgentEvalJudgedRunServiceRecordingHarnessCompletionDouble();
        $verdictPromptText = $agentEvalJudgedRunService->buildVerdictPrompt($this->buildConversation(), $this->buildSimCase('the goal'), 'THE TRACE')->getPromptTextWithParametersApplied();
        $agentEvalHarnessPrompt = $agentEvalJudgedRunService->splitHarnessPrompt($verdictPromptText, AgentAIUsageScope::AI_AGENT_JUDGE_EVALUATION);

        $agentEvalJudgedRunService->callModel($this->buildScope(), AIModel::MODEL_ANTHROPIC_CLAUDE_OPUS_5_5, $verdictPromptText, AgentAIUsageScope::AI_AGENT_JUDGE_EVALUATION);

        $completionRequest = $agentEvalJudgedRunService->lastCompletionRequest;
        self::assertNotNull($completionRequest);
        self::assertSame(
            AgentEvalJudgedRunService::EVAL_HARNESS_SYSTEM_PROMPT . AgentEvalJudgedRunService::CACHED_INSTRUCTIONS_LEAD . $agentEvalHarnessPrompt->cachedInstructions,
            trim((string)$completionRequest->modelInput?->composeSystemContent())
        );
        self::assertSame($agentEvalHarnessPrompt->caseText, $completionRequest->modelInput->messages[0]->message ?? null);
        self::assertTrue($completionRequest->marksOnlySystemContentForPromptCache);

        $agentEvalJudgedRunService->callModel($this->buildScope(), AIModel::MODEL_ANTHROPIC_CLAUDE_SONNET_5, 'Write the next owner message.', AgentAIUsageScope::AI_AGENT_SIMULATE_OWNER);
        self::assertTrue($agentEvalJudgedRunService->lastCompletionRequest?->marksOnlySystemContentForPromptCache, 'the driver\'s transcript is never sent again either');
    }

    public function testAJudgeRetrySendsTheSameCachedPartAndBothCallsArePaid(): void
    {
        $agentEvalJudgedRunService = new AgentEvalJudgedRunServiceScriptedHarnessAnswersDouble();
        $agentEvalJudgedRunService->scriptedAnswers = ['', '{"verdict":"PASS","scorePercent":100,"criteria":[],"goalMet":true,"grounded":true,"toolAppropriate":true,"clarificationOk":true,"ungroundedClaims":[],"reasons":"ok"}'];
        $agentEvalJudgedRunService->completionCostUsd = 0.08;
        $agentEvalHarnessCosts = $agentEvalJudgedRunService->startCountingHarnessCostsOfRun();
        $verdictPrompt = $agentEvalJudgedRunService->buildVerdictPrompt($this->buildConversation(), $this->buildSimCase('the goal'), 'THE TRACE');

        $agentEvalJudgeVerdict = $agentEvalJudgedRunService->judgeVerdict($this->buildScope(), AIModel::MODEL_ANTHROPIC_CLAUDE_OPUS_5_5, $verdictPrompt);

        self::assertFalse($agentEvalJudgeVerdict->isJudgeUnavailable(), 'the second attempt answered');
        self::assertCount(2, $agentEvalJudgedRunService->completionRequests, 'an empty first answer is asked once more');
        [$firstRequest, $retryRequest] = $agentEvalJudgedRunService->completionRequests;
        self::assertSame((string)$firstRequest->modelInput?->composeSystemContent(), (string)$retryRequest->modelInput?->composeSystemContent(), 'the retry reads the part the first call cached');
        self::assertStringContainsString('HOW TO READ THE TRACE', (string)$retryRequest->modelInput?->composeSystemContent());
        self::assertSame($firstRequest->modelInput->messages[0]->message ?? null, $retryRequest->modelInput->messages[0]->message ?? null);
        self::assertTrue($retryRequest->marksOnlySystemContentForPromptCache);
        self::assertEqualsWithDelta(0.16, $agentEvalHarnessCosts->judgeCostUsd, 1e-9, 'both judge calls are paid');
    }

    public function testARequestThatMarksOnlyItsSystemContentLeavesEveryMessageUnmarked(): void
    {
        $wireMessages = [['role' => 'user', 'content' => 'the case'], ['role' => 'assistant', 'content' => 'an answer'], ['role' => 'user', 'content' => 'more']];
        $argusAIAgentConversation = ArgusAIAgentConversation::newInstance();

        $markedWireMessages = $wireMessages;
        $argusAIAgentConversation->addPromptCacheBreakpointToLastStableWireMessage($markedWireMessages);
        self::assertNotSame($wireMessages, $markedWireMessages, 'by default the newest stable message is marked');

        $argusAIAgentConversation->marksOnlySystemContentForPromptCache = true;
        $unmarkedWireMessages = $wireMessages;
        $argusAIAgentConversation->addPromptCacheBreakpointToLastStableWireMessage($unmarkedWireMessages);
        $argusAIAgentConversation->addPromptCacheBreakpointToPreviousCallsWireMessage($unmarkedWireMessages);
        $argusAIAgentConversation->addPromptCacheBreakpointToPreviousCallsMessagesWireMessage($unmarkedWireMessages);
        self::assertSame($wireMessages, $unmarkedWireMessages);
    }

    protected function buildConversation(): AIConversation
    {
        /** @var AIConversation $conversation */
        $conversation = (new ReflectionClass(AIConversation::class))->newInstanceWithoutConstructor();
        $conversation->messages = new AIConversationMessages();
        return $conversation;
    }

    protected function buildSimCase(string $goal): AgentEvalSimCase
    {
        return AgentEvalSimCase::fromArray(['goal' => $goal, 'openingPrompt' => 'the opening', 'successRubric' => 'the rubric']);
    }

    protected function buildScope(): AgentEvalScope
    {
        $ownerAccount = new Account();
        $ownerAccount->id = 5;
        return AgentEvalScope::forAgentSpace(null, $ownerAccount);
    }
}
