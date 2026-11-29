<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\ControlPanel;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulationScope;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetMeter;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetMeters;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetSpendSql;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetSpendTotals;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\Schedules\ScheduleBudgetPotsService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Services\Service;

/**
 * The read-only budget meters of the control panel ({@see AgentBudgetMeters}): the spend of the current period as the
 * conversations' message rows booked it — in total, for the accounts that spent most, and for the runs of schedules —
 * with the caps the application knows.
 *
 * The package holds no budget configuration: the gate that refuses a model call over budget and its caps belong to
 * the application, which hands its meters in. Without them the meters show spend without a cap.
 */
class AgentBudgetMetersService extends Service
{
    /** @var int How many accounts get a meter of their own */
    public const int DEFAULT_TOP_ACCOUNTS = 10;

    /**
     * The meters of the current period.
     *
     * An application that marks its meters as the whole spend ({@see AgentBudgetMeters::$isSpendOfTheApplication})
     * gets exactly its meters back, with the period set: no message row is read, so the meters sum what its usage
     * log booked — the source of its statistics. Else the spend is the sum of the message rows of the population,
     * with the application's caps and single figures merged over it.
     *
     * @param AgentBudgetMeters $metersOfTheApplication the application's caps and figures; empty = none
     * @param int $topAccounts how many accounts get a meter (the ones that spent most)
     * @param AgentConversationPopulation|null $agentConversationPopulation whose conversations the message-row spend
     *                                                                      counts; null = the environment of the
     *                                                                      process without evaluation runs
     * @return AgentBudgetMeters
     * @throws \Doctrine\DBAL\Exception
     * @throws InternalErrorException
     */
    public function buildBudgetMeters(
        AgentBudgetMeters $metersOfTheApplication,
        int $topAccounts = self::DEFAULT_TOP_ACCOUNTS,
        ?AgentConversationPopulation $agentConversationPopulation = null
    ): AgentBudgetMeters {
        $periodFrom = $metersOfTheApplication->periodFrom ?? new DateTime(ScheduleBudgetPotsService::getCurrentCalendarMonthStartSqlDateTime());
        $periodTo = $metersOfTheApplication->periodTo;

        $agentBudgetMeters = new AgentBudgetMeters();
        $agentBudgetMeters->periodFrom = $periodFrom;
        $agentBudgetMeters->periodTo = $periodTo;
        if ($metersOfTheApplication->isSpendOfTheApplication) {
            $agentBudgetMeters->isSpendOfTheApplication = true;
            $agentBudgetMeters->spendSource = AgentBudgetMeters::SPEND_SOURCE_APPLICATION;
            $agentBudgetMeters->mergeMetersOfTheApplication($metersOfTheApplication);
            $agentBudgetMeters->applyPeriodAndAccountLabelsToMeters();
            return $agentBudgetMeters;
        }
        /** @var AgentConversationPopulationService $agentConversationPopulationService */
        $agentConversationPopulationService = DDDService::instance()->getService(AgentConversationPopulationService::class);
        $populationScope = $agentConversationPopulationService->resolveScope(
            $agentConversationPopulation ?? AgentConversationPopulation::ofCurrentEnvironment(),
            $periodFrom,
            $periodTo ?? new DateTime()
        );
        $spendTotals = $this->findSpendTotals($periodFrom, $periodTo, $populationScope);
        $agentBudgetMeters->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_TOTAL, round($spendTotals->spentInUSD, 4)));
        $agentBudgetMeters->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_SCHEDULED_RUNS, round($spendTotals->scheduledRunsSpentInUSD, 4)));
        foreach ($this->findSpendOfTopAccounts($periodFrom, $periodTo, max(0, min(100, $topAccounts)), $populationScope) as $accountId => $spentInUSD) {
            $agentBudgetMeters->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_ACCOUNT, round($spentInUSD, 4), null, $accountId));
        }
        $agentBudgetMeters->mergeMetersOfTheApplication($metersOfTheApplication);
        $agentBudgetMeters->applyPeriodAndAccountLabelsToMeters();
        return $agentBudgetMeters;
    }

    /**
     * What the message rows of the period booked, in total and for the conversations of schedules.
     *
     * @param DateTime $periodFrom
     * @param DateTime|null $periodTo null = up to now
     * @param AgentConversationPopulationScope|null $populationScope only the rows of these conversations; null = every row
     * @return AgentBudgetSpendTotals
     * @throws \Doctrine\DBAL\Exception
     * @throws InternalErrorException
     */
    protected function findSpendTotals(DateTime $periodFrom, ?DateTime $periodTo, ?AgentConversationPopulationScope $populationScope = null): AgentBudgetSpendTotals
    {
        $costSql = DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('message');
        $spendSql = $this->buildFromAndPeriodSql($periodFrom, $periodTo, $populationScope);
        $spendRow = EntityManagerFactory::getInstance()->getConnection()->fetchAssociative(
            "SELECT COALESCE(SUM({$costSql}), 0) AS `spentInUSD`,"
            . " COALESCE(SUM(CASE WHEN `conversation`.`scheduleId` IS NOT NULL THEN {$costSql} ELSE 0 END), 0) AS `scheduledRunsSpentInUSD`"
            . $spendSql->sql,
            $spendSql->parameters
        );
        $spendTotals = new AgentBudgetSpendTotals();
        if ($spendRow !== false) {
            $spendTotals->spentInUSD = (float)($spendRow['spentInUSD'] ?? 0);
            $spendTotals->scheduledRunsSpentInUSD = (float)($spendRow['scheduledRunsSpentInUSD'] ?? 0);
        }
        return $spendTotals;
    }

    /**
     * The accounts whose conversations booked most in the period.
     *
     * @param DateTime $periodFrom
     * @param DateTime|null $periodTo null = up to now
     * @param int $limit
     * @param AgentConversationPopulationScope|null $populationScope only the rows of these conversations; null = every row
     * @return array<int, float> account id => spend in USD, the highest first
     * @throws \Doctrine\DBAL\Exception
     * @throws InternalErrorException
     */
    protected function findSpendOfTopAccounts(DateTime $periodFrom, ?DateTime $periodTo, int $limit, ?AgentConversationPopulationScope $populationScope = null): array
    {
        if ($limit <= 0) {
            return [];
        }
        $costSql = DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('message');
        $spendSql = $this->buildFromAndPeriodSql($periodFrom, $periodTo, $populationScope);
        $spendRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            "SELECT `conversation`.`accountId` AS `accountId`, SUM({$costSql}) AS `spentInUSD`"
            . $spendSql->sql
            . ' AND `conversation`.`accountId` IS NOT NULL GROUP BY `conversation`.`accountId`'
            . ' ORDER BY 2 DESC LIMIT ' . $limit,
            $spendSql->parameters
        );
        $spentInUSDByAccountId = [];
        foreach ($spendRows as $spendRow) {
            $spentInUSDByAccountId[(int)$spendRow['accountId']] = (float)$spendRow['spentInUSD'];
        }
        return $spentInUSDByAccountId;
    }

    /**
     * The FROM and WHERE of a spend read: the message rows of the period with their conversations.
     *
     * @param DateTime $periodFrom
     * @param DateTime|null $periodTo
     * @param AgentConversationPopulationScope|null $populationScope only the rows of these conversations; null = every row
     * @return AgentBudgetSpendSql the SQL and the parameters of the period and the scope
     */
    protected function buildFromAndPeriodSql(DateTime $periodFrom, ?DateTime $periodTo, ?AgentConversationPopulationScope $populationScope = null): AgentBudgetSpendSql
    {
        $parameters = ['periodFrom' => $periodFrom->format('Y-m-d H:i:s')];
        $fromAndPeriodSql = ' FROM `' . DBAIConversationMessageModel::getTableName() . '` `message`'
            . ' INNER JOIN `' . DBAIConversationModel::getTableName() . '` `conversation` ON `conversation`.`id` = `message`.`aiConversationId`'
            . ' WHERE `message`.`created` >= :periodFrom';
        if ($periodTo !== null) {
            $fromAndPeriodSql .= ' AND `message`.`created` <= :periodTo';
            $parameters['periodTo'] = $periodTo->format('Y-m-d H:i:s');
        }
        if ($populationScope !== null) {
            $fromAndPeriodSql .= ' AND ' . $populationScope->buildMembershipConditionSql('`message`.`aiConversationId`');
            $parameters += $populationScope->getSqlParameters();
        }
        $spendSql = new AgentBudgetSpendSql();
        $spendSql->sql = $fromAndPeriodSql;
        $spendSql->parameters = $parameters;
        return $spendSql;
    }
}
