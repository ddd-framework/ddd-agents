<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionRelease;
use DDD\Domain\AI\Services\Connections\AgentConnectionReleasesService;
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
use DDD\Infrastructure\Traits\Serializer\Attributes\HideProperty;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;

/**
 * One release of a connection to others, with the highest level they may use and the boundaries (folders, labels,
 * calendars) that hold for that target. Two target kinds: one agent space ({@see TARGET_AGENT_SPACE}, everyone working
 * in it) or every space the granting account may share the connection with, those created later included
 * ({@see TARGET_ACCOUNT_SPACES}, resolved when it is read). The one release mechanism for every capability and both
 * modes: the visibility AGENT_SPACE of a connection is an active release, OWNER_ONLY is none. A system connection
 * without a release is used by nobody. Revoking keeps the row (audit).
 *
 * Precedence: in a space with an active release of the whole connection of its own, that release defines the levels,
 * the boundaries and the main marks there, lower or higher than the release to every space of the account; every other
 * space the latter covers gets its levels. A release for drive roots only ({@see isDriveRootsOnly()}) does not shadow
 * it: the roots work inside it, and of the two the higher ceiling counts.
 *
 * @property AgentConnectionReleases $parent
 * @method AgentConnectionReleases getParent()
 * @method static AgentConnectionReleasesService getService()
 */
#[QueryOptions]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['agentConnectionId', 'revokedAt'])]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['agentSpaceId'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionRelease::class)]
class AgentConnectionRelease extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** @var string everyone working in the space (membership is the application's answer) */
    public const string TARGET_AGENT_SPACE = 'AGENT_SPACE';

    /**
     * @var string every space the granting account ({@see $grantedByAccountId}) may share the connection with, those
     * created later included: no `agentSpaceId`, the spaces are asked of the application whenever the release is read
     * ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionsService::findAgentSpaceIdsCoveredByAccountSpacesRelease()},
     * fail closed). At most one active release of this kind per connection.
     */
    public const string TARGET_ACCOUNT_SPACES = 'ACCOUNT_SPACES';

    public ?int $agentConnectionId = null;

    #[LazyLoad(repoType: LazyLoadRepo::DB, addAsParent: true)]
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE)]
    public ?AgentConnection $agentConnection;

    #[Length(max: 24)]
    #[Choice(choices: [self::TARGET_AGENT_SPACE, self::TARGET_ACCOUNT_SPACES])]
    public string $targetType = self::TARGET_AGENT_SPACE;

    /**
     * @var int|null TARGET_AGENT_SPACE: the space. TARGET_ACCOUNT_SPACES: null as stored, the covered space on a
     * projection ({@see projectedToAgentSpace()})
     */
    public ?int $agentSpaceId = null;

    /**
     * @var AgentConnectionCapabilityCeilings|null The ceiling per capability. A capability not named here is not
     * shared, also one the connection gains later. Each is also capped by the connection's own level.
     */
    public ?AgentConnectionCapabilityCeilings $capabilityCeilings;

    /** @var AgentConnectionScopeBoundaries|null Boundaries for this target; empty = none beyond the connection's own */
    public ?AgentConnectionScopeBoundaries $scopeBoundaries;

    /** @var int|null who granted the release; for TARGET_ACCOUNT_SPACES also the account whose spaces it covers */
    public ?int $grantedByAccountId = null;

    public ?DateTime $revokedAt = null;

    public ?int $revokedByAccountId = null;

    /**
     * @var int|null Set only on a projection of a release to every space of an account onto one covered space
     * ({@see projectedToAgentSpace()}): the id of that stored release. No column; a projection is never written.
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?int $projectedFromReleaseId = null;

    /** Whether the release covers every space its granting account may share the connection with ({@see TARGET_ACCOUNT_SPACES}) */
    public function isToAccountSpaces(): bool
    {
        return $this->targetType === self::TARGET_ACCOUNT_SPACES;
    }

    /** Whether this object is a projection of a release to every space of an account onto one space (never stored) */
    public function isProjection(): bool
    {
        return $this->projectedFromReleaseId !== null;
    }

    /** The account whose spaces a stored release of {@see TARGET_ACCOUNT_SPACES} covers; null for every other release */
    public function findAccountIdWhoseSpacesAreCovered(): ?int
    {
        return $this->isToAccountSpaces() ? $this->grantedByAccountId : null;
    }

    /**
     * The release to every space of an account as it holds in one covered space: the same levels and boundaries, the
     * main marks of that space ({@see AgentConnectionCapabilityCeiling::$mainInAgentSpaceIds}), `agentSpaceId` set and
     * no id ({@see $projectedFromReleaseId} names the stored row). Read only: a projection is never written.
     */
    public function projectedToAgentSpace(int $agentSpaceId): static
    {
        $projectedRelease = static::newInstance();
        $projectedRelease->agentConnectionId = $this->agentConnectionId;
        $projectedRelease->targetType = self::TARGET_ACCOUNT_SPACES;
        $projectedRelease->agentSpaceId = $agentSpaceId;
        $projectedRelease->capabilityCeilings = ($this->capabilityCeilings ?? null)?->projectedToAgentSpace($agentSpaceId);
        $projectedRelease->scopeBoundaries = $this->scopeBoundaries ?? null;
        $projectedRelease->grantedByAccountId = $this->grantedByAccountId;
        $projectedRelease->revokedAt = $this->revokedAt;
        $projectedRelease->projectedFromReleaseId = isset($this->id) ? (int)$this->id : 0;
        return $projectedRelease;
    }

    /** Whether the connection is the main one of `$capability` in this release's agent space ({@see AgentConnectionCapabilityCeiling::$isMainInAgentSpace}) */
    public function isMainForCapability(string $capability): bool
    {
        return ($this->capabilityCeilings ?? null)?->isMainForCapability($capability) ?? false;
    }

    /** The ceiling of one capability; OFF when it is not released */
    public function getCeilingOfCapability(string $capability): string
    {
        return ($this->capabilityCeilings ?? null)?->getLevelOf($capability) ?? AgentConnectionPermission::LEVEL_OFF;
    }

    /**
     * @var string The ceiling that caps nothing: the capability works in the space at the connection's own level, now
     * and after every later change of that level ("as the connection"). The read time cap is the lower of the
     * connection's level and the ceiling, so the highest level of the enum follows the connection up and down; the
     * release of a system connection to its own space has always been stored this way, and a team share of drive roots
     * ({@see isDriveRootsOnly()}) written at the connection's level, or without a level, stores it.
     */
    public const string CEILING_AS_CONNECTION = AgentConnectionPermission::LEVEL_SEND_BY_RULE;

    /**
     * The ceiling of one capability as an explicit cap: null when the release caps nothing there ("as the connection",
     * {@see CEILING_AS_CONNECTION}), else the stored level (OFF when the capability is not released). A team share
     * stored before team shares followed their connection, at the connection's level of that day, reads as an explicit cap: only
     * `app:agent:connections:team-shares-follow-connection --apply` turns it into "as the connection".
     */
    public function findExplicitCeilingOfCapability(string $capability): ?string
    {
        $ceiling = $this->getCeilingOfCapability($capability);
        return $ceiling === self::CEILING_AS_CONNECTION ? null : $ceiling;
    }

    /** @return string[] values of one boundary kind for this target */
    public function getScopeBoundaryValues(string $kind): array
    {
        return ($this->scopeBoundaries ?? null)?->getValuesOfKind($kind) ?? [];
    }

    public function isActive(): bool
    {
        return $this->revokedAt === null;
    }

    /**
     * Whether the release exists only for drive roots released to its space: FILES alone, on those roots
     * ({@see AgentConnectionScopeBoundary::KIND_DRIVE_ROOTS_ONLY}); a share of the whole connection answers false
     */
    public function isDriveRootsOnly(): bool
    {
        return ($this->scopeBoundaries ?? null)?->isDriveRootsOnly() ?? false;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }
}
