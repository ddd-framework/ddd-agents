<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Chat;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * How one message of a chat conversation renders in the admin's transcript, through the same renderer as the agent's
 * own chat: the person's message with its files as the `AttachedFiles` block, the agent's post as the conversation
 * message it was posted from (markdown and widget blocks, also the widget rows of the same turn that were not posted),
 * an approval card as the `OwnerStepConfirmation` block of its step. A message without a rendering keeps its plain
 * chat text.
 */
class AgentConnectionChatMessageRendering extends ValueObject
{
    /** @var string The person's message (rendered as the owner's bubble: plain text, files as tiles) */
    public const string ROLE_USER = 'USER';

    /** @var string The agent's message (rendered as markdown with its widget blocks, read-only) */
    public const string ROLE_ASSISTANT = 'ASSISTANT';

    /** @var int The id of the chat message (`AgentConnectionThreadMessage`) */
    public int $threadMessageId = 0;

    /** @var string USER or ASSISTANT */
    public string $role = self::ROLE_USER;

    /** @var string The text to render: the message's own text and its blocks, never the envelope the model reads */
    public string $text = '';

    /** @var int|null The conversation message the rendering comes from (the agent's post) */
    public ?int $aiConversationMessageId = null;

    /** @var int|null Its index in the conversation */
    public ?int $conversationMessageIndex = null;

    /** @var int|null The stored step of an approval card */
    public ?int $stepConfirmationId = null;

    /**
     * @var int|null The stored step a chat answer (`STEP_APPROVED` / `STEP_CANCELLED`) answered: its card shows the
     *     answer in its outcome line, so an answer without an author needs no row of its own
     */
    public ?int $answersStepConfirmationId = null;
}
