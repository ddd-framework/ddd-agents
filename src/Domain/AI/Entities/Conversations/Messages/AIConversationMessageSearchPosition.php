<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages;

/**
 * A message found by a search, before its text is read: its id, where it stands (conversation and index) and what
 * kind of row it is (type and role). The node leg of the search ranks these in one query over the ranges of all
 * matched compaction nodes and loads the text only of the messages it keeps
 * ({@see \DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessages::iterateMessageSearchPositionsInCompactionNodeRanges()}).
 */
class AIConversationMessageSearchPosition extends AIConversationMessagePosition
{
    /** @var int The id of the message */
    public int $messageId = 0;

    /** @var string|null The message type ({@see AIConversationMessage::MESSAGE_TEXT}, …) */
    public ?string $messageType = null;

    /** @var string|null The role ({@see AIConversationMessage::ROLE_USER}, …) */
    public ?string $role = null;

    public static function forMessage(int $messageId, int $aiConversationId, int $indexInConversation, ?string $messageType, ?string $role): static
    {
        $messageSearchPosition = static::forConversationAndIndex($aiConversationId, $indexInConversation);
        $messageSearchPosition->messageId = $messageId;
        $messageSearchPosition->messageType = $messageType;
        $messageSearchPosition->role = $role;
        return $messageSearchPosition;
    }

    /** Whether the message is dialogue (owner or assistant text), as {@see AIConversationMessage::isDialogueText()} */
    public function isDialogueText(): bool
    {
        return $this->messageType === AIConversationMessage::MESSAGE_TEXT
            && in_array($this->role, [AIConversationMessage::ROLE_USER, AIConversationMessage::ROLE_ASSISTANT], true);
    }
}
