<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionDriveRoot;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootsService;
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
 * One root of a drive connection and how it came: the agent's own identity (an item shared with it), a release to the
 * agent by a person with their own connection (the person's share), a root a person picked on their own connection, a
 * Picker selection. ACTIVE roots are the connection's FOLDER boundary lines; UNASSIGNED items were shared with the
 * agent's identity and are visible to no one until a holder of the system right assigns them; REVOKED roots stay for
 * the audit, and so do LOST roots (the item is gone at the provider, or its share was taken back there). Only ACTIVE
 * roots are ever used by the agent.
 *
 * A root follows the releases of its connection (every agent space the connection is released to uses it) until it is
 * restricted to agent spaces ({@see $restrictedToAgentSpaces}): then only the spaces of its active
 * {@see AgentConnectionDriveRootRelease} rows use it, each still through the connection's own release to that space.
 *
 * @property AgentConnectionDriveRoots $parent
 * @method AgentConnectionDriveRoots getParent()
 * @method static AgentConnectionDriveRootsService getService()
 */
#[QueryOptions]
#[DatabaseIndex(DatabaseIndex::TYPE_UNIQUE, ['agentConnectionId', 'itemId'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionDriveRoot::class)]
class AgentConnectionDriveRoot extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    public const string WAY_OWN_IDENTITY = 'OWN_IDENTITY';
    public const string WAY_RELEASED_TO_AGENT = 'RELEASED_TO_AGENT';
    public const string WAY_PERSON_ROOT = 'PERSON_ROOT';
    public const string WAY_PICKER = 'PICKER';
    public const array WAYS = [self::WAY_OWN_IDENTITY, self::WAY_RELEASED_TO_AGENT, self::WAY_PERSON_ROOT, self::WAY_PICKER];

    public const string STATUS_ACTIVE = 'ACTIVE';
    public const string STATUS_UNASSIGNED = 'UNASSIGNED';
    /** @var string taken away by a person ({@see $revokedByAccountId}, {@see $revokedAt}) */
    public const string STATUS_REVOKED = 'REVOKED';
    /** @var string gone at the provider (deleted, trashed, or the share taken back there); {@see $revokedAt} is when it was noticed */
    public const string STATUS_LOST = 'LOST';
    public const array STATUSES = [self::STATUS_ACTIVE, self::STATUS_UNASSIGNED, self::STATUS_REVOKED, self::STATUS_LOST];

    /** @var string[] the statuses of a root that is kept for the audit only */
    public const array ENDED_STATUSES = [self::STATUS_REVOKED, self::STATUS_LOST];

    public const string KIND_SHARED_DRIVE = 'SHARED_DRIVE';
    public const string KIND_FOLDER = 'FOLDER';
    public const string KIND_FILE = 'FILE';
    /** @var string a root stored before the kind was kept; resolved at the provider when a person lists the roots */
    public const string KIND_UNKNOWN = 'UNKNOWN';
    /** @var string a rule without an item: every shared drive the account sees, new ones included */
    public const string KIND_ALL_SHARED_DRIVES = 'ALL_SHARED_DRIVES';
    /** @var string a rule without an item: My Drive and every shared drive (only on a connection its owner alone sees) */
    public const string KIND_WHOLE_ACCOUNT = 'WHOLE_ACCOUNT';
    /**
     * @var string a rule without an item: the account's whole own drive (Google "My Drive"), new folders in it included;
     * only on a connection its owner alone sees, unless the host allows it for a share
     * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionsService::mayShareWholeMyDriveRoot()})
     */
    public const string KIND_MY_DRIVE = 'MY_DRIVE';
    /** @var string[] the kinds that are rules: such a root has no `itemId` */
    public const array RULE_KINDS = [self::KIND_ALL_SHARED_DRIVES, self::KIND_WHOLE_ACCOUNT, self::KIND_MY_DRIVE];
    public const array KINDS = [self::KIND_SHARED_DRIVE, self::KIND_FOLDER, self::KIND_FILE, self::KIND_UNKNOWN, self::KIND_ALL_SHARED_DRIVES, self::KIND_WHOLE_ACCOUNT, self::KIND_MY_DRIVE];

    public ?int $agentConnectionId = null;

    #[LazyLoad(repoType: LazyLoadRepo::DB, addAsParent: true)]
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE)]
    public ?AgentConnection $agentConnection;

    /** @var string|null The provider's folder, shared drive or file id */
    #[Length(max: 128)]
    public ?string $itemId = null;

    #[Length(max: 255)]
    public ?string $itemName = null;

    /** @var string|null What the root is at the provider: a shared drive or a folder (a single file only on a root of an older release; {@see \DDD\Domain\AI\Services\Connections\AgentConnectionDriveReleasesService::addRoot()} refuses files); or a rule without an item */
    #[Length(max: 24)]
    #[Choice(choices: self::KINDS)]
    public ?string $rootKind = self::KIND_UNKNOWN;

    #[Length(max: 24)]
    #[Choice(choices: self::WAYS)]
    public ?string $releaseWay = self::WAY_PERSON_ROOT;

    #[Length(max: 16)]
    #[Choice(choices: self::STATUSES)]
    public ?string $status = self::STATUS_ACTIVE;

    /** @var string|null The provider's role of the agent's identity on the item (reader, commenter, writer, fileOrganizer) */
    #[Length(max: 24)]
    public ?string $providerRole = null;

    public ?int $grantedByAccountId = null;

    /** @var int|null Release to the agent: the releasing person's own connection whose token created the share */
    public ?int $sourceAgentConnectionId = null;

    /** @var string|null Release to the agent: the provider's permission id of the share (to take it back) */
    #[Length(max: 128)]
    public ?string $providerPermissionId = null;

    /** @var DateTime|null When the root was revoked by a person, or noticed as lost at the provider */
    public ?DateTime $revokedAt = null;

    /** @var int|null The person who revoked it; null for a root lost at the provider */
    public ?int $revokedByAccountId = null;

    /**
     * @var bool|null False: every agent space the connection is released to uses the root. True: only the spaces of
     * its active {@see AgentConnectionDriveRootRelease} rows (none = no space; the owner's own reach is not affected).
     */
    public ?bool $restrictedToAgentSpaces = false;

    /**
     * @var string[] The FILES levels a place (a root) may carry, in the words of the connection's levels
     * ({@see AgentConnectionPermission::LEVELS}): READ = read only; WRITE_WITH_APPROVAL = write with the owner's
     * consent; SEND_BY_RULE = write without consent. A delete counts as a write.
     */
    public const array PLACE_FILES_LEVELS = [
        AgentConnectionPermission::LEVEL_READ,
        AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
        AgentConnectionPermission::LEVEL_SEND_BY_RULE,
    ];

    /**
     * @var string|null The FILES level of this place (one of {@see PLACE_FILES_LEVELS}): READ (the agent reads, every
     * write is refused), WRITE_WITH_APPROVAL (every write the connection allows, a delete included, each with the
     * owner's consent), SEND_BY_RULE (every write the connection allows without the owner's consent, only while the
     * connection's own FILES level is SEND_BY_RULE). Null = the connection's FILES level, unchanged. Never above the
     * connection ({@see findEffectiveFilesLevelUnder()}). Read as null while the column does not exist yet
     * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootSchemaService}).
     */
    #[Length(max: 20)]
    #[Choice(choices: self::PLACE_FILES_LEVELS)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $filesLevel = null;

    /**
     * @var string|null The FILES level the agent works with in this place: the lower of {@see $filesLevel} and the
     * connection's own FILES level ({@see findEffectiveFilesLevelUnder()}); a level of the connection's enum. Filled on
     * the drive answers only, never stored.
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?string $effectiveFilesLevel = null;

    /**
     * @var AgentConnectionDriveRootPlaceLevels|null Who gets this folder and at which step: the owner's place and every
     * team the folder is shared with ({@see AgentConnectionDriveRootPlaceLevel}). Filled on the drive answers only,
     * never stored.
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?AgentConnectionDriveRootPlaceLevels $placeLevels = null;

    /**
     * @var bool|null Whether a write of the agent in this place (create, rename, move, copy into) waits for a person's
     * yes, from the levels alone: true = it asks, false = it writes without asking (an untrusted read of the turn still
     * makes it ask), null = the agent does not write here (the place is READ, the connection's level is below a write,
     * or the root is not active). Computed by the outward gate's own function
     * ({@see AgentConnectionDrivePlaceLevel::findConsentNeedOfFileStepUnder()}) under the connection's own FILES level,
     * for an item that lies in this place only (nested places: the strictest decides; a release to a space may lower
     * the level there). Filled on the drive answers only, never stored.
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?bool $writesNeedConsent = null;

    /**
     * @var bool|null Whether a delete (trash) of the agent in this place waits for a person's yes, as
     * {@see $writesNeedConsent}: a place left as the connection asks before every delete even under SEND_BY_RULE (true),
     * a place set to SEND_BY_RULE under a SEND_BY_RULE connection deletes without asking (false); null = the agent does
     * not delete here (the place is READ, the connection's level is below DELETE_WITH_APPROVAL, or the root is not
     * active). Filled on the drive answers only, never stored.
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?bool $deletesNeedConsent = null;

    /** @var string the root is in the account's own drive (Google "My Drive") */
    public const string SECTION_MY_DRIVE = 'MY_DRIVE';
    /** @var string the root is a shared drive or lies in one */
    public const string SECTION_SHARED_DRIVE = 'SHARED_DRIVE';
    /** @var string the root is a folder someone else shared with the account (outside any shared drive), or lies in one */
    public const string SECTION_SHARED_WITH_ME = 'SHARED_WITH_ME';
    public const array SECTIONS = [self::SECTION_MY_DRIVE, self::SECTION_SHARED_DRIVE, self::SECTION_SHARED_WITH_ME];

    /**
     * @var string|null Where the root lies, for a person: "My Drive › Marketing › Flyer", read at the provider through
     * the parent chain of its item (remembered per connection,
     * {@see \DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootPathsService}); "My Drive" for the rule
     * MY_DRIVE. Null when the provider did not answer, for the rules ALL_SHARED_DRIVES and WHOLE_ACCOUNT and for an
     * ended root. Filled on the drive answers only, never stored. Since 0.25.0
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?string $path = null;

    /**
     * @var string|null The part of the drive the root lies in: MY_DRIVE, SHARED_DRIVE or SHARED_WITH_ME
     * ({@see SECTIONS}); the rule MY_DRIVE is MY_DRIVE, the rules ALL_SHARED_DRIVES and WHOLE_ACCOUNT null; null when the
     * provider did not answer and the stored kind does not tell. Filled on the drive answers only, never stored.
     * Since 0.25.0
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?string $section = null;

    /**
     * @var DateTime|null When the provider last confirmed the root (the check of the roots, or a read of its path);
     * null = not known. Kept in the application's cache, not in a column (it may be forgotten, then null again).
     * Filled on the drive answers only. Since 0.25.0
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?DateTime $lastCheckedAt = null;

    /** The kind of a root from the provider's facts of its item (a shared drive's root item carries its own drive id) */
    public static function kindOfDriveItem(AgentConnectionDriveItem $driveItem): string
    {
        if ($driveItem->driveId !== null && $driveItem->driveId !== '' && $driveItem->driveId === $driveItem->itemId) {
            return self::KIND_SHARED_DRIVE;
        }
        return $driveItem->isFolder() ? self::KIND_FOLDER : self::KIND_FILE;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** @var string The name a shared drive root was stored with before its own name was read (Google's `files.get` answer for a drive's top folder) */
    public const string GENERIC_SHARED_DRIVE_NAME = 'Drive';

    /**
     * Whether the stored name is the generic one of a shared drive's top folder, not the drive's own name: a row
     * stored before the name came from the drive itself; read again at the provider and corrected.
     */
    public function hasGenericSharedDriveName(): bool
    {
        return ($this->rootKind ?? self::KIND_UNKNOWN) === self::KIND_SHARED_DRIVE && trim((string)($this->itemName ?? '')) === self::GENERIC_SHARED_DRIVE_NAME;
    }

    /** Revoked by a person or lost at the provider: kept for the audit, never used */
    public function hasEnded(): bool
    {
        return in_array($this->status, self::ENDED_STATUSES, true);
    }

    public function isRestrictedToAgentSpaces(): bool
    {
        return ($this->restrictedToAgentSpaces ?? false) === true;
    }

    /**
     * The highest level of the connection's enum a place level leaves: READ for READ; for WRITE_WITH_APPROVAL the highest
     * level that still asks for a yes (SEND_WITH_APPROVAL: create, change and delete, each with consent); for
     * SEND_BY_RULE and null no ceiling (SEND_BY_RULE). An unknown stored value counts as READ (fail closed).
     */
    public static function ceilingOfPlaceFilesLevel(?string $placeFilesLevel): string
    {
        return match ($placeFilesLevel) {
            null, AgentConnectionPermission::LEVEL_SEND_BY_RULE => AgentConnectionPermission::LEVEL_SEND_BY_RULE,
            AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL => AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL,
            default => AgentConnectionPermission::LEVEL_READ,
        };
    }

    /**
     * The highest level a place level leaves a PERSON's own writes (a screen of the drive, the drive package): READ for
     * READ (and an unknown stored value, fail closed); for WRITE_WITH_APPROVAL, SEND_BY_RULE and null no ceiling
     * (SEND_BY_RULE): the person's click is the yes. A screen lowers the person's level with it
     * (`AgentConnectionPermission::lowerLevel($personLevel, AgentConnectionDriveRoot::personCeilingOfPlaceFilesLevel($placeLevel))`)
     * and hides every write action below a write level, as `AgentConnectionOperationsService::runPersonStep()` refuses them.
     */
    public static function personCeilingOfPlaceFilesLevel(?string $placeFilesLevel): string
    {
        return match ($placeFilesLevel) {
            null, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_SEND_BY_RULE => AgentConnectionPermission::LEVEL_SEND_BY_RULE,
            default => AgentConnectionPermission::LEVEL_READ,
        };
    }

    /**
     * The FILES level the agent works with in this place under the connection's own FILES level `$connectionFilesLevel`:
     * the lower of the two, never above the connection (a place READ under a connection OFF stays OFF)
     */
    public function findEffectiveFilesLevelUnder(string $connectionFilesLevel): string
    {
        return AgentConnectionPermission::lowerLevel($connectionFilesLevel, static::ceilingOfPlaceFilesLevel($this->filesLevel));
    }

    /**
     * Whether the place level `$placeFilesLevel` is above what the connection's FILES level allows: READ needs READ,
     * WRITE_WITH_APPROVAL a write level (WRITE_WITH_APPROVAL or higher), SEND_BY_RULE the connection's SEND_BY_RULE
     */
    public static function isPlaceFilesLevelAboveConnection(string $placeFilesLevel, string $connectionFilesLevel): bool
    {
        return AgentConnectionPermission::rankOfLevel($placeFilesLevel) > AgentConnectionPermission::rankOfLevel($connectionFilesLevel);
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic(($this->agentConnectionId ?? 0) . '_' . $this->itemId);
    }
}
