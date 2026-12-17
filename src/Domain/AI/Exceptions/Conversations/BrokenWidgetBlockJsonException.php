<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Conversations;

use RuntimeException;
use Throwable;

/**
 * An accepted final text of the agent carries widget blocks whose JSON does not read, also after the loop's one repair
 * signal: the chat shows "could not be shown" in their place. Never thrown — the loop logs it to the issues log
 * ({@see \DDD\Domain\AI\Services\Conversations\Agent\AIConversationTurnSignalsService::bounceCandidateTextOnBrokenWidgetJson()})
 * and stores the answer as written. The message names the conversation, the widget types and the errors, never the JSON.
 */
class BrokenWidgetBlockJsonException extends RuntimeException
{
    /**
     * @param string[] $brokenBlockLines one line per broken block: its place, its widget type and its error
     */
    public function __construct(public readonly int $conversationId, public readonly array $brokenBlockLines, ?Throwable $previous = null)
    {
        parent::__construct(
            'Widget block JSON still broken after the repair signal in conversation ' . $conversationId . ': ' . implode(' ', $brokenBlockLines),
            0,
            $previous
        );
    }
}
