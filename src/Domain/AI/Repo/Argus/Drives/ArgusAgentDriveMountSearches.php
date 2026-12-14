<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\Argus\Drives;

use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearches;
use DDD\Domain\Base\Repo\Argus\Attributes\ArgusLoad;
use DDD\Domain\Base\Repo\Argus\Traits\ArgusTrait;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusCache;

/**
 * The plural container of the mount searches of ONE `findFiles` call over several mounts: its children are the
 * per-mount {@see ArgusAgentDriveMountSearch} calls, sent together by {@see sendArgusLoadRequests()} and received by
 * {@see receiveArgusLoadResponses()} with the call's deadline (calls still pending then are cancelled). No endpoint of
 * its own; the batch's timeout is set on this root by the caller.
 *
 * @property ArgusAgentDriveMountSearch[] $elements
 * @method ArgusAgentDriveMountSearch[] getElements()
 */
#[ArgusLoad(cacheLevel: ArgusCache::CACHELEVEL_NONE, cacheTtl: 0)]
class ArgusAgentDriveMountSearches extends AgentDriveMountSearches
{
    use ArgusTrait;
}
