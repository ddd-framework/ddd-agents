<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One conversation of the list of inspected conversations, with the figures of its tree (itself, its sub-agents and
 * its supervisor conversation), read in one aggregate for the whole page.
 */
class AgentInspectedConversation extends ValueObject
{
    /** @var int Characters of a text excerpt of a list row */
    public const int TEXT_EXCERPT_CHARS = 200;

    /** @var int Characters of a stored text the list reads to build an excerpt from (widget blocks are cut out of them) */
    public const int TEXT_EXCERPT_SOURCE_CHARS = 1200;

    /** @var int The conversation */
    public int $aiConversationId = 0;

    /** @var int|null The root of the tree of a sub-agent's conversation */
    public ?int $rootConversationId = null;

    /** @var int|null The account the conversation belongs to */
    public ?int $accountId = null;

    /** @var int|null The agent space the conversation works for; null at account level */
    public ?int $agentSpaceId = null;

    /** @var string|null The title of the conversation's summary */
    public ?string $title = null;

    /** @var string|null The purpose of the conversation */
    public ?string $purposeName = null;

    /**
     * @var string|null The start of the conversation's first text of the user role — the owner's first message; the
     *     task in a sub-agent's conversation —, widget blocks left out, at most {@see self::TEXT_EXCERPT_CHARS}
     *     characters; null without such a text
     */
    public ?string $firstOwnerTextExcerpt = null;

    /**
     * @var string|null The start of the conversation's newest text of the assistant, widget blocks left out, at most
     *     {@see self::TEXT_EXCERPT_CHARS} characters; null while the assistant wrote none
     */
    public ?string $lastAnswerTextExcerpt = null;

    /** @var string|null The run state */
    public ?string $runState = null;

    /** @var string|null The initiator type; null for a conversation the owner started */
    public ?string $initiatorType = null;

    /** @var bool Whether the conversation is a sub-agent's */
    public bool $isSubAgentConversation = false;

    /** @var int|null The schedule that started the conversation */
    public ?int $scheduleId = null;

    /** @var DateTime|null When the conversation was created */
    public ?DateTime $created = null;

    /** @var DateTime|null The last activity: the last inbound message, else the creation */
    public ?DateTime $lastActivityAt = null;

    /** @var DateTime|null When the newest row of the tree was written */
    public ?DateTime $lastMessageAt = null;

    /** @var DateTime|null The heartbeat of the run that holds the conversation */
    public ?DateTime $runHeartbeatAt = null;

    /** @var float What the tree cost: its rows, what its tool calls booked and its overhead */
    public float $costInUSD = 0.0;

    /** @var float The overhead part of {@see $costInUSD}: decision calls, activity lines, compaction */
    public float $overheadCostsInUSD = 0.0;

    /** @var int Input tokens of the tree */
    public int $inputTokens = 0;

    /** @var int Output tokens of the tree */
    public int $outputTokens = 0;

    /** @var int Cached input tokens of the tree */
    public int $cachedInputTokens = 0;

    /** @var int Turns of the conversation itself: the text messages its owner wrote */
    public int $turnCount = 0;

    /** @var int Rows of the tree */
    public int $messageCount = 0;

    /** @var int Failed tool calls and error rows of the tree */
    public int $failedRowCount = 0;

    /** @var string[] The models the tree ran on */
    public array $modelNames = [];

    /** @var string[] Those models as the model catalog names them ("GPT-6 Luna"), in the order of the names */
    public array $modelLabels = [];

    /** @var int Sub-agent conversations of the tree */
    public int $subAgentCount = 0;

    /** @var AgentTraceChatPlace|null Where the conversation runs in a chat channel (the channel chip of the list); null outside one */
    public ?AgentTraceChatPlace $chatPlace = null;
}
