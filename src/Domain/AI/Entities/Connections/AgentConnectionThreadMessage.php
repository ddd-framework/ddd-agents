<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatFiles;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadMessage;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadMessagesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;
use DDD\Domain\Base\Repo\DB\Database\DatabaseForeignKey;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;

/**
 * One external message a chat conversation read, with how it was handled (its marker), its author and the provider's
 * link to it. The agent conversation holds the text the model saw (a turn's owner message, or a silent signal); this
 * row is the trace the admin reads per message: who wrote, whether the agent was mentioned, whether a classifier
 * decided, which turn it started.
 *
 * @property AgentConnectionThreadMessages $parent
 * @method AgentConnectionThreadMessages getParent()
 * @method static AgentConnectionThreadMessagesService getService()
 */
#[QueryOptions]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['agentConnectionThreadId', 'turnClaimedAt'])]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['agentConnectionId', 'authorExternalUserId', 'triggersTurn'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionThreadMessage::class)]
class AgentConnectionThreadMessage extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var string The agent was mentioned, a reply answered one of its posts, or the message is a direct message */
    public const string MARKER_MENTION = 'MENTION';
    /** @var string Not mentioned; the classifier is sure the message is meant for the agent: a turn ran */
    public const string MARKER_ADDRESSED_SURE = 'ADDRESSED_SURE';
    /** @var string Not mentioned; the classifier is unsure: a turn ran, the agent answers carefully */
    public const string MARKER_ADDRESSED_UNSURE = 'ADDRESSED_UNSURE';
    /** @var string Read without a turn */
    public const string MARKER_READ_SILENT = 'READ_SILENT';
    /** @var string Read without a turn; it carried files the conversation took */
    public const string MARKER_FILE_TAKEN = 'FILE_TAKEN';
    /** @var string The author told the agent that a message was not meant for it: a short turn ran */
    public const string MARKER_CORRECTION = 'CORRECTION';

    /** @var string A post of the agent itself into the external conversation (the transcript the classifier reads) */
    public const string MARKER_AGENT_POST = 'AGENT_POST';

    /** @var string The approval card of a stored step the bot posted into the thread (the agent's own post) */
    public const string MARKER_STEP_CARD = 'STEP_CARD';

    /** @var string The owner approved a stored step in the chat (a card button or a plain-text yes): no turn of its own */
    public const string MARKER_STEP_APPROVED = 'STEP_APPROVED';

    /** @var string The owner cancelled a stored step in the chat (a card button or a plain-text no): no turn of its own */
    public const string MARKER_STEP_CANCELLED = 'STEP_CANCELLED';

    /**
     * The agent's permission card (since the permissions release): the refusal with its buttons in the thread, the
     * release request in the owner's direct message, or the owner-only offer; `conversationMessageIndex` names the
     * refusal row of the conversation that holds its facts and token
     */
    public const string MARKER_PERMISSION_CARD = 'PERMISSION_CARD';

    /**
     * A permission card whose button was used once (since the permissions release): it answers no further click, so a
     * release, an owner's yes or a direct message to the owner happens once per card
     */
    public const string MARKER_PERMISSION_CARD_ANSWERED = 'PERMISSION_CARD_ANSWERED';

    /** @var string[] The markers of a permission card, open or answered */
    public const array PERMISSION_CARD_MARKERS = [self::MARKER_PERMISSION_CARD, self::MARKER_PERMISSION_CARD_ANSWERED];

    /** @var string[] The markers that start a turn */
    public const array TURN_MARKERS = [self::MARKER_MENTION, self::MARKER_ADDRESSED_SURE, self::MARKER_ADDRESSED_UNSURE, self::MARKER_CORRECTION];

    /** @var string Decided by a mention, a reply to the agent or a direct message */
    public const string DECIDED_BY_MENTION = 'MENTION';
    /** @var string Decided by the classifier's answer */
    public const string DECIDED_BY_CLASSIFIER = 'CLASSIFIER';
    /** @var string The classifier did not answer: the fallback rule decided */
    public const string DECIDED_BY_FALLBACK = 'FALLBACK';
    /** @var string The channel's settings decided (no answers without a mention, an unlinked author, a missing right) */
    public const string DECIDED_BY_SETTINGS = 'SETTINGS';
    /** @var string Read silently: the agent was told to keep out and was not mentioned or called by name since */
    public const string DECIDED_BY_STAND_DOWN = 'STAND_DOWN';
    /** @var string A button of the step's approval card in the chat */
    public const string DECIDED_BY_BUTTON = 'BUTTON';
    /** @var string The owner's plain-text yes or no, matched strictly against the configured words (never a model) */
    public const string DECIDED_BY_TEXT = 'TEXT';

    public ?int $agentConnectionId = null;

    public ?int $agentConnectionThreadId = null;

    #[LazyLoad(repoType: LazyLoadRepo::DB, addAsParent: true)]
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE)]
    public ?AgentConnectionThread $agentConnectionThread;

    /** @var int|null The agent conversation the message went into */
    public ?int $aiConversationId = null;

    /** @var string|null The provider's id of the message (Slack `ts`) */
    #[Length(max: 64)]
    public ?string $externalMessageId = null;

    #[Length(max: 64)]
    public ?string $authorExternalUserId = null;

    /** @var string|null The author's name as the provider shows it (untrusted, shown escaped) */
    #[Length(max: 255)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $authorName = null;

    /** @var int|null The linked account of the author; null for an unlinked author */
    public ?int $authorAccountId = null;

    #[Length(max: 32)]
    #[Choice(choices: [self::MARKER_MENTION, self::MARKER_ADDRESSED_SURE, self::MARKER_ADDRESSED_UNSURE, self::MARKER_READ_SILENT, self::MARKER_FILE_TAKEN, self::MARKER_CORRECTION, self::MARKER_AGENT_POST, self::MARKER_STEP_CARD, self::MARKER_STEP_APPROVED, self::MARKER_STEP_CANCELLED, self::MARKER_PERMISSION_CARD, self::MARKER_PERMISSION_CARD_ANSWERED])]
    public string $marker = self::MARKER_READ_SILENT;

    #[Length(max: 16)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    #[Choice(choices: [self::DECIDED_BY_MENTION, self::DECIDED_BY_CLASSIFIER, self::DECIDED_BY_FALLBACK, self::DECIDED_BY_SETTINGS, self::DECIDED_BY_STAND_DOWN, self::DECIDED_BY_BUTTON, self::DECIDED_BY_TEXT])]
    public string $decidedBy = self::DECIDED_BY_SETTINGS;

    /** @var float|null The classifier's probability that the message is meant for the agent */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?float $addressedProbability = null;

    /** @var bool The message starts (or joins) a turn */
    public bool $triggersTurn = false;

    /** @var DateTime|null When a turn took the message over; null while it waits (or for a silent read) */
    public ?DateTime $turnClaimedAt = null;

    /** @var int|null The index of the conversation row the message became (the turn's owner row or the silent signal) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $conversationMessageIndex = null;

    /**
     * @var int|null The stored step a chat answer (`STEP_APPROVED` / `STEP_CANCELLED`) answered; null for every other
     *     row and for answers recorded before the column existed
     */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $stepConfirmationId = null;

    /** @var string|null The text as written (untrusted), capped */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    public ?string $text = null;

    /** @var AgentConnectionChatFiles|null The files posted with the message */
    public ?AgentConnectionChatFiles $files = null;

    /** @var string|null The provider's link to the message (Slack permalink) */
    #[Length(max: 512)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $permalink = null;

    /** @var DateTime|null When the author posted it (the provider's time) */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?DateTime $postedAt = null;

    public function startsATurn(): bool
    {
        return in_array($this->marker, self::TURN_MARKERS, true);
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }
}
