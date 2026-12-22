<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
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
 * Who sees a conversation of another account that the search across conversations found in a searchable space (one
 * space a main account shares with its sub-account), on both engines: with `AI.conversationRecall.agentSpaceAuthorizesReading`
 * on (default) the space authorizes the read, off the ACTING account's conversation read rights decide — also in a
 * worker, where nobody is authenticated. Without a reader nothing is found.
 */
class SearchAcrossSpacesUnderTheReadersRightsDatabaseTest extends DatabaseTestCase
{
    protected const int MAIN_ACCOUNT_ID = 10;
    protected const int SUB_ACCOUNT_ID = 11;
    protected const int ADMIN_ACCOUNT_ID = 12;
    protected const int SHARED_SPACE_ID = 60;

    protected const int MAIN_ACCOUNT_CONVERSATION_ID = 1;
    protected const int SUB_ACCOUNT_CONVERSATION_ID = 2;

    protected ?Account $accountBeforeTest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBeforeTest = AuthService::instance()->getAccount();
        static::authenticate(null);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::MAIN_ACCOUNT_ID, 'email' => 'main@example.test']);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::SUB_ACCOUNT_ID, 'email' => 'sub@example.test']);
        $this->insertAgentSpaceRow(['id' => self::SHARED_SPACE_ID, 'accountId' => self::MAIN_ACCOUNT_ID]);
        $this->insertConversation(self::MAIN_ACCOUNT_CONVERSATION_ID, self::MAIN_ACCOUNT_ID);
        $this->insertConversation(self::SUB_ACCOUNT_CONVERSATION_ID, self::SUB_ACCOUNT_ID);
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
        static::authenticate($this->accountBeforeTest);
    }

    public function testWhileTheSpaceAuthorizesTheSubAccountSeesTheMainAccountsConversation(): void
    {
        self::assertSame(
            [self::MAIN_ACCOUNT_CONVERSATION_ID, self::SUB_ACCOUNT_CONVERSATION_ID],
            $this->getSemanticSearchService()->findIdsOfConversationsReadableInSearchScope(
                [self::MAIN_ACCOUNT_CONVERSATION_ID, self::SUB_ACCOUNT_CONVERSATION_ID],
                $this->buildAccount(self::SUB_ACCOUNT_ID)
            )
        );
    }

    public function testWhenTheSpaceDoesNotAuthorizeTheSubAccountSeesOnlyItsOwnConversation(): void
    {
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);

        self::assertSame(
            [self::SUB_ACCOUNT_CONVERSATION_ID],
            $this->getSemanticSearchService()->findIdsOfConversationsReadableInSearchScope(
                [self::MAIN_ACCOUNT_CONVERSATION_ID, self::SUB_ACCOUNT_CONVERSATION_ID],
                $this->buildAccount(self::SUB_ACCOUNT_ID)
            )
        );
    }

    public function testTheReadersRightsDecideAndNotTheAuthenticatedAccount(): void
    {
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);
        static::authenticate($this->buildAccount(self::ADMIN_ACCOUNT_ID, Role::LOGIN, Role::ADMIN));

        self::assertSame(
            [self::SUB_ACCOUNT_CONVERSATION_ID],
            $this->getSemanticSearchService()->findIdsOfConversationsReadableInSearchScope(
                [self::MAIN_ACCOUNT_CONVERSATION_ID, self::SUB_ACCOUNT_CONVERSATION_ID],
                $this->buildAccount(self::SUB_ACCOUNT_ID)
            ),
            'an authenticated admin does not widen what the sub-account reads'
        );
        static::authenticate(null);
        self::assertSame(
            [self::MAIN_ACCOUNT_CONVERSATION_ID, self::SUB_ACCOUNT_CONVERSATION_ID],
            $this->getSemanticSearchService()->findIdsOfConversationsReadableInSearchScope(
                [self::MAIN_ACCOUNT_CONVERSATION_ID, self::SUB_ACCOUNT_CONVERSATION_ID],
                $this->buildAccount(self::ADMIN_ACCOUNT_ID, Role::LOGIN, Role::ADMIN)
            ),
            'a reader of every row reads every conversation, nobody authenticated'
        );
    }

    public function testWithoutAReaderNothingIsFound(): void
    {
        self::assertSame([], $this->getSemanticSearchService()->findIdsOfConversationsReadableInSearchScope(
            [self::MAIN_ACCOUNT_CONVERSATION_ID, self::SUB_ACCOUNT_CONVERSATION_ID],
            null
        ));
        self::assertSame([], $this->getSemanticSearchService()->findIdsOfConversationsReadableInSearchScope(
            [self::MAIN_ACCOUNT_CONVERSATION_ID],
            new Account()
        ), 'an account without an id');
    }

    public function testTheMessagesOfTheSearchAreKeptToTheReadersConversations(): void
    {
        $messages = [
            $this->buildMessage(100, self::MAIN_ACCOUNT_CONVERSATION_ID),
            $this->buildMessage(200, self::SUB_ACCOUNT_CONVERSATION_ID),
        ];
        $semanticSearchService = $this->getSemanticSearchService();
        $filter = new ReflectionMethod($semanticSearchService, 'withoutMessagesOfConversationsTheReaderMayNotRead');

        self::assertSame([100, 200], $this->getMessageIds($filter->invoke($semanticSearchService, $messages, $this->buildAccount(self::SUB_ACCOUNT_ID))));
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);
        self::assertSame([200], $this->getMessageIds($filter->invoke($semanticSearchService, $messages, $this->buildAccount(self::SUB_ACCOUNT_ID))));
        self::assertSame([], $this->getMessageIds($filter->invoke($semanticSearchService, $messages, null)));
    }

    public function testTheRecallCandidatesFollowTheSetting(): void
    {
        self::assertSame(
            [self::MAIN_ACCOUNT_CONVERSATION_ID, self::SUB_ACCOUNT_CONVERSATION_ID],
            $this->findRecallCandidateIdsOfSubAccount()
        );
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);
        self::assertSame([self::SUB_ACCOUNT_CONVERSATION_ID], $this->findRecallCandidateIdsOfSubAccount());
    }

    public function testTheRecallReadsTheMainAccountsConversationOnlyWhileTheSpaceAuthorizes(): void
    {
        self::assertInstanceOf(AIConversation::class, $this->findConversationOfSearchOfSubAccount(self::MAIN_ACCOUNT_CONVERSATION_ID));
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);
        self::assertNull($this->findConversationOfSearchOfSubAccount(self::MAIN_ACCOUNT_CONVERSATION_ID));
        self::assertInstanceOf(
            AIConversation::class,
            $this->findConversationOfSearchOfSubAccount(self::SUB_ACCOUNT_CONVERSATION_ID),
            'its own conversation stays readable'
        );
    }

    public function testTheRecallCandidatesKeepTheirLimitAfterTheFilter(): void
    {
        self::assertSame([self::SUB_ACCOUNT_CONVERSATION_ID], $this->findRecallCandidateIdsOfSubAccount(1), 'newest activity first, then cut');
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);
        self::assertSame([self::SUB_ACCOUNT_CONVERSATION_ID], $this->findRecallCandidateIdsOfSubAccount(1));
    }

    protected function getSemanticSearchService(): SemanticSearchService
    {
        /** @var SemanticSearchService $semanticSearchService */
        $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
        return $semanticSearchService;
    }

    /** @return int[] the candidate conversations of the sub-account's recall over the shared space, ascending */
    protected function findRecallCandidateIdsOfSubAccount(int $limit = 20): array
    {
        /** @var AgentConversationRecallService $agentConversationRecallService */
        $agentConversationRecallService = DDDService::instance()->getService(AgentConversationRecallService::class);
        $candidateSearch = new ReflectionMethod($agentConversationRecallService, 'findRecallCandidatesInScope');
        /** @var AIConversations|null $candidateConversations */
        $candidateConversations = $candidateSearch->invoke(
            $agentConversationRecallService,
            $this->buildAccount(self::SUB_ACCOUNT_ID),
            [],
            null,
            null,
            null,
            $limit,
            [self::SHARED_SPACE_ID]
        );
        $conversationIds = [];
        foreach ($candidateConversations?->getElements() ?? [] as $candidateConversation) {
            $conversationIds[] = (int)$candidateConversation->id;
        }
        sort($conversationIds);
        return $conversationIds;
    }

    protected function findConversationOfSearchOfSubAccount(int $conversationId): ?AIConversation
    {
        /** @var AgentConversationRecallService $agentConversationRecallService */
        $agentConversationRecallService = DDDService::instance()->getService(AgentConversationRecallService::class);
        $conversationRead = new ReflectionMethod($agentConversationRecallService, 'findConversationOfSearch');
        return $conversationRead->invoke($agentConversationRecallService, $conversationId, $this->buildAccount(self::SUB_ACCOUNT_ID), [self::SHARED_SPACE_ID]);
    }

    /** The sub-account's conversation is the newer one: it comes first in the candidates' order */
    protected function insertConversation(int $conversationId, int $accountId): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => $conversationId,
            'accountId' => $accountId,
            'agentSpaceId' => self::SHARED_SPACE_ID,
            'updated' => '2026-12-0' . $conversationId . ' 10:00:00',
        ]);
    }

    protected function buildMessage(int $messageId, int $conversationId): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->id = $messageId;
        $message->aiConversationId = $conversationId;
        return $message;
    }

    /**
     * @param AIConversationMessage[] $messages
     * @return int[]
     */
    protected function getMessageIds(array $messages): array
    {
        $messageIds = [];
        foreach ($messages as $message) {
            $messageIds[] = (int)$message->id;
        }
        return $messageIds;
    }

    /** A framework account with the given roles (LOGIN alone by default) */
    protected function buildAccount(int $accountId, string ...$roleNames): Account
    {
        /** @var Account $account */
        $account = (new ReflectionClass(Account::class))->newInstanceWithoutConstructor();
        $account->id = $accountId;
        /** @var Roles $roles */
        $roles = (new ReflectionClass(Roles::class))->newInstanceWithoutConstructor();
        $roleElements = [];
        $roleElementsByUniqueKey = [];
        foreach ($roleNames === [] ? [Role::LOGIN] : $roleNames as $roleName) {
            /** @var Role $role */
            $role = (new ReflectionClass(Role::class))->newInstanceWithoutConstructor();
            $role->name = $roleName;
            $role->isAdminRole = $roleName !== Role::LOGIN;
            $roleElements[] = $role;
            $roleElementsByUniqueKey[$roleName] = $role;
        }
        static::setInheritedProperty($roles, 'elements', $roleElements);
        static::setInheritedProperty($roles, 'elementsByUniqueKey', $roleElementsByUniqueKey);
        static::setInheritedProperty($roles, 'elementCount', count($roleElements));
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
