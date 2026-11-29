<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The search of one store behind `findFiles` ({@see \DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage}): the
 * tool asks every mount of the call (or the one it names) and merges the answers. Optional beside
 * {@see AgentDriveStore}; a store without it is left out of the search and named. Every answer is under the rights of
 * the call: what the caller may not see is not found, never named.
 */
#[AutoconfigureTag(AgentDriveFileFinder::TAG)]
interface AgentDriveFileFinder
{
    public const string TAG = 'ai.agent_drive_file_finder';

    /** The store whose mounts this finder searches ({@see AgentDriveStore::getStoreName()}) */
    public function getStoreName(): string;

    /** Whether this finder searches the mount (a store may search some of its mounts only) */
    public function searchesMount(AgentDriveMount $agentDriveMount): bool;

    /**
     * One page of hits in one mount.
     *
     * @throws BadRequestException a filter value the store refuses, a folder that is none
     * @throws ForbiddenException the mount is no longer reachable
     */
    public function findFiles(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): AgentDriveFindResult;
}
