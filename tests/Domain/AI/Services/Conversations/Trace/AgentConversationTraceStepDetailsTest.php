<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionRecord;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItems;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\LoadSkillsTool;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNode;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapabilities;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapability;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallFieldChange;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallRecordChange;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallRecordChanges;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceDecision;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceModelCall;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSkillLoad;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSkillLoadEntry;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTrace;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTraces;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * What each step of the trace carries for its detail view: the decision of a DECISION step for every status, the
 * request detail of a model call, the causes of a skill load, the sizes of a compaction, the stable id of every step,
 * and which of these the STEPS level leaves out.
 */
class AgentConversationTraceStepDetailsTest extends UnitTestCase
{
    protected const string SECRET = 'sk-live-0123456789abcdefghij';

    protected const int TURN_START_TIMESTAMP = 1_800_000_000;

    public function testADecisionStepTellsSiteEngineStatusAndResultForEveryStatus(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Please check the March numbers'), $this->buildAssistantAnswer(2, 1, 'Done')];
        $traceService->fixtureTurnEvents = [
            $this->buildDecisionEvent(11, AgentDecisionModelSettings::SITE_SKILL_PRELOAD, [
                'decidedBy' => 'jev', 'mode' => 'on', 'applied' => true, 'pickedSkillName' => 'Reports.Monthly', 'pickedToken' => 'reports.monthly',
                'pickConfidence' => 0.94, 'probabilities' => ['reports.monthly' => 0.94, 'none' => 0.03], 'admittedSkillNames' => ['Reports.Monthly'],
                'wouldPreload' => true, 'wouldApply' => true, 'modelVersion' => 'decision-model-1.13.2',
            ], 327),
            $this->buildDecisionEvent(12, AgentDecisionModelSettings::SITE_DIRECT_WIDGET, [
                'decidedBy' => 'jev', 'mode' => 'on', 'applied' => false, 'pick' => null, 'wouldShow' => false, 'skipReason' => 'abstained',
            ], 327),
            $this->buildDecisionEvent(13, AgentDecisionModelSettings::SITE_TURN_START_LINE, [
                'decidedBy' => 'shadow', 'mode' => 'shadow', 'applied' => false, 'workBeforeAnswerProbability' => 0.96, 'wouldAnnounce' => true,
                'minimumWorkBeforeAnswerProbability' => 0.5,
            ], 327),
            $this->buildDecisionEvent(14, AgentDecisionModelSettings::SITE_PLAN_DYNAMICS, [
                'decidedBy' => 'fallback:transport', 'mode' => 'on', 'applied' => false, 'needsWorkingPlanProbability' => null, 'band' => null,
                'transportFailureReason' => 'timeout after 2.0 s, Bearer ' . self::SECRET,
            ], 2004),
            $this->buildDecisionEvent(15, AgentDecisionModelSettings::SITE_REASONING_EFFORT, [
                'decidedBy' => 'precondition', 'mode' => 'on', 'applied' => false, 'preconditionReason' => 'none', 'floorEffort' => 'medium', 'effectiveEffort' => 'medium',
            ], null),
            $this->buildDecisionEvent(16, AgentDecisionModelSettings::SITE_PLAN_ITEM, [
                'mode' => 'on', 'applied' => true, 'planItem' => 'Reports.Monthly', 'candidates' => ['Reports.Monthly'], 'admitted' => ['Reports.Monthly'], 'rejected' => [], 'passes' => 1,
            ], null, 'Reports.Monthly'),
            $this->buildDecisionEvent(17, null, ['evictedBy' => 'stale'], null, 'Core.Maps', AIConversationTurnEvent::KIND_EVICTION),
            $this->buildDecisionEvent(18, 'hostOwnCheck', ['decidedBy' => 'jev', 'applied' => true, 'verdict' => 'duplicate'], 80),
        ];

        $turn = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))->getElements()[0];
        $decisionStepsBySite = [];
        foreach ($turn->steps as $step) {
            if ($step->kind === AgentTraceStep::KIND_DECISION) {
                $decisionStepsBySite[$step->decision->site] = $step;
            }
        }

        $applied = $decisionStepsBySite[AgentDecisionModelSettings::SITE_SKILL_PRELOAD];
        self::assertSame('Skill preload', $applied->decision->siteLabel);
        self::assertSame(AgentTraceDecision::ENGINE_DECISION_MODEL, $applied->decision->engine);
        self::assertSame('jev', $applied->decision->decidedBy);
        self::assertSame(AgentTraceDecision::STATUS_APPLIED, $applied->decision->status);
        self::assertTrue($applied->decision->isApplied);
        self::assertSame('preloaded Reports.Monthly', $applied->decision->resultSummary);
        self::assertSame(AIModel::MODEL_TYPESAFE_JEV_1_13, $applied->decision->modelName);
        self::assertSame('decision-model-1.13.2', $applied->decision->modelVersion);
        self::assertSame(327, $applied->decision->durationMs);
        self::assertSame(0.94, $applied->decision->confidence);
        self::assertSame(['reports.monthly' => 0.94, 'none' => 0.03], $applied->decision->probabilities);
        self::assertSame('Skill preload · applied', $applied->line, 'the line of the step is the site in words and the status');
        self::assertSame(AgentTraceDecision::STATUS_APPLIED, $applied->status);
        self::assertStringContainsString('Reports.Monthly', (string)$applied->decision->outcomeJson);
        self::assertFalse($applied->decision->hasStoredInput, 'no record in the decision log: nothing was sent or answered that the trace could show');
        self::assertNull($applied->decision->inputJson);
        self::assertSame('skillPreload', $applied->eventSite, 'the fields of the event stay');

        $decided = $decisionStepsBySite[AgentDecisionModelSettings::SITE_DIRECT_WIDGET];
        self::assertSame(AgentTraceDecision::STATUS_DECIDED, $decided->decision->status);
        self::assertSame('no widget (abstained)', $decided->decision->resultSummary);
        self::assertSame('abstained', $decided->decision->skipReason);
        self::assertSame('Direct widget · decided', $decided->line);

        $shadow = $decisionStepsBySite[AgentDecisionModelSettings::SITE_TURN_START_LINE];
        self::assertSame(AgentTraceDecision::STATUS_SHADOW, $shadow->decision->status);
        self::assertSame('shadow', $shadow->decision->mode);
        self::assertSame('would show an opening line · P 0.96', $shadow->decision->resultSummary);
        self::assertSame(0.96, $shadow->decision->confidence);
        self::assertSame(['workBeforeAnswer' => 0.96], $shadow->decision->probabilities, 'a threshold is no probability of the answer');

        $fallback = $decisionStepsBySite[AgentDecisionModelSettings::SITE_PLAN_DYNAMICS];
        self::assertSame(AgentTraceDecision::STATUS_FALLBACK, $fallback->decision->status);
        self::assertSame(AgentTraceDecision::ENGINE_DEFAULT, $fallback->decision->engine);
        self::assertSame('Default (no answer)', $fallback->decision->engineLabel);
        self::assertStringStartsWith('transport — timeout after 2.0 s', (string)$fallback->decision->fallbackReason);
        self::assertStringNotContainsString(self::SECRET, (string)$fallback->decision->fallbackReason);
        self::assertStringNotContainsString(self::SECRET, (string)$fallback->decision->outcomeJson);
        self::assertSame('no answer (transport)', $fallback->decision->resultSummary);
        self::assertNull($fallback->decision->confidence);

        $skipped = $decisionStepsBySite[AgentDecisionModelSettings::SITE_REASONING_EFFORT];
        self::assertSame(AgentTraceDecision::STATUS_SKIPPED, $skipped->decision->status);
        self::assertSame(AgentTraceDecision::ENGINE_RULE, $skipped->decision->engine);
        self::assertSame('Rule · precondition', $skipped->decision->engineLabel);
        self::assertNull($skipped->decision->modelName, 'a rule asked no model');
        self::assertSame('effort medium (not asked)', $skipped->decision->resultSummary);

        $deterministic = $decisionStepsBySite[AgentDecisionModelSettings::SITE_PLAN_ITEM];
        self::assertSame(AgentTraceDecision::ENGINE_RULE, $deterministic->decision->engine);
        self::assertSame(AgentTraceDecision::STATUS_APPLIED, $deterministic->decision->status);
        self::assertSame('preloaded Reports.Monthly for the next plan item', $deterministic->decision->resultSummary);
        self::assertSame('Reports.Monthly', $deterministic->decision->subject);

        $eviction = $decisionStepsBySite[AIConversationTurnEvent::KIND_EVICTION];
        self::assertSame('Skill eviction', $eviction->decision->siteLabel, 'a recorded event that is no decision site is told by its kind');
        self::assertSame(AgentTraceDecision::STATUS_APPLIED, $eviction->decision->status);
        self::assertSame('evicted Core.Maps (stale)', $eviction->decision->resultSummary);

        $hostSite = $decisionStepsBySite['hostOwnCheck'];
        self::assertSame('Host own check', $hostSite->decision->siteLabel, 'a site the package does not know reads as its id in words');
        self::assertSame('verdict duplicate', $hostSite->decision->resultSummary);
    }

    public function testTheDecisionLogGivesInputAndOutputAndTellsTheSitesThatWriteNoEvent(): void
    {
        $conversation = $this->buildConversation();
        $conversation->agentWorkingState = new AgentWorkingState();
        $conversation->agentWorkingState->decisions = [
            $this->buildDecisionRecord(AgentDecisionModelSettings::SITE_REPLY_LANGUAGE, 0, 'jev', true, ['languageCode' => 'de', 'source' => 'WRITTEN', 'configuredLanguageCode' => 'en'], ['ownerWords' => 'Bitte prüfe die Zahlen'], ['written' => ['choice' => 'de', 'confidence' => 0.99]]),
            $this->buildDecisionRecord(AgentDecisionModelSettings::SITE_PLAN_DYNAMICS, 0, 'jev', true, ['band' => 'required'], ['ownerMessage' => 'Bearer ' . self::SECRET . ' and three reports'], ['needsWorkingPlan' => 0.91]),
            $this->buildDecisionRecord(AgentDecisionModelSettings::SITE_REPLY_LANGUAGE, 4, 'fallback:breaker', false, ['languageCode' => 'en', 'source' => 'CONFIG', 'configuredLanguageCode' => 'en'], null, null),
        ];
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Bitte prüfe die Zahlen'), $this->buildAssistantAnswer(2, 1, 'Erledigt')];
        $requestEvent = $this->buildDecisionEvent(20, 'turnStart', ['sites' => ['planDynamics', 'replyLanguage'], 'batchId' => 'batch-7', 'modelVersion' => 'decision-model-1.13.2'], 327, null, AIConversationTurnEvent::KIND_REQUEST);
        $traceService->fixtureTurnEvents = [
            $requestEvent,
            $this->buildDecisionEvent(21, AgentDecisionModelSettings::SITE_PLAN_DYNAMICS, ['decidedBy' => 'jev', 'mode' => 'on', 'applied' => true, 'needsWorkingPlanProbability' => 0.91, 'band' => 'required'], 327),
        ];

        $debugTraces = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG));
        $decisionSteps = array_values(array_filter($debugTraces->getElements()[0]->steps->getElements(), static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_DECISION));

        self::assertCount(2, $decisionSteps, 'one step per decision; the request itself is no step, and the record of another owner message belongs to no row of this turn');
        $stepsBySite = [];
        foreach ($decisionSteps as $decisionStep) {
            $stepsBySite[$decisionStep->decision->site] = $decisionStep;
        }
        $planStep = $stepsBySite[AgentDecisionModelSettings::SITE_PLAN_DYNAMICS];
        self::assertSame('e21', $planStep->stepId);
        self::assertSame('plan first · P 0.91', $planStep->decision->resultSummary);
        self::assertTrue($planStep->decision->hasStoredInput);
        self::assertStringContainsString('three reports', (string)$planStep->decision->inputJson);
        self::assertStringNotContainsString(self::SECRET, (string)$planStep->decision->inputJson, 'what was sent passes the secret shortener');
        self::assertFalse($planStep->decision->isInputCut);
        self::assertSame('{"needsWorkingPlan":0.91}', $planStep->decision->outputJson);
        self::assertStringContainsString('"type":"noul"', (string)$planStep->decision->questionsJson);
        self::assertSame('batch-7', $planStep->decision->requestId, 'the request of the turn start names its id and the version that answered');
        self::assertSame('decision-model-1.13.2', $planStep->decision->modelVersion);

        $languageStep = $stepsBySite[AgentDecisionModelSettings::SITE_REPLY_LANGUAGE];
        self::assertSame('d0.replyLanguage.1', $languageStep->stepId);
        self::assertSame('Reply language', $languageStep->decision->siteLabel);
        self::assertSame(AgentTraceDecision::STATUS_APPLIED, $languageStep->decision->status);
        self::assertSame('de (written by the owner)', $languageStep->decision->resultSummary);
        self::assertSame('Reply language · applied', $languageStep->line);
        self::assertSame(0, $languageStep->messageIndex);
        self::assertSame(AIConversationTurnEvent::KIND_DECISION, $languageStep->eventKind);
        self::assertStringContainsString('Bitte prüfe die Zahlen', (string)$languageStep->decision->inputJson);

        $stepsLevel = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS));
        self::assertSame([AgentTraceStep::KIND_THINKING], array_map(static fn (AgentTraceStep $step): string => $step->kind, $stepsLevel->getElements()[0]->steps->getElements()));
        $serializedStepsLevel = json_encode($stepsLevel->toObject());
        self::assertStringNotContainsString('"decision"', $serializedStepsLevel);
        self::assertStringNotContainsString('inputJson', $serializedStepsLevel);
        self::assertStringNotContainsString('three reports', $serializedStepsLevel);
    }

    public function testTheDurationOfARequestSeveralDecisionsSharedStandsOnceAndADecisionOfItsOwnKeepsItsDuration(): void
    {
        $conversation = $this->buildConversation();
        $conversation->agentWorkingState = new AgentWorkingState();
        $conversation->agentWorkingState->decisions = [
            $this->buildDecisionRecord(AgentDecisionModelSettings::SITE_REPLY_LANGUAGE, 0, 'jev', true, ['languageCode' => 'de', 'source' => 'WRITTEN', 'configuredLanguageCode' => 'en'], null, null),
        ];
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Bitte prüfe die Zahlen'), $this->buildAssistantAnswer(2, 1, 'Erledigt')];
        $traceService->fixtureTurnEvents = [
            $this->buildDecisionEvent(20, 'turnStart', ['sites' => ['planDynamics', 'replyLanguage', 'skillPreload'], 'batchId' => 'batch-7'], 327, null, AIConversationTurnEvent::KIND_REQUEST),
            $this->buildDecisionEvent(21, AgentDecisionModelSettings::SITE_PLAN_DYNAMICS, ['decidedBy' => 'jev', 'mode' => 'on', 'applied' => true, 'band' => 'required'], 327),
            $this->buildDecisionEvent(22, AgentDecisionModelSettings::SITE_SKILL_PRELOAD, ['decidedBy' => 'jev', 'mode' => 'on', 'applied' => true], 327),
            // a site asked on its own: its duration is its own
            $this->buildDecisionEvent(23, AgentDecisionModelSettings::SITE_REASONING_EFFORT, ['decidedBy' => 'jev', 'mode' => 'on', 'applied' => true], 41),
        ];

        $debugTraces = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG));
        $durationsBySite = [];
        $sharedCountsBySite = [];
        foreach ($debugTraces->getElements()[0]->steps->getElements() as $step) {
            if ($step->kind === AgentTraceStep::KIND_DECISION) {
                $durationsBySite[$step->decision->site] = $step->durationMs;
                $sharedCountsBySite[$step->decision->site] = $step->decision->sharedRequestDecisionCount;
            }
        }

        $sharedSites = [AgentDecisionModelSettings::SITE_PLAN_DYNAMICS, AgentDecisionModelSettings::SITE_SKILL_PRELOAD, AgentDecisionModelSettings::SITE_REPLY_LANGUAGE];
        $sharedDurations = array_map(static fn (string $site): ?int => $durationsBySite[$site] ?? null, $sharedSites);
        self::assertSame([327], array_values(array_filter($sharedDurations, static fn (?int $durationMs): bool => $durationMs !== null)), 'the request\'s duration stands on one of its decisions only');
        self::assertSame([3, 3, 3], array_map(static fn (string $site): ?int => $sharedCountsBySite[$site] ?? null, $sharedSites), 'each decision of the request says how many shared it');
        self::assertSame(41, $durationsBySite[AgentDecisionModelSettings::SITE_REASONING_EFFORT]);
        self::assertNull($sharedCountsBySite[AgentDecisionModelSettings::SITE_REASONING_EFFORT]);
    }

    public function testALongDecisionInputIsCutAtTheCapAndSaysSo(): void
    {
        $cappedJson = AgentTraceDecision::encodeCapped(['state' => str_repeat('x', AgentTraceDecision::JSON_MAX_CHARS + 100)]);

        self::assertTrue($cappedJson->isCut);
        self::assertSame(AgentTraceDecision::JSON_MAX_CHARS, mb_strlen((string)$cappedJson->json));
        $noValue = AgentTraceDecision::encodeCapped(null);
        self::assertNull($noValue->json);
        self::assertNull($noValue->isCut);
    }

    public function testEveryDecisionStatusIsDerivedFromTheStoredStamp(): void
    {
        self::assertSame(AgentTraceDecision::STATUS_APPLIED, AgentTraceDecision::resolveStatus('jev', true, 'on'));
        self::assertSame(AgentTraceDecision::STATUS_APPLIED, AgentTraceDecision::resolveStatus('anchor', true, 'on'));
        self::assertSame(AgentTraceDecision::STATUS_DECIDED, AgentTraceDecision::resolveStatus('jev', false, 'on'));
        self::assertSame(AgentTraceDecision::STATUS_SHADOW, AgentTraceDecision::resolveStatus('shadow', false, null));
        self::assertSame(AgentTraceDecision::STATUS_SHADOW, AgentTraceDecision::resolveStatus(null, false, 'shadow'));
        self::assertSame(AgentTraceDecision::STATUS_FALLBACK, AgentTraceDecision::resolveStatus('fallback:breaker', false, 'on'));
        self::assertSame(AgentTraceDecision::STATUS_FALLBACK, AgentTraceDecision::resolveStatus('fallback:error', true, 'on'), 'a fallback is a fallback whatever was stamped beside it');
        self::assertSame(AgentTraceDecision::STATUS_SKIPPED, AgentTraceDecision::resolveStatus('precondition', false, 'on'));
        self::assertSame(AgentTraceDecision::STATUS_DECIDED, AgentTraceDecision::resolveStatus(null, false, 'on'));
        self::assertSame(AgentTraceDecision::ENGINE_DECISION_MODEL, AgentTraceDecision::resolveEngine('shadow'));
        self::assertSame(AgentTraceDecision::ENGINE_DEFAULT, AgentTraceDecision::resolveEngine('fallback:refused'));
        self::assertSame(AgentTraceDecision::ENGINE_RULE, AgentTraceDecision::resolveEngine('platform'));
        self::assertSame(AgentTraceDecision::ENGINE_RULE, AgentTraceDecision::resolveEngine(null));
        self::assertSame(AgentTraceDecision::ENGINE_RULE, AgentTraceDecision::resolveEngine('code:firstStall'));
        self::assertSame('Rule · first stall', AgentTraceDecision::describeRule('code:firstStall'), 'a decision the code of the loop took names its rule');
        self::assertSame('Rule · precondition', AgentTraceDecision::describeRule('precondition'));
        self::assertSame('Rule', AgentTraceDecision::describeRule(null));
    }

    public function testAnOlderDecisionPayloadWithoutTheKnownKeysStillBecomesAStep(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Hello'), $this->buildAssistantAnswer(2, 1, 'Hi')];
        $emptyPayloadEvent = $this->buildDecisionEvent(31, AgentDecisionModelSettings::SITE_TURN_CLOSING, [], null);
        $traceService->fixtureTurnEvents = [
            $emptyPayloadEvent,
            $this->buildDecisionEvent(32, AgentDecisionModelSettings::SITE_SKILL_PRELOAD, ['chosen' => ['Reports.Monthly']], null),
            $this->buildDecisionEvent(33, AgentDecisionModelSettings::SITE_REPLY_LANGUAGE, ['decidedBy' => 'jev'], null),
        ];

        $turn = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))->getElements()[0];
        $decisionSteps = array_values(array_filter($turn->steps->getElements(), static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_DECISION));

        self::assertCount(3, $decisionSteps);
        self::assertSame(AgentTraceDecision::STATUS_DECIDED, $decisionSteps[0]->decision->status);
        self::assertSame('answer accepted', $decisionSteps[0]->decision->resultSummary);
        self::assertNull($decisionSteps[0]->decision->outcomeJson, 'an empty payload has no consequence to show');
        self::assertSame('no preload', $decisionSteps[1]->decision->resultSummary);
        self::assertSame('decided', $decisionSteps[2]->decision->resultSummary, 'a reply language without a language reads as its status');
    }

    public function testAModelCallCarriesItsRequestDetailAndTheMessageToAskTheContextCompositionWith(): void
    {
        $firstCall = $this->buildToolCallMessage(2, 1, 'searchServiceAreas', ['query' => 'bakery'], 'two areas');
        $firstCall->toolCall->deliveredThroughCallTool = true;
        $firstCall->inputTokens = 23592;
        $firstCall->outputTokens = 36;
        $firstCall->cachedInputTokens = 11796;
        $firstCall->cacheWriteTokens = 400;
        $firstCall->costInUSD = 0.0059;
        $firstCall->aiModelName = 'PROVIDER.MODEL_SIX_LARGE';
        $requestSnapshot = new RequestSnapshot();
        $requestSnapshot->modelName = 'PROVIDER.MODEL_SIX_LARGE';
        $requestSnapshot->reasoningEffort = 'medium';
        $requestSnapshot->wireApi = 'responses';
        $requestSnapshot->wireReasoningTokens = 64;
        $requestSnapshot->toolDelivery = 'callTool';
        $requestSnapshot->skillLoadingStrategy = 'appendOnly';
        $requestSnapshot->loopStepOverheadMs = ['preCall' => 12, 'schemas' => 40, 'egress' => 1257, 'wire' => 3];
        $requestSnapshot->modelCallRetriesJson = json_encode([['attempt' => 1, 'reason' => 'timeout']]);
        $requestSnapshot->sentPayloadJson = '{"model":"x"}';
        $firstCall->requestSnapshot = $requestSnapshot;
        $secondToolCallOfTheSameCall = $this->buildToolCallMessage(3, 2, 'listRows', [], 'rows');
        $answer = $this->buildAssistantAnswer(4, 3, 'Found two areas');
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Find areas'), $firstCall, $secondToolCallOfTheSameCall, $answer];
        $conversation = $this->buildConversation();

        $debugTurn = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))->getElements()[0];
        $modelCallSteps = array_values(array_filter($debugTurn->steps->getElements(), static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_MODEL_CALL));

        self::assertCount(2, $modelCallSteps);
        $firstModelCall = $modelCallSteps[0]->modelCall;
        self::assertSame(2, $firstModelCall->contextMessageId, 'the row that carries the usage of the call is the one to ask the composition with');
        self::assertSame($modelCallSteps[0]->messageId, $firstModelCall->contextMessageId);
        self::assertSame(1, $firstModelCall->callNumberInTurn);
        self::assertSame(1257, $firstModelCall->durationMs);
        self::assertSame(23592, $firstModelCall->contextTokens);
        self::assertSame(50.0, $firstModelCall->cachePercent);
        self::assertSame(400, $firstModelCall->cacheWriteTokens);
        self::assertSame(64, $firstModelCall->reasoningTokens);
        self::assertSame(2, $firstModelCall->toolCallCount);
        self::assertSame(['searchServiceAreas', 'listRows'], $firstModelCall->toolNames, 'the real tool, also through call_tool');
        self::assertFalse($firstModelCall->producedAnswerText);
        self::assertSame(AgentTraceModelCall::STOP_REASON_TOOL_CALLS, $firstModelCall->stopReason);
        self::assertSame('callTool', $firstModelCall->toolDelivery);
        self::assertSame('appendOnly', $firstModelCall->skillLoadingStrategy);
        self::assertSame(['preCall' => 12, 'schemas' => 40, 'egress' => 1257, 'wire' => 3], $firstModelCall->loopOverheadPartsMs);
        self::assertSame(1, $firstModelCall->retryCount);
        self::assertTrue($firstModelCall->hasStoredPayload);
        self::assertSame('MODEL SIX LARGE', $modelCallSteps[0]->modelLabel);
        self::assertSame(64, $modelCallSteps[0]->reasoningTokens);
        $secondModelCall = $modelCallSteps[1]->modelCall;
        self::assertSame(4, $secondModelCall->contextMessageId);
        self::assertSame(2, $secondModelCall->callNumberInTurn);
        self::assertSame(0, $secondModelCall->toolCallCount);
        self::assertTrue($secondModelCall->producedAnswerText);
        self::assertSame(AgentTraceModelCall::STOP_REASON_ANSWER, $secondModelCall->stopReason);
        self::assertNull($secondModelCall->retryCount);

        $stepsLevel = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS));
        $thinkingStep = $stepsLevel->getElements()[0]->steps[0];
        self::assertSame(AgentTraceStep::KIND_THINKING, $thinkingStep->kind);
        self::assertSame('MODEL SIX LARGE', $thinkingStep->modelLabel);
        self::assertSame(1257, $thinkingStep->durationMs);
        self::assertSame(64, $thinkingStep->reasoningTokens);
        self::assertNull($thinkingStep->modelCall);
        $serializedStepsLevel = json_encode($stepsLevel->toObject());
        self::assertStringNotContainsString('contextMessageId', $serializedStepsLevel);
        self::assertStringNotContainsString('PROVIDER.MODEL_SIX_LARGE', $serializedStepsLevel);
        self::assertStringNotContainsString('toolPackageName', $serializedStepsLevel);
    }

    public function testAModelCallCarriesTheReadableThinkingOfItsStoredReasoningItemsAtBothLevels(): void
    {
        $answer = $this->buildAssistantAnswer(2, 1, '360 km, 40 km short');
        $answer->aiModelName = 'ANTHROPIC.CLAUDE_OPUS_5_5';
        $requestSnapshot = new RequestSnapshot();
        $requestSnapshot->wireReasoningApi = 'messages';
        $requestSnapshot->wireReasoningItemsJson = json_encode([
            ['type' => 'thinking', 'thinking' => "I'm checking the arithmetic: 30 × 12 = 360 km, api_key=" . self::SECRET, 'signature' => 'sig'],
            ['type' => 'redacted_thinking', 'data' => 'xyz'],
        ]);
        $answer->requestSnapshot = $requestSnapshot;
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'How far?'), $answer];

        $thinkingStep = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS))->getElements()[0]->steps[0];
        self::assertSame(AgentTraceStep::KIND_THINKING, $thinkingStep->kind);
        self::assertStringStartsWith("I'm checking the arithmetic: 30 × 12 = 360 km", (string)$thinkingStep->thinkingSummary);
        self::assertStringNotContainsString(self::SECRET, (string)$thinkingStep->thinkingSummary);
        self::assertFalse($thinkingStep->isThinkingSummaryCut);
        $modelCallStep = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))->getElements()[0]->steps[0];
        self::assertSame(AgentTraceStep::KIND_MODEL_CALL, $modelCallStep->kind);
        self::assertSame($thinkingStep->thinkingSummary, $modelCallStep->thinkingSummary);

        // a Responses reasoning summary and Chat Completions details read the same way; encrypted reasoning alone reads as none
        self::assertSame('Plan the query.' . "\n\n" . 'Then answer.', AgentTraceStep::readThinkingSummaryOfReasoningItems('responses', (string)json_encode([
            ['type' => 'reasoning', 'summary' => [['type' => 'summary_text', 'text' => 'Plan the query.'], ['type' => 'summary_text', 'text' => 'Then answer.']], 'encrypted_content' => 'x'],
        ])));
        self::assertSame('Short reasoning', AgentTraceStep::readThinkingSummaryOfReasoningItems('chatCompletions', (string)json_encode([
            ['type' => 'reasoning.encrypted', 'data' => 'x'], ['type' => 'reasoning.summary', 'summary' => 'Short reasoning'],
        ])));
        self::assertNull(AgentTraceStep::readThinkingSummaryOfReasoningItems('responses', (string)json_encode([['type' => 'reasoning', 'summary' => [], 'encrypted_content' => 'x']])));
        self::assertNull(AgentTraceStep::readThinkingSummaryOfReasoningItems(null, null));
    }

    public function testASkillLoadTellsWhatWasLoadedByWhichCause(): void
    {
        $firstCall = $this->buildAssistantAnswer(2, 1, 'Let me load the report skill');
        $firstCall->loadedCapabilities = LoadedCapabilities::fromCanonicalEntries([
            ['name' => 'Core.Basics', 'type' => LoadedCapability::TYPE_SKILL, 'residentTokens' => 300, 'isAlwaysLoaded' => true, 'source' => LoadedCapability::SOURCE_STRUCTURAL],
            ['name' => 'findThing', 'type' => LoadedCapability::TYPE_TOOL, 'parentSkillNames' => ['Core.Basics'], 'residentTokens' => 120],
            ['name' => 'Agent.Shell', 'type' => LoadedCapability::TYPE_SKILL, 'residentTokens' => 835, 'source' => LoadedCapability::SOURCE_DECISION_MODEL],
        ]);
        $loadCall = $this->buildToolCallMessage(3, 2, LoadSkillsTool::NAME, ['skill_names' => ['Reports.Monthly', 'core.basics', 'Reports.Unknown']], 'Skills loaded; their tools are now available. NOT loaded: Reports.Unknown is no skill you can load here.');
        $loadCall->inputTokens = 500;
        $loadCall->loadedCapabilities = LoadedCapabilities::fromCanonicalEntries([
            ['name' => 'Core.Basics', 'type' => LoadedCapability::TYPE_SKILL, 'residentTokens' => 300, 'isAlwaysLoaded' => true, 'source' => LoadedCapability::SOURCE_STRUCTURAL],
            ['name' => 'findThing', 'type' => LoadedCapability::TYPE_TOOL, 'parentSkillNames' => ['Core.Basics'], 'residentTokens' => 120],
            ['name' => 'Agent.Shell', 'type' => LoadedCapability::TYPE_SKILL, 'residentTokens' => 835, 'source' => LoadedCapability::SOURCE_DECISION_MODEL],
            ['name' => 'Reports.Monthly', 'type' => LoadedCapability::TYPE_SKILL, 'residentTokens' => 800, 'source' => LoadedCapability::SOURCE_MODEL],
            ['name' => 'buildReport', 'type' => LoadedCapability::TYPE_TOOL, 'parentSkillNames' => ['Reports.Monthly'], 'residentTokens' => 200],
            ['name' => 'Reports.Monthly.Charts', 'type' => LoadedCapability::TYPE_SKILL, 'residentTokens' => 150, 'source' => LoadedCapability::SOURCE_DECISION_MODEL],
        ]);
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Report'), $firstCall, $loadCall];
        $conversation = $this->buildConversation();

        $debugTurn = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))->getElements()[0];
        $skillLoadSteps = array_values(array_filter($debugTurn->steps->getElements(), static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_SKILL_LOAD));

        self::assertSame(['m2.preload', 'm3.preload', 'm3.call'], array_map(static fn (AgentTraceStep $step): string => (string)$step->stepId, $skillLoadSteps));
        $preloadAtTheFirstCall = $skillLoadSteps[0];
        self::assertSame(AgentTraceSkillLoad::CAUSE_PRELOAD, $preloadAtTheFirstCall->skillLoad->cause);
        self::assertTrue($preloadAtTheFirstCall->isSilent);
        self::assertNull($preloadAtTheFirstCall->toolName);
        self::assertSame(2, $preloadAtTheFirstCall->skillLoad->loadedCount, 'before the first row of a conversation nothing is loaded');
        $causeByName = [];
        foreach ($preloadAtTheFirstCall->skillLoad->skills as $skillLoadEntry) {
            $causeByName[$skillLoadEntry->name] = $skillLoadEntry->cause;
        }
        self::assertSame(['Core.Basics' => AgentTraceSkillLoadEntry::CAUSE_ALWAYS_LOADED, 'Agent.Shell' => AgentTraceSkillLoadEntry::CAUSE_DECISION_MODEL], $causeByName);
        self::assertSame(420, $preloadAtTheFirstCall->skillLoad->skills[0]->residentTokensWithTools);
        self::assertSame('findThing', $preloadAtTheFirstCall->skillLoad->skills[0]->tools[0]->name);
        self::assertSame('Loaded without a call: Core.Basics (always loaded), Agent.Shell (decision model)', $preloadAtTheFirstCall->line);

        $preloadBesideTheLoadCall = $skillLoadSteps[1];
        self::assertSame(['Reports.Monthly.Charts'], array_map(static fn (AgentTraceSkillLoadEntry $entry): string => $entry->name, $preloadBesideTheLoadCall->skillLoad->skills->getElements()), 'what the call of the row asked for is told on the call');

        $loadCallStep = $skillLoadSteps[2];
        self::assertSame(LoadSkillsTool::NAME, $loadCallStep->toolName);
        self::assertSame(AgentTraceSkillLoad::CAUSE_MODEL, $loadCallStep->skillLoad->cause);
        self::assertSame(['Reports.Monthly', 'core.basics', 'Reports.Unknown'], $loadCallStep->skillLoad->requestedNames);
        self::assertSame(1, $loadCallStep->skillLoad->loadedCount);
        self::assertSame(1, $loadCallStep->skillLoad->notLoadedCount);
        $entriesByName = [];
        foreach ($loadCallStep->skillLoad->skills as $skillLoadEntry) {
            $entriesByName[$skillLoadEntry->name] = $skillLoadEntry;
        }
        self::assertSame(AgentTraceSkillLoadEntry::OUTCOME_LOADED, $entriesByName['Reports.Monthly']->outcome);
        self::assertSame(AgentTraceSkillLoadEntry::CAUSE_MODEL, $entriesByName['Reports.Monthly']->cause);
        self::assertSame(1000, $entriesByName['Reports.Monthly']->residentTokensWithTools);
        self::assertSame('buildReport', $entriesByName['Reports.Monthly']->tools[0]->name);
        self::assertSame(AgentTraceSkillLoadEntry::OUTCOME_ALREADY_LOADED, $entriesByName['Core.Basics']->outcome, 'a name is found whatever its case');
        self::assertSame(AgentTraceSkillLoadEntry::CAUSE_ALWAYS_LOADED, $entriesByName['Core.Basics']->cause);
        self::assertSame(AgentTraceSkillLoadEntry::OUTCOME_NOT_LOADED, $entriesByName['Reports.Unknown']->outcome);
        self::assertNull($entriesByName['Reports.Unknown']->cause);
        self::assertStringStartsWith('NOT loaded: Reports.Unknown is no skill', (string)$loadCallStep->skillLoad->notLoadedText);

        $modelCallSteps = array_values(array_filter($debugTurn->steps->getElements(), static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_MODEL_CALL));
        self::assertSame(AgentTraceSkillLoadEntry::CAUSE_DECISION_MODEL, $modelCallSteps[0]->loadedSkills[1]->cause, 'the loaded skills of a model call name their cause too');

        $stepsLevel = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS));
        $stepsLevelSkillLoads = array_values(array_filter($stepsLevel->getElements()[0]->steps->getElements(), static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_SKILL_LOAD));
        self::assertCount(1, $stepsLevelSkillLoads, 'a load without a call is a DEBUG step');
        self::assertSame(AgentTraceSkillLoad::CAUSE_MODEL, $stepsLevelSkillLoads[0]->skillLoad->cause);
        self::assertSame(1, $stepsLevelSkillLoads[0]->skillLoad->loadedCount);
        self::assertSame(1, $stepsLevelSkillLoads[0]->skillLoad->notLoadedCount);
        self::assertNull($stepsLevelSkillLoads[0]->skillLoad->skills);
        self::assertNull($stepsLevelSkillLoads[0]->skillLoad->requestedNames);
        self::assertNull($stepsLevelSkillLoads[0]->skillLoad->notLoadedText);
        self::assertStringNotContainsString('Reports.Monthly', json_encode($stepsLevel->toObject()), 'the names of skills stay at the DEBUG level');
    }

    public function testACompactionStepCarriesItsSizesAndALine(): void
    {
        $ownerMessage = $this->buildOwnerMessage(50, 44, 'Go on');
        $answer = $this->buildAssistantAnswer(51, 45, 'Going on');
        $compactionNode = AIConversationCompactionNode::newInstance();
        $compactionNode->id = 9;
        $compactionNode->aiConversationId = 7;
        $compactionNode->level = 0;
        $compactionNode->coveredFromMessageIndex = 3;
        $compactionNode->coveredToMessageIndex = 44;
        $compactionNode->coveredMessageCount = 42;
        $compactionNode->coveredTokens = 18200;
        $compactionNode->summaryTokens = 1150;
        $compactionNode->aiModelName = 'PROVIDER.SUMMARY_MODEL';
        $compactionNode->fromRawMessages = true;
        $compactionNode->summaryText = 'The owner asked for reports; api_key=' . self::SECRET;
        $compactionNode->changeHistory = new ChangeHistory();
        $compactionNode->changeHistory->createdTime = DateTime::fromTimestamp(self::TURN_START_TIMESTAMP + 5);
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$ownerMessage, $answer];
        $traceService->fixtureCompactionNodes = [$compactionNode];

        $turn = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))->getElements()[0];
        $compactionSteps = array_values(array_filter($turn->steps->getElements(), static fn (AgentTraceStep $step): bool => $step->kind === AgentTraceStep::KIND_COMPACTION));

        self::assertCount(1, $compactionSteps);
        $compactionStep = $compactionSteps[0];
        self::assertSame('c9', $compactionStep->stepId);
        self::assertSame(1, $compactionStep->turnNumber);
        self::assertSame(9, $compactionStep->compaction->compactionNodeId);
        self::assertSame(18200, $compactionStep->compaction->coveredTokens);
        self::assertSame(1150, $compactionStep->compaction->summaryTokens);
        self::assertSame(17050, $compactionStep->compaction->savedTokens);
        self::assertSame(93.7, $compactionStep->compaction->compressionPercent);
        self::assertSame(42, $compactionStep->compaction->coveredMessageCount);
        self::assertSame('PROVIDER.SUMMARY_MODEL', $compactionStep->compaction->modelName);
        self::assertSame('Compacted 42 messages (#3–#44): 18,200 → 1,150 tokens', $compactionStep->line);
        self::assertStringContainsString('asked for reports', (string)$compactionStep->compaction->summaryText);
        self::assertStringNotContainsString(self::SECRET, (string)$compactionStep->compaction->summaryText);
    }

    public function testEveryStepHasAStableIdAndItsTurnNumber(): void
    {
        $loadedCapabilities = LoadedCapabilities::fromCanonicalEntries([
            ['name' => 'Core.Basics', 'type' => LoadedCapability::TYPE_SKILL, 'residentTokens' => 300, 'isAlwaysLoaded' => true],
        ]);
        $toolCall = $this->buildToolCallMessage(2, 1, 'searchServiceAreas', ['query' => 'bakery'], 'two areas');
        $toolCall->inputTokens = 400;
        $toolCall->loadedCapabilities = $loadedCapabilities;
        $errorRow = new AIConversationMessage();
        $errorRow->id = 3;
        $errorRow->indexInConversation = 2;
        $errorRow->role = AIConversationMessage::ROLE_SYSTEM;
        $errorRow->authorType = AIConversationMessage::AUTHOR_AGENT;
        $errorRow->messageType = AIConversationMessage::MESSAGE_ERROR;
        $errorRow->signalSource = 'AI_MODEL_TIMEOUT';
        $errorRow->message = 'The model did not answer in time';
        $signalRow = new AIConversationMessage();
        $signalRow->id = 4;
        $signalRow->indexInConversation = 3;
        $signalRow->role = AIConversationMessage::ROLE_SYSTEM;
        $signalRow->authorType = AIConversationMessage::AUTHOR_AGENT;
        $signalRow->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $signalRow->signalSource = 'notARegisteredSource';
        $signalRow->message = "[SIGNAL:plan] Start WITHOUT a task plan.\nIf the data shows several things, create the plan then.";
        $answer = $this->buildAssistantAnswer(5, 4, "Here it is\n\n```widget\n{\"type\":\"RideCard\",\"title\":\"Morning ride\",\"summary\":\"42 km along the river\",\"rideId\":12}\n```");
        $secondOwnerMessage = $this->buildOwnerMessage(6, 5, 'Thanks');
        $secondAnswer = $this->buildAssistantAnswer(7, 6, 'You are welcome');
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Find areas'), $toolCall, $errorRow, $signalRow, $answer, $secondOwnerMessage, $secondAnswer];
        $traceService->fixtureTurnEvents = [$this->buildDecisionEvent(41, AgentDecisionModelSettings::SITE_TURN_START_LINE, ['decidedBy' => 'jev', 'applied' => true, 'wouldAnnounce' => true], 300)];
        $conversation = $this->buildConversation();

        $debugTraces = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG));
        $stepIdsByKind = [];
        $allStepIds = [];
        foreach ($debugTraces->getElements() as $turn) {
            foreach ($turn->steps as $step) {
                self::assertSame($turn->turnNumber, $step->turnNumber);
                self::assertNotNull($step->stepId, 'a step of kind ' . $step->kind . ' has an id');
                $stepIdsByKind[$step->kind][] = $step->stepId;
                $allStepIds[] = $step->stepId;
            }
        }
        self::assertSame(count($allStepIds), count(array_unique($allStepIds)), 'an id names one step of the conversation');
        self::assertSame(['e41'], $stepIdsByKind[AgentTraceStep::KIND_DECISION]);
        self::assertSame(['m2.preload'], $stepIdsByKind[AgentTraceStep::KIND_SKILL_LOAD]);
        self::assertSame(['m2.model', 'm5.model', 'm7.model'], $stepIdsByKind[AgentTraceStep::KIND_MODEL_CALL]);
        self::assertSame(['m2.call'], $stepIdsByKind[AgentTraceStep::KIND_TOOL_CALL]);
        self::assertSame(['m3.error'], $stepIdsByKind[AgentTraceStep::KIND_ERROR]);
        self::assertSame(['m4.signal'], $stepIdsByKind[AgentTraceStep::KIND_SIGNAL]);
        self::assertSame(['m5.widget0'], $stepIdsByKind[AgentTraceStep::KIND_WIDGET]);

        $stepsOfFirstTurn = $debugTraces->getElements()[0]->steps;
        $stepsById = [];
        foreach ($stepsOfFirstTurn as $step) {
            $stepsById[$step->stepId] = $step;
        }
        self::assertSame('ai model timeout', $stepsById['m3.error']->errorKind);
        self::assertTrue($stepsById['m3.error']->wasRetried, 'the turn went on with a model call after the error');
        self::assertSame('plan', $stepsById['m4.signal']->signalKind);
        self::assertSame('[SIGNAL:plan] Start WITHOUT a task plan.', $stepsById['m4.signal']->line);
        self::assertFalse($stepsById['m4.signal']->isSignalTextCut);
        self::assertSame(mb_strlen((string)$signalRow->message), $stepsById['m4.signal']->signalTextChars);
        self::assertSame('Morning ride', $stepsById['m5.widget0']->widget->title);
        self::assertSame('42 km along the river', $stepsById['m5.widget0']->widget->summary);
        self::assertSame(['type', 'title', 'summary', 'rideId'], $stepsById['m5.widget0']->widget->fieldNames);

        // the same rows again, and a newer window: an id stays the id of its step
        $secondRead = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG));
        self::assertSame($allStepIds, $this->collectStepIds($secondRead));
        $onlyTheNewestTurn = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG, afterMessageIndex: 5));
        self::assertSame(['m7.model'], $this->collectStepIds($onlyTheNewestTurn));
        self::assertSame(2, $onlyTheNewestTurn->getElements()[0]->steps[0]->turnNumber);

        $stepsLevelIds = $this->collectStepIds($traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS)));
        self::assertSame(['m2.model', 'm2.call', 'm3.error', 'm5.model', 'm5.widget0', 'm7.model'], $stepsLevelIds, 'a step keeps its id at both levels');
    }

    public function testATaskPlanStepListsTheItemsWithTheirStates(): void
    {
        $planCall = $this->buildToolCallMessage(2, 1, TaskPlan::PLAN_TOOL_NAMES[0], ['items' => []], 'Plan saved');
        $taskPlan = new TaskPlan();
        $taskPlan->title = 'March reports';
        $taskPlan->items = new TaskPlanItems();
        $firstItem = new TaskPlanItem();
        $firstItem->key = '1';
        $firstItem->text = 'Collect the numbers';
        $firstItem->status = TaskPlanItem::STATUS_DONE;
        $secondItem = new TaskPlanItem();
        $secondItem->key = '2';
        $secondItem->text = 'Write the report with api_key=' . self::SECRET;
        $secondItem->status = TaskPlanItem::STATUS_OPEN;
        $taskPlan->items->add($firstItem);
        $taskPlan->items->add($secondItem);
        $planCall->taskPlanSnapshot = $taskPlan;
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Plan the reports'), $planCall];

        $planStep = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of())->getElements()[0]->steps[0];

        self::assertSame(AgentTraceStep::KIND_TASK_PLAN, $planStep->kind);
        self::assertSame('m2.call', $planStep->stepId);
        self::assertCount(2, $planStep->taskPlanItems);
        self::assertSame('1', $planStep->taskPlanItems[0]->key);
        self::assertSame('1', $planStep->taskPlanItems[0]->numberPath);
        self::assertSame(0, $planStep->taskPlanItems[0]->depth);
        self::assertSame('Collect the numbers', $planStep->taskPlanItems[0]->title);
        self::assertSame(TaskPlanItem::STATUS_DONE, $planStep->taskPlanItems[0]->status);
        self::assertSame(TaskPlanItem::STATUS_OPEN, $planStep->taskPlanItems[1]->status);
        self::assertStringNotContainsString(self::SECRET, $planStep->taskPlanItems[1]->title);
    }

    public function testAWritingCallCarriesItsRecordChangesAtTheStepsLevel(): void
    {
        $writeCall = $this->buildToolCallMessage(2, 1, 'updateTicket', ['ticketId' => 7], 'Ticket updated');
        $recordChange = ToolCallRecordChange::forRecord(ToolCallRecordChange::OPERATION_CHANGED, 'Tickets', 7);
        $recordChange->addFieldChange(ToolCallFieldChange::of('status', 'OPEN', 'SOLVED'));
        $recordChanges = new ToolCallRecordChanges();
        $recordChanges->addRecordChange($recordChange);
        $writeCall->toolCall->recordChanges = $recordChanges;
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Close the ticket'), $writeCall];

        $stepsLevel = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS));
        $writeStep = $stepsLevel->getElements()[0]->steps[0];

        self::assertSame(AgentTraceStep::KIND_TOOL_CALL, $writeStep->kind);
        self::assertNotNull($writeStep->recordChanges);
        self::assertSame('Tickets', $writeStep->recordChanges->getElements()[0]->tableName);
        self::assertSame('OPEN', $writeStep->recordChanges->getElements()[0]->fieldChanges->getElements()[0]->before);
        self::assertSame('SOLVED', $writeStep->recordChanges->getElements()[0]->fieldChanges->getElements()[0]->after);
    }

    public function testATaskPlanStepReadsThePlanTheMessageReadLeftOut(): void
    {
        // the stored rows come without their plan column: the trace reads the plans apart, once, by message index
        $planCall = $this->buildToolCallMessage(2, 1, TaskPlan::PLAN_TOOL_NAMES[0], ['items' => []], 'Plan saved');
        $taskPlan = new TaskPlan();
        $taskPlan->title = 'Look-ups';
        $taskPlan->items = new TaskPlanItems();
        $onlyItem = new TaskPlanItem();
        $onlyItem->key = '1';
        $onlyItem->text = 'Count the campaigns';
        $onlyItem->status = TaskPlanItem::STATUS_OPEN;
        $taskPlan->items->add($onlyItem);
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Plan the look-ups'), $planCall];
        $traceService->fixtureTaskPlansByMessageIndex = [1 => $taskPlan];

        $planStep = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of())->getElements()[0]->steps[0];

        self::assertSame(AgentTraceStep::KIND_TASK_PLAN, $planStep->kind);
        self::assertSame('Look-ups', $planStep->taskPlanTitle);
        self::assertSame(1, $planStep->taskPlanItemCount);
        self::assertSame(1, $planStep->taskPlanOpenItemCount);
        self::assertSame(0, $planStep->taskPlanDoneItemCount);
        self::assertSame(0, $planStep->taskPlanBlockedItemCount);
        self::assertSame('Count the campaigns', $planStep->taskPlanItems[0]->title);
        self::assertSame(1, $traceService->readCalls['taskPlanSnapshots'] ?? 0);

        // a conversation without a plan call reads no plans
        $noPlanService = new AgentConversationTraceServiceWithFixtureReads();
        $noPlanService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Hello')];
        $noPlanService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of());
        self::assertArrayNotHasKey('taskPlanSnapshots', $noPlanService->readCalls);
    }

    public function testATaskPlanItemCarriesItsShownStatusNoteOriginAndGateAtTheStepsLevel(): void
    {
        $planCall = $this->buildToolCallMessage(2, 1, TaskPlan::PLAN_TOOL_NAMES[1], ['updates' => []], 'Updated');
        $planCall->taskPlanSnapshot = $this->buildNestedTicketPlan();
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Check the rides'), $planCall];

        $items = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS))
            ->getElements()[0]->steps[0]->taskPlanItems->getElements();

        self::assertSame(['1', '1.1', '1.2', '1.3', '2'], array_map(static fn ($item) => $item->numberPath, $items));
        [$container, $doneLeaf, $blockedLeaf, $notApplicableLeaf, $openItem] = $items;
        self::assertSame(TaskPlanItem::STATUS_OPEN, $container->status, 'the container\'s own status');
        self::assertSame(TaskPlanItem::STATUS_DONE, $container->shownStatus, 'all subtasks closed, one done: the container shows done');
        self::assertSame('6 rides since Thursday', $doneLeaf->statusNote);
        self::assertSame(TaskPlanItem::STATUS_BLOCKED, $blockedLeaf->shownStatus);
        self::assertTrue($blockedLeaf->requiresUserAction);
        self::assertTrue($blockedLeaf->retryable);
        self::assertTrue($blockedLeaf->isSeeded);
        self::assertTrue($blockedLeaf->closesItself, 'a done tool-call gate: the platform closes it from the record');
        self::assertSame('activity.created', $blockedLeaf->doneCriterion);
        self::assertSame('check', $blockedLeaf->customerProgressStepKey);
        self::assertStringNotContainsString(self::SECRET, (string)$blockedLeaf->statusNote);
        self::assertSame(TaskPlanItem::STATUS_NOT_APPLICABLE, $notApplicableLeaf->shownStatus);
        self::assertFalse($notApplicableLeaf->closesItself);
        self::assertFalse($notApplicableLeaf->isSeeded);
        self::assertSame(TaskPlanItem::STATUS_OPEN, $openItem->shownStatus);
        self::assertNull($openItem->statusNote);
        // the DEBUG fields stay empty at the steps level
        self::assertNull($blockedLeaf->instruction);
        self::assertNull($blockedLeaf->declarations);
        self::assertSame([], $blockedLeaf->skillNames);
        self::assertNull($traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS))
            ->getElements()[0]->steps[0]->taskPlanRejections);
    }

    public function testATaskPlanStepCarriesInstructionDeclarationsAndRejectionsAtTheDebugLevel(): void
    {
        $rejectionBlock = (new \DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanUpdateRejections());
        $rejectionBlock->addRejection(\DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanUpdateRejection::keyUnknown('1.4'));
        $rejectionBlock->addRejection(\DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanUpdateRejection::planLeftEmpty());
        $planCall = $this->buildToolCallMessage(2, 1, TaskPlan::PLAN_TOOL_NAMES[0], ['items' => []], $rejectionBlock->renderBlock(null));
        $planCall->taskPlanSnapshot = $this->buildNestedTicketPlan();
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Check the rides'), $planCall];

        $planStep = $traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))
            ->getElements()[0]->steps[0];
        $blockedLeaf = $planStep->taskPlanItems->getElements()[2];

        self::assertSame('Create the ride again with the times the rider names', $blockedLeaf->instruction, 'the title is the customer-facing name');
        self::assertSame(['Support.Rides'], $blockedLeaf->skillNames);
        $declarations = $blockedLeaf->declarations?->getElements() ?? [];
        self::assertSame(['doneRequiresToolCall', 'doneRequiresToolCallArgumentsPresent'], array_map(static fn ($declaration) => $declaration->name, $declarations));
        self::assertSame('createActivity', $declarations[0]->value);
        self::assertSame('startedAt, endedAt', $declarations[1]->value);
        self::assertSame(7, $blockedLeaf->evidenceMessageIndex);
        self::assertNull($planStep->taskPlanItems->getElements()[1]->instruction, 'no customer-facing name: the title is the instruction');
        $rejections = $planStep->taskPlanRejections?->getElements() ?? [];
        self::assertCount(2, $rejections);
        self::assertSame('1.4', $rejections[0]->itemKey);
        self::assertStringStartsWith('Key "1.4" does not exist in your plan.', $rejections[0]->line);
        self::assertNull($rejections[1]->itemKey);
        $serialized = json_decode($planStep->toJSON(), true);
        self::assertSame('createActivity', $serialized['taskPlanItems']['elements'][2]['declarations']['elements'][0]['value'] ?? null, 'the declarations reach the wire as a set');
        self::assertSame('1.4', $serialized['taskPlanRejections']['elements'][0]['itemKey'] ?? null);
    }

    public function testTheRejectionLinesAreReadBackFromTheRenderedBlockOnly(): void
    {
        $rejectionBlock = new \DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanUpdateRejections();
        $rejectionBlock->addRejection(\DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanUpdateRejection::keyRepeated('2', 2));
        $rendered = "Some lead text\n" . $rejectionBlock->renderBlock(null);

        self::assertSame($rejectionBlock->getLines(), \DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanUpdateRejections::readLinesOfRenderedBlock($rendered));
        self::assertSame([], \DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanUpdateRejections::readLinesOfRenderedBlock('Plan saved'));
    }

    /** A ticket plan: 1 (container: done / blocked with a gate / not applicable by the model), 2 open. */
    protected function buildNestedTicketPlan(): TaskPlan
    {
        $taskPlan = new TaskPlan();
        $taskPlan->title = 'Rides of Meerkatze';
        $taskPlan->items = new TaskPlanItems();
        $container = new TaskPlanItem();
        $container->key = '1';
        $container->text = 'Check the rides';
        $container->subtasks = new TaskPlanItems();
        $doneLeaf = new TaskPlanItem();
        $doneLeaf->key = '1.1';
        $doneLeaf->text = 'Load the rides';
        $doneLeaf->status = TaskPlanItem::STATUS_DONE;
        $doneLeaf->statusNote = '6 rides since Thursday';
        $blockedLeaf = new TaskPlanItem();
        $blockedLeaf->key = '1.2';
        $blockedLeaf->text = 'Create the ride again with the times the rider names';
        $blockedLeaf->ownerFacingTitle = 'Create the ride again';
        $blockedLeaf->status = TaskPlanItem::STATUS_BLOCKED;
        $blockedLeaf->statusNote = 'Overlaps the Strava import, api_key=' . self::SECRET;
        $blockedLeaf->requiresUserAction = true;
        $blockedLeaf->retryable = true;
        $blockedLeaf->seededByPurpose = true;
        $blockedLeaf->doneRequiresToolCall = 'createActivity';
        $blockedLeaf->doneRequiresToolCallArgumentsPresent = ['startedAt', 'endedAt'];
        $blockedLeaf->doneCriterion = 'activity.created';
        $blockedLeaf->customerProgressStepKey = 'check';
        $blockedLeaf->skillNames = ['Support.Rides'];
        $blockedLeaf->evidenceMessageIndex = 7;
        $notApplicableLeaf = new TaskPlanItem();
        $notApplicableLeaf->key = '1.3';
        $notApplicableLeaf->text = 'Recount the campaign km';
        $notApplicableLeaf->status = TaskPlanItem::STATUS_NOT_APPLICABLE;
        $notApplicableLeaf->statusNote = 'No campaign with a km goal';
        $container->subtasks->add($doneLeaf);
        $container->subtasks->add($blockedLeaf);
        $container->subtasks->add($notApplicableLeaf);
        $openItem = new TaskPlanItem();
        $openItem->key = '2';
        $openItem->text = 'Answer Meerkatze';
        $taskPlan->items->add($container);
        $taskPlan->items->add($openItem);
        return $taskPlan;
    }

    /**
     * @return string[] the ids of every step, in order
     */
    protected function collectStepIds(AgentTurnTraces $agentTurnTraces): array
    {
        $stepIds = [];
        foreach ($agentTurnTraces->getElements() as $turn) {
            foreach ($turn->steps as $step) {
                $stepIds[] = (string)$step->stepId;
            }
        }
        return $stepIds;
    }

    public function testAStepStoredForTheOwnersClickWaitsWithoutTheApprovalCard(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $clickStepMessage = $this->buildToolCallMessage(2, 1, 'setSupportTicketStatus', ['supportTicketId' => 13390, 'status' => 'SOLVED'], 'NOT DONE YET');
        $clickStepMessage->toolCall->wasHeldForOwnerConsent = true;
        $clickStepMessage->toolCall->wasHeldForOwnerClick = true;
        $chatConsentMessage = $this->buildToolCallMessage(3, 2, 'deleteActivity', ['activityId' => 5], 'NOT DONE');
        $chatConsentMessage->toolCall->wasHeldForOwnerConsent = true;
        $traceService->fixtureMessages = [$this->buildOwnerMessage(1, 0, 'Set #13390 to solved'), $clickStepMessage, $chatConsentMessage, $this->buildAssistantAnswer(4, 3, 'Waits for your click')];

        $steps = [];
        foreach ($traceService->buildTurnTraces($this->buildConversation(), AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS))->getElements()[0]->steps as $step) {
            if ($step->toolName !== null) {
                $steps[$step->toolName] = $step;
            }
        }

        self::assertTrue($steps['setSupportTicketStatus']->isAwaitingOwnerClick, 'the widget holds the buttons');
        self::assertFalse($steps['setSupportTicketStatus']->wasHeldForOwnerConsent, 'no approval card beside the widget');
        self::assertTrue($steps['deleteActivity']->wasHeldForOwnerConsent, 'a write the owner answers in the chat keeps its card');
        self::assertFalse($steps['deleteActivity']->isAwaitingOwnerClick);
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 7;
        $conversation->runState = AIConversationRunState::IDLE;
        return $conversation;
    }

    protected function buildDecisionRecord(string $site, int $ownerMessageIndex, string $decidedBy, bool $applied, array $outcome, ?array $state, ?array $answers): AgentDecisionRecord
    {
        $decisionRecord = AgentDecisionRecord::build(
            site: $site,
            ownerMessageIndex: $ownerMessageIndex,
            decidedBy: $decidedBy,
            applied: $applied,
            elapsedMs: 327,
            modelVersion: null,
            failureReason: null,
            state: $state,
            answers: $answers,
            outcome: $outcome,
            questions: $state !== null ? ['question' => ['type' => 'noul', 'instructions' => 'Is it so?']] : null
        );
        $decisionRecord->decidedAt = '2027-01-15 08:00:01';
        return $decisionRecord;
    }

    protected function buildDecisionEvent(int $id, ?string $site, array $payload, ?int $elapsedMs, ?string $subject = null, string $kind = AIConversationTurnEvent::KIND_DECISION): AIConversationTurnEvent
    {
        $turnEvent = AIConversationTurnEvent::newInstance();
        $turnEvent->id = $id;
        $turnEvent->aiConversationId = 7;
        $turnEvent->initiatorMessageIndex = 0;
        $turnEvent->kind = $kind;
        $turnEvent->site = $site;
        $turnEvent->subject = $subject;
        $turnEvent->elapsedMs = $elapsedMs;
        $turnEvent->setPayloadArray($payload);
        return $turnEvent;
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
        $this->stampCreatedTime($message, $index);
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
        $this->stampCreatedTime($message, $index);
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
        $this->stampCreatedTime($message, $index);
        return $message;
    }

    /** Gives a row a creation time that grows with its position, so a node written during the turn finds its turn. */
    protected function stampCreatedTime(AIConversationMessage $message, int $index): void
    {
        $message->changeHistory = new ChangeHistory();
        $message->changeHistory->createdTime = DateTime::fromTimestamp(self::TURN_START_TIMESTAMP + $index - 44);
    }
}
