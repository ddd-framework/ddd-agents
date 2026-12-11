<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One recipient of a folder (drive root) and its step there: the owner's own conversations (place "owner", the root's
 * own `filesLevel`) or a team the folder is shared with (place "space-<id>", the folder's line in that release,
 * {@see AgentConnectionScopeBoundary::KIND_FOLDER_LEVEL}). Filled on the drive answers only, never stored. Since the
 * connections redesign.
 */
class AgentConnectionDriveRootPlaceLevel extends ValueObject
{
    /** @var string "owner" or "space-<id>" */
    public string $placeKey = '';

    /** @var int|null The team's agent space; null for the owner's place */
    public ?int $agentSpaceId = null;

    /**
     * @var string|null The stored step: for the owner's place one of {@see AgentConnectionDriveRoot::PLACE_FILES_LEVELS},
     * for a team a FILES level; null = as the account
     */
    public ?string $filesLevel = null;

    /** @var string The FILES level the agent works with there in this folder (a level of the connection's enum) */
    public string $effectiveFilesLevel = AgentConnectionPermission::LEVEL_OFF;
}
