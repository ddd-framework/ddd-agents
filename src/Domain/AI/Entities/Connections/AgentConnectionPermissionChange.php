<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionPermissionChange;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionChangesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseForeignKey;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;

/**
 * One entry of the permission history of a connection: a typed "from → to" of what the agent may do with it, who
 * changed it, where and through what; a step the permissions refused, with the limit that stopped it; and every use of
 * a personal connection on its owner's explicit request. Append-only; a revert is a new entry that names the entry it
 * reverts ({@see $revertsChangeId}). Written by {@see AgentConnectionPermissionChangesService} at every change and
 * refusal; read by the history screen. Since 0.47.0.
 *
 * @property AgentConnectionPermissionChanges $parent
 * @method AgentConnectionPermissionChanges getParent()
 * @method static AgentConnectionPermissionChangesService getService()
 */
#[QueryOptions]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['agentConnectionId', 'created'])]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['kind', 'created'])]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['created'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionPermissionChange::class)]
class AgentConnectionPermissionChange extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var string What the account is for (PERSONAL, AGENT, TEAM) */
    public const string KIND_PURPOSE = 'PURPOSE';
    /** @var string The profile took a preset or was reset to it */
    public const string KIND_PRESET = 'PRESET';
    /** @var string The connection's own level of a capability */
    public const string KIND_LEVEL = 'LEVEL';
    /** @var string What a space gets of a capability (the release's ceiling; OFF = not released) */
    public const string KIND_RELEASE = 'RELEASE';
    /** @var string The release of one drive root (folder) to a space */
    public const string KIND_FOLDER_RELEASE = 'FOLDER_RELEASE';
    /** @var string The main connection of a capability in a space */
    public const string KIND_MAIN_CONNECTION = 'MAIN_CONNECTION';
    /** @var string Who approves a step another person asked for */
    public const string KIND_APPROVER = 'APPROVER';
    /** @var string The switch "on your explicit request" */
    public const string KIND_OWNER_REQUEST_SWITCH = 'OWNER_REQUEST_SWITCH';
    /** @var string The application's highest level of a capability (configuration) */
    public const string KIND_APPLICATION_CEILING = 'APPLICATION_CEILING';
    /** @var string The access at the provider (revoked, reconnected, disconnected) */
    public const string KIND_ACCESS = 'ACCESS';
    /** @var string A step the permissions refused; {@see $limitKind} names the limit that stopped it */
    public const string KIND_REFUSED = 'REFUSED';
    /** @var string One step on the owner's explicit request (no release) */
    public const string KIND_ON_REQUEST = 'ON_REQUEST';
    /**
     * @var string What the agent may read of a capability in a place (the boundary kind of the capability, values or
     * ALL); {@see $note} holds the values before and after as JSON (the revert reads them)
     */
    public const string KIND_READ_BOUNDARY = 'READ_BOUNDARY';

    public const array KINDS = [
        self::KIND_PURPOSE, self::KIND_PRESET, self::KIND_LEVEL, self::KIND_RELEASE, self::KIND_FOLDER_RELEASE, self::KIND_MAIN_CONNECTION,
        self::KIND_APPROVER, self::KIND_OWNER_REQUEST_SWITCH, self::KIND_APPLICATION_CEILING, self::KIND_ACCESS, self::KIND_REFUSED,
        self::KIND_ON_REQUEST, self::KIND_READ_BOUNDARY,
    ];

    /** @var string[] The kinds a person can revert from the history (a new entry, the old value back) */
    public const array REVERTIBLE_KINDS = [
        self::KIND_PURPOSE, self::KIND_LEVEL, self::KIND_RELEASE, self::KIND_MAIN_CONNECTION, self::KIND_APPROVER, self::KIND_OWNER_REQUEST_SWITCH,
        self::KIND_READ_BOUNDARY,
    ];

    public const string TRIGGER_SETTINGS = 'SETTINGS';
    public const string TRIGGER_CONNECT = 'CONNECT';
    public const string TRIGGER_AGENT_PROPOSAL = 'AGENT_PROPOSAL';
    public const string TRIGGER_CHAT = 'CHAT';
    public const string TRIGGER_TOOL_CALL = 'TOOL_CALL';
    public const string TRIGGER_PROVIDER = 'PROVIDER';
    public const string TRIGGER_CONFIGURATION = 'CONFIGURATION';
    public const string TRIGGER_REVERT = 'REVERT';
    public const string TRIGGER_PURPOSE_CHANGE = 'PURPOSE_CHANGE';
    /** @var string The purpose a connection of before got from its ownership when the permissions arrived (`app:agent:connections:backfill-purposes`) */
    public const string TRIGGER_PURPOSE_BACKFILL = 'PURPOSE_BACKFILL';

    public const array TRIGGERS = [
        self::TRIGGER_SETTINGS, self::TRIGGER_CONNECT, self::TRIGGER_AGENT_PROPOSAL, self::TRIGGER_CHAT, self::TRIGGER_TOOL_CALL,
        self::TRIGGER_PROVIDER, self::TRIGGER_CONFIGURATION, self::TRIGGER_REVERT, self::TRIGGER_PURPOSE_CHANGE, self::TRIGGER_PURPOSE_BACKFILL,
    ];

    /** @var string The limits of a refused step, in the order the gate checks them */
    public const string LIMIT_CONNECTION_LEVEL = 'CONNECTION_LEVEL';
    public const string LIMIT_RELEASE = 'RELEASE';
    public const string LIMIT_NOT_RELEASED = 'NOT_RELEASED';
    public const string LIMIT_OWNER_ONLY = 'OWNER_ONLY';
    public const string LIMIT_APPLICATION_CEILING = 'APPLICATION_CEILING';
    public const string LIMIT_PROVIDER_CONSENT = 'PROVIDER_CONSENT';
    public const string LIMIT_OWNER_REQUEST_SCOPE = 'OWNER_REQUEST_SCOPE';

    /** @var int|null The connection; null for an entry of the application's ceilings (it holds for every connection) */
    public ?int $agentConnectionId = null;

    #[LazyLoad(repoType: LazyLoadRepo::DB, addAsParent: true)]
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE)]
    public ?AgentConnection $agentConnection;

    #[Length(max: 24)]
    #[Choice(choices: self::KINDS)]
    public string $kind = self::KIND_LEVEL;

    /** @var string|null The capability; null = the whole connection */
    #[Length(max: 20)]
    public ?string $capability = null;

    /** @var int|null The place: an agent space; null = the connection itself ("only me" and every place) */
    public ?int $agentSpaceId = null;

    /** @var string|null Where it happened as a person reads it (a chat channel "#int-support"), when more precise than the space */
    #[Length(max: 120)]
    public ?string $placeLabel = null;

    /** @var string|null The value before: a level, a purpose, a rule, ON/OFF; null = none */
    #[Length(max: 64)]
    public ?string $fromValue = null;

    /** @var string|null The value after (a refused step: the level that held there) */
    #[Length(max: 64)]
    public ?string $toValue = null;

    /** @var string|null A refused step: the level it needed */
    #[Length(max: 64)]
    public ?string $neededValue = null;

    /** @var string|null A refused step: the limit that stopped it ({@see LIMIT_RELEASE} …) */
    #[Length(max: 24)]
    public ?string $limitKind = null;

    #[Length(max: 24)]
    #[Choice(choices: self::TRIGGERS)]
    public string $trigger = self::TRIGGER_SETTINGS;

    /** @var int|null The person who changed it (or confirmed it); null = the system (provider, configuration) */
    public ?int $changedByAccountId = null;

    /** @var int|null The person the agent acted for (a refused step, a use on request) */
    public ?int $actingAccountId = null;

    /** @var string|null The operation of a refused step or a use on request (SEND, CREATE …) */
    #[Length(max: 20)]
    public ?string $operation = null;

    /** @var string|null A short line: the target of a step, a deviation, why it had no effect; no content, no secret */
    #[Length(max: 500)]
    // a private conversation stores it encoded: TEXT holds the stored form
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $note = null;

    /** @var bool False when the change made no difference where it was meant (a level raised while the release caps it) */
    public bool $hasEffect = true;

    public ?int $aiConversationId = null;

    #[Length(max: 100)]
    public ?string $toolName = null;

    /** @var int|null The entry this one reverts */
    public ?int $revertsChangeId = null;

    /** @var DateTime|null When this entry was reverted by a later one */
    public ?DateTime $revertedAt = null;

    public function isRevertible(): bool
    {
        return in_array($this->kind, self::REVERTIBLE_KINDS, true) && $this->revertedAt === null && $this->agentConnectionId !== null;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }
}
