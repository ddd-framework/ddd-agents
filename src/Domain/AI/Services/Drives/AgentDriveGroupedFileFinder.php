<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResults;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;

/**
 * Optional beside {@see AgentDriveFileFinder}: a store whose search runs in this process (a connected drive walked
 * over its provider's API) and that searches SEVERAL of its mounts with ONE provider search (the roots of one Google
 * connection: one query over the connection, each hit assigned to its root by its ancestry). `findFiles` asks it for
 * the first page of every group of two or more mounts with the same group key ({@see findGroupKeyOfMount()}) and runs
 * the group in one fiber beside the other places ({@see AgentDriveFindService}). Every mount of the group still gets
 * its own result (its own hits, continuation and deadline cut): the places stay independent sets; a continued page
 * goes per mount through {@see AgentDriveFileFinder::findFiles()}.
 */
interface AgentDriveGroupedFileFinder extends AgentDriveFileFinder
{
    /**
     * The key of the mounts searched together with this one (e.g. the connection and its reach); null = this mount is
     * searched alone (a shared drive searched in one request of its own, a folder filter, a rule root)
     */
    public function findGroupKeyOfMount(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): ?string;

    /**
     * The first page of every mount of the group with one provider search; a mount without a result in the answer is
     * searched alone afterwards by {@see AgentDriveFileFinder::findFiles()}.
     *
     * @throws BadRequestException|ForbiddenException|NotFoundException a refusal of the whole group
     */
    public function findFilesInMounts(AgentToolCallProvenance $callProvenance, AgentDriveMounts $agentDriveMounts, AgentDriveFindRequest $agentDriveFindRequest): AgentDriveFindResults;
}
