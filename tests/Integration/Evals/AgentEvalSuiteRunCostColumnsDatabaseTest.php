<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Evals;

use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRow;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRows;
use DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReason;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Evals\AgentEvalStoredRunOptions;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\DBAgentEvalSuiteRunModel;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunCostSchemaService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunsService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestDatabaseSchema;

/**
 * The cost columns of a stored evaluation run (`casesNotRun`, `totalCostInUSD`, `runCosts`) on both engines: a run is
 * stored and read back with its whole cost and the cases the cost limit left not run; and a host that deployed the code
 * before the DDL, without the three columns: the run is still stored (the write leaves them out) and read back with
 * their defaults instead of failing.
 */
class AgentEvalSuiteRunCostColumnsDatabaseTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->getCostSchemaService()->forgetProbedSchema();
        DDDService::instance()->deactivateEntityRightsRestrictions();
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        PackageTestDatabaseSchema::recreateOnNextUse();
        $this->getCostSchemaService()->forgetProbedSchema();
    }

    public function testARunIsStoredAndReadBackWithItsWholeCostAndItsCasesNotRun(): void
    {
        self::assertTrue($this->getCostSchemaService()->areCostColumnsAvailable());

        $agentEvalSuiteRunId = (int)$this->recordRunWithCosts()->id;

        $storedRunRow = $this->findStoredRow((string)DBAgentEvalSuiteRunModel::getTableName(), $agentEvalSuiteRunId);
        self::assertSame(1, (int)$storedRunRow['casesNotRun']);
        self::assertSame(0.14, round((float)$storedRunRow['totalCostInUSD'], 6));
        self::assertSame(0.12, json_decode((string)$storedRunRow['runCosts'], true)['judgeCostUsd']);
        DoctrineEntityRegistry::clear();
        $readRun = AgentEvalSuiteRun::getService()->find($agentEvalSuiteRunId, false);
        self::assertInstanceOf(AgentEvalSuiteRun::class, $readRun);
        self::assertSame(1, $readRun->casesNotRun);
        self::assertSame(0.14, round((float)$readRun->totalCostInUSD, 6));
        self::assertEqualsWithDelta(0.12, $readRun->runCosts?->judgeCostUsd, 1e-9);
        self::assertSame(1, $readRun->runCosts?->judgedCases);
    }

    public function testBeforeTheDdlARunIsStoredAndReadWithoutItsCost(): void
    {
        $this->dropTheCostColumns();
        $this->getCostSchemaService()->forgetProbedSchema();
        self::assertFalse($this->getCostSchemaService()->areCostColumnsAvailable());

        $agentEvalSuiteRunId = (int)$this->recordRunWithCosts()->id;

        $storedRunRow = $this->findStoredRow((string)DBAgentEvalSuiteRunModel::getTableName(), $agentEvalSuiteRunId);
        self::assertSame(2, (int)$storedRunRow['casesTotal'], 'the write left the missing columns out');
        self::assertArrayNotHasKey('runCosts', $storedRunRow);
        DoctrineEntityRegistry::clear();
        $readRun = AgentEvalSuiteRun::getService()->find($agentEvalSuiteRunId, false);
        self::assertInstanceOf(AgentEvalSuiteRun::class, $readRun, 'the read selects only the columns the table has');
        self::assertSame(2, $readRun->casesTotal);
        self::assertNull($readRun->totalCostInUSD ?? null);
        self::assertNull($readRun->runCosts ?? null);
        self::assertSame(1, $this->getSuiteRunsService()->findNewestSuiteRuns(20)->count());
    }

    protected function recordRunWithCosts(): AgentEvalSuiteRun
    {
        $agentEvalCaseRows = AgentEvalCaseRows::fromRowArrays([
            ['case' => 'catalog.ran', 'passed' => true, 'costUsd' => 0.02, AgentEvalRunCosts::ROW_KEY => ['agentCostUsd' => 0.02, 'judgeCostUsd' => 0.12, 'measuredCases' => 1, 'judgedCases' => 1]],
        ]);
        $notRunRow = AgentEvalCaseRow::buildNotApplicable(['case' => 'catalog.left'], AgentEvalNotApplicableReason::buildBudgetReachedReason('budget reached'));
        $agentEvalCaseRows->add($notRunRow);
        $agentEvalSuiteRun = $this->getSuiteRunsService()->recordSuiteRun(
            'app:agent:eval-suite',
            'cost',
            1_761_658_758,
            AgentEvalStoredRunOptions::fromStoredDocument(['model' => 'VENDOR.MODEL_A', 'flavor' => 'judge']),
            'run-folder-cost',
            $agentEvalCaseRows
        );
        self::assertInstanceOf(AgentEvalSuiteRun::class, $agentEvalSuiteRun, 'the record was written (a failed write returns null)');
        return $agentEvalSuiteRun;
    }

    protected function dropTheCostColumns(): void
    {
        $connection = $this->getDatabaseConnection();
        foreach (AgentEvalSuiteRunCostSchemaService::COST_COLUMNS as $costColumn) {
            $connection->executeStatement('ALTER TABLE ' . $connection->quoteIdentifier((string)DBAgentEvalSuiteRunModel::getTableName()) . ' DROP COLUMN ' . $connection->quoteIdentifier($costColumn));
        }
    }

    protected function getCostSchemaService(): AgentEvalSuiteRunCostSchemaService
    {
        /** @var AgentEvalSuiteRunCostSchemaService $agentEvalSuiteRunCostSchemaService */
        $agentEvalSuiteRunCostSchemaService = DDDService::instance()->getService(AgentEvalSuiteRunCostSchemaService::class);
        return $agentEvalSuiteRunCostSchemaService;
    }

    protected function getSuiteRunsService(): AgentEvalSuiteRunsService
    {
        /** @var AgentEvalSuiteRunsService $agentEvalSuiteRunsService */
        $agentEvalSuiteRunsService = DDDService::instance()->getService(AgentEvalSuiteRunsService::class);
        return $agentEvalSuiteRunsService;
    }
}
