<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionProposalsService;
use DDD\Tests\Agents\Support\Connections\SettingsRoutePermissionProposalsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The permission link of a refusal (and of the Slack cards): by default `<settingsPagePath>/<id>/rights` as before; a
 * host with another settings route points it elsewhere through the path hook, the query stays
 */
class AgentConnectionPermissionLinkPathTest extends UnitTestCase
{
    public function testTheDefaultPathIsTheRightsTabOfTheSettingsPage(): void
    {
        $agentConnection = static::buildConnection();
        $profileLink = (new AgentConnectionPermissionProposalsService())->buildProfileLink($agentConnection, 'MAIL', 'space:7', true, 31);

        self::assertSame(
            AgentConnectionsConfiguration::current()->buildConnectionPageUrl(52, AgentConnectionsConfiguration::CONNECTION_PAGE_TAB_RIGHTS, ['capability' => 'MAIL', 'place' => 'space:7', 'cell' => AgentConnectionPermissionProposalsService::LINK_CELL_EDITOR, 'refusal' => 31]),
            $profileLink
        );
        self::assertStringContainsString(rtrim(AgentConnectionsConfiguration::current()->getSettingsPagePath(), '/') . '/52/rights?', $profileLink);
    }

    public function testAHostPointsTheLinkToItsOwnRoute(): void
    {
        $profileLink = (new SettingsRoutePermissionProposalsService())->buildProfileLink(static::buildConnection(), 'FILES', 'owner');

        self::assertSame(
            rtrim(AgentConnectionsConfiguration::current()->getPublicBaseUrl(), '/') . '/settings/accounts/52/permissions?capability=FILES&place=owner',
            $profileLink
        );
    }

    protected static function buildConnection(): AgentConnection
    {
        $agentConnection = new AgentConnection();
        $agentConnection->id = 52;
        $agentConnection->provider = 'GOOGLE';
        return $agentConnection;
    }
}
