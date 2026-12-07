<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Traits\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachmentContent;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessage;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionMailAttachmentTooLargeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\RecordedRuns\RecordedRunClockAndIdSources;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeMailSearchQuery;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMailAttachmentFileName;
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

    public function createMailDraft(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult
    {
        return $this->recordStep('MAIL:DRAFT', $mailDraft->toObject(false), 'draft-');
    }

    public function sendMail(AgentConnectionMailDraft $mailDraft): AgentConnectionSendResult
    {
        $sendResult = $this->recordStep('MAIL:SEND', $mailDraft->toObject(false), 'sent-');
        static::$world['mails'][] = [
            'messageId' => $sendResult->externalId, 'threadId' => $mailDraft->threadId ?? $sendResult->externalId,
            'from' => (string)($this->agentConnection?->externalAddress ?? 'me'), 'to' => $mailDraft->to, 'subject' => $mailDraft->subject,
            'bodyText' => $mailDraft->bodyText, 'labels' => ['SENT'], 'sentAt' => RecordedRunClockAndIdSources::readNow()->format(DATE_ATOM),
        ];
        return $sendResult;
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
            $fileName = is_array($listedAttachment) ? static::chooseFixtureAttachmentFileName($listedAttachment) : '';
            if ($fileName === '') {
                continue;
            }
            $mailMessage->addAttachment(AgentConnectionMailAttachment::of(
                (string)($listedAttachment['attachmentId'] ?? (string)($attachmentIndex + 1)),
                $fileName,
                isset($listedAttachment['mimeType']) ? (string)$listedAttachment['mimeType'] : null,
                isset($listedAttachment['sizeBytes']) ? (int)$listedAttachment['sizeBytes'] : null
            ));
        }
        if ($mailMessage->bodyText !== null) {
            $mailMessage->bodyText = static::shorten($mailMessage->bodyText, GoogleAgentConnectionAdapter::MAXIMUM_BODY_CHARACTERS);
        }
        $mailMessage->threadId ??= $mailMessage->messageId;
        $mailMessage->snippet = $mailMessage->snippet !== '' ? $mailMessage->snippet : static::shorten((string)($mail['bodyText'] ?? ''), 140);
        return $mailMessage;
    }
}
