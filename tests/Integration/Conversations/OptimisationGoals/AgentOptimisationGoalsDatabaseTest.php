<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\OptimisationGoals;

use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoals;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentOptimisationGoalsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The goals are written alone into the stored run settings (one atomic JSON update), and a turn that loaded the
 * conversation before the change and then writes its whole run settings keeps them — on both engines.
 */
class AgentOptimisationGoalsDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 700;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testAGoalsChangeDuringARunningTurnSurvivesTheTurnStart(): void
    {
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::CONVERSATION_ID, 'runSettings' => '{"maxStepsPerTurn":20}']);
        // the turn's copy, loaded before the change
        $turnCopy = $this->conversationCopy(['maxStepsPerTurn' => 20]);

        // the owner changes the goals while the turn runs
        $ownerCopy = $this->conversationCopy(['maxStepsPerTurn' => 20]);
        /** @var AgentOptimisationGoalsService $agentOptimisationGoalsService */
        $agentOptimisationGoalsService = DDDService::instance()->getService(AgentOptimisationGoalsService::class);
        $agentOptimisationGoalsService->applyGoalsToConversation($ownerCopy, AgentOptimisationGoals::fromList(['COST', 'SPEED']), 42);
        $storedAfterGoals = $this->storedRunSettings();
        self::assertSame(['COST', 'SPEED'], $storedAfterGoals['optimisationGoals']);
        self::assertSame(42, $storedAfterGoals['optimisationGoalsSetByAccountId']);
        self::assertSame(20, $storedAfterGoals['maxStepsPerTurn'], 'only the goal keys were written');

        // the turn start writes its older copy whole, with a change of its own
        $turnCopy->runSettings->maxStepsPerTurn = 30;
        $turnCopy->updatePartialIgnoringRights('runSettings');

        $storedAfterTurnStart = $this->storedRunSettings();
        self::assertSame(['COST', 'SPEED'], $storedAfterTurnStart['optimisationGoals'], 'the goals survive the turn start');
        self::assertSame(42, $storedAfterTurnStart['optimisationGoalsSetByAccountId']);
        self::assertSame(30, $storedAfterTurnStart['maxStepsPerTurn'], 'the turn\'s own change is written');
        self::assertSame(['COST', 'SPEED'], $turnCopy->runSettings->optimisationGoals, 'the turn\'s copy now holds them too');
    }

    /** @param array<string, mixed> $runSettingsFields */
    protected function conversationCopy(array $runSettingsFields): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = self::CONVERSATION_ID;
        $runSettings = RunSettings::newInstance();
        foreach ($runSettingsFields as $fieldName => $fieldValue) {
            $runSettings->$fieldName = $fieldValue;
        }
        $conversation->runSettings = $runSettings;
        return $conversation;
    }

    /** @return array<string, mixed> */
    protected function storedRunSettings(): array
    {
        $storedRow = $this->findStoredRow(DBAIConversationModel::getTableName(), self::CONVERSATION_ID);
        $runSettingsValue = $storedRow['runSettings'] ?? null;
        return is_string($runSettingsValue) ? (array)json_decode($runSettingsValue, true) : (array)$runSettingsValue;
    }
}
