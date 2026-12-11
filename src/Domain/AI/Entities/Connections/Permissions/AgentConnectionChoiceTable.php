<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * "Which connection does the agent take?" for one agent space: per capability the main connection, the
 * others that may, the ones that may not. Its chat channels inherit. The order the agent follows: the connection the
 * person names, else the main one, else the only one that may, else it asks. Since the permissions release.
 */
class AgentConnectionChoiceTable extends ValueObject
{
    public ?int $agentSpaceId = null;

    /** @var string The place: "owner" (the viewer's own conversations) or "space-<id>" */
    public string $placeKey = '';

    public string $agentSpaceLabel = '';

    /** @var string|null Who works there, in the application's words */
    public ?string $agentSpaceDescription = null;

    /** @var AgentConnectionChoiceRows One per capability a listed connection has, in the order of the capabilities */
    public AgentConnectionChoiceRows $rows;

    public function __construct()
    {
        parent::__construct();
        $this->rows = AgentConnectionChoiceRows::newInstance();
    }
}
