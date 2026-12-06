<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Tests\Agents\Support\UnitTestCase;

/** A mounted controller refuses a provider it does not offer before any connect starts */
class AdminAgentConnectionsOfferedProvidersTest extends UnitTestCase
{
    public function testAProviderTheControllerDoesNotOfferIsRefused(): void
    {
        $controller = new AdminAgentConnectionsOfferedProvidersFixtureController();
        $account = Account::newInstance();
        $controller->requireProviderOfferedForTest('GOOGLE', $account);

        $this->expectException(AgentConnectionRefusedException::class);
        $this->expectExceptionMessage('provider_not_offered: IMAP');
        $controller->requireProviderOfferedForTest('IMAP', $account);
    }
}
