<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Chronicles;

use DDD\Domain\AI\Repo\DB\Chronicles\DBChronicleNodes;
use DDD\Domain\AI\Services\Chronicles\ChronicleNodesService;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptions;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * Entries of the agent's chronicle.
 *
 * @property ChronicleNode[] $elements
 * @method ChronicleNode getByUniqueKey(string $uniqueKey)
 * @method ChronicleNode|null first()
 * @method ChronicleNode[] getElements()
 * @method static ChronicleNodesService getService()
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBChronicleNodes::class)]
#[QueryOptions]
class ChronicleNodes extends EntitySet
{
    use QueryOptionsTrait;

    public const string SERVICE_NAME = ChronicleNodesService::class;
}
