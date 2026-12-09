<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Traits\Serializer\Attributes\HidePropertyOnSystemSerialization;

/**
 * A mail the agent drafts or sends: exactly what a person approves.
 */
class AgentConnectionMailDraft extends ValueObject
{
    /** @var string[] */
    public array $to = [];
    /** @var string[] */
    public array $cc = [];
    /** @var string[] */
    public array $bcc = [];
    public string $subject = '';
    public string $bodyText = '';
    /** @var string|null The thread a reply belongs to */
    public ?string $threadId = null;
    /** @var string|null The Message-ID header of the mail answered */
    public ?string $inReplyToInternetMessageId = null;
    /** @var string|null An existing draft that is sent */
    public ?string $draftId = null;

    /**
     * Every field below is null unless set (left out of the stored form, so the content hash of a mail without them
     * stays what it was before 0.43.0).
     */

    /** @var string|null The send-as address the mail goes out from; null = the connection's own address. Since 0.43.0 */
    public ?string $fromAddress = null;

    /** @var AgentConnectionMailDraftAttachments|null The files of the mail (facts only, never bytes). Since 0.43.0 */
    public ?AgentConnectionMailDraftAttachments $attachments = null;

    /** @var int|null The signature version appended (AgentConnectionMailSignatureVersion); null = none. Since 0.43.0 */
    public ?int $signatureVersionId = null;

    /** @var string|null The text form of the appended signature, exactly as it is sent. Since 0.43.0 */
    public ?string $signatureText = null;

    /** @var string|null The HTML form of the appended signature (sanitised, built by the package). Since 0.43.0 */
    public ?string $signatureHtml = null;

    /** @var string|null The mail this one forwards (its message id). Since 0.43.0 */
    public ?string $forwardOfMessageId = null;

    /** @var string|null The forwarded mail as quoted text below the signature (its head and text). Since 0.43.0 */
    public ?string $quotedText = null;

    /** @var AgentConnectionMailUploads|null The bytes of the files, set right before the provider call; never stored */
    #[HidePropertyOnSystemSerialization]
    protected ?AgentConnectionMailUploads $uploads = null;

    /** Sets the bytes of the files right before the provider call (never stored, never part of the hash) */
    public function setUploads(?AgentConnectionMailUploads $mailUploads): static
    {
        $this->uploads = $mailUploads;
        return $this;
    }

    public function getUploads(): ?AgentConnectionMailUploads
    {
        return $this->uploads;
    }

    public function hasAttachments(): bool
    {
        return $this->attachments !== null && $this->attachments->count() > 0;
    }

    /**
     * The text part as it is sent: the body, the signature once (`-- ` line and its text form), then the forwarded
     * mail. A body without signature and quote is returned as written.
     */
    public function buildTextBody(): string
    {
        $textBody = $this->bodyText;
        if ($this->signatureText !== null && trim($this->signatureText) !== '') {
            $textBody = rtrim($textBody) . "\n\n-- \n" . trim($this->signatureText);
        }
        if ($this->quotedText !== null && trim($this->quotedText) !== '') {
            $textBody = rtrim($textBody) . "\n\n" . $this->quotedText;
        }
        return $textBody;
    }
    /** @return string[] every recipient, lower case */
    public function getAllRecipients(): array
    {
        $recipients = [];
        foreach ([...$this->to, ...$this->cc, ...$this->bcc] as $address) {
            $recipients[] = mb_strtolower(trim($address));
        }
        return array_values(array_unique($recipients));
    }

    /** The exact content as a person reads it, the base of the content hash */
    public function describeForApproval(): string
    {
        $lines = ['To: ' . implode(', ', $this->to)];
        if ($this->cc !== []) {
            $lines[] = 'Cc: ' . implode(', ', $this->cc);
        }
        if ($this->bcc !== []) {
            $lines[] = 'Bcc: ' . implode(', ', $this->bcc);
        }
        if ($this->fromAddress !== null && $this->fromAddress !== '') {
            array_unshift($lines, 'From: ' . $this->fromAddress);
        }
        $lines[] = 'Subject: ' . $this->subject;
        $lines[] = '';
        $lines[] = $this->bodyText;
        if ($this->signatureText !== null && trim($this->signatureText) !== '') {
            $lines[] = '';
            $lines[] = 'Signature: ' . str_replace("\n", ' | ', trim($this->signatureText));
        }
        if ($this->quotedText !== null && trim($this->quotedText) !== '') {
            $lines[] = '';
            $lines[] = 'Forwarded below: ' . mb_substr(str_replace("\n", ' ', trim($this->quotedText)), 0, 200);
        }
        $attachedFiles = $this->attachments?->getAttachedFiles();
        if ($attachedFiles !== null && $attachedFiles->count() > 0) {
            $lines[] = '';
            $lines[] = 'Attachments (' . $attachedFiles->count() . '):';
            foreach ($attachedFiles->getElements() as $attachment) {
                $lines[] = '- ' . $attachment->describeForApproval();
            }
        }
        return implode("\n", $lines);
    }
}
