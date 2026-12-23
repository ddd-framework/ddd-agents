<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Memories;

use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemories;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Repo\DB\Conversations\Memories\DBAgentMemoryModel;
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
use DDD\Tests\Agents\Domain\AI\Services\Rights\AgentAccountRightsServiceWithChosenReadersOfAllRowsDouble;
use DDD\Tests\Agents\Integration\AgentSpaces\Anchors\MemberListAgentSpaceAnchorsService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestEnvironment;

/**
 * The memories of a team space on both engines: two members of the shared audience and an account outside it.
 *
 * - the BUSINESS memories of the shared space are the space's: both members list, search and dedup them, whoever stated
 *   them; a USER memory (account level) stays its author's;
 * - an account outside the audience reads none of them, also not by id; a member that leaves the audience stops reading
 *   them, its own included;
 * - the same sentence from two members leaves one row (the lookup finds the first; a write that misses it gets the
 *   existing row back instead of a unique violation);
 * - a member supersedes and forgets a memory another member stated;
 * - a personal space stays its owner's.
 */
class SharedSpaceMemoriesDatabaseTest extends DatabaseTestCase
{
    protected const int FIRST_MEMBER_ACCOUNT_ID = 21;

    protected const int SECOND_MEMBER_ACCOUNT_ID = 22;

    protected const int OUTSIDER_ACCOUNT_ID = 23;

    protected MemberListAgentSpaceAnchorsService $agentSpaceAnchorsService;

    protected function setUp(): void
    {
        parent::setUp();
        if (PackageTestEnvironment::isRunWithFixtureApplication()) {
            self::markTestSkipped('The fixture application anchors its spaces on its own entity: an application of that kind keeps the anchored spaces switched off.');
        }
        AgentSpaceAnchorsService::forgetAnchorCaches();
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', true);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.enabled', true);
        $this->replaceService(AgentAccountRightsService::class, new AgentAccountRightsServiceWithChosenReadersOfAllRowsDouble());
        $this->agentSpaceAnchorsService = new MemberListAgentSpaceAnchorsService();
        $this->agentSpaceAnchorsService->memberAccountIds = [self::FIRST_MEMBER_ACCOUNT_ID, self::SECOND_MEMBER_ACCOUNT_ID];
        $this->replaceService(AgentSpaceAnchorsService::class, $this->agentSpaceAnchorsService);
        foreach ([self::FIRST_MEMBER_ACCOUNT_ID, self::SECOND_MEMBER_ACCOUNT_ID, self::OUTSIDER_ACCOUNT_ID] as $accountId) {
            $this->insertRow(DBAccountModel::getTableName(), ['id' => $accountId, 'email' => "member$accountId@example.test"]);
        }
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        AgentSpaceAnchorsService::forgetAnchorCaches();
    }

    public function testTheMembersShareTheBusinessMemoriesOfTheSpaceAndKeepTheirUserMemories(): void
    {
        $sharedAgentSpaceId = $this->createSharedAgentSpaceId();
        $this->authenticateAsAccount(self::FIRST_MEMBER_ACCOUNT_ID);
        $businessMemory = $this->storeMemory(self::FIRST_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId, 'the team ships on Thursdays');
        $this->storeMemory(self::FIRST_MEMBER_ACCOUNT_ID, null, 'the first member is called Robin');

        $this->authenticateAsAccount(self::SECOND_MEMBER_ACCOUNT_ID);
        $this->storeMemory(self::SECOND_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId, 'the release notes go to the support team');
        $agentMemoryStoreService = $this->getAgentMemoryStoreService();
        self::assertSame(
            ['the release notes go to the support team', 'the team ships on Thursdays'],
            $this->collectContents($agentMemoryStoreService->findCurrentMemoriesForScope(self::SECOND_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId)),
            'the second member lists the space memory the first stated, never the first member\'s USER memory'
        );
        self::assertSame(
            ['the team ships on Thursdays'],
            $this->collectContents($agentMemoryStoreService->findSimilarMemories('thursdays', self::SECOND_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId))
        );
        self::assertSame((int)$businessMemory->id, (int)$agentMemoryStoreService->find((int)$businessMemory->id, false)?->id, 'by id too');
        self::assertSame(self::FIRST_MEMBER_ACCOUNT_ID, $agentMemoryStoreService->find((int)$businessMemory->id, false)?->accountId, 'the author stays recorded');

        $this->authenticateAsAccount(self::FIRST_MEMBER_ACCOUNT_ID);
        self::assertSame(
            ['the release notes go to the support team', 'the first member is called Robin', 'the team ships on Thursdays'],
            $this->collectContents($agentMemoryStoreService->findCurrentMemoriesForScope(self::FIRST_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId))
        );
    }

    public function testAnAccountOutsideTheAudienceReadsNoneAndALeavingMemberStopsReadingThem(): void
    {
        $sharedAgentSpaceId = $this->createSharedAgentSpaceId();
        $this->authenticateAsAccount(self::FIRST_MEMBER_ACCOUNT_ID);
        $businessMemory = $this->storeMemory(self::FIRST_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId, 'the team ships on Thursdays');

        $this->authenticateAsAccount(self::OUTSIDER_ACCOUNT_ID);
        $agentMemoryStoreService = $this->getAgentMemoryStoreService();
        self::assertSame([], $this->collectContents($agentMemoryStoreService->findCurrentMemoriesForScope(self::OUTSIDER_ACCOUNT_ID, $sharedAgentSpaceId)));
        self::assertNull($agentMemoryStoreService->find((int)$businessMemory->id, false));
        self::assertNull($agentMemoryStoreService->invalidateMemory((int)$businessMemory->id), 'nor forgets it');

        $this->agentSpaceAnchorsService->memberAccountIds = [self::SECOND_MEMBER_ACCOUNT_ID];
        $this->authenticateAsAccount(self::FIRST_MEMBER_ACCOUNT_ID);
        self::assertNull($agentMemoryStoreService->find((int)$businessMemory->id, false), 'the author left the audience: the memory stays the space\'s');
    }

    public function testTheSameSentenceFromTwoMembersLeavesOneRow(): void
    {
        $sharedAgentSpaceId = $this->createSharedAgentSpaceId();
        $this->authenticateAsAccount(self::FIRST_MEMBER_ACCOUNT_ID);
        $firstMemory = $this->storeMemory(self::FIRST_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId, 'The team ships on Thursdays');

        $this->authenticateAsAccount(self::SECOND_MEMBER_ACCOUNT_ID);
        $agentMemoryStoreService = $this->getAgentMemoryStoreService();
        self::assertSame(
            (int)$firstMemory->id,
            (int)$agentMemoryStoreService->findCurrentDuplicateOfContent(self::SECOND_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId, 'the team  ships on thursdays')?->id,
            'the second member\'s lookup finds the first member\'s row'
        );
        // a write that missed it (two members at the same moment) gets the existing row back
        $confirmedMemory = $this->storeMemory(self::SECOND_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId, 'the team ships on thursdays');
        self::assertSame((int)$firstMemory->id, (int)$confirmedMemory->id);
        self::assertSame(1, $this->countMemoryRows());
        $storedRow = $this->findStoredRow(DBAgentMemoryModel::getTableName(), (int)$firstMemory->id);
        self::assertSame(self::FIRST_MEMBER_ACCOUNT_ID, (int)$storedRow['accountId'], 'the first author stays');

        // a USER memory is the account's: the same sentence of the other member is a row of its own
        $this->storeMemory(self::SECOND_MEMBER_ACCOUNT_ID, null, 'the team ships on Thursdays');
        self::assertSame(2, $this->countMemoryRows());
    }

    public function testAMemberSupersedesAndForgetsAMemoryAnotherMemberStated(): void
    {
        $sharedAgentSpaceId = $this->createSharedAgentSpaceId();
        $this->authenticateAsAccount(self::FIRST_MEMBER_ACCOUNT_ID);
        $oldMemory = $this->storeMemory(self::FIRST_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId, 'the team ships on Thursdays');
        $otherMemory = $this->storeMemory(self::FIRST_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId, 'the stand-up is at nine');

        $this->authenticateAsAccount(self::SECOND_MEMBER_ACCOUNT_ID);
        $agentMemoryStoreService = $this->getAgentMemoryStoreService();
        $newMemory = $this->storeMemory(self::SECOND_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId, 'the team ships on Fridays');
        self::assertSame(1, $agentMemoryStoreService->closeValidityWindow((int)$oldMemory->id, (int)$newMemory->id, $newMemory->validFrom));
        self::assertNotNull($agentMemoryStoreService->invalidateMemory((int)$otherMemory->id));

        $this->authenticateAsAccount(self::FIRST_MEMBER_ACCOUNT_ID);
        self::assertSame(
            ['the team ships on Fridays'],
            $this->collectContents($agentMemoryStoreService->findCurrentMemoriesForScope(self::FIRST_MEMBER_ACCOUNT_ID, $sharedAgentSpaceId))
        );
    }

    public function testAPersonalSpaceStaysItsOwners(): void
    {
        $firstMember = $this->authenticateAsAccount(self::FIRST_MEMBER_ACCOUNT_ID);
        $personalAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($firstMember)->id;
        $personalMemory = $this->storeMemory(self::FIRST_MEMBER_ACCOUNT_ID, $personalAgentSpaceId, 'drafts go to my own folder');
        $agentMemoryStoreService = $this->getAgentMemoryStoreService();
        self::assertSame(
            ['drafts go to my own folder'],
            $this->collectContents($agentMemoryStoreService->findCurrentMemoriesForScope(self::FIRST_MEMBER_ACCOUNT_ID, $personalAgentSpaceId))
        );

        $this->authenticateAsAccount(self::SECOND_MEMBER_ACCOUNT_ID);
        self::assertSame([], $this->collectContents($agentMemoryStoreService->findCurrentMemoriesForScope(self::SECOND_MEMBER_ACCOUNT_ID, $personalAgentSpaceId)));
        self::assertNull($agentMemoryStoreService->find((int)$personalMemory->id, false));
    }

    protected function createSharedAgentSpaceId(): int
    {
        return (int)$this->agentSpaceAnchorsService->findOrCreateSharedAgentSpace($this->agentSpaceAnchorsService->getSharedAudienceKey())->id;
    }

    protected function storeMemory(int $accountId, ?int $agentSpaceId, string $content): AgentMemory
    {
        $agentMemory = AgentMemory::buildStated($content, AgentMemory::MEMORY_TYPE_FACT, null);
        $agentMemory->subject = $agentSpaceId === null ? AgentMemory::SUBJECT_USER : AgentMemory::SUBJECT_BUSINESS;
        $agentMemory->anchorToScope($accountId, $agentSpaceId);
        return $this->getAgentMemoryStoreService()->persistMemory($agentMemory);
    }

    protected function countMemoryRows(): int
    {
        return (int)$this->getDatabaseConnection()->fetchOne('SELECT COUNT(*) FROM ' . $this->getSqlDialect()->quote(DBAgentMemoryModel::getTableName()));
    }

    /**
     * @return string[]
     */
    protected function collectContents(AgentMemories $agentMemories): array
    {
        $contents = [];
        foreach ($agentMemories->getElements() as $agentMemory) {
            $contents[] = $agentMemory->content;
        }
        return $contents;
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
