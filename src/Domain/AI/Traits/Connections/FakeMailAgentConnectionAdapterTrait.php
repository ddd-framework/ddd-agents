<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Traits\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessage;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\RecordedRuns\RecordedRunClockAndIdSources;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeMailSearchQuery;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;

/**
 * The mail side of the fake adapter: reads the fixture's mails, records drafts and sends. The using class provides
 * `world()`, `recordStep()` and `fill()`.
 *
 * Fixture keys of a mail: the properties of {@see AgentConnectionMailMessage} (`messageId`, `threadId`, `from`,
 * `fromName`, `to`, `cc`, `subject`, `snippet`, `bodyText`, `sentAt`, `labels`, `isUnread`, `webLink`,
 * `senderAuthenticated` …) and `attachments`: a list of `{attachmentId?, fileName, mimeType?, sizeBytes?}`. Without
 * `fromName` the display name comes from `from`; without `isUnread` the label UNREAD decides. A search reads the Gmail
 * operators of the Mail skill ({@see FakeMailSearchQuery}); a thread read hands each body cut to the real adapters'
 * limit ({@see GoogleAgentConnectionAdapter::MAXIMUM_BODY_CHARACTERS}).
 */
trait FakeMailAgentConnectionAdapterTrait
{
    /**
     * The fixture's mails that match the Gmail query, newest first in fixture order: the operators the Mail skill
     * teaches are evaluated ({@see FakeMailSearchQuery}), an unknown operator is dropped.
     */
    public function searchMail(string $query, int $maximumResults): AgentConnectionMailMessages
    {
        $mailMessages = new AgentConnectionMailMessages();
        $mailSearchQuery = new FakeMailSearchQuery($query, RecordedRunClockAndIdSources::readNow());
        foreach (array_reverse(static::world()['mails'] ?? []) as $mail) {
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
        foreach (static::world()['mails'] ?? [] as $mail) {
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
            'bodyText' => $mailDraft->bodyText, 'labels' => ['SENT'],
        ];
        return $sendResult;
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
            if (!is_array($listedAttachment) || trim((string)($listedAttachment['fileName'] ?? '')) === '') {
                continue;
            }
            $mailMessage->addAttachment(AgentConnectionMailAttachment::of(
                (string)($listedAttachment['attachmentId'] ?? (string)($attachmentIndex + 1)),
                (string)$listedAttachment['fileName'],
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
