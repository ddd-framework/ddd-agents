<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use Google\Client as GoogleClient;

/** The Google adapter over a given client (a mocked HTTP client) and a given connection, without its tokens */
class GivenConnectionGoogleAgentConnectionAdapter extends GivenClientGoogleAgentConnectionAdapter
{
    public function __construct(GoogleClient $googleClient, AgentConnection $agentConnection)
    {
        parent::__construct($googleClient);
        $this->agentConnection = $agentConnection;
    }
}
