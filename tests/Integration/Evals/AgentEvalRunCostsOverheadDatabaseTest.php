<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Evals;

use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService;
use DDD\Domain\AI\Services\UsageLogs\AIUsageLogsService;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The overhead a case's conversation tree stored per usage scope (the decision and summary calls of its replies and
 * turns, booked into nested recordings the case's own recording never sees) is part of the case's cost, on both engines:
 * the root, a delegation child and the supervisor conversation count, another tree does not. The supervisor's checkpoint
 * calls (messages of the conversation that supervises the root) count as "other".
 */
class AgentEvalRunCostsOverheadDatabaseTest extends DatabaseTestCase
{
    protected const int ACCOUNT_ID = 11;

    protected function setUp(): void
    {
        parent::setUp();
        Config::overrideSettingForTest(AIUsageLogsService::CONFIG_ENABLED, true);
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'first@example.test']);
        $this->insertConversation(400, null, null, [AgentAIUsageScope::AI_AGENT_DECIDE_TURN => 0.004, 'AI.CONVERSATION.SUMMARIZE' => 0.001]);
        $this->insertConversation(401, 400, null, [AgentAIUsageScope::AI_AGENT_DECIDE_TURN => 0.002]);
        $this->insertConversation(402, null, 400, [AgentAIUsageScope::AI_AGENT_DECIDE_TURN => 0.003]);
        $this->insertConversation(500, null, null, [AgentAIUsageScope::AI_AGENT_DECIDE_TURN => 9.0]);
    }

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
    }

    public function testTheStoredOverheadOfTheCasesConversationTreeIsCountedByScope(): void
    {
        /** @var AgentEvalRunCostsService $agentEvalRunCostsService */
        $agentEvalRunCostsService = DDDService::instance()->getService(AgentEvalRunCostsService::class);

        $caseBookedCosts = $agentEvalRunCostsService->startMeasuringCaseCosts();
        $agentEvalRunCosts = $agentEvalRunCostsService->finishMeasuringCaseCosts(
            $caseBookedCosts,
            AgentEvalCaseRow::fromArray(['case' => 'c', 'passed' => true, 'costUsd' => 0.01, 'conversationId' => 400])
        );

        self::assertEqualsWithDelta(0.009, $agentEvalRunCosts->decisionModelCostUsd, 1e-9, 'root, delegation child and supervisor; not the other tree');
        self::assertEqualsWithDelta(0.001, $agentEvalRunCosts->otherCostUsd, 1e-9);
        self::assertEqualsWithDelta(0.02, $agentEvalRunCosts->getTotalCostUsd(), 1e-9);
    }

    public function testTheSupervisorsCheckpointsCountAsOtherWithAndWithoutTheUsageLog(): void
    {
        // the supervisor's own checkpoint calls are messages of its conversation, outside the case's tree and row
        $this->insertMessage(9001, 402, 0, 0.05);
        $this->insertMessage(9002, 402, 1, 0.03);
        $this->insertMessage(9003, 500, 0, 7.0);
        /** @var AgentEvalRunCostsService $agentEvalRunCostsService */
        $agentEvalRunCostsService = DDDService::instance()->getService(AgentEvalRunCostsService::class);

        $caseBookedCosts = $agentEvalRunCostsService->startMeasuringCaseCosts();
        $agentEvalRunCosts = $agentEvalRunCostsService->finishMeasuringCaseCosts(
            $caseBookedCosts,
            AgentEvalCaseRow::fromArray(['case' => 'c', 'passed' => true, 'costUsd' => 0.01, 'conversationId' => 400])
        );
        self::assertEqualsWithDelta(0.081, $agentEvalRunCosts->otherCostUsd, 1e-9, 'the supervisor\'s $0.08 beside the summary; not another conversation\'s');

        Config::overrideSettingForTest(AIUsageLogsService::CONFIG_ENABLED, false);
        $caseBookedCosts = $agentEvalRunCostsService->startMeasuringCaseCosts();
        $agentEvalRunCostsWithoutUsageLog = $agentEvalRunCostsService->finishMeasuringCaseCosts(
            $caseBookedCosts,
            AgentEvalCaseRow::fromArray(['case' => 'c', 'passed' => true, 'costUsd' => 0.01, 'conversationId' => 400])
        );
        self::assertGreaterThanOrEqual(0.08, $agentEvalRunCostsWithoutUsageLog->otherCostUsd, 'its messages carry their cost without the usage log too');
    }

    public function testTheAdvisorsConsultationsBookedOnTheToolCallAreTheAdvisorsPart(): void
    {
        // the root's consultation in the object form, the child's in the keyed form, a picture call beside them, another tree's
        $this->insertToolCallMessage(9101, 400, 0, 'consultAdvisor', ['bookingCount' => 1, 'totalCostInUSD' => 0.3, 'scopeBookedCosts' => ['elements' => [['usageScope' => AgentAIUsageScope::AI_AGENT_CONSULT_ADVISOR, 'costInUSD' => 0.3]]]]);
        $this->insertToolCallMessage(9102, 401, 0, 'consultAdvisor', ['bookingCount' => 1, 'totalCostInUSD' => 0.2, 'costInUSDByUsageScope' => [AgentAIUsageScope::AI_AGENT_CONSULT_ADVISOR => 0.2]]);
        $this->insertToolCallMessage(9103, 400, 1, 'generateImages', ['bookingCount' => 1, 'totalCostInUSD' => 0.04, 'costInUSDByUsageScope' => ['AI.IMAGE.GENERATE' => 0.04]]);
        $this->insertToolCallMessage(9104, 500, 0, 'consultAdvisor', ['bookingCount' => 1, 'totalCostInUSD' => 5.0, 'costInUSDByUsageScope' => [AgentAIUsageScope::AI_AGENT_CONSULT_ADVISOR => 5.0]]);
        $this->insertToolCallMessage(9105, 400, 2, 'readPage', null);
        /** @var AgentEvalRunCostsService $agentEvalRunCostsService */
        $agentEvalRunCostsService = DDDService::instance()->getService(AgentEvalRunCostsService::class);

        $caseBookedCosts = $agentEvalRunCostsService->startMeasuringCaseCosts();
        $agentEvalRunCosts = $agentEvalRunCostsService->finishMeasuringCaseCosts(
            $caseBookedCosts,
            AgentEvalCaseRow::fromArray(['case' => 'c', 'passed' => true, 'costUsd' => 1.0, 'conversationId' => 400])
        );

        self::assertEqualsWithDelta(0.5, $agentEvalRunCosts->advisorCostUsd, 1e-9, 'root and child; not the other tree, not the pictures');
        self::assertEqualsWithDelta(0.5, $agentEvalRunCosts->agentCostUsd, 1e-9, 'moved out of the agent\'s part, counted once');
        self::assertEqualsWithDelta(1.01, $agentEvalRunCosts->getTotalCostUsd(), 1e-9, 'the row, the tree\'s overhead; the advisor moved, not added');
    }

    public function testACaseOfThreeConversationsIsPricedOverAllThree(): void
    {
        // three conversations of one case: 600 (with a delegation child 601 and a supervisor 602), 610 and 620 (the row's own)
        $this->insertConversation(600, null, null, [AgentAIUsageScope::AI_AGENT_DECIDE_TURN => 0.01]);
        $this->insertConversation(601, 600, null, []);
        $this->insertConversation(602, null, 600, []);
        $this->insertConversation(610, null, null, [AgentAIUsageScope::AI_AGENT_DECIDE_TURN => 0.02]);
        $this->insertConversation(620, null, null, [AgentAIUsageScope::AI_AGENT_DECIDE_TURN => 0.03]);
        $this->insertMessage(9201, 600, 0, 0.4);
        $this->insertMessage(9202, 601, 0, 0.1);
        $this->insertMessage(9203, 602, 0, 0.05);
        $this->insertMessage(9204, 610, 0, 0.2);
        $this->insertMessage(9205, 620, 0, 0.3);
        /** @var AgentEvalRunCostsService $agentEvalRunCostsService */
        $agentEvalRunCostsService = DDDService::instance()->getService(AgentEvalRunCostsService::class);

        $agentEvalCaseRow = AgentEvalCaseRow::fromArray([
            'case' => 'c',
            'passed' => true,
            'costUsd' => 0.3,
            'conversationId' => 620,
            'performance' => ['costUsd' => 0.3, 'modelCalls' => 1],
        ]);
        $agentEvalCaseRow->addConversationIdOfCase(600);
        $agentEvalCaseRow->addConversationIdOfCase(610);
        $agentEvalCaseRow->addConversationIdOfCase(620);
        $agentEvalCaseRow->addConversationIdOfCase(610);
        self::assertSame([600, 610, 620], $agentEvalCaseRow->getConversationIdsOfCase());

        $caseBookedCosts = $agentEvalRunCostsService->startMeasuringCaseCosts();
        $agentEvalRunCosts = $agentEvalRunCostsService->finishMeasuringCaseCosts($caseBookedCosts, $agentEvalCaseRow);

        self::assertEqualsWithDelta(1.0, $agentEvalRunCosts->agentCostUsd, 1e-9, 'the row\'s 0.3 and the agent steps of the two earlier trees (0.4 + 0.1 + 0.2); not the supervisor');
        self::assertEqualsWithDelta(0.06, $agentEvalRunCosts->decisionModelCostUsd, 1e-9, 'the overhead of every tree');
        self::assertEqualsWithDelta(0.05, $agentEvalRunCosts->otherCostUsd, 1e-9, 'the supervisor of the first conversation');
        self::assertEqualsWithDelta(1.11, $agentEvalRunCosts->getTotalCostUsd(), 1e-9, 'what the cost cap counts');
        self::assertEqualsWithDelta(1.0, (float)$agentEvalCaseRow->getValue('costUsd'), 1e-9, 'the row carries the agent cost of every conversation');
        self::assertEqualsWithDelta(1.0, $agentEvalCaseRow->getPerformanceNumber('costUsd'), 1e-9, 'the stored case and the estimates read it');

        Config::overrideSettingForTest(AIUsageLogsService::CONFIG_ENABLED, false);
        $rowWithoutUsageLog = AgentEvalCaseRow::fromArray(['case' => 'c', 'passed' => true, 'costUsd' => 0.3, 'conversationId' => 620, 'conversationIds' => [600, 610]]);
        $caseBookedCosts = $agentEvalRunCostsService->startMeasuringCaseCosts();
        $agentEvalRunCostsWithoutUsageLog = $agentEvalRunCostsService->finishMeasuringCaseCosts($caseBookedCosts, $rowWithoutUsageLog);
        self::assertEqualsWithDelta(1.05, $agentEvalRunCostsWithoutUsageLog->getTotalCostUsd(), 1e-9, 'without the usage log: the agent steps of every tree and the supervisor');
    }

    /** @param array<string, mixed>|null $executionCosts */
    protected function insertToolCallMessage(int $messageId, int $conversationId, int $indexInConversation, string $toolName, ?array $executionCosts): void
    {
        $toolCall = ['name' => $toolName, 'toolCallId' => 'call-' . $messageId, 'arguments' => [], 'result' => 'done'];
        if ($executionCosts !== null) {
            $toolCall['executionCosts'] = $executionCosts;
        }
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => $indexInConversation,
            'messageType' => AIConversationMessage::MESSAGE_TOOL_CALL,
            'role' => AIConversationMessage::ROLE_ASSISTANT,
            'message' => '',
            'costInUSD' => 0.0,
            'toolCall' => json_encode($toolCall),
        ]);
    }

    protected function insertMessage(int $messageId, int $conversationId, int $indexInConversation, float $costInUSD): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => $messageId,
            'aiConversationId' => $conversationId,
            'indexInConversation' => $indexInConversation,
            'messageType' => AIConversationMessage::MESSAGE_TEXT,
            'role' => AIConversationMessage::ROLE_ASSISTANT,
            'message' => 'a checkpoint',
            'costInUSD' => $costInUSD,
        ]);
    }

    /** @param array<string, float> $costInUSDByUsageScope */
    protected function insertConversation(int $conversationId, ?int $rootConversationId, ?int $supervisedConversationId, array $costInUSDByUsageScope): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), [
            'id' => $conversationId,
            'accountId' => self::ACCOUNT_ID,
            'runState' => AIConversationRunState::IDLE,
            'rootConversationId' => $rootConversationId,
            'supervisedConversationId' => $supervisedConversationId,
            'overheadBookedCosts' => json_encode(['bookingCount' => count($costInUSDByUsageScope), 'totalCostInUSD' => array_sum($costInUSDByUsageScope), 'costInUSDByUsageScope' => $costInUSDByUsageScope]),
        ]);
    }
}
