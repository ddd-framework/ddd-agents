<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The bytes of one mail attachment as an adapter read them
 * ({@see \DDD\Domain\AI\Services\Connections\Adapters\MailAgentConnectionAdapter::readMailAttachment()}), with the
 * listing of the attachment and the labels and subject of its mail (the gate checks the labels against the reach's
 * boundary). Everything here is foreign: the name and type in `$attachment` are the sender's words, the bytes are
 * measured by the reader, never trusted. The bytes are never serialized; read them with {@see getContent()}.
 */
class AgentConnectionMailAttachmentContent extends ValueObject
{
    /** @var AgentConnectionMailAttachment The attachment as the mail lists it (part id, name, declared type and size) */
    public AgentConnectionMailAttachment $attachment;

    /** @var string The provider's id of the mail that carries the attachment */
    public string $messageId = '';

    /** @var string[] The labels (folders) of that mail; empty when the provider has none (IMAP) */
    public array $messageLabels = [];

    /** @var string The subject of that mail (the sender's words) */
    public string $messageSubject = '';

    /** @var string The bytes, decoded from the transfer encoding */
    protected string $content = '';

    /** @param string[] $messageLabels */
    public static function fromAttachmentAndContent(
        AgentConnectionMailAttachment $mailAttachment,
        string $messageId,
        string $content,
        array $messageLabels = [],
        string $messageSubject = ''
    ): static {
        $mailAttachmentContent = new static();
        $mailAttachmentContent->attachment = $mailAttachment;
        $mailAttachmentContent->messageId = $messageId;
        $mailAttachmentContent->content = $content;
        $mailAttachmentContent->messageLabels = array_values(array_map('strval', $messageLabels));
        $mailAttachmentContent->messageSubject = $messageSubject;
        return $mailAttachmentContent;
    }

    /** The refusal of an attachment over the reader's cap: nothing is cut, the attachment is not read */
    public static function buildTooLargeText(string $fileName, int $maximumBytes): string
    {
        return sprintf('The attachment "%s" is larger than %d bytes, the most that is read here; it was not read.', mb_substr($fileName, 0, 120), $maximumBytes);
    }

    public function getContent(): string
    {
        return $this->content;
    }

    /** The size of the bytes read, measured */
    public function getSizeBytes(): int
    {
        return strlen($this->content);
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->messageId . ':' . $this->attachment->attachmentId);
    }
}
