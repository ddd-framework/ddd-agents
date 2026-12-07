<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use Google\Client as GoogleClient;

/** The Google adapter over a given client (a mocked HTTP client), without a connection or its tokens */
class GivenClientGoogleAgentConnectionAdapter extends GoogleAgentConnectionAdapter
{
    public function __construct(GoogleClient $googleClient)
    {
        $this->authorizedClient = $googleClient;
    }
}
