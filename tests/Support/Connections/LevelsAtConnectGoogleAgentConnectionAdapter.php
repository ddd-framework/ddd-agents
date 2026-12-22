<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

/**
 * A configured Google adapter without Google: the consent URL records the scopes and the state it was built with, the
 * code exchange answers the grant the test set
 */
class LevelsAtConnectGoogleAgentConnectionAdapter extends GrantingGoogleAgentConnectionAdapter
{
    /** @var string[] the scopes of the last consent URL */
    public array $requestedScopes = [];

    public string $lastState = '';

    public function isConfigured(): bool
    {
        return true;
    }

    public function buildAuthorizationUrl(string $state, string $redirectUri, array $scopes, ?string $loginHint, string $codeChallenge): string
    {
        $this->requestedScopes = $scopes;
        $this->lastState = $state;
        return 'https://consent.example/?state=' . rawurlencode($state);
    }
}
