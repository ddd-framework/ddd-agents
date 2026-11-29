<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * DEBUG: the facts of one model call, from the row that carries its usage and its request snapshot.
 */
class AgentTraceModelCall extends ValueObject
{
    /** @var string The model issued tool calls */
    public const string STOP_REASON_TOOL_CALLS = 'toolCalls';

    /** @var string The model ended with text */
    public const string STOP_REASON_ANSWER = 'answer';

    /** @var string The model issued no call and wrote no text */
    public const string STOP_REASON_EMPTY = 'empty';

    /** @var int Tool names of one call in the trace at most */
    public const int MAX_TOOL_NAMES = 40;

    /** @var string|null The model of the call */
    public ?string $modelName = null;

    /** @var string|null The reasoning effort the call was sent with */
    public ?string $reasoningEffort = null;

    /** @var string|null The wire API of the call */
    public ?string $wireApi = null;

    /** @var int|null Input tokens */
    public ?int $inputTokens = null;

    /** @var int|null Output tokens */
    public ?int $outputTokens = null;

    /** @var int|null Input tokens the provider served from its cache */
    public ?int $cachedInputTokens = null;

    /** @var int|null Input tokens the provider wrote to its cache */
    public ?int $cacheWriteTokens = null;

    /** @var float|null The share of the input tokens served from the cache, 0–100 */
    public ?float $cachePercent = null;

    /** @var float|null What the call cost */
    public ?float $costInUSD = null;

    /** @var int|null Tokens the model spent reasoning, when the provider reported them */
    public ?int $reasoningTokens = null;

    /** @var string|null The forced tool choice of the call (`none` = a step without tools); null = the model chose */
    public ?string $forceToolChoice = null;

    /** @var int|null The provider call itself */
    public ?int $providerCallMs = null;

    /** @var int|null The loop's own time around the call (everything but the provider call) */
    public ?int $loopOverheadMs = null;

    /** @var bool Whether the whole sent payload of the call is stored (else it can only be rebuilt) */
    public bool $hasStoredPayload = false;

    /** @var bool Whether the raw response of the call is stored */
    public bool $hasStoredRawResponse = false;

    /**
     * @var int|null The id of the message to ask the context composition and the sent payload of THIS call with: the
     *     row the call produced, which carries its usage (the first tool-call row of the step, or the answer)
     */
    public ?int $contextMessageId = null;

    /** @var int|null The number of the call among the model calls of its turn, from 1 */
    public ?int $callNumberInTurn = null;

    /** @var int|null How long the call took (the provider call when measured, else the generation time) */
    public ?int $durationMs = null;

    /** @var int|null Input tokens the context of the call held */
    public ?int $contextTokens = null;

    /** @var int Tool calls the model issued in this call; 0 = it answered with text */
    public int $toolCallCount = 0;

    /** @var string[] The tools of those calls, in order: the real tools, also when called through `call_tool` */
    public array $toolNames = [];

    /** @var bool Whether the call wrote text for the reader of the conversation */
    public bool $producedAnswerText = false;

    /**
     * @var string|null How the call ended, derived from what it produced (the provider's own finish reason is not
     *     stored): one of the STOP_REASON_* constants
     */
    public ?string $stopReason = null;

    /** @var string|null How the tools of a loaded skill reached the model at this call, when stored */
    public ?string $toolDelivery = null;

    /** @var string|null The skill loading strategy of the call, when stored */
    public ?string $skillLoadingStrategy = null;

    /** @var int[]|null The parts of the loop's own time around the call, by part (`preCall`, `schemas`, `contextBuild`, `wire`, `egress`, `snapshot`) */
    public ?array $loopOverheadPartsMs = null;

    /** @var int|null Failed attempts of the call before the one that answered, when stored */
    public ?int $retryCount = null;
}
