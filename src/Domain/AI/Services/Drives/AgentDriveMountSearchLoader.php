<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindRequest;
use DDD\Domain\AI\Entities\Drives\AgentDriveFindResult;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearch;
use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearches;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Optional beside {@see AgentDriveFileFinder}: a store whose search of a mount is ONE HTTP request offers it as an
 * {@see AgentDriveMountSearch}, so a `findFiles` call over several mounts sends it through Argus side by side with the
 * other mounts ({@see AgentDriveFindService}). A mount without such a request (a search that runs in this process, e.g.
 * a connected drive walked over the provider's API) is searched by its finder while the Argus calls travel. A call over
 * one mount never uses it.
 */
#[AutoconfigureTag(AgentDriveMountSearchLoader::TAG)]
interface AgentDriveMountSearchLoader
{
    public const string TAG = 'ai.agent_drive_mount_search_loader';

    /** The store whose mounts this loader prepares ({@see AgentDriveStore::getStoreName()}) */
    public function getStoreName(): string;

    /**
     * The prepared request of this mount's search; null when the search is no single request here (the finder then
     * searches the mount in this process).
     *
     * @throws BadRequestException|ForbiddenException|NotFoundException a refusal, as {@see AgentDriveFileFinder::findFiles()} throws it
     */
    public function buildMountSearch(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest): ?AgentDriveMountSearch;

    /**
     * Called once after the answers arrived, before {@see completeMountSearch()}, with this store's searches of the call
     * (answered or not): a store that ranks the hits of several mounts together does it here.
     */
    public function acceptMountSearchAnswers(AgentToolCallProvenance $callProvenance, AgentDriveMountSearches $agentDriveMountSearches): void;

    /**
     * The mount's result from its answer. A search without a usable answer (an error status, no answer) may be run
     * again the store's own way.
     *
     * @throws BadRequestException|ForbiddenException|NotFoundException a refusal, as {@see AgentDriveFileFinder::findFiles()} throws it
     */
    public function completeMountSearch(AgentToolCallProvenance $callProvenance, AgentDriveMount $agentDriveMount, AgentDriveFindRequest $agentDriveFindRequest, AgentDriveMountSearch $agentDriveMountSearch): AgentDriveFindResult;
}
