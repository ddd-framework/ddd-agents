<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\Anchors;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceAnchor;
use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceConversationsFilter;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Repo\DB\Conversations\Compaction\DBAIConversationCompactionNodeModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessages;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\Embeddings\DBAIConversationMessageEmbeddingModel;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\AI\Services\Conversations\SemanticSearchService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\MathEntities\Vector;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Domain\AI\Services\Rights\AgentAccountRightsServiceWithChosenReadersOfAllRowsDouble;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestEnvironment;
use ReflectionMethod;

/**
 * The history filter of the search across conversations (`GET …/search` with `agentSpaceId` / `agentSpaceKind`), on
 * both engines: every leg (vector, keyword, compaction nodes) keeps to the conversations of the filter INSIDE its query
 * — the same conditions as the conversations list — so a page of hits stays full; SHARED and ALL search the colleagues'
 * conversations of the caller's shared spaces; without anchored spaces in use a kind finds nothing.
 */
class HistoryFilterOfTheSearchAcrossConversationsDatabaseTest extends DatabaseTestCase
{
    protected const int FIRST_ADMIN_ACCOUNT_ID = 11;

    protected const int SECOND_ADMIN_ACCOUNT_ID = 12;

    protected MemberListAgentSpaceAnchorsService $agentSpaceAnchorsService;

    protected int $sharedAgentSpaceId;

    protected int $firstPersonalAgentSpaceId;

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
        $this->agentSpaceAnchorsService->memberAccountIds = [self::FIRST_ADMIN_ACCOUNT_ID, self::SECOND_ADMIN_ACCOUNT_ID];
        $this->replaceService(AgentSpaceAnchorsService::class, $this->agentSpaceAnchorsService);
        foreach ([self::FIRST_ADMIN_ACCOUNT_ID, self::SECOND_ADMIN_ACCOUNT_ID] as $accountId) {
            $this->insertRow(DBAccountModel::getTableName(), ['id' => $accountId, 'email' => "account$accountId@example.test"]);
        }
        $this->sharedAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreateSharedAgentSpace($this->agentSpaceAnchorsService->getSharedAudienceKey())->id;
        $firstAdmin = $this->buildAccount(self::FIRST_ADMIN_ACCOUNT_ID);
        $this->firstPersonalAgentSpaceId = (int)$this->agentSpaceAnchorsService->findOrCreatePersonalAgentSpace($firstAdmin)->id;

        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 601, 'accountId' => self::FIRST_ADMIN_ACCOUNT_ID, 'agentSpaceId' => $this->sharedAgentSpaceId]);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 602, 'accountId' => self::SECOND_ADMIN_ACCOUNT_ID, 'agentSpaceId' => $this->sharedAgentSpaceId]);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 603, 'accountId' => self::FIRST_ADMIN_ACCOUNT_ID, 'agentSpaceId' => $this->firstPersonalAgentSpaceId]);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 604, 'accountId' => self::FIRST_ADMIN_ACCOUNT_ID, 'agentSpaceId' => null]);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => 605, 'accountId' => self::SECOND_ADMIN_ACCOUNT_ID, 'agentSpaceId' => null]);
        foreach ([601, 602, 603, 604, 605] as $conversationId) {
            $this->insertMessageWithVector($conversationId * 10, $conversationId);
        }
        // the search runs with the scope as its authorization (the rights of the legs are lifted with searchable spaces)
        DDDService::instance()->deactivateEntityRightsRestrictions();
        AuthService::instance()->setAccount($firstAdmin);
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        Config::resetSettingOverridesForTest();
        AgentSpaceAnchorsService::forgetAnchorCaches();
    }

    public function testTheVectorAndTheKeywordLegKeepToTheHistoryFilter(): void
    {
        $sharedAgentSpaceIds = [$this->sharedAgentSpaceId];
        foreach ([
            'PERSONAL: own, personal space and without a space' => [$this->buildFilter(AgentSpaceAnchor::KIND_PERSONAL), [], [6030, 6040]],
            'SHARED: the colleague\'s too' => [$this->buildFilter(AgentSpaceAnchor::KIND_SHARED), $sharedAgentSpaceIds, [6010, 6020]],
            'SHARED without the shared spaces in scope: own only' => [$this->buildFilter(AgentSpaceAnchor::KIND_SHARED), [], [6010]],
            'ALL' => [$this->buildFilter(AgentSpaceConversationsFilter::KIND_ALL), $sharedAgentSpaceIds, [6010, 6020, 6030, 6040]],
            'one space' => [$this->buildFilter(null, $this->firstPersonalAgentSpaceId), [], [6030]],
            'no filter: the account alone, as before' => [null, [], [6010, 6030, 6040]],
        ] as $case => [$agentSpaceConversationsFilter, $searchableAgentSpaceIds, $expectedMessageIds]) {
            $messagesRepository = new DBAIConversationMessages();
            self::assertSame($expectedMessageIds, $this->getSortedMessageIds($messagesRepository->findSimilarAcrossConversationsByEmbeddingWithHistoryFilter(
                $this->buildAccount(self::FIRST_ADMIN_ACCOUNT_ID),
                new TextEmbedding($this->buildVectorValues()),
                50,
                $searchableAgentSpaceIds,
                $agentSpaceConversationsFilter
            )), "$case: vector leg");
            self::assertSame($expectedMessageIds, $this->getSortedMessageIds($messagesRepository->findByKeywordAcrossConversationsWithHistoryFilter(
                $this->buildAccount(self::FIRST_ADMIN_ACCOUNT_ID),
                'bicycle',
                50,
                $searchableAgentSpaceIds,
                $agentSpaceConversationsFilter
            )), "$case: keyword leg");
        }
    }

    public function testTheLimitIsFilledFromTheFilteredConversations(): void
    {
        // one hit asked for: the filter sits in the query, so the hit is of the filter (never an empty page after a cut)
        $foundMessages = (new DBAIConversationMessages())->findByKeywordAcrossConversationsWithHistoryFilter(
            $this->buildAccount(self::FIRST_ADMIN_ACCOUNT_ID),
            'bicycle',
            1,
            [],
            $this->buildFilter(AgentSpaceAnchor::KIND_PERSONAL)
        );
        self::assertCount(1, $foundMessages?->getElements() ?? []);
        self::assertContains($this->getSortedMessageIds($foundMessages)[0], [6030, 6040]);
    }

    public function testTheCompactionNodeLegKeepsToTheHistoryFilter(): void
    {
        $this->insertNode(901, 601);
        $this->insertNode(903, 603);
        /** @var SemanticSearchService $semanticSearchService */
        $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
        $nodeLeg = new ReflectionMethod($semanticSearchService, 'expandNodeRegionsToMessagesAcrossConversationsWithHistoryFilter');

        $expandedMessages = $nodeLeg->invoke(
            $semanticSearchService,
            $this->buildAccount(self::FIRST_ADMIN_ACCOUNT_ID),
            new TextEmbedding($this->buildVectorValues()),
            50,
            [],
            $this->buildFilter(AgentSpaceAnchor::KIND_PERSONAL)
        );

        $expandedMessageIds = array_map(static fn (AIConversationMessage $message): int => (int)$message->id, $expandedMessages);
        self::assertSame([6030], $expandedMessageIds);
    }

    public function testTheSearchOfSharedKindsAddsTheSharedSpacesOfTheCaller(): void
    {
        /** @var SemanticSearchService $semanticSearchService */
        $semanticSearchService = DDDService::instance()->getService(SemanticSearchService::class);
        $searchableSpaces = new ReflectionMethod($semanticSearchService, 'findSearchableAgentSpaceIdsOfHistoryFilter');
        $firstAdmin = $this->buildAccount(self::FIRST_ADMIN_ACCOUNT_ID);

        self::assertSame([$this->sharedAgentSpaceId], $searchableSpaces->invoke($semanticSearchService, $firstAdmin, $this->buildFilter(AgentSpaceAnchor::KIND_SHARED)));
        self::assertSame([$this->sharedAgentSpaceId], $searchableSpaces->invoke($semanticSearchService, $firstAdmin, $this->buildFilter(AgentSpaceConversationsFilter::KIND_ALL)));
        self::assertSame([$this->sharedAgentSpaceId], $searchableSpaces->invoke($semanticSearchService, $firstAdmin, $this->buildFilter(null, $this->sharedAgentSpaceId)));
        self::assertSame([], $searchableSpaces->invoke($semanticSearchService, $firstAdmin, $this->buildFilter(AgentSpaceAnchor::KIND_PERSONAL)));
        self::assertSame([], $searchableSpaces->invoke($semanticSearchService, $firstAdmin, null));
    }

    public function testWithoutAnchoredSpacesInUseAKindFindsNothing(): void
    {
        Config::overrideSettingForTest('AI.agentSpaceAnchors.shared.enabled', false);
        Config::overrideSettingForTest('AI.agentSpaceAnchors.personal.enabled', false);

        self::assertSame([], $this->getSortedMessageIds((new DBAIConversationMessages())->findByKeywordAcrossConversationsWithHistoryFilter(
            $this->buildAccount(self::FIRST_ADMIN_ACCOUNT_ID),
            'bicycle',
            50,
            [],
            $this->buildFilter(AgentSpaceConversationsFilter::KIND_ALL)
        )), 'a host without anchored spaces filters by agentSpaceId');
        self::assertSame([6030], $this->getSortedMessageIds((new DBAIConversationMessages())->findByKeywordAcrossConversationsWithHistoryFilter(
            $this->buildAccount(self::FIRST_ADMIN_ACCOUNT_ID),
            'bicycle',
            50,
            [],
            $this->buildFilter(null, $this->firstPersonalAgentSpaceId)
        )));
    }

    protected function buildFilter(?string $kind, ?int $agentSpaceId = null): AgentSpaceConversationsFilter
    {
        $agentSpaceConversationsFilter = new AgentSpaceConversationsFilter();
        $agentSpaceConversationsFilter->kind = $kind;
        $agentSpaceConversationsFilter->agentSpaceId = $agentSpaceId;
        return $agentSpaceConversationsFilter;
    }

    protected function buildAccount(int $accountId): Account
    {
        $account = Account::newInstance();
        $account->id = $accountId;
        return $account;
    }

    /** @return float[] a vector of the stored dimension along the first axis */
    protected function buildVectorValues(): array
    {
        return array_replace(array_fill(0, Vector::DIMENSION_OPENAI_EMBEDDING_SMALL, 0.0), [1.0]);
    }

    protected function insertMessageWithVector(int $messageId, int $conversationId): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => 0,
            'role' => AIConversationMessage::ROLE_USER,
            'authorType' => AIConversationMessage::AUTHOR_USER,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'message' => 'my bicycle tour number ' . $messageId,
        ]);
        $this->insertRow(DBAIConversationMessageEmbeddingModel::getTableName(), ['aiConversationMessageId' => $messageId]);
        EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAIConversationMessageEmbeddingModel::class . ' embeddingRow SET embeddingRow.embedding = VEC_FROM_TEXT(:vectorText)'
            . ' WHERE embeddingRow.aiConversationMessageId = :messageId'
        )->setParameters([
            'vectorText' => json_encode($this->buildVectorValues(), JSON_THROW_ON_ERROR),
            'messageId' => $messageId,
        ])->execute();
    }

    /** A compaction node over the messages 0 to 9 of `$conversationId`, its summary vector along the first axis */
    protected function insertNode(int $nodeId, int $conversationId): void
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
            'vectorText' => json_encode($this->buildVectorValues(), JSON_THROW_ON_ERROR),
            'nodeId' => $nodeId,
        ])->execute();
    }

    /** @return int[] The ids of the found messages, ascending */
    protected function getSortedMessageIds(?AIConversationMessages $foundMessages): array
    {
        $messageIds = [];
        foreach ($foundMessages?->getElements() ?? [] as $foundMessage) {
            $messageIds[] = (int)$foundMessage->id;
        }
        sort($messageIds);
        return $messageIds;
    }
}
