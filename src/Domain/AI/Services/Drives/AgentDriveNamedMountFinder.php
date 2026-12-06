<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;

/**
 * Optional port of an {@see AgentDriveStore}: the mount of a space a call names by `drivespaces/<mountName>/…` although
 * the store did not mount it in {@see AgentDriveStore::findMountsOfCall()} (a space that exists but was never opened,
 * one beyond the spaces a host mounts wholesale). {@see AgentDriveStoresService::resolveDrivePath()} asks every store,
 * in order, before it refuses a mount name; the first mount answered joins the call's mounts for the rest of the call
 * and the path resolves against it.
 *
 * The store decides rights and opening, and builds the mount the way it builds its other mounts (same title, mode,
 * audience and outward visibility). On top, the package keeps a found mount read-only in an evaluation case's
 * workspace unless the case's `writableMounts` name it, and every write tool applies
 * {@see AgentDriveMount::getEffectiveWriteMode()} as for any mount.
 *
 * Compatibility: the method is no part of {@see AgentDriveStore}, so a store of an older package keeps working. The
 * registry asks a store that has the method (`method_exists`), whether or not it declares this interface, so a store
 * that must also run beside an older ddd-agents can implement the method without naming the interface.
 */
interface AgentDriveNamedMountFinder
{
    /**
     * The mount of the space the call names by `$mountName` (the folder below `drivespaces/`, as the agent wrote it);
     * null when the store has no such space for the call or the caller may not read it (the default).
     */
    public function findNamedMountOfCall(AgentToolCallProvenance $callProvenance, string $mountName): ?AgentDriveMount;
}
