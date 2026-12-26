<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Quality;

use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulationScope;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Services\Conversations\Quality\AgentQualityService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The one read of turns behind the error rate of the quality view and of the control panel
 * ({@see AgentQualityService::findTurnCountsByOutcomeOfPeriod()}), SQL only: a turn is counted once, by its newest
 * terminal record, and only for the conversations of the population.
 */
class AgentQualityTurnPopulationSqlTest extends IntegrationTestCase
{
    public function testATurnIsCountedByItsNewestTerminalRecordOfThePopulation(): void
    {
        $turnReadSql = (new QualityServiceExposingTheTurnReadSqlDouble())->readNewestTurnEndFromAndWhereSql($this->buildScope(false, [4, 9]));
        $eventsTable = DBAIConversationTurnEventModel::getTableName();

        self::assertStringStartsWith(" FROM `{$eventsTable}` `e` WHERE `e`.`kind` = :turnEndKind AND `e`.`created` >= :from AND `e`.`created` <= :to", $turnReadSql);
        self::assertStringContainsString(
            "NOT EXISTS (SELECT 1 FROM `{$eventsTable}` `newer` WHERE `newer`.`aiConversationId` = `e`.`aiConversationId` AND `newer`.`kind` = :turnEndKind"
            . ' AND `newer`.`initiatorMessageIndex` = `e`.`initiatorMessageIndex` AND `newer`.`id` > `e`.`id`)',
            $turnReadSql,
            'an attempt that failed before a later one answered is no turn of its own'
        );
        self::assertStringContainsString('COALESCE(`e`.`evalRun`, FALSE) = FALSE', $turnReadSql, 'the events of evaluation runs are left out');
        self::assertStringEndsWith(
            ' AND `e`.`aiConversationId` IN (4,9) AND ' . AIConversationContentCodecService::buildConversationIsNotContentPrivateSqlPredicate('`e`.`aiConversationId`'),
            $turnReadSql,
            'only the conversations of the population, never a private one'
        );
    }

    public function testAPopulationWithEvalRunsKeepsTheirEventsAndAnEmptyOneCountsNothing(): void
    {
        $qualityService = new QualityServiceExposingTheTurnReadSqlDouble();

        self::assertStringNotContainsString('evalRun', $qualityService->readNewestTurnEndFromAndWhereSql($this->buildScope(true, [4])));
        self::assertStringEndsWith(' AND 1 = 0', $qualityService->readNewestTurnEndFromAndWhereSql($this->buildScope(false, [])));
    }

    /** @param int[] $conversationIds */
    protected function buildScope(bool $includesEvalRuns, array $conversationIds): AgentConversationPopulationScope
    {
        return AgentConversationPopulationScope::ofConversationIds(
            AgentConversationPopulation::of('prod', $includesEvalRuns),
            new DateTime('2026-11-01 00:00:00'),
            new DateTime('2026-11-28 23:59:59'),
            $conversationIds
        );
    }
}
