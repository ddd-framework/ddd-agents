<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Search;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Recall\SemanticSearchHit;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Repo\DB\Conversations\Compaction\DBAIConversationCompactionNodeModel;
use DDD\Domain\AI\Repo\DB\Conversations\ConversationSearchReaderRule;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\Embeddings\DBAIConversationMessageEmbeddingModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\AI\Services\Conversations\AgentConversationRecallService;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\MathEntities\Vector;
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
 *
 * The reader's rule sits in the queries: in a space where the main account owns many more matching conversations than
 * the search and the recall read, the sub-account's own match is still found (the three legs, the candidates, the
 * read); while the space authorizes the read, the queries are those of before.
 */
class SearchAcrossSpacesUnderTheReadersRightsDatabaseTest extends DatabaseTestCase
{
    protected const int MAIN_ACCOUNT_ID = 10;
    protected const int SUB_ACCOUNT_ID = 11;
    protected const int ADMIN_ACCOUNT_ID = 12;
    protected const int SHARED_SPACE_ID = 60;

    protected const int MAIN_ACCOUNT_CONVERSATION_ID = 1;
    protected const int SUB_ACCOUNT_CONVERSATION_ID = 2;

    /** The main account's matching conversations in the shared space: more than any leg or candidate query reads */
    protected const int MAIN_ACCOUNT_MATCHING_CONVERSATION_COUNT = 12;
    protected const int FIRST_MAIN_ACCOUNT_MATCHING_CONVERSATION_ID = 21;

    /** The sub-account's matching message: a weaker match than every message of the main account */
    protected const int SUB_ACCOUNT_MESSAGE_ID = 300;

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
        ConversationSearchReaderRule::forgetRulesOpenInThisProcess();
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

    public function testTheSubAccountsHitIsFoundAmongManyUnreadableHitsOfTheMainAccount(): void
    {
        $this->insertManyMatchingConversations();
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);
        $semanticSearchService = $this->buildSearchService();

        $hits = $semanticSearchService->searchAcrossConversations($this->buildAccount(self::SUB_ACCOUNT_ID), 'bicycle', 1, 0, [self::SHARED_SPACE_ID]);

        self::assertSame([self::SUB_ACCOUNT_CONVERSATION_ID], $this->getConversationIdsOfHits($hits));
        self::assertNull(ConversationSearchReaderRule::findOpenRuleOfReader(self::SUB_ACCOUNT_ID), 'the rule is closed after the search');
    }

    public function testEveryLegHoldsTheReadersRuleInItsQuery(): void
    {
        $this->insertManyMatchingConversations();
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);
        $semanticSearchService = $this->buildSearchService();
        $subAccount = $this->buildAccount(self::SUB_ACCOUNT_ID);

        $readerRuleOpened = $semanticSearchService->openReaderRuleOfSearchScope($subAccount, [self::SHARED_SPACE_ID]);
        self::assertTrue($readerRuleOpened);
        try {
            $legMessageIds = $this->findMessageIdsOfTheLegs($semanticSearchService, $subAccount, 2);
        } finally {
            $semanticSearchService->closeReaderRuleOfSearchScope($readerRuleOpened);
        }

        self::assertSame([self::SUB_ACCOUNT_MESSAGE_ID], $legMessageIds['vector'], 'the vector leg');
        self::assertSame([self::SUB_ACCOUNT_MESSAGE_ID], $legMessageIds['node'], 'the compaction-node leg');
        self::assertSame([self::SUB_ACCOUNT_MESSAGE_ID], $legMessageIds['keyword'], 'the keyword leg');
    }

    public function testWhileTheSpaceAuthorizesTheLegsAndTheCandidatesAreThoseOfBefore(): void
    {
        $this->insertManyMatchingConversations();
        $semanticSearchService = $this->buildSearchService();
        $subAccount = $this->buildAccount(self::SUB_ACCOUNT_ID);

        self::assertFalse($semanticSearchService->openReaderRuleOfSearchScope($subAccount, [self::SHARED_SPACE_ID]), 'no rule while every space authorizes');
        $legMessageIds = $this->findMessageIdsOfTheLegs($semanticSearchService, $subAccount, 2);
        foreach ($legMessageIds as $legName => $messageIds) {
            self::assertCount(2, $messageIds, $legName);
            self::assertNotContains(self::SUB_ACCOUNT_MESSAGE_ID, $messageIds, $legName . ': the main account\'s better matches come first');
        }
        self::assertSame([$this->getNewestMainAccountConversationId()], $this->findRecallCandidateIdsOfSubAccount(1));
        $hits = $semanticSearchService->searchAcrossConversations($subAccount, 'bicycle', 1, 0, [self::SHARED_SPACE_ID]);
        self::assertNotSame([self::SUB_ACCOUNT_CONVERSATION_ID], $this->getConversationIdsOfHits($hits));
    }

    public function testTheRecallFindsTheSubAccountsConversationAmongManyOfTheMainAccount(): void
    {
        $this->insertManyMatchingConversations();
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);

        self::assertSame([self::SUB_ACCOUNT_CONVERSATION_ID], $this->findRecallCandidateIdsOfSubAccount(1));
        self::assertSame([self::SUB_ACCOUNT_CONVERSATION_ID], $this->findRecallCandidateIdsOfSubAccount(5), 'only what the reader may read');
        self::assertNull($this->findConversationOfSearchOfSubAccount($this->getNewestMainAccountConversationId()));
        self::assertInstanceOf(AIConversation::class, $this->findConversationOfSearchOfSubAccount(self::SUB_ACCOUNT_CONVERSATION_ID));
    }

    public function testAReaderOfEveryConversationKeepsTheSpacesWhole(): void
    {
        $this->insertManyMatchingConversations();
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);
        $semanticSearchService = $this->buildSearchService();
        $adminAccount = $this->buildAccount(self::ADMIN_ACCOUNT_ID, Role::LOGIN, Role::ADMIN);

        $readerRuleOpened = $semanticSearchService->openReaderRuleOfSearchScope($adminAccount, [self::SHARED_SPACE_ID]);
        try {
            $legMessageIds = $this->findMessageIdsOfTheLegs($semanticSearchService, $adminAccount, 2);
        } finally {
            $semanticSearchService->closeReaderRuleOfSearchScope($readerRuleOpened);
        }
        self::assertCount(2, $legMessageIds['vector']);
        self::assertNotContains(self::SUB_ACCOUNT_MESSAGE_ID, $legMessageIds['vector']);
    }

    public function testWithoutAReaderTheSearchFindsNothingAndOpensNoRule(): void
    {
        $this->insertManyMatchingConversations();
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);
        $semanticSearchService = $this->buildSearchService();

        self::assertFalse($semanticSearchService->openReaderRuleOfSearchScope(new Account(), [self::SHARED_SPACE_ID]));
        self::assertSame([], $semanticSearchService->searchAcrossConversations(new Account(), 'bicycle', 5, 0, [self::SHARED_SPACE_ID]));
    }

    public function testARuleOfOneReaderNeverNarrowsTheScopeOfAnotherAccount(): void
    {
        $this->insertManyMatchingConversations();
        Config::overrideSettingForTest(SemanticSearchService::AGENT_SPACE_AUTHORIZES_READING_SETTING, false);
        $semanticSearchService = $this->buildSearchService();

        $readerRuleOpened = $semanticSearchService->openReaderRuleOfSearchScope($this->buildAccount(self::SUB_ACCOUNT_ID), [self::SHARED_SPACE_ID]);
        try {
            self::assertNull(ConversationSearchReaderRule::findOpenRuleOfReader(self::MAIN_ACCOUNT_ID));
            $legMessageIds = $this->findMessageIdsOfTheLegs($semanticSearchService, $this->buildAccount(self::MAIN_ACCOUNT_ID), 2);
        } finally {
            $semanticSearchService->closeReaderRuleOfSearchScope($readerRuleOpened);
        }
        self::assertCount(2, $legMessageIds['keyword'], 'the main account\'s own scope');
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

    /**
     * The main account's {@see MAIN_ACCOUNT_MATCHING_CONVERSATION_COUNT} conversations in the shared space, newer than
     * the sub-account's, each with a strong match of "bicycle" (exact vector, the word three times) and a compaction
     * node; the sub-account's conversation with a weaker match and a node of its own.
     */
    protected function insertManyMatchingConversations(): void
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            for ($conversationNumber = 0; $conversationNumber < self::MAIN_ACCOUNT_MATCHING_CONVERSATION_COUNT; $conversationNumber++) {
                $conversationId = self::FIRST_MAIN_ACCOUNT_MATCHING_CONVERSATION_ID + $conversationNumber;
                $this->insertRow(DBAIConversationModel::getTableName(), [
                    'id' => $conversationId,
                    'accountId' => self::MAIN_ACCOUNT_ID,
                    'agentSpaceId' => self::SHARED_SPACE_ID,
                    'updated' => '2026-12-' . (10 + $conversationNumber) . ' 10:00:00',
                ]);
                $this->insertMessageWithVector($conversationId * 100, $conversationId, 'bicycle bicycle bicycle', $this->buildVectorValues(1.0));
                $this->insertNode($conversationId * 1000, $conversationId, $this->buildVectorValues(1.0));
            }
            $this->insertMessageWithVector(self::SUB_ACCOUNT_MESSAGE_ID, self::SUB_ACCOUNT_CONVERSATION_ID, 'a bicycle and other things of the day', $this->buildVectorValues(0.6));
            $this->insertNode(self::SUB_ACCOUNT_MESSAGE_ID * 10, self::SUB_ACCOUNT_CONVERSATION_ID, $this->buildVectorValues(0.6));
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    protected function getNewestMainAccountConversationId(): int
    {
        return self::FIRST_MAIN_ACCOUNT_MATCHING_CONVERSATION_ID + self::MAIN_ACCOUNT_MATCHING_CONVERSATION_COUNT - 1;
    }

    protected function buildSearchService(): SemanticSearchServiceWithFixedEmbeddingAndPruningRerank
    {
        $semanticSearchService = new SemanticSearchServiceWithFixedEmbeddingAndPruningRerank();
        $semanticSearchService->queryVectorValues = $this->buildVectorValues(1.0);
        $semanticSearchService->candidatesKeptByTheRerank = 50;
        return $semanticSearchService;
    }

    /**
     * The message ids each leg of the search across conversations finds for `$account` over the shared space, in the
     * order found (keys `vector`, `node`, `keyword`).
     *
     * @return array<string, int[]>
     */
    protected function findMessageIdsOfTheLegs(SemanticSearchService $semanticSearchService, Account $account, int $overFetch): array
    {
        $queryEmbedding = new TextEmbedding($this->buildVectorValues(1.0));
        $vectorLeg = new ReflectionMethod($semanticSearchService, 'findMessagesSimilarAcrossConversations');
        $nodeLeg = new ReflectionMethod($semanticSearchService, 'expandNodeRegionsToMessagesAcrossConversations');
        $keywordLeg = new ReflectionMethod($semanticSearchService, 'findMessagesByKeywordAcrossConversations');
        return [
            'vector' => $this->getMessageIds($vectorLeg->invoke($semanticSearchService, $account, $queryEmbedding, $overFetch, [self::SHARED_SPACE_ID])),
            'node' => $this->getMessageIds($nodeLeg->invoke($semanticSearchService, $account, $queryEmbedding, $overFetch, [self::SHARED_SPACE_ID])),
            'keyword' => $this->getMessageIds($keywordLeg->invoke($semanticSearchService, $account, 'bicycle', $overFetch, [self::SHARED_SPACE_ID])),
        ];
    }

    /**
     * @param SemanticSearchHit[] $hits
     * @return int[]
     */
    protected function getConversationIdsOfHits(array $hits): array
    {
        $conversationIds = [];
        foreach ($hits as $hit) {
            $conversationIds[] = (int)$hit->conversationId;
        }
        return $conversationIds;
    }

    /** @return float[] a vector of the stored dimension: `$firstAxisValue` on the first axis, the rest of the unit length on the second */
    protected function buildVectorValues(float $firstAxisValue): array
    {
        return array_replace(
            array_fill(0, Vector::DIMENSION_OPENAI_EMBEDDING_SMALL, 0.0),
            [$firstAxisValue, sqrt(max(0.0, 1.0 - $firstAxisValue * $firstAxisValue))]
        );
    }

    /** @param float[] $vectorValues */
    protected function insertMessageWithVector(int $messageId, int $conversationId, string $text, array $vectorValues): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => 0,
            'role' => AIConversationMessage::ROLE_USER,
            'authorType' => AIConversationMessage::AUTHOR_USER,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'message' => $text,
        ]);
        $this->insertRow(DBAIConversationMessageEmbeddingModel::getTableName(), ['aiConversationMessageId' => $messageId]);
        EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAIConversationMessageEmbeddingModel::class . ' embeddingRow SET embeddingRow.embedding = VEC_FROM_TEXT(:vectorText)'
            . ' WHERE embeddingRow.aiConversationMessageId = :messageId'
        )->setParameters([
            'vectorText' => json_encode($vectorValues, JSON_THROW_ON_ERROR),
            'messageId' => $messageId,
        ])->execute();
    }

    /**
     * A compaction node over the messages 0 to 9 of `$conversationId`
     *
     * @param float[] $vectorValues
     */
    protected function insertNode(int $nodeId, int $conversationId, array $vectorValues): void
    {
        $this->insertRow(DBAIConversationCompactionNodeModel::getTableName(), [
            'id' => $nodeId,
            'aiConversationId' => $conversationId,
            'level' => 0,
            'coveredFromMessageIndex' => 0,
            'coveredToMessageIndex' => 9,
            'summaryText' => 'summary of node ' . $nodeId,
            'fromRawMessages' => 0,
        ]);
        EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAIConversationCompactionNodeModel::class . ' compactionNode SET compactionNode.summaryEmbedding = VEC_FROM_TEXT(:vectorText)'
            . ' WHERE compactionNode.id = :nodeId'
        )->setParameters([
            'vectorText' => json_encode($vectorValues, JSON_THROW_ON_ERROR),
            'nodeId' => $nodeId,
        ])->execute();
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
