<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One mail as an adapter reads it. Text written by others: untrusted content.
 */
class AgentConnectionMailMessage extends ValueObject
{
    public string $messageId = '';
    public ?string $threadId = null;
    /** @var string|null The RFC 5322 Message-ID header, for replies */
    public ?string $internetMessageId = null;
    /** @var string The From header as sent (display name and address) */
    public string $from = '';
    /** @var string|null The display name of the From header ("Anna Example" of `Anna Example <anna@example.org>`); null without one */
    public ?string $fromName = null;
    /** @var string[] */
    public array $to = [];
    /** @var string[] */
    public array $cc = [];
    public string $subject = '';
    public string $snippet = '';
    /** @var string|null The plain-text body (only when the message was read, not in a search) */
    public ?string $bodyText = null;
    public ?DateTime $sentAt = null;
    /** @var string[] Labels or folders */
    public array $labels = [];
    public bool $isDraft = false;

    /** @var bool Whether the mailbox marks the mail unread (Gmail label UNREAD, IMAP without `\Seen`) */
    public bool $isUnread = false;

    /**
     * @var bool Whether the mail carries attachments. A read lists them in {@see $attachments}; a search may know only
     * this (the headers say `multipart/mixed`) and leave the list empty.
     */
    public bool $hasAttachments = false;

    /** @var AgentConnectionMailAttachments The attachments the provider lists (name, type, size; never the bytes) */
    public AgentConnectionMailAttachments $attachments;

    /** @var string|null The mail on the provider's own page (Gmail); null where the provider has none (IMAP) */
    public ?string $webLink = null;

    /**
     * @var bool Whether the receiving server authenticated the sender (Authentication-Results: dmarc=pass, or dkim=pass
     * with a signing domain aligned to the From domain). A From header alone is forgeable; anything that acts on who
     * sent a mail (a trigger) requires this.
     */
    public bool $senderAuthenticated = false;

    /**
     * @var bool The mail carries the header the package writes into every mail it composes
     *     ({@see \DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMimeMessageBuilder::COMPOSED_BY_AGENT_HEADER}):
     *     a signature derivation leaves it out (the owner did not write it). Since 0.41.0
     */
    public bool $isComposedByAgent = false;

    public function __construct()
    {
        $this->attachments = new AgentConnectionMailAttachments();
        parent::__construct();
    }

    /** Sets the From header and the display name it carries. */
    public function applyFromHeader(string $fromHeader): static
    {
        $this->from = trim($fromHeader);
        $this->fromName = static::readDisplayName($this->from);
        return $this;
    }

    /** Adds one listed attachment; the mail then has attachments. */
    public function addAttachment(AgentConnectionMailAttachment $mailAttachment): static
    {
        $this->attachments->add($mailAttachment);
        $this->hasAttachments = true;
        return $this;
    }

    /** The address of the From header (`anna@example.org` of `Anna Example <anna@example.org>`), lower case kept as sent */
    public function getFromAddress(): string
    {
        return static::readAddress($this->from);
    }

    /** The display name of an address header (`"Anna Example" <anna@example.org>` → `Anna Example`); null without one. */
    public static function readDisplayName(string $addressHeader): ?string
    {
        if (preg_match('/^\s*(.*?)\s*<[^<>]*>\s*$/u', $addressHeader, $headerMatch) !== 1) {
            return null;
        }
        $displayName = trim(trim($headerMatch[1]), "\"' \t");
        return $displayName !== '' ? $displayName : null;
    }

    /** The address of an address header (inside the angle brackets, else the whole header trimmed). */
    public static function readAddress(string $addressHeader): string
    {
        if (preg_match('/<([^<>]*)>\s*$/u', $addressHeader, $headerMatch) === 1) {
            return trim($headerMatch[1]);
        }
        return trim($addressHeader);
    }

    /** A text cut to at most `$maximumCharacters` characters, the cut marked with an ellipsis. Pure. */
    public static function cutText(string $text, int $maximumCharacters): string
    {
        if (mb_strlen($text) <= $maximumCharacters) {
            return $text;
        }
        return rtrim(mb_substr($text, 0, max(0, $maximumCharacters - 1))) . '…';
    }
}
