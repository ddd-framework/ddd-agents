<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Delegation;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The tokens of model calls as their rows store them, added up: of a whole child conversation, or of one run of a
 * sub-agent ({@see DelegationSubAgentRecord::buildTokensOfCurrentRun()}). The three counts are the sums of the
 * rows' `inputTokens`, `outputTokens` and `cachedInputTokens`.
 *
 * @phpstan-consistent-constructor
 */
class DelegationSubAgentRunTokens extends ValueObject
{
    public int $inputTokens = 0;

    public int $outputTokens = 0;

    public int $cachedInputTokens = 0;

    /**
     * @param int $inputTokens
     * @param int $outputTokens
     * @param int $cachedInputTokens
     * @return static
     */
    public static function of(int $inputTokens, int $outputTokens, int $cachedInputTokens): static
    {
        $delegationSubAgentRunTokens = new static();
        $delegationSubAgentRunTokens->inputTokens = max(0, $inputTokens);
        $delegationSubAgentRunTokens->outputTokens = max(0, $outputTokens);
        $delegationSubAgentRunTokens->cachedInputTokens = max(0, $cachedInputTokens);
        return $delegationSubAgentRunTokens;
    }

    /**
     * The tokens of the rows a conversation holds in memory: for a conversation that was never stored.
     *
     * @param AIConversationMessages|null $messages
     * @return static
     */
    public static function ofLoadedMessages(?AIConversationMessages $messages): static
    {
        $inputTokens = 0;
        $outputTokens = 0;
        $cachedInputTokens = 0;
        foreach ($messages?->getElements() ?? [] as $message) {
            $inputTokens += (int)($message->inputTokens ?? 0);
            $outputTokens += (int)($message->outputTokens ?? 0);
            $cachedInputTokens += (int)($message->cachedInputTokens ?? 0);
        }
        return static::of($inputTokens, $outputTokens, $cachedInputTokens);
    }
}
