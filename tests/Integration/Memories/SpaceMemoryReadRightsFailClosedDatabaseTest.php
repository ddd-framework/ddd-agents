<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Memories;

use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoryStoreService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Domain\AI\Services\Rights\AgentAccountRightsServiceWithHostSpaceRuleDouble;
use DDD\Tests\Agents\Integration\AgentSpaces\Anchors\MemberListAgentSpaceAnchorsService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestEnvironment;

/**
 * The read rights of space memories fail closed on both engines:
 *
 * - a space rule of the application that adds conditions but returns false still restricts: no memory of a foreign
 *   space is read;
 * - a space rule that adds no condition opens every space only to a reader of every space; anyone else reads the
 *   memories of its own spaces and of the shared spaces of its audiences;
 * - a narrowed memory predicate brings back the exclusion of other accounts' personal spaces, also for a reader of
 *   every row;
 * - the parameters of the space rule keep their values inside the memory query: one named after the space alias
 *   (`<alias>_ownAccountId`), a positional one and one named like a parameter of the memory rights;
 * - a reader of every row and the members of a shared space read as before.
 */
class SpaceMemoryReadRightsFailClosedDatabaseTest extends DatabaseTestCase
{
    protected const int OWNER_ACCOUNT_ID = 31;

    protected const int OTHER_ACCOUNT_ID = 32;

    protected const int READER_OF_ALL_ROWS_ACCOUNT_ID = 33;

    protected const int OWNER_AGENT_SPACE_ID = 301;

    protected const int OTHER_AGENT_SPACE_ID = 302;

    protected AgentAccountRightsServiceWithHostSpaceRuleDouble $agentAccountRightsService;

    protected MemberListAgentSpaceAnchorsService $agentSpaceAnchorsService;

    protected AgentMemory $ownerSpaceMemory;

    protected AgentMemory $otherSpaceMemory;

    protected AgentMemory $sharedSpaceMemory;

    protected AgentMemory $otherPersonalSpaceMemory;

    protected function setUp(): void
    {
        parent::setUp();
        if (PackageTestEnvironment::isRunWithFixtureApplication()) {
            self::markTestSkipped('The fixture application anchors its spaces on its own entity: an application of that kind keeps the anchored spaces switched off.');
        }
        AgentSpaceAnchorsService::forgetAnchorCaches();
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', true);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.enabled', true);
        $this->agentAccountRightsService = new AgentAccountRightsServiceWithHostSpaceRuleDouble();
        $this->agentAccountRightsService->readerOfAllRowsAccountIds = [self::READER_OF_ALL_ROWS_ACCOUNT_ID];
        $this->replaceService(AgentAccountRightsService::class, $this->agentAccountRightsService);
        $this->agentSpaceAnchorsService = new MemberListAgentSpaceAnchorsService();
        $this->agentSpaceAnchorsService->memberAccountIds = [self::OWNER_ACCOUNT_ID, self::OTHER_ACCOUNT_ID];
        $this->replaceService(AgentSpaceAnchorsService::class, $this->agentSpaceAnchorsService);
        foreach ([self::OWNER_ACCOUNT_ID, self::OTHER_ACCOUNT_ID, self::READER_OF_ALL_ROWS_ACCOUNT_ID] as $accountId) {
            $this->insertRow(DBAccountModel::getTableName(), ['id' => $accountId, 'email' => "reader$accountId@example.test"]);
        }
        $this->insertAgentSpaceRow(['id' => self::OWNER_AGENT_SPACE_ID, 'accountId' => self::OWNER_ACCOUNT_ID]);
        $this->insertAgentSpaceRow(['id' => self::OTHER_AGENT_SPACE_ID, 'accountId' => self::OTHER_ACCOUNT_ID]);
        $sharedAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreateSharedAgentSpace($this->agentSpaceAnchorsService->getSharedAudienceKey())->id;

        $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        $this->ownerSpaceMemory = $this->storeMemory(self::OWNER_ACCOUNT_ID, self::OWNER_AGENT_SPACE_ID, 'the owner ships on Thursdays');
        $this->sharedSpaceMemory = $this->storeMemory(self::OWNER_ACCOUNT_ID, $sharedAgentSpaceId, 'the team meets at nine');
        $otherAccount = $this->authenticateAsAccount(self::OTHER_ACCOUNT_ID);
        $this->otherSpaceMemory = $this->storeMemory(self::OTHER_ACCOUNT_ID, self::OTHER_AGENT_SPACE_ID, 'the other ships on Fridays');
        $otherPersonalAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($otherAccount)->id;
        $this->otherPersonalSpaceMemory = $this->storeMemory(self::OTHER_ACCOUNT_ID, $otherPersonalAgentSpaceId, 'my drafts stay private');
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        AgentSpaceAnchorsService::forgetAnchorCaches();
    }

    public function testASpaceRuleThatAddsConditionsButReturnsFalseStillRestricts(): void
    {
        $this->agentAccountRightsService->agentSpaceRule = AgentAccountRightsServiceWithHostSpaceRuleDouble::SPACE_RULE_CONDITIONS_RETURNING_FALSE;
        $this->authenticateAsAccount(self::OTHER_ACCOUNT_ID);
        self::assertFalse($this->isMemoryReadable($this->ownerSpaceMemory), 'a foreign space memory stays closed');
        self::assertTrue($this->isMemoryReadable($this->otherSpaceMemory), 'its own space by the host\'s condition');
    }

    public function testASpaceRuleWithAParameterNamedAfterTheAliasKeepsItsValue(): void
    {
        $this->agentAccountRightsService->agentSpaceRule = AgentAccountRightsServiceWithHostSpaceRuleDouble::SPACE_RULE_PARAMETER_NAMED_AFTER_ALIAS;
        $this->authenticateAsAccount(self::OTHER_ACCOUNT_ID);
        self::assertTrue($this->isMemoryReadable($this->otherSpaceMemory), 'its own space by the host\'s condition');
        self::assertFalse($this->isMemoryReadable($this->ownerSpaceMemory), 'a foreign space memory stays closed');
    }

    public function testASpaceRuleWithPositionalAndOuterNamedParametersKeepsTheirValues(): void
    {
        $this->agentAccountRightsService->agentSpaceRule = AgentAccountRightsServiceWithHostSpaceRuleDouble::SPACE_RULE_POSITIONAL_AND_OUTER_NAMED_PARAMETERS;
        $this->authenticateAsAccount(self::OTHER_ACCOUNT_ID);
        self::assertTrue($this->isMemoryReadable($this->otherSpaceMemory), 'its own space: the memory rights\' own parameter of that name did not replace the host\'s value');
        self::assertFalse($this->isMemoryReadable($this->ownerSpaceMemory), 'a foreign space memory stays closed');
    }

    public function testASpaceRuleWithoutConditionOpensOnlyTheSpacesTheReaderMayUse(): void
    {
        $this->agentAccountRightsService->agentSpaceRule = AgentAccountRightsServiceWithHostSpaceRuleDouble::SPACE_RULE_WITHOUT_CONDITION;
        $this->authenticateAsAccount(self::OTHER_ACCOUNT_ID);
        self::assertFalse($this->isMemoryReadable($this->ownerSpaceMemory), 'never every space');
        self::assertTrue($this->isMemoryReadable($this->otherSpaceMemory), 'its own space');
        self::assertTrue($this->isMemoryReadable($this->sharedSpaceMemory), 'the shared space of its audience');
        self::assertTrue($this->isMemoryReadable($this->otherPersonalSpaceMemory), 'its own personal space');

        $this->agentAccountRightsService->readerOfAllAgentSpacesAccountIds = [self::OTHER_ACCOUNT_ID];
        self::assertTrue($this->isMemoryReadable($this->ownerSpaceMemory), 'a reader of every space reads every space');
    }

    public function testANarrowedMemoryPredicateKeepsOtherAccountsPersonalSpacesClosed(): void
    {
        $this->agentAccountRightsService->readerOfAllAgentMemoriesAccountIds = [];
        $this->agentSpaceAnchorsService->memberAccountIds = [self::OWNER_ACCOUNT_ID, self::OTHER_ACCOUNT_ID, self::READER_OF_ALL_ROWS_ACCOUNT_ID];
        $this->authenticateAsAccount(self::READER_OF_ALL_ROWS_ACCOUNT_ID);
        self::assertTrue($this->isMemoryReadable($this->ownerSpaceMemory), 'still a reader of every space');
        self::assertTrue($this->isMemoryReadable($this->sharedSpaceMemory));
        self::assertFalse($this->isMemoryReadable($this->otherPersonalSpaceMemory), 'the personal space of another account stays closed');
    }

    public function testAReaderOfEveryRowReadsEverySpaceMemory(): void
    {
        $this->authenticateAsAccount(self::READER_OF_ALL_ROWS_ACCOUNT_ID);
        foreach ([$this->ownerSpaceMemory, $this->otherSpaceMemory, $this->sharedSpaceMemory, $this->otherPersonalSpaceMemory] as $agentMemory) {
            self::assertTrue($this->isMemoryReadable($agentMemory), $agentMemory->content);
        }
    }

    public function testTheMembersReadAsBefore(): void
    {
        $this->authenticateAsAccount(self::OTHER_ACCOUNT_ID);
        self::assertTrue($this->isMemoryReadable($this->sharedSpaceMemory), 'the shared memory another member stated');
        self::assertTrue($this->isMemoryReadable($this->otherSpaceMemory));
        self::assertFalse($this->isMemoryReadable($this->ownerSpaceMemory));

        $this->authenticateAsAccount(self::OWNER_ACCOUNT_ID);
        self::assertTrue($this->isMemoryReadable($this->sharedSpaceMemory));
        self::assertFalse($this->isMemoryReadable($this->otherPersonalSpaceMemory));
        self::assertFalse($this->isMemoryReadable($this->otherSpaceMemory));
    }

    protected function isMemoryReadable(AgentMemory $agentMemory): bool
    {
        return $this->getAgentMemoryStoreService()->find((int)$agentMemory->id, false) !== null;
    }

    protected function storeMemory(int $accountId, int $agentSpaceId, string $content): AgentMemory
    {
        $agentMemory = AgentMemory::buildStated($content, AgentMemory::MEMORY_TYPE_FACT, null);
        $agentMemory->subject = AgentMemory::SUBJECT_BUSINESS;
        $agentMemory->anchorToScope($accountId, $agentSpaceId);
        return $this->getAgentMemoryStoreService()->persistMemory($agentMemory);
    }

    /** Makes the account `$accountId` the authenticated one, without the admin role. */
    protected function authenticateAsAccount(int $accountId): Account
    {
        $role = Role::newInstance();
        $role->setName('USER');
        $roles = Roles::newInstance();
        $roles->add($role);
        $account = Account::newInstance();
        $account->id = $accountId;
        $account->roles = $roles;
        AuthService::instance()->setAccount($account);
        return $account;
    }

    protected function getAgentMemoryStoreService(): AgentMemoryStoreService
    {
        /** @var AgentMemoryStoreService $agentMemoryStoreService */
        $agentMemoryStoreService = DDDService::instance()->getService(AgentMemoryStoreService::class);
        return $agentMemoryStoreService;
    }
}
