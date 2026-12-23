<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

/** An operator trait as the sandbox and browser packages ship one: its access hook is empty by default. */
trait OperatorScreenFixtureTrait
{
    protected function throwForbiddenUnlessOperatorScreenAllowed(): void
    {
    }
}
