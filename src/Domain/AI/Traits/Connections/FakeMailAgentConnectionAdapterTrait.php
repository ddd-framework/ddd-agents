<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Traits\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachmentContent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailLabel;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailLabels;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessage;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailSendAsAddress;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailSendAsAddresses;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionMailAttachmentTooLargeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\RecordedRuns\RecordedRunClockAndIdSources;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeMailSearchQuery;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMailAttachmentFileName;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMimeMessageBuilder;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The mail side of the fake adapter: reads the fixture's mails, records drafts and sends. The using class provides
 * `world()`, `recordStep()` and `fill()`.
 *
 * Fixture keys of a mail: the properties of {@see AgentConnectionMailMessage} (`messageId`, `threadId`, `from`,
 * `fromName`, `to`, `cc`, `subject`, `snippet`, `bodyText`, `sentAt`, `labels`, `isUnread`, `webLink`,
 * `senderAuthenticated` …) and `attachments`: a list of `{attachmentId?, fileName?, contentDispositionHeader?,
 * contentTypeHeader?, mimeType?, sizeBytes?, content?, contentBase64?}` (`content` the bytes as text, `contentBase64`
 * binary bytes; an attachment without either has no bytes and reads as missing, {@see readMailAttachment()}). The name
 * is chosen as Gmail's adapter does: the `filename` of `contentDispositionHeader` (a raw header value, RFC 2231
 * decoded), else the `name` of `contentTypeHeader`, else `fileName` (the provider's name; generic ones such as
 * `attachment` count as missing); an attachment without any name is not listed. Without
 * `fromName` the display name comes from `from`; without `isUnread` the label UNREAD decides. Without a readable
 * `sentAt` a mail gets a stable date before the fixture clock ({@see findFixtureMailsWithSentAt()}), as every mail of a
 * real mailbox has one (its Date header); a sent mail is dated at the clock. A search reads the Gmail
 * operators of the Mail skill ({@see FakeMailSearchQuery}); a thread read hands each body cut to the real adapters'
 * limit ({@see GoogleAgentConnectionAdapter::MAXIMUM_BODY_CHARACTERS}).
 */
trait FakeMailAgentConnectionAdapterTrait
{
    /** @var int The distance of two fixture mails without `sentAt` ({@see findFixtureMailsWithSentAt()}) */
    public const int DERIVED_SENT_AT_STEP_SECONDS = 3600;

    /** @var array<string, string> The system labels of a fixture without `mailLabels` (id => name), as Gmail names them */
    public const array DEFAULT_FIXTURE_MAIL_LABELS = ['INBOX' => 'INBOX', 'SENT' => 'SENT', 'IMPORTANT' => 'IMPORTANT', 'STARRED' => 'STARRED'];

    /**
     * The fixture's `mailLabels` (a list of `{labelId, name, labelType?}`), else the system labels and every label a
     * fixture mail carries
     */
    public function listMailLabels(): AgentConnectionMailLabels
    {
        $mailLabels = new AgentConnectionMailLabels();
        $fixtureLabels = static::world()['mailLabels'] ?? null;
        if (is_array($fixtureLabels)) {
            foreach ($fixtureLabels as $fixtureLabel) {
                if (is_array($fixtureLabel)) {
                    $mailLabel = static::fill(new AgentConnectionMailLabel(), $fixtureLabel);
                    $mailLabels->add($mailLabel);
                }
            }
            return $mailLabels;
        }
        $namesById = static::DEFAULT_FIXTURE_MAIL_LABELS;
        foreach (array_filter(static::world()['mails'] ?? [], 'is_array') as $mail) {
            foreach ((array)($mail['labels'] ?? []) as $labelId) {
                $namesById[(string)$labelId] ??= (string)$labelId;
            }
        }
        foreach ($namesById as $labelId => $name) {
            $mailLabel = new AgentConnectionMailLabel();
            $mailLabel->labelId = (string)$labelId;
            $mailLabel->name = $name;
            $mailLabel->labelType = array_key_exists((string)$labelId, static::DEFAULT_FIXTURE_MAIL_LABELS) || strtoupper((string)$labelId) === (string)$labelId
                ? AgentConnectionMailLabel::TYPE_SYSTEM : AgentConnectionMailLabel::TYPE_USER;
            $mailLabels->add($mailLabel);
        }
        return $mailLabels;
    }

    /**
     * The fixture's mails that match the Gmail query, newest first in fixture order: the operators the Mail skill
     * teaches are evaluated ({@see FakeMailSearchQuery}), an unknown operator is dropped.
     */
    public function searchMail(string $query, int $maximumResults): AgentConnectionMailMessages
    {
        $mailMessages = new AgentConnectionMailMessages();
        $mailSearchQuery = new FakeMailSearchQuery($query, RecordedRunClockAndIdSources::readNow());
        foreach (array_reverse($this->findFixtureMailsWithSentAt()) as $mail) {
            $mailMessage = $this->toMailMessage($mail);
            if ($mailSearchQuery->matches($mailMessage)) {
                $mailMessage->bodyText = null;
                $mailMessages->add($mailMessage);
            }
            if ($mailMessages->count() >= $maximumResults) {
                break;
            }
        }
        return $mailMessages;
    }

    public function readMailThread(string $threadId): AgentConnectionMailMessages
    {
        $mailMessages = new AgentConnectionMailMessages();
        foreach ($this->findFixtureMailsWithSentAt() as $mail) {
            if (($mail['threadId'] ?? $mail['messageId'] ?? '') === $threadId) {
                $addedElement = $this->toMailMessage($mail);
                $mailMessages->add($addedElement);
            }
        }
        if ($mailMessages->count() === 0) {
            throw new AgentConnectionRefusedException("No mail thread $threadId in this mailbox.");
        }
        return $mailMessages;
    }

    /**
     * The fixture's mails with the label SENT, newest first, with their text; `isComposedByAgent` of a fixture mail (or
     * a mail this adapter sent) marks one the package composed. Since 0.43.0
     */
    public function readSentMails(int $maximumResults): AgentConnectionMailMessages
    {
        $mailMessages = new AgentConnectionMailMessages();
        foreach (array_reverse($this->findFixtureMailsWithSentAt()) as $mail) {
            if (!in_array('SENT', (array)($mail['labels'] ?? []), true)) {
                continue;
            }
            $sentMail = $this->toMailMessage($mail);
            $mailMessages->add($sentMail);
            if ($mailMessages->count() >= $maximumResults) {
                break;
            }
        }
        return $mailMessages;
    }

    /**
     * The fixture's `sendAs` list (`address`, `displayName`, `isPrimary`, `isDefault`, `signatureHtml`); without one the
     * connection's own address, primary and default, without a signature. Since 0.43.0
     */
    public function listSendAsAddresses(): AgentConnectionMailSendAsAddresses
    {
        $sendAsAddresses = new AgentConnectionMailSendAsAddresses();
        foreach ((array)(static::world()['sendAs'] ?? []) as $sendAs) {
            if (is_array($sendAs) && trim((string)($sendAs['address'] ?? '')) !== '') {
                $sendAsAddress = AgentConnectionMailSendAsAddress::of(
                    (string)$sendAs['address'],
                    isset($sendAs['displayName']) ? (string)$sendAs['displayName'] : null,
                    (bool)($sendAs['isPrimary'] ?? false),
                    (bool)($sendAs['isDefault'] ?? false),
                    isset($sendAs['signatureHtml']) ? (string)$sendAs['signatureHtml'] : null
                );
                $sendAsAddresses->add($sendAsAddress);
            }
        }
        if ($sendAsAddresses->count() === 0 && trim((string)($this->agentConnection?->externalAddress ?? '')) !== '') {
            $ownAddress = AgentConnectionMailSendAsAddress::of((string)$this->agentConnection->externalAddress, null, true, true);
            $sendAsAddresses->add($ownAddress);
        }
        return $sendAsAddresses;
    }

    /** Records `MAIL:SIGNATURE` and keeps the signature in the world's `sendAs` list. Since 0.43.0 */
    public function updateSendAsSignature(string $address, string $signatureHtml): void
    {
        $address = mb_strtolower(trim($address));
        if ($this->listSendAsAddresses()->findByAddress($address) === null) {
            throw new AgentConnectionRefusedException("The mailbox does not send as $address.");
        }
        $this->recordStep('MAIL:SIGNATURE', (object)['address' => $address, 'signatureHtml' => $signatureHtml], 'signature-');
        $sendAsList = array_values(array_filter((array)(static::world()['sendAs'] ?? []), 'is_array'));
        $isKnown = false;
        foreach ($sendAsList as $sendAsIndex => $sendAs) {
            if (mb_strtolower(trim((string)($sendAs['address'] ?? ''))) === $address) {
                $sendAsList[$sendAsIndex]['signatureHtml'] = $signatureHtml;
                $isKnown = true;
            }
        }
        if (!$isKnown) {
            $sendAsList[] = ['address' => $address, 'isPrimary' => true, 'isDefault' => true, 'signatureHtml' => $signatureHtml];
        }
        static::$world['sendAs'] = $sendAsList;
    }

    /**
     * The bytes of one fixture attachment (`content` or `contentBase64`), looked up by the mail's `messageId` and the
     * attachment's id in its listing; null when the mail, the attachment or its bytes are missing. The cap is checked
     * against the fixture's `sizeBytes` before and against the bytes after.
     */
    public function readMailAttachment(string $messageId, string $attachmentId, int $maximumBytes): ?AgentConnectionMailAttachmentContent
    {
        foreach ($this->findFixtureMailsWithSentAt() as $mail) {
            if ((string)($mail['messageId'] ?? '') !== $messageId) {
                continue;
            }
            $mailMessage = $this->toMailMessage($mail);
            $listedAttachments = is_array($mail['attachments'] ?? null) ? array_values($mail['attachments']) : [];
            foreach ($listedAttachments as $attachmentIndex => $listedAttachment) {
                if (!is_array($listedAttachment) || (string)($listedAttachment['attachmentId'] ?? (string)($attachmentIndex + 1)) !== $attachmentId) {
                    continue;
                }
                $mailAttachment = $mailMessage->attachments->getByUniqueKey(AgentConnectionMailAttachment::uniqueKeyStatic($attachmentId));
                if (!$mailAttachment instanceof AgentConnectionMailAttachment) {
                    return null;
                }
                if ($mailAttachment->isKnownToBeLargerThan($maximumBytes)) {
                    throw new AgentConnectionMailAttachmentTooLargeException(AgentConnectionMailAttachmentContent::buildTooLargeText($mailAttachment->fileName, $maximumBytes));
                }
                $content = $this->readFixtureAttachmentBytes($listedAttachment);
                if ($content === false) {
                    return null;
                }
                if (strlen($content) > $maximumBytes) {
                    throw new AgentConnectionMailAttachmentTooLargeException(AgentConnectionMailAttachmentContent::buildTooLargeText($mailAttachment->fileName, $maximumBytes));
                }
                return AgentConnectionMailAttachmentContent::fromAttachmentAndContent($mailAttachment, $messageId, $content, $mailMessage->labels, $mailMessage->subject);
            }
            return null;
        }
        return null;
    }

    /**
     * The bytes of one fixture attachment (`contentBase64`, else `content`); false when it has none. The fake's
     * counterpart of the provider's byte fetch.
     *
     * @param array<string, mixed> $listedAttachment
     */
    protected function readFixtureAttachmentBytes(array $listedAttachment): string|false
    {
        return match (true) {
            isset($listedAttachment['contentBase64']) => base64_decode((string)$listedAttachment['contentBase64'], true),
            isset($listedAttachment['content']) => (string)$listedAttachment['content'],
            default => false,
        };
    }

    /**
     * Records the draft as the step `MAIL:DRAFT`. Since 0.43.0 the MIME text is built as the real adapters build it (a
     * draft with files whose bytes were not read is refused there) and the files' bytes are recorded by name, type,
     * size and sha256 under `uploads`.
     */
    public function createMailDraft(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult
    {
        AgentConnectionMimeMessageBuilder::build($mailDraft, (string)($this->agentConnection?->externalAddress ?? ''), null, true);
        return $this->recordStep('MAIL:DRAFT', $this->buildRecordedMailPayload($mailDraft), 'draft-');
    }

    public function sendMail(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult
    {
        AgentConnectionMimeMessageBuilder::build($mailDraft, (string)($this->agentConnection?->externalAddress ?? ''));
        $sendResult = $this->recordStep('MAIL:SEND', $this->buildRecordedMailPayload($mailDraft), 'sent-');
        $sentAttachments = [];
        foreach ($mailDraft->getUploads()?->getElements() ?? [] as $uploadIndex => $mailUpload) {
            $sentAttachments[] = [
                'attachmentId' => (string)($uploadIndex + 1), 'fileName' => $mailUpload->fileName, 'mimeType' => $mailUpload->contentType,
                'contentBase64' => base64_encode($mailUpload->getContent()), 'isInline' => $mailUpload->isInlinePicture(), 'contentId' => $mailUpload->contentId,
            ];
        }
        static::$world['mails'][] = [
            'messageId' => $sendResult->externalId, 'threadId' => $mailDraft->threadId ?? $sendResult->externalId,
            'from' => (string)($mailDraft->fromAddress ?? $this->agentConnection?->externalAddress ?? 'me'), 'to' => $mailDraft->to, 'subject' => $mailDraft->subject,
            'bodyText' => $mailDraft->buildTextBody(), 'labels' => ['SENT'], 'sentAt' => RecordedRunClockAndIdSources::readNow()->format(DATE_ATOM),
            'attachments' => $sentAttachments, 'isComposedByAgent' => true,
        ];
        return $sendResult;
    }

    /**
     * The recorded form of a draft or send: the draft's stored form and, when it carries files, their bytes as facts
     * (name, type, size, sha256, Content-ID), never the bytes
     *
     * @return mixed
     */
    protected function buildRecordedMailPayload(AgentConnectionMailDraft $mailDraft): mixed
    {
        $payload = $mailDraft->toObject(false);
        $mailUploads = $mailDraft->getUploads();
        if ($mailUploads === null || $mailUploads->count() === 0 || !is_object($payload)) {
            return $payload;
        }
        $uploadFacts = [];
        foreach ($mailUploads->getElements() as $mailUpload) {
            $uploadFacts[] = (object)[
                'fileName' => $mailUpload->fileName, 'contentType' => $mailUpload->contentType, 'sizeBytes' => $mailUpload->getSizeBytes(),
                'sha256' => hash('sha256', $mailUpload->getContent()), 'contentId' => $mailUpload->contentId,
            ];
        }
        $payload->uploads = $uploadFacts;
        return $payload;
    }

    /**
     * The fixture's mails in fixture order, each with a `sentAt`: a mail without a readable one is dated before the
     * fixture clock ({@see RecordedRunClockAndIdSources::readNow()}, cut to the full hour so that the dates hold within
     * a run), one {@see DERIVED_SENT_AT_STEP_SECONDS} apart in fixture order, counted back from the fixture's own mail
     * count ({@see findFixtureMailCount()}, before any mail this adapter sends, so a sent mail moves none of them): the
     * last fixture mail is the newest, an hour before the clock's hour, as the search lists them (newest first in
     * fixture order). The mails this adapter sends follow, dated at the clock.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function findFixtureMailsWithSentAt(): array
    {
        $mails = array_values(array_filter(static::world()['mails'] ?? [], 'is_array'));
        $fixtureMailCount = static::findFixtureMailCount();
        $clockHourTimestamp = intdiv(RecordedRunClockAndIdSources::readNow()->getTimestamp(), 3600) * 3600;
        foreach ($mails as $mailIndex => $mail) {
            if (static::parseTime((string)($mail['sentAt'] ?? '')) === null) {
                // a mail past the fixture's count (only a sent one, which carries its date) still lands before the clock
                $hoursBeforeClock = max(1, $fixtureMailCount - $mailIndex);
                $mails[$mailIndex]['sentAt'] = DateTime::fromTimestamp($clockHourTimestamp - $hoursBeforeClock * static::DERIVED_SENT_AT_STEP_SECONDS)->format(DATE_ATOM);
            }
        }
        return $mails;
    }

    /**
     * The declared name of a fixture attachment, chosen like a Gmail part's: disposition `filename`, type `name`,
     * the provider's `fileName`.
     *
     * @param array<string, mixed> $listedAttachment
     */
    protected static function chooseFixtureAttachmentFileName(array $listedAttachment): string
    {
        return AgentConnectionMailAttachmentFileName::chooseDeclaredFileNameFromHeaders(
            isset($listedAttachment['contentDispositionHeader']) ? (string)$listedAttachment['contentDispositionHeader'] : null,
            isset($listedAttachment['contentTypeHeader']) ? (string)$listedAttachment['contentTypeHeader'] : null,
            (string)($listedAttachment['fileName'] ?? '')
        );
    }

    /** @param array<string, mixed> $mail */
    protected function toMailMessage(array $mail): AgentConnectionMailMessage
    {
        $listedAttachments = is_array($mail['attachments'] ?? null) ? $mail['attachments'] : [];
        unset($mail['attachments'], $mail['hasAttachments']);
        $mailMessage = static::fill(new AgentConnectionMailMessage(), $mail);
        if (!array_key_exists('fromName', $mail)) {
            $mailMessage->applyFromHeader($mailMessage->from);
        }
        if (!array_key_exists('isUnread', $mail)) {
            $mailMessage->isUnread = in_array('UNREAD', $mailMessage->labels, true);
        }
        foreach (array_values($listedAttachments) as $attachmentIndex => $listedAttachment) {
            if (!is_array($listedAttachment)) {
                continue;
            }
            $attachmentId = (string)($listedAttachment['attachmentId'] ?? (string)($attachmentIndex + 1));
            $mimeType = isset($listedAttachment['mimeType']) ? (string)$listedAttachment['mimeType'] : null;
            $contentId = isset($listedAttachment['contentId']) ? (string)$listedAttachment['contentId'] : null;
            $isInline = (bool)($listedAttachment['isInline'] ?? AgentConnectionMailAttachment::isInlinePart(null, $mimeType, $contentId));
            $fileName = static::chooseFixtureAttachmentFileName($listedAttachment);
            // since 0.43.0: an unnamed picture in the text and an unnamed mail in the mail get a generated name, as in Gmail
            if ($fileName === '' && ($isInline || mb_strtolower((string)$mimeType) === 'message/rfc822')) {
                $fileName = AgentConnectionMailAttachment::buildGeneratedFileName($attachmentId, $mimeType, isset($listedAttachment['innerSubject']) ? (string)$listedAttachment['innerSubject'] : null);
            }
            if ($fileName === '') {
                continue;
            }
            $sizeBytes = isset($listedAttachment['sizeBytes']) ? (int)$listedAttachment['sizeBytes'] : null;
            $mailMessage->addAttachment(AgentConnectionMailAttachment::of($attachmentId, $fileName, $mimeType, $sizeBytes)->withPlacement($isInline, $contentId));
        }
        if ($mailMessage->bodyText !== null) {
            $mailMessage->bodyText = static::shorten($mailMessage->bodyText, GoogleAgentConnectionAdapter::MAXIMUM_BODY_CHARACTERS);
        }
        $mailMessage->threadId ??= $mailMessage->messageId;
        $mailMessage->snippet = $mailMessage->snippet !== '' ? $mailMessage->snippet : static::shorten((string)($mail['bodyText'] ?? ''), 140);
        return $mailMessage;
    }
}
