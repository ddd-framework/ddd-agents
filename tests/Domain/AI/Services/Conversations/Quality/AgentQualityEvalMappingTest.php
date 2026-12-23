<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Quality;

use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityEvalCaseDraft;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityEvalRunSummary;
use DDD\Domain\AI\Entities\Evals\SuiteRuns\AgentEvalSuiteRun;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The evaluation side of the quality view: a recorded run as its summary with its models and its cost
 * ({@see AgentQualityEvalRunSummary::fromSuiteRun()}, {@see AgentQualityEvalRunSummary::applyCostInUSDByModelNameOfCases()}) and a stored turn as the draft of an evaluation case
 * ({@see AgentQualityEvalCaseDraft::fromTurnRows()}).
 */
class AgentQualityEvalMappingTest extends IntegrationTestCase
{
    public function testARecordedRunBecomesItsSummary(): void
    {
        $suiteRun = $this->buildSuiteRun(40, 36, 1, 1, 1, 1);
        $suiteRun->id = 812;
        $suiteRun->suiteLabel = 'nightly';
        $suiteRun->command = 'app:agent:eval-suite';
        $suiteRun->host = 'worker-1';
        $suiteRun->startedAt = new DateTime('2026-11-28 06:00:00');
        $suiteRun->finishedAt = new DateTime('2026-11-28 06:12:30');
        $suiteRun->runOptionsJson = '{"model":"model-large"}';
        $suiteRun->logDirectoryName = 'suite-20261128-060000';

        $summary = AgentQualityEvalRunSummary::fromSuiteRun($suiteRun);

        self::assertSame(812, $summary->evalRunId);
        self::assertSame(['nightly', 'app:agent:eval-suite', 'worker-1'], [$summary->suiteLabel, $summary->command, $summary->host]);
        self::assertSame(750, $summary->durationSeconds);
        self::assertSame([40, 38, 36, 1, 1, 1, 1], [
            $summary->casesTotal,
            $summary->casesJudged,
            $summary->casesPassed,
            $summary->casesFailed,
            $summary->casesErrored,
            $summary->casesNotApplicable,
            $summary->casesFailedAsExpected,
        ]);
        self::assertSame(0.9474, $summary->passRate, 'of the cases that could pass or fail');
        self::assertFalse($summary->isGreen);
        self::assertSame('{"model":"model-large"}', $summary->runOptionsJson);
        self::assertSame('suite-20261128-060000', $summary->logDirectoryName);
    }

    /** @return array<string, array{0: string|null, 1: string[], 2: string|null}> */
    public static function runOptionsAndTheirModels(): array
    {
        return [
            'a run of one model' => ['{"model":"model-large"}', ['model-large'], 'model-large'],
            'a suite run over several models' => ['{"models":["model-large","model-small","model-large"]}', ['model-large', 'model-small'], 'model-large, model-small'],
            'a run with the conversation default names none' => ['{"repeat":2}', [], null],
            'no options' => [null, [], null],
            'entries that are no names are left out' => ['{"models":["model-large",7,null," "]}', ['model-large'], 'model-large'],
        ];
    }

    /** @param string[] $expectedModelNames */
    #[DataProvider('runOptionsAndTheirModels')]
    public function testASummaryNamesTheModelsOfItsRunOptions(?string $runOptionsJson, array $expectedModelNames, ?string $expectedModelName): void
    {
        $suiteRun = $this->buildSuiteRun(4, 4, 0, 0, 0, 0);
        $suiteRun->runOptionsJson = $runOptionsJson;

        $summary = AgentQualityEvalRunSummary::fromSuiteRun($suiteRun);

        self::assertSame($expectedModelNames, $summary->modelNames);
        self::assertSame($expectedModelName, $summary->modelName);
        self::assertNull($summary->costInUSD, 'the cost comes from the cases, not from the run row');
    }

    public function testTheCasesOfARunGiveItsCostAndReplaceTheModelsOfItsOptions(): void
    {
        $suiteRun = $this->buildSuiteRun(6, 6, 0, 0, 0, 0);
        $suiteRun->runOptionsJson = '{"repeat":1}';
        $summary = AgentQualityEvalRunSummary::fromSuiteRun($suiteRun);

        $summary->applyCostInUSDByModelNameOfCases(['model-large' => 1.23456, 'model-small' => 0.5, '' => 0.25]);

        self::assertSame(['model-large', 'model-small'], $summary->modelNames, 'cases without a model name no model');
        self::assertSame('model-large, model-small', $summary->modelName);
        self::assertSame(1.9846, $summary->costInUSD, 'every case counts, also the ones without a model');
    }

    public function testCasesWithoutARecordedCostLeaveTheCostOfTheRunUnknown(): void
    {
        $suiteRun = $this->buildSuiteRun(2, 2, 0, 0, 0, 0);
        $suiteRun->runOptionsJson = '{"model":"model-large"}';
        $summary = AgentQualityEvalRunSummary::fromSuiteRun($suiteRun);

        $summary->applyCostInUSDByModelNameOfCases(['model-small' => null]);
        self::assertNull($summary->costInUSD, 'unknown is not zero');
        self::assertSame(['model-small'], $summary->modelNames);

        $summary->applyCostInUSDByModelNameOfCases([]);
        self::assertNull($summary->costInUSD);
        self::assertSame(['model-small'], $summary->modelNames, 'a run without a case keeps the models it has');

        $summary->applyCostInUSDByModelNameOfCases(['model-small' => null, 'model-large' => 0.0]);
        self::assertSame(0.0, $summary->costInUSD, 'a recorded cost of nothing is a cost');
    }

    public function testARunIsGreenWhenNoJudgedCaseFailedOrBroke(): void
    {
        $summary = AgentQualityEvalRunSummary::fromSuiteRun($this->buildSuiteRun(10, 7, 0, 0, 2, 1));

        self::assertTrue($summary->isGreen, 'cases that do not apply or fail by design do not count against the run');
        self::assertSame(7, $summary->casesJudged);
        self::assertSame(1.0, $summary->passRate);
    }

    public function testACaseWithoutAVerdictKeepsTheRunFromBeingGreen(): void
    {
        $suiteRun = $this->buildSuiteRun(4, 3, 0, 0, 0, 0);
        $suiteRun->casesWithoutVerdict = 1;
        $summary = AgentQualityEvalRunSummary::fromSuiteRun($suiteRun);

        self::assertSame(4, $summary->casesJudged, 'a case without a verdict is counted');
        self::assertSame(0.75, $summary->passRate);
        self::assertFalse($summary->isGreen, 'a run with a pass rate below 1 is never green');
    }

    /**
     * @return array<string, array{0: string|null, 1: bool}>
     */
    public static function provideStatusesOfARunWithOnlyPassedCases(): array
    {
        return [
            'finished' => [AgentEvalSuiteRun::STATUS_FINISHED, true],
            'row without status' => [null, true],
            'stopped' => [AgentEvalSuiteRun::STATUS_STOPPED, false],
            'aborted' => [AgentEvalSuiteRun::STATUS_ABORTED, false],
            'preparing' => [AgentEvalSuiteRun::STATUS_PREPARING, false],
            'running' => [AgentEvalSuiteRun::STATUS_RUNNING, false],
            'stopping' => [AgentEvalSuiteRun::STATUS_STOPPING, false],
        ];
    }

    #[DataProvider('provideStatusesOfARunWithOnlyPassedCases')]
    public function testOnlyAFinishedRunIsGreen(?string $status, bool $expectedGreen): void
    {
        $suiteRun = $this->buildSuiteRun(3, 3, 0, 0, 0, 0);
        $suiteRun->status = $status;

        self::assertSame($expectedGreen, AgentQualityEvalRunSummary::fromSuiteRun($suiteRun)->isGreen);
    }

    public function testARunWithoutAJudgedCaseIsNotGreenAndHasNoRate(): void
    {
        $summary = AgentQualityEvalRunSummary::fromSuiteRun($this->buildSuiteRun(3, 0, 0, 0, 3, 0));

        self::assertFalse($summary->isGreen);
        self::assertNull($summary->passRate);
        self::assertNull($summary->durationSeconds, 'no start and end, no duration');
        self::assertNull($summary->evalRunId);
    }

    public function testATurnBecomesACaseWithItsPromptSpaceSkillsAndTools(): void
    {
        $draft = AgentQualityEvalCaseDraft::fromTurnRows(451, 12, 'Reports.Monthly', $this->buildConversationRows(), 9);

        self::assertNotNull($draft);
        self::assertSame(6, $draft->initiatorMessageIndex, 'the newest owner text at or before the message');
        self::assertSame('Which records are open? Please list them.', $draft->prompt);
        self::assertSame(['Records.Read', 'Records.Write'], $draft->skillNames, 'in the order of their first load, each once');
        self::assertSame(['listRecords', 'setStatus'], $draft->toolNames, 'completed calls that were not refused, each tool once, without the skill-loading tool');
        self::assertSame('conversation-451-turn-6-which-records-are-open-please-list-them', $draft->caseId);
        $expectedCase = [
            'id' => 'conversation-451-turn-6-which-records-are-open-please-list-them',
            'prompt' => 'Which records are open? Please list them.',
            'agentSpaceId' => 12,
            'purposeName' => 'Reports.Monthly',
            'expect' => ['skills' => ['Records.Read', 'Records.Write'], 'requiredTools' => ['listRecords', 'setStatus']],
        ];
        self::assertSame($expectedCase, json_decode($draft->caseJson, true));
        self::assertSame(['cases' => [$expectedCase]], json_decode($draft->fixtureJson, true), 'a fixture file the evaluation commands read');
    }

    public function testTheTurnOfTheFirstOwnerTextEndsBeforeTheNext(): void
    {
        $draft = AgentQualityEvalCaseDraft::fromTurnRows(451, null, '  ', $this->buildConversationRows(), 2);

        self::assertNotNull($draft);
        self::assertSame(1, $draft->initiatorMessageIndex);
        self::assertSame('Hello', $draft->prompt);
        self::assertSame([], $draft->toolNames);
        self::assertSame(
            ['id' => 'conversation-451-turn-1-hello', 'prompt' => 'Hello', 'expect' => ['noSkill' => true]],
            $draft->buildCaseDocument(),
            'no space and no purpose are left out; a turn without a skill expects none'
        );
    }

    public function testAMessageBeforeTheFirstOwnerTextHasNoTurn(): void
    {
        self::assertNull(AgentQualityEvalCaseDraft::fromTurnRows(451, 12, null, $this->buildConversationRows(), 0));
        self::assertNull(AgentQualityEvalCaseDraft::fromTurnRows(451, 12, null, [], 3));
    }

    public function testSkillsLoadedWithoutACallCountAsLoadedInTheTurn(): void
    {
        $rows = [
            // a full set on the owner message: one skill loaded at this turn, one at an earlier turn
            ['i' => 4, 'role' => 'USER', 't' => 'TEXT', 'author' => 'USER', 'text' => 'Find the campaigns',
                'capabilities' => '[{"name":"Admin.Finder","type":"SKILL","source":"structural","loadedAtTurnInitiatorMessageIndex":4},'
                    . '{"name":"Old.Skill","type":"SKILL","loadedAtTurnInitiatorMessageIndex":0}]'],
            // a change record of a preload: the skill and one of its tools
            ['i' => 5, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'author' => 'AGENT', 'tool' => 'findCampaigns', 'toolStatus' => 'COMPLETED', 'args' => '{}',
                'capabilities' => '{"v":2,"e":[{"op":"load","e":{"n":"Agent.Conversations","t":"SKILL","ti":1,"li":4}},{"op":"load","e":{"n":"searchConversations","p":["Agent.Conversations"]}},{"op":"use","n":"findCampaigns","u":1}]}'],
            ['i' => 6, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'author' => 'AGENT', 'tool' => 'load_skills', 'toolStatus' => 'COMPLETED', 'args' => '{"skill_names":["Admin.Finder","Records.Read"]}'],
        ];

        $draft = AgentQualityEvalCaseDraft::fromTurnRows(9, null, null, $rows, 5);

        self::assertNotNull($draft);
        self::assertSame(['Admin.Finder', 'Agent.Conversations', 'Records.Read'], $draft->skillNames);
        self::assertSame(['findCampaigns'], $draft->toolNames);
    }

    public function testALongPromptGivesAShortCaseId(): void
    {
        $caseId = AgentQualityEvalCaseDraft::buildCaseId(7, 3, str_repeat('Ärger mit dem Export – ', 20));

        self::assertLessThanOrEqual(AgentQualityEvalCaseDraft::CASE_ID_MAX_LENGTH, mb_strlen($caseId));
        self::assertStringStartsWith('conversation-7-turn-3-', $caseId);
        self::assertMatchesRegularExpression('/^[a-z0-9-]+[a-z0-9]$/', $caseId);
        self::assertSame('conversation-7-turn-3', AgentQualityEvalCaseDraft::buildCaseId(7, 3, '???'));
    }

    protected function buildSuiteRun(int $casesTotal, int $casesPassed, int $casesFailed, int $casesErrored, int $casesNotApplicable, int $casesFailedAsExpected): AgentEvalSuiteRun
    {
        $suiteRun = AgentEvalSuiteRun::newInstance();
        $suiteRun->casesTotal = $casesTotal;
        $suiteRun->casesPassed = $casesPassed;
        $suiteRun->casesFailed = $casesFailed;
        $suiteRun->casesErrored = $casesErrored;
        $suiteRun->casesNotApplicable = $casesNotApplicable;
        $suiteRun->casesFailedAsExpected = $casesFailedAsExpected;
        return $suiteRun;
    }

    /** @return array<int, array<string, mixed>> the rows of a conversation with two owner turns and a third that starts */
    protected function buildConversationRows(): array
    {
        return [
            ['i' => 0, 'role' => 'SYSTEM', 't' => 'SIGNAL', 'author' => 'AGENT', 'text' => null],
            ['i' => 1, 'role' => 'USER', 't' => 'TEXT', 'author' => 'USER', 'text' => 'Hello'],
            ['i' => 2, 'role' => 'ASSISTANT', 't' => 'TEXT', 'author' => 'AGENT', 'text' => null],
            // a tool call of the first turn: not part of the second
            ['i' => 3, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'author' => 'AGENT', 'tool' => 'readProfile', 'toolStatus' => 'FAILED', 'args' => '{}'],
            ['i' => 6, 'role' => 'USER', 't' => 'TEXT', 'author' => 'USER', 'text' => '  Which records are open? Please list them. '],
            ['i' => 7, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'author' => 'AGENT', 'tool' => 'load_skills', 'toolStatus' => 'COMPLETED', 'args' => '{"skill_names":["Records.Read"]}'],
            ['i' => 8, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'author' => 'AGENT', 'tool' => 'listRecords', 'toolStatus' => 'COMPLETED', 'args' => '{"status":"OPEN"}'],
            ['i' => 9, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'author' => 'AGENT', 'tool' => 'listRecords', 'toolStatus' => 'COMPLETED', 'args' => '{"status":"OPEN","skip":50}'],
            ['i' => 10, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'author' => 'AGENT', 'tool' => 'deleteRecord', 'toolStatus' => 'FAILED', 'args' => '{"recordId":4}'],
            ['i' => 11, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'author' => 'AGENT', 'tool' => 'load_skills', 'toolStatus' => 'COMPLETED', 'args' => '{"skill_names":["Records.Write","Records.Read"]}'],
            ['i' => 12, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'author' => 'AGENT', 'tool' => 'setStatus', 'toolStatus' => 'COMPLETED', 'args' => '{"recordId":4,"status":"DONE"}'],
            // a call a gate refused: stored as completed, but nothing the case expects
            ['i' => 13, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'author' => 'AGENT', 'tool' => 'archiveRecord', 'toolStatus' => 'COMPLETED', 'refusedFlag' => '1', 'args' => '{}'],
            ['i' => 14, 'role' => 'ASSISTANT', 't' => 'TEXT', 'author' => 'AGENT', 'text' => null],
            // a form the owner submitted: an owner text by its author
            ['i' => 15, 'role' => 'SYSTEM', 't' => 'TEXT', 'author' => 'USER', 'text' => 'Form sent'],
            ['i' => 16, 'role' => 'ASSISTANT', 't' => 'TOOL_CALL', 'author' => 'AGENT', 'tool' => 'sendMail', 'toolStatus' => 'COMPLETED', 'args' => '{}'],
        ];
    }
}
