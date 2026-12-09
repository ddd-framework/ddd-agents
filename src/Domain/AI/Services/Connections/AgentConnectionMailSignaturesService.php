<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignature;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatures;
use DDD\Domain\Base\Services\EntitiesService;

/**
 * Reads and writes of {@see AgentConnectionMailSignature}.
 *
 * @method AgentConnectionMailSignature|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentConnectionMailSignatures findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method AgentConnectionMailSignature update(AgentConnectionMailSignature &$entity)
 */
class AgentConnectionMailSignaturesService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentConnectionMailSignature::class;
}
