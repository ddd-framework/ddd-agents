<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\ObjectSet;
use DDD\Domain\AI\Repo\Argus\Drives\ArgusAgentDriveMountSearches;

/**
 * The mount searches of one `findFiles` call that run side by side ({@see AgentDriveMountSearch}), keyed by mount
 *
 * @property AgentDriveMountSearch[] $elements
 * @method AgentDriveMountSearch[] getElements()
 * @method AgentDriveMountSearch|null getByUniqueKey(string $uniqueKey)
 */
#[LazyLoadRepo(LazyLoadRepo::ARGUS, ArgusAgentDriveMountSearches::class)]
class AgentDriveMountSearches extends ObjectSet
{
    /** The search of the mount; null when the mount has none here */
    public function findByMountKey(string $mountKey): ?AgentDriveMountSearch
    {
        foreach ($this->getElements() as $agentDriveMountSearch) {
            if ($agentDriveMountSearch->mountKey === $mountKey) {
                return $agentDriveMountSearch;
            }
        }
        return null;
    }
}
