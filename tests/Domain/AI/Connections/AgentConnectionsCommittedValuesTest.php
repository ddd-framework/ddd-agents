<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionAdapterSettings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Services\Connections\AgentConnectionConnectsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/** Values that are no secret are committed in the configuration; the environment stays the fallback */
class AgentConnectionsCommittedValuesTest extends UnitTestCase
{
    public function testACommittedPublicBaseUrlWinsOverTheEnvironment(): void
    {
        $configuration = AgentConnectionsConfiguration::fromArray(['publicBaseUrl' => 'https://app.example.org/', 'publicBaseUrlEnvironmentVariable' => 'AGENT_CONNECTIONS_TEST_UNSET_BASE_URL']);
        self::assertSame('https://app.example.org', $configuration->getPublicBaseUrl());
        self::assertSame('', AgentConnectionsConfiguration::fromArray(['publicBaseUrlEnvironmentVariable' => 'AGENT_CONNECTIONS_TEST_UNSET_BASE_URL'])->getPublicBaseUrl(), 'no value, no variable: empty');
    }

    public function testTheCallbackPathFollowsTheMountOfTheRoutes(): void
    {
        $fallbackPath = AgentConnectionConnectsService::CALLBACK_PATH;
        self::assertSame('/api/client/connections/oauth/%s/callback', AgentConnectionsConfiguration::fromArray(['oAuthCallbackPath' => '/api/client/connections/oauth/%s/callback'])->getOAuthCallbackPath($fallbackPath));
        self::assertSame($fallbackPath, AgentConnectionsConfiguration::fromArray([])->getOAuthCallbackPath($fallbackPath));
        self::assertSame($fallbackPath, AgentConnectionsConfiguration::fromArray(['oAuthCallbackPath' => 'oauth/callback'])->getOAuthCallbackPath($fallbackPath), 'a path without the provider is ignored');
    }

    public function testTheClientIdIsReadAsACommittedValue(): void
    {
        $adapterSettings = AgentConnectionAdapterSettings::fromConfiguration(['clientId' => ' 1234.apps.example ', 'clientIdEnvironmentVariable' => 'X']);
        self::assertSame('1234.apps.example', $adapterSettings->clientId);
        self::assertSame('', AgentConnectionAdapterSettings::fromConfiguration([])->clientId);
    }
}
