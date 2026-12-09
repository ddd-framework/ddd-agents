<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * What one tool call worked on, as a reader names it: a web address, a file, a folder, a record, a chat channel, a
 * mailbox or a command ({@see ToolCallOutcome::$target}). An address keeps only host and path
 * ({@see ToolCallOutcomeText::shortenAddress()}).
 *
 * @phpstan-consistent-constructor
 */
class ToolCallOutcomeTarget extends ValueObject
{
    public const string KIND_URL = 'URL';
    public const string KIND_FILE = 'FILE';
    public const string KIND_FOLDER = 'FOLDER';
    public const string KIND_RECORD = 'RECORD';
    public const string KIND_CHANNEL = 'CHANNEL';
    public const string KIND_MAILBOX = 'MAILBOX';
    public const string KIND_COMMAND = 'COMMAND';

    /** @var string[] */
    public const array KINDS = [
        self::KIND_URL, self::KIND_FILE, self::KIND_FOLDER, self::KIND_RECORD, self::KIND_CHANNEL, self::KIND_MAILBOX, self::KIND_COMMAND,
    ];

    /** The target in words: `example.com`, `logo.svg`, `#int-support` */
    public string $label = '';

    /** One of the KIND_* constants */
    #[Choice(choices: self::KINDS)]
    public string $kind = self::KIND_RECORD;

    /** An optional reference the view may link: a drive path, a record id; never a secret, never a query string */
    public ?string $reference = null;

    public static function of(string $kind, string $label, ?string $reference = null): static
    {
        $toolCallOutcomeTarget = new static();
        $toolCallOutcomeTarget->kind = in_array($kind, self::KINDS, true) ? $kind : self::KIND_RECORD;
        $toolCallOutcomeTarget->label = $kind === self::KIND_URL
            ? (string)ToolCallOutcomeText::shortenAddress($label)
            : (string)ToolCallOutcomeText::shorten($label);
        $toolCallOutcomeTarget->reference = $kind === self::KIND_URL
            ? ToolCallOutcomeText::shortenAddress($reference)
            : ToolCallOutcomeText::shorten($reference);
        return $toolCallOutcomeTarget;
    }

    /** A web address: host and path only */
    public static function url(string $address): static
    {
        return static::of(self::KIND_URL, $address);
    }
}
