<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionOAuthGrant;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;

/** A Google adapter whose code exchange answers a fixed grant (no request to Google) */
class GrantingGoogleAgentConnectionAdapter extends GoogleAgentConnectionAdapter
{
    public function __construct(public AgentConnectionOAuthGrant $oAuthGrant)
    {
    }

    public function exchangeAuthorizationCode(string $authorizationCode, string $redirectUri, string $codeVerifier): AgentConnectionOAuthGrant
    {
        return $this->oAuthGrant;
    }
}
