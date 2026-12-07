<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessage;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The mails one mailbox search found, newest first, as read at one moment: per mail the sender, the recipients, the
 * subject, a snippet, the date, the unread and attachment marks, whether the sender was authenticated, and the link to
 * the provider's page. A snapshot ({@see ConnectionSnapshotConversationWidget}): written by `searchMail` after a read
 * through the connection gate, once per search and connection in an attended run, never by the model; the client
 * reads no mailbox again. Mail text is the senders' words: the component shows it as plain text.
 *
 * The owner may pick one thread of the list: the pick arrives as a FRONTEND_WIDGET_CLICK signal naming the thread
 * ({@see PICKED_SENTENCE}) and {@see readAnswer()} reads it as a {@see MailMessagesPick}; the agent then reads that
 * thread (`readMailThread`) through the same connection. The pick is optional: the widget does not wait for it. The
 * sentence is a stored contract pinned by `mail-messages-widget-contract.json`; never reword it.
 */
class MailMessagesConversationWidget extends ConnectionSnapshotConversationWidget implements AnswerableConversationWidget
{
    public const string WIDGET_TYPE = 'MailMessages';

    public const string SUMMARY = 'The mails a mailbox search found, newest first: sender, subject, snippet, date, unread and attachment marks, as read at one moment.';

    public const string WHEN_TO_USE = 'Written by the mail tool only (searchMail, once per search and connection); never write it yourself. When it is shown, answer in a few lines and do not list the mails again. The owner may pick a thread: the pick arrives as `User picked the mail thread 18c2f0a9d1e2b3c4 on the MailMessages widget.`: call readMailThread with that threadId through the connection the list came from.';

    public const string OWNER_CONTROL = 'pick one thread to have it read (optional)';

    /** @var string The owner's pick (`%s` = the thread's id). A stored contract. */
    public const string PICKED_SENTENCE = 'User picked the mail thread %s on the MailMessages widget.';

    /** @var string The pick sentence: group 1 the thread's id (letters, digits and `._:-`, as the providers write it) */
    public const string PICKED_SENTENCE_PATTERN = '/^User picked the mail thread ([A-Za-z0-9._:-]+) on the MailMessages widget\.$/';

    /** @var int The most mails one widget shows; the rest is `hasMore` */
    public const int MAXIMUM_MESSAGES = 20;

    /** @var int The most recipients shown per mail */
    public const int MAXIMUM_RECIPIENTS = 5;

    /** @var int The longest snippet, in characters */
    public const int MAXIMUM_SNIPPET_CHARACTERS = 300;

    /** @var string|null The search in the provider's syntax; null for the newest mails of the inbox */
    public ?string $query = null;

    /**
     * @var array[] The mails, newest first, each `{messageId, threadId?, from, fromName?, to, subject, snippet, sentAt?,
     *     isUnread, hasAttachments, senderAuthenticated, webLink?}`, at most {@see MAXIMUM_MESSAGES}
     */
    public array $messages = [];

    /** @var bool Whether the mailbox holds more hits than the widget shows */
    public bool $hasMore = false;

    /**
     * The widget of one search through `$agentConnection`: the connection's chip, the query, the mails in the order the
     * provider gave them (newest first), stamped as read now.
     */
    public static function forSearch(AgentConnection $agentConnection, string $query, AgentConnectionMailMessages $mailMessages, bool $providerHasMore, ?DateTime $readAt = null): static
    {
        $mailMessagesWidget = new static();
        $mailMessagesWidget->applyConnection($agentConnection);
        $mailMessagesWidget->query = trim($query) !== '' ? trim($query) : null;
        foreach ($mailMessages->getElements() as $mailMessage) {
            $mailMessagesWidget->addMessage($mailMessage);
        }
        $mailMessagesWidget->hasMore = $mailMessagesWidget->hasMore || $providerHasMore;
        $mailMessagesWidget->stampReadAt($readAt);
        return $mailMessagesWidget;
    }

    /**
     * Adds one mail; past {@see MAXIMUM_MESSAGES} the mail is left out and the widget says there is more.
     *
     * @return bool Whether the mail was added
     */
    public function addMessage(AgentConnectionMailMessage $mailMessage): bool
    {
        if (count($this->messages) >= static::MAXIMUM_MESSAGES) {
            $this->hasMore = true;
            return false;
        }
        $listedAttachments = isset($mailMessage->attachments) ? $mailMessage->attachments->count() : 0;
        $this->messages[] = static::withoutNullWidgetFields([
            'messageId' => $mailMessage->messageId,
            'threadId' => $mailMessage->threadId,
            'from' => $mailMessage->getFromAddress(),
            'fromName' => $mailMessage->fromName,
            'to' => array_values(array_slice($mailMessage->to, 0, static::MAXIMUM_RECIPIENTS)),
            'subject' => $mailMessage->subject,
            'snippet' => AgentConnectionMailMessage::cutText(trim((string)preg_replace('/\s+/u', ' ', $mailMessage->snippet)), static::MAXIMUM_SNIPPET_CHARACTERS),
            'sentAt' => $mailMessage->sentAt?->format(DateTime::ATOM),
            'isUnread' => $mailMessage->isUnread,
            'hasAttachments' => $mailMessage->hasAttachments || $listedAttachments > 0,
            'senderAuthenticated' => $mailMessage->senderAuthenticated,
            'webLink' => $mailMessage->webLink,
        ]);
        return true;
    }

    /** @return string[] The thread ids of the listed mails, in order, each once */
    public function getThreadIds(): array
    {
        $threadIds = [];
        foreach ($this->messages as $message) {
            $threadId = (string)($message['threadId'] ?? '');
            if ($threadId !== '' && !in_array($threadId, $threadIds, true)) {
                $threadIds[] = $threadId;
            }
        }
        return $threadIds;
    }

    /** The sentence the component sends for a pick of `$threadId`. */
    public function buildPickSentence(string $threadId): string
    {
        return sprintf(self::PICKED_SENTENCE, $threadId);
    }

    /** A widget click whose sentence picks one of THIS list's threads. */
    public function isReactionToThisWidget(ConversationWidgetReaction $conversationWidgetReaction): bool
    {
        return $this->readAnswer($conversationWidgetReaction) !== null;
    }

    /** The pick a click sentence carries, when it names a thread of this list; null otherwise (typed words included). */
    public function readAnswer(ConversationWidgetReaction $conversationWidgetReaction): ?MailMessagesPick
    {
        if (!$conversationWidgetReaction->isWidgetClickSignal()) {
            return null;
        }
        $mailMessagesPick = static::readPickSentence($conversationWidgetReaction->text);
        if ($mailMessagesPick === null || !in_array($mailMessagesPick->threadId, $this->getThreadIds(), true)) {
            return null;
        }
        $mailMessagesPick->connectionId = $this->connectionId;
        $mailMessagesPick->reactionIndexInConversation = $conversationWidgetReaction->indexInConversation;
        return $mailMessagesPick;
    }

    /** The list has no decline: the owner simply does not pick. */
    public function isDeclined(ConversationWidgetReaction $conversationWidgetReaction): bool
    {
        return false;
    }

    /** The pick a sentence carries ({@see PICKED_SENTENCE_PATTERN}), or null for any other text. */
    public static function readPickSentence(string $sentence): ?MailMessagesPick
    {
        if (preg_match(self::PICKED_SENTENCE_PATTERN, trim($sentence), $sentenceMatch) !== 1) {
            return null;
        }
        $mailMessagesPick = new MailMessagesPick();
        $mailMessagesPick->threadId = $sentenceMatch[1];
        return $mailMessagesPick;
    }

    protected function getSnapshotFields(): array
    {
        return [
            'query' => $this->query,
            'messages' => $this->messages,
            'hasMore' => $this->hasMore,
        ];
    }
}
