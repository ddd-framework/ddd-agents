<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Eval;

use DateTimeZone;
use DDD\Domain\AI\Entities\Evals\AgentEvalCaseRows;
use DDD\Domain\AI\Entities\Evals\AgentEvalStoredRunOptions;
use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalSuiteRunProgress;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCase;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCases;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRuns;
use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\DBAgentEvalSuiteRun;
use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\DBAgentEvalSuiteRunModel;
use DDD\Domain\AI\Repo\DB\Evals\SuiteRuns\DBAgentEvalSuiteRuns;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use Psr\Log\LogLevel;
use Throwable;

/**
 * The record of evaluation runs: one {@see AgentEvalSuiteRun} row and one case row per case, written by the evaluation
 * command that owns the run — never by its child processes, whose rows the parent collects. Best effort: a failed write
 * goes to the issues log (not the console, so the command prints exactly what it prints without the record) and never
 * fails the evaluation.
 *
 * Two ways to write it: at the end in one go ({@see recordSuiteRun()}, every command without a live record), or live
 * (the suite command once the job columns exist): {@see openSuiteRun()} inserts the row at the start (strict: a second
 * run in the same slot fails on the UNIQUE `activeRunSlot`), {@see appendCases()} adds case rows while the run goes on,
 * {@see closeSuiteRun()} writes the header of the whole run, its end state and frees the slot.
 *
 * The first close wins: the process of a live run writes its rows, its heartbeat and its close only while the row is
 * still active ({@see appendCasesAndProgressWhileRunIsActive()}, {@see closeSuiteRun()}: a locking read of the row's
 * status and the write in one transaction). A row the reaper or a released slot already closed keeps its state, its
 * counts and the rows that close stored for the running and queued case runs; the process's own results stay in its
 * result files.
 *
 * @method AgentEvalSuiteRun|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentEvalSuiteRuns|null findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBAgentEvalSuiteRun getEntityRepoClassInstance()
 * @method DBAgentEvalSuiteRuns getEntitySetRepoClassInstance()
 */
class AgentEvalSuiteRunsService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentEvalSuiteRun::class;

    /**
     * Stores the record of one finished run: the run row (host = this machine, finished = now, both moments UTC) and
     * its case rows, built from the case rows the command aggregated ({@see AgentEvalSuiteRun::forFinishedRun()}).
     *
     * @param string $command the console command that ran
     * @param string|null $suiteLabel what the run covered
     * @param int $startedAtTimestamp when the run started (Unix time)
     * @param AgentEvalStoredRunOptions $runOptions the run's options as the command states them; `model` / `flavor` are the default of a row without its own
     * @param string|null $logDirectoryName the folder of the traces in the results folder
     * @param AgentEvalCaseRows $caseRows the case rows of the run
     * @return AgentEvalSuiteRun|null the stored run, or null when the write failed (logged, the evaluation goes on)
     */
    public function recordSuiteRun(
        string $command,
        ?string $suiteLabel,
        int $startedAtTimestamp,
        AgentEvalStoredRunOptions $runOptions,
        ?string $logDirectoryName,
        AgentEvalCaseRows $caseRows
    ): ?AgentEvalSuiteRun {
        try {
            $agentEvalSuiteRun = AgentEvalSuiteRun::forFinishedRun(
                $command,
                $suiteLabel,
                gethostname() ?: null,
                $this->buildUtcDateTimeFromTimestamp($startedAtTimestamp),
                $this->buildUtcDateTimeFromTimestamp(time()),
                $runOptions,
                $logDirectoryName,
                $caseRows
            );
            $this->foldCasesNotRunIntoNotApplicableWithoutTheirColumn($agentEvalSuiteRun);
            $this->foldNewVerdictsIntoNotApplicableWithoutTheirColumns($agentEvalSuiteRun);
            return $this->insertSuiteRunWithItsCases($agentEvalSuiteRun);
        } catch (Throwable $throwable) {
            $this->logFailedRecordWrite($throwable, $command, $suiteLabel, $caseRows->count());
            return null;
        }
    }

    /**
     * Before the DDL of the cost columns ({@see AgentEvalSuiteRunCostSchemaService}) `casesNotRun` is not written: its
     * cases are stored as not applicable instead, so a run read back never counts a case the cost limit left out as a
     * case that ran (the stored cases keep their verdict `NOT_RUN`).
     */
    protected function foldCasesNotRunIntoNotApplicableWithoutTheirColumn(AgentEvalSuiteRun $agentEvalSuiteRun): void
    {
        if ($agentEvalSuiteRun->casesNotRun === 0) {
            return;
        }
        if ($this->areCostColumnsAvailable()) {
            return;
        }
        $agentEvalSuiteRun->casesNotApplicable += $agentEvalSuiteRun->casesNotRun;
        $agentEvalSuiteRun->casesNotRun = 0;
    }

    /**
     * Before the DDL of the job columns ({@see AgentEvalSuiteRunJobSchemaService}) `casesSkipped` and
     * `casesWithoutVerdict` are not written: their cases count as not applicable, as before 3.19.0 (the stored cases
     * keep their verdicts `SKIPPED` and `NO_VERDICT`).
     */
    protected function foldNewVerdictsIntoNotApplicableWithoutTheirColumns(AgentEvalSuiteRun $agentEvalSuiteRun): void
    {
        if ($agentEvalSuiteRun->casesSkipped === 0 && $agentEvalSuiteRun->casesWithoutVerdict === 0) {
            return;
        }
        if ($this->areJobColumnsAvailable()) {
            return;
        }
        $agentEvalSuiteRun->casesNotApplicable += $agentEvalSuiteRun->casesSkipped + $agentEvalSuiteRun->casesWithoutVerdict;
        $agentEvalSuiteRun->casesSkipped = 0;
        $agentEvalSuiteRun->casesWithoutVerdict = 0;
    }

    /**
     * Whether the job columns of the stored runs exist ({@see AgentEvalSuiteRunJobSchemaService}); a failing check
     * answers false (no live record, the counts folded as before).
     */
    public function areJobColumnsAvailable(): bool
    {
        try {
            /** @var AgentEvalSuiteRunJobSchemaService $agentEvalSuiteRunJobSchemaService */
            $agentEvalSuiteRunJobSchemaService = DDDService::instance()->getService(AgentEvalSuiteRunJobSchemaService::class);
            return $agentEvalSuiteRunJobSchemaService->areJobColumnsAvailable();
        } catch (Throwable) {
            return false;
        }
    }

    // ------------------------------------------------------------------ the live record

    /**
     * Inserts the row of a run that starts ({@see AgentEvalSuiteRun::forStartingRun()}) with a strict insert (rights
     * lifted: a system write). Not best effort: a second run in the same slot throws Doctrine's
     * `UniqueConstraintViolationException` unchanged, which the caller turns into its refusal.
     *
     * @param AgentEvalSuiteRun $agentEvalSuiteRun
     * @return AgentEvalSuiteRun the stored row with its id
     */
    public function openSuiteRun(AgentEvalSuiteRun $agentEvalSuiteRun): AgentEvalSuiteRun
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $insertedAgentEvalSuiteRun = $agentEvalSuiteRun->insert(0) ?? $agentEvalSuiteRun;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $insertedAgentEvalSuiteRun;
    }

    /**
     * Adds case rows to an open run (one multi-row write; a row without its own `model` / `flavor` takes none). Best
     * effort: a failed write is logged and answered false (the rows are written again at the close only when the
     * caller keeps them).
     *
     * @param AgentEvalSuiteRun $agentEvalSuiteRun the open run (with its id)
     * @param AgentEvalCaseRows $caseRows the rows not stored yet
     * @return bool whether the rows were written
     */
    public function appendCases(AgentEvalSuiteRun $agentEvalSuiteRun, AgentEvalCaseRows $caseRows): bool
    {
        if ($caseRows->count() === 0 || !isset($agentEvalSuiteRun->id)) {
            return true;
        }
        try {
            $this->insertCaseRowsOfRun($agentEvalSuiteRun, $caseRows);
            return true;
        } catch (Throwable $throwable) {
            $this->logFailedRecordWrite($throwable, (string)$agentEvalSuiteRun->command, $agentEvalSuiteRun->suiteLabel, $caseRows->count());
            return false;
        }
    }

    /**
     * The live write of the run's own process: the case rows not stored yet, the heartbeat (now) and the progress, in
     * one transaction and only while the row is still active (PREPARING, RUNNING or STOPPING; a locking read of its
     * status first). A row the reaper or a released slot closed is left as it is: nothing is written and the answer
     * is false, as for a failed write (logged). The progress and the rows are written together, so the progress the
     * reaper reads after its close names as running or queued only case runs without a stored row.
     *
     * @param AgentEvalSuiteRun $agentEvalSuiteRun the open run (with its id)
     * @param AgentEvalCaseRows $caseRows the rows not stored yet (may be empty)
     * @param AgentEvalSuiteRunProgress $agentEvalSuiteRunProgress the progress now
     * @return bool whether the rows, the heartbeat and the progress were written
     */
    public function appendCasesAndProgressWhileRunIsActive(
        AgentEvalSuiteRun $agentEvalSuiteRun,
        AgentEvalCaseRows $caseRows,
        AgentEvalSuiteRunProgress $agentEvalSuiteRunProgress
    ): bool {
        if (!isset($agentEvalSuiteRun->id)) {
            return false;
        }
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $connection->beginTransaction();
        try {
            if (!$this->lockRunRowAndFindWhetherActive((int)$agentEvalSuiteRun->id)) {
                $connection->rollBack();
                return false;
            }
            $this->insertCaseRowsOfRun($agentEvalSuiteRun, $caseRows);
            $agentEvalSuiteRun->heartbeatAt = $this->buildUtcDateTimeFromTimestamp(time());
            $agentEvalSuiteRun->progress = $agentEvalSuiteRunProgress;
            $this->writeColumnsOfRun($agentEvalSuiteRun, 'heartbeatAt', 'progress');
            $connection->commit();
            return true;
        } catch (Throwable $throwable) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $this->logFailedRecordWrite($throwable, (string)$agentEvalSuiteRun->command, $agentEvalSuiteRun->suiteLabel, $caseRows->count());
            return false;
        }
    }

    /**
     * Locks the run's row for the transaction that is open (`SELECT … FOR UPDATE`) and answers whether it is still
     * active. A close by another process (the reaper's compare-and-set, a released slot) waits for this transaction,
     * and this transaction sees a close committed before it.
     */
    protected function lockRunRowAndFindWhetherActive(int $agentEvalSuiteRunId): bool
    {
        $status = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT `r`.`status` FROM `' . DBAgentEvalSuiteRunModel::getTableName() . '` `r` WHERE `r`.`id` = :runId FOR UPDATE',
            ['runId' => $agentEvalSuiteRunId]
        );
        return is_string($status) && in_array($status, AgentEvalSuiteRun::ACTIVE_STATUSES, true);
    }

    /**
     * Inserts case rows of a run (one multi-row write, rights lifted: a system write); throws on a failed write.
     */
    protected function insertCaseRowsOfRun(AgentEvalSuiteRun $agentEvalSuiteRun, AgentEvalCaseRows $caseRows): void
    {
        if ($caseRows->count() === 0) {
            return;
        }
        $agentEvalSuiteCases = AgentEvalSuiteCases::newInstance();
        foreach ($caseRows->getElements() as $caseRow) {
            $agentEvalSuiteCase = AgentEvalSuiteCase::fromEvalCaseRow($caseRow);
            $agentEvalSuiteCase->agentEvalSuiteRunId = (int)$agentEvalSuiteRun->id;
            $agentEvalSuiteCases->add($agentEvalSuiteCase);
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentEvalSuiteCases->batchUpdate();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Closes an open run: the header of the whole run computed from ALL its case rows (counts per verdict, cost by part
     * and total, as {@see AgentEvalSuiteRun::applyFinishedRun()}), finished now (UTC), the options and trace folder,
     * the end state and reason, the last progress, and the slot freed — one partial write of those columns (the
     * case rows themselves were appended while the run went on). Only while the row is still active: in one
     * transaction with a locking read of its status, the rows of `$pendingCaseRows` and the header are written. A run
     * the reaper or a released slot already closed keeps that close (state, reason, counts, the rows it stored for the
     * running and queued case runs): nothing is written, the answer is false. Best effort: a failed write is logged;
     * the reaper frees a slot left behind.
     *
     * @param AgentEvalSuiteRun $agentEvalSuiteRun the open run (with its id)
     * @param AgentEvalCaseRows $allCaseRows every case row of the run
     * @param string $status FINISHED, STOPPED or ABORTED
     * @param string $endReason one of {@see AgentEvalSuiteRun::END_REASONS}
     * @param AgentEvalStoredRunOptions $runOptions
     * @param string|null $logDirectoryName
     * @param AgentEvalSuiteRunProgress|null $agentEvalSuiteRunProgress the last progress; null keeps the stored one
     * @param AgentEvalCaseRows|null $pendingCaseRows rows of the run not stored yet, written with the close
     * @return bool whether the close was written (false for a row already closed)
     */
    public function closeSuiteRun(
        AgentEvalSuiteRun $agentEvalSuiteRun,
        AgentEvalCaseRows $allCaseRows,
        string $status,
        string $endReason,
        AgentEvalStoredRunOptions $runOptions,
        ?string $logDirectoryName,
        ?AgentEvalSuiteRunProgress $agentEvalSuiteRunProgress = null,
        ?AgentEvalCaseRows $pendingCaseRows = null
    ): bool {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $connection->beginTransaction();
        try {
            if (!isset($agentEvalSuiteRun->id) || !$this->lockRunRowAndFindWhetherActive((int)$agentEvalSuiteRun->id)) {
                $connection->rollBack();
                return false;
            }
            if ($pendingCaseRows !== null) {
                $this->insertCaseRowsOfRun($agentEvalSuiteRun, $pendingCaseRows);
            }
            $finishedRun = AgentEvalSuiteRun::forFinishedRun(
                (string)$agentEvalSuiteRun->command,
                $agentEvalSuiteRun->suiteLabel,
                $agentEvalSuiteRun->host,
                $agentEvalSuiteRun->startedAt ?? $this->buildUtcDateTimeFromTimestamp(time()),
                $this->buildUtcDateTimeFromTimestamp(time()),
                $runOptions,
                $logDirectoryName,
                $allCaseRows
            );
            $this->foldCasesNotRunIntoNotApplicableWithoutTheirColumn($finishedRun);
            $closedColumnNames = [
                'finishedAt', 'casesTotal', 'casesPassed', 'casesFailed', 'casesErrored', 'casesNotApplicable', 'casesFailedAsExpected',
                'casesNotRun', 'casesSkipped', 'casesWithoutVerdict', 'totalCostInUSD', 'runCosts', 'runOptionsJson', 'logDirectoryName',
                'status', 'endReason', 'activeRunSlot',
            ];
            foreach ($closedColumnNames as $closedColumnName) {
                if (in_array($closedColumnName, ['status', 'endReason', 'activeRunSlot'], true)) {
                    continue;
                }
                $agentEvalSuiteRun->$closedColumnName = $finishedRun->$closedColumnName;
            }
            $agentEvalSuiteRun->status = $status;
            $agentEvalSuiteRun->endReason = $endReason;
            $agentEvalSuiteRun->activeRunSlot = null;
            if ($agentEvalSuiteRunProgress !== null) {
                $agentEvalSuiteRun->progress = $agentEvalSuiteRunProgress;
                $closedColumnNames[] = 'progress';
            }
            $this->writeColumnsOfRun($agentEvalSuiteRun, ...$closedColumnNames);
            $connection->commit();
            return true;
        } catch (Throwable $throwable) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            $this->logFailedRecordWrite($throwable, (string)$agentEvalSuiteRun->command, $agentEvalSuiteRun->suiteLabel, $allCaseRows->count());
            return false;
        }
    }

    /**
     * Writes exactly the named columns of a stored run (a partial write without rights: the row is the system's) and
     * forgets the row in the entity registry.
     */
    public function writeColumnsOfRun(AgentEvalSuiteRun $agentEvalSuiteRun, string ...$columnNames): void
    {
        $agentEvalSuiteRun->updatePartialIgnoringRights(...$columnNames);
        DoctrineEntityRegistry::getInstance()->forgetEntity(DBAgentEvalSuiteRun::class, $agentEvalSuiteRun->id);
    }

    /**
     * Whether the cost columns of the stored runs exist ({@see AgentEvalSuiteRunCostSchemaService}); a failing check
     * answers true: the write then fails or succeeds on its own, as before the columns were known.
     */
    protected function areCostColumnsAvailable(): bool
    {
        try {
            /** @var AgentEvalSuiteRunCostSchemaService $agentEvalSuiteRunCostSchemaService */
            $agentEvalSuiteRunCostSchemaService = DDDService::instance()->getService(AgentEvalSuiteRunCostSchemaService::class);
            return $agentEvalSuiteRunCostSchemaService->areCostColumnsAvailable();
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * The failed write goes to the issues log (never the console); a failing log write is swallowed — the evaluation
     * must go on.
     *
     * @param Throwable $throwable
     * @param string $command
     * @param string|null $suiteLabel
     * @param int $caseCount
     * @return void
     */
    protected function logFailedRecordWrite(Throwable $throwable, string $command, ?string $suiteLabel, int $caseCount): void
    {
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable($throwable, LogLevel::ERROR, [
                'agentEvalSuiteRunCommand' => $command,
                'agentEvalSuiteRunLabel' => $suiteLabel,
                'agentEvalSuiteRunCases' => $caseCount,
            ], false, IssuesLogService::LOG_MESSAGE_SECTION_CLI);
        } catch (Throwable) {
            // nothing left to report to: the record is lost, the evaluation's own files and output are untouched
        }
    }

    /**
     * Inserts the run, then its cases in one multi-row write with the run's id. A system write (the command's account
     * is no admin), so the rights are lifted for it.
     *
     * @param AgentEvalSuiteRun $agentEvalSuiteRun a run built by {@see AgentEvalSuiteRun::forFinishedRun()}
     * @return AgentEvalSuiteRun the stored run with its cases
     */
    protected function insertSuiteRunWithItsCases(AgentEvalSuiteRun $agentEvalSuiteRun): AgentEvalSuiteRun
    {
        $agentEvalSuiteCases = isset($agentEvalSuiteRun->agentEvalSuiteCases)
            ? $agentEvalSuiteRun->agentEvalSuiteCases
            : AgentEvalSuiteCases::newInstance();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $insertedAgentEvalSuiteRun = $agentEvalSuiteRun->insert(0) ?? $agentEvalSuiteRun;
            foreach ($agentEvalSuiteCases->getElements() as $agentEvalSuiteCase) {
                $agentEvalSuiteCase->agentEvalSuiteRunId = (int)$insertedAgentEvalSuiteRun->id;
            }
            if ($agentEvalSuiteCases->count() > 0) {
                $agentEvalSuiteCases->batchUpdate();
            }
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $insertedAgentEvalSuiteRun->agentEvalSuiteCases = $agentEvalSuiteCases;
        return $insertedAgentEvalSuiteRun;
    }

    /**
     * The recorded runs, the newest first, under the read rights of the signed-in account.
     *
     * @param int $limit how many runs, 1–200
     * @param int $offset how many of the newest runs to skip
     * @param bool $finishedOnly only runs that ended on their own (status FINISHED or none)
     * @return AgentEvalSuiteRuns
     */
    public function findNewestSuiteRuns(int $limit = 20, int $offset = 0, bool $finishedOnly = false): AgentEvalSuiteRuns
    {
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder();
        $baseModelAlias = $repoClass::getBaseModelAlias();
        if ($finishedOnly) {
            // a run that ended on its own: never an open run, a stopped or an aborted one (a row without the job
            // columns is a finished one)
            $queryBuilder->andWhere("{$baseModelAlias}.finishedAt IS NOT NULL");
            if ($this->areJobColumnsAvailable()) {
                $queryBuilder->andWhere("({$baseModelAlias}.status IS NULL OR {$baseModelAlias}.status = :finishedStatus)")
                    ->setParameter('finishedStatus', AgentEvalSuiteRun::STATUS_FINISHED);
            }
        }
        $queryBuilder->orderBy("{$baseModelAlias}.id", 'DESC')
            ->setFirstResult(max(0, $offset))
            ->setMaxResults(max(1, min(200, $limit)));
        return $repoClass->find($queryBuilder, false) ?? AgentEvalSuiteRuns::newInstance();
    }

    /**
     * @param int $timestamp Unix time
     * @return DateTime the moment in UTC
     */
    protected function buildUtcDateTimeFromTimestamp(int $timestamp): DateTime
    {
        $utcDateTime = DateTime::fromTimestamp($timestamp);
        $utcDateTime->setTimezone(new DateTimeZone('UTC'));
        return $utcDateTime;
    }
}
