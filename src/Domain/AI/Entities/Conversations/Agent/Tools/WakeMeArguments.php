<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The arguments of one `wake_me` call: after how many seconds the agent is woken and the note it reads then (cleaned
 * like an owner's text, cut to {@see self::NOTE_MAX_LENGTH}). Read once from the call; the limits are checked by the
 * dispatch ({@see WakeMeTool}).
 *
 * @phpstan-consistent-constructor
 */
class WakeMeArguments extends ValueObject
{
    /** @var int The shortest pause */
    public const int IN_SECONDS_MIN = 10;

    /** @var int The longest note */
    public const int NOTE_MAX_LENGTH = 200;

    /** @var int|null Seconds until the wake-up; null when the call carries no whole number */
    public ?int $inSeconds = null;

    /** @var string The note, trimmed; empty when the call carries none */
    public string $note = '';

    /** @param array<string, mixed> $arguments */
    public static function fromToolCallArguments(array $arguments): static
    {
        $wakeMeArguments = new static();
        $inSecondsArgument = $arguments['inSeconds'] ?? null;
        if (is_int($inSecondsArgument)) {
            $wakeMeArguments->inSeconds = $inSecondsArgument;
        } elseif (is_string($inSecondsArgument) && preg_match('/^\s*(\d+)\s*$/', $inSecondsArgument, $numberMatch) === 1) {
            $wakeMeArguments->inSeconds = (int)$numberMatch[1];
        }
        $noteArgument = $arguments['note'] ?? null;
        $wakeMeArguments->note = is_string($noteArgument)
            ? trim(mb_substr(AIConversationMessage::sanitizeUserText($noteArgument), 0, self::NOTE_MAX_LENGTH))
            : '';
        return $wakeMeArguments;
    }
}
