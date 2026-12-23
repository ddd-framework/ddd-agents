<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\AuthService;

/** Mounts the operator trait behind a general gate: every admin passes, a login-only account does not. */
class OperatorScreenForAdminsFixtureController
{
    use OperatorScreenFixtureTrait;

    protected function throwForbiddenUnlessOperatorScreenAllowed(): void
    {
        if (!AuthService::instance()->getAccount()?->roles?->isAdmin()) {
            throw new ForbiddenException('admins only');
        }
    }
}
