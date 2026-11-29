<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Listeners\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Told right after a drive step renamed, moved or trashed an item at the provider, so a domain that keeps a copy of
 * the drive's tree (a mirror of an external space) follows at once instead of serving the old name or folder. Runs for
 * a direct step and for an approved request alike, only after the provider accepted the write. Registered by this tag
 * (autoconfigured); every listener is told.
 */
#[AutoconfigureTag(AgentConnectionDriveItemWrittenListener::TAG)]
interface AgentConnectionDriveItemWrittenListener
{
    public const string TAG = 'ai.connections.drive_item_written_listener';

    /**
     * @param string $stepKind one of AgentConnectionDriveStepsService::STEP_RENAME, STEP_MOVE, STEP_TRASH
     * @param string $providerItemId the item the step wrote
     * @param AgentConnectionDriveItem|null $writtenItem the item as the provider answered (null for a trash)
     */
    public function onDriveItemWritten(AgentConnectionOperation $agentConnectionOperation, string $stepKind, string $providerItemId, ?AgentConnectionDriveItem $writtenItem): void;
}
