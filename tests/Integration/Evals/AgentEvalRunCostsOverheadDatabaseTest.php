<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Evals;

use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService;
use DDD\Domain\AI\Services\UsageLogs\AIUsageLogsService;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The overhead a case's conversation tree stored per usage scope (the decision and summary calls of its replies and
 * turns, booked into nested recordings the case's own recording never sees) is part of the case's cost, on both engines:
 * the root, a delegation child and the supervisor conversation count, another tree does not.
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
