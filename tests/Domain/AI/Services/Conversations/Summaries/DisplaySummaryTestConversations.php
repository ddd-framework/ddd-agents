<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Summaries;

use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNodes;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;

/**
 * Conversations held in memory for the display-summary tests: an id, its rows (loaded, no lazy load) and an empty
 * compaction cover.
 */
class DisplaySummaryTestConversations
{
    /**
     * A stored conversation whose loaded rows are `$messages`, in order of their index.
     *
     * @param AIConversationMessage ...$messages
     * @return AIConversation
     */
    public static function buildStoredConversationWithRows(AIConversationMessage ...$messages): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 4711;
        $conversation->accountId = 5;
        // the account loaded, as a conversation read for a job has it: the summary bills it (no read of the account)
        $account = Account::newInstance();
        $account->id = 5;
        $conversation->account = $account;
        $conversationMessages = AIConversationMessages::newInstance();
        foreach ($messages as $messageIndex => $message) {
            $message->indexInConversation = $messageIndex;
            $conversationMessages->add($message);
        }
        $conversation->messages = $conversationMessages;
        $conversation->compactionNodes = AIConversationCompactionNodes::newInstance();
        return $conversation;
    }

    public static function buildOwnerText(string $text): AIConversationMessage
    {
        return self::buildRow(AIConversationMessage::MESSAGE_TEXT, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, $text);
    }

    public static function buildAssistantText(string $text): AIConversationMessage
    {
        return self::buildRow(AIConversationMessage::MESSAGE_TEXT, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, $text);
    }

    public static function buildSystemSignal(string $text): AIConversationMessage
    {
        return self::buildRow(AIConversationMessage::MESSAGE_SIGNAL, AIConversationMessage::ROLE_SYSTEM, null, $text);
    }

    public static function buildRow(string $messageType, string $role, ?string $authorType, string $text): AIConversationMessage
    {
        $message = AIConversationMessage::newInstance();
        $message->messageType = $messageType;
        $message->role = $role;
        $message->authorType = $authorType;
        $message->message = $text;
        return $message;
    }
}
