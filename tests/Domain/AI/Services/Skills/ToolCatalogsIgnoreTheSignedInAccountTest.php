<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Skills;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolAttributeCatalog;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog;
use DDD\Domain\AI\Services\Conversations\Agent\AgentConversationModelSwitchesService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionProperty;

/**
 * The tool catalogs are built once per process and read for every account after: they are built from the installation
 * binding, never from what the account signed in at build time is offered (regression: a worker whose first account
 * was refused the model switch knew no effect of `switchConversationModel` for the accounts allowed it).
 */
class ToolCatalogsIgnoreTheSignedInAccountTest extends IntegrationTestCase
{
    protected ?Account $accountBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBefore = AuthService::instance()->getAccount();
        $modelSwitchService = new ModelSwitchForOneAccountServiceDouble();
        $modelSwitchService->accountIdAllowedToSwitch = 41;
        $this->replaceService(AgentConversationModelSwitchesService::class, $modelSwitchService);
        $this->resetToolCatalogs();
    }

    protected function onTearDown(): void
    {
        AuthService::instance()->setAccount($this->accountBefore);
        $this->resetToolCatalogs();
    }

    public function testACatalogBuiltForARefusedAccountKnowsTheToolsOfEveryAccount(): void
    {
        $refusedAccount = Account::newInstance();
        $refusedAccount->id = 42;
        AuthService::instance()->setAccount($refusedAccount);

        self::assertArrayHasKey('switchConversationModel', MCPToolAttributeCatalog::getToolMethodsByToolName());
        self::assertTrue(MCPToolEffectCatalog::changesStateForToolName('switchConversationModel'), 'the write effect is known for the next account');
    }

    protected function resetToolCatalogs(): void
    {
        (new ReflectionProperty(MCPToolAttributeCatalog::class, 'toolMethodsByToolName'))->setValue(null, null);
        (new ReflectionProperty(MCPToolAttributeCatalog::class, 'attributesByToolName'))->setValue(null, []);
        (new ReflectionProperty(MCPToolAttributeCatalog::class, 'toolNamesByAttributeClass'))->setValue(null, []);
        (new ReflectionProperty(MCPToolEffectCatalog::class, 'effectsByToolName'))->setValue(null, null);
    }
}
