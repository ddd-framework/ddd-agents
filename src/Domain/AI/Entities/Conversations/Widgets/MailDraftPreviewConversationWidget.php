<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The exact mail a send step carries, shown as one compact preview: the sender connection as a chip, recipients,
 * subject, the thread a reply answers, and the body (rendered as markdown, so a list or a small table reads as one).
 * Written by the mail tool and the connection gate only, never by the model. A proposal
 * ({@see StepProposalConversationWidget}, kind SEND):
 * - `sendMail` hands it to the gate as the step's typed proposal (`AgentConnectionOperation::$stepProposalWidget`). A
 *   step stored for the owner's click shows it BOUND to the stored step (`stepConfirmationId`, `contentHash`): Run
 *   ("Send") and Discard through the step-confirmation port; unattended it is bound to the approval request and waits;
 * - unbound, status DRAFT (the gate's preview when the owner confirms in words): the step waits for the owner's yes;
 *   the preview carries ONE send button whose click sends its label (the renderer's, in the owner's language) as the
 *   owner's message. That click, or the owner's own words, is the one confirmation; the tool-written row with the step's
 *   `contentHash` is the evidence that exactly this content was shown;
 * - status SENT: the mail went out (`sentAt`); no button;
 * - status SAVED: `draftMail` saved the mail as a draft in the mailbox (nothing was sent); `draftWebLink` opens it on
 *   the provider's page. Never a consent's evidence: only a DRAFT row is.
 * The life of a bound step (waiting, discarded, expired, failed, done) is the stored step's own state, read through the
 * step-confirmation port; "awaiting approval" is the binding to an approval request. Neither is a status of this block.
 */
class MailDraftPreviewConversationWidget extends StepProposalConversationWidget
{
    public const string WIDGET_TYPE = 'MailDraftPreview';

    public const string SUMMARY = 'The exact mail of a send step as one compact preview (to, subject, body) with one send button, the mail as sent, or a draft saved in the mailbox.';

    public const string WHEN_TO_USE = 'Written by the mail tool only: before a send that waits for the owner\'s yes, after a send, and after a draft was saved.';

    public const string OWNER_CONTROL = 'one send button (DRAFT); run and discard when bound to a stored step';

    public const array CHANGE_KINDS = [self::CHANGE_KIND_SEND];

    public const string CHANGE_KIND_SEND = 'SEND';

    public const string STATUS_DRAFT = 'DRAFT';
    public const string STATUS_SENT = 'SENT';
    public const string STATUS_SAVED = 'SAVED';

    /** @var string DRAFT (waits for the owner's yes), SENT or SAVED (a draft in the mailbox, nothing sent) */
    public string $status = self::STATUS_DRAFT;

    /** @var int The connection the mail goes through */
    public int $connectionId = 0;

    /** @var string The connection's sending address or name (kept for blocks written before the chip fields) */
    public string $from = '';

    /** @var string|null The connection's name as the owner knows it: the chip in the head */
    public ?string $connectionName = null;

    /** @var string|null The connection's sending address: shown in the chip beside the name */
    public ?string $connectionAddress = null;

    /** @var string|null The connection's provider (GOOGLE, IMAP, …): the chip's mark */
    public ?string $provider = null;

    /** @var string[] */
    public array $to = [];

    /** @var string[] */
    public array $cc = [];

    /** @var string[] */
    public array $bcc = [];

    public string $subject = '';

    /** @var string The body as written (markdown: lists and tables render) */
    public string $bodyText = '';

    /** @var string|null The subject of the thread a reply answers (read from `threadId` when the tool knew it); null for a new mail */
    public ?string $inReplyToSubject = null;

    /** @var string|null When the mail went out (ISO 8601 with offset); SENT only */
    public ?string $sentAt = null;

    /** @var string|null The saved draft on the provider's own page (https); SAVED only, null when the provider has none */
    public ?string $draftWebLink = null;

    /** @var string|null The send-as address when it is not the connection's own. Since 0.43.0 */
    public ?string $fromAddress = null;

    /**
     * @var array[] The files of the mail, each `{fileName, mimeType?, sizeBytes?, origin, originLabel?, fileReference}`
     *     (a picture in the text of the signature is left out). Since 0.43.0
     */
    public array $attachments = [];

    /** @var string|null The signature appended (its text form); null without one. Since 0.43.0 */
    public ?string $signatureText = null;

    /** @var string|null The forwarded mail quoted below (its head and text); null for no forward. Since 0.43.0 */
    public ?string $quotedText = null;

    /**
     * The preview of a mail step (`stepArguments->mailDraft`) in `$status`, from the operation's connection and content
     * hash; null for a step without a mail. The one place the gate and the mail tool build the preview: the connection's
     * chip, the thread a reply answers (taken over from the tool's own proposal on the operation) and, for SENT, the
     * moment it went out.
     */
    public static function forOperation(AgentConnectionOperation $agentConnectionOperation, string $status): ?static
    {
        $mailDraft = $agentConnectionOperation->stepArguments->mailDraft;
        if ($mailDraft === null) {
            return null;
        }
        $agentConnection = $agentConnectionOperation->agentConnection;
        $mailDraftPreviewWidget = static::forMailDraft(
            $mailDraft,
            (int)$agentConnection->id,
            (string)($agentConnection->externalAddress ?? $agentConnection->getLabel()),
            $agentConnectionOperation->getContentHash(),
            $status
        );
        $mailDraftPreviewWidget->connectionName = $agentConnection->getLabel();
        $mailDraftPreviewWidget->connectionAddress = $agentConnection->externalAddress;
        $mailDraftPreviewWidget->provider = $agentConnection->provider;
        $toolProposal = $agentConnectionOperation->stepProposalWidget;
        if ($toolProposal instanceof self) {
            $mailDraftPreviewWidget->inReplyToSubject = $toolProposal->inReplyToSubject;
        }
        if ($status === self::STATUS_SENT) {
            $mailDraftPreviewWidget->sentAt = (new DateTime())->format(DateTime::ATOM);
        }
        return $mailDraftPreviewWidget;
    }

    public static function forMailDraft(AgentConnectionMailDraft $mailDraft, int $connectionId, string $from, string $contentHash, string $status): static
    {
        $mailDraftPreviewWidget = new static();
        $mailDraftPreviewWidget->status = $status;
        $mailDraftPreviewWidget->changeKind = self::CHANGE_KIND_SEND;
        $mailDraftPreviewWidget->connectionId = $connectionId;
        $mailDraftPreviewWidget->from = $from;
        $mailDraftPreviewWidget->to = array_values($mailDraft->to);
        $mailDraftPreviewWidget->cc = array_values($mailDraft->cc);
        $mailDraftPreviewWidget->bcc = array_values($mailDraft->bcc);
        $mailDraftPreviewWidget->subject = $mailDraft->subject;
        $mailDraftPreviewWidget->bodyText = $mailDraft->bodyText;
        $mailDraftPreviewWidget->contentHash = $contentHash;
        $mailDraftPreviewWidget->fromAddress = $mailDraft->fromAddress;
        $mailDraftPreviewWidget->signatureText = $mailDraft->signatureText;
        $mailDraftPreviewWidget->quotedText = $mailDraft->quotedText !== null ? mb_substr($mailDraft->quotedText, 0, 4000) : null;
        foreach ($mailDraft->attachments?->getAttachedFiles()?->getElements() ?? [] as $draftAttachment) {
            $mailDraftPreviewWidget->attachments[] = array_filter([
                'fileName' => $draftAttachment->fileName,
                'mimeType' => $draftAttachment->mimeType,
                'sizeBytes' => $draftAttachment->sizeBytes,
                'origin' => $draftAttachment->origin,
                'originLabel' => $draftAttachment->originLabel,
                'fileReference' => $draftAttachment->fileReference,
            ], [static::class, 'isFilledField']);
        }
        return $mailDraftPreviewWidget;
    }

    /** A widget field that carries a value (array_filter callback: no closure) */
    public static function isFilledField(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }

    /** The preview as the owner reads it, for the consent decision's dialogue */
    public function buildReadableText(): string
    {
        $readableLines = ['Mail preview shown to the owner (' . $this->status . ')' . ($this->from !== '' ? ', from ' . $this->from : '') . ':'];
        if ($this->inReplyToSubject !== null && $this->inReplyToSubject !== '') {
            $readableLines[] = 'In reply to: ' . $this->inReplyToSubject;
        }
        $readableLines[] = 'To: ' . implode(', ', $this->to);
        if ($this->cc !== []) {
            $readableLines[] = 'Cc: ' . implode(', ', $this->cc);
        }
        if ($this->bcc !== []) {
            $readableLines[] = 'Bcc: ' . implode(', ', $this->bcc);
        }
        $readableLines[] = 'Subject: ' . $this->subject;
        $readableLines[] = $this->bodyText;
        if ($this->signatureText !== null) {
            $readableLines[] = 'Signature: ' . str_replace("
", ' | ', $this->signatureText);
        }
        if ($this->quotedText !== null) {
            $readableLines[] = 'Forwarded mail below.';
        }
        if ($this->attachments !== []) {
            $fileNames = [];
            foreach ($this->attachments as $attachment) {
                $fileNames[] = (string)($attachment['fileName'] ?? '');
            }
            $readableLines[] = count($this->attachments) . ' file(s) attached: ' . implode(', ', $fileNames);
        }
        if ($this->status === self::STATUS_DRAFT) {
            $readableLines[] = 'Under it one send button: it sends exactly this mail to ' . implode(', ', array_merge($this->to, $this->cc, $this->bcc)) . '.';
        }
        if ($this->status === self::STATUS_SAVED) {
            $readableLines[] = 'Saved as a draft in the mailbox; nothing was sent.';
        }
        return implode("\n", $readableLines);
    }

    /**
     * The stored step of Run ("Send") and Discard: only a DRAFT bound to a stored step shows them; a SENT or SAVED
     * preview shows no button. The one send button of an unbound DRAFT posts its label as the owner's message (a
     * confirmation in words), not a step click.
     */
    public function findOwnerStepConfirmationId(): ?int
    {
        return $this->status === self::STATUS_DRAFT ? parent::findOwnerStepConfirmationId() : null;
    }

    /** The mail's fields, flat beside the binding fields; the empty optional ones are left out. */
    protected function getProposalFields(): array
    {
        return [
            'status' => $this->status,
            'connectionId' => $this->connectionId,
            'from' => $this->from,
            'connectionName' => $this->connectionName,
            'connectionAddress' => $this->connectionAddress,
            'provider' => $this->provider,
            'to' => $this->to,
            'cc' => $this->cc === [] ? null : $this->cc,
            'bcc' => $this->bcc === [] ? null : $this->bcc,
            'subject' => $this->subject,
            'bodyText' => $this->bodyText,
            'inReplyToSubject' => $this->inReplyToSubject,
            'sentAt' => $this->sentAt,
            'draftWebLink' => $this->draftWebLink,
            'fromAddress' => $this->fromAddress,
            'attachments' => $this->attachments === [] ? null : $this->attachments,
            'signatureText' => $this->signatureText,
            'quotedText' => $this->quotedText,
        ];
    }
}
