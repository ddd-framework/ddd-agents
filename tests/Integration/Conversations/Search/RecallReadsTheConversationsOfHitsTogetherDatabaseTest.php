<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Repo\DB\Conversations\ConversationSearchReaderRule;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Services\Conversations\AgentConversationRecallService;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The `searchConversations` recall reads the conversations of hits that are no candidate in one read and one check,
 * and keeps exactly those the read per conversation kept, on both engines: under the read rights of the signed-in
 * account, without a deleted conversation, a customer-hidden one or a child of one; with a searchable space through
 * the scope of the search (no eval run, no sub-agent, another account's only while the space authorizes the read or
 * the reader's rights admit it). The grouped search reads the conversations of its groups in one query.
 */
class RecallReadsTheConversationsOfHitsTogetherDatabaseTest extends DatabaseTestCase
{
    protected const int ACTING_ACCOUNT_ID = 10;
    protected const int OTHER_ACCOUNT_ID = 20;
    protected const int ACTING_SPACE_ID = 50;
    protected const int SEARCHABLE_SPACE_ID = 60;

    protected const int OWN_CONVERSATION_ID = 1;
    protected const int OWN_DELETED_CONVERSATION_ID = 2;
    protected const int OWN_HIDDEN_PURPOSE_CONVERSATION_ID = 3;
    protected const int CHILD_OF_HIDDEN_PURPOSE_CONVERSATION_ID = 4;
    protected const int OTHER_ACCOUNT_CONVERSATION_WITHOUT_SPACE_ID = 5;
    protected const int OTHER_ACCOUNT_CONVERSATION_IN_SEARCHABLE_SPACE_ID = 6;
    protected const int OTHER_ACCOUNT_EVAL_RUN_IN_SEARCHABLE_SPACE_ID = 7;
    protected const int OWN_SECOND_CONVERSATION_ID = 8;
    protected const int UNKNOWN_CONVERSATION_ID = 999;

    protected const array ALL_CONVERSATION_IDS = [1, 2, 3, 4, 5, 6, 7, 8, 999];

    protected ?Account $accountBeforeTest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBeforeTest = AuthService::instance()->getAccount();
        static::authenticate(null);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACTING_ACCOUNT_ID, 'email' => 'acting@example.test']);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::OTHER_ACCOUNT_ID, 'email' => 'other@example.test']);
        $this->insertAgentSpaceRow(['id' => self::ACTING_SPACE_ID, 'accountId' => self::ACTING_ACCOUNT_ID]);
        $this->insertAgentSpaceRow(['id' => self::SEARCHABLE_SPACE_ID, 'accountId' => self::OTHER_ACCOUNT_ID]);
        $this->insertConversation(self::OWN_CONVERSATION_ID, self::ACTING_ACCOUNT_ID, self::ACTING_SPACE_ID);
        $this->insertConversation(self::OWN_DELETED_CONVERSATION_ID, self::ACTING_ACCOUNT_ID, self::ACTING_SPACE_ID, ['deletedAt' => '2026-12-01 10:00:00']);
        $this->insertConversation(
            self::OWN_HIDDEN_PURPOSE_CONVERSATION_ID,
            self::ACTING_ACCOUNT_ID,
            self::ACTING_SPACE_ID,
            ['purposeName' => AIConversationPurpose::getCustomerHiddenPurposeNames()[0]]
        );
        $this->insertConversation(
            self::CHILD_OF_HIDDEN_PURPOSE_CONVERSATION_ID,
            self::ACTING_ACCOUNT_ID,
            self::ACTING_SPACE_ID,
            ['rootConversationId' => self::OWN_HIDDEN_PURPOSE_CONVERSATION_ID]
        );
        $this->insertConversation(self::OTHER_ACCOUNT_CONVERSATION_WITHOUT_SPACE_ID, self::OTHER_ACCOUNT_ID, null);
        $this->insertConversation(self::OTHER_ACCOUNT_CONVERSATION_IN_SEARCHABLE_SPACE_ID, self::OTHER_ACCOUNT_ID, self::SEARCHABLE_SPACE_ID);
        $this->insertConversation(
            self::OTHER_ACCOUNT_EVAL_RUN_IN_SEARCHABLE_SPACE_ID,
            self::OTHER_ACCOUNT_ID,
            self::SEARCHABLE_SPACE_ID,
            ['runSettings' => '{"evalRun": true}']
        );
        $this->insertConversation(self::OWN_SECOND_CONVERSATION_ID, self::ACTING_ACCOUNT_ID, self::ACTING_SPACE_ID);
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        static::authenticate($this->buildAccount(self::ACTING_ACCOUNT_ID));
    }

    protected function onTearDown(): void
    {
        ConversationSearchReaderRule::forgetRulesOpenInThisProcess();
        Config::resetSettingOverridesForTest();
        static::authenticate($this->accountBeforeTest);
    }

    public function testWithoutSearchableSpacesTheReadTogetherKeepsWhatTheReadPerConversationKept(): void
    {
        $readTogetherIds = $this->findConversationIdsReadTogether([]);

        self::assertSame($this->findConversationIdsReadOneByOne([]), $readTogetherIds);
        self::assertSame([self::OWN_CONVERSATION_ID, self::OWN_SECOND_CONVERSATION_ID], $readTogetherIds);
    }

    public function testWithASearchableSpaceTheReadTogetherKeepsTheScopeOfTheSearch(): void
    {
        $readTogetherIds = $this->findConversationIdsReadTogether([self::SEARCHABLE_SPACE_ID]);

        self::assertSame($this->findConversationIdsReadOneByOne([self::SEARCHABLE_SPACE_ID]), $readTogetherIds);
        self::assertSame(
            [self::OWN_CONVERSATION_ID, self::OTHER_ACCOUNT_CONVERSATION_IN_SEARCHABLE_SPACE_ID, self::OWN_SECOND_CONVERSATION_ID],
            $readTogetherIds,
            'no deleted, hidden, eval-run conversation and none of another account outside the space'
        );
    }

    public function testWhenTheSpaceDoesNotAuthorizeTheReadTogetherKeepsTheReadersRule(): void
    {
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);

        $readTogetherIds = $this->findConversationIdsReadTogether([self::SEARCHABLE_SPACE_ID]);

        self::assertSame($this->findConversationIdsReadOneByOne([self::SEARCHABLE_SPACE_ID]), $readTogetherIds);
        self::assertNotContains(self::OTHER_ACCOUNT_CONVERSATION_IN_SEARCHABLE_SPACE_ID, $readTogetherIds);
        self::assertNull(ConversationSearchReaderRule::findOpenRuleOfReader(self::ACTING_ACCOUNT_ID), 'the rule is closed after the read');
    }

    public function testTheGroupsReadTheirConversationsTogetherAsEachGroupDid(): void
    {
        /** @var SemanticSearchService $semanticSearchService */
        $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
        $loadOneGroupConversation = new ReflectionMethod($semanticSearchService, 'loadConversationForGroup');
        $conversationIdsReadOneByOne = [];
        foreach (self::ALL_CONVERSATION_IDS as $conversationId) {
            $conversation = $loadOneGroupConversation->invoke($semanticSearchService, $conversationId);
            if ($conversation instanceof AIConversation) {
                $conversationIdsReadOneByOne[] = (int)$conversation->id;
            }
        }

        self::assertSame($conversationIdsReadOneByOne, $this->getSortedConversationIds($semanticSearchService->loadConversationsForGroups(self::ALL_CONVERSATION_IDS)));
        self::assertNotContains(self::OTHER_ACCOUNT_CONVERSATION_WITHOUT_SPACE_ID, $conversationIdsReadOneByOne, 'under the read rights');
    }

    /**
     * @param int[] $searchableAgentSpaceIds
     * @return int[] ascending
     */
    protected function findConversationIdsReadTogether(array $searchableAgentSpaceIds): array
    {
        $agentConversationRecallService = $this->getRecallService();
        $readTogether = new ReflectionMethod($agentConversationRecallService, 'findConversationsOfSearchAmong');
        /** @var AIConversations $conversations */
        $conversations = $readTogether->invoke($agentConversationRecallService, self::ALL_CONVERSATION_IDS, $this->buildAccount(self::ACTING_ACCOUNT_ID), $searchableAgentSpaceIds);
        return $this->getSortedConversationIds($conversations);
    }

    /**
     * @param int[] $searchableAgentSpaceIds
     * @return int[] ascending
     */
    protected function findConversationIdsReadOneByOne(array $searchableAgentSpaceIds): array
    {
        $agentConversationRecallService = $this->getRecallService();
        $readOne = new ReflectionMethod($agentConversationRecallService, 'findConversationOfSearch');
        $conversationIds = [];
        foreach (self::ALL_CONVERSATION_IDS as $conversationId) {
            $conversation = $readOne->invoke($agentConversationRecallService, $conversationId, $this->buildAccount(self::ACTING_ACCOUNT_ID), $searchableAgentSpaceIds);
            if ($conversation instanceof AIConversation) {
                $conversationIds[] = (int)$conversation->id;
            }
        }
        sort($conversationIds);
        return $conversationIds;
    }

    protected function getRecallService(): AgentConversationRecallService
    {
        /** @var AgentConversationRecallService $agentConversationRecallService */
        $agentConversationRecallService = DDDService::instance()->getService(AgentConversationRecallService::class);
        return $agentConversationRecallService;
    }

    /** @return int[] ascending */
    protected function getSortedConversationIds(AIConversations $conversations): array
    {
        $conversationIds = [];
        foreach ($conversations->getElements() as $conversation) {
            $conversationIds[] = (int)$conversation->id;
        }
        sort($conversationIds);
        return $conversationIds;
    }

    /** @param array<string, int|string> $columns */
    protected function insertConversation(int $conversationId, int $accountId, ?int $agentSpaceId, array $columns = []): void
    {
        $this->insertRow(
            DBAIConversationModel::getTableName(),
            ['id' => $conversationId, 'accountId' => $accountId, 'agentSpaceId' => $agentSpaceId] + $columns
        );
    }

    /** A framework account with the LOGIN role */
    protected function buildAccount(int $accountId): Account
    {
        /** @var Account $account */
        $account = (new ReflectionClass(Account::class))->newInstanceWithoutConstructor();
        $account->id = $accountId;
        /** @var Roles $roles */
        $roles = (new ReflectionClass(Roles::class))->newInstanceWithoutConstructor();
        /** @var Role $role */
        $role = (new ReflectionClass(Role::class))->newInstanceWithoutConstructor();
        $role->name = Role::LOGIN;
        $role->isAdminRole = false;
        static::setInheritedProperty($roles, 'elements', [$role]);
        static::setInheritedProperty($roles, 'elementsByUniqueKey', [Role::LOGIN => $role]);
        static::setInheritedProperty($roles, 'elementCount', 1);
        $account->roles = $roles;
        return $account;
    }

    protected static function setInheritedProperty(object $object, string $propertyName, mixed $value): void
    {
        $reflectionClass = new ReflectionClass($object);
        while (!$reflectionClass->hasProperty($propertyName)) {
            $reflectionClass = $reflectionClass->getParentClass();
        }
        $reflectionClass->getProperty($propertyName)->setValue($object, $value);
    }

    /** Sets the authenticated account directly (an application's `setAccount()` may expect its own account class) */
    protected static function authenticate(?Account $account): void
    {
        (new ReflectionProperty(AuthService::class, 'account'))->setValue(null, $account);
    }
}
