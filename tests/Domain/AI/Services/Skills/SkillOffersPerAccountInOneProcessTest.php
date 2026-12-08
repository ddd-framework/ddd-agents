<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Skills;

use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Services\Conversations\Agent\AgentConversationModelSwitchesService;
use DDD\Domain\AI\Services\Skills\AISkillsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Client\Agents\AgentModelInfoMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\AgentModelMCPPackage;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * A worker process runs the turns of many accounts: the skill binding offers each account what IT may use. The first
 * account never decides the tools or the `ifToolOffered` passages of the next (regression: the binding was cached with
 * the first account's availability for the rest of the process). The installation binding is still read once.
 */
class SkillOffersPerAccountInOneProcessTest extends IntegrationTestCase
{
    protected const int ACCOUNT_ID_ALLOWED_TO_SWITCH = 41;
    protected const int ACCOUNT_ID_NOT_ALLOWED_TO_SWITCH = 42;

    protected ?Account $accountBefore = null;

    protected ModelSwitchForOneAccountServiceDouble $modelSwitchService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBefore = AuthService::instance()->getAccount();
        $this->modelSwitchService = new ModelSwitchForOneAccountServiceDouble();
        $this->modelSwitchService->accountIdAllowedToSwitch = self::ACCOUNT_ID_ALLOWED_TO_SWITCH;
        $this->replaceService(AgentConversationModelSwitchesService::class, $this->modelSwitchService);
    }

    protected function onTearDown(): void
    {
        AuthService::instance()->setAccount($this->accountBefore);
    }

    public function testTwoAccountsInOneProcessAreOfferedTheirOwnModelTools(): void
    {
        $this->signInAccount(self::ACCOUNT_ID_ALLOWED_TO_SWITCH);
        self::assertSame([AgentModelMCPPackage::class, AgentModelInfoMCPPackage::class], AISkill::getPackagesForSkill(AISkill::AGENT_MODEL));

        $this->signInAccount(self::ACCOUNT_ID_NOT_ALLOWED_TO_SWITCH);
        self::assertSame([AgentModelInfoMCPPackage::class], AISkill::getPackagesForSkill(AISkill::AGENT_MODEL), 'the second account is not offered the switch');

        $this->signInAccount(self::ACCOUNT_ID_ALLOWED_TO_SWITCH);
        self::assertContains(AgentModelMCPPackage::class, AISkill::getPackagesForSkill(AISkill::AGENT_MODEL), 'and the first gets it back');
    }

    public function testTheReadToolIsOfferedToEveryAccountAndTheSkillTextFollowsTheAccount(): void
    {
        /** @var AISkillsService $aISkillsService */
        $aISkillsService = DDDService::instance()->getService(AISkillsService::class);

        $this->signInAccount(self::ACCOUNT_ID_NOT_ALLOWED_TO_SWITCH);
        $skillOfAccountWithoutSwitch = $aISkillsService->getAISkillByName(AISkill::AGENT_MODEL);
        self::assertSame(['getConversationModel'], $skillOfAccountWithoutSwitch->getToolNames());
        $this->signInAccount(self::ACCOUNT_ID_ALLOWED_TO_SWITCH);
        $skillOfAccountWithSwitch = $aISkillsService->getAISkillByName(AISkill::AGENT_MODEL);

        self::assertStringContainsString('getConversationModel', $skillOfAccountWithoutSwitch->instruction);
        self::assertStringNotContainsString('switchConversationModel', $skillOfAccountWithoutSwitch->instruction);
        self::assertStringContainsString('The model cannot be switched here', $skillOfAccountWithoutSwitch->description);

        self::assertContains('switchConversationModel', $skillOfAccountWithSwitch->getToolNames());
        self::assertContains('getConversationModel', $skillOfAccountWithSwitch->getToolNames());
        self::assertStringContainsString('switchConversationModel', $skillOfAccountWithSwitch->instruction);
    }

    public function testNoSignedInAccountIsOfferedNoSwitch(): void
    {
        $noAccount = null;
        AuthService::instance()->setAccount($noAccount);

        self::assertSame([AgentModelInfoMCPPackage::class], AISkill::getPackagesForSkill(AISkill::AGENT_MODEL));
        self::assertGreaterThan(0, $this->modelSwitchService->askedCount, 'the host hook is asked at evaluation time');
    }

    protected function signInAccount(int $accountId): void
    {
        $account = Account::newInstance();
        $account->id = $accountId;
        AuthService::instance()->setAccount($account);
    }
}
