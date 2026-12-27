<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Quality;

use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelRange;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulationScope;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityEvalCaseDraft;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityEvalRunSummary;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityEvalRunSummaries;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityFailureGroups;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityFailureKind;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityPeriodFigures;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityPeriodRead;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityPurposeRunCounts;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualitySummary;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteCases\AgentEvalSuiteCases;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentConversationPopulationService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteCasesService;
use DDD\Domain\AI\Services\Eval\AgentEvalSuiteRunsService;
use DDD\Domain\AI\Services\Skills\AISkillCatalogUsageService;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Doctrine\DBAL\ArrayParameterType;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * The quality reads of an admin view: where the agent failed in a period (grouped by kind and by tool or model), the
 * figures at a glance, the recorded evaluation runs, and the draft of an evaluation case made from a stored turn.
 *
 * WHOSE ROWS. Every read covers every conversation of the current environment, whatever account it belongs to, and
 * leaves out evaluation runs: the population of every admin figure ({@see AgentConversationPopulation}), read on the
 * root of a conversation's tree, so the conversations of the sub-agents of an evaluation run are left out with it.
 * The members of a period are resolved once ({@see AgentConversationPopulationService}) and every statement is
 * restricted to them. The reads apply no read rights: the caller decides who may call them (an admin endpoint behind
 * its own access check).
 *
 * HOW A FAILURE IS FOUND. Four stored facts, each read with one statement and classified in PHP by
 * {@see AgentQualityFailureKind}: tool-call rows that failed or were refused; error rows; the terminal record of each
 * turn that ended failed, given up or expired; conversations that are marked as running long after their last
 * heartbeat (the state now, not of the period). A turn that stopped on an error is therefore counted by its error row
 * and by its terminal record: the kinds answer different questions and are not added up.
 *
 * A read that fails does not fail the answer: the part is named in `unavailableParts` and logged.
 */
class AgentQualityService extends Service
{
    /** @var int The days a quality read covers when no day is named */
    public const int DEFAULT_DAYS = 7;

    /** @var int The most rows of one kind of fact a read classifies; beyond it the newest rows are counted and the answer says so */
    public const int MAX_CLASSIFIED_ROWS = 5000;

    /** @var int The characters of a result or error text the classification reads (past the executor's prefix) */
    public const int CLASSIFIED_TEXT_HEAD_CHARS = 300;

    /** @var int The most message rows of one turn an evaluation case draft reads */
    public const int MAX_ROWS_OF_DRAFTED_TURN = 2000;

    /** @var string The name of the read of the failed tool calls in `unavailableParts` */
    public const string PART_TOOL_CALLS = 'toolCalls';

    /** @var string The name of the read of the error rows in `unavailableParts` */
    public const string PART_ERROR_ROWS = 'errorRows';

    /** @var string The name of the read of the turn ends in `unavailableParts` */
    public const string PART_TURN_ENDS = 'turnEnds';

    /** @var string The name of the read of the stuck runs in `unavailableParts` */
    public const string PART_STUCK_RUNS = 'stuckRuns';

    /** @var string The name of the read of the conversations with a failure in `unavailableParts` */
    public const string PART_CONVERSATIONS_WITH_FAILURE = 'conversationsWithFailure';

    /** @var string The name of the read of the purposed runs in `unavailableParts` */
    public const string PART_PURPOSE_RUNS = 'purposeRuns';

    /** @var string The name of the read of the evaluation runs in `unavailableParts` */
    public const string PART_EVAL_RUNS = 'evalRuns';

    /**
     * The failures of the period, grouped by kind and by the tool or model they happened with, the most frequent
     * first; each group names its newest conversation.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return AgentQualityFailureGroups
     */
    public function buildFailureGroups(AgentControlPanelRange $agentControlPanelRange): AgentQualityFailureGroups
    {
        $unavailableParts = [];
        $failedToolCallRows = [];
        $errorRows = [];
        $turnEndRows = [];
        $stuckRunRows = [];
        try {
            $failedToolCallRows = $this->findFailedToolCallRows($agentControlPanelRange);
        } catch (Throwable $readError) {
            $unavailableParts[] = $this->noteUnavailablePart(self::PART_TOOL_CALLS, $readError);
        }
        try {
            $errorRows = $this->findErrorRows($agentControlPanelRange);
        } catch (Throwable $readError) {
            $unavailableParts[] = $this->noteUnavailablePart(self::PART_ERROR_ROWS, $readError);
        }
        try {
            $turnEndRows = $this->findUnansweredTurnEndRows($agentControlPanelRange);
        } catch (Throwable $readError) {
            $unavailableParts[] = $this->noteUnavailablePart(self::PART_TURN_ENDS, $readError);
        }
        try {
            $stuckRunRows = $this->findStuckRunRows();
        } catch (Throwable $readError) {
            $unavailableParts[] = $this->noteUnavailablePart(self::PART_STUCK_RUNS, $readError);
        }
        $agentQualityFailureGroups = static::buildFailureGroupsFromFacts($failedToolCallRows, $errorRows, $turnEndRows, $stuckRunRows);
        $agentQualityFailureGroups->isTruncated = max(count($failedToolCallRows), count($errorRows), count($turnEndRows)) >= static::MAX_CLASSIFIED_ROWS;
        $agentQualityFailureGroups->unavailableParts = array_values(array_unique($unavailableParts));
        try {
            $agentQualityFailureGroups->applyConversationTitles($this->findTitlesByConversationId($agentQualityFailureGroups->getLatestConversationIds()));
        } catch (Throwable $titlesError) {
            $this->logDegradedPart('the conversation titles', $titlesError);
        }
        return $agentQualityFailureGroups;
    }

    /**
     * The groups of the given facts. Pure: the classification of every row is {@see AgentQualityFailureKind}'s.
     *
     * Row facts: a tool-call row `conversationId`, `occurredAt`, `tool`, and what the tool-call classification reads
     * (`toolStatus`, `refusedFlag`, `gateRefused`, `dupRefused`, `resultHead`); an error row `conversationId`,
     * `occurredAt`, `errorCode`, `modelName`, `textHead`; a turn-end row `conversationId`, `occurredAt`, `outcome`;
     * a stuck-run row `conversationId`, `occurredAt` (its last heartbeat).
     *
     * @param array<int, array<string, mixed>> $failedToolCallRows
     * @param array<int, array<string, mixed>> $errorRows
     * @param array<int, array<string, mixed>> $turnEndRows
     * @param array<int, array<string, mixed>> $stuckRunRows
     * @return AgentQualityFailureGroups
     */
    public static function buildFailureGroupsFromFacts(array $failedToolCallRows, array $errorRows, array $turnEndRows, array $stuckRunRows): AgentQualityFailureGroups
    {
        $agentQualityFailureGroups = new AgentQualityFailureGroups();
        foreach ($failedToolCallRows as $failedToolCallRow) {
            $kind = AgentQualityFailureKind::ofToolCallRow($failedToolCallRow);
            if ($kind === null) {
                continue;
            }
            $agentQualityFailureGroups->addOccurrence(
                $kind,
                isset($failedToolCallRow['tool']) ? (string)$failedToolCallRow['tool'] : null,
                null,
                null,
                static::readConversationIdOfRow($failedToolCallRow),
                static::readMomentOfRow($failedToolCallRow)
            );
        }
        foreach ($errorRows as $errorRow) {
            $textHead = isset($errorRow['textHead']) ? (string)$errorRow['textHead'] : null;
            $agentQualityFailureGroups->addOccurrence(
                AgentQualityFailureKind::ofErrorRow($textHead),
                null,
                isset($errorRow['modelName']) ? (string)$errorRow['modelName'] : null,
                AgentQualityFailureKind::findErrorCodeOfErrorRow(isset($errorRow['errorCode']) ? (string)$errorRow['errorCode'] : null, $textHead),
                static::readConversationIdOfRow($errorRow),
                static::readMomentOfRow($errorRow)
            );
        }
        foreach ($turnEndRows as $turnEndRow) {
            $kind = AgentQualityFailureKind::ofTurnEndOutcome(isset($turnEndRow['outcome']) ? (string)$turnEndRow['outcome'] : null);
            if ($kind === null) {
                continue;
            }
            $agentQualityFailureGroups->addOccurrence($kind, null, null, null, static::readConversationIdOfRow($turnEndRow), static::readMomentOfRow($turnEndRow));
        }
        foreach ($stuckRunRows as $stuckRunRow) {
            $agentQualityFailureGroups->addOccurrence(
                AgentQualityFailureKind::RUN_STUCK,
                null,
                null,
                null,
                static::readConversationIdOfRow($stuckRunRow),
                static::readMomentOfRow($stuckRunRow)
            );
        }
        $agentQualityFailureGroups->sortGroups();
        return $agentQualityFailureGroups;
    }

    /**
     * The quality figures of the period at a glance, with the counted figures of the period of equal length before
     * it.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return AgentQualitySummary
     */
    public function buildSummary(AgentControlPanelRange $agentControlPanelRange): AgentQualitySummary
    {
        $agentQualitySummary = new AgentQualitySummary();
        $unavailableParts = [];
        $precedingRange = $agentControlPanelRange->buildPrecedingRange();
        try {
            // one scope for both periods: the reads of each period find it as the scope that holds their period
            $this->getConversationPopulationService()->resolveScopeOfCurrentEnvironment($precedingRange->from, $agentControlPanelRange->to);
        } catch (Throwable $scopeError) {
            $this->logDegradedPart('the conversations of the two periods', $scopeError);
        }
        $agentQualityPeriodRead = $this->buildPeriodFigures($agentControlPanelRange);
        $agentQualitySummary->figures = $agentQualityPeriodRead->figures;
        $unavailableParts = $agentQualityPeriodRead->unavailableParts;
        $agentQualitySummary->previousFigures = $this->buildPeriodFigures($precedingRange)->figures;
        $agentQualitySummary->stuckAfterSeconds = AIConversationRunClaimsService::RUN_HUNG_AFTER_SECONDS;
        try {
            $agentQualitySummary->stuckRunCount = count($this->findStuckRunRows());
        } catch (Throwable $readError) {
            $unavailableParts[] = $this->noteUnavailablePart(self::PART_STUCK_RUNS, $readError);
        }
        try {
            $purposeRunCounts = $this->countPurposeRuns($agentControlPanelRange);
            $agentQualitySummary->applyPurposeRunCounts($purposeRunCounts->runCount, $purposeRunCounts->finishedRunCount);
        } catch (Throwable $readError) {
            $unavailableParts[] = $this->noteUnavailablePart(self::PART_PURPOSE_RUNS, $readError);
        }
        try {
            // the newest run that ended on its own: never a running, stopped or aborted one
            $agentQualitySummary->latestEvalRun = $this->findEvalRunSummaries(1, 0, true)->first();
        } catch (Throwable $readError) {
            $unavailableParts[] = $this->noteUnavailablePart(self::PART_EVAL_RUNS, $readError);
        }
        $agentQualitySummary->unavailableParts = array_values(array_unique($unavailableParts));
        return $agentQualitySummary;
    }

    /**
     * The recorded evaluation runs, the newest first. Read without the read rights of the evaluation rows: the
     * caller decides who may call.
     *
     * @param int $limit how many runs, 1–200
     * @param int $offset how many of the newest runs to skip
     * @param bool $finishedOnly only runs that ended on their own (FINISHED, or a row without status)
     * @return AgentQualityEvalRunSummaries
     */
    public function findEvalRunSummaries(int $limit = 20, int $offset = 0, bool $finishedOnly = false): AgentQualityEvalRunSummaries
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentEvalSuiteRuns = $this->getEvalSuiteRunsService()->findNewestSuiteRuns($limit, $offset, $finishedOnly);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $agentQualityEvalRunSummaries = new AgentQualityEvalRunSummaries();
        foreach ($agentEvalSuiteRuns->getElements() as $agentEvalSuiteRun) {
            $agentQualityEvalRunSummary = AgentQualityEvalRunSummary::fromSuiteRun($agentEvalSuiteRun);
            $agentQualityEvalRunSummaries->add($agentQualityEvalRunSummary);
        }
        $this->applyModelNamesAndCostOfCases($agentQualityEvalRunSummaries);
        return $agentQualityEvalRunSummaries;
    }

    /**
     * The summary of one recorded run, with the models and the cost its cases sum to.
     *
     * @param AgentEvalSuiteRun $agentEvalSuiteRun
     * @return AgentQualityEvalRunSummary
     */
    public function buildEvalRunSummary(AgentEvalSuiteRun $agentEvalSuiteRun): AgentQualityEvalRunSummary
    {
        $agentQualityEvalRunSummary = AgentQualityEvalRunSummary::fromSuiteRun($agentEvalSuiteRun);
        $agentQualityEvalRunSummaries = new AgentQualityEvalRunSummaries();
        $agentQualityEvalRunSummaries->add($agentQualityEvalRunSummary);
        $this->applyModelNamesAndCostOfCases($agentQualityEvalRunSummaries);
        return $agentQualityEvalRunSummary;
    }

    /**
     * Sets on each summary the models and the cost its cases sum to, in one read over the cases. A read that fails
     * leaves the summaries with the models of the run's options and no cost, and is logged.
     *
     * @param AgentQualityEvalRunSummaries $agentQualityEvalRunSummaries
     * @return void
     */
    protected function applyModelNamesAndCostOfCases(AgentQualityEvalRunSummaries $agentQualityEvalRunSummaries): void
    {
        $evalRunIds = $agentQualityEvalRunSummaries->getEvalRunIds();
        try {
            $costInUSDBySuiteRunIdAndModelName = $this->getEvalSuiteCasesService()->findCostInUSDBySuiteRunIdAndModelName($evalRunIds);
        } catch (Throwable $readError) {
            $this->logDegradedPart('the models and the cost of the evaluation cases', $readError);
            return;
        }
        foreach ($agentQualityEvalRunSummaries->getElements() as $agentQualityEvalRunSummary) {
            if ($agentQualityEvalRunSummary->evalRunId === null || !isset($costInUSDBySuiteRunIdAndModelName[$agentQualityEvalRunSummary->evalRunId])) {
                continue;
            }
            $agentQualityEvalRunSummary->applyCostInUSDByModelNameOfCases($costInUSDBySuiteRunIdAndModelName[$agentQualityEvalRunSummary->evalRunId]);
        }
    }

    /**
     * One recorded evaluation run by its id, read without the read rights of the evaluation rows; null when there is
     * none.
     *
     * @param int $evalRunId
     * @return AgentEvalSuiteRun|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findEvalRun(int $evalRunId): ?AgentEvalSuiteRun
    {
        $agentEvalSuiteRunsService = $this->getEvalSuiteRunsService();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $throwErrorsBefore = $agentEvalSuiteRunsService->disableThrowErrors();
        try {
            $agentEvalSuiteRun = $agentEvalSuiteRunsService->find($evalRunId);
        } finally {
            $agentEvalSuiteRunsService->restoreThrowErrors($throwErrorsBefore);
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentEvalSuiteRun instanceof AgentEvalSuiteRun ? $agentEvalSuiteRun : null;
    }

    /**
     * One page of the cases of a recorded evaluation run in the order they were recorded, read without the read
     * rights of the evaluation rows.
     *
     * @param AgentEvalSuiteRun $agentEvalSuiteRun
     * @param string[]|null $verdicts only cases with one of these verdicts; null = every case
     * @param int $top how many cases, 1–500
     * @param int $skip how many cases to skip
     * @return AgentEvalSuiteCases
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findCasesOfEvalRun(AgentEvalSuiteRun $agentEvalSuiteRun, ?array $verdicts, int $top = 200, int $skip = 0): AgentEvalSuiteCases
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentEvalSuiteCases = $this->getEvalSuiteCasesService()->findCasesOfSuiteRun($agentEvalSuiteRun, $verdicts ?: null, max(1, min(500, $top)), max(0, $skip));
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $this->fillModelNamesOfCasesFromTheirConversations($agentEvalSuiteCases);
        return $agentEvalSuiteCases;
    }

    /**
     * Gives a case recorded without a model (a run on the default model stores none) the model its conversation's
     * newest model call ran on, so the screen names the model every case ran with.
     *
     * @param AgentEvalSuiteCases $agentEvalSuiteCases
     * @return void
     * @throws \Doctrine\DBAL\Exception
     */
    protected function fillModelNamesOfCasesFromTheirConversations(AgentEvalSuiteCases $agentEvalSuiteCases): void
    {
        $conversationIds = [];
        foreach ($agentEvalSuiteCases->getElements() as $agentEvalSuiteCase) {
            if (($agentEvalSuiteCase->modelName ?? null) === null && ($agentEvalSuiteCase->aiConversationId ?? null) !== null) {
                $conversationIds[$agentEvalSuiteCase->aiConversationId] = $agentEvalSuiteCase->aiConversationId;
            }
        }
        if ($conversationIds === []) {
            return;
        }
        $messagesTable = DBAIConversationMessageModel::getTableName();
        $modelRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            "SELECT `aiConversationId`, `aiModelName` FROM `{$messagesTable}` WHERE `id` IN ("
            . "SELECT MAX(`id`) FROM `{$messagesTable}` WHERE `aiConversationId` IN (:conversationIds) AND `aiModelName` IS NOT NULL AND `aiModelName` <> ''"
            . ' GROUP BY `aiConversationId`)',
            ['conversationIds' => array_values($conversationIds)],
            ['conversationIds' => ArrayParameterType::INTEGER]
        );
        $modelNameByConversationId = [];
        foreach ($modelRows as $modelRow) {
            $modelNameByConversationId[(int)$modelRow['aiConversationId']] = (string)$modelRow['aiModelName'];
        }
        foreach ($agentEvalSuiteCases->getElements() as $agentEvalSuiteCase) {
            if (($agentEvalSuiteCase->modelName ?? null) === null && isset($modelNameByConversationId[$agentEvalSuiteCase->aiConversationId ?? 0])) {
                $agentEvalSuiteCase->modelName = $modelNameByConversationId[$agentEvalSuiteCase->aiConversationId];
            }
        }
    }

    /**
     * How many cases of a recorded evaluation run carry one of the given verdicts, read without the read rights of
     * the evaluation rows.
     *
     * @param AgentEvalSuiteRun $agentEvalSuiteRun
     * @param string[]|null $verdicts null = every case
     * @return int
     * @throws InternalErrorException
     * @throws ReflectionException
     */
    public function countCasesOfEvalRun(AgentEvalSuiteRun $agentEvalSuiteRun, ?array $verdicts): int
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            return $this->getEvalSuiteCasesService()->countCasesOfSuiteRun($agentEvalSuiteRun, $verdicts ?: null);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The draft of an evaluation case made from the turn that holds a message of a conversation of the current
     * environment: the owner's text of the turn, the conversation's space and purpose, and the skills and tools of
     * the turn as the expectation. Nothing is written.
     *
     * @param int $conversationId
     * @param int|null $messageId the id of a message of the turn; or
     * @param int|null $messageIndex the position of a message of the turn in the conversation
     * @return AgentQualityEvalCaseDraft
     * @throws BadRequestException when neither a message id nor a position is given
     * @throws NotFoundException when the conversation or the message does not exist, or no owner text starts the turn
     * @throws \Doctrine\DBAL\Exception
     */
    public function buildEvalCaseDraft(int $conversationId, ?int $messageId, ?int $messageIndex = null): AgentQualityEvalCaseDraft
    {
        if ($messageId === null && $messageIndex === null) {
            throw new BadRequestException('A message of the turn is needed: `messageId` or `messageIndex`.');
        }
        $conversationRow = $this->findConversationRowForDraft($conversationId);
        if ($conversationRow === null) {
            throw new NotFoundException('conversation_not_found');
        }
        $messageIndex = $this->findIndexOfMessageForDraft($conversationId, $messageId, $messageIndex);
        if ($messageIndex === null) {
            throw new NotFoundException('message_not_found');
        }
        $agentQualityEvalCaseDraft = AgentQualityEvalCaseDraft::fromTurnRows(
            $conversationId,
            isset($conversationRow['agentSpaceId']) ? (int)$conversationRow['agentSpaceId'] : null,
            isset($conversationRow['purposeName']) ? (string)$conversationRow['purposeName'] : null,
            $this->findRowsOfTurnForDraft($conversationId, $messageIndex),
            $messageIndex
        );
        if ($agentQualityEvalCaseDraft === null) {
            throw new NotFoundException('turn_has_no_owner_message');
        }
        return $agentQualityEvalCaseDraft;
    }

    /**
     * How many turns of a period ended with each outcome, counted by the newest terminal record of each turn (an
     * attempt that failed before a later one answered is no turn of its own). The one count of turns of the admin
     * views: the error rate of the control panel reads it too.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @param AgentConversationPopulationScope|null $populationScope only the turns of these conversations; null = the
     *                                                               environment of the process without evaluation runs
     * @return array<string, int> outcome => turns
     * @throws \Doctrine\DBAL\Exception
     */
    public function findTurnCountsByOutcomeOfPeriod(AgentControlPanelRange $agentControlPanelRange, ?AgentConversationPopulationScope $populationScope = null): array
    {
        return $this->findTurnCountsByOutcome($agentControlPanelRange, $populationScope);
    }

    /**
     * The counted figures of one period; a figure whose read fails stays null and its part is named.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return AgentQualityPeriodRead the figures and the parts that could not be read
     */
    protected function buildPeriodFigures(AgentControlPanelRange $agentControlPanelRange): AgentQualityPeriodRead
    {
        $unavailableParts = [];
        $agentQualityPeriodFigures = new AgentQualityPeriodFigures();
        $agentQualityPeriodFigures->fromDay = $agentControlPanelRange->fromDay;
        $agentQualityPeriodFigures->toDay = $agentControlPanelRange->toDay;
        try {
            $agentQualityPeriodFigures->conversationsWithFailureCount = $this->countConversationsWithFailure($agentControlPanelRange);
        } catch (Throwable $readError) {
            $unavailableParts[] = $this->noteUnavailablePart(self::PART_CONVERSATIONS_WITH_FAILURE, $readError);
        }
        try {
            $agentQualityPeriodFigures->toolTimeoutCount = static::buildFailureGroupsFromFacts($this->findFailedToolCallRows($agentControlPanelRange), [], [], [])
                ->countOfKind(AgentQualityFailureKind::TOOL_TIMEOUT);
        } catch (Throwable $readError) {
            $unavailableParts[] = $this->noteUnavailablePart(self::PART_TOOL_CALLS, $readError);
        }
        try {
            $agentQualityPeriodFigures->applyTurnCountsByOutcome($this->findTurnCountsByOutcome($agentControlPanelRange));
        } catch (Throwable $readError) {
            $unavailableParts[] = $this->noteUnavailablePart(self::PART_TURN_ENDS, $readError);
        }
        $agentQualityPeriodRead = new AgentQualityPeriodRead();
        $agentQualityPeriodRead->figures = $agentQualityPeriodFigures;
        $agentQualityPeriodRead->unavailableParts = array_values(array_unique($unavailableParts));
        return $agentQualityPeriodRead;
    }

    /**
     * The tool-call rows of the period that failed or were refused, the newest first, with the facts the
     * classification reads. A row counts when its stored status is failed or one of its refusal flags is set.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return array<int, array<string, mixed>>
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findFailedToolCallRows(AgentControlPanelRange $agentControlPanelRange): array
    {
        $sqlDialect = EntityManagerFactory::getDialect();
        $populationScope = $this->findPopulationScopeOfPeriod($agentControlPanelRange);
        // a flag is "the key holds JSON true": the text `true` on both engines
        $refusedByGateSql = $sqlDialect->jsonFieldText('`m`.`toolCall`', 'wasRefusedByGate') . " = 'true'";
        $refusedAsDuplicateSql = $sqlDialect->jsonFieldText('`m`.`toolCall`', 'wasRefusedAsDuplicate') . " = 'true'";
        return EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            'SELECT `m`.`aiConversationId` AS `conversationId`, `m`.`created` AS `occurredAt`,'
            . ' ' . $sqlDialect->jsonText('`m`.`toolCall`', JsonPath::fromKeys('name')) . ' AS `tool`,'
            . ' ' . $sqlDialect->jsonText('`m`.`toolCall`', JsonPath::fromKeys('status')) . ' AS `toolStatus`,'
            . " CASE WHEN {$refusedByGateSql} OR {$refusedAsDuplicateSql} THEN 1 ELSE 0 END AS `refusedFlag`,"
            . " CASE WHEN {$refusedByGateSql} THEN 1 ELSE 0 END AS `gateRefused`, CASE WHEN {$refusedAsDuplicateSql} THEN 1 ELSE 0 END AS `dupRefused`,"
            // the encoded result of a private conversation is no text to classify: no head
            . ' ' . static::buildTextHeadUnlessEncodedSql($sqlDialect->jsonText('`m`.`toolCall`', JsonPath::fromKeys('result'))) . ' AS `resultHead`'
            . ' FROM `' . DBAIConversationMessageModel::getTableName() . '` `m`'
            . ' WHERE `m`.`messageType` = :toolCallMessageType AND ' . $this->buildMessageRangeSql('m') . ' AND `m`.`truncatedAt` IS NULL'
            . " AND (`m`.`status` = :failedStatus OR {$refusedByGateSql} OR {$refusedAsDuplicateSql})"
            . ' AND ' . $populationScope->buildMembershipConditionSql('`m`.`aiConversationId`', true)
            . ' ORDER BY `m`.`id` DESC LIMIT ' . static::MAX_CLASSIFIED_ROWS,
            $this->buildMessageRangeParameters($agentControlPanelRange) + $populationScope->getSqlParameters() + [
                'toolCallMessageType' => AIConversationMessage::MESSAGE_TOOL_CALL,
                'failedStatus' => AIConversationMessage::STATUS_FAILED,
            ]
        );
    }

    /**
     * The error rows of the period, the newest first: the stored code, the model of the call and the start of the
     * text.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return array<int, array<string, mixed>>
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findErrorRows(AgentControlPanelRange $agentControlPanelRange): array
    {
        $populationScope = $this->findPopulationScopeOfPeriod($agentControlPanelRange);
        return EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            'SELECT `m`.`aiConversationId` AS `conversationId`, `m`.`created` AS `occurredAt`, `m`.`signalSource` AS `errorCode`,'
            . ' `m`.`aiModelName` AS `modelName`, ' . static::buildTextHeadUnlessEncodedSql('`m`.`message`') . ' AS `textHead`'
            . ' FROM `' . DBAIConversationMessageModel::getTableName() . '` `m`'
            . ' WHERE `m`.`messageType` = :errorMessageType AND ' . $this->buildMessageRangeSql('m') . ' AND `m`.`truncatedAt` IS NULL'
            . ' AND ' . $populationScope->buildMembershipConditionSql('`m`.`aiConversationId`', true)
            . ' ORDER BY `m`.`id` DESC LIMIT ' . static::MAX_CLASSIFIED_ROWS,
            $this->buildMessageRangeParameters($agentControlPanelRange) + $populationScope->getSqlParameters()
            + ['errorMessageType' => AIConversationMessage::MESSAGE_ERROR]
        );
    }

    /**
     * The turns of the period that ended failed, given up or expired, the newest first. Only the newest terminal
     * record of a turn counts (an attempt that failed before a later one answered is no failure of the turn).
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return array<int, array<string, mixed>>
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findUnansweredTurnEndRows(AgentControlPanelRange $agentControlPanelRange): array
    {
        $outcomeSql = EntityManagerFactory::getDialect()->jsonFieldText('`e`.`payload`', 'outcome');
        $populationScope = $this->findPopulationScopeOfPeriod($agentControlPanelRange);
        return EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            "SELECT `e`.`aiConversationId` AS `conversationId`, `e`.`created` AS `occurredAt`, {$outcomeSql} AS `outcome`"
            . $this->buildNewestTurnEndFromAndWhereSql($populationScope)
            . " AND {$outcomeSql} IN (:outcomes)"
            . ' ORDER BY `e`.`id` DESC LIMIT ' . static::MAX_CLASSIFIED_ROWS,
            $this->buildRangeParameters($agentControlPanelRange) + $populationScope->getSqlParameters() + [
                'turnEndKind' => AIConversationTurnEvent::KIND_TURN_END,
                'outcomes' => AgentQualityPeriodFigures::ERRORED_TURN_OUTCOMES,
            ],
            ['outcomes' => ArrayParameterType::STRING]
        );
    }

    /**
     * How many turns of the period ended with each outcome, counted by the newest terminal record of each turn.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @param AgentConversationPopulationScope|null $populationScope only the turns of these conversations; null = the
     *                                                               environment of the process without evaluation runs
     * @return array<string, int> outcome => turns
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findTurnCountsByOutcome(AgentControlPanelRange $agentControlPanelRange, ?AgentConversationPopulationScope $populationScope = null): array
    {
        $outcomeSql = EntityManagerFactory::getDialect()->jsonFieldText('`e`.`payload`', 'outcome');
        $populationScope ??= $this->findPopulationScopeOfPeriod($agentControlPanelRange);
        $outcomeRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            "SELECT {$outcomeSql} AS `outcome`, COUNT(*) AS `turnCount`" . $this->buildNewestTurnEndFromAndWhereSql($populationScope) . ' GROUP BY 1',
            $this->buildRangeParameters($agentControlPanelRange) + $populationScope->getSqlParameters()
            + ['turnEndKind' => AIConversationTurnEvent::KIND_TURN_END]
        );
        $turnCountsByOutcome = [];
        foreach ($outcomeRows as $outcomeRow) {
            $turnCountsByOutcome[(string)($outcomeRow['outcome'] ?? '')] = (int)$outcomeRow['turnCount'];
        }
        return $turnCountsByOutcome;
    }

    /**
     * The FROM and WHERE of a read over the newest terminal record of each turn of the period (alias `e`), restricted
     * to the conversations of a scope. A scope that leaves out evaluation runs also leaves out the events marked as
     * one. Binds `:turnEndKind`, `:from`, `:to` and the scope's parameters.
     *
     * @param AgentConversationPopulationScope $populationScope
     * @return string
     */
    protected function buildNewestTurnEndFromAndWhereSql(AgentConversationPopulationScope $populationScope): string
    {
        $eventsTable = DBAIConversationTurnEventModel::getTableName();
        return " FROM `{$eventsTable}` `e`"
            . ' WHERE `e`.`kind` = :turnEndKind AND `e`.`created` >= :from AND `e`.`created` <= :to'
            . ($populationScope->population->includesEvalRuns ? '' : ' AND COALESCE(`e`.`evalRun`, FALSE) = FALSE')
            . " AND NOT EXISTS (SELECT 1 FROM `{$eventsTable}` `newer` WHERE `newer`.`aiConversationId` = `e`.`aiConversationId`"
            . ' AND `newer`.`kind` = :turnEndKind AND `newer`.`initiatorMessageIndex` = `e`.`initiatorMessageIndex` AND `newer`.`id` > `e`.`id`)'
            . ' AND ' . $populationScope->buildMembershipConditionSql('`e`.`aiConversationId`', true);
    }

    /**
     * The conversations that are marked as running although their last heartbeat is older than the limit after which
     * a run counts as hung, the longest silent first: the state now.
     *
     * @return array<int, array<string, mixed>>
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findStuckRunRows(): array
    {
        $hungBefore = (new DateTime())->modify('-' . AIConversationRunClaimsService::RUN_HUNG_AFTER_SECONDS . ' seconds');
        $agentConversationPopulation = AgentConversationPopulation::ofCurrentEnvironment();
        $conversationsTable = DBAIConversationModel::getTableName();
        // the state now, not of a period: the marks are read on the root of each of the few running conversations
        return EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            'SELECT `c`.`id` AS `conversationId`, `c`.`runHeartbeatAt` AS `occurredAt`'
            . " FROM `{$conversationsTable}` `c`"
            . " JOIN `{$conversationsTable}` `root` ON `root`.`id` = COALESCE(`c`.`rootConversationId`, `c`.`supervisedConversationId`, `c`.`id`)"
            . ' WHERE `c`.`runState` = :runningState AND `c`.`runHeartbeatAt` IS NOT NULL AND `c`.`runHeartbeatAt` < :hungBefore'
            . ' AND ' . $agentConversationPopulation->buildConversationConditionSql('root')
            . ' ORDER BY `c`.`runHeartbeatAt` ASC LIMIT ' . static::MAX_CLASSIFIED_ROWS,
            ['runningState' => AIConversationRunState::RUNNING, 'hungBefore' => $hungBefore->format('Y-m-d H:i:s')]
            + $agentConversationPopulation->getSqlParameters()
        );
    }

    /**
     * How many conversations have at least one failed row in the period: an error row, or a tool call that failed.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return int
     * @throws \Doctrine\DBAL\Exception
     */
    protected function countConversationsWithFailure(AgentControlPanelRange $agentControlPanelRange): int
    {
        $populationScope = $this->findPopulationScopeOfPeriod($agentControlPanelRange);
        return (int)EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT COUNT(DISTINCT `m`.`aiConversationId`)'
            . ' FROM `' . DBAIConversationMessageModel::getTableName() . '` `m`'
            . ' WHERE ' . $this->buildMessageRangeSql('m') . ' AND `m`.`truncatedAt` IS NULL'
            . ' AND (`m`.`messageType` = :errorMessageType OR (`m`.`messageType` = :toolCallMessageType AND `m`.`status` = :failedStatus))'
            . ' AND ' . $populationScope->buildMembershipConditionSql('`m`.`aiConversationId`', true),
            $this->buildMessageRangeParameters($agentControlPanelRange) + $populationScope->getSqlParameters() + [
                'errorMessageType' => AIConversationMessage::MESSAGE_ERROR,
                'toolCallMessageType' => AIConversationMessage::MESSAGE_TOOL_CALL,
                'failedStatus' => AIConversationMessage::STATUS_FAILED,
            ]
        );
    }

    /**
     * The purposed runs of the period and how many of them finished, over every registered purpose.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return AgentQualityPurposeRunCounts
     * @throws \Doctrine\DBAL\Exception
     */
    protected function countPurposeRuns(AgentControlPanelRange $agentControlPanelRange): AgentQualityPurposeRunCounts
    {
        /** @var AISkillCatalogUsageService $aISkillCatalogUsageService */
        $aISkillCatalogUsageService = DDDService::instance()->getService(AISkillCatalogUsageService::class);
        $purposeRunCounts = new AgentQualityPurposeRunCounts();
        foreach ($aISkillCatalogUsageService->findPurposeUsages($agentControlPanelRange)->getElements() as $aISkillCatalogPurposeUsage) {
            $purposeRunCounts->runCount += $aISkillCatalogPurposeUsage->runCount;
            $purposeRunCounts->finishedRunCount += $aISkillCatalogPurposeUsage->finishedRunCount;
        }
        return $purposeRunCounts;
    }

    /**
     * The stored titles of conversations.
     *
     * @param int[] $conversationIds
     * @return array<int, string> conversation id => title; a conversation without a title is missing
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findTitlesByConversationId(array $conversationIds): array
    {
        $conversationIds = array_values(array_unique(array_filter(array_map('intval', $conversationIds))));
        if ($conversationIds === []) {
            return [];
        }
        $titleRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            'SELECT `id`, ' . EntityManagerFactory::getDialect()->jsonFieldText('`summary`', 'title') . ' AS `title`'
            // the title of a private conversation is not shown
            . ' FROM `' . DBAIConversationModel::getTableName() . '` `privateCheckedConversation` WHERE `id` IN (:conversationIds)'
            . ' AND NOT (' . DBAIConversations::buildIsContentPrivatePredicate('privateCheckedConversation') . ')',
            ['conversationIds' => $conversationIds],
            ['conversationIds' => ArrayParameterType::INTEGER]
        );
        $titlesByConversationId = [];
        foreach ($titleRows as $titleRow) {
            $title = trim((string)($titleRow['title'] ?? ''));
            if ($title !== '') {
                $titlesByConversationId[(int)$titleRow['id']] = $title;
            }
        }
        return $titlesByConversationId;
    }

    /**
     * The SQL of the first {@see CLASSIFIED_TEXT_HEAD_CHARS} characters of a text, NULL for a text stored encoded (a
     * private conversation): a cut ciphertext is no text.
     */
    protected static function buildTextHeadUnlessEncodedSql(string $textSql): string
    {
        return 'CASE WHEN ' . $textSql . " LIKE '" . AIConversationContentCodecService::STORED_FORM_PREFIX . "%' THEN NULL"
            . ' ELSE LEFT(' . $textSql . ', ' . static::CLASSIFIED_TEXT_HEAD_CHARS . ') END';
    }

    /**
     * The conversation a draft is made from: its space and purpose; null when it is not one of this environment.
     *
     * @param int $conversationId
     * @return array<string, mixed>|null
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findConversationRowForDraft(int $conversationId): ?array
    {
        $conversationRow = EntityManagerFactory::getInstance()->getConnection()->fetchAssociative(
            'SELECT `c`.`id`, `c`.`agentSpaceId`, `c`.`purposeName` FROM `' . DBAIConversationModel::getTableName() . '` `c`'
            . ' WHERE `c`.`id` = :conversationId AND ' . DBAIConversations::buildEnvironmentPredicate('c', AIConversationsService::currentEnvironment())
            // a private conversation's texts are never copied into a draft
            . ' AND NOT (' . DBAIConversations::buildIsContentPrivatePredicate('c') . ')',
            ['conversationId' => $conversationId, 'environment' => AIConversationsService::currentEnvironment()]
        );
        return is_array($conversationRow) ? $conversationRow : null;
    }

    /**
     * The position of the message a draft is made from; null when the conversation has no such message.
     *
     * @param int $conversationId
     * @param int|null $messageId
     * @param int|null $messageIndex
     * @return int|null
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findIndexOfMessageForDraft(int $conversationId, ?int $messageId, ?int $messageIndex): ?int
    {
        $messagesTable = DBAIConversationMessageModel::getTableName();
        $foundIndex = $messageId !== null
            ? EntityManagerFactory::getInstance()->getConnection()->fetchOne(
                "SELECT `indexInConversation` FROM `{$messagesTable}` WHERE `id` = :messageId AND `aiConversationId` = :conversationId AND `truncatedAt` IS NULL",
                ['messageId' => $messageId, 'conversationId' => $conversationId]
            )
            : EntityManagerFactory::getInstance()->getConnection()->fetchOne(
                "SELECT `indexInConversation` FROM `{$messagesTable}` WHERE `aiConversationId` = :conversationId AND `indexInConversation` = :messageIndex AND `truncatedAt` IS NULL",
                ['messageIndex' => $messageIndex, 'conversationId' => $conversationId]
            );
        return $foundIndex === false || $foundIndex === null ? null : (int)$foundIndex;
    }

    /**
     * The rows of the turn that holds the message at `$messageIndex`, from the owner text that starts it: position,
     * role, type, author, the text of an owner text, and of a tool call its name, status, refusal flag and arguments. The read
     * starts at the newest owner text at or before the position and may run past the end of the turn (the draft
     * stops at the next owner text).
     *
     * @param int $conversationId
     * @param int $messageIndex
     * @return array<int, array<string, mixed>>
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findRowsOfTurnForDraft(int $conversationId, int $messageIndex): array
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $sqlDialect = EntityManagerFactory::getDialect();
        $messagesTable = DBAIConversationMessageModel::getTableName();
        $ownerTextSql = '`messageType` = :textMessageType AND (`role` = :userRole OR `authorType` = :userAuthor)';
        $ownerTextParameters = [
            'conversationId' => $conversationId,
            'textMessageType' => AIConversationMessage::MESSAGE_TEXT,
            'userRole' => AIConversationMessage::ROLE_USER,
            'userAuthor' => AIConversationMessage::AUTHOR_USER,
        ];
        $initiatorIndex = $connection->fetchOne(
            "SELECT MAX(`indexInConversation`) FROM `{$messagesTable}`"
            . " WHERE `aiConversationId` = :conversationId AND `truncatedAt` IS NULL AND `indexInConversation` <= :messageIndex AND {$ownerTextSql}",
            $ownerTextParameters + ['messageIndex' => $messageIndex]
        );
        if ($initiatorIndex === false || $initiatorIndex === null) {
            return [];
        }
        return $connection->fetchAllAssociative(
            'SELECT `indexInConversation` AS `i`, `role`, `messageType` AS `t`, `authorType` AS `author`,'
            . " CASE WHEN {$ownerTextSql} THEN `message` ELSE NULL END AS `text`,"
            . ' ' . $sqlDialect->jsonText('`toolCall`', JsonPath::fromKeys('name')) . ' AS `tool`,'
            . ' ' . $sqlDialect->jsonText('`toolCall`', JsonPath::fromKeys('status')) . ' AS `toolStatus`,'
            . ' CASE WHEN ' . $sqlDialect->jsonFieldText('`toolCall`', 'wasRefusedByGate') . " = 'true'"
            . ' OR ' . $sqlDialect->jsonFieldText('`toolCall`', 'wasRefusedAsDuplicate') . " = 'true' THEN 1 ELSE 0 END AS `refusedFlag`,"
            . ' ' . $sqlDialect->jsonText('`toolCall`', JsonPath::fromKeys('arguments')) . ' AS `args`,'
            . ' `loadedCapabilities` AS `capabilities`'
            . " FROM `{$messagesTable}` WHERE `aiConversationId` = :conversationId AND `truncatedAt` IS NULL AND `indexInConversation` >= :initiatorIndex"
            . ' ORDER BY `indexInConversation` LIMIT ' . static::MAX_ROWS_OF_DRAFTED_TURN,
            $ownerTextParameters + ['initiatorIndex' => (int)$initiatorIndex]
        );
    }

    /**
     * The scope every read of a period shares: the conversations of the current environment that are no evaluation
     * run and were active in the period. A scope resolved for a wider window in this process is reused.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return AgentConversationPopulationScope
     * @throws \Doctrine\DBAL\Exception
     */
    protected function findPopulationScopeOfPeriod(AgentControlPanelRange $agentControlPanelRange): AgentConversationPopulationScope
    {
        return $this->getConversationPopulationService()->resolveScopeOfCurrentEnvironment($agentControlPanelRange->from, $agentControlPanelRange->to);
    }

    /**
     * The period condition of a read over message rows (alias of the message table): the stored day of the row, which
     * the per-day index of the table serves. Binds `:fromDay` and `:toDay`.
     *
     * @param string $messageAlias
     * @return string
     */
    protected function buildMessageRangeSql(string $messageAlias): string
    {
        return "`{$messageAlias}`.`virtualCreatedDate` >= :fromDay AND `{$messageAlias}`.`virtualCreatedDate` <= :toDay";
    }

    /**
     * The parameters a read of a period over message rows binds: its two days.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return array<string, mixed>
     */
    protected function buildMessageRangeParameters(AgentControlPanelRange $agentControlPanelRange): array
    {
        return [
            'fromDay' => $agentControlPanelRange->fromDay->format('Y-m-d'),
            'toDay' => $agentControlPanelRange->toDay->format('Y-m-d'),
        ];
    }

    /**
     * The parameters a read of a period over turn events binds: its two moments.
     *
     * @param AgentControlPanelRange $agentControlPanelRange
     * @return array<string, mixed>
     */
    protected function buildRangeParameters(AgentControlPanelRange $agentControlPanelRange): array
    {
        return [
            'from' => $agentControlPanelRange->from->format('Y-m-d H:i:s'),
            'to' => $agentControlPanelRange->to->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * Names a part that could not be read and logs why.
     *
     * @param string $part
     * @param Throwable $readError
     * @return string the part, for the list of the parts that could not be read
     */
    protected function noteUnavailablePart(string $part, Throwable $readError): string
    {
        $this->logDegradedPart($part, $readError);
        return $part;
    }

    /**
     * @param array<string, mixed> $row
     * @return int|null
     */
    protected static function readConversationIdOfRow(array $row): ?int
    {
        return isset($row['conversationId']) ? (int)$row['conversationId'] : null;
    }

    /**
     * @param array<string, mixed> $row
     * @return DateTime|null the moment of the row; null when it has none or it cannot be read
     */
    protected static function readMomentOfRow(array $row): ?DateTime
    {
        $moment = $row['occurredAt'] ?? null;
        if ($moment instanceof DateTime) {
            return $moment;
        }
        if (!is_string($moment) || trim($moment) === '') {
            return null;
        }
        $dateTime = DateTime::fromString(substr($moment, 0, 19));
        return $dateTime instanceof DateTime ? $dateTime : null;
    }

    protected function logDegradedPart(string $part, Throwable $error): void
    {
        DDDService::instance()->getLogger()->warning("AgentQualityService: {$part} could not be read: " . $error->getMessage());
    }

    protected function getConversationPopulationService(): AgentConversationPopulationService
    {
        /** @var AgentConversationPopulationService $agentConversationPopulationService */
        $agentConversationPopulationService = DDDService::instance()->getService(AgentConversationPopulationService::class);
        return $agentConversationPopulationService;
    }

    protected function getEvalSuiteRunsService(): AgentEvalSuiteRunsService
    {
        /** @var AgentEvalSuiteRunsService $agentEvalSuiteRunsService */
        $agentEvalSuiteRunsService = DDDService::instance()->getService(AgentEvalSuiteRunsService::class);
        return $agentEvalSuiteRunsService;
    }

    protected function getEvalSuiteCasesService(): AgentEvalSuiteCasesService
    {
        /** @var AgentEvalSuiteCasesService $agentEvalSuiteCasesService */
        $agentEvalSuiteCasesService = DDDService::instance()->getService(AgentEvalSuiteCasesService::class);
        return $agentEvalSuiteCasesService;
    }
}
