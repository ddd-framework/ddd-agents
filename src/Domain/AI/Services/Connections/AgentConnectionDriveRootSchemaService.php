<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionDriveRootModel;

/**
 * Whether `AgentConnectionDriveRoots` holds the FILES level of a place (the column `filesLevel`). The
 * code runs before its DDL: until the column exists the repository of the roots reads and writes the other columns
 * only, every place inherits its connection's FILES level ({@see AgentConnectionDrivePlaceLevelsService}), the drive
 * answers say `placeFilesLevelsAvailable: false` and the route that sets a place's level answers 409 with the missing
 * column. The probe and its cache are those of {@see AgentConnectionAddedColumnsSchemaService}.
 */
class AgentConnectionDriveRootSchemaService extends AgentConnectionAddedColumnsSchemaService
{
    /** @var string The prefix of the cache key of the table's complete verdict */
    public const string COMPLETE_VERDICT_CACHE_KEY_PREFIX = 'ddd-agents.driveRootSchema.complete.';

    /** @var string[] The columns of the roots added for the place levels */
    public const array DRIVE_ROOT_COLUMNS = ['filesLevel'];

    protected function getProbedColumnsByTableName(): array
    {
        return [(string)DBAgentConnectionDriveRootModel::getTableName() => static::DRIVE_ROOT_COLUMNS];
    }

    /** Whether a place may carry a FILES level of its own here (the column exists) */
    public function arePlaceFilesLevelsAvailable(): bool
    {
        return $this->isAddedSchemaComplete();
    }
}
