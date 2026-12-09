<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionDriveRootRelease;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootReleasesService;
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
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * One release of a drive root to one agent space: who released it and when (the row's creation), and who took it
 * back and when. A root restricted to agent spaces ({@see AgentConnectionDriveRoot::$restrictedToAgentSpaces}) is used
 * only in the spaces of its active rows; a release narrows, it never grants: the space still needs the connection's
 * own release ({@see AgentConnectionRelease}), whose ceiling is the level there. Revoking keeps the row (audit).
 *
 * @property AgentConnectionDriveRootReleases $parent
 * @method AgentConnectionDriveRootReleases getParent()
 * @method static AgentConnectionDriveRootReleasesService getService()
 */
#[QueryOptions]
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['agentConnectionId', 'revokedAt'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentConnectionDriveRootRelease::class)]
class AgentConnectionDriveRootRelease extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    #[NotNull]
    public ?int $agentConnectionDriveRootId;

    #[LazyLoad(repoType: LazyLoadRepo::DB, addAsParent: true)]
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE)]
    public ?AgentConnectionDriveRoot $agentConnectionDriveRoot;

    /** @var int|null The connection of the root (kept on the row: the releases of a connection are read in one query) */
    #[NotNull]
    public ?int $agentConnectionId;

    /** @var int|null The agent space that may use the root */
    #[NotNull]
    public ?int $agentSpaceId;

    public ?int $grantedByAccountId = null;

    public ?DateTime $revokedAt = null;

    public ?int $revokedByAccountId = null;

    /**
     * @var string|null The FILES level of the space's share as stored, the way `filesLevel` of a root reads: null = as
     * the connection (the share follows every change of the connection's FILES level, up and down), else the fixed cap
     * a person chose below the connection's level (READ, DRAFT, WRITE_WITH_APPROVAL, …). Read from the connection's
     * active release to the space: the team share of its released roots, or the share of the whole connection; null
     * when none stands there (the release is "not in effect yet") or this release was taken back. Filled on the drive
     * answers only, never stored.
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?string $teamFilesLevel = null;

    /**
     * @var string|null The FILES level the agent works with in this space on this root: the lowest of the connection's
     * own FILES level of now (lowered to what the application allows), the explicit `teamFilesLevel` and the root's
     * own place level (`filesLevel` of the root); OFF when no release of the connection stands in the space; null for a
     * release taken back. Filled on the drive answers only, never stored.
     */
    #[DatabaseColumn(ignoreProperty: true)]
    public ?string $effectiveTeamFilesLevel = null;

    public function isActive(): bool
    {
        return $this->revokedAt === null;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->id ?? spl_object_id($this));
    }
}
