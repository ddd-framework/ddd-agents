<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\AuthService;

/** Mounts the operator trait with a hook that admits the superadmins only. */
class OperatorScreenForSuperadminsFixtureController
{
    use OperatorScreenFixtureTrait;

    protected function throwForbiddenUnlessOperatorScreenAllowed(): void
    {
        if (!AuthService::instance()->getAccount()?->roles?->hasRoles(Role::SUPERADMIN)) {
            throw new ForbiddenException('operators only');
        }
    }
}
