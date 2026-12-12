<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\AI\Repo\DB\AgentSpaces\Anchors\DBAgentSpaceAnchors;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\Base\Entities\EntitySet;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;

/**
 * The anchors of agent spaces ({@see AgentSpaceAnchor}).
 *
 * @property AgentSpaceAnchor[] $elements
 * @method AgentSpaceAnchor getByUniqueKey(string $uniqueKey)
 * @method AgentSpaceAnchor[] getElements()
 * @method AgentSpaceAnchor first()
 * @method static AgentSpaceAnchorsService getService()
 */
#[LazyLoadRepo(LazyLoadRepo::DB, DBAgentSpaceAnchors::class)]
class AgentSpaceAnchors extends EntitySet
{
    use QueryOptionsTrait;

    public const string SERVICE_NAME = AgentSpaceAnchorsService::class;
}
