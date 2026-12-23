<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Api\Admin\Quality\AdminAgentEvalsTrait;

/**
 * Mounts the evals trait behind the general agent gate of a host whose agent users hold a role of their own: the role
 * probes (login only, admin only) are refused, every agent user passes.
 */
class EvalsBehindTheAgentRoleFixtureController
{
    use AdminAgentEvalsTrait;

    public const string AGENT_USER_ROLE = 'agentUser';

    protected function throwForbiddenUnlessAgentEvalsAllowed(): void
    {
        if (!AuthService::instance()->getAccount()?->roles?->hasRoles(self::AGENT_USER_ROLE)) {
            throw new ForbiddenException('agent users only');
        }
    }
}
