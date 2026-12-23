<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\ControlPanel;

use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Api\Admin\ControlPanel\Dtos\AdminAgentControlPanelStatisticsGetRequestDto;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The cached statistics of the control panel are kept per reader partition: readers of all agent rows share one entry,
 * every other reader has an entry of its own account, so a reader never gets the top conversations filtered for
 * another one.
 */
class AdminAgentControlPanelStatisticsCacheKeyTest extends IntegrationTestCase
{
    protected ?Account $accountBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBefore = AuthService::instance()->getAccount();
    }

    protected function tearDown(): void
    {
        AuthService::instance()->setAccount($this->accountBefore);
        parent::tearDown();
    }

    public function testReadersOfAllAgentRowsShareTheStatisticsEntryAndEveryOtherReaderHasItsOwn(): void
    {
        $controller = new AdminAgentControlPanelWithRecordedCacheKeysFixtureController();
        foreach ([[1, Role::SUPERADMIN], [2, Role::SUPERADMIN], [3, Role::LOGIN], [4, Role::LOGIN], [3, Role::LOGIN]] as [$accountId, $roleName]) {
            $this->authenticate($accountId, $roleName);
            $controller->getAgentControlPanelStatistics($this->buildRequest());
        }
        [$firstFullReader, $secondFullReader, $firstReader, $secondReader, $firstReaderAgain] = $controller->readCacheKeys;
        self::assertSame($firstFullReader, $secondFullReader, 'readers of all agent rows share one entry');
        self::assertNotSame($firstFullReader, $firstReader);
        self::assertNotSame($firstReader, $secondReader, 'two other readers never share an entry');
        self::assertSame($firstReader, $firstReaderAgain);
    }

    protected function buildRequest(): AdminAgentControlPanelStatisticsGetRequestDto
    {
        $requestDto = new AdminAgentControlPanelStatisticsGetRequestDto();
        $requestDto->from = '2026-11-01';
        $requestDto->to = '2026-11-28';
        return $requestDto;
    }

    protected function authenticate(int $accountId, string $roleName): void
    {
        $role = new Role();
        $role->setName($roleName);
        $roles = new Roles();
        $roles->add($role);
        $account = new Account();
        $account->id = $accountId;
        $account->roles = $roles;
        AuthService::instance()->setAccount($account);
    }
}
