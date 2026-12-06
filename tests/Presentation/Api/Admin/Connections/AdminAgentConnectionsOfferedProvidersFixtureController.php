<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Connections;

use DDD\Domain\Common\Entities\Accounts\Account;

/** A controller that offers only the providers of the test (`isProviderOffered()`) */
class AdminAgentConnectionsOfferedProvidersFixtureController extends AdminAgentConnectionDrivesFixtureController
{
    /** @var string[] */
    public array $offeredProviders = ['GOOGLE'];

    public function requireProviderOfferedForTest(string $provider, Account $account): void
    {
        $this->requireProviderOffered($provider, $account);
    }

    protected function isProviderOffered(string $provider, Account $account): bool
    {
        return in_array($provider, $this->offeredProviders, true);
    }
}
