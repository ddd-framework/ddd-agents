<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationAgentTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\DelegateTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\LoadSkillsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentCallToolDelivery;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\CostSummaries\AIConversationCostRow;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Messages\DelegationResults;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapabilities;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapability;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTrace;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTraces;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The turn trace built from stored rows: the cut into turns, the steps of each kind, what the two levels show, and
 * what is attached from the set-based reads (file changes by message, the narrated line from a turn event).
 */
class AgentConversationTraceServiceTest extends UnitTestCase
{
    protected const string SECRET = 'sk-live-0123456789abcdefghij';

    public function testAConversationIsCutIntoTurnsAtEveryOwnerMessage(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(1, 0, 'First question'),
            $this->buildAssistantAnswer(2, 1, 'First answer'),
            $this->buildOwnerMessage(3, 2, 'Second question'),
            $this->buildAssistantAnswer(4, 3, 'Second answer'),
        ];

        $agentTurnTraces = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of());

        self::assertSame(2, $agentTurnTraces->totalTurnCount);
        self::assertCount(2, $agentTurnTraces->getElements());
        self::assertSame(3, $agentTurnTraces->newestMessageIndex);
        self::assertSame(1, $agentTurnTraces->getElements()[0]->turnNumber);
        self::assertSame(1, $agentTurnTraces->getElements()[0]->initiatorMessageId);
        self::assertSame('First question', $agentTurnTraces->getElements()[0]->initiatorTextExcerpt);
        self::assertSame(AgentTurnTrace::INITIATOR_AUTHOR_OWNER, $agentTurnTraces->getElements()[0]->initiatorAuthor);
        self::assertSame([2], $agentTurnTraces->getElements()[0]->answerMessageIds);
        self::assertSame(2, $agentTurnTraces->getElements()[1]->initiatorMessageIndex);
        self::assertSame(1, $agentTurnTraces->getElements()[1]->modelCallCount);
    }

    public function testTheWindowHoldsTheNewestTurnsAndAFollowUpReadOnlyTheTurnsWithNewerRows(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(1, 0, 'One'),
            $this->buildAssistantAnswer(2, 1, 'Answer one'),
            $this->buildOwnerMessage(3, 2, 'Two'),
            $this->buildAssistantAnswer(4, 3, 'Answer two'),
            $this->buildOwnerMessage(5, 4, 'Three'),
            $this->buildAssistantAnswer(6, 5, 'Answer three'),
        ];
        $conversation = $this->buildConversation();

        $newestTwo = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(limit: 2));
        self::assertSame([2, 3], array_map(static fn (AgentTurnTrace $turn): int => $turn->turnNumber, $newestTwo->getElements()));
        self::assertTrue($newestTwo->hasOlderTurns);

        $fromTheFirst = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(fromTurnNumber: 1, limit: 1));
        self::assertSame([1], array_map(static fn (AgentTurnTrace $turn): int => $turn->turnNumber, $fromTheFirst->getElements()));
        self::assertFalse($fromTheFirst->hasOlderTurns);

        $followUp = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(afterMessageIndex: 4));
        self::assertSame([3], array_map(static fn (AgentTurnTrace $turn): int => $turn->turnNumber, $followUp->getElements()));

        $nothingNew = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(afterMessageIndex: 5));
        self::assertSame([], $nothingNew->getElements());
        self::assertSame(3, $nothingNew->totalTurnCount);
    }

    public function testACallMadeThroughCallToolShowsTheRealToolAndAUnnamedOneIsAnError(): void
    {
        $unwrappedCall = $this->buildToolCallMessage(2, 1, 'searchServiceAreas', ['query' => 'bakery'], 'two areas');
        $unwrappedCall->toolCall->deliveredThroughCallTool = true;
        $refusedCall = $this->buildToolCallMessage(3, 2, AgentCallToolDelivery::NAME, ['arguments' => []], 'name a tool');
        $refusedCall->toolCall->status = AIConversationMessage::STATUS_FAILED;
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Find areas'), $unwrappedCall, $refusedCall];

        $steps = $this->toolCallStepsOf($traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of()));

        self::assertCount(2, $steps);
        self::assertSame('searchServiceAreas', $steps[0]->toolName);
        self::assertTrue($steps[0]->deliveredThroughCallTool);
        self::assertFalse($steps[0]->isCallToolWithoutToolName);
        self::assertSame('search service areas', $steps[0]->toolNameInWords);
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $steps[0]->status);
        self::assertSame(AgentCallToolDelivery::NAME, $steps[1]->toolName);
        self::assertTrue($steps[1]->isCallToolWithoutToolName);
        self::assertSame(AgentTraceStep::STATUS_ERROR, $steps[1]->status);
    }

    public function testTheStepsLevelBuildsNoDebugFieldAndTheDebugLevelShortensSecrets(): void
    {
        $toolCallMessage = $this->buildToolCallMessage(
            2,
            1,
            'fetchReport',
            ['campaignId' => 12, 'headers' => 'Authorization: Bearer ' . self::SECRET],
            json_encode(['content' => [['type' => 'text', 'text' => 'api_key=' . self::SECRET . ' rows: 3']]])
        );
        $toolCallMessage->inputTokens = 900;
        $toolCallMessage->outputTokens = 40;
        $toolCallMessage->cachedInputTokens = 450;
        $toolCallMessage->costInUSD = 0.0123;
        $toolCallMessage->aiModelName = 'model-a';
        $requestSnapshot = new RequestSnapshot();
        $requestSnapshot->modelName = 'model-a';
        $requestSnapshot->reasoningEffort = 'high';
        $requestSnapshot->wireReasoningTokens = 77;
        $requestSnapshot->loopStepOverheadMs = ['preCall' => 5, 'egress' => 1800, 'wire' => 3];
        $toolCallMessage->requestSnapshot = $requestSnapshot;
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Report please'), $toolCallMessage];
        $conversation = $this->buildConversation();

        $stepsLevel = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS));
        $stepsTurn = $stepsLevel->getElements()[0];
        self::assertSame([AgentTraceStep::KIND_THINKING, AgentTraceStep::KIND_TOOL_CALL], array_map(static fn (AgentTraceStep $step): string => $step->kind, $stepsTurn->steps->getElements()));
        self::assertSame(1800, $stepsTurn->steps[0]->durationMs);
        self::assertNull($stepsTurn->steps[0]->modelCall);
        self::assertNull($stepsTurn->steps[1]->argumentsJson);
        self::assertNull($stepsTurn->steps[1]->result);
        self::assertNull($stepsTurn->steps[1]->resultChars);
        self::assertNull($stepsTurn->inputTokens);
        self::assertNull($stepsTurn->costInUSD);
        self::assertNull($stepsTurn->modelName);
        $serializedStepsLevel = json_encode($stepsLevel->toObject());
        self::assertStringNotContainsString('argumentsJson', $serializedStepsLevel);
        self::assertStringNotContainsString('rows: 3', $serializedStepsLevel);
        self::assertStringNotContainsString(self::SECRET, $serializedStepsLevel);
        self::assertArrayNotHasKey('compactionNodes', $traceService->readCalls, 'the STEPS level reads no compaction nodes');

        $debugLevel = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG));
        $debugTurn = $debugLevel->getElements()[0];
        self::assertSame(AgentTraceStep::KIND_MODEL_CALL, $debugTurn->steps[0]->kind);
        self::assertSame('model-a', $debugTurn->steps[0]->modelCall->modelName);
        self::assertSame('high', $debugTurn->steps[0]->modelCall->reasoningEffort);
        self::assertSame(77, $debugTurn->steps[0]->modelCall->reasoningTokens);
        self::assertSame(50.0, $debugTurn->steps[0]->modelCall->cachePercent);
        self::assertSame(1800, $debugTurn->steps[0]->modelCall->providerCallMs);
        self::assertSame(5, $debugTurn->steps[0]->modelCall->loopOverheadMs);
        self::assertFalse($debugTurn->steps[0]->modelCall->hasStoredPayload);
        $debugToolStep = $debugTurn->steps[1];
        self::assertStringContainsString('"campaignId":12', $debugToolStep->argumentsJson);
        self::assertStringNotContainsString(self::SECRET, $debugToolStep->argumentsJson);
        self::assertStringContainsString('rows: 3', $debugToolStep->result);
        self::assertStringNotContainsString(self::SECRET, $debugToolStep->result);
        self::assertFalse($debugToolStep->isResultCut);
        self::assertSame(mb_strlen($debugToolStep->result), $debugToolStep->resultChars);
        self::assertSame(900, $debugTurn->inputTokens);
        self::assertSame(450, $debugTurn->cachedInputTokens);
        self::assertSame(0.0123, $debugTurn->costInUSD);
        self::assertSame('model-a', $debugTurn->modelName);
        self::assertSame(1, $traceService->readCalls['compactionNodes']);
    }

    public function testALongResultIsCutAtTheCapAndSaysSo(): void
    {
        $toolCallMessage = $this->buildToolCallMessage(2, 1, 'listRows', [], str_repeat('x', AgentTraceStep::RESULT_MAX_CHARS + 500));
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'List'), $toolCallMessage];

        $step = $this->toolCallStepsOf($traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG)))[0];

        self::assertTrue($step->isResultCut);
        self::assertSame(AgentTraceStep::RESULT_MAX_CHARS, mb_strlen($step->result));
        self::assertSame(AgentTraceStep::RESULT_MAX_CHARS + 500, $step->resultChars);
    }

    public function testEntityReferencesAreReadFromIdArguments(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();

        $entityReferences = $traceService->buildEntityReferences([
            'campaignId' => 12,
            'worldIds' => range(1, 25),
            'accountId' => '77',
            'name' => 'Valid',
            'grid' => 5,
            'externalId' => 'abc-1',
            'paid' => 3,
            'filter' => ['teamId' => 9, 'deeper' => ['rideIds' => [4, 'x', 6]]],
            'zeroId' => 0,
        ]);

        $pairs = array_map(static fn ($entityReference): string => $entityReference->argumentName . '=' . $entityReference->id, $entityReferences->getElements());
        self::assertSame('campaignId=12', $pairs[0]);
        self::assertSame(20, count(array_filter($pairs, static fn (string $pair): bool => str_starts_with($pair, 'worldIds='))), 'a list gives its first 20 ids');
        self::assertContains('worldIds=20', $pairs);
        self::assertNotContains('worldIds=21', $pairs);
        self::assertContains('accountId=77', $pairs);
        self::assertContains('teamId=9', $pairs);
        self::assertContains('rideIds=4', $pairs);
        self::assertContains('rideIds=6', $pairs);
        self::assertCount(25, $pairs, 'no reference for a name that only ends in "id", a text id or a zero');
    }

    public function testTheLoadedSkillsOfAModelCallAreMarkedNewAgainstTheCallBefore(): void
    {
        $firstCall = $this->buildAssistantAnswer(2, 1, 'Loading more');
        $firstCall->loadedCapabilities = LoadedCapabilities::fromCanonicalEntries([
            ['name' => 'Core.Basics', 'type' => LoadedCapability::TYPE_SKILL, 'residentTokens' => 300, 'isAlwaysLoaded' => true, 'source' => LoadedCapability::SOURCE_STRUCTURAL],
            ['name' => 'findThing', 'type' => LoadedCapability::TYPE_TOOL, 'parentSkillNames' => ['Core.Basics'], 'residentTokens' => 120, 'usageCountSinceLoad' => 2],
        ]);
        $secondCall = $this->buildAssistantAnswer(3, 2, 'Now with the report skill');
        $secondCall->loadedCapabilities = LoadedCapabilities::fromCanonicalEntries([
            ['name' => 'Core.Basics', 'type' => LoadedCapability::TYPE_SKILL, 'residentTokens' => 300, 'isAlwaysLoaded' => true, 'source' => LoadedCapability::SOURCE_STRUCTURAL],
            ['name' => 'findThing', 'type' => LoadedCapability::TYPE_TOOL, 'parentSkillNames' => ['Core.Basics'], 'residentTokens' => 120, 'usageCountSinceLoad' => 3],
            ['name' => 'Reports.Monthly', 'type' => LoadedCapability::TYPE_SKILL, 'residentTokens' => 800, 'source' => LoadedCapability::SOURCE_MODEL],
            ['name' => 'buildReport', 'type' => LoadedCapability::TYPE_TOOL, 'parentSkillNames' => ['Reports.Monthly'], 'residentTokens' => 200],
        ]);
        $thirdCall = $this->buildAssistantAnswer(4, 3, 'Done');
        $thirdCall->loadedCapabilities = $secondCall->loadedCapabilities->deepCopy();
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Report'), $firstCall, $secondCall, $thirdCall];

        $turn = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))->getElements()[0];
        $modelCallSteps = array_values(array_filter($turn->steps->getElements(), static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_MODEL_CALL));

        self::assertCount(3, $modelCallSteps);
        self::assertCount(1, $modelCallSteps[0]->loadedSkills, 'the first model call of a turn always lists its set');
        self::assertFalse($modelCallSteps[0]->loadedSkills[0]->isNew, 'nothing is new without a call to compare with');
        self::assertSame(420, $modelCallSteps[0]->loadedSkills[0]->residentTokensWithTools);
        self::assertSame(2, $modelCallSteps[0]->loadedSkills[0]->tools[0]->usageCount);
        self::assertFalse($modelCallSteps[1]->loadedSkillsSameAsPreviousModelCall);
        $skillsByName = [];
        foreach ($modelCallSteps[1]->loadedSkills as $loadedSkill) {
            $skillsByName[$loadedSkill->name] = $loadedSkill;
        }
        self::assertFalse($skillsByName['Core.Basics']->isNew);
        self::assertTrue($skillsByName['Reports.Monthly']->isNew);
        self::assertSame(LoadedCapability::SOURCE_MODEL, $skillsByName['Reports.Monthly']->source);
        self::assertSame('buildReport', $skillsByName['Reports.Monthly']->tools[0]->name);
        self::assertTrue($skillsByName['Reports.Monthly']->tools[0]->isNew);
        self::assertTrue($modelCallSteps[2]->loadedSkillsSameAsPreviousModelCall);
        self::assertNull($modelCallSteps[2]->loadedSkills, 'an unchanged set is not repeated');
    }

    public function testADelegateCallBecomesASubAgentStepWithItsRunsAndTheChildTotalsAtDebug(): void
    {
        $delegateCall = $this->buildToolCallMessage(2, 1, DelegateTool::NAME, ['tasks' => [['task' => 'Check the numbers']]], '');
        $subAgentRecord = new DelegationSubAgentRecord();
        $subAgentRecord->number = 1;
        $subAgentRecord->label = 'Numbers';
        $subAgentRecord->task = AgentDelegationAgentTask::forTask('Check the numbers of March', ['Reports.Monthly']);
        $subAgentRecord->childConversationId = 501;
        $run = DelegationSubAgentRun::queued(1, DateTime::fromTimestamp(1_800_000_000));
        $run->status = DelegationSubAgentRun::STATUS_COMPLETED;
        $run->startedAt = DateTime::fromTimestamp(1_800_000_002);
        $run->finishedAt = DateTime::fromTimestamp(1_800_000_050);
        $run->verdict = 'All numbers match';
        $run->costInUsd = 0.04;
        $subAgentRecord->runs->add($run);
        $delegationResults = new DelegationResults();
        $delegationResults->subAgent = $subAgentRecord;
        $delegateCall->delegationResults = $delegationResults;
        $childCostRow = new AIConversationCostRow();
        $childCostRow->conversationId = 501;
        $childCostRow->costInUSD = 0.04;
        $childCostRow->overheadCostsInUSD = 0.01;
        $childCostRow->inputTokens = 4000;
        $childCostRow->outputTokens = 300;
        $childCostRow->cachedInputTokens = 1000;
        $childCostRow->messageCount = 9;
        $childCostRow->modelNames = 'model-b';
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Check'), $delegateCall];
        $traceService->fixtureChildRunStateByConversationId = [501 => AIConversationRunState::IDLE];
        $traceService->fixtureCostRowByConversationId = [501 => $childCostRow];
        $conversation = $this->buildConversation();

        $stepsTurn = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of())->getElements()[0];
        self::assertSame(1, $stepsTurn->subAgentCount);
        $subAgentStep = $stepsTurn->steps[0];
        self::assertSame(AgentTraceStep::KIND_SUB_AGENT, $subAgentStep->kind);
        self::assertSame('Numbers', $subAgentStep->subAgent->label);
        self::assertSame('Check the numbers of March', $subAgentStep->subAgent->taskText);
        self::assertSame(['Reports.Monthly'], $subAgentStep->subAgent->skillNames);
        self::assertSame(501, $subAgentStep->subAgent->childConversationId);
        self::assertSame(AIConversationRunState::IDLE, $subAgentStep->subAgent->childRunState);
        self::assertSame(DelegationSubAgentRun::STATUS_COMPLETED, $subAgentStep->status);
        self::assertSame('All numbers match', $subAgentStep->subAgent->runs[0]->verdict);
        self::assertNull($subAgentStep->subAgent->runs[0]->costInUsd, 'the cost of a run is a DEBUG field');
        self::assertNull($subAgentStep->subAgent->childCostInUSD);
        self::assertArrayNotHasKey('costRows', $traceService->readCalls);

        $debugSubAgent = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))->getElements()[0]->steps[0]->subAgent;
        self::assertSame(0.04, $debugSubAgent->runs[0]->costInUsd);
        self::assertSame(0.04, $debugSubAgent->childCostInUSD, 'the cost row already holds the overhead of the child');
        self::assertSame(4000, $debugSubAgent->childInputTokens);
        self::assertSame('model-b', $debugSubAgent->childModelNames);
        self::assertTrue($debugSubAgent->tokensAreChildConversationTotal, 'a run without its own token stamp is told by the total of its conversation');
    }

    public function testTheNarratedLineOfATurnEventAndTheOutcomeOfTheTurnEndReachTheTrace(): void
    {
        $toolCallMessage = $this->buildToolCallMessage(2, 1, 'searchServiceAreas', ['query' => 'bakery'], 'two areas');
        $otherToolCallMessage = $this->buildToolCallMessage(3, 2, 'listRows', [], 'rows');
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Find'), $toolCallMessage, $otherToolCallMessage, $this->buildAssistantAnswer(4, 3, 'Found two')];
        $traceService->fixtureTurnEvents = [
            $this->buildActivityLineEvent(0, 1, 2, 'running', 'Looking for bakeries'),
            $this->buildActivityLineEvent(0, 1, 2, 'finished', 'Found two bakeries'),
            $this->buildActivityLineEvent(0, 1, 2, 'running', 'Looking for bakeries again'),
            $this->buildTurnEndEvent(0, AIConversationTurnEvent::OUTCOME_ANSWERED, 4200),
        ];

        $turn = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of())->getElements()[0];
        $toolCallSteps = array_values(array_filter($turn->steps->getElements(), static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_TOOL_CALL));

        self::assertSame('Found two bakeries', $toolCallSteps[0]->line, 'the line of the ended state wins');
        self::assertNull($toolCallSteps[1]->line, 'a call without a narrated line has none; the tool name in words stands in');
        self::assertSame('list rows', $toolCallSteps[1]->toolNameInWords);
        self::assertSame(AIConversationTurnEvent::OUTCOME_ANSWERED, $turn->outcome);
        self::assertSame(4200, $turn->durationMs);
        self::assertSame(1, $traceService->readCalls['turnEvents']);
    }

    public function testFileChangesAreAttachedToTheStepOfTheirToolCallMessage(): void
    {
        $writingCall = $this->buildToolCallMessage(2, 1, 'writeFile', ['path' => 'notes/plan.md'], 'written');
        $readingCall = $this->buildToolCallMessage(3, 2, 'readFile', ['path' => 'notes/plan.md'], 'text');
        $fileChange = new AIConversationFileChange();
        $fileChange->id = 90;
        $fileChange->aiConversationId = 7;
        $fileChange->aiConversationMessageId = 2;
        $fileChange->toolName = 'writeFile';
        $fileChange->source = AIConversationFileChange::SOURCE_SANDBOX;
        $fileChange->mountKind = AIConversationFileChange::MOUNT_KIND_OWN_DRIVE;
        $fileChange->mountName = 'drive';
        $fileChange->path = 'notes/plan.md';
        $fileChange->changeType = AIConversationFileChange::CHANGE_MODIFIED;
        $fileChange->linesAdded = 4;
        $fileChange->linesRemoved = 1;
        $fileChange->diffState = AIConversationFileChange::DIFF_STATE_INLINE;
        $fileChange->diffPreview = "+token: Bearer " . self::SECRET . "\n-old";
        $fileChange->diffStorageKey = 'agent-diffs/7/90.diff';
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Write the plan'), $writingCall, $readingCall];
        $traceService->fixtureFileChanges = [$fileChange];
        $conversation = $this->buildConversation();

        $stepsLevel = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of());
        $stepsTurn = $stepsLevel->getElements()[0];
        $toolCallSteps = $this->toolCallStepsOf($stepsLevel);
        self::assertSame([2, 3], $traceService->askedFileChangeMessageIds, 'one read for the tool-call messages of the window');
        self::assertSame(1, $traceService->readCalls['fileChanges']);
        self::assertCount(1, $toolCallSteps[0]->fileChanges);
        self::assertSame(90, $toolCallSteps[0]->fileChanges[0]->fileChangeId);
        self::assertSame('notes/plan.md', $toolCallSteps[0]->fileChanges[0]->path);
        self::assertNull($toolCallSteps[0]->fileChanges[0]->diffPreview, 'the diff preview is a DEBUG field');
        self::assertSame([], $toolCallSteps[1]->fileChanges->getElements());
        self::assertSame(1, $stepsTurn->fileCount);
        self::assertSame(4, $stepsTurn->linesAdded);
        self::assertSame(1, $stepsTurn->linesRemoved);
        self::assertStringNotContainsString('agent-diffs', json_encode($stepsLevel->toObject()), 'the key of the stored diff never leaves the server');

        $debugSteps = $this->toolCallStepsOf($traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG)));
        self::assertStringContainsString('-old', $debugSteps[0]->fileChanges[0]->diffPreview);
        self::assertStringNotContainsString(self::SECRET, $debugSteps[0]->fileChanges[0]->diffPreview);
    }

    public function testASkillLoadIsItsOwnSilentStepAndASignalOrDecisionOnlyShowsAtDebug(): void
    {
        $loadCall = $this->buildToolCallMessage(2, 1, LoadSkillsTool::NAME, ['skill_names' => ['Reports.Monthly']], 'loaded');
        $loadCall->toolCall->skillNamesLoadedByTheCall = ['Reports.Monthly'];
        $nudge = new AIConversationMessage();
        $nudge->id = 3;
        $nudge->indexInConversation = 2;
        $nudge->role = AIConversationMessage::ROLE_SYSTEM;
        $nudge->authorType = AIConversationMessage::AUTHOR_AGENT;
        $nudge->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $nudge->signalSource = 'notARegisteredSource';
        $nudge->message = 'Go on with the open item';
        $decisionEvent = AIConversationTurnEvent::newInstance();
        $decisionEvent->aiConversationId = 7;
        $decisionEvent->initiatorMessageIndex = 0;
        $decisionEvent->evaluationMessageIndex = 1;
        $decisionEvent->kind = AIConversationTurnEvent::KIND_DECISION;
        $decisionEvent->site = 'skillPreload';
        $decisionEvent->setPayloadArray(['chosen' => ['Reports.Monthly']]);
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Report'), $loadCall, $nudge];
        $traceService->fixtureTurnEvents = [$decisionEvent];
        $conversation = $this->buildConversation();

        $stepsTurn = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of())->getElements()[0];
        self::assertSame([AgentTraceStep::KIND_SKILL_LOAD], array_map(static fn (AgentTraceStep $step): string => $step->kind, $stepsTurn->steps->getElements()));
        self::assertTrue($stepsTurn->steps[0]->isSilent);
        self::assertNull($stepsTurn->steps[0]->loadedSkillNames);

        $debugTurn = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))->getElements()[0];
        self::assertSame(
            [AgentTraceStep::KIND_SKILL_LOAD, AgentTraceStep::KIND_DECISION, AgentTraceStep::KIND_SIGNAL],
            array_map(static fn (AgentTraceStep $step): string => $step->kind, $debugTurn->steps->getElements()),
            'an event sorts after the rows up to its evaluation position'
        );
        self::assertSame(['Reports.Monthly'], $debugTurn->steps[0]->loadedSkillNames);
        self::assertSame('skillPreload', $debugTurn->steps[1]->eventSite);
        self::assertStringContainsString('Reports.Monthly', $debugTurn->steps[1]->eventPayloadExcerpt);
        self::assertSame('Go on with the open item', $debugTurn->steps[2]->signalText);
    }

    public function testTheResultLevelDeliversTheAnswersWithoutAnyStepOrStepFigure(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildOwnerMessage(1, 0, 'Report please'),
            $this->buildToolCallMessage(2, 1, 'fetchReport', ['campaignId' => 12], json_encode(['content' => [['type' => 'text', 'text' => 'rows: 3']]])),
            $this->buildAssistantAnswer(3, 2, 'Here is the report'),
        ];
        $conversation = $this->buildConversation();

        $stepsTurn = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS))->getElements()[0];
        self::assertNotEmpty($stepsTurn->steps->getElements(), 'the fixture has steps at STEPS');
        self::assertGreaterThan(0, $stepsTurn->toolCallCount);

        $resultTraces = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_RESULT));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_RESULT, $resultTraces->detailLevel);
        $resultTurn = $resultTraces->getElements()[0];
        self::assertSame([], $resultTurn->steps->getElements());
        self::assertSame(0, $resultTurn->toolCallCount);
        self::assertSame(0, $resultTurn->modelCallCount);
        self::assertSame(0, $resultTurn->fileCount);
        self::assertSame([3], $resultTurn->answerMessageIds);
        self::assertSame('Report please', $resultTurn->initiatorTextExcerpt);
        $serializedResultLevel = json_encode($resultTraces->toObject());
        self::assertStringNotContainsString('fetchReport', $serializedResultLevel);
        self::assertStringNotContainsString('rows: 3', $serializedResultLevel);
    }

    public function testARequestAboveTheMaximumIsLoweredAndARequestWithoutLevelGetsTheDefault(): void
    {
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_RESULT, AgentTraceOptions::resolveDetailLevel(AgentTraceOptions::DETAIL_LEVEL_DEBUG, AgentTraceOptions::DETAIL_LEVEL_RESULT));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_RESULT, AgentTraceOptions::resolveDetailLevel(AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::DETAIL_LEVEL_RESULT));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_RESULT, AgentTraceOptions::resolveDetailLevel(null, AgentTraceOptions::DETAIL_LEVEL_RESULT));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_RESULT, AgentTraceOptions::resolveDetailLevel(AgentTraceOptions::DETAIL_LEVEL_RESULT, AgentTraceOptions::DETAIL_LEVEL_DEBUG), 'a client may lower the level');
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::resolveDetailLevel(null, AgentTraceOptions::DETAIL_LEVEL_DEBUG, AgentTraceOptions::DETAIL_LEVEL_STEPS), 'no level asked: the default');
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::resolveDetailLevel('ADMIN', AgentTraceOptions::DETAIL_LEVEL_DEBUG, AgentTraceOptions::DETAIL_LEVEL_STEPS), 'an unknown level asked: the default');
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::resolveDetailLevel(null, AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::DETAIL_LEVEL_DEBUG), 'a default above the maximum is lowered');
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_RESULT, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_RESULT)->detailLevel);
        self::assertTrue(AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_RESULT)->isResultOnly());
        self::assertSame([AgentTraceOptions::DETAIL_LEVEL_RESULT, AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::DETAIL_LEVEL_DEBUG], AgentTraceOptions::DETAIL_LEVELS, 'lowest first');
    }

    public function testADetailLevelIsNeverRaisedAboveTheAllowedOne(): void
    {
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::resolveDetailLevel(AgentTraceOptions::DETAIL_LEVEL_DEBUG, AgentTraceOptions::DETAIL_LEVEL_STEPS));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::resolveDetailLevel(null, AgentTraceOptions::DETAIL_LEVEL_STEPS));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_DEBUG, AgentTraceOptions::resolveDetailLevel(null, AgentTraceOptions::DETAIL_LEVEL_DEBUG));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::resolveDetailLevel(AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::DETAIL_LEVEL_DEBUG));
        self::assertSame(AgentTraceOptions::DETAIL_LEVEL_STEPS, AgentTraceOptions::of('ADMIN')->detailLevel, 'an unknown level reads as STEPS');
    }

    /**
     * @return AgentTraceStep[] the TOOL_CALL steps of the first turn
     */
    protected function toolCallStepsOf(AgentTurnTraces $agentTurnTraces): array
    {
        return array_values(array_filter(
            $agentTurnTraces->getElements()[0]->steps->getElements(),
            static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_TOOL_CALL
        ));
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 7;
        $conversation->runState = AIConversationRunState::IDLE;
        return $conversation;
    }

    protected function buildOwnerMessage(int $id, int $index, string $text): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->id = $id;
        $message->indexInConversation = $index;
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->status = AIConversationMessage::STATUS_COMPLETED;
        $message->message = $text;
        return $message;
    }

    protected function buildAssistantAnswer(int $id, int $index, string $text): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->id = $id;
        $message->indexInConversation = $index;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->status = AIConversationMessage::STATUS_COMPLETED;
        $message->message = $text;
        $message->inputTokens = 100;
        $message->outputTokens = 20;
        return $message;
    }

    protected function buildToolCallMessage(int $id, int $index, string $toolName, array $arguments, string $result): AIConversationMessage
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_' . $id;
        $toolCall->name = $toolName;
        $toolCall->arguments = $arguments;
        $toolCall->result = $result;
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $toolCall->durationSeconds = 0.25;
        $message = new AIConversationMessage();
        $message->id = $id;
        $message->indexInConversation = $index;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->status = AIConversationMessage::STATUS_COMPLETED;
        $message->toolCall = $toolCall;
        return $message;
    }

    protected function buildActivityLineEvent(int $initiatorIndex, int $evaluationIndex, int $toolCallMessageId, string $state, string $line): AIConversationTurnEvent
    {
        $turnEvent = AIConversationTurnEvent::newInstance();
        $turnEvent->aiConversationId = 7;
        $turnEvent->initiatorMessageIndex = $initiatorIndex;
        $turnEvent->evaluationMessageIndex = $evaluationIndex;
        $turnEvent->kind = AIConversationTurnEvent::KIND_ACTIVITY_LINE;
        $turnEvent->subject = 'message:' . $toolCallMessageId . ':' . $state;
        $turnEvent->setPayloadArray(['line' => $line, 'state' => $state, 'languageCode' => 'en', 'toolCallMessageId' => $toolCallMessageId, 'lineKind' => 'tool']);
        return $turnEvent;
    }

    protected function buildTurnEndEvent(int $initiatorIndex, string $outcome, int $elapsedMs): AIConversationTurnEvent
    {
        $turnEvent = AIConversationTurnEvent::newInstance();
        $turnEvent->aiConversationId = 7;
        $turnEvent->initiatorMessageIndex = $initiatorIndex;
        $turnEvent->kind = AIConversationTurnEvent::KIND_TURN_END;
        $turnEvent->site = 'turn';
        $turnEvent->elapsedMs = $elapsedMs;
        $turnEvent->setPayloadArray(['outcome' => $outcome]);
        return $turnEvent;
    }
}
