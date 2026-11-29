<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A reference form of drive items beside the own drive's `drive/<id>`: `<prefix><id>` (e.g. `external/<id>`, an item
 * of a connected external drive). Every file tool takes it through {@see AgentDriveStoresService::resolveDrivePath()}:
 * one grammar for every file capability. The resolver names the call's mount that holds the item; the store of that
 * mount reads the item under the call's reach. The prefix is reserved: a path of the own drive never starts with it.
 * Services carrying the tag are collected; a reference is never a registered file source.
 */
#[AutoconfigureTag(AgentDriveReferenceResolver::TAG)]
interface AgentDriveReferenceResolver
{
    public const string TAG = 'ai.agent_drive_reference_resolver';

    /** The prefix of the references, with its slash (`external/`) */
    public function getReferencePrefix(): string;

    /**
     * The mount of the call that holds the item `$itemId`; null when the item exists in no mount of the call (its
     * space is not mounted, or the item is unknown).
     */
    public function findMountOfReference(AgentDriveMounts $agentDriveMounts, int $itemId): ?AgentDriveMount;
}
