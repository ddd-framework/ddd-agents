<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetMeter;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentBudgetMeters;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulationScope;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentConversationPopulationService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The one population of the admin figures ({@see AgentConversationPopulation}) and its resolved scope
 * ({@see AgentConversationPopulationScope}), SQL only: which conversations are left out by default, that the marks are
 * read on the root of a tree, how a statement is kept to the members, and what the budget meters carry of their
 * period and their accounts.
 */
class AgentConversationPopulationTest extends IntegrationTestCase
{
    public function testTheDefaultPopulationIsTheEnvironmentOfTheProcessWithoutEvalRuns(): void
    {
        $population = AgentConversationPopulation::ofCurrentEnvironment();

        self::assertSame(AIConversationsService::currentEnvironment(), $population->environment);
        self::assertFalse($population->includesEvalRuns);
        self::assertTrue($population->isRestricted());
        self::assertSame(['environment' => AIConversationsService::currentEnvironment()], $population->getSqlParameters());
    }

    public function testTheConditionReadsBothMarksFromTheirColumnsThenFromTheJsonOfALegacyRow(): void
    {
        $conditionSql = AgentConversationPopulation::of('staging')->buildConversationConditionSql('root');

        self::assertStringStartsWith('((`root`.`evalRun` = ', $conditionSql, 'the eval mark is the leading indexed column');
        self::assertStringContainsString('`root`.`runSettings`', $conditionSql, 'the JSON eval mark of a row written before the column');
        self::assertStringContainsString('COALESCE(`root`.`environment`, ', $conditionSql, 'the environment column first, its JSON stamp as fallback');
        self::assertStringContainsString('`root`.`agentWorkingState`', $conditionSql);
        self::assertStringContainsString(':environment', $conditionSql);
        self::assertStringNotContainsString('staging', $conditionSql, 'the environment is bound, never written');
    }

    public function testAPopulationLeavesOutOnlyWhatItNames(): void
    {
        $everyEnvironmentWithoutEvalRuns = AgentConversationPopulation::of(null);
        self::assertStringContainsString('evalRun', $everyEnvironmentWithoutEvalRuns->buildConversationConditionSql('c'));
        self::assertStringNotContainsString(':environment', $everyEnvironmentWithoutEvalRuns->buildConversationConditionSql('c'));
        self::assertSame([], $everyEnvironmentWithoutEvalRuns->getSqlParameters());

        $oneEnvironmentWithEvalRuns = AgentConversationPopulation::of(' staging ', true);
        self::assertSame('staging', $oneEnvironmentWithEvalRuns->environment);
        self::assertStringNotContainsString('evalRun', $oneEnvironmentWithEvalRuns->buildConversationConditionSql('c'));
        self::assertStringContainsString(':environment', $oneEnvironmentWithEvalRuns->buildConversationConditionSql('c'));

        $everyConversation = AgentConversationPopulation::everyConversation();
        self::assertFalse($everyConversation->isRestricted());
        self::assertSame('1 = 1', $everyConversation->buildConversationConditionSql('c'));
        self::assertNull(AgentConversationPopulation::of('  ')->environment, 'an empty name is no environment');
    }

    public function testTwoPopulationsShareACacheKeyPartOnlyWhenTheyCountTheSameConversations(): void
    {
        $cacheKeyParts = [
            AgentConversationPopulation::of('prod')->buildCacheKeyPart(),
            AgentConversationPopulation::of('prod', true)->buildCacheKeyPart(),
            AgentConversationPopulation::of('staging')->buildCacheKeyPart(),
            AgentConversationPopulation::of(null)->buildCacheKeyPart(),
            AgentConversationPopulation::everyConversation()->buildCacheKeyPart(),
        ];

        self::assertCount(5, array_unique($cacheKeyParts));
        self::assertSame(AgentConversationPopulation::of('prod')->buildCacheKeyPart(), AgentConversationPopulation::of(' prod ')->buildCacheKeyPart());
    }

    public function testAResolvedScopeKeepsAStatementToItsMembersWithoutBinding(): void
    {
        $scope = AgentConversationPopulationScope::ofConversationIds(
            AgentConversationPopulation::of('prod'),
            new DateTime('2026-11-01 00:00:00'),
            new DateTime('2026-11-28 23:59:59'),
            [12, '7', 12, 31]
        );

        self::assertSame(
            '`message`.`aiConversationId` IN (12,7,31) AND ' . AIConversationContentCodecService::buildConversationIsNotContentPrivateSqlPredicate('`message`.`aiConversationId`'),
            $scope->buildMembershipConditionSql('`message`.`aiConversationId`'),
            'integers only, each once; a private conversation is never a member'
        );
        self::assertSame([], $scope->getSqlParameters());
        self::assertFalse($scope->isUnrestricted());
        self::assertFalse($scope->isEmpty());
    }

    public function testAScopeWithoutAMemberAnswersNothingAndAnUnrestrictedOneEverything(): void
    {
        $emptyScope = AgentConversationPopulationScope::ofConversationIds(AgentConversationPopulation::of('prod'), new DateTime('2026-11-01'), new DateTime('2026-11-02'), []);
        self::assertTrue($emptyScope->isEmpty());
        self::assertSame('1 = 0', $emptyScope->buildMembershipConditionSql('`c`.`id`'), 'no member is never "every conversation"');

        $unrestrictedScope = AgentConversationPopulationScope::unrestricted();
        self::assertTrue($unrestrictedScope->isUnrestricted());
        self::assertFalse($unrestrictedScope->isEmpty());
        self::assertSame(AIConversationContentCodecService::buildConversationIsNotContentPrivateSqlPredicate('`c`.`id`'), $unrestrictedScope->buildMembershipConditionSql('`c`.`id`'), 'every conversation but a private one');
        self::assertTrue($unrestrictedScope->coversPeriod(new DateTime('1999-01-01'), new DateTime('2099-01-01')));
    }

    public function testAScopeAnswersOnlyPeriodsInsideItsWindow(): void
    {
        $scope = AgentConversationPopulationScope::ofConversationIds(
            AgentConversationPopulation::of('prod'),
            new DateTime('2026-11-01 00:00:00'),
            new DateTime('2026-11-28 23:59:59'),
            [1]
        );

        self::assertTrue($scope->coversPeriod(new DateTime('2026-11-01 00:00:00'), new DateTime('2026-11-28 23:59:59')));
        self::assertTrue($scope->coversPeriod(new DateTime('2026-11-22 00:00:00'), new DateTime('2026-11-28 23:59:59')));
        self::assertFalse($scope->coversPeriod(new DateTime('2026-10-31 23:59:59'), new DateTime('2026-11-28 23:59:59')), 'a period that starts before the window may hold conversations the scope never saw');
        self::assertFalse($scope->coversPeriod(new DateTime('2026-11-22 00:00:00'), new DateTime('2026-11-29 00:00:00')));
    }

    public function testAWindowWithTooManyMembersIsSelectedInsideTheStatement(): void
    {
        $population = AgentConversationPopulation::of('prod');
        $windowFrom = new DateTime('2026-11-01 00:00:00');
        $windowTo = new DateTime('2026-11-28 23:59:59');
        $memberIdsSql = AgentConversationPopulationService::buildMemberConversationIdsSql($population, 'scope');
        $scope = AgentConversationPopulationScope::ofMemberConversationIdsSql(
            $population,
            $windowFrom,
            $windowTo,
            $memberIdsSql,
            AgentConversationPopulationService::buildMemberConversationIdsSqlParameters($population, $windowFrom, $windowTo, 'scope')
        );

        self::assertSame("`c`.`id` IN ({$memberIdsSql}) AND " . AIConversationContentCodecService::buildConversationIsNotContentPrivateSqlPredicate('`c`.`id`'), $scope->buildMembershipConditionSql('`c`.`id`'));
        self::assertSame(
            ['scopeFrom' => '2026-11-01 00:00:00', 'scopeTo' => '2026-11-28 23:59:59', 'scopeFromDay' => '2026-11-01', 'scopeToDay' => '2026-11-28', 'environment' => 'prod'],
            $scope->getSqlParameters()
        );
    }

    public function testTheMembersAreEveryConversationActiveInTheWindowWhoseRootBelongsToThePopulation(): void
    {
        $memberIdsSql = AgentConversationPopulationService::buildMemberConversationIdsSql(AgentConversationPopulation::of('prod'));
        $conversationsTable = DBAIConversationModel::getTableName();

        self::assertStringContainsString(
            "JOIN `{$conversationsTable}` `populationRoot` ON `populationRoot`.`id` = COALESCE(`populationMember`.`rootConversationId`, `populationMember`.`supervisedConversationId`, `populationMember`.`id`)",
            $memberIdsSql,
            'a sub-agent and a supervisor conversation belong to the population exactly when their root does'
        );
        self::assertStringContainsString('FROM `' . DBAIConversationMessageModel::getTableName() . '` `populationMessage` WHERE `populationMessage`.`virtualCreatedDate` >= :populationFromDay', $memberIdsSql, 'a message row in the window');
        self::assertStringContainsString("FROM `{$conversationsTable}` `populationStarted` WHERE `populationStarted`.`created` >= :populationFrom ", $memberIdsSql, 'a start in the window');
        self::assertStringContainsString('FROM `' . DBAIConversationTurnEventModel::getTableName() . '` `populationTurnEvent` WHERE `populationTurnEvent`.`created` >= :populationFrom ', $memberIdsSql, 'a turn event in the window');
        self::assertSame(2, substr_count($memberIdsSql, ' UNION ALL '));
        self::assertStringEndsWith(
            AgentConversationPopulation::of('prod')->buildConversationConditionSql('populationRoot') . ' AND NOT (' . DBAIConversations::buildIsContentPrivatePredicate('populationRoot') . ')',
            $memberIdsSql,
            'the marks are read on the root only, the private mark too'
        );
        self::assertStringNotContainsString('`populationMember`.`agentWorkingState`', $memberIdsSql);
        self::assertStringNotContainsString('`populationMember`.`runSettings`', $memberIdsSql);
    }

    public function testTheBudgetMetersCarryTheirPeriodAndTheNamesOfTheirAccounts(): void
    {
        $budgetMeters = new AgentBudgetMeters();
        $budgetMeters->periodFrom = new DateTime('2026-11-01 00:00:00');
        $budgetMeters->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_TOTAL, 12.5));
        $budgetMeters->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_ACCOUNT, 4.0, null, 7));
        $budgetMeters->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_ACCOUNT, 2.0, null, 8, 'Named by the application'));
        $budgetMeters->addMeter(AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_ACCOUNT, 1.0, null, 9));
        $meterWithItsOwnPeriod = AgentBudgetMeter::forKind(AgentBudgetMeter::KIND_SCHEDULED_RUNS, 1.0);
        $meterWithItsOwnPeriod->periodFrom = new DateTime('2026-11-15 00:00:00');
        $budgetMeters->addMeter($meterWithItsOwnPeriod);

        self::assertSame([7, 8, 9], $budgetMeters->getAccountIdsOfMeters());
        $budgetMeters->applyPeriodAndAccountLabelsToMeters([7 => ' Ada Example ', 8 => 'Another name', 9 => '  ']);

        [$totalMeter, $accountMeter, $namedAccountMeter, $unnamedAccountMeter, $scheduledRunsMeter] = $budgetMeters->getElements();
        self::assertSame('2026-11-01 00:00:00', $totalMeter->periodFrom?->format('Y-m-d H:i:s'));
        self::assertNull($totalMeter->periodTo, 'a period that runs up to now has no end');
        self::assertNull($totalMeter->label, 'only an account meter is named');
        self::assertSame('Ada Example', $accountMeter->label);
        self::assertSame('Named by the application', $namedAccountMeter->label, 'a label the meter already carries stays');
        self::assertNull($unnamedAccountMeter->label, 'no hook answer: the screen shows the id');
        self::assertSame('2026-11-15 00:00:00', $scheduledRunsMeter->periodFrom?->format('Y-m-d H:i:s'), 'a period the meter already carries stays');
    }

    public function testTheSpendOfTheApplicationIsTheWholeSpendWhenItSaysSo(): void
    {
        $metersOfTheApplication = new AgentBudgetMeters();
        self::assertFalse($metersOfTheApplication->isSpendOfTheApplication, 'by default the package sums its message rows');
        self::assertSame(AgentBudgetMeters::SPEND_SOURCE_MESSAGE_ROWS, $metersOfTheApplication->spendSource);
    }
}
