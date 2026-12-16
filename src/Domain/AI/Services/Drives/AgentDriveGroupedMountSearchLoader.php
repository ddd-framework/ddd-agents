<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearch;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;

/**
 * Optional beside {@see AgentDriveMountSearchLoader}: a store that searches SEVERAL of its mounts with ONE request (a
 * search across spaces) offers it here. `findFiles` asks it for the first page of every group of two or more mounts of
 * the store it calls groupable ({@see isGroupableMount()}) ({@see AgentDriveFindService}); the one request goes out through Argus beside the other places, its answer
 * reaches {@see AgentDriveMountSearchLoader::acceptMountSearchAnswers()} once, and every mount of the group is then
 * completed with that answer by {@see AgentDriveMountSearchLoader::completeMountSearch()} (the store splits it into
 * the mounts' pages, so every place keeps its own hits and name). Null = no grouped request: each mount goes alone.
 *
 * A continued page is grouped too when the loader has the optional public method
 * `isGroupableContinuation(string $continuation): bool` and answers true for the continuation: the mounts that continue
 * from that same continuation (a store gives every mount of a grouped page the same one) are then offered as one group
 * with it as the request's continuation ({@see AgentDriveFindService::isGroupableContinuation()}). Without the method
 * only first pages are grouped.
 */
interface AgentDriveGroupedMountSearchLoader extends AgentDriveMountSearchLoader
{
    /** Whether this mount may join a grouped search (e.g. false for a mount searched in this process) */
    public function isGroupableMount(AgentDriveMount $agentDriveMount): bool;

    /**
     * One request for the search of all these mounts (the same request: first page each, or the same groupable
     * continuation); null when they cannot be
     * searched together (each mount then goes alone). The answer's `mountKey` is the store's own key of the group.
     *
     * @throws BadRequestException|ForbiddenException|NotFoundException a refusal of the whole group
     */
    public function buildGroupedMountSearch(AgentToolCallProvenance $callProvenance, AgentDriveMounts $agentDriveMounts, AgentDriveFindRequest $agentDriveFindRequest): ?AgentDriveMountSearch;
}
