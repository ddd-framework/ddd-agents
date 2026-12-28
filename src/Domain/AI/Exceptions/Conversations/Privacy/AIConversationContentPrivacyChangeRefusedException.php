<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Conversations\Privacy;

use DDD\Infrastructure\Exceptions\ConflictException;

/**
 * The content privacy of a conversation cannot change now (409; `refusalCode` names why):
 * {@see \DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentPrivacyChangeService::changeContentPrivacyOfConversation()}
 * refuses while a turn of the conversation or of one of its delegated children runs, is owed or is queued, outside an
 * open transaction of the caller, and for a delegated child (the change runs for its root). The message never carries
 * content of the conversation.
 *
 * @phpstan-consistent-constructor
 */
class AIConversationContentPrivacyChangeRefusedException extends ConflictException
{
    public const string CODE_TURN_IN_PROGRESS = 'conversation_turn_in_progress';

    public const string CODE_NO_OPEN_TRANSACTION = 'no_open_transaction';

    public const string CODE_DELEGATED_CHILD = 'delegated_child_conversation';

    public const string TURN_IN_PROGRESS_MESSAGE = 'The privacy of this conversation cannot change while the agent works on it: wait until its turn has ended.';

    public const string NO_OPEN_TRANSACTION_MESSAGE = 'The privacy of a conversation changes only inside an open database transaction of the caller.';

    public const string DELEGATED_CHILD_MESSAGE = 'The privacy of a delegated conversation changes only together with the conversation that delegated it.';

    /** @var string Why the change was refused: one of the CODE_* constants */
    public string $refusalCode = self::CODE_TURN_IN_PROGRESS;

    /** @var int|null The conversation that blocks the change (the root or a delegated child); null outside a transaction */
    public ?int $blockingConversationId = null;

    public static function forTurnInProgress(int $blockingConversationId): static
    {
        $aiConversationContentPrivacyChangeRefusedException = new static(self::TURN_IN_PROGRESS_MESSAGE);
        $aiConversationContentPrivacyChangeRefusedException->refusalCode = self::CODE_TURN_IN_PROGRESS;
        $aiConversationContentPrivacyChangeRefusedException->blockingConversationId = $blockingConversationId;
        return $aiConversationContentPrivacyChangeRefusedException;
    }

    public static function forNoOpenTransaction(): static
    {
        $aiConversationContentPrivacyChangeRefusedException = new static(self::NO_OPEN_TRANSACTION_MESSAGE);
        $aiConversationContentPrivacyChangeRefusedException->refusalCode = self::CODE_NO_OPEN_TRANSACTION;
        return $aiConversationContentPrivacyChangeRefusedException;
    }

    public static function forDelegatedChild(int $childConversationId): static
    {
        $aiConversationContentPrivacyChangeRefusedException = new static(self::DELEGATED_CHILD_MESSAGE);
        $aiConversationContentPrivacyChangeRefusedException->refusalCode = self::CODE_DELEGATED_CHILD;
        $aiConversationContentPrivacyChangeRefusedException->blockingConversationId = $childConversationId;
        return $aiConversationContentPrivacyChangeRefusedException;
    }
}
