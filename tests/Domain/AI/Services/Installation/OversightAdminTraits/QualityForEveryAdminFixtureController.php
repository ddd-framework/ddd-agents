<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Api\Admin\Quality\AdminAgentQualityTrait;

/** Mounts the quality trait behind an admin gate: a login-only account is refused, every admin passes. */
class QualityForEveryAdminFixtureController
{
    use AdminAgentQualityTrait;

    protected function throwForbiddenUnlessAgentQualityAllowed(): void
    {
        if (!AuthService::instance()->getAccount()?->roles?->isAdmin()) {
            throw new ForbiddenException('admins only');
        }
    }
}
