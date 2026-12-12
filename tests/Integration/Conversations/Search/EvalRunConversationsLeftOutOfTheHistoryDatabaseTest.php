<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\Search;

use DDD\Domain\AI\Entities\AgentSpaces\Anchors\AgentSpaceConversationsFilter;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Texts\Embeddings\TextEmbedding;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessages;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\Embeddings\DBAIConversationMessageEmbeddingModel;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\MathEntities\Vector;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Domain\AI\Services\Rights\AgentAccountRightsServiceWithChosenReadersOfAllRowsDouble;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The eval-run conversations (`runSettings.evalRun`) are left out of the history by default — the list, its total, the
 * counts per space and per kind, and the search of a history filter — and come back with
 * `includeEvalRunConversations`, on both engines. A seeded eval history is an eval run too.
 */
class EvalRunConversationsLeftOutOfTheHistoryDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 11;

    protected const int REAL_CONVERSATION_ID = 701;

    protected const int EVAL_RUN_CONVERSATION_ID = 702;

    protected const int SEEDED_EVAL_HISTORY_CONVERSATION_ID = 703;

    protected function setUp(): void
    {
        parent::setUp();
        $this->replaceService(AgentAccountRightsService::class, new AgentAccountRightsServiceWithChosenReadersOfAllRowsDouble());
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'eval-admin@example.test']);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::REAL_CONVERSATION_ID, 'accountId' => self::ACCOUNT_ID]);
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::EVAL_RUN_CONVERSATION_ID,
            'accountId' => self::ACCOUNT_ID,
            'runSettings' => '{"evalRun": true}',
        ]);
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => self::SEEDED_EVAL_HISTORY_CONVERSATION_ID,
            'accountId' => self::ACCOUNT_ID,
            'runSettings' => '{"evalRun": true, "evalSeededHistory": true}',
        ]);
        foreach ([self::REAL_CONVERSATION_ID, self::EVAL_RUN_CONVERSATION_ID, self::SEEDED_EVAL_HISTORY_CONVERSATION_ID] as $conversationId) {
            $this->insertMessageWithVector($conversationId * 10, $conversationId);
        }
        $authenticatedAccount = $this->buildAccount();
        AuthService::instance()->setAccount($authenticatedAccount);
    }

    public function testTheListAndItsTotalLeaveTheEvalRunsOutUnlessAskedFor(): void
    {
        $aIConversationsService = $this->getAIConversationsService();

        self::assertSame([self::REAL_CONVERSATION_ID], $this->findIdsOf($aIConversationsService->findAllVisibleToCustomerInAgentSpaces($this->buildFilter(false))));
        self::assertSame(1, $aIConversationsService->countVisibleToCustomerInAgentSpaces($this->buildFilter(false)));
        self::assertSame(
            [self::REAL_CONVERSATION_ID, self::EVAL_RUN_CONVERSATION_ID, self::SEEDED_EVAL_HISTORY_CONVERSATION_ID],
            $this->findIdsOf($aIConversationsService->findAllVisibleToCustomerInAgentSpaces($this->buildFilter(true)))
        );
        self::assertSame(3, $aIConversationsService->countVisibleToCustomerInAgentSpaces($this->buildFilter(true)));
    }

    public function testTheCountsPerSpaceLeaveTheEvalRunsOutUnlessAskedFor(): void
    {
        $aIConversationsService = $this->getAIConversationsService();
        $conversationsRepository = $aIConversationsService->getEntitySetRepoClassInstance();

        self::assertSame(['' => 1], $conversationsRepository->countVisibleToCustomerByAgentSpaceId());
        self::assertSame(['' => 3], $conversationsRepository->countVisibleToCustomerByAgentSpaceIdWithEvalRuns(true));
        self::assertSame(1, $aIConversationsService->countVisibleToCustomerByAgentSpace()->getElements()[0]->count ?? null);
    }

    public function testTheSearchOfAHistoryFilterLeavesTheEvalRunsOutUnlessAskedFor(): void
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $messagesRepository = new DBAIConversationMessages();
            foreach ([
                'without a filter: as before, the seeded history stays searchable' => [null, [7010, 7030]],
                'a history filter: no eval run' => [$this->buildFilter(false), [7010]],
                'a history filter with eval runs' => [$this->buildFilter(true), [7010, 7020, 7030]],
            ] as $case => [$agentSpaceConversationsFilter, $expectedMessageIds]) {
                self::assertSame($expectedMessageIds, $this->getSortedMessageIds($messagesRepository->findSimilarAcrossConversationsByEmbeddingWithHistoryFilter(
                    $this->buildAccount(),
                    new TextEmbedding($this->buildVectorValues()),
                    50,
                    [],
                    $agentSpaceConversationsFilter
                )), "$case: vector leg");
                self::assertSame($expectedMessageIds, $this->getSortedMessageIds($messagesRepository->findByKeywordAcrossConversationsWithHistoryFilter(
                    $this->buildAccount(),
                    'bicycle',
                    50,
                    [],
                    $agentSpaceConversationsFilter
                )), "$case: keyword leg");
            }
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    protected function buildFilter(bool $includeEvalRunConversations): AgentSpaceConversationsFilter
    {
        $agentSpaceConversationsFilter = new AgentSpaceConversationsFilter();
        $agentSpaceConversationsFilter->includeEvalRunConversations = $includeEvalRunConversations;
        return $agentSpaceConversationsFilter;
    }

    protected function buildAccount(): Account
    {
        $role = Role::newInstance();
        $role->setName('USER');
        $roles = Roles::newInstance();
        $roles->add($role);
        $account = Account::newInstance();
        $account->id = self::ACCOUNT_ID;
        $account->roles = $roles;
        return $account;
    }

    protected function getAIConversationsService(): AIConversationsService
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        return $aIConversationsService;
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

    /** @return int[] The ids of the conversations, ascending */
    protected function findIdsOf(AIConversations $aIConversations): array
    {
        $conversationIds = [];
        foreach ($aIConversations->getElements() as $aIConversation) {
            $conversationIds[] = (int)$aIConversation->id;
        }
        sort($conversationIds);
        return $conversationIds;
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
