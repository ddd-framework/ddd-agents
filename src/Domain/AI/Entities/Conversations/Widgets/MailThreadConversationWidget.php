<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessage;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailAttachmentReference;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One mail thread as read at one moment: its subject and its mails, oldest first and the newest last, each with its
 * sender, recipients, date, plain-text body (cut), attachments (name, type, size) and whether the sender was
 * authenticated; the link to the thread on the provider's page. A snapshot ({@see ConnectionSnapshotConversationWidget}):
 * written by `readMailThread` after a read through the connection gate, once per thread and connection in an attended
 * run, never by the model. Bodies are the senders' words: the component shows them as plain text, never as HTML.
 */
class MailThreadConversationWidget extends ConnectionSnapshotConversationWidget
{
    public const string WIDGET_TYPE = 'MailThread';

    public const string SUMMARY = 'One mail thread to read in the chat: older mails folded, the newest open with its attachments, as read at one moment.';

    public const string WHEN_TO_USE = 'Written by the mail tool only (readMailThread, once per thread and connection); never write it yourself. When it is shown, summarise in one or two lines and do not paste the mails.';

    /** @var int The most mails one widget shows: the newest ones; the older ones are counted in `omittedMessageCount` */
    public const int MAXIMUM_MESSAGES = 15;

    /** @var int The longest body, in characters; a longer one is cut and marked `isTruncated` */
    public const int MAXIMUM_BODY_CHARACTERS = 4000;

    /** @var int The most attachments listed per mail */
    public const int MAXIMUM_ATTACHMENTS = 20;

    public string $threadId = '';

    /** @var string The thread's subject (its first mail's) */
    public string $subject = '';

    /**
     * @var array[] The mails, oldest first, each `{messageId, from, fromName?, to, cc, sentAt?, bodyText, isTruncated,
     *     attachments: [{fileName, mimeType?, sizeBytes?, fileReference?, isInline?, isMessage?}], senderAuthenticated}`, at
     *     most {@see MAXIMUM_MESSAGES}
     */
    public array $messages = [];

    /** @var int How many older mails of the thread are left out (beyond {@see MAXIMUM_MESSAGES}); 0 = none */
    public int $omittedMessageCount = 0;

    /** @var string|null The thread on the provider's page; null where the provider has none */
    public ?string $webLink = null;

    /**
     * The widget of one thread read through `$agentConnection`: its mails sorted oldest first, the newest
     * {@see MAXIMUM_MESSAGES} kept, stamped as read now.
     */
    public static function forThread(AgentConnection $agentConnection, string $threadId, AgentConnectionMailMessages $mailMessages, ?DateTime $readAt = null): static
    {
        $mailThreadWidget = new static();
        $mailThreadWidget->applyConnection($agentConnection);
        $mailThreadWidget->threadId = $threadId;
        $threadMessages = $mailMessages->getElements();
        // oldest first (stable: mails of one moment keep the provider's order); a mail without a date counts as the oldest
        usort($threadMessages, static fn(AgentConnectionMailMessage $first, AgentConnectionMailMessage $second): int => ($first->sentAt?->getTimestamp() ?? 0) <=> ($second->sentAt?->getTimestamp() ?? 0));
        $mailThreadWidget->omittedMessageCount = max(0, count($threadMessages) - static::MAXIMUM_MESSAGES);
        foreach (array_slice($threadMessages, $mailThreadWidget->omittedMessageCount) as $mailMessage) {
            $mailThreadWidget->addMessage($mailMessage);
        }
        $firstMessage = $threadMessages[0] ?? null;
        $mailThreadWidget->subject = $firstMessage?->subject ?? '';
        foreach ($threadMessages as $mailMessage) {
            $mailThreadWidget->webLink ??= $mailMessage->webLink;
        }
        $mailThreadWidget->stampReadAt($readAt);
        return $mailThreadWidget;
    }

    /**
     * Adds one mail at the end (the newest last); past {@see MAXIMUM_MESSAGES} the mail is left out.
     *
     * @return bool Whether the mail was added
     */
    public function addMessage(AgentConnectionMailMessage $mailMessage): bool
    {
        if (count($this->messages) >= static::MAXIMUM_MESSAGES) {
            $this->omittedMessageCount++;
            return false;
        }
        $bodyText = (string)($mailMessage->bodyText ?? $mailMessage->snippet);
        $attachments = [];
        foreach (isset($mailMessage->attachments) ? $mailMessage->attachments->getElements() : [] as $mailAttachment) {
            if (count($attachments) >= static::MAXIMUM_ATTACHMENTS) {
                break;
            }
            // since 0.43.0: the file reference (the package's file viewer opens it through the backend), a picture in the
            // text and a mail in the mail marked apart
            $attachmentReference = $this->connectionId !== null
                ? AgentConnectionMailAttachmentReference::fromParts($this->connectionId, $mailMessage->messageId, $mailAttachment->attachmentId)
                : null;
            $attachments[] = static::withoutNullWidgetFields([
                'fileName' => $mailAttachment->fileName,
                'mimeType' => $mailAttachment->mimeType,
                'sizeBytes' => $mailAttachment->sizeBytes,
                'fileReference' => $attachmentReference?->toString(),
                'isInline' => $mailAttachment->isInline ? true : null,
                'isMessage' => $mailAttachment->isMessage ? true : null,
            ]);
        }
        $this->messages[] = static::withoutNullWidgetFields([
            'messageId' => $mailMessage->messageId,
            'from' => $mailMessage->getFromAddress(),
            'fromName' => $mailMessage->fromName,
            'to' => array_values($mailMessage->to),
            'cc' => array_values($mailMessage->cc),
            'sentAt' => $mailMessage->sentAt?->format(DateTime::ATOM),
            'bodyText' => AgentConnectionMailMessage::cutText($bodyText, static::MAXIMUM_BODY_CHARACTERS),
            'isTruncated' => mb_strlen($bodyText) > static::MAXIMUM_BODY_CHARACTERS,
            'attachments' => $attachments,
            'senderAuthenticated' => $mailMessage->senderAuthenticated,
        ]);
        return true;
    }

    protected function getSnapshotFields(): array
    {
        return [
            'threadId' => $this->threadId,
            'subject' => $this->subject,
            'messages' => $this->messages,
            'omittedMessageCount' => $this->omittedMessageCount > 0 ? $this->omittedMessageCount : null,
            'webLink' => $this->webLink,
        ];
    }
}
