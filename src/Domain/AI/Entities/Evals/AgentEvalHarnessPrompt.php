<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A harness model call's prompt in the two parts the request carries
 * ({@see \DDD\Domain\AI\Services\Eval\AgentEvalJudgedRunService::splitHarnessPrompt()}): the instructions that are the
 * same on every call of the harness (the judge's rules, legend, scoring and output format) ride the system prompt,
 * where the prompt cache keeps them between calls; the text of the case (the goal, the rubric, the trace) is the one
 * message. A prompt without a stable part is the message whole.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalHarnessPrompt extends ValueObject
{
    /** @var string The instructions every call of the harness shares; empty when the prompt has none */
    public string $cachedInstructions = '';

    /** @var string The text of this call's case: the one message of the request */
    public string $caseText = '';

    /** A prompt sent whole as the message. */
    public static function withCaseTextOnly(string $caseText): static
    {
        $agentEvalHarnessPrompt = static::newInstance();
        $agentEvalHarnessPrompt->caseText = $caseText;
        return $agentEvalHarnessPrompt;
    }

    /** A prompt whose shared instructions ride the system prompt. */
    public static function withCachedInstructions(string $cachedInstructions, string $caseText): static
    {
        $agentEvalHarnessPrompt = static::newInstance();
        $agentEvalHarnessPrompt->cachedInstructions = $cachedInstructions;
        $agentEvalHarnessPrompt->caseText = $caseText;
        return $agentEvalHarnessPrompt;
    }
}
