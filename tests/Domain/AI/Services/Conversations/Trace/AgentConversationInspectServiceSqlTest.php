<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationBatch;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationBatches;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectWaitingWindows;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSubAgents;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSubAgent;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationResumeCondition;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectFilters;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectScope;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectSqlStatement;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Domain\Base\Repo\DB\Dialect\MariaDbDialect;
use DDD\Domain\Base\Repo\DB\Dialect\PostgresDialect;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;
use Doctrine\DBAL\ArrayParameterType;
use ReflectionClass;

/**
 * The statements of the inspect list and its metrics (SQL only, no database): which conversations a page selects, that
 * the figures of a page come from ONE aggregate that counts the overhead of a conversation once, that every value is
 * bound, and how the caller's scope narrows the filters.
 */
class AgentConversationInspectServiceSqlTest extends UnitTestCase
{
    public function testThePageSelectsRootConversationsLastActivityFirst(): void
    {
        $statement = $this->inspectService()->buildInspectedConversationsStatement(new AgentInspectFilters(), 51, 100, new MariaDbDialect());
        $conversationsTable = DBAIConversationModel::getTableName();

        self::assertStringContainsString("FROM `{$conversationsTable}` `c` WHERE `c`.`delegatedFromMessageId` IS NULL AND `c`.`supervisedConversationId` IS NULL", $statement->sql);
        self::assertStringEndsWith(' ORDER BY COALESCE(`c`.`lastInboundMessageAt`, `c`.`created`) DESC, `c`.`id` DESC LIMIT 51 OFFSET 100', $statement->sql);
        self::assertStringContainsString('AS `title`', $statement->sql);
        self::assertStringNotContainsString(DBAIConversationMessageModel::getTableName(), $statement->sql, 'the page reads no message row without a filter that needs one');
        self::assertSame([], $statement->parameters);
    }

    public function testTheOrderOfThePageFollowsTheSortOrderAndTheIdBreaksTies(): void
    {
        $filters = new AgentInspectFilters();
        $filters->sortOrder = AgentInspectFilters::SORT_CREATED;
        $createdStatement = $this->inspectService()->buildInspectedConversationsStatement($filters, 51, 0, new MariaDbDialect());
        self::assertStringEndsWith(' ORDER BY `c`.`created` DESC, `c`.`id` DESC LIMIT 51 OFFSET 0', $createdStatement->sql);

        $filters->sortOrder = AgentInspectFilters::SORT_COST;
        $costStatement = $this->inspectService()->buildInspectedConversationsStatement($filters, 51, 0, new MariaDbDialect());
        self::assertMatchesRegularExpression('/ ORDER BY \(SELECT COALESCE\(SUM\(.+\), 0\) FROM `' . preg_quote(DBAIConversationMessageModel::getTableName(), '/') . '` `cm`.+\) DESC, `c`.`id` DESC LIMIT 51 OFFSET 0$/', $costStatement->sql);
        self::assertStringContainsString('`ct`.`rootConversationId` = `c`.`id`', $costStatement->sql, 'the cost is the tree\'s');
    }

    public function testASegmentCountCountsTheSegmentUnderTheOtherFiltersAndIgnoresTheOrder(): void
    {
        $filters = new AgentInspectFilters();
        $filters->purposeName = 'support';
        $filters->segment = AgentInspectFilters::SEGMENT_SCHEDULED;
        $filters->sortOrder = AgentInspectFilters::SORT_COST;
        $conversationsTable = DBAIConversationModel::getTableName();

        $runningStatement = $this->inspectService()->buildSegmentCountStatement($filters, AgentInspectFilters::SEGMENT_RUNNING, new MariaDbDialect());
        self::assertStringStartsWith("SELECT COUNT(*) FROM `{$conversationsTable}` `c` WHERE `c`.`delegatedFromMessageId` IS NULL", $runningStatement->sql);
        self::assertStringContainsString('`c`.`purposeName` = :purposeName_', $runningStatement->sql);
        self::assertStringContainsString('`c`.`runState` IN (:liveRunStates_', $runningStatement->sql);
        self::assertStringNotContainsString('initiatorSchedule', $runningStatement->sql, 'the filters\' own segment is replaced');
        self::assertStringNotContainsString('ORDER BY', $runningStatement->sql);
        self::assertSame(AgentInspectFilters::SEGMENT_SCHEDULED, $filters->segment, 'the filters are not changed');

        $subAgentsStatement = $this->inspectService()->buildSegmentCountStatement($filters, AgentInspectFilters::SEGMENT_SUB_AGENTS, new MariaDbDialect());
        self::assertStringContainsString('`c`.`delegatedFromMessageId` IS NOT NULL', $subAgentsStatement->sql);
    }

    public function testEveryFilterBecomesABoundCondition(): void
    {
        $filters = new AgentInspectFilters();
        $filters->activeFrom = DateTime::fromTimestamp(1_800_000_000);
        $filters->activeUntil = DateTime::fromTimestamp(1_800_086_400);
        $filters->accountIds = [5, 6];
        $filters->agentSpaceIds = [11];
        $filters->includesAccountLevelConversations = false;
        $filters->purposeName = 'support';
        $filters->runStates = ['IDLE', 'FAILED'];
        $filters->origin = 'SCHEDULE';
        $filters->modelName = 'model-a';
        $filters->toolName = 'searchServiceAreas';
        $filters->loadedSkillName = 'Reports.Month_ly';
        $filters->minimumCostInUSD = 0.5;
        $filters->searchTerm = "50% off'; DROP";
        $filters->segment = AgentInspectFilters::SEGMENT_WITH_PROBLEMS;

        $statement = $this->inspectService()->buildInspectedConversationsStatement($filters, 10, 0, new MariaDbDialect());
        $messagesTable = DBAIConversationMessageModel::getTableName();

        self::assertStringContainsString('COALESCE(`c`.`lastInboundMessageAt`, `c`.`created`) >= :activeFrom_', $statement->sql);
        self::assertStringContainsString('COALESCE(`c`.`lastInboundMessageAt`, `c`.`created`) < :activeUntil_', $statement->sql);
        self::assertStringContainsString('`c`.`accountId` IN (:accountIds_', $statement->sql);
        self::assertMatchesRegularExpression('/\(`c`\.`agentSpaceId` IN \(:agentSpaceIds_\d+\)\)/', $statement->sql, 'no account-level conversations when the scope leaves them out');
        self::assertStringContainsString('`c`.`purposeName` = :purposeName_', $statement->sql);
        self::assertStringContainsString('`c`.`runState` IN (:runStates_', $statement->sql);
        self::assertStringContainsString('`c`.`initiatorType` = :initiatorType_', $statement->sql);
        self::assertStringContainsString("FROM `{$messagesTable}` `fm` WHERE `fm`.`aiConversationId` = `c`.`id` AND `fm`.`aiModelName` = :modelName_", $statement->sql);
        self::assertStringContainsString('`ft`.`virtualToolName` = :toolName_', $statement->sql);
        self::assertStringContainsString('`fs`.`loadedCapabilities` LIKE :loadedSkillName_', $statement->sql);
        self::assertStringContainsString('>= :minimumCostInUSD_', $statement->sql);
        self::assertSame(3, substr_count($statement->sql, ' LIKE :searchTerm_'), 'the title, the text and the outcome of the summary');
        self::assertStringContainsString('`c`.`runState` = :runFailed_', $statement->sql);
        self::assertStringNotContainsString('DROP', $statement->sql, 'no value is written into the statement');
        self::assertStringNotContainsString('model-a', $statement->sql);
        self::assertContains('%"Reports.Month\\_ly"%', $statement->parameters, 'the skill name is searched as a quoted string, its wildcards escaped');
        self::assertContains("%50\\% off'; drop%", $statement->parameters);
        self::assertContains([5, 6], $statement->parameters);
        self::assertContains(ArrayParameterType::INTEGER, $statement->parameterTypes);
        self::assertSame(count($statement->parameters), preg_match_all('/:[A-Za-z]+_\d+/', $statement->sql), 'each bound value has a placeholder of its own');
    }

    public function testSegmentsNarrowAndTheSubAgentSegmentListsDelegatedConversations(): void
    {
        $filters = new AgentInspectFilters();
        $filters->segment = AgentInspectFilters::SEGMENT_SUB_AGENTS;
        $subAgents = $this->inspectService()->buildInspectedConversationsStatement($filters, 10, 0, new MariaDbDialect());
        self::assertStringContainsString('WHERE `c`.`delegatedFromMessageId` IS NOT NULL AND NOT (' . DBAIConversations::buildIsContentPrivatePredicate('c') . ') AND EXISTS (SELECT 1 FROM', $subAgents->sql);
        $filters->includesEvalRuns = true;
        $subAgentsOfEveryRun = $this->inspectService()->buildInspectedConversationsStatement($filters, 10, 0, new MariaDbDialect());
        self::assertStringContainsString('WHERE `c`.`delegatedFromMessageId` IS NOT NULL AND NOT (' . DBAIConversations::buildIsContentPrivatePredicate('c') . ') ORDER BY', $subAgentsOfEveryRun->sql);
        $filters->includesEvalRuns = false;

        $filters->segment = AgentInspectFilters::SEGMENT_RUNNING;
        $running = $this->inspectService()->buildInspectedConversationsStatement($filters, 10, 0, new MariaDbDialect());
        self::assertStringContainsString('`c`.`delegatedFromMessageId` IS NULL', $running->sql, 'sub-agent conversations are hidden unless chosen');
        self::assertStringContainsString('`c`.`runState` IN (:liveRunStates_', $running->sql);

        $filters->segment = AgentInspectFilters::SEGMENT_AWAITING_OWNER;
        foreach ([new MariaDbDialect(), new PostgresDialect()] as $sqlDialect) {
            $awaitingOwner = $this->inspectService()->buildInspectedConversationsStatement($filters, 10, 0, $sqlDialect);
            self::assertStringContainsString('`c`.`runState` = :runIdle_', $awaitingOwner->sql);
            self::assertStringContainsString('`hm`.`created` >= COALESCE(`c`.`lastInboundMessageAt`, `c`.`created`)', $awaitingOwner->sql);
            self::assertStringContainsString('wasHeldForOwnerConsent', $awaitingOwner->sql);
        }

        $filters->segment = AgentInspectFilters::SEGMENT_SCHEDULED;
        $scheduled = $this->inspectService()->buildInspectedConversationsStatement($filters, 10, 0, new MariaDbDialect());
        self::assertStringContainsString('OR `c`.`scheduleId` IS NOT NULL)', $scheduled->sql);
    }

    public function testTheListLeavesOutEvalRunsAndOtherEnvironmentsUnlessAsked(): void
    {
        $conversationsTable = DBAIConversationModel::getTableName();
        foreach ([new MariaDbDialect(), new PostgresDialect()] as $sqlDialect) {
            // the default: evaluation runs are left out, read on the listed (root) conversation itself
            $byDefault = $this->inspectService()->buildInspectedConversationsStatement(new AgentInspectFilters(), 10, 0, $sqlDialect);
            self::assertStringContainsString('evalRun', $byDefault->sql);
            self::assertStringNotContainsString('populationRoot', $byDefault->sql, 'a root carries its own marks');
            self::assertStringNotContainsString(':environment', $byDefault->sql, 'no environment on the filters: every environment');

            // the explicit filter of the list: evaluation runs included
            $withEvalRuns = new AgentInspectFilters();
            $withEvalRuns->includesEvalRuns = true;
            $everyRun = $this->inspectService()->buildInspectedConversationsStatement($withEvalRuns, 10, 0, $sqlDialect);
            self::assertStringNotContainsString('evalRun', $everyRun->sql);
            self::assertSame([], $everyRun->parameters);

            // the environment of the process, as the admin routes set it
            $ofAnEnvironment = new AgentInspectFilters();
            $ofAnEnvironment->environment = 'staging';
            $ofTheEnvironment = $this->inspectService()->buildInspectedConversationsStatement($ofAnEnvironment, 10, 0, $sqlDialect);
            self::assertStringContainsString(':environment', $ofTheEnvironment->sql);
            self::assertStringContainsString('((`c`.`evalRun` = ', $ofTheEnvironment->sql, 'both marks are read from their indexed columns first');
            self::assertSame('staging', $ofTheEnvironment->parameters['environment'] ?? null);
            self::assertStringNotContainsString('staging', $ofTheEnvironment->sql, 'the environment is bound');

            // a sub-agent conversation carries no marks of its own: they are read on its root
            $ofAnEnvironment->segment = AgentInspectFilters::SEGMENT_SUB_AGENTS;
            $subAgentsOfTheEnvironment = $this->inspectService()->buildInspectedConversationsStatement($ofAnEnvironment, 10, 0, $sqlDialect);
            self::assertStringContainsString(
                "EXISTS (SELECT 1 FROM `{$conversationsTable}` `populationRoot` WHERE `populationRoot`.`id` = COALESCE(`c`.`rootConversationId`, `c`.`id`) AND ((`populationRoot`.`evalRun` = ",
                $subAgentsOfTheEnvironment->sql
            );
        }
    }

    public function testThePageFiguresComeFromOneAggregateThatSumsTheRowsPerConversationFirst(): void
    {
        $statement = $this->inspectService()->buildInspectedConversationsAggregateStatement([3, 4, 4], false, new MariaDbDialect());
        $conversationsTable = DBAIConversationModel::getTableName();
        $messagesTable = DBAIConversationMessageModel::getTableName();

        self::assertStringStartsWith('SELECT COALESCE(`c`.`rootConversationId`, `c`.`supervisedConversationId`, `c`.`id`) AS `listedConversationId`,', $statement->sql);
        self::assertStringContainsString("LEFT JOIN (SELECT `m`.`aiConversationId`,", $statement->sql);
        self::assertStringContainsString("FROM `{$messagesTable}` `m` WHERE `m`.`truncatedAt` IS NULL AND `m`.`aiConversationId` IN (SELECT `tc`.`id` FROM `{$conversationsTable}` `tc` WHERE ", $statement->sql);
        self::assertStringContainsString('GROUP BY `m`.`aiConversationId`) `t` ON `t`.`aiConversationId` = `c`.`id`', $statement->sql);
        self::assertStringContainsString('COALESCE(SUM(`c`.`overheadCostsInUSD`), 0) AS `overheadCostsInUSD`', $statement->sql, 'the overhead is summed over conversation rows, never over message rows');
        self::assertStringEndsWith(' GROUP BY COALESCE(`c`.`rootConversationId`, `c`.`supervisedConversationId`, `c`.`id`)', $statement->sql);
        foreach (['messageCostInUSD', 'inputTokens', 'outputTokens', 'cachedInputTokens', 'turnCount', 'messageCount', 'failedRowCount', 'lastMessageAt', 'modelNames', 'subAgentCount'] as $column) {
            self::assertStringContainsString("AS `{$column}`", $statement->sql);
        }
        self::assertMatchesRegularExpression(
            '/`c`\.`id` IN \(:conversationIds_\d+\) OR `c`\.`rootConversationId` IN \(:conversationIds_\d+\) OR `c`\.`supervisedConversationId` IN \(:conversationIds_\d+\)/',
            $statement->sql,
            'the tree: the conversation, its sub-agents, its supervisor conversation'
        );
        self::assertSame(1, substr_count($statement->sql, "FROM `{$messagesTable}`"), 'one pass over the message rows');
        self::assertContains([3, 4], $statement->parameters);
        self::assertSame(count($statement->parameters), preg_match_all('/:[A-Za-z]+_\d+/', $statement->sql));

        $subAgentStatement = $this->inspectService()->buildInspectedConversationsAggregateStatement([9], true, new PostgresDialect());
        self::assertStringStartsWith('SELECT `c`.`id` AS `listedConversationId`,', $subAgentStatement->sql);
        self::assertStringEndsWith(' WHERE `c`.`id` IN (:conversationIds_' . (count($subAgentStatement->parameters) - 1) . ') GROUP BY `c`.`id`', $subAgentStatement->sql);
        self::assertStringNotContainsString('`c`.`rootConversationId` IN', $subAgentStatement->sql, 'a sub-agent conversation is told by its own rows');
    }

    public function testTheMetricsReadTheTreesOfTheSelectedConversationsAndTheAnsweredTurnEnds(): void
    {
        $filters = new AgentInspectFilters();
        $filters->activeFrom = DateTime::fromTimestamp(1_800_000_000);
        $filters->activeUntil = DateTime::fromTimestamp(1_800_086_400);
        $conversationsTable = DBAIConversationModel::getTableName();
        $sqlDialect = new MariaDbDialect();

        $conversations = $this->inspectService()->buildMetricsConversationsStatement($filters, $sqlDialect);
        self::assertStringStartsWith('SELECT COUNT(*) AS `conversationCount`,', $conversations->sql);
        self::assertStringContainsString('AS `conversationWithErrorsCount`', $conversations->sql);

        $overhead = $this->inspectService()->buildMetricsOverheadStatement($filters, $sqlDialect);
        self::assertStringContainsString(
            "FROM `{$conversationsTable}` `tc` JOIN `{$conversationsTable}` `c` ON `c`.`id` = COALESCE(`tc`.`rootConversationId`, `tc`.`supervisedConversationId`, `tc`.`id`) WHERE ",
            $overhead->sql
        );
        self::assertStringNotContainsString(DBAIConversationMessageModel::getTableName(), $overhead->sql, 'the overhead is read apart from the message rows');

        $messages = $this->inspectService()->buildMetricsMessagesStatement($filters, $sqlDialect);
        self::assertStringContainsString('JOIN `' . DBAIConversationMessageModel::getTableName() . '` `m` ON `m`.`aiConversationId` = `tc`.`id` AND `m`.`truncatedAt` IS NULL', $messages->sql);
        self::assertStringContainsString('AS `cachedInputTokens`', $messages->sql);

        $answerTimes = $this->inspectService()->buildAnswerTimesStatement($filters, $sqlDialect, '`e`.`elapsedMs`', ' ORDER BY `e`.`elapsedMs` ASC, `e`.`id` ASC LIMIT 1 OFFSET 4');
        self::assertStringStartsWith('SELECT `e`.`elapsedMs` FROM `' . DBAIConversationTurnEventModel::getTableName() . '` `e` JOIN', $answerTimes->sql);
        self::assertStringContainsString('`e`.`kind` = :kindTurnEnd_', $answerTimes->sql);
        self::assertStringContainsString('`e`.`created` >= :eventsFrom_', $answerTimes->sql);
        self::assertStringEndsWith('LIMIT 1 OFFSET 4', $answerTimes->sql);
        self::assertContains('answered', $answerTimes->parameters);
    }

    public function testThePeriodBeforeHasTheSameLengthAndAnOpenPeriodHasNone(): void
    {
        $filters = new AgentInspectFilters();
        self::assertNull($filters->buildFiltersOfPreviousPeriod());
        $filters->activeFrom = DateTime::fromTimestamp(1_800_000_000);
        $filters->activeUntil = DateTime::fromTimestamp(1_800_086_400);
        $filters->purposeName = 'support';

        $previousFilters = $filters->buildFiltersOfPreviousPeriod();

        self::assertSame(1_800_000_000 - 86_400, $previousFilters->activeFrom->getTimestamp());
        self::assertSame(1_800_000_000, $previousFilters->activeUntil->getTimestamp());
        self::assertSame('support', $previousFilters->purposeName);
        self::assertSame(1_800_000_000, $filters->activeFrom->getTimestamp(), 'the filters of the period are untouched');
    }

    public function testTheScopeOfTheCallerNarrowsTheFiltersAndNeverWidensThem(): void
    {
        $scope = new AgentInspectScope();
        $scope->agentSpaceIds = [11, 12];
        $scope->includesAccountLevelConversations = false;
        $filters = new AgentInspectFilters();
        $filters->agentSpaceIds = [12, 99];

        $scope->applyToFilters($filters);

        self::assertSame([12], $filters->agentSpaceIds);
        self::assertFalse($filters->includesAccountLevelConversations);
        self::assertTrue($scope->containsConversationOf(5, 11));
        self::assertFalse($scope->containsConversationOf(5, 99));
        self::assertFalse($scope->containsConversationOf(5, null));
        self::assertTrue(AgentInspectScope::unrestricted()->containsConversationOf(5, null));

        $emptyScope = new AgentInspectScope();
        $emptyScope->agentSpaceIds = [];
        $emptyScope->includesAccountLevelConversations = false;
        $unfiltered = new AgentInspectFilters();
        $emptyScope->applyToFilters($unfiltered);
        $statement = $this->inspectService()->buildInspectedConversationsStatement($unfiltered, 10, 0, new MariaDbDialect());
        self::assertStringContainsString(' AND 1 = 0 ', $statement->sql, 'a scope without a space answers no conversation');
    }

    public function testWaitingWindowsMergeOverlappingBatchesAndLeaveBackgroundOnesOut(): void
    {
        $windows = $this->buildWaitingWindowsOf([
            $this->buildBatch(1, AIConversationDelegationResumeCondition::ALL, 1_800_000_000, 1_800_000_100),
            $this->buildBatch(2, AIConversationDelegationResumeCondition::ANY, 1_800_000_050, 1_800_000_200),
            $this->buildBatch(3, AIConversationDelegationResumeCondition::BACKGROUND, 1_800_000_210, 1_800_000_900),
            $this->buildBatch(4, AIConversationDelegationResumeCondition::ALL, 1_800_000_500, null),
        ]);

        self::assertCount(2, $windows);
        self::assertSame([1, 2], $windows[0]->delegationBatchIds);
        self::assertSame(1_800_000_000, $windows[0]->startedAt->getTimestamp());
        self::assertSame(1_800_000_200, $windows[0]->endedAt->getTimestamp());
        self::assertSame([4], $windows[1]->delegationBatchIds);
        self::assertNull($windows[1]->endedAt, 'an unsettled batch leaves the window open');
    }

    protected function buildBatch(int $id, string $wakeCondition, int $createdTimestamp, ?int $settledTimestamp): AIConversationDelegationBatch
    {
        $delegationBatch = new AIConversationDelegationBatch();
        $delegationBatch->id = $id;
        $delegationBatch->delegateWakeCondition = $wakeCondition;
        $delegationBatch->changeHistory = new ChangeHistory();
        $delegationBatch->changeHistory->createdTime = DateTime::fromTimestamp($createdTimestamp);
        $delegationBatch->settledAt = $settledTimestamp !== null ? DateTime::fromTimestamp($settledTimestamp) : null;
        return $delegationBatch;
    }

    protected function inspectService(): AgentConversationInspectService
    {
        return (new ReflectionClass(AgentConversationInspectService::class))->newInstanceWithoutConstructor();
    }

    /**
     * The waiting windows of batches and sub-agents given as lists.
     *
     * @param AIConversationDelegationBatch[] $delegationBatches
     * @param AgentTraceSubAgent[] $subAgents
     * @return AgentInspectWaitingWindows
     */
    protected function buildWaitingWindowsOf(array $delegationBatches, array $subAgents = []): AgentInspectWaitingWindows
    {
        $delegationBatchSet = new AIConversationDelegationBatches();
        $delegationBatchSet->add(...$delegationBatches);
        $subAgentSet = new AgentTraceSubAgents();
        $subAgentSet->add(...$subAgents);
        return $this->inspectService()->buildWaitingWindows($delegationBatchSet, $subAgentSet);
    }
}
