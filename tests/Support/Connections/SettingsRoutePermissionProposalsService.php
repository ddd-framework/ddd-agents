<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionProposalsService;

/** A host whose permissions page has its own route: `/settings/accounts/<id>/permissions` */
class SettingsRoutePermissionProposalsService extends AgentConnectionPermissionProposalsService
{
    protected function buildPermissionPagePath(AgentConnection $agentConnection): string
    {
        return '/settings/accounts/' . (int)$agentConnection->id . '/permissions';
    }
}
