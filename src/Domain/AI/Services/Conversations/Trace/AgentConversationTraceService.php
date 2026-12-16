<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubject;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationAgentTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentActivityLine;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationTask;
use DDD\Domain\AI\Entities\Conversations\Purposes\BackgroundMechanicalOperationPurpose;
use DDD\Domain\AI\Entities\Conversations\RunReports\AIConversationRunReportTaskPlanSnapshots;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationAwaitedRunTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationToolRunTask;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionRecord;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionRecords;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\AgentMetaTools;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\CheckDelegationsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\FindWidgetsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\GetTaskPlansTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\LoadSkillsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\LoadToolTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\SendOwnerReportTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WaitForSubAgentsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentCallToolDelivery;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNodes;
use DDD\Domain\AI\Entities\Conversations\CostSummaries\AIConversationCostRow;
use DDD\Domain\AI\Entities\Conversations\CostSummaries\AIConversationCostRows;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChanges;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapabilities;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapability;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceActivityLine;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceActivityLines;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceCompaction;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceDecisionEventMatch;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceDecisionRecordMatch;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceDecision;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceEntityReference;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceEntityReferences;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceFileChange;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceLoadedSkill;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceLoadedSkills;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceLoadedSkillTool;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceMessage;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceModelCall;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceQueuedOwnerMessageFact;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceQueuedOwnerMessageFacts;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSkillLoad;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSkillLoadEntries;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSkillLoadEntry;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSteps;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSubAgent;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceTaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceTaskPlanItems;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceTaskPlanRejections;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceToolCatalogEntry;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceTurnEventGroups;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceTurnMessageGroups;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceTurnWindow;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceTurnBuild;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceModelCallStepBuild;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceWidget;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceWidgets;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTrace;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTraces;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvents;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetOrigin;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolAttributeCatalog;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRunsAsBackgroundJob;
use DDD\Domain\AI\Services\Conversations\FileChanges\AgentConversationFileStatesService;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentConversationRound;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentConversationRounds;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolShowsNoActivityLine;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Services\Conversations\RunReports\AIConversationRunReportService;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Infrastructure\Services\Service;
use Doctrine\ORM\Exception\ORMException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

/**
 * Builds the turn trace of a conversation ({@see AgentTurnTraces}): its turns with their steps, from what is stored.
 * One ordered read of the messages, then one read each of the turn events, the file changes and (DEBUG) the
 * compaction nodes and the sub-agent conversations of the window; never a query per step. The details of a decision
 * come from its turn event and from the decision log the conversation row itself holds.
 *
 * Three levels ({@see AgentTraceOptions}): at RESULT a turn keeps its initiator, its answers and its outcome, without
 * a step and without a step figure ({@see self::reduceTurnTraceToResult()}); at STEPS the DEBUG fields are never
 * built; at DEBUG arguments, results and excerpts pass the secret shortener ({@see RequestSnapshot::shortenSecretsInText()}).
 * Who may read which level is the caller's decision (the reader's {@see \DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceViewPolicy});
 * this service applies the level it is given and reads under the rights in effect.
 *
 * A package that owns a tool adds its own facts to the step of a call ({@see AgentTraceStepEnricher}).
 */
class AgentConversationTraceService extends Service
{
    /** @var int Turn events read for one window at most */
    public const int MAX_TURN_EVENTS_PER_READ = 5000;

    /** @var string How the answer of a background job that failed starts ({@see \DDD\Domain\AI\Services\Conversations\Agent\AIConversationDelegationToolRunService}) */
    public const string BACKGROUND_JOB_FAILURE_PREFIX = 'Background job failed:';

    /** @var int Entity references of one step at most */
    public const int MAX_ENTITY_REFERENCES_PER_STEP = 40;

    /** @var int How deep the arguments of a call are searched for entity references */
    public const int ENTITY_REFERENCE_MAX_DEPTH = 3;

    /** @var string[] The turn-event kinds read at the STEPS level */
    public const array STEPS_TURN_EVENT_KINDS = [AIConversationTurnEvent::KIND_ACTIVITY_LINE, AIConversationTurnEvent::KIND_TURN_END];

    /** @var string[] The turn-event kinds that become a DECISION step at the DEBUG level */
    public const array DECISION_STEP_TURN_EVENT_KINDS = [
        AIConversationTurnEvent::KIND_DECISION, AIConversationTurnEvent::KIND_PRELOAD_OUTCOME, AIConversationTurnEvent::KIND_EVICTION,
        AIConversationTurnEvent::KIND_FORCED_RE_DRIVE, AIConversationTurnEvent::KIND_DELEGATION_ADMISSION,
        AIConversationTurnEvent::KIND_DONE_CRITERION_RECHECK, AIConversationTurnEvent::KIND_ECHOED_TOOL_CALL_TEXT,
    ];

    /**
     * @var string[] The turn-event kinds read at the DEBUG level for the decisions they tell about, without a step of
     *     their own: the request several sites were asked in (its id, the version that answered)
     */
    public const array DECISION_DETAIL_TURN_EVENT_KINDS = [AIConversationTurnEvent::KIND_REQUEST];

    /** @var string[] The tools whose call loads skills or tools into the context */
    public const array LOAD_TOOL_NAMES = [LoadSkillsTool::NAME, LoadToolTool::NAME];

    /** @var string[] The argument of each load tool that lists the requested names */
    public const array LOAD_TOOL_NAME_ARGUMENTS = [LoadSkillsTool::NAME => 'skill_names', LoadToolTool::NAME => 'tool_names'];

    /** @var string[] Tools of the loop itself that show no activity line (beside the tools that declare it) */
    public const array SILENT_TOOL_NAMES = [
        LoadSkillsTool::NAME, LoadToolTool::NAME, GetTaskPlansTool::NAME, CheckDelegationsTool::NAME, SendOwnerReportTool::NAME,
        FindWidgetsTool::NAME, WaitForSubAgentsTool::NAME,
    ];

    /** @var iterable<AgentTraceStepEnricher> The registered enrichers */
    protected iterable $agentTraceStepEnrichers = [];

    /** @var string[][]|null The skills that bring each MCP package, by package class; built on first use, never serialised */
    protected ?array $skillNamesByPackageClass = null;

    /** @var int|null The detach window in milliseconds, read once ({@see findDetachWindowMs()}) */
    protected ?int $detachWindowMs = null;

    /**
     * @param iterable<AgentTraceStepEnricher> $agentTraceStepEnrichers
     * @return void
     */
    #[Required]
    public function setAgentTraceStepEnrichers(
        #[AutowireIterator(AgentTraceStepEnricher::TAG)]
        iterable $agentTraceStepEnrichers
    ): void {
        $this->agentTraceStepEnrichers = $agentTraceStepEnrichers;
    }

    /**
     * The turn trace of a conversation: the window of turns the options ask for, each with its steps.
     *
     * @param AIConversation $conversation a conversation the caller may read
     * @param AgentTraceOptions $options the level and the window
     * @return AgentTurnTraces
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws ReflectionException
     */
    public function buildTurnTraces(AIConversation $conversation, AgentTraceOptions $options): AgentTurnTraces
    {
        $agentTurnTraces = new AgentTurnTraces();
        $agentTurnTraces->aiConversationId = $conversation->id ?? null;
        $agentTurnTraces->detailLevel = $options->detailLevel;
        $agentTurnTraces->runState = $conversation->runState ?? null;
        $agentTurnTraces->isRunLive = in_array($conversation->runState ?? null, [...AIConversationRunState::LIVE_TURN, AIConversationRunState::QUEUED], true);

        $messages = $this->findMessagesInOrder($conversation, $options->includeTruncated);
        $this->fillTaskPlanSnapshots($conversation, $messages);
        $turnMessageGroups = $this->sliceMessagesIntoTurns($messages, $agentTurnTraces->isRunLive);
        $queuedOwnerMessageFacts = $this->describeQueuedOwnerMessages($turnMessageGroups);
        $agentTurnTraces->totalTurnCount = $turnMessageGroups->count();
        $agentTurnTraces->windowMode = $options->getWindowMode();
        if (!$messages->isEmpty()) {
            $agentTurnTraces->newestMessageIndex = $messages->last()->indexInConversation ?? null;
        }
        if ($turnMessageGroups->isEmpty()) {
            return $agentTurnTraces;
        }
        $agentTraceTurnWindow = $this->resolveTurnWindow($turnMessageGroups, $options);
        $firstTurnPosition = $agentTraceTurnWindow->firstTurnPosition;
        $lastTurnPosition = $agentTraceTurnWindow->lastTurnPosition;
        $this->applyPagingFacts($agentTurnTraces, $firstTurnPosition, $lastTurnPosition);
        if ($agentTraceTurnWindow->isEmpty()) {
            return $agentTurnTraces;
        }

        // the set-based reads of the window
        $windowMessages = AIConversationMessages::newInstance();
        $windowMessages->setAddAsChild(false);
        for ($turnPosition = $firstTurnPosition; $turnPosition <= $lastTurnPosition; $turnPosition++) {
            foreach ($turnMessageGroups->getTurnMessages($turnPosition)->getElements() as $message) {
                $windowMessages->add($message);
            }
        }
        $toolCallMessageIds = [];
        $delegateCallMessageIds = [];
        foreach ($windowMessages->getElements() as $message) {
            if (($message->messageType ?? null) !== AIConversationMessage::MESSAGE_TOOL_CALL || !isset($message->id)) {
                continue;
            }
            $toolCallMessageIds[] = $message->id;
            if ($message->isDelegationCall()) {
                $delegateCallMessageIds[] = $message->id;
            }
        }
        $fromMessageIndex = (int)($windowMessages->first()->indexInConversation ?? 0);
        $toMessageIndex = (int)($windowMessages->last()->indexInConversation ?? 0);
        $turnEvents = $this->findTurnEventsOfIndexRange($conversation, $fromMessageIndex, $toMessageIndex, $options);
        $fileChangesOfWindow = $this->findFileChangesOfToolCallMessageIds($toolCallMessageIds);
        // at RESULT no step is delivered: the jobs the calls started are not read
        $backgroundJobsOfWindow = $options->isResultOnly() ? AgentBackgroundJobs::newInstance() : $this->findBackgroundJobsOfToolCallMessageIds($toolCallMessageIds);
        $compactionNodes = $options->isDebug() ? $this->findCompactionNodes($conversation) : AIConversationCompactionNodes::newInstance();
        $childRunStateByConversationId = $delegateCallMessageIds !== [] ? $this->findChildRunStatesOfDelegateCalls($delegateCallMessageIds) : [];
        $costRows = $options->isDebug() && $delegateCallMessageIds !== [] ? $this->findCostRowsOfTree($conversation) : new AIConversationCostRows();

        // the loaded set of the newest model call before the window: the first model call of the window is compared with it
        $previousLoadedCapabilities = null;
        if ($options->isDebug()) {
            for ($turnPosition = $firstTurnPosition - 1; $turnPosition >= 0 && $previousLoadedCapabilities === null; $turnPosition--) {
                foreach (array_reverse($turnMessageGroups->getTurnMessages($turnPosition)->getElements()) as $message) {
                    if ($this->isModelCallRow($message) && $message->hasLoadedCapabilities()) {
                        $previousLoadedCapabilities = $message->getLoadedCapabilities();
                        break;
                    }
                }
            }
        }
        // the loaded set of the newest row before the window: what a row of the window loaded is told against the row
        // before it. Followed at the DEBUG level, and at the STEPS level only for a window that holds a load call.
        $followsLoadedCapabilities = $options->isDebug() || $this->holdsLoadCall($windowMessages);
        $runningLoadedCapabilities = null;
        if ($followsLoadedCapabilities) {
            for ($turnPosition = $firstTurnPosition - 1; $turnPosition >= 0 && $runningLoadedCapabilities === null; $turnPosition--) {
                foreach (array_reverse($turnMessageGroups->getTurnMessages($turnPosition)->getElements()) as $message) {
                    if ($message->hasLoadedCapabilities()) {
                        $runningLoadedCapabilities = $message->getLoadedCapabilities();
                        break;
                    }
                }
            }
            // no row before the window holds a loaded set: nothing was loaded before it, whichever turn the window
            // starts at — the first set is told against an empty one, so a step of the window (and its id) is the
            // same in a read from the first turn, in a later page and in a follow-up read
            if ($runningLoadedCapabilities === null) {
                $runningLoadedCapabilities = LoadedCapabilities::fromCanonicalEntries([]);
            }
        }
        $decisionRecords = $options->isDebug() ? $this->findDecisionRecords($conversation) : new AgentDecisionRecords();
        // the one count of the conversation's files, by step: the steps, the round summary and the tabs read the same
        $fileCountsByStepId = $options->isResultOnly() ? [] : $this->findFileCountsByStepId($conversation, $messages);

        $turnEventGroups = $this->groupTurnEventsByTurnPosition($turnEvents, $turnMessageGroups, $firstTurnPosition, $lastTurnPosition);
        for ($turnPosition = $firstTurnPosition; $turnPosition <= $lastTurnPosition; $turnPosition++) {
            $agentTraceTurnBuild = $this->buildTurnTrace(
                $conversation,
                $turnPosition + 1,
                $turnMessageGroups->getTurnMessages($turnPosition),
                $turnEventGroups->getTurnEventsOfTurnPosition($turnPosition),
                $fileChangesOfWindow,
                $compactionNodes,
                $turnMessageGroups->getTurnMessages($turnPosition + 1)?->first(),
                $childRunStateByConversationId,
                $costRows,
                $previousLoadedCapabilities,
                $options,
                $runningLoadedCapabilities,
                $followsLoadedCapabilities,
                $decisionRecords,
                $backgroundJobsOfWindow
            );
            $agentTurnTrace = $agentTraceTurnBuild->agentTurnTrace;
            $previousLoadedCapabilities = $agentTraceTurnBuild->previousLoadedCapabilities;
            $runningLoadedCapabilities = $agentTraceTurnBuild->runningLoadedCapabilities;
            $this->applyQueuedOwnerMessages($agentTurnTrace, $conversation, $turnPosition, $turnMessageGroups->getTurnMessages($turnPosition), $queuedOwnerMessageFacts, $messages);
            $agentTurnTrace->isRunning = $agentTurnTraces->isRunLive && $turnPosition === $turnMessageGroups->count() - 1;
            if (!$options->isResultOnly()) {
                $this->applyFileCounts($agentTurnTrace, $fileCountsByStepId);
            }
            // the round's summary and its notable issues, from the steps before any filter or reduction
            $this->getTurnSummaryService()->applySummary($agentTurnTrace);
            // never at RESULT: which turns the filter keeps would tell a reader of the answers which records the run changed
            if ($options->onlySubject !== null && !$options->isResultOnly() && !$this->keepOnlyStepsOfSubject($agentTurnTrace, $options->onlySubject)) {
                continue;
            }
            if ($options->isResultOnly()) {
                $this->reduceTurnTraceToResult($agentTurnTrace);
            }
            $agentTurnTraces->add($agentTurnTrace);
        }
        $this->applyRoundFacts($conversation, $agentTurnTraces, $options);
        return $agentTurnTraces;
    }

    /**
     * The files of each tool-call step by the one count of the conversation (each file once, at the first step that
     * stored or named it), and the round's sum of them. A tool-call step without files counts 0.
     *
     * @param array<string, int> $fileCountsByStepId
     */
    protected function applyFileCounts(AgentTurnTrace $agentTurnTrace, array $fileCountsByStepId): void
    {
        $roundFileCount = 0;
        foreach ($agentTurnTrace->steps->getElements() as $agentTraceStep) {
            if ($agentTraceStep->kind !== AgentTraceStep::KIND_TOOL_CALL) {
                continue;
            }
            $agentTraceStep->fileCount = $fileCountsByStepId[(string)$agentTraceStep->stepId] ?? 0;
            $roundFileCount += $agentTraceStep->fileCount;
        }
        $agentTurnTrace->fileCount = $roundFileCount;
    }

    /**
     * The file count by step id of the whole conversation ({@see AgentConversationWorkspaceService::countFilesByStepId()}):
     * one read of the conversation's file changes per trace.
     *
     * @return array<string, int>
     */
    protected function findFileCountsByStepId(AIConversation $conversation, AIConversationMessages $messages): array
    {
        /** @var AgentConversationWorkspaceService $agentConversationWorkspaceService */
        $agentConversationWorkspaceService = DDDService::instance()->getService(AgentConversationWorkspaceService::class);
        return $agentConversationWorkspaceService->countFilesByStepIdOfFileChanges($this->findFileChangesOfConversation($conversation), $messages);
    }

    /** Every file change of the conversation (the one count of its files) */
    protected function findFileChangesOfConversation(AIConversation $conversation): AIConversationFileChanges
    {
        /** @var AIConversationFileChangesService $aIConversationFileChangesService */
        $aIConversationFileChangesService = DDDService::instance()->getService(AIConversationFileChangesService::class);
        return $aIConversationFileChangesService->findOfConversation($conversation);
    }

    /**
     * The facts of the rounds beyond their own rows: where each request came from
     * and whether each answer reached the chat channel ({@see AgentTraceChatFactsService}), the drive's state of the
     * rounds' files for the reader ({@see AgentConversationFileStatesService}, one call per window; not at RESULT) and
     * the union of the notable issues for the conversation head.
     */
    protected function applyRoundFacts(AIConversation $conversation, AgentTurnTraces $agentTurnTraces, AgentTraceOptions $options): void
    {
        if ($agentTurnTraces->count() === 0) {
            return;
        }
        /** @var AgentTraceChatFactsService $agentTraceChatFactsService */
        $agentTraceChatFactsService = DDDService::instance()->getService(AgentTraceChatFactsService::class);
        $agentTraceChatOrigins = $agentTraceChatFactsService->applyChatFacts($conversation, $agentTurnTraces);
        foreach ($agentTurnTraces->getElements() as $agentTurnTrace) {
            $agentTraceChatOrigin = $agentTraceChatOrigins->findOfTurnNumber($agentTurnTrace->turnNumber);
            if ($agentTraceChatOrigin !== null && $agentTurnTrace->summary !== null) {
                $agentTurnTrace->summary->originAuthorName = $agentTraceChatOrigin->authorName;
                $agentTurnTrace->summary->originPlace = $agentTraceChatOrigin->place;
                $agentTurnTrace->summary->originProvider = $agentTraceChatOrigin->provider;
                $agentTurnTrace->summary->originText = $agentTraceChatOrigin->text;
                $agentTurnTrace->summary->originLink = $agentTraceChatOrigin->link;
                $agentTurnTrace->summary->isOriginLinkHidden = $agentTraceChatOrigin->isLinkHidden;
                $agentTurnTrace->summary->originThreadMessageId = $agentTraceChatOrigin->threadMessageId;
                $agentTurnTrace->summary->readAlongAfter = $agentTraceChatOrigin->readAlongAfter;
            }
        }
        if ($options->isResultOnly()) {
            return;
        }
        $agentTurnSummaryService = $this->getTurnSummaryService();
        $fileReferences = $agentTurnSummaryService->collectFileReferencesOfTurns($agentTurnTraces);
        if ($fileReferences->count() > 0) {
            /** @var AgentConversationFileStatesService $agentConversationFileStatesService */
            $agentConversationFileStatesService = DDDService::instance()->getService(AgentConversationFileStatesService::class);
            $agentTurnSummaryService->applyFileStates($agentTurnTraces, $agentConversationFileStatesService->findFileStates($conversation, $fileReferences));
        }
        $notableIssues = $agentTurnSummaryService->collectNotableIssuesOfTurns($agentTurnTraces);
        $agentTurnTraces->notableIssues = $notableIssues->count() > 0 ? $notableIssues : null;
    }

    /**
     * The rounds of a conversation for the tabs' round filter: the stored rows in order cut into turns as the trace cuts
     * them, each with its number, request row and tool-call rows. One read of the rows.
     */
    public function buildRounds(AIConversation $conversation): AgentConversationRounds
    {
        return $this->buildRoundsOfMessages($this->findMessagesOfConversationInOrder($conversation), $conversation);
    }

    /** The stored rows of a conversation in order, truncated ones left out (the reads of the tabs) */
    public function findMessagesOfConversationInOrder(AIConversation $conversation): AIConversationMessages
    {
        return $this->findMessagesInOrder($conversation, false);
    }

    /** The rounds of rows already read ({@see buildRounds()}). Pure. */
    public function buildRoundsOfMessages(AIConversationMessages $messages, AIConversation $conversation): AgentConversationRounds
    {
        $isRunLive = in_array($conversation->runState ?? null, [...AIConversationRunState::LIVE_TURN, AIConversationRunState::QUEUED], true);
        $turnMessageGroups = $this->sliceMessagesIntoTurns($messages, $isRunLive);
        $agentConversationRounds = new AgentConversationRounds();
        foreach (array_values($turnMessageGroups->getElements()) as $turnPosition => $turnMessages) {
            $agentConversationRound = new AgentConversationRound();
            $agentConversationRound->turnNumber = $turnPosition + 1;
            $firstMessage = $turnMessages->first();
            $agentConversationRound->initiatorMessageId = $firstMessage !== null && AIConversationMessages::isTurnInitiatorMessage($firstMessage) ? ($firstMessage->id ?? null) : null;
            $agentConversationRound->startedAt = $firstMessage?->getCreatedTime();
            $agentConversationRound->isRunning = $isRunLive && $turnPosition === $turnMessageGroups->count() - 1;
            foreach ($turnMessages->getElements() as $turnMessage) {
                if (($turnMessage->messageType ?? null) === AIConversationMessage::MESSAGE_TOOL_CALL && isset($turnMessage->id)) {
                    $agentConversationRound->toolCallMessageIds[] = (int)$turnMessage->id;
                }
            }
            $agentConversationRounds->add($agentConversationRound);
        }
        return $agentConversationRounds;
    }

    protected function getTurnSummaryService(): AgentTurnSummaryService
    {
        /** @var AgentTurnSummaryService $agentTurnSummaryService */
        $agentTurnSummaryService = DDDService::instance()->getService(AgentTurnSummaryService::class);
        return $agentTurnSummaryService;
    }

    /**
     * The filter of {@see AgentTraceOptions::$onlySubject}: keeps the steps of the turn that worked on the record (the
     * loop's stamp on the call) and tells whether any is left. The turn's initiator, answers and totals stay.
     *
     * @param AgentTurnTrace $agentTurnTrace updated
     * @param AIConversationSubject $onlySubject
     * @return bool whether the turn holds a step that worked on the record
     */
    public function keepOnlyStepsOfSubject(AgentTurnTrace $agentTurnTrace, AIConversationSubject $onlySubject): bool
    {
        $keptSteps = new AgentTraceSteps();
        foreach ($agentTurnTrace->steps->getElements() as $agentTraceStep) {
            if ($agentTraceStep->workedSubjects !== null && $agentTraceStep->workedSubjects->containsSubject($onlySubject)) {
                $keptSteps->add($agentTraceStep);
            }
        }
        $agentTurnTrace->steps = $keptSteps;
        return !$keptSteps->isEmpty();
    }

    /**
     * The RESULT level of one turn: the turn keeps its initiator, its answers, its queued owner messages, its times and
     * its outcome; its steps are dropped and every step figure is 0 (model calls, tool calls, sub-agents, commands,
     * files, lines). The DEBUG fields are never built below DEBUG, so none is left to clear.
     *
     * @param AgentTurnTrace $agentTurnTrace updated
     * @return void
     */
    public function reduceTurnTraceToResult(AgentTurnTrace $agentTurnTrace): void
    {
        $agentTurnTrace->steps = new AgentTraceSteps();
        $agentTurnTrace->modelCallCount = 0;
        $agentTurnTrace->toolCallCount = 0;
        $agentTurnTrace->subAgentCount = 0;
        $agentTurnTrace->commandCount = 0;
        $agentTurnTrace->fileCount = 0;
        $agentTurnTrace->linesAdded = 0;
        $agentTurnTrace->linesRemoved = 0;
        $agentTurnTrace->summary?->reduceToResult();
    }

    /**
     * Sets the paging facts of a read ({@see AgentTurnTraces}): the numbers of the first and the last turn of the
     * answer, and — for the two page reads only — whether turns exist before and after them. A follow-up read is no
     * page: both say false there. A page asked beyond the last turn holds no turn; turns then exist before it.
     *
     * @param AgentTurnTraces $agentTurnTraces updated; its total turn count and window mode are set
     * @param int|null $firstTurnPosition the position of the first turn of the window, from 0; null = an empty window
     * @param int|null $lastTurnPosition the position of the last turn of the window, from 0; null = an empty window
     * @return void
     */
    public function applyPagingFacts(AgentTurnTraces $agentTurnTraces, ?int $firstTurnPosition, ?int $lastTurnPosition): void
    {
        $isWindowEmpty = $firstTurnPosition === null || $lastTurnPosition === null;
        $agentTurnTraces->firstTurnNumber = $isWindowEmpty ? null : $firstTurnPosition + 1;
        $agentTurnTraces->lastTurnNumber = $isWindowEmpty ? null : $lastTurnPosition + 1;
        if ($agentTurnTraces->windowMode === AgentTraceOptions::WINDOW_MODE_FOLLOW_UP) {
            $agentTurnTraces->hasOlderTurns = false;
            $agentTurnTraces->hasNewerTurns = false;
            return;
        }
        $agentTurnTraces->hasOlderTurns = $isWindowEmpty ? $agentTurnTraces->totalTurnCount > 0 : $firstTurnPosition > 0;
        $agentTurnTraces->hasNewerTurns = !$isWindowEmpty && $lastTurnPosition < $agentTurnTraces->totalTurnCount - 1;
    }

    /**
     * The messages of the conversation cut into turns, as the loop ran them. A new turn starts at every message that
     * starts one ({@see AIConversationMessages::isTurnInitiatorMessage()}) — except an owner message that arrived
     * while a turn ran: the worker of that turn held the conversation, so the message started none. It stays a row of
     * the turn it arrived in ({@see describeQueuedOwnerMessages()}):
     *  - when the turn had written no row of its own yet (the owner wrote twice before the first step);
     *  - when the turn had not ended and a later note of the platform quotes the message (the loop handed it to the
     *    model, {@see AIConversationMessages::findOwnerInboundIndexesQuotedByMidTurnNotes()});
     *  - when the turn had not ended and the conversation still runs it (`$isRunLive`, the message stands after the
     *    newest row that ended a turn).
     * A turn has ended at an answer of the assistant, at a completed `wait_for_sub_agents` call and at an error row;
     * a later row of the agent reopens it (an interim text is followed by its tool calls). A note that quotes owner
     * messages and stands after the end of a turn starts the next turn: the loop was started again for those messages.
     * The rows before the first starting message form a turn of their own. Pure.
     *
     * @param AIConversationMessages $messages in conversation order
     * @param bool $isRunLive whether the conversation holds a live turn at the read
     * @return AgentTraceTurnMessageGroups the turns, oldest first
     */
    public function sliceMessagesIntoTurns(AIConversationMessages $messages, bool $isRunLive = false): AgentTraceTurnMessageGroups
    {
        $messages = array_values($messages->getElements());
        // the newest note that quotes each owner message, and the newest row that ended a turn
        $quotedOwnerMessageIndexes = [];
        $newestTurnEndingPosition = -1;
        foreach ($messages as $messagePosition => $message) {
            foreach ($this->readOwnerMessageIndexesQuotedByNote($message) as $quotedOwnerMessageIndex) {
                $quotedOwnerMessageIndexes[$quotedOwnerMessageIndex] = true;
            }
            if ($this->isRowThatEndsATurn($message)) {
                $newestTurnEndingPosition = $messagePosition;
            }
        }
        $turnMessageGroups = [];
        $currentTurnPosition = -1;
        $turnHoldsRowOfTheAgent = false;
        $turnHasEnded = false;
        foreach ($messages as $messagePosition => $message) {
            $startsTurn = $currentTurnPosition < 0;
            if (!$startsTurn && AIConversationMessages::isTurnInitiatorMessage($message)) {
                $arrivedWhileTheTurnRan = $message->isOwnerOrLegacyUserRoleRow() && AIConversationMessages::isTurnInitiatorMessage($turnMessageGroups[$currentTurnPosition][0])
                    && (
                        !$turnHoldsRowOfTheAgent
                        || (!$turnHasEnded && isset($quotedOwnerMessageIndexes[(int)($message->indexInConversation ?? -1)]))
                        || (!$turnHasEnded && $isRunLive && $messagePosition > $newestTurnEndingPosition)
                    );
                $startsTurn = !$arrivedWhileTheTurnRan;
            } elseif (!$startsTurn && $turnHasEnded && $this->readOwnerMessageIndexesQuotedByNote($message) !== []) {
                // the note written after a turn had ended: the loop is started again for the quoted messages
                $startsTurn = true;
            }
            if ($startsTurn) {
                $currentTurnPosition++;
                $turnMessageGroups[$currentTurnPosition] = [];
                $turnHoldsRowOfTheAgent = false;
                $turnHasEnded = false;
            }
            $turnMessageGroups[$currentTurnPosition][] = $message;
            if ($this->isRowOfTheAgentsWork($message)) {
                $turnHoldsRowOfTheAgent = true;
                $turnHasEnded = $this->isRowThatEndsATurn($message);
            }
        }
        $agentTraceTurnMessageGroups = new AgentTraceTurnMessageGroups();
        $agentTraceTurnMessageGroups->setAddAsChild(false);
        foreach ($turnMessageGroups as $messagesOfTurn) {
            $turnMessages = AIConversationMessages::newInstance();
            $turnMessages->setAddAsChild(false);
            $turnMessages->add(...$messagesOfTurn);
            $agentTraceTurnMessageGroups->add($turnMessages);
        }
        return $agentTraceTurnMessageGroups;
    }

    /**
     * Whether a row is work of the agent in a turn: a tool call, a text of the assistant, an error, a widget row, or a
     * signal that carries a model call. A message of the owner and a plain signal are none.
     *
     * @param AIConversationMessage $message
     * @return bool
     */
    protected function isRowOfTheAgentsWork(AIConversationMessage $message): bool
    {
        if (AIConversationMessages::isTurnInitiatorMessage($message)) {
            return false;
        }
        if (($message->messageType ?? null) === AIConversationMessage::MESSAGE_SIGNAL) {
            return $this->isModelCallRow($message);
        }
        return true;
    }

    /**
     * Whether a turn has ended at a row: an answer of the assistant (a text the platform wrote in its name included),
     * a completed `wait_for_sub_agents` call (the turn ended without a text) or an error row. An interim text is told
     * apart by the rows after it: its tool calls reopen the turn.
     *
     * @param AIConversationMessage $message
     * @return bool
     */
    protected function isRowThatEndsATurn(AIConversationMessage $message): bool
    {
        $messageType = $message->messageType ?? null;
        if ($messageType === AIConversationMessage::MESSAGE_ERROR || $message->isAssistantText()) {
            return true;
        }
        return $messageType === AIConversationMessage::MESSAGE_TOOL_CALL && isset($message->toolCall)
            && AgentMetaTools::isControlToolChangingNothing((string)($message->toolCall->name ?? ''))
            && ($message->toolCall->status ?? null) === AIConversationMessage::STATUS_COMPLETED;
    }

    /**
     * The positions of the owner messages a note of the platform quotes (`(message N)`,
     * {@see AIConversationMessage::buildMidTurnOwnerInboundNoteText()}); empty for every other row. Pure.
     *
     * @param AIConversationMessage $message
     * @return int[]
     */
    public function readOwnerMessageIndexesQuotedByNote(AIConversationMessage $message): array
    {
        if (($message->messageType ?? null) !== AIConversationMessage::MESSAGE_SIGNAL || $message->getSignalSource()?->quotesOwnerRows() !== true) {
            return [];
        }
        if (preg_match_all('/\(message (\d+)\)/', (string)($message->message ?? ''), $indexMatches) < 1) {
            return [];
        }
        return array_values(array_unique(array_map('intval', $indexMatches[1])));
    }

    /**
     * The owner messages that arrived while a turn ran, by their position (`indexInConversation`): the turn each one
     * arrived in, the turn that took it up and the note that handed it to the model. A message is taken up by the turn
     * it arrived in when a note inside that turn quotes it, or — without a note — when that turn called the model
     * after it; by a later turn when the note that quotes it starts that turn ({@see sliceMessagesIntoTurns()}). Pure.
     *
     * @param AgentTraceTurnMessageGroups $turnMessageGroups the turns of the conversation, oldest first
     * @return AgentTraceQueuedOwnerMessageFacts by message position
     */
    public function describeQueuedOwnerMessages(AgentTraceTurnMessageGroups $turnMessageGroups): AgentTraceQueuedOwnerMessageFacts
    {
        $queuedOwnerMessageFacts = new AgentTraceQueuedOwnerMessageFacts();
        foreach ($turnMessageGroups->getElements() as $turnPosition => $turnMessages) {
            /** @var AgentTraceQueuedOwnerMessageFact[] $queuedFactsOfTurn */
            $queuedFactsOfTurn = [];
            foreach ($turnMessages->getElements() as $messagePosition => $message) {
                $messageIndex = (int)($message->indexInConversation ?? -1);
                if ($messagePosition > 0 && AIConversationMessages::isTurnInitiatorMessage($message)) {
                    $queuedOwnerMessageFact = new AgentTraceQueuedOwnerMessageFact();
                    $queuedOwnerMessageFact->messageIndex = $messageIndex;
                    $queuedOwnerMessageFact->arrivedTurnPosition = $turnPosition;
                    $queuedOwnerMessageFacts->replace($queuedOwnerMessageFact);
                    $queuedFactsOfTurn[] = $queuedOwnerMessageFact;
                    continue;
                }
                foreach ($queuedFactsOfTurn as $queuedFactOfTurn) {
                    // without a note: the turn called the model after the message, so the call read it
                    if ($queuedFactOfTurn->handledTurnPosition === null && $this->isModelCallRow($message)) {
                        $queuedFactOfTurn->handledTurnPosition = $turnPosition;
                    }
                }
                foreach ($this->readOwnerMessageIndexesQuotedByNote($message) as $quotedOwnerMessageIndex) {
                    $quotedFact = $queuedOwnerMessageFacts->findOfMessageIndex($quotedOwnerMessageIndex);
                    if ($quotedFact === null) {
                        continue;
                    }
                    $quotedFact->handledTurnPosition = $turnPosition;
                    $quotedFact->foldSignalMessageId = $message->id ?? null;
                }
            }
        }
        return $queuedOwnerMessageFacts;
    }

    /**
     * Sets what a turn trace tells about owner messages that arrived while a turn ran: the messages that arrived in
     * this turn ({@see AgentTurnTrace::$queuedMessages}), and — for a turn the loop started for such a message after
     * the turn before had ended — that message as the one that started it.
     *
     * @param AgentTurnTrace $agentTurnTrace updated
     * @param AIConversation $conversation
     * @param int $turnPosition the position of the turn, from 0
     * @param AIConversationMessages $turnMessages the rows of the turn, in order
     * @param AgentTraceQueuedOwnerMessageFacts $queuedOwnerMessageFacts by message position ({@see describeQueuedOwnerMessages()})
     * @param AIConversationMessages $messages the rows of the conversation
     * @return void
     */
    protected function applyQueuedOwnerMessages(
        AgentTurnTrace $agentTurnTrace,
        AIConversation $conversation,
        int $turnPosition,
        AIConversationMessages $turnMessages,
        AgentTraceQueuedOwnerMessageFacts $queuedOwnerMessageFacts,
        AIConversationMessages $messages
    ): void {
        if ($queuedOwnerMessageFacts->isEmpty()) {
            return;
        }
        foreach ($turnMessages->getElements() as $messagePosition => $message) {
            $queuedOwnerMessageFact = $queuedOwnerMessageFacts->findOfMessageIndex((int)($message->indexInConversation ?? -1));
            if ($messagePosition > 0 && $queuedOwnerMessageFact !== null) {
                $queuedOwnerMessage = $this->buildQueuedOwnerMessage($conversation, $message, $queuedOwnerMessageFact);
                $agentTurnTrace->queuedMessages->add($queuedOwnerMessage);
            }
        }
        if ($agentTurnTrace->initiatorMessage !== null) {
            return;
        }
        // a turn whose first row is the note about owner messages that arrived while the turn before ran: the newest
        // of them started it
        $startingOwnerMessage = null;
        $startingOwnerMessageFact = null;
        foreach ($this->readOwnerMessageIndexesQuotedByNote($turnMessages->first()) as $quotedOwnerMessageIndex) {
            $quotedFact = $queuedOwnerMessageFacts->findOfMessageIndex($quotedOwnerMessageIndex);
            if ($quotedFact === null || $quotedFact->handledTurnPosition !== $turnPosition || $quotedFact->arrivedTurnPosition === $turnPosition) {
                continue;
            }
            $quotedMessage = $this->findMessageOfIndex($messages, $quotedOwnerMessageIndex);
            if ($quotedMessage !== null) {
                $startingOwnerMessage = $quotedMessage;
                $startingOwnerMessageFact = $quotedFact;
            }
        }
        if ($startingOwnerMessage === null || $startingOwnerMessageFact === null) {
            return;
        }
        $agentTurnTrace->isStartedForQueuedOwnerMessage = true;
        $agentTurnTrace->startedBySignalMessageId = $turnMessages->first()->id ?? null;
        $agentTurnTrace->initiatorMessageId = $startingOwnerMessage->id ?? null;
        $agentTurnTrace->initiatorMessageIndex = $startingOwnerMessage->indexInConversation ?? null;
        $agentTurnTrace->initiatorTextExcerpt = $this->buildInitiatorTextExcerpt($startingOwnerMessage);
        $agentTurnTrace->initiatorAuthor = $this->resolveInitiatorAuthor($conversation, $startingOwnerMessage);
        $agentTurnTrace->initiatorMessage = $this->buildQueuedOwnerMessage($conversation, $startingOwnerMessage, $startingOwnerMessageFact);
    }

    /**
     * @param AIConversationMessages $messages
     * @param int $messageIndex
     * @return AIConversationMessage|null The row at a position (`indexInConversation`), or null
     */
    protected function findMessageOfIndex(AIConversationMessages $messages, int $messageIndex): ?AIConversationMessage
    {
        foreach ($messages->getElements() as $message) {
            if ((int)($message->indexInConversation ?? -1) === $messageIndex) {
                return $message;
            }
        }
        return null;
    }

    /**
     * An owner message that arrived while a turn ran, as the trace carries it.
     *
     * @param AIConversation $conversation
     * @param AIConversationMessage $message
     * @param AgentTraceQueuedOwnerMessageFact $queuedOwnerMessageFact
     * @return AgentTraceMessage
     */
    protected function buildQueuedOwnerMessage(AIConversation $conversation, AIConversationMessage $message, AgentTraceQueuedOwnerMessageFact $queuedOwnerMessageFact): AgentTraceMessage
    {
        $agentTraceMessage = AgentTraceMessage::fromMessage($message);
        $agentTraceMessage->authorKind = $this->resolveInitiatorAuthor($conversation, $message);
        $agentTraceMessage->isQueuedDuringRun = true;
        $agentTraceMessage->arrivedDuringTurnNumber = $queuedOwnerMessageFact->arrivedTurnPosition + 1;
        $agentTraceMessage->handledInTurnNumber = $queuedOwnerMessageFact->handledTurnPosition !== null ? $queuedOwnerMessageFact->handledTurnPosition + 1 : null;
        $agentTraceMessage->foldSignalMessageId = $queuedOwnerMessageFact->foldSignalMessageId;
        return $agentTraceMessage;
    }

    /**
     * The first and the last position of the window in the list of turns; nulls when the window is empty.
     *
     * @param AgentTraceTurnMessageGroups $turnMessageGroups
     * @param AgentTraceOptions $options
     * @return AgentTraceTurnWindow
     */
    protected function resolveTurnWindow(AgentTraceTurnMessageGroups $turnMessageGroups, AgentTraceOptions $options): AgentTraceTurnWindow
    {
        $turnCount = $turnMessageGroups->count();
        if ($options->afterMessageIndex !== null) {
            // every turn that holds a row after the position, whole
            foreach ($turnMessageGroups->getElements() as $turnPosition => $turnMessages) {
                $newestMessageOfTurn = $turnMessages->last();
                if (($newestMessageOfTurn->indexInConversation ?? -1) > $options->afterMessageIndex) {
                    return AgentTraceTurnWindow::of($turnPosition, $turnCount - 1);
                }
            }
            return AgentTraceTurnWindow::of(null, null);
        }
        $limit = $options->getTurnLimit();
        if ($options->fromTurnNumber !== null) {
            $firstTurnPosition = $options->fromTurnNumber - 1;
            if ($firstTurnPosition >= $turnCount) {
                return AgentTraceTurnWindow::of(null, null);
            }
            return AgentTraceTurnWindow::of($firstTurnPosition, min($turnCount - 1, $firstTurnPosition + $limit - 1));
        }
        return AgentTraceTurnWindow::of(max(0, $turnCount - $limit), $turnCount - 1);
    }

    /**
     * One turn as a trace.
     *
     * @param AIConversation $conversation
     * @param int $turnNumber
     * @param AIConversationMessages $turnMessages the rows of the turn, in order
     * @param AIConversationTurnEvents $turnEvents the events of the turn, oldest first
     * @param AIConversationFileChanges $fileChangesOfWindow the file changes of the tool calls of the window
     * @param AIConversationCompactionNodes $compactionNodes every node of the conversation (DEBUG)
     * @param AIConversationMessage|null $firstMessageOfNextTurn
     * @param string[] $childRunStateByConversationId
     * @param AIConversationCostRows $costRows the cost rows of the tree (DEBUG)
     * @param LoadedCapabilities|null $previousLoadedCapabilities the loaded set of the model call before
     * @param AgentTraceOptions $options
     * @param LoadedCapabilities|null $runningLoadedCapabilities the loaded set of the row before; null = unknown
     * @param bool $followsLoadedCapabilities whether the loaded set is followed from row to row (what each row loaded)
     * @param AgentDecisionRecords|null $decisionRecords the decision log of the conversation (DEBUG); null = none
     * @param AgentBackgroundJobs|null $backgroundJobsOfWindow the background jobs the tool calls of the window started; null = none
     * @return AgentTraceTurnBuild the turn, and both loaded sets as the turn leaves them for the next one
     */
    protected function buildTurnTrace(
        AIConversation $conversation,
        int $turnNumber,
        AIConversationMessages $turnMessages,
        AIConversationTurnEvents $turnEvents,
        AIConversationFileChanges $fileChangesOfWindow,
        AIConversationCompactionNodes $compactionNodes,
        ?AIConversationMessage $firstMessageOfNextTurn,
        array $childRunStateByConversationId,
        AIConversationCostRows $costRows,
        ?LoadedCapabilities $previousLoadedCapabilities,
        AgentTraceOptions $options,
        ?LoadedCapabilities $runningLoadedCapabilities = null,
        bool $followsLoadedCapabilities = false,
        ?AgentDecisionRecords $decisionRecords = null,
        ?AgentBackgroundJobs $backgroundJobsOfWindow = null
    ): AgentTraceTurnBuild {
        $isDebug = $options->isDebug();
        $decisionRecords ??= new AgentDecisionRecords();
        $agentTurnTrace = new AgentTurnTrace();
        $agentTurnTrace->turnNumber = $turnNumber;
        $firstMessage = $turnMessages->first();
        $newestMessage = $turnMessages->last();
        $initiatorMessage = AIConversationMessages::isTurnInitiatorMessage($firstMessage) ? $firstMessage : null;
        if ($initiatorMessage !== null) {
            $agentTurnTrace->initiatorMessageId = $initiatorMessage->id ?? null;
            $agentTurnTrace->initiatorMessageIndex = $initiatorMessage->indexInConversation ?? null;
            $agentTurnTrace->initiatorTextExcerpt = $this->buildInitiatorTextExcerpt($initiatorMessage);
            $agentTurnTrace->initiatorAuthor = $this->resolveInitiatorAuthor($conversation, $initiatorMessage);
            if (($initiatorMessage->messageType ?? null) === AIConversationMessage::MESSAGE_SIGNAL) {
                $agentTurnTrace->initiatorSignalSource = $initiatorMessage->signalSource ?? null;
            }
            $agentTurnTrace->initiatorMessage = AgentTraceMessage::fromMessage($initiatorMessage);
            $agentTurnTrace->initiatorMessage->authorKind = $agentTurnTrace->initiatorAuthor;
        }
        $agentTurnTrace->startedAt = $firstMessage->getCreatedTime();
        $agentTurnTrace->endedAt = $newestMessage->getCreatedTime();
        $agentTurnTrace->isTruncated = ($firstMessage->truncatedAt ?? null) !== null;

        // the events of the turn: the newest end, the narrated lines by tool-call message, the rest as steps (DEBUG)
        $activityLines = new AgentTraceActivityLines();
        $decisionEvents = AIConversationTurnEvents::newInstance();
        $decisionEvents->setAddAsChild(false);
        $requestEvents = AIConversationTurnEvents::newInstance();
        $requestEvents->setAddAsChild(false);
        $newestTurnEndEvent = null;
        foreach ($turnEvents->getElements() as $turnEvent) {
            $eventKind = $turnEvent->kind ?? null;
            if ($eventKind === AIConversationTurnEvent::KIND_TURN_END) {
                $newestTurnEndEvent = $turnEvent;
            } elseif ($eventKind === AIConversationTurnEvent::KIND_ACTIVITY_LINE) {
                $activityLine = $this->readActivityLine($turnEvent);
                if ($activityLine !== null) {
                    $activityLines->keepLine($activityLine);
                }
            } elseif ($isDebug && in_array($eventKind, self::DECISION_STEP_TURN_EVENT_KINDS, true)) {
                $decisionEvents->add($turnEvent);
            } elseif ($isDebug && in_array($eventKind, self::DECISION_DETAIL_TURN_EVENT_KINDS, true)) {
                $requestEvents->add($turnEvent);
            }
        }
        if ($newestTurnEndEvent !== null) {
            $agentTurnTrace->outcome = isset($newestTurnEndEvent->getPayloadArray()['outcome']) ? (string)$newestTurnEndEvent->getPayloadArray()['outcome'] : null;
            if (($newestTurnEndEvent->elapsedMs ?? 0) > 0) {
                $agentTurnTrace->durationMs = $newestTurnEndEvent->elapsedMs;
            }
        }
        if ($agentTurnTrace->durationMs === null && $agentTurnTrace->startedAt !== null && $agentTurnTrace->endedAt !== null) {
            $agentTurnTrace->durationMs = max(0, ($agentTurnTrace->endedAt->getTimestamp() - $agentTurnTrace->startedAt->getTimestamp()) * 1000);
        }

        // the steps of the rows, each with the position it is sorted by
        $steps = [];
        $stepSortKeys = [];
        $sequence = 0;
        $inputTokens = 0;
        $outputTokens = 0;
        $cachedInputTokens = 0;
        $costInUSD = 0.0;
        $changedFilePaths = [];
        $isFirstModelCallOfTurn = true;
        $toolNamesByModelCallPosition = $this->collectToolNamesOfModelCalls($turnMessages);
        $newestModelCallMessageIndex = null;
        foreach ($turnMessages->getElements() as $messagePosition => $message) {
            $messageIndex = (int)($message->indexInConversation ?? 0);
            $stepsOfMessage = [];
            $skillLoadOfCall = null;
            if ($followsLoadedCapabilities && $message->hasLoadedCapabilities()) {
                $loadedCapabilitiesOfRow = $message->getLoadedCapabilities();
                if ($loadedCapabilitiesOfRow !== null) {
                    $skillLoadOfCall = $this->buildSkillLoadOfCall($message, $loadedCapabilitiesOfRow, $runningLoadedCapabilities, $options);
                    $preloadStep = $isDebug ? $this->buildPreloadStep($message, $loadedCapabilitiesOfRow, $runningLoadedCapabilities) : null;
                    if ($preloadStep !== null && $message === $initiatorMessage) {
                        // what the turn start loaded onto the row that started the turn stands after the decisions of that row
                        $preloadStep->isTruncated = ($message->truncatedAt ?? null) !== null;
                        $steps[] = $preloadStep;
                        $stepSortKeys[] = [$messageIndex, 2, 0, $sequence++];
                    } elseif ($preloadStep !== null) {
                        $stepsOfMessage[] = $preloadStep;
                    }
                    $runningLoadedCapabilities = $loadedCapabilitiesOfRow;
                }
            }
            if ($this->isModelCallRow($message)) {
                $agentTurnTrace->modelCallCount++;
                $newestModelCallMessageIndex = $messageIndex;
                $inputTokens += (int)($message->inputTokens ?? 0);
                $outputTokens += (int)($message->outputTokens ?? 0);
                $cachedInputTokens += (int)($message->cachedInputTokens ?? 0);
                $modelCallStepBuild = $this->buildModelCallStep($message, $previousLoadedCapabilities, $isFirstModelCallOfTurn, $options);
                $modelCallStep = $modelCallStepBuild->agentTraceStep;
                $previousLoadedCapabilities = $modelCallStepBuild->previousLoadedCapabilities;
                if ($modelCallStep->modelCall !== null) {
                    $modelCallStep->modelCall->callNumberInTurn = $agentTurnTrace->modelCallCount;
                    $toolNamesOfModelCall = $toolNamesByModelCallPosition[$messagePosition] ?? [];
                    $modelCallStep->modelCall->toolCallCount = count($toolNamesOfModelCall);
                    $modelCallStep->modelCall->toolNames = array_slice($toolNamesOfModelCall, 0, AgentTraceModelCall::MAX_TOOL_NAMES);
                    $modelCallStep->modelCall->stopReason = match (true) {
                        $toolNamesOfModelCall !== [] => AgentTraceModelCall::STOP_REASON_TOOL_CALLS,
                        $modelCallStep->modelCall->producedAnswerText => AgentTraceModelCall::STOP_REASON_ANSWER,
                        default => AgentTraceModelCall::STOP_REASON_EMPTY,
                    };
                }
                if ($message->isAssistantText() && ($toolNamesByModelCallPosition[$messagePosition] ?? []) !== []) {
                    // the text a model call wrote next to its tool calls
                    $interimText = AgentTraceMessage::buildShownText((string)($message->message ?? ''));
                    if ($interimText->text !== '') {
                        $modelCallStep->assistantText = $interimText->text;
                        $modelCallStep->assistantTextChars = $interimText->textChars;
                        $modelCallStep->isAssistantTextCut = $interimText->isTextCut;
                    }
                }
                $stepsOfMessage[] = $modelCallStep;
                $isFirstModelCallOfTurn = false;
                if ($isDebug) {
                    $agentTurnTrace->modelName = $message->aiModelName ?? ($message->requestSnapshot ?? null)?->modelName ?? $agentTurnTrace->modelName;
                    $agentTurnTrace->reasoningEffort = ($message->requestSnapshot ?? null)?->reasoningEffort ?? $agentTurnTrace->reasoningEffort;
                }
            }
            $costInUSD += $message->getCostInUSDIncludingToolCallExecution();
            $messageType = $message->messageType ?? null;
            if ($messageType === AIConversationMessage::MESSAGE_TOOL_CALL && isset($message->toolCall)) {
                $agentTurnTrace->toolCallCount++;
                $fileChangesOfMessage = $this->selectFileChangesOfMessage($fileChangesOfWindow, $message->id ?? null);
                foreach ($this->buildToolCallSteps($message, $fileChangesOfMessage, $activityLines, $childRunStateByConversationId, $costRows, $options)->getElements() as $toolCallStep) {
                    if ($skillLoadOfCall !== null && in_array($toolCallStep->kind, [AgentTraceStep::KIND_SKILL_LOAD, AgentTraceStep::KIND_TOOL_CALL], true)) {
                        // told against the loaded set of the row before: what the call really loaded
                        $toolCallStep->skillLoad = $skillLoadOfCall;
                    }
                    $stepsOfMessage[] = $toolCallStep;
                    if ($toolCallStep->kind === AgentTraceStep::KIND_SUB_AGENT) {
                        $agentTurnTrace->subAgentCount++;
                    }
                    if ($toolCallStep->detailKind === AgentTraceStep::DETAIL_TERMINAL) {
                        $agentTurnTrace->commandCount++;
                    }
                    if ($backgroundJobsOfWindow !== null && $toolCallStep->kind === AgentTraceStep::KIND_TOOL_CALL) {
                        $this->applyBackgroundJobOfToolCallMessage($toolCallStep, $backgroundJobsOfWindow, $message->id ?? null);
                    }
                    if ($message->toolCall->isBackgroundJobResult && $toolCallStep->kind === AgentTraceStep::KIND_TOOL_CALL) {
                        // the platform wrote this row with the result of a detached call: no call of the model
                        $toolCallStep->resultOfBackgroundJobId = $message->toolCall->backgroundJobId;
                    }
                }
                foreach ($fileChangesOfMessage->getElements() as $fileChange) {
                    $changedFilePaths[($fileChange->mountKind ?? '') . '|' . ($fileChange->mountName ?? '') . '|' . ($fileChange->path ?? '')] = true;
                    $agentTurnTrace->linesAdded += (int)($fileChange->linesAdded ?? 0);
                    $agentTurnTrace->linesRemoved += (int)($fileChange->linesRemoved ?? 0);
                }
            } elseif ($messageType === AIConversationMessage::MESSAGE_ERROR) {
                $stepsOfMessage[] = $this->buildErrorStep($message);
            } elseif ($messageType === AIConversationMessage::MESSAGE_SIGNAL) {
                if ($isDebug && $message !== $initiatorMessage) {
                    $stepsOfMessage[] = $this->buildSignalStep($message);
                }
            } elseif ($messageType === AIConversationMessage::MESSAGE_TEXT || $messageType === AIConversationMessage::MESSAGE_TOOL_MESSAGE) {
                if ($message->isAssistantText() && isset($message->id)) {
                    $agentTurnTrace->answerMessageIds[] = $message->id;
                    $answerMessage = $this->buildAnswerMessage(
                        $message,
                        $this->isModelCallRow($message) && ($toolNamesByModelCallPosition[$messagePosition] ?? []) !== [],
                        $options
                    );
                    $agentTurnTrace->answerMessages->add($answerMessage);
                }
                if ($message->isAssistantText() && ($message->signalSource ?? null) === AIConversationMessage::SIGNAL_SOURCE_TURN_STOPPED_BY_OWNER) {
                    $agentTurnTrace->isStoppedByOwner = true;
                }
                // the message that started the turn and an owner message that arrived while it ran are no steps
                if ($message !== $initiatorMessage && !($messagePosition > 0 && AIConversationMessages::isTurnInitiatorMessage($message))) {
                    foreach ($this->buildWidgetSteps($message, $options)->getElements() as $widgetStep) {
                        $stepsOfMessage[] = $widgetStep;
                    }
                }
            }
            foreach ($stepsOfMessage as $stepOfMessage) {
                $stepOfMessage->isTruncated = ($message->truncatedAt ?? null) !== null;
                $steps[] = $stepOfMessage;
                $stepSortKeys[] = [$messageIndex, 0, 0, $sequence++];
            }
        }
        if ($initiatorMessage !== null && $conversation->isToolRunDelegationChild()) {
            // a background job runs its operation without a model call and without a tool-call row: its seed is the call
            $backgroundJobStep = $this->buildBackgroundJobStep($initiatorMessage, $turnMessages, $options);
            if ($backgroundJobStep !== null) {
                $agentTurnTrace->toolCallCount++;
                array_unshift($steps, $backgroundJobStep);
                array_unshift($stepSortKeys, [(int)($initiatorMessage->indexInConversation ?? 0), 0, 0, -1]);
            }
        }
        if ($agentTurnTrace->isStoppedByOwner && $agentTurnTrace->outcome === null) {
            // the final row of the stop is stored with the stop; its `turnEnd` event is written afterwards, best-effort
            $agentTurnTrace->outcome = AIConversationTurnEvent::OUTCOME_STOPPED_BY_OWNER;
        }
        if ($agentTurnTrace->outcome === AIConversationTurnEvent::OUTCOME_STOPPED_BY_OWNER) {
            // a stop whose final row carries no marker (a row written before the marker existed) is told by its event
            $agentTurnTrace->isStoppedByOwner = true;
        }
        $agentTurnTrace->fileCount = count($changedFilePaths);
        foreach ($steps as $step) {
            if ($step->kind === AgentTraceStep::KIND_ERROR) {
                $step->wasRetried = $newestModelCallMessageIndex !== null && $newestModelCallMessageIndex > (int)($step->messageIndex ?? 0);
            }
        }

        if ($isDebug) {
            $agentTurnTrace->inputTokens = $inputTokens;
            $agentTurnTrace->outputTokens = $outputTokens;
            $agentTurnTrace->cachedInputTokens = $cachedInputTokens;
            $agentTurnTrace->costInUSD = round($costInUSD, 6);
            $firstMessageIndex = (int)($firstMessage->indexInConversation ?? 0);
            $decisionRecordsOfTurn = $this->selectDecisionRecordsOfTurn($decisionRecords, $firstMessageIndex, (int)($newestMessage->indexInConversation ?? $firstMessageIndex));
            $decisionRecordMatch = $this->matchDecisionRecordsToEvents($decisionEvents, $decisionRecordsOfTurn);
            foreach ($decisionEvents->getElements() as $eventPosition => $decisionEvent) {
                $decisionStep = $this->buildDecisionStep($decisionEvent, $decisionRecordMatch->eventMatches->findRecordOfEventPosition($eventPosition), $this->findRequestEventOfDecision($decisionEvent, $requestEvents));
                $steps[] = $decisionStep;
                // the decisions of one position stand in time order
                $stepSortKeys[] = [
                    (int)($decisionEvent->evaluationMessageIndex ?? $decisionEvent->initiatorMessageIndex ?? $firstMessageIndex),
                    1,
                    (int)($decisionStep->startedAt?->getTimestamp() ?? 0),
                    $sequence++,
                ];
            }
            foreach ($this->buildDecisionStepsOfRecords($decisionRecordMatch->recordsWithoutEvent, $requestEvents)->getElements() as $decisionStep) {
                $steps[] = $decisionStep;
                // a record names the owner message it belongs to, not the row it was decided at: it stands after the
                // newest row of the turn written before it
                $stepSortKeys[] = [
                    $this->findNewestMessageIndexAtOrBefore($turnMessages, $decisionStep->startedAt, (int)($decisionStep->messageIndex ?? $firstMessageIndex)),
                    1,
                    (int)($decisionStep->startedAt?->getTimestamp() ?? 0),
                    $sequence++,
                ];
            }
            foreach ($this->selectCompactionNodesOfTurn($compactionNodes, $firstMessage, $firstMessageOfNextTurn)->getElements() as $compactionNode) {
                $compactionStep = AgentTraceStep::ofKind(AgentTraceStep::KIND_COMPACTION);
                $compactionStep->stepId = AgentTraceStep::buildStepIdOfCompactionNode($compactionNode->id ?? null, $compactionNode->buildLevelAndRangeKey());
                $compactionStep->compaction = AgentTraceCompaction::fromNode($compactionNode, true);
                $compactionStep->compaction->summaryText = $compactionStep->compaction->summaryText !== null
                    ? RequestSnapshot::shortenSecretsInText($compactionStep->compaction->summaryText)
                    : null;
                $cappedPreservedFacts = AgentTraceDecision::encodeCapped(($compactionNode->preservedFacts ?? null)?->toObject());
                $compactionStep->compaction->preservedFactsJson = $cappedPreservedFacts->json;
                $compactionStep->compaction->isPreservedFactsCut = $cappedPreservedFacts->isCut;
                $compactionStep->line = $compactionStep->compaction->buildLine();
                $compactionStep->startedAt = $compactionNode->getCreatedTime();
                $steps[] = $compactionStep;
                $stepSortKeys[] = [$this->findNewestMessageIndexAtOrBefore($turnMessages, $compactionNode->getCreatedTime(), $firstMessageIndex), 3, 0, $sequence++];
            }
            $stepsOfTurn = new AgentTraceSteps();
            $stepsOfTurn->setAddAsChild(false);
            $stepsOfTurn->add(...$steps);
            $this->markDurationsOfSharedRequests($stepsOfTurn);
            $stepPositions = array_keys($steps);
            usort($stepPositions, static fn (int $leftPosition, int $rightPosition): int => $stepSortKeys[$leftPosition] <=> $stepSortKeys[$rightPosition]);
            $sortedSteps = [];
            foreach ($stepPositions as $stepPosition) {
                $sortedSteps[] = $steps[$stepPosition];
            }
            $steps = $sortedSteps;
        }
        foreach ($steps as $step) {
            $step->turnNumber = $turnNumber;
            $agentTurnTrace->steps->add($step);
        }
        return AgentTraceTurnBuild::of($agentTurnTrace, $previousLoadedCapabilities, $runningLoadedCapabilities);
    }

    /**
     * The TOOL_CALL step of a background job in the trace of its own conversation ({@see AIConversation::isToolRunDelegationChild()}):
     * the operation and the tool its seed names, the result its answer reports (the text of a tool response, never
     * its JSON); the arguments and the result at the DEBUG level. Step id `m<seed id>.call`. Null for a seed that
     * names no operation. Pure.
     *
     * @param AIConversationMessage $seedMessage the row that started the job
     * @param AIConversationMessages $turnMessages the rows of the turn
     * @param AgentTraceOptions $options
     * @return AgentTraceStep|null
     */
    protected function buildBackgroundJobStep(AIConversationMessage $seedMessage, AIConversationMessages $turnMessages, AgentTraceOptions $options): ?AgentTraceStep
    {
        $backgroundMechanicalOperation = BackgroundMechanicalOperationPurpose::parseOperationSeedText($seedMessage->message ?? null);
        if ($backgroundMechanicalOperation === null) {
            return null;
        }
        $answerMessage = null;
        foreach ($turnMessages->getElements() as $turnMessage) {
            if ($turnMessage !== $seedMessage && $turnMessage->isAssistantText()) {
                $answerMessage = $turnMessage;
            }
        }
        $toolName = $backgroundMechanicalOperation->isToolExecution() ? ($backgroundMechanicalOperation->toolName ?? null) : null;
        $backgroundJobStep = AgentTraceStep::ofKind(AgentTraceStep::KIND_TOOL_CALL);
        $backgroundJobStep->messageId = $seedMessage->id ?? null;
        $backgroundJobStep->messageIndex = $seedMessage->indexInConversation ?? null;
        $backgroundJobStep->stepId = AgentTraceStep::buildStepIdOfMessage($backgroundJobStep->messageId, $backgroundJobStep->messageIndex, AgentTraceStep::STEP_PART_CALL);
        $backgroundJobStep->toolName = $toolName !== '' ? $toolName : null;
        $backgroundJobStep->toolNameInWords = $this->describeToolNameInWords((string)($toolName ?? $backgroundMechanicalOperation->operation));
        $backgroundJobStep->backgroundOperationName = $backgroundMechanicalOperation->operation;
        $backgroundJobStep->backgroundJobKey = AgentTraceSubAgent::buildBackgroundJobKey($backgroundMechanicalOperation->operation, $backgroundJobStep->toolName);
        $backgroundJobStep->startedAt = $seedMessage->getCreatedTime();
        $backgroundJobStep->isTruncated = ($seedMessage->truncatedAt ?? null) !== null;
        $resultText = null;
        if ($answerMessage === null) {
            $backgroundJobStep->status = AIConversationMessage::STATUS_RUNNING;
        } else {
            $storedResultReading = AgentTraceSubAgentRun::readResultOfStoredText((string)($answerMessage->message ?? ''));
            $resultText = $storedResultReading->text;
            $isFailed = $storedResultReading->isError || str_starts_with($resultText, self::BACKGROUND_JOB_FAILURE_PREFIX);
            $backgroundJobStep->status = $isFailed ? AIConversationMessage::STATUS_FAILED : AIConversationMessage::STATUS_COMPLETED;
            $finishedAt = $answerMessage->getCreatedTime();
            if ($backgroundJobStep->startedAt !== null && $finishedAt !== null) {
                $backgroundJobStep->durationMs = max(0, ($finishedAt->getTimestamp() - $backgroundJobStep->startedAt->getTimestamp()) * 1000);
            }
        }
        if (!$options->isDebug()) {
            return $backgroundJobStep;
        }
        $argumentsJson = RequestSnapshot::shortenSecretsInText((string)json_encode($backgroundMechanicalOperation->toolArguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $backgroundJobStep->isArgumentsCut = mb_strlen($argumentsJson) > AgentTraceStep::ARGUMENTS_MAX_CHARS;
        $backgroundJobStep->argumentsJson = $backgroundJobStep->isArgumentsCut ? mb_substr($argumentsJson, 0, AgentTraceStep::ARGUMENTS_MAX_CHARS) : $argumentsJson;
        if ($resultText !== null) {
            $shownResultText = RequestSnapshot::shortenSecretsInText($resultText);
            $backgroundJobStep->resultChars = mb_strlen($shownResultText);
            $backgroundJobStep->isResultCut = $backgroundJobStep->resultChars > AgentTraceStep::RESULT_MAX_CHARS;
            $backgroundJobStep->result = $backgroundJobStep->isResultCut ? mb_substr($shownResultText, 0, AgentTraceStep::RESULT_MAX_CHARS) : $shownResultText;
        }
        if ($backgroundJobStep->toolName !== null) {
            $toolCatalogEntry = $this->findPackageAndSkillsOfTool($backgroundJobStep->toolName);
            $backgroundJobStep->toolPackageName = $toolCatalogEntry->packageName;
            $backgroundJobStep->toolSkillNames = $toolCatalogEntry->skillNames;
        }
        return $backgroundJobStep;
    }

    /**
     * A text of the assistant as the trace carries it ({@see AgentTurnTrace::$answerMessages}): the stored text, the
     * model that wrote it (in words; its name at the DEBUG level) and whether it is an interim text.
     *
     * @param AIConversationMessage $message an assistant text row
     * @param bool $isInterim whether the model call that wrote the text also issued tool calls
     * @param AgentTraceOptions $options
     * @return AgentTraceMessage
     */
    protected function buildAnswerMessage(AIConversationMessage $message, bool $isInterim, AgentTraceOptions $options): AgentTraceMessage
    {
        $answerMessage = AgentTraceMessage::fromMessage($message);
        $answerMessage->authorKind = AgentTraceMessage::AUTHOR_KIND_ASSISTANT;
        $answerMessage->isInterim = $isInterim;
        $modelName = (string)($message->aiModelName ?? ($message->requestSnapshot ?? null)?->modelName ?? '');
        if ($modelName !== '') {
            $answerMessage->modelLabel = $this->describeModelNameInWords($modelName);
            $answerMessage->modelName = $options->isDebug() ? $modelName : null;
        }
        $answerWidgets = new AgentTraceWidgets();
        foreach ($this->buildWidgetSteps($message, $options)->getElements() as $widgetStep) {
            if ($widgetStep->widget !== null) {
                $answerWidgets->add($widgetStep->widget);
            }
        }
        $answerMessage->widgets = !$answerWidgets->isEmpty() ? $answerWidgets : null;
        return $answerMessage;
    }

    /**
     * One stored message of a conversation with its WHOLE text ({@see AgentTraceMessage}, never cut): the read behind
     * a text the trace cut ({@see AgentTraceMessage::$isTextCut}). Only an owner's or an assistant's text and a signal
     * are read — the result of a tool call has its own read. Null when the conversation holds no such message. The
     * caller checks who may read the conversation.
     *
     * @param AIConversation $conversation a conversation the caller may read
     * @param int $messageId
     * @param AgentTraceOptions $options the level (the model name is DEBUG) and whether truncated rows are read
     * @return AgentTraceMessage|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws ReflectionException
     */
    public function findMessageWithWholeText(AIConversation $conversation, int $messageId, AgentTraceOptions $options): ?AgentTraceMessage
    {
        $message = $this->findTextOrSignalMessage($conversation, $messageId);
        if ($message === null || (!$options->includeTruncated && ($message->truncatedAt ?? null) !== null)) {
            return null;
        }
        $agentTraceMessage = AgentTraceMessage::fromMessage($message, null);
        if ($message->isAssistantText()) {
            $agentTraceMessage->authorKind = AgentTraceMessage::AUTHOR_KIND_ASSISTANT;
            $modelName = (string)($message->aiModelName ?? ($message->requestSnapshot ?? null)?->modelName ?? '');
            if ($modelName !== '') {
                $agentTraceMessage->modelLabel = $this->describeModelNameInWords($modelName);
                $agentTraceMessage->modelName = $options->isDebug() ? $modelName : null;
            }
        } else {
            $agentTraceMessage->authorKind = $this->resolveInitiatorAuthor($conversation, $message);
        }
        return $agentTraceMessage;
    }

    /**
     * @param AIConversationMessages $messages
     * @return bool Whether one of the rows is a call that loads skills or tools
     */
    protected function holdsLoadCall(AIConversationMessages $messages): bool
    {
        foreach ($messages->getElements() as $message) {
            if (($message->messageType ?? null) !== AIConversationMessage::MESSAGE_TOOL_CALL || !isset($message->toolCall)) {
                continue;
            }
            if (in_array($message->toolCall->name ?? null, self::LOAD_TOOL_NAMES, true) || ($message->toolCall->skillNamesLoadedByTheCall ?? []) !== []) {
                return true;
            }
        }
        return false;
    }

    /**
     * The tools each model call of a turn issued: the tool-call rows from the row that carries the call up to the row
     * of the next model call. Pure.
     *
     * @param AIConversationMessages $turnMessages the rows of the turn, in order
     * @return string[][] the tool names by the position of the model-call row in the turn
     */
    public function collectToolNamesOfModelCalls(AIConversationMessages $turnMessages): array
    {
        $toolNamesByModelCallPosition = [];
        $modelCallPosition = null;
        foreach ($turnMessages->getElements() as $messagePosition => $message) {
            if ($this->isModelCallRow($message)) {
                $modelCallPosition = $messagePosition;
                $toolNamesByModelCallPosition[$modelCallPosition] = [];
            }
            if ($modelCallPosition === null || ($message->messageType ?? null) !== AIConversationMessage::MESSAGE_TOOL_CALL || !isset($message->toolCall)) {
                continue;
            }
            // the result row of a detached call (`bgjob-<job>`) is the platform's, not a call the model step made
            if ($message->toolCall->isBackgroundJobResult) {
                continue;
            }
            $toolNamesByModelCallPosition[$modelCallPosition][] = (string)($message->toolCall->name ?? '');
        }
        return $toolNamesByModelCallPosition;
    }

    /**
     * Whether a row carries a model call: the usage of a call is stamped on the row it produced (an answer, the
     * tool-call row that heads a step, a signal the loop answered at).
     *
     * @param AIConversationMessage $message
     * @return bool
     */
    public function isModelCallRow(AIConversationMessage $message): bool
    {
        return (int)($message->inputTokens ?? 0) > 0;
    }

    /**
     * The step of the model call a row carries: a THINKING step with its duration at the STEPS level, a MODEL_CALL
     * step with the facts of the call and the loaded skills at the DEBUG level.
     *
     * @param AIConversationMessage $message
     * @param LoadedCapabilities|null $previousLoadedCapabilities the loaded set of the model call before
     * @param bool $isFirstModelCallOfTurn
     * @param AgentTraceOptions $options
     * @return AgentTraceModelCallStepBuild the step, and the loaded set the next model call is compared with
     */
    protected function buildModelCallStep(
        AIConversationMessage $message,
        ?LoadedCapabilities $previousLoadedCapabilities,
        bool $isFirstModelCallOfTurn,
        AgentTraceOptions $options
    ): AgentTraceModelCallStepBuild {
        $requestSnapshot = $message->requestSnapshot ?? null;
        $agentTraceStep = AgentTraceStep::ofKind($options->isDebug() ? AgentTraceStep::KIND_MODEL_CALL : AgentTraceStep::KIND_THINKING);
        $agentTraceStep->messageId = $message->id ?? null;
        $agentTraceStep->messageIndex = $message->indexInConversation ?? null;
        $agentTraceStep->stepId = AgentTraceStep::buildStepIdOfMessage($agentTraceStep->messageId, $agentTraceStep->messageIndex, AgentTraceStep::STEP_PART_MODEL);
        $agentTraceStep->modelLabel = $this->describeModelNameInWords((string)($message->aiModelName ?? $requestSnapshot?->modelName ?? ''));
        $agentTraceStep->reasoningTokens = $requestSnapshot?->wireReasoningTokens;
        $agentTraceStep->applyThinkingSummaryOfReasoningItems($requestSnapshot?->wireReasoningApi, $requestSnapshot?->wireReasoningItemsJson);
        $agentTraceStep->status = $message->status ?? null;
        $agentTraceStep->startedAt = $requestSnapshot?->sentAt ?? $message->getCreatedTime();
        $providerCallMs = isset($requestSnapshot->loopStepOverheadMs['egress']) ? (int)$requestSnapshot->loopStepOverheadMs['egress'] : null;
        $generationSeconds = $message->generationDurationInSeconds ?? null;
        $agentTraceStep->durationMs = $providerCallMs ?? ($generationSeconds !== null ? (int)round((float)$generationSeconds * 1000) : null);
        if (!$options->isDebug()) {
            return AgentTraceModelCallStepBuild::of($agentTraceStep, $previousLoadedCapabilities);
        }

        $agentTraceModelCall = new AgentTraceModelCall();
        $agentTraceModelCall->modelName = $message->aiModelName ?? $requestSnapshot?->modelName;
        $agentTraceModelCall->reasoningEffort = $requestSnapshot?->reasoningEffort;
        $agentTraceModelCall->wireApi = $requestSnapshot?->wireApi;
        $agentTraceModelCall->inputTokens = (int)($message->inputTokens ?? 0);
        $agentTraceModelCall->outputTokens = (int)($message->outputTokens ?? 0);
        $agentTraceModelCall->cachedInputTokens = (int)($message->cachedInputTokens ?? 0);
        $agentTraceModelCall->cacheWriteTokens = isset($message->cacheWriteTokens) ? (int)$message->cacheWriteTokens : null;
        $agentTraceModelCall->cachePercent = $agentTraceModelCall->inputTokens > 0
            ? round(100 * $agentTraceModelCall->cachedInputTokens / $agentTraceModelCall->inputTokens, 1)
            : null;
        $agentTraceModelCall->costInUSD = isset($message->costInUSD) ? (float)$message->costInUSD : null;
        $agentTraceModelCall->reasoningTokens = $requestSnapshot?->wireReasoningTokens;
        $agentTraceModelCall->forceToolChoice = $requestSnapshot?->forceToolChoice;
        $agentTraceModelCall->providerCallMs = $providerCallMs;
        if (is_array($requestSnapshot?->loopStepOverheadMs)) {
            $loopOverheadMs = 0;
            foreach ($requestSnapshot->loopStepOverheadMs as $overheadPart => $overheadMs) {
                // `wire` lies inside `egress`, which is the provider call itself
                if ($overheadPart !== 'egress' && $overheadPart !== 'wire' && is_numeric($overheadMs)) {
                    $loopOverheadMs += (int)$overheadMs;
                }
            }
            $agentTraceModelCall->loopOverheadMs = $loopOverheadMs;
        }
        $agentTraceModelCall->hasStoredPayload = ($requestSnapshot?->sentPayloadJson ?? '') !== '';
        $agentTraceModelCall->hasStoredRawResponse = ($requestSnapshot?->rawResponseJson ?? '') !== '';
        // the row that carries the usage of the call is the row the composition and the sent payload are asked with
        $agentTraceModelCall->contextMessageId = $message->id ?? null;
        $agentTraceModelCall->durationMs = $agentTraceStep->durationMs;
        $agentTraceModelCall->contextTokens = $agentTraceModelCall->inputTokens;
        $agentTraceModelCall->producedAnswerText = $message->isAssistantText() && trim((string)($message->message ?? '')) !== '';
        $agentTraceModelCall->toolDelivery = $requestSnapshot?->toolDelivery;
        $agentTraceModelCall->skillLoadingStrategy = $requestSnapshot?->skillLoadingStrategy;
        if (is_array($requestSnapshot?->loopStepOverheadMs)) {
            $loopOverheadPartsMs = [];
            foreach ($requestSnapshot->loopStepOverheadMs as $overheadPart => $overheadMs) {
                if (is_string($overheadPart) && is_numeric($overheadMs)) {
                    $loopOverheadPartsMs[$overheadPart] = (int)$overheadMs;
                }
            }
            $agentTraceModelCall->loopOverheadPartsMs = $loopOverheadPartsMs !== [] ? $loopOverheadPartsMs : null;
        }
        if (($requestSnapshot?->modelCallRetriesJson ?? '') !== '') {
            $modelCallRetries = json_decode((string)$requestSnapshot->modelCallRetriesJson, true);
            $agentTraceModelCall->retryCount = is_array($modelCallRetries) ? count($modelCallRetries) : null;
        }
        $agentTraceStep->modelCall = $agentTraceModelCall;

        if ($message->hasLoadedCapabilities()) {
            $loadedCapabilities = $message->getLoadedCapabilities();
            if ($loadedCapabilities !== null) {
                $isSameAsPrevious = $previousLoadedCapabilities !== null
                    && $this->buildLoadedNamesSignature($loadedCapabilities) === $this->buildLoadedNamesSignature($previousLoadedCapabilities);
                $agentTraceStep->loadedSkillsSameAsPreviousModelCall = $isSameAsPrevious;
                if ($isFirstModelCallOfTurn || !$isSameAsPrevious) {
                    $agentTraceStep->loadedSkills = $this->buildLoadedSkills($loadedCapabilities, $previousLoadedCapabilities);
                }
                $previousLoadedCapabilities = $loadedCapabilities;
            }
        }
        return AgentTraceModelCallStepBuild::of($agentTraceStep, $previousLoadedCapabilities);
    }

    /**
     * The names of a loaded set as one string: equal for two sets that hold the same skills and tools.
     *
     * @param LoadedCapabilities $loadedCapabilities
     * @return string
     */
    protected function buildLoadedNamesSignature(LoadedCapabilities $loadedCapabilities): string
    {
        $names = [];
        foreach ($loadedCapabilities->getElements() as $loadedCapability) {
            $names[] = $loadedCapability->type . ':' . $loadedCapability->name;
        }
        sort($names);
        return implode("\n", $names);
    }

    /**
     * The skills of a loaded set with their tools below them (a tool appears below each skill that brought it; tools
     * loaded without a skill are listed below an entry with an empty name), each marked new when the set of the model
     * call before did not hold it.
     *
     * @param LoadedCapabilities $loadedCapabilities
     * @param LoadedCapabilities|null $previousLoadedCapabilities null = nothing is marked new (no call to compare with)
     * @return AgentTraceLoadedSkills
     */
    public function buildLoadedSkills(LoadedCapabilities $loadedCapabilities, ?LoadedCapabilities $previousLoadedCapabilities): AgentTraceLoadedSkills
    {
        $previousNames = null;
        if ($previousLoadedCapabilities !== null) {
            $previousNames = [];
            foreach ($previousLoadedCapabilities->getElements() as $previousCapability) {
                $previousNames[$previousCapability->type . ':' . $previousCapability->name] = true;
            }
        }
        /** @var AgentTraceLoadedSkill[] $loadedSkillByName */
        $loadedSkillByName = [];
        foreach ($loadedCapabilities->getElements() as $loadedCapability) {
            if ($loadedCapability->type !== LoadedCapability::TYPE_SKILL) {
                continue;
            }
            $agentTraceLoadedSkill = new AgentTraceLoadedSkill();
            $agentTraceLoadedSkill->name = $loadedCapability->name;
            $agentTraceLoadedSkill->residentTokens = $loadedCapability->residentTokens;
            $agentTraceLoadedSkill->residentTokensWithTools = $loadedCapability->residentTokens;
            $agentTraceLoadedSkill->isAlwaysLoaded = $loadedCapability->isAlwaysLoaded;
            $agentTraceLoadedSkill->source = $loadedCapability->source;
            $agentTraceLoadedSkill->cause = AgentTraceSkillLoadEntry::resolveCause($loadedCapability->source, $loadedCapability->isAlwaysLoaded);
            $agentTraceLoadedSkill->isNew = $previousNames !== null && !isset($previousNames[LoadedCapability::TYPE_SKILL . ':' . $loadedCapability->name]);
            $loadedSkillByName[$loadedCapability->name] = $agentTraceLoadedSkill;
        }
        foreach ($loadedCapabilities->getElements() as $loadedCapability) {
            if ($loadedCapability->type !== LoadedCapability::TYPE_TOOL) {
                continue;
            }
            $parentSkillNames = array_values(array_filter(
                $loadedCapability->parentSkillNames,
                static fn (mixed $parentSkillName): bool => is_string($parentSkillName) && isset($loadedSkillByName[$parentSkillName])
            ));
            if ($parentSkillNames === []) {
                if (!isset($loadedSkillByName[''])) {
                    $loadedSkillByName[''] = new AgentTraceLoadedSkill();
                }
                $parentSkillNames = [''];
            }
            foreach ($parentSkillNames as $parentSkillName) {
                $agentTraceLoadedSkillTool = new AgentTraceLoadedSkillTool();
                $agentTraceLoadedSkillTool->name = $loadedCapability->name;
                $agentTraceLoadedSkillTool->residentTokens = $loadedCapability->residentTokens;
                $agentTraceLoadedSkillTool->usageCount = $loadedCapability->usageCountSinceLoad;
                $agentTraceLoadedSkillTool->isNew = $previousNames !== null && !isset($previousNames[LoadedCapability::TYPE_TOOL . ':' . $loadedCapability->name]);
                $loadedSkillByName[$parentSkillName]->tools->add($agentTraceLoadedSkillTool);
                $loadedSkillByName[$parentSkillName]->residentTokensWithTools += $loadedCapability->residentTokens;
            }
        }
        $agentTraceLoadedSkills = new AgentTraceLoadedSkills();
        foreach ($loadedSkillByName as $agentTraceLoadedSkill) {
            $agentTraceLoadedSkills->add($agentTraceLoadedSkill);
        }
        return $agentTraceLoadedSkills;
    }

    /**
     * The steps of one tool-call row: a SUB_AGENT step per sub-agent of a `delegate` call, else one step of the kind
     * the tool has (a load, a plan change, a call).
     *
     * @param AIConversationMessage $message
     * @param AIConversationFileChanges $fileChangesOfMessage
     * @param AgentTraceActivityLines $activityLines the narrated lines of the turn
     * @param string[] $childRunStateByConversationId
     * @param AIConversationCostRows $costRows the cost rows of the tree (DEBUG)
     * @param AgentTraceOptions $options
     * @return AgentTraceSteps
     */
    protected function buildToolCallSteps(
        AIConversationMessage $message,
        AIConversationFileChanges $fileChangesOfMessage,
        AgentTraceActivityLines $activityLines,
        array $childRunStateByConversationId,
        AIConversationCostRows $costRows,
        AgentTraceOptions $options
    ): AgentTraceSteps {
        $toolCall = $message->toolCall;
        $toolName = (string)($toolCall->name ?? '');
        $isDebug = $options->isDebug();
        if ($message->isDelegationCall() && isset($message->delegationResults)) {
            $subAgentSteps = new AgentTraceSteps();
            foreach ($message->delegationResults->buildSubAgentRecords($message)->getElements() as $subAgentRecord) {
                $subAgentStep = $this->buildToolCallBaseStep(AgentTraceStep::KIND_SUB_AGENT, $message, $toolCall, $activityLines, $options);
                $subAgentStep->subAgent = $this->buildSubAgent($subAgentRecord, $message, $childRunStateByConversationId, $costRows, $isDebug);
                $subAgentStep->stepId = AgentTraceStep::buildStepIdOfMessage(
                    $subAgentStep->messageId,
                    $subAgentStep->messageIndex,
                    AgentTraceStep::STEP_PART_AGENT . ($subAgentRecord->number ?? $subAgentSteps->count() + 1)
                );
                $subAgentStep->status = $subAgentStep->subAgent->status ?? $subAgentStep->status;
                $subAgentSteps->add($subAgentStep);
            }
            if (!$subAgentSteps->isEmpty()) {
                return $subAgentSteps;
            }
        }
        $kind = match (true) {
            $toolName === LoadSkillsTool::NAME, $toolName === LoadToolTool::NAME => AgentTraceStep::KIND_SKILL_LOAD,
            in_array($toolName, TaskPlan::PLAN_TOOL_NAMES, true) => AgentTraceStep::KIND_TASK_PLAN,
            default => AgentTraceStep::KIND_TOOL_CALL,
        };
        $agentTraceStep = $this->buildToolCallBaseStep($kind, $message, $toolCall, $activityLines, $options);
        if ($toolName === AgentCallToolDelivery::NAME) {
            // a `call_tool` row that kept its own name named no tool: the call was refused before any tool ran
            $agentTraceStep->isCallToolWithoutToolName = true;
            $agentTraceStep->status = AgentTraceStep::STATUS_ERROR;
        }
        if ($kind === AgentTraceStep::KIND_TASK_PLAN) {
            $taskPlanSnapshot = $message->taskPlanSnapshot ?? null;
            if ($taskPlanSnapshot !== null) {
                $agentTraceStep->taskPlanTitle = TaskPlan::readShownTitle($taskPlanSnapshot->title);
                $agentTraceStep->taskPlanItemCount = count($taskPlanSnapshot->getTopLevelItemKeys());
                $taskPlanItemStatusCounts = $taskPlanSnapshot->countTopLevelItemsByStatus();
                $agentTraceStep->taskPlanOpenItemCount = $taskPlanItemStatusCounts->open;
                $agentTraceStep->taskPlanDoneItemCount = $taskPlanItemStatusCounts->done;
                $agentTraceStep->taskPlanBlockedItemCount = $taskPlanItemStatusCounts->blocked;
                $agentTraceStep->taskPlanItems = $this->buildTaskPlanItems($taskPlanSnapshot, $isDebug);
            }
            $agentTraceStep->taskPlanCallOutcome = $toolCall->readTaskPlanCallOutcome();
            if ($isDebug) {
                // what the agent was told when the plan call was refused: the lines of the rejection block
                $agentTraceStep->taskPlanRejections = AgentTraceTaskPlanRejections::fromResultText($this->buildShownResultText($message));
            }
        }
        if ($kind === AgentTraceStep::KIND_SKILL_LOAD || ($toolCall->skillNamesLoadedByTheCall ?? []) !== []) {
            // what the call itself says; the turn trace replaces it with what the loaded sets of the rows tell
            $agentTraceStep->skillLoad = $this->buildSkillLoadOfCallAlone($message, $options);
        }
        foreach ($fileChangesOfMessage->getElements() as $fileChange) {
            $diffPreview = $isDebug && ($fileChange->diffPreview ?? '') !== '' ? RequestSnapshot::shortenSecretsInText((string)$fileChange->diffPreview) : null;
            $agentTraceFileChange = AgentTraceFileChange::fromFileChange($fileChange, $diffPreview);
            $agentTraceStep->fileChanges->add($agentTraceFileChange);
        }
        if ($kind === AgentTraceStep::KIND_TOOL_CALL) {
            foreach ($this->agentTraceStepEnrichers as $agentTraceStepEnricher) {
                try {
                    $agentTraceStepEnricher->enrichTraceStep($agentTraceStep, $message, $options);
                } catch (Throwable $enricherFailure) {
                    // one enricher never takes the trace down: the step stays as the package built it
                    DDDService::instance()->getLogger()->warning('[AgentConversationTrace] a step enricher failed', [
                        'enricher' => $agentTraceStepEnricher::class,
                        'messageId' => $message->id ?? null,
                        'reason' => $enricherFailure::class . ': ' . mb_substr($enricherFailure->getMessage(), 0, 200),
                    ]);
                }
            }
        }
        $agentTraceSteps = new AgentTraceSteps();
        $agentTraceSteps->add($agentTraceStep);
        return $agentTraceSteps;
    }

    /**
     * The steps of one tool-call message outside a turn trace (a chronicle of commands, a single read): built as in the
     * trace, the registered enrichers included, without a narrated line and without sub-agent totals.
     *
     * @param AIConversationMessage $toolCallMessage
     * @param AIConversationFileChanges $fileChangesOfMessage
     * @param AgentTraceOptions $options
     * @return AgentTraceSteps empty for a row that is no tool call
     */
    public function buildToolCallStepsOfMessage(AIConversationMessage $toolCallMessage, AIConversationFileChanges $fileChangesOfMessage, AgentTraceOptions $options): AgentTraceSteps
    {
        if (($toolCallMessage->messageType ?? null) !== AIConversationMessage::MESSAGE_TOOL_CALL || !isset($toolCallMessage->toolCall)) {
            return new AgentTraceSteps();
        }
        return $this->buildToolCallSteps($toolCallMessage, $fileChangesOfMessage, new AgentTraceActivityLines(), [], new AIConversationCostRows(), $options);
    }

    /**
     * What every step of a tool-call row carries: the tool, the status, the times, the line, the references and the
     * refusal flags; at the DEBUG level the arguments, the result and the execution cost.
     *
     * @param string $kind
     * @param AIConversationMessage $message
     * @param ToolCall $toolCall
     * @param AgentTraceActivityLines $activityLines the narrated lines of the turn
     * @param AgentTraceOptions $options
     * @return AgentTraceStep
     */
    protected function buildToolCallBaseStep(string $kind, AIConversationMessage $message, ToolCall $toolCall, AgentTraceActivityLines $activityLines, AgentTraceOptions $options): AgentTraceStep
    {
        $toolName = (string)($toolCall->name ?? '');
        $agentTraceStep = AgentTraceStep::ofKind($kind);
        $agentTraceStep->messageId = $message->id ?? null;
        $agentTraceStep->messageIndex = $message->indexInConversation ?? null;
        $agentTraceStep->stepId = AgentTraceStep::buildStepIdOfMessage($agentTraceStep->messageId, $agentTraceStep->messageIndex, AgentTraceStep::STEP_PART_CALL);
        $agentTraceStep->toolCallId = $toolCall->toolCallId ?? null;
        $agentTraceStep->toolName = $toolName !== '' ? $toolName : null;
        $agentTraceStep->deliveredThroughCallTool = (bool)($toolCall->deliveredThroughCallTool ?? false);
        $storedEffect = $toolCall->effect?->effect ?? null;
        $agentTraceStep->effect = $storedEffect ?? $toolCall->getEffect()?->effect;
        $agentTraceStep->status = $toolCall->status ?? ($message->status ?? null);
        $isRefusedControlCall = false;
        if ($agentTraceStep->status === AIConversationMessage::STATUS_FAILED && $toolName === WaitForSubAgentsTool::NAME) {
            // the tool answers FAILED to tell the model that the turn must go on or answer: a refusal by design, no failure
            $refusalReason = WaitForSubAgentsTool::findRefusalReasonOfResultText($toolCall->getDecodedResult()->contentText !== '' ? $toolCall->getDecodedResult()->contentText : (string)($toolCall->result ?? ''));
            if ($refusalReason !== null) {
                $isRefusedControlCall = true;
                $agentTraceStep->storedStatus = $agentTraceStep->status;
                $agentTraceStep->status = AgentTraceStep::STATUS_REFUSED;
                $agentTraceStep->refusalReason = $refusalReason;
            }
        }
        $agentTraceStep->startedAt = $this->parseExecutionStart($toolCall->executionStartedAt ?? null) ?? $message->getCreatedTime();
        $agentTraceStep->durationMs = ($toolCall->durationSeconds ?? null) !== null ? (int)round((float)$toolCall->durationSeconds * 1000) : null;
        $agentTraceStep->toolNameInWords = $this->describeToolNameInWords($toolName);
        $agentTraceStep->isSilent = $kind !== AgentTraceStep::KIND_TOOL_CALL && $kind !== AgentTraceStep::KIND_SUB_AGENT
            || in_array($toolName, self::SILENT_TOOL_NAMES, true)
            || ($toolName !== '' && MCPToolAttributeCatalog::hasAttributeOnToolName($toolName, MCPToolShowsNoActivityLine::class));
        $activityLine = isset($message->id) ? $activityLines->findOfMessageId($message->id) : null;
        if ($activityLine !== null && !($isRefusedControlCall && $activityLine->state === AgentActivityLine::STATE_FAILED)) {
            // a line that narrated a refused control call as a failure (written before the narrator skipped it) is not shown
            $agentTraceStep->line = $activityLine->line;
        }
        $agentTraceStep->entityReferences = $this->buildEntityReferences(is_array($toolCall->arguments ?? null) ? $toolCall->arguments : []);
        $agentTraceStep->recordChanges = $toolCall->recordChanges ?? null;
        $agentTraceStep->workedSubjects = $toolCall->workedSubjects ?? null;
        $agentTraceStep->workedSubjectsOmittedCount = $toolCall->workedSubjectsOmittedCount ?? 0;
        $agentTraceStep->outcome = $toolCall->outcome ?? null;
        $this->applyForegroundFacts($agentTraceStep, $toolCall, $toolName);
        // a step stored for the owner's click is asked by its widget: no approval card beside it
        $agentTraceStep->isAwaitingOwnerClick = (bool)($toolCall->wasHeldForOwnerClick ?? false);
        $agentTraceStep->wasHeldForOwnerConsent = (bool)($toolCall->wasHeldForOwnerConsent ?? false) && !$agentTraceStep->isAwaitingOwnerClick;
        $agentTraceStep->wasRefusedByGate = (bool)($toolCall->wasRefusedByGate ?? false);
        $agentTraceStep->wasRefusedAsDuplicate = (bool)($toolCall->wasRefusedAsDuplicate ?? false);
        $agentTraceStep->wasRefusedAsFinal = $toolCall->isRefusedAsFinal();
        $agentTraceStep->wasRefusedTemporarily = $toolCall->isRefusedTemporarily();
        $agentTraceStep->wasRemovedForSecurity = ($toolCall->injectionScreening ?? null) === ToolCall::INJECTION_SCREENING_REMOVED;
        $agentTraceStep->emittedBatchId = $toolCall->emittedBatchId ?? null;
        if (!$options->isDebug()) {
            return $agentTraceStep;
        }

        $argumentsJson = RequestSnapshot::shortenSecretsInText($toolCall->argumentsAsJson());
        $agentTraceStep->isArgumentsCut = mb_strlen($argumentsJson) > AgentTraceStep::ARGUMENTS_MAX_CHARS;
        $agentTraceStep->argumentsJson = $agentTraceStep->isArgumentsCut ? mb_substr($argumentsJson, 0, AgentTraceStep::ARGUMENTS_MAX_CHARS) : $argumentsJson;
        $resultText = $this->buildShownResultText($message);
        $agentTraceStep->resultChars = mb_strlen($resultText);
        $agentTraceStep->isResultCut = $agentTraceStep->resultChars > AgentTraceStep::RESULT_MAX_CHARS;
        $agentTraceStep->result = $agentTraceStep->isResultCut ? mb_substr($resultText, 0, AgentTraceStep::RESULT_MAX_CHARS) : $resultText;
        $executionCostInUSD = $toolCall->getExecutionCostInUSD();
        $agentTraceStep->executionCostInUSD = $executionCostInUSD > 0 ? $executionCostInUSD : null;
        $agentTraceStep->loadedSkillNames = ($toolCall->skillNamesLoadedByTheCall ?? []) !== [] ? array_values($toolCall->skillNamesLoadedByTheCall) : null;
        if ($toolName !== '') {
            $toolCatalogEntry = $this->findPackageAndSkillsOfTool($toolName);
            $agentTraceStep->toolPackageName = $toolCatalogEntry->packageName;
            $agentTraceStep->toolSkillNames = $toolCatalogEntry->skillNames;
        }
        return $agentTraceStep;
    }

    /**
     * The foreground facts of a call of a background-job tool, or of a call that announced a job through a phase (a
     * page capture): how long
     * the call held the turn (its duration; for a detached call the time until it detached; the foreground phases it
     * reported when longer) against the detach window. A call of any other tool keeps both null.
     */
    protected function applyForegroundFacts(AgentTraceStep $agentTraceStep, ToolCall $toolCall, string $toolName): void
    {
        $announcesBackgroundJob = $toolCall->outcome?->announcesBackgroundJob() ?? false;
        if ($toolName === '' || (!$announcesBackgroundJob && !MCPToolAttributeCatalog::hasAttributeOnToolName($toolName, MCPToolRunsAsBackgroundJob::class))) {
            return;
        }
        $agentTraceStep->runsAsBackgroundJobTool = true;
        if (($toolCall->isBackgroundJobResult ?? false) === true) {
            // the row that carries a detached call's result: its time ran in the background
            return;
        }
        $phaseForegroundMs = $toolCall->outcome?->findForegroundMs();
        $agentTraceStep->foregroundMs = max($agentTraceStep->durationMs ?? 0, $phaseForegroundMs ?? 0) ?: $agentTraceStep->durationMs;
        $agentTraceStep->detachWindowMs = $this->findDetachWindowMs();
    }

    /** `AI.backgroundJobs.detachWindowSeconds` in milliseconds, read once per trace service */
    protected function findDetachWindowMs(): int
    {
        if ($this->detachWindowMs === null) {
            /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
            $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
            $this->detachWindowMs = max(1, $agentBackgroundJobsService->getDetachWindowSeconds()) * 1000;
        }
        return $this->detachWindowMs;
    }

    /**
     * The MCP package of a tool and the skills that bring that package, by the tool catalog (code metadata, built once
     * per process; no query). Nulls for a name the catalog does not know (a tool of the loop, a tool removed since).
     *
     * @param string $toolName
     * @return AgentTraceToolCatalogEntry the short class name of the package and the skill names
     */
    public function findPackageAndSkillsOfTool(string $toolName): AgentTraceToolCatalogEntry
    {
        try {
            $toolMethod = MCPToolAttributeCatalog::getToolMethodsByToolName()[$toolName] ?? null;
            if ($toolMethod === null) {
                return AgentTraceToolCatalogEntry::of(null, null);
            }
            if ($this->skillNamesByPackageClass === null) {
                $skillNamesByPackageClass = [];
                foreach (AISkill::getInstallationPackageClassesBySkillName() as $skillName => $packageClasses) {
                    foreach ($packageClasses as $packageClass) {
                        $skillNamesByPackageClass[$packageClass][] = (string)$skillName;
                    }
                }
                $this->skillNamesByPackageClass = $skillNamesByPackageClass;
            }
            $packageReflectionClass = $toolMethod->getDeclaringClass();
            $skillNames = $this->skillNamesByPackageClass[$packageReflectionClass->getName()] ?? [];
            return AgentTraceToolCatalogEntry::of($packageReflectionClass->getShortName(), $skillNames !== [] ? array_slice($skillNames, 0, AgentTraceStep::MAX_TOOL_SKILL_NAMES) : null);
        } catch (Throwable $catalogFailure) {
            // the catalog is an addition to the step, never a reason to lose the trace
            DDDService::instance()->getLogger()->warning('[AgentConversationTrace] the tool catalog could not be read', [
                'toolName' => $toolName,
                'reason' => $catalogFailure::class . ': ' . mb_substr($catalogFailure->getMessage(), 0, 200),
            ]);
            $this->skillNamesByPackageClass ??= [];
            return AgentTraceToolCatalogEntry::of(null, null);
        }
    }

    /**
     * The items of a task plan as the trace shows them: each with its position, its title and its state, at most
     * {@see AgentTraceTaskPlanItem::MAX_ITEMS}.
     *
     * @param TaskPlan $taskPlan
     * @return AgentTraceTaskPlanItems|null null for a plan without items
     */
    public function buildTaskPlanItems(TaskPlan $taskPlan, bool $isDebug = false): ?AgentTraceTaskPlanItems
    {
        $taskPlanItemAddresses = $taskPlan->items?->buildItemAddresses()->getElements() ?? [];
        $agentTraceTaskPlanItems = new AgentTraceTaskPlanItems();
        foreach (array_slice(array_values($taskPlanItemAddresses), 0, AgentTraceTaskPlanItem::MAX_ITEMS) as $taskPlanItemAddress) {
            $title = (string)($taskPlanItemAddress->item->ownerFacingTitle ?? '') !== '' ? (string)$taskPlanItemAddress->item->ownerFacingTitle : $taskPlanItemAddress->item->text;
            $agentTraceTaskPlanItem = AgentTraceTaskPlanItem::fromItemAddress($taskPlanItemAddress, RequestSnapshot::shortenSecretsInText($title), $isDebug);
            $agentTraceTaskPlanItems->add($agentTraceTaskPlanItem);
        }
        return !$agentTraceTaskPlanItems->isEmpty() ? $agentTraceTaskPlanItems : null;
    }

    /**
     * The names a load call asked for, as the model wrote them.
     *
     * @param ToolCall $toolCall a `load_skills` or `load_tool` call
     * @return string[]
     */
    protected function readRequestedNamesOfLoadCall(ToolCall $toolCall): array
    {
        $argumentName = self::LOAD_TOOL_NAME_ARGUMENTS[(string)($toolCall->name ?? '')] ?? null;
        $requestedValue = $argumentName !== null && is_array($toolCall->arguments ?? null) ? ($toolCall->arguments[$argumentName] ?? null) : null;
        if (is_string($requestedValue)) {
            $requestedValue = [$requestedValue];
        }
        $requestedNames = [];
        foreach (is_array($requestedValue) ? $requestedValue : [] as $requestedName) {
            if (is_string($requestedName) && trim($requestedName) !== '') {
                $requestedNames[] = trim($requestedName);
            }
        }
        return array_values(array_unique($requestedNames));
    }

    /**
     * What a call that loads says by itself, without the loaded sets of the rows: the stored flags, the names it asked
     * for and the refusal sentence of its result. Null for a call that loads nothing by its kind.
     *
     * @param AIConversationMessage $message a tool-call row
     * @param AgentTraceOptions $options
     * @return AgentTraceSkillLoad|null
     */
    protected function buildSkillLoadOfCallAlone(AIConversationMessage $message, AgentTraceOptions $options): ?AgentTraceSkillLoad
    {
        $toolCall = $message->toolCall ?? null;
        if ($toolCall === null) {
            return null;
        }
        $isLoadCall = in_array($toolCall->name ?? null, self::LOAD_TOOL_NAMES, true);
        $skillNamesLoadedByTheCall = array_values($toolCall->skillNamesLoadedByTheCall ?? []);
        if (!$isLoadCall && $skillNamesLoadedByTheCall === []) {
            return null;
        }
        $agentTraceSkillLoad = new AgentTraceSkillLoad();
        $agentTraceSkillLoad->cause = $isLoadCall ? AgentTraceSkillLoad::CAUSE_MODEL : AgentTraceSkillLoad::CAUSE_TOOL_CALL;
        $agentTraceSkillLoad->loadedNothing = (bool)($toolCall->loadSkillsCallLoadedNothing ?? false);
        $agentTraceSkillLoad->namedNoSkill = (bool)($toolCall->loadSkillsCallNamedNoSkill ?? false);
        $agentTraceSkillLoad->loadedCount = count($skillNamesLoadedByTheCall);
        if (!$options->isDebug()) {
            return $agentTraceSkillLoad;
        }
        if ($isLoadCall) {
            $agentTraceSkillLoad->requestedNames = $this->readRequestedNamesOfLoadCall($toolCall);
            $agentTraceSkillLoad->notLoadedText = AgentTraceSkillLoad::extractNotLoadedText($this->buildShownResultText($message));
        }
        $skillLoadEntries = new AgentTraceSkillLoadEntries();
        foreach ($skillNamesLoadedByTheCall as $skillName) {
            $skillLoadEntry = new AgentTraceSkillLoadEntry();
            $skillLoadEntry->name = (string)$skillName;
            $skillLoadEntry->cause = AgentTraceSkillLoadEntry::CAUSE_TOOL_CALL;
            $skillLoadEntries->add($skillLoadEntry);
        }
        $agentTraceSkillLoad->skills = !$skillLoadEntries->isEmpty() ? $skillLoadEntries : null;
        return $agentTraceSkillLoad;
    }

    /**
     * What the call of a row loaded, told against the loaded set of the row before: each requested name with its
     * outcome (loaded, loaded already, not loaded), its weight and its tools. Null for a row whose call loads nothing
     * by its kind.
     *
     * @param AIConversationMessage $message
     * @param LoadedCapabilities $loadedCapabilitiesOfRow the loaded set of the row (after its call)
     * @param LoadedCapabilities|null $loadedCapabilitiesBefore the loaded set of the row before; null = unknown
     * @param AgentTraceOptions $options
     * @return AgentTraceSkillLoad|null
     */
    protected function buildSkillLoadOfCall(
        AIConversationMessage $message,
        LoadedCapabilities $loadedCapabilitiesOfRow,
        ?LoadedCapabilities $loadedCapabilitiesBefore,
        AgentTraceOptions $options
    ): ?AgentTraceSkillLoad {
        if (($message->messageType ?? null) !== AIConversationMessage::MESSAGE_TOOL_CALL) {
            return null;
        }
        $agentTraceSkillLoad = $this->buildSkillLoadOfCallAlone($message, $options);
        if ($agentTraceSkillLoad === null) {
            return null;
        }
        $isLoadCall = $agentTraceSkillLoad->cause === AgentTraceSkillLoad::CAUSE_MODEL;
        $requestedNames = $isLoadCall ? $this->readRequestedNamesOfLoadCall($message->toolCall) : array_values($message->toolCall->skillNamesLoadedByTheCall ?? []);
        $skillLoadEntries = new AgentTraceSkillLoadEntries();
        $loadedCount = 0;
        $notLoadedCount = 0;
        foreach ($requestedNames as $requestedName) {
            $nameKey = $this->buildLoadedNameKey($requestedName);
            $loadedCapability = $this->findLoadedCapabilityByNameKey($loadedCapabilitiesOfRow, $nameKey);
            $skillLoadEntry = new AgentTraceSkillLoadEntry();
            $skillLoadEntry->name = $loadedCapability?->name ?? $requestedName;
            $skillLoadEntry->type = $loadedCapability?->type ?? (($message->toolCall->name ?? null) === LoadToolTool::NAME ? LoadedCapability::TYPE_TOOL : LoadedCapability::TYPE_SKILL);
            if ($loadedCapability === null) {
                $skillLoadEntry->outcome = AgentTraceSkillLoadEntry::OUTCOME_NOT_LOADED;
                $notLoadedCount++;
            } elseif ($loadedCapabilitiesBefore !== null && $this->findLoadedCapabilityByNameKey($loadedCapabilitiesBefore, $nameKey) !== null) {
                $skillLoadEntry->outcome = AgentTraceSkillLoadEntry::OUTCOME_ALREADY_LOADED;
                $skillLoadEntry->cause = AgentTraceSkillLoadEntry::resolveCause($loadedCapability->source, $loadedCapability->isAlwaysLoaded);
            } else {
                $skillLoadEntry->outcome = AgentTraceSkillLoadEntry::OUTCOME_LOADED;
                $skillLoadEntry->cause = $isLoadCall ? AgentTraceSkillLoadEntry::CAUSE_MODEL : AgentTraceSkillLoadEntry::CAUSE_TOOL_CALL;
                $loadedCount++;
            }
            if ($loadedCapability !== null) {
                $this->fillWeightAndToolsOfSkillLoadEntry($skillLoadEntry, $loadedCapability, $loadedCapabilitiesOfRow);
            }
            $skillLoadEntries->add($skillLoadEntry);
        }
        $agentTraceSkillLoad->loadedCount = $loadedCount;
        $agentTraceSkillLoad->notLoadedCount = $notLoadedCount;
        if ($options->isDebug()) {
            $agentTraceSkillLoad->skills = !$skillLoadEntries->isEmpty() ? $skillLoadEntries : null;
        }
        return $agentTraceSkillLoad;
    }

    /**
     * DEBUG: the step of the skills a row holds that the row before did not hold and no call of the row asked for:
     * loaded by the decision model, by a plan item, by the structure of the conversation, or always loaded. Null when
     * the row holds no such skill, or when the set of the row before is unknown.
     *
     * @param AIConversationMessage $message
     * @param LoadedCapabilities $loadedCapabilitiesOfRow
     * @param LoadedCapabilities|null $loadedCapabilitiesBefore null = unknown
     * @return AgentTraceStep|null
     */
    protected function buildPreloadStep(AIConversationMessage $message, LoadedCapabilities $loadedCapabilitiesOfRow, ?LoadedCapabilities $loadedCapabilitiesBefore): ?AgentTraceStep
    {
        if ($loadedCapabilitiesBefore === null) {
            return null;
        }
        $nameKeysBefore = [];
        foreach ($loadedCapabilitiesBefore->getElements() as $capabilityBefore) {
            $nameKeysBefore[$this->buildLoadedNameKey($capabilityBefore->name)] = true;
        }
        $nameKeysOfOwnCall = [];
        $toolCall = ($message->messageType ?? null) === AIConversationMessage::MESSAGE_TOOL_CALL ? ($message->toolCall ?? null) : null;
        if ($toolCall !== null) {
            foreach ([...$this->readRequestedNamesOfLoadCall($toolCall), ...array_values($toolCall->skillNamesLoadedByTheCall ?? [])] as $nameOfOwnCall) {
                $nameKeysOfOwnCall[$this->buildLoadedNameKey((string)$nameOfOwnCall)] = true;
            }
        }
        $skillLoadEntries = new AgentTraceSkillLoadEntries();
        foreach ($loadedCapabilitiesOfRow->getElements() as $loadedCapability) {
            $nameKey = $this->buildLoadedNameKey($loadedCapability->name);
            if ($loadedCapability->type !== LoadedCapability::TYPE_SKILL || isset($nameKeysBefore[$nameKey]) || isset($nameKeysOfOwnCall[$nameKey])) {
                continue;
            }
            // a skill the model loaded with a call is told on the step of that call, never here
            if ($toolCall !== null && in_array($toolCall->name ?? null, self::LOAD_TOOL_NAMES, true) && ($loadedCapability->source ?? LoadedCapability::SOURCE_MODEL) === LoadedCapability::SOURCE_MODEL && !$loadedCapability->isAlwaysLoaded) {
                continue;
            }
            $skillLoadEntry = new AgentTraceSkillLoadEntry();
            $skillLoadEntry->name = $loadedCapability->name;
            $skillLoadEntry->outcome = AgentTraceSkillLoadEntry::OUTCOME_LOADED;
            $skillLoadEntry->cause = AgentTraceSkillLoadEntry::resolveCause($loadedCapability->source, $loadedCapability->isAlwaysLoaded);
            $this->fillWeightAndToolsOfSkillLoadEntry($skillLoadEntry, $loadedCapability, $loadedCapabilitiesOfRow);
            $skillLoadEntries->add($skillLoadEntry);
        }
        if ($skillLoadEntries->isEmpty()) {
            return null;
        }
        $agentTraceSkillLoad = new AgentTraceSkillLoad();
        $agentTraceSkillLoad->cause = AgentTraceSkillLoad::CAUSE_PRELOAD;
        $agentTraceSkillLoad->loadedCount = $skillLoadEntries->count();
        $agentTraceSkillLoad->skills = $skillLoadEntries;
        $preloadStep = AgentTraceStep::ofKind(AgentTraceStep::KIND_SKILL_LOAD);
        $preloadStep->messageId = $message->id ?? null;
        $preloadStep->messageIndex = $message->indexInConversation ?? null;
        $preloadStep->stepId = AgentTraceStep::buildStepIdOfMessage($preloadStep->messageId, $preloadStep->messageIndex, AgentTraceStep::STEP_PART_PRELOAD);
        $preloadStep->startedAt = $message->getCreatedTime();
        $preloadStep->status = AIConversationMessage::STATUS_COMPLETED;
        $preloadStep->isSilent = true;
        $preloadStep->skillLoad = $agentTraceSkillLoad;
        $preloadStep->line = AgentTraceSkillLoad::buildPreloadLine($skillLoadEntries);
        return $preloadStep;
    }

    /**
     * The weight of a loaded skill and its loaded tools on an entry of a skill load.
     *
     * @param AgentTraceSkillLoadEntry $skillLoadEntry updated
     * @param LoadedCapability $loadedCapability the skill or the tool of the entry
     * @param LoadedCapabilities $loadedCapabilities the set that holds it
     * @return void
     */
    protected function fillWeightAndToolsOfSkillLoadEntry(AgentTraceSkillLoadEntry $skillLoadEntry, LoadedCapability $loadedCapability, LoadedCapabilities $loadedCapabilities): void
    {
        $skillLoadEntry->type = $loadedCapability->type;
        $skillLoadEntry->residentTokens = $loadedCapability->residentTokens;
        if ($loadedCapability->type !== LoadedCapability::TYPE_SKILL) {
            return;
        }
        $skillLoadEntry->residentTokensWithTools = $loadedCapability->residentTokens;
        foreach ($loadedCapabilities->getElements() as $toolCapability) {
            if ($toolCapability->type !== LoadedCapability::TYPE_TOOL || !in_array($loadedCapability->name, $toolCapability->parentSkillNames, true)) {
                continue;
            }
            $agentTraceLoadedSkillTool = new AgentTraceLoadedSkillTool();
            $agentTraceLoadedSkillTool->name = $toolCapability->name;
            $agentTraceLoadedSkillTool->residentTokens = $toolCapability->residentTokens;
            $agentTraceLoadedSkillTool->usageCount = $toolCapability->usageCountSinceLoad;
            $skillLoadEntry->tools->add($agentTraceLoadedSkillTool);
            $skillLoadEntry->residentTokensWithTools += $toolCapability->residentTokens;
        }
    }

    /**
     * @param LoadedCapabilities $loadedCapabilities
     * @param string $nameKey the key of a name ({@see self::buildLoadedNameKey()})
     * @return LoadedCapability|null The capability of the set with that key; a skill wins over a tool of the same name, else the newest one
     */
    protected function findLoadedCapabilityByNameKey(LoadedCapabilities $loadedCapabilities, string $nameKey): ?LoadedCapability
    {
        $foundCapability = null;
        foreach ($loadedCapabilities->getElements() as $loadedCapability) {
            if ($this->buildLoadedNameKey($loadedCapability->name) !== $nameKey) {
                continue;
            }
            if ($foundCapability === null || $loadedCapability->type === LoadedCapability::TYPE_SKILL) {
                $foundCapability = $loadedCapability;
            }
        }
        return $foundCapability;
    }

    /**
     * @param string $name the name of a skill or a tool, as stored or as a model wrote it
     * @return string the name without regard to case and surrounding space: what two spellings of one name share
     */
    protected function buildLoadedNameKey(string $name): string
    {
        return mb_strtolower(trim($name));
    }

    /**
     * A comma-separated list of model names in words ({@see describeModelNameInWords()}), each name once, joined by
     * ", "; null for none.
     *
     * @param string|null $modelNames
     * @return string|null
     */
    public function describeModelNamesInWords(?string $modelNames): ?string
    {
        $labels = [];
        foreach (explode(',', (string)$modelNames) as $modelName) {
            $label = $this->describeModelNameInWords(trim($modelName));
            if ($label !== null && $label !== '') {
                $labels[$label] = $label;
            }
        }
        return $labels === [] ? null : implode(', ', $labels);
    }

    /**
     * A model name in words: the display name of its customer selection in the model catalog
     * (`AI.models.<name>.agentCustomerSelection.displayName`) when the application gives one, otherwise its catalog
     * name without the provider, `_` as a space.
     *
     * @param string $modelName
     * @return string|null
     */
    public function describeModelNameInWords(string $modelName): ?string
    {
        if ($modelName === '') {
            return null;
        }
        $displayName = $this->findModelDisplayName($modelName);
        if ($displayName !== null) {
            return $displayName;
        }
        $dotPosition = strpos($modelName, '.');
        $nameWithoutProvider = $dotPosition !== false && $dotPosition < strlen($modelName) - 1 ? substr($modelName, $dotPosition + 1) : $modelName;
        return trim(str_replace('_', ' ', $nameWithoutProvider));
    }

    /**
     * The display name the model catalog gives a model for the customer selection; null when it gives none.
     *
     * @param string $modelName
     * @return string|null
     */
    protected function findModelDisplayName(string $modelName): ?string
    {
        $displayName = $this->readModelsConfig()[$modelName]['agentCustomerSelection']['displayName'] ?? null;
        return is_string($displayName) && trim($displayName) !== '' ? trim($displayName) : null;
    }

    /**
     * The model catalog (`AI.models`); an empty list when the application configures none.
     *
     * @return array
     */
    protected function readModelsConfig(): array
    {
        $modelsConfig = Config::get('AI.models');
        return is_array($modelsConfig) ? $modelsConfig : [];
    }

    /**
     * The whole result of a tool call as the trace shows it: the text of the stored result (the text content of the
     * envelope when it is one), credentials shortened. The trace cuts it; the read of one result does not.
     *
     * @param AIConversationMessage $toolCallMessage
     * @return string
     */
    public function buildShownResultText(AIConversationMessage $toolCallMessage): string
    {
        if (!isset($toolCallMessage->toolCall)) {
            return '';
        }
        if ($toolCallMessage->isDelegationCall()) {
            return RequestSnapshot::shortenSecretsInText($toolCallMessage->getToolResultText());
        }
        $contentText = $toolCallMessage->toolCall->getDecodedResult()->contentText;
        $resultText = $contentText !== '' ? $contentText : (string)($toolCallMessage->toolCall->result ?? '');
        return RequestSnapshot::shortenSecretsInText($resultText);
    }

    /**
     * The records a call names by id: every integer argument whose name ends in `Id`, and the first
     * {@see AgentTraceStep::MAX_ENTITY_REFERENCES_PER_LIST} integers of a list whose name ends in `Ids`; nested
     * arguments are searched {@see self::ENTITY_REFERENCE_MAX_DEPTH} levels deep. Pure.
     *
     * @param array $arguments the arguments of the call
     * @param int $depth
     * @return AgentTraceEntityReferences at most {@see self::MAX_ENTITY_REFERENCES_PER_STEP}
     */
    public function buildEntityReferences(array $arguments, int $depth = 1): AgentTraceEntityReferences
    {
        $entityReferences = new AgentTraceEntityReferences();
        foreach ($arguments as $argumentName => $argumentValue) {
            if ($entityReferences->count() >= self::MAX_ENTITY_REFERENCES_PER_STEP) {
                break;
            }
            if (is_string($argumentName) && preg_match('/[a-z0-9]Id$/', $argumentName) === 1 && $this->isPositiveInteger($argumentValue)) {
                $agentTraceEntityReference = AgentTraceEntityReference::of($argumentName, (int)$argumentValue);
                $entityReferences->add($agentTraceEntityReference);
                continue;
            }
            if (is_string($argumentName) && preg_match('/[a-z0-9]Ids$/', $argumentName) === 1 && is_array($argumentValue) && array_is_list($argumentValue)) {
                $idsOfList = 0;
                foreach ($argumentValue as $listValue) {
                    if ($idsOfList >= AgentTraceStep::MAX_ENTITY_REFERENCES_PER_LIST) {
                        break;
                    }
                    if ($this->isPositiveInteger($listValue) && $entityReferences->count() < self::MAX_ENTITY_REFERENCES_PER_STEP) {
                        $agentTraceEntityReference = AgentTraceEntityReference::of($argumentName, (int)$listValue);
                        $entityReferences->add($agentTraceEntityReference);
                        $idsOfList++;
                    }
                }
                continue;
            }
            if (is_array($argumentValue) && $depth < self::ENTITY_REFERENCE_MAX_DEPTH) {
                foreach ($this->buildEntityReferences($argumentValue, $depth + 1)->getElements() as $nestedEntityReference) {
                    if ($entityReferences->count() < self::MAX_ENTITY_REFERENCES_PER_STEP) {
                        $entityReferences->add($nestedEntityReference);
                    }
                }
            }
        }
        return $entityReferences;
    }

    /**
     * @param mixed $value
     * @return bool Whether the value is a whole number above zero (an integer, or a string of digits as some models send ids)
     */
    protected function isPositiveInteger(mixed $value): bool
    {
        if (is_int($value)) {
            return $value > 0;
        }
        return is_string($value) && $value !== '' && strlen($value) <= 18 && ctype_digit($value) && (int)$value > 0;
    }

    /**
     * A tool name in words: `searchServiceAreas` and `search_service_areas` read "search service areas".
     *
     * @param string $toolName
     * @return string|null
     */
    public function describeToolNameInWords(string $toolName): ?string
    {
        if ($toolName === '') {
            return null;
        }
        $words = (string)preg_replace('/(?<!^)(?<![A-Z_ ])[A-Z]/', ' $0', str_replace(['_', '.'], ' ', $toolName));
        return mb_strtolower(trim((string)preg_replace('/\s+/', ' ', $words)));
    }

    /**
     * @param string|null $executionStartedAt the stored start of a call (`Y-m-d H:i:s.v`, or without milliseconds)
     * @return DateTime|null
     */
    protected function parseExecutionStart(?string $executionStartedAt): ?DateTime
    {
        if ($executionStartedAt === null || $executionStartedAt === '') {
            return null;
        }
        foreach (['Y-m-d H:i:s.v', 'Y-m-d H:i:s.u', 'Y-m-d H:i:s'] as $format) {
            $parsed = DateTime::createFromFormat($format, $executionStartedAt);
            if ($parsed instanceof DateTime) {
                return $parsed;
            }
        }
        return null;
    }

    /**
     * A sub-agent of a `delegate` call as the trace shows it.
     *
     * @param DelegationSubAgentRecord $subAgentRecord
     * @param AIConversationMessage $delegateCallMessage
     * @param string[] $childRunStateByConversationId
     * @param AIConversationCostRows $costRows the cost rows of the tree (DEBUG)
     * @param bool $isDebug
     * @return AgentTraceSubAgent
     */
    public function buildSubAgent(
        DelegationSubAgentRecord $subAgentRecord,
        AIConversationMessage $delegateCallMessage,
        array $childRunStateByConversationId,
        AIConversationCostRows $costRows,
        bool $isDebug
    ): AgentTraceSubAgent {
        $agentTraceSubAgent = new AgentTraceSubAgent();
        $agentTraceSubAgent->number = $subAgentRecord->number;
        $agentTraceSubAgent->label = $subAgentRecord->label !== '' ? $subAgentRecord->label : $subAgentRecord->buildName();
        $task = $subAgentRecord->task;
        if ($task instanceof AgentDelegationAgentTask) {
            $agentTraceSubAgent->taskKind = AgentDelegationTask::KIND_AGENT;
            $agentTraceSubAgent->taskText = $task->taskText;
            $agentTraceSubAgent->skillNames = array_values($task->skillNames);
        } elseif ($task instanceof AgentDelegationToolRunTask) {
            $agentTraceSubAgent->taskKind = AgentDelegationTask::KIND_TOOL_RUN;
            $agentTraceSubAgent->toolName = $task->toolName !== '' ? $task->toolName : null;
            $agentTraceSubAgent->operationName = $task->legacyBackgroundOperationName ?? BackgroundMechanicalOperationPurpose::OPERATION_EXECUTE_TOOL;
            $agentTraceSubAgent->backgroundJobKey = AgentTraceSubAgent::buildBackgroundJobKey($agentTraceSubAgent->operationName, $agentTraceSubAgent->toolName);
            $agentTraceSubAgent->taskText = $task->buildLabelLine();
            $agentTraceSubAgent->skillNames = array_values($task->requestedSeedSkillNames);
        } elseif ($task instanceof AgentDelegationAwaitedRunTask) {
            $agentTraceSubAgent->taskKind = AgentDelegationAwaitedRunTask::KIND_AWAITED_RUN;
            $agentTraceSubAgent->taskText = $task->buildDefaultLabel();
        }
        if ($agentTraceSubAgent->taskText !== null) {
            $taskText = RequestSnapshot::shortenSecretsInText($agentTraceSubAgent->taskText);
            $agentTraceSubAgent->taskText = mb_strlen($taskText) > AgentTraceSubAgent::TASK_TEXT_MAX_CHARS
                ? mb_substr($taskText, 0, AgentTraceSubAgent::TASK_TEXT_MAX_CHARS)
                : $taskText;
        }
        $agentTraceSubAgent->childConversationId = $subAgentRecord->childConversationId;
        $agentTraceSubAgent->delegateCallMessageId = $delegateCallMessage->id ?? null;
        $agentTraceSubAgent->requestedByToolName = $subAgentRecord->requestedByToolName;
        $agentTraceSubAgent->notifiesParentWithoutResuming = $subAgentRecord->notifiesParentWithoutResuming;
        $agentTraceSubAgent->currentRunNumber = $subAgentRecord->currentRunNumber;
        $agentTraceSubAgent->status = $subAgentRecord->getCurrentRun()?->status;
        $everyRunCarriesTokens = true;
        foreach ($subAgentRecord->runs->getRunsInOrder() as $delegationSubAgentRun) {
            $agentTraceSubAgentRun = AgentTraceSubAgentRun::fromRun($delegationSubAgentRun, $isDebug);
            $everyRunCarriesTokens = $everyRunCarriesTokens && $agentTraceSubAgentRun->hasTokenStamp();
            $agentTraceSubAgent->runs->add($agentTraceSubAgentRun);
            if ($agentTraceSubAgentRun->runNumber === $subAgentRecord->currentRunNumber) {
                // a run that answered with the serialized response of a tool reads as the text of that response
                $agentTraceSubAgent->verdictText = $agentTraceSubAgentRun->isToolResponse ? $agentTraceSubAgentRun->resultText : $agentTraceSubAgentRun->verdict;
                $agentTraceSubAgent->resultText = $agentTraceSubAgentRun->resultText;
                $agentTraceSubAgent->isResultTextCut = $agentTraceSubAgentRun->isResultTextCut;
                $agentTraceSubAgent->durationMs = $agentTraceSubAgentRun->startedAt !== null && $agentTraceSubAgentRun->finishedAt !== null
                    ? max(0, ($agentTraceSubAgentRun->finishedAt->getTimestamp() - $agentTraceSubAgentRun->startedAt->getTimestamp()) * 1000)
                    : null;
            }
        }
        $childConversationId = $subAgentRecord->childConversationId;
        if ($childConversationId !== null) {
            $agentTraceSubAgent->childRunState = $childRunStateByConversationId[$childConversationId] ?? null;
        }
        $costRow = $isDebug && $childConversationId !== null ? $this->findCostRowOfConversation($costRows, $childConversationId) : null;
        if ($costRow !== null) {
            $agentTraceSubAgent->childModelNames = $costRow->modelNames;
            $agentTraceSubAgent->childModelLabels = $this->describeModelNamesInWords($costRow->modelNames);
            // the cost row already holds the child's overhead
            $agentTraceSubAgent->childCostInUSD = round($costRow->costInUSD, 6);
            $agentTraceSubAgent->childInputTokens = $costRow->inputTokens;
            $agentTraceSubAgent->childOutputTokens = $costRow->outputTokens;
            $agentTraceSubAgent->childCachedInputTokens = $costRow->cachedInputTokens;
            $agentTraceSubAgent->childMessageCount = $costRow->messageCount;
            $agentTraceSubAgent->tokensAreChildConversationTotal = !($everyRunCarriesTokens && !$agentTraceSubAgent->runs->isEmpty());
        }
        return $agentTraceSubAgent;
    }

    /**
     * @param AIConversationCostRows $costRows
     * @param int $conversationId
     * @return AIConversationCostRow|null The cost row of a conversation of the tree, or null
     */
    protected function findCostRowOfConversation(AIConversationCostRows $costRows, int $conversationId): ?AIConversationCostRow
    {
        foreach ($costRows->getElements() as $costRow) {
            if ($costRow->conversationId === $conversationId) {
                return $costRow;
            }
        }
        return null;
    }

    /**
     * The widgets of a row as steps: who wrote each one and its type; the payload at the DEBUG level.
     *
     * @param AIConversationMessage $message
     * @param AgentTraceOptions $options
     * @return AgentTraceSteps
     */
    protected function buildWidgetSteps(AIConversationMessage $message, AgentTraceOptions $options): AgentTraceSteps
    {
        $widgetSteps = new AgentTraceSteps();
        if (($message->message ?? '') === '') {
            return $widgetSteps;
        }
        $widgetBlocks = $message->buildWidgetBlocks()->getElements();
        if ($widgetBlocks === []) {
            return $widgetSteps;
        }
        $widgetBlockOrigins = array_values($message->buildWidgetBlockOrigins());
        foreach (array_values($widgetBlocks) as $blockPosition => $widgetBlock) {
            $widgetOrigin = $widgetBlockOrigins[$blockPosition] ?? ConversationWidgetOrigin::model();
            $agentTraceWidget = new AgentTraceWidget();
            $agentTraceWidget->type = $widgetBlock->getWrittenWidgetType();
            $agentTraceWidget->ordinal = $widgetBlock->ordinal;
            $agentTraceWidget->isValid = $widgetBlock->outcome === $widgetBlock::OUTCOME_VALID;
            $agentTraceWidget->emittedBy = match ($widgetOrigin->type) {
                ConversationWidgetOrigin::TYPE_TOOL => $widgetOrigin->toolName ?? ($message->signalSource ?? ConversationWidgetOrigin::TYPE_TOOL),
                ConversationWidgetOrigin::TYPE_PLATFORM => ConversationWidgetOrigin::PLATFORM_PREFIX . ($widgetOrigin->platformReason ?? ''),
                default => AgentTraceWidget::EMITTED_BY_MODEL,
            };
            $widgetFields = $widgetBlock->getFieldsAsArray() ?? [];
            $agentTraceWidget->title = $this->findFirstTextField($widgetFields, AgentTraceWidget::TITLE_FIELD_NAMES, AgentTraceWidget::TITLE_MAX_CHARS);
            $agentTraceWidget->summary = $this->findFirstTextField($widgetFields, AgentTraceWidget::SUMMARY_FIELD_NAMES, AgentTraceWidget::SUMMARY_MAX_CHARS);
            $fieldNames = array_values(array_filter(array_keys($widgetFields), 'is_string'));
            $agentTraceWidget->fieldNames = $fieldNames !== [] ? array_slice($fieldNames, 0, AgentTraceWidget::MAX_FIELD_NAMES) : null;
            if ($options->isDebug()) {
                $payloadJson = RequestSnapshot::shortenSecretsInText($widgetBlock->widgetJson);
                $agentTraceWidget->isPayloadCut = mb_strlen($payloadJson) > AgentTraceWidget::PAYLOAD_MAX_CHARS;
                $agentTraceWidget->payloadJson = $agentTraceWidget->isPayloadCut ? mb_substr($payloadJson, 0, AgentTraceWidget::PAYLOAD_MAX_CHARS) : $payloadJson;
            }
            $widgetStep = AgentTraceStep::ofKind(AgentTraceStep::KIND_WIDGET);
            $widgetStep->messageId = $message->id ?? null;
            $widgetStep->messageIndex = $message->indexInConversation ?? null;
            $widgetStep->stepId = AgentTraceStep::buildStepIdOfMessage($widgetStep->messageId, $widgetStep->messageIndex, AgentTraceStep::STEP_PART_WIDGET . $widgetBlock->ordinal);
            $widgetStep->startedAt = $message->getCreatedTime();
            $widgetStep->status = $message->status ?? null;
            $widgetStep->toolName = $widgetOrigin->type === ConversationWidgetOrigin::TYPE_TOOL ? $agentTraceWidget->emittedBy : null;
            $agentTraceWidget->messageId = $widgetStep->messageId;
            $agentTraceWidget->stepId = $widgetStep->stepId;
            $widgetStep->widget = $agentTraceWidget;
            $widgetSteps->add($widgetStep);
        }
        return $widgetSteps;
    }

    /**
     * The first of the named fields of a widget that holds a text, credentials shortened and cut.
     *
     * @param array $fields the fields of the widget block
     * @param string[] $fieldNames the names to read, in order
     * @param int $maxChars
     * @return string|null
     */
    protected function findFirstTextField(array $fields, array $fieldNames, int $maxChars): ?string
    {
        foreach ($fieldNames as $fieldName) {
            $fieldValue = $fields[$fieldName] ?? null;
            if (!is_string($fieldValue) || trim($fieldValue) === '') {
                continue;
            }
            $text = RequestSnapshot::shortenSecretsInText(trim((string)preg_replace('/\s+/u', ' ', $fieldValue)));
            return mb_strlen($text) > $maxChars ? mb_substr($text, 0, $maxChars - 1) . '…' : $text;
        }
        return null;
    }

    /**
     * @param AIConversationMessage $message an error row
     * @return AgentTraceStep
     */
    protected function buildErrorStep(AIConversationMessage $message): AgentTraceStep
    {
        $errorStep = AgentTraceStep::ofKind(AgentTraceStep::KIND_ERROR);
        $errorStep->messageId = $message->id ?? null;
        $errorStep->messageIndex = $message->indexInConversation ?? null;
        $errorStep->stepId = AgentTraceStep::buildStepIdOfMessage($errorStep->messageId, $errorStep->messageIndex, AgentTraceStep::STEP_PART_ERROR);
        $errorStep->status = AgentTraceStep::STATUS_ERROR;
        $errorStep->startedAt = $message->getCreatedTime();
        $errorStep->errorText = $this->buildExcerpt((string)($message->message ?? ''));
        $errorStep->errorCode = $message->signalSource ?? null;
        $errorStep->errorKind = ($errorStep->errorCode ?? '') !== '' ? $this->describeToolNameInWords((string)$errorStep->errorCode) : 'error';
        return $errorStep;
    }

    /**
     * @param AIConversationMessage $message a signal row that started no turn
     * @return AgentTraceStep
     */
    protected function buildSignalStep(AIConversationMessage $message): AgentTraceStep
    {
        $signalStep = AgentTraceStep::ofKind(AgentTraceStep::KIND_SIGNAL);
        $signalStep->messageId = $message->id ?? null;
        $signalStep->messageIndex = $message->indexInConversation ?? null;
        $signalStep->stepId = AgentTraceStep::buildStepIdOfMessage($signalStep->messageId, $signalStep->messageIndex, AgentTraceStep::STEP_PART_SIGNAL);
        $signalStep->status = $message->status ?? null;
        $signalStep->startedAt = $message->getCreatedTime();
        $signalStep->signalSource = $message->signalSource ?? null;
        $signalText = RequestSnapshot::shortenSecretsInText((string)($message->message ?? ''));
        $signalStep->signalTextChars = mb_strlen($signalText);
        $signalStep->isSignalTextCut = $signalStep->signalTextChars > AgentTraceStep::EXCERPT_MAX_CHARS;
        $signalStep->signalText = $signalStep->isSignalTextCut ? mb_substr($signalText, 0, AgentTraceStep::EXCERPT_MAX_CHARS) : $signalText;
        $signalStep->signalTag = preg_match('/^\s*\[SIGNAL:([^\]\s]{1,60})\]/', $signalText, $signalTagMatch) === 1 ? $signalTagMatch[1] : null;
        $signalStep->signalKind = $signalStep->signalTag ?? $this->describeSignalKindOfSource($message);
        $firstLine = trim((string)strtok(trim($signalText), "\n"));
        if ($firstLine !== '') {
            $signalStep->line = mb_strlen($firstLine) > AgentTraceStep::SIGNAL_LINE_MAX_CHARS ? mb_substr($firstLine, 0, AgentTraceStep::SIGNAL_LINE_MAX_CHARS - 1) . '…' : $firstLine;
        }
        return $signalStep;
    }

    /**
     * The kind of a signal without a tag: its source in words; a step's outcome that the owner's typed message
     * confirmed (it shares the click's source `STEP_CONFIRMATION`) reads
     * {@see AgentStepConfirmationsService::TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE}, so the trace names the owner's
     * message instead of a click.
     */
    protected function describeSignalKindOfSource(AIConversationMessage $message): string
    {
        $signalSource = (string)($message->signalSource ?? '');
        if ($signalSource === AIConversationMessage::SIGNAL_SOURCE_STEP_CONFIRMATION) {
            /** @var AgentStepConfirmationsService $agentStepConfirmationsService */
            $agentStepConfirmationsService = DDDService::instance()->getService(AgentStepConfirmationsService::class);
            if ($agentStepConfirmationsService::isSignalTextOfStepConfirmedByMessage((string)($message->message ?? ''))) {
                return $agentStepConfirmationsService::TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE;
            }
        }
        return $this->describeToolNameInWords($signalSource);
    }

    /**
     * The step of a decision, an eviction or another recorded event of a turn, with what the decision log and the
     * event of its request add.
     *
     * @param AIConversationTurnEvent $turnEvent a decision, an eviction or another recorded event of the turn
     * @param AgentDecisionRecord|null $decisionRecord the record of the same call in the decision log
     * @param AIConversationTurnEvent|null $requestEvent the event of the request the site was asked in
     * @return AgentTraceStep
     */
    protected function buildDecisionStep(AIConversationTurnEvent $turnEvent, ?AgentDecisionRecord $decisionRecord = null, ?AIConversationTurnEvent $requestEvent = null): AgentTraceStep
    {
        $decisionStep = AgentTraceStep::ofKind(AgentTraceStep::KIND_DECISION);
        $decisionStep->stepId = AgentTraceStep::buildStepIdOfTurnEvent(
            $turnEvent->id ?? null,
            (string)($turnEvent->eventKey ?? (($turnEvent->initiatorMessageIndex ?? '') . ':' . ($turnEvent->evaluationMessageIndex ?? '') . ':' . ($turnEvent->kind ?? '') . ':' . ($turnEvent->site ?? '') . ':' . ($turnEvent->subject ?? '')))
        );
        $decisionStep->messageIndex = $turnEvent->evaluationMessageIndex ?? null;
        $decisionStep->startedAt = $turnEvent->getCreatedTime();
        $decisionStep->durationMs = $turnEvent->elapsedMs ?? null;
        $decisionStep->eventKind = $turnEvent->kind ?? null;
        $decisionStep->eventSite = $turnEvent->site ?? null;
        $decisionStep->eventSubject = $turnEvent->subject ?? null;
        $decisionStep->eventPayloadExcerpt = ($turnEvent->payload ?? '') !== '' ? $this->buildExcerpt((string)$turnEvent->payload) : null;
        $decisionStep->decision = AgentTraceDecision::fromTurnEvent($turnEvent, $decisionRecord, $requestEvent);
        $decisionStep->status = $decisionStep->decision->status;
        $decisionStep->line = $decisionStep->decision->buildLine();
        return $decisionStep;
    }

    /**
     * The decisions one request answered together carry the duration of that request, the same on each of them: the
     * duration stands once, on the first step of the request, and each of them says how many decisions shared it
     * ({@see AgentTraceDecision::$sharedRequestDecisionCount}). Decisions of one request with durations of their own
     * keep them.
     *
     * @param AgentTraceSteps $steps the steps of a turn, in the order they were built; updated
     * @return void
     */
    protected function markDurationsOfSharedRequests(AgentTraceSteps $steps): void
    {
        $stepList = $steps->getElements();
        $decisionStepPositionsByRequest = [];
        foreach ($stepList as $stepPosition => $step) {
            $requestId = (string)($step->decision?->requestId ?? '');
            if ($step->kind !== AgentTraceStep::KIND_DECISION || $requestId === '' || $step->durationMs === null) {
                continue;
            }
            $decisionStepPositionsByRequest[$requestId . '|' . $step->durationMs][] = $stepPosition;
        }
        foreach ($decisionStepPositionsByRequest as $stepPositionsOfRequest) {
            if (count($stepPositionsOfRequest) < 2) {
                continue;
            }
            foreach ($stepPositionsOfRequest as $ordinal => $stepPosition) {
                $stepList[$stepPosition]->decision->sharedRequestDecisionCount = count($stepPositionsOfRequest);
                if ($ordinal > 0) {
                    $stepList[$stepPosition]->durationMs = null;
                }
            }
        }
    }

    /**
     * The steps of the records of the decision log that no turn event tells (a site that writes none), in the order of
     * the log.
     *
     * @param AgentDecisionRecords $decisionRecords
     * @param AIConversationTurnEvents|null $requestEvents the request events of the turn; null = none
     * @return AgentTraceSteps
     */
    protected function buildDecisionStepsOfRecords(AgentDecisionRecords $decisionRecords, ?AIConversationTurnEvents $requestEvents = null): AgentTraceSteps
    {
        $requestEvents ??= AIConversationTurnEvents::newInstance();
        $decisionSteps = new AgentTraceSteps();
        $ordinalBySiteAndIndex = [];
        foreach ($decisionRecords->getElements() as $decisionRecord) {
            $site = (string)($decisionRecord->site ?? '');
            $siteAndIndexKey = $site . ':' . ($decisionRecord->ownerMessageIndex ?? '');
            $ordinalBySiteAndIndex[$siteAndIndexKey] = ($ordinalBySiteAndIndex[$siteAndIndexKey] ?? 0) + 1;
            $decisionStep = AgentTraceStep::ofKind(AgentTraceStep::KIND_DECISION);
            $decisionStep->stepId = AgentTraceStep::buildStepIdOfDecisionRecord($decisionRecord->ownerMessageIndex, $site, $ordinalBySiteAndIndex[$siteAndIndexKey]);
            $decisionStep->messageIndex = $decisionRecord->ownerMessageIndex;
            $decisionStep->startedAt = $this->parseExecutionStart($decisionRecord->decidedAt);
            $decisionStep->durationMs = $decisionRecord->elapsedMs;
            $decisionStep->eventKind = AIConversationTurnEvent::KIND_DECISION;
            $decisionStep->eventSite = $site !== '' ? $site : null;
            $decisionStep->decision = AgentTraceDecision::fromDecisionRecord($decisionRecord, $this->findRequestEventOfSite($site, $requestEvents));
            $decisionStep->eventSubject = $decisionStep->decision->subject;
            $decisionStep->eventPayloadExcerpt = $decisionStep->decision->outcomeJson !== null ? $this->buildExcerpt($decisionStep->decision->outcomeJson) : null;
            $decisionStep->status = $decisionStep->decision->status;
            $decisionStep->line = $decisionStep->decision->buildLine();
            $decisionSteps->add($decisionStep);
        }
        return $decisionSteps;
    }

    /**
     * The records of the decision log that belong to a turn: those of an owner message within the rows of the turn.
     *
     * @param AgentDecisionRecords $decisionRecords the decision log, oldest first
     * @param int $firstMessageIndex the position of the first row of the turn
     * @param int $newestMessageIndex the position of its newest row
     * @return AgentDecisionRecords
     */
    protected function selectDecisionRecordsOfTurn(AgentDecisionRecords $decisionRecords, int $firstMessageIndex, int $newestMessageIndex): AgentDecisionRecords
    {
        $decisionRecordsOfTurn = new AgentDecisionRecords();
        $decisionRecordsOfTurn->setAddAsChild(false);
        foreach ($decisionRecords->getElements() as $decisionRecord) {
            $ownerMessageIndex = $decisionRecord->ownerMessageIndex;
            if ($ownerMessageIndex !== null && $ownerMessageIndex >= $firstMessageIndex && $ownerMessageIndex <= $newestMessageIndex) {
                $decisionRecordsOfTurn->add($decisionRecord);
            }
        }
        return $decisionRecordsOfTurn;
    }

    /**
     * Pairs the decision events of a turn with the records of the same calls in the decision log. An event and a record
     * of one site pair in order; when the log holds fewer records of a site than the turn has events (the log is
     * bounded, its oldest records leave first), the newest pair. Only an event that names who decided can have a
     * record. Pure.
     *
     * @param AIConversationTurnEvents $decisionEvents the events of the turn that become DECISION steps, oldest first
     * @param AgentDecisionRecords $decisionRecordsOfTurn the records of the turn, oldest first
     * @return AgentTraceDecisionRecordMatch the record by the position of its event, and the records without an event
     */
    public function matchDecisionRecordsToEvents(AIConversationTurnEvents $decisionEvents, AgentDecisionRecords $decisionRecordsOfTurn): AgentTraceDecisionRecordMatch
    {
        $decisionRecordList = $decisionRecordsOfTurn->getElements();
        $eventPositionsBySite = [];
        foreach ($decisionEvents->getElements() as $eventPosition => $decisionEvent) {
            $site = (string)($decisionEvent->site ?? '');
            if (($decisionEvent->kind ?? null) !== AIConversationTurnEvent::KIND_DECISION || $site === '' || !array_key_exists('decidedBy', $decisionEvent->getPayloadArray())) {
                continue;
            }
            $eventPositionsBySite[$site][] = $eventPosition;
        }
        $recordPositionsBySite = [];
        foreach ($decisionRecordList as $recordPosition => $decisionRecord) {
            $recordPositionsBySite[(string)($decisionRecord->site ?? '')][] = $recordPosition;
        }
        $agentTraceDecisionRecordMatch = new AgentTraceDecisionRecordMatch();
        $agentTraceDecisionRecordMatch->recordsWithoutEvent->setAddAsChild(false);
        $matchedRecordPositions = [];
        foreach ($eventPositionsBySite as $site => $eventPositions) {
            $recordPositions = $recordPositionsBySite[$site] ?? [];
            $offset = count($eventPositions) - count($recordPositions);
            foreach ($eventPositions as $eventOrdinal => $eventPosition) {
                $recordPosition = $recordPositions[$eventOrdinal - $offset] ?? null;
                if ($recordPosition !== null) {
                    $decisionEventMatch = new AgentTraceDecisionEventMatch();
                    $decisionEventMatch->eventPosition = $eventPosition;
                    $decisionEventMatch->decisionRecord = $decisionRecordList[$recordPosition];
                    $agentTraceDecisionRecordMatch->eventMatches->add($decisionEventMatch);
                    $matchedRecordPositions[$recordPosition] = true;
                }
            }
        }
        foreach ($decisionRecordList as $recordPosition => $decisionRecord) {
            if (!isset($matchedRecordPositions[$recordPosition])) {
                $agentTraceDecisionRecordMatch->recordsWithoutEvent->add($decisionRecord);
            }
        }
        return $agentTraceDecisionRecordMatch;
    }

    /**
     * The event of the request a decision was asked in: the one with the id the decision names, else the first request
     * of the turn that lists the site of the decision.
     *
     * @param AIConversationTurnEvent $decisionEvent
     * @param AIConversationTurnEvents $requestEvents the request events of the turn
     * @return AIConversationTurnEvent|null
     */
    protected function findRequestEventOfDecision(AIConversationTurnEvent $decisionEvent, AIConversationTurnEvents $requestEvents): ?AIConversationTurnEvent
    {
        if (($decisionEvent->kind ?? null) !== AIConversationTurnEvent::KIND_DECISION || $requestEvents->isEmpty()) {
            return null;
        }
        $requestId = (string)($decisionEvent->requestId ?? '');
        foreach ($requestEvents->getElements() as $requestEvent) {
            if ($requestId !== '' && ($requestEvent->requestId ?? null) === $requestId) {
                return $requestEvent;
            }
        }
        if ($requestId !== '') {
            return null;
        }
        return $this->findRequestEventOfSite((string)($decisionEvent->site ?? ''), $requestEvents);
    }

    /**
     * @param string $site
     * @param AIConversationTurnEvents $requestEvents the request events of a turn
     * @return AIConversationTurnEvent|null The first request of the turn that lists the site among the sites it asked
     */
    protected function findRequestEventOfSite(string $site, AIConversationTurnEvents $requestEvents): ?AIConversationTurnEvent
    {
        if ($site === '') {
            return null;
        }
        foreach ($requestEvents->getElements() as $requestEvent) {
            $requestedSites = $requestEvent->getPayloadArray()['sites'] ?? null;
            if (is_array($requestedSites) && in_array($site, $requestedSites, true)) {
                return $requestEvent;
            }
        }
        return null;
    }

    /**
     * The start of a text, credentials shortened.
     *
     * @param string $text
     * @return string
     */
    protected function buildExcerpt(string $text): string
    {
        $shortenedText = RequestSnapshot::shortenSecretsInText($text);
        return mb_strlen($shortenedText) > AgentTraceStep::EXCERPT_MAX_CHARS ? mb_substr($shortenedText, 0, AgentTraceStep::EXCERPT_MAX_CHARS) : $shortenedText;
    }

    /**
     * The start of the text of the message that started a turn, its widget blocks left out.
     *
     * @param AIConversationMessage $initiatorMessage
     * @return string
     */
    protected function buildInitiatorTextExcerpt(AIConversationMessage $initiatorMessage): string
    {
        $text = (string)($initiatorMessage->message ?? '');
        if ($text === '') {
            return '';
        }
        // widget blocks are cut out from the end, so the offsets of the earlier ones stay valid
        $widgetBlocks = array_values($initiatorMessage->buildWidgetBlocks()->getElements());
        usort($widgetBlocks, static fn ($leftBlock, $rightBlock): int => $rightBlock->start <=> $leftBlock->start);
        foreach ($widgetBlocks as $widgetBlock) {
            if ($widgetBlock->length > 0 && $widgetBlock->start >= 0 && $widgetBlock->start + $widgetBlock->length <= strlen($text)) {
                $text = substr($text, 0, $widgetBlock->start) . substr($text, $widgetBlock->start + $widgetBlock->length);
            }
        }
        $text = RequestSnapshot::shortenSecretsInText(trim((string)preg_replace('/\s+/u', ' ', $text)));
        return mb_strlen($text) > AgentTurnTrace::INITIATOR_TEXT_EXCERPT_CHARS ? mb_substr($text, 0, AgentTurnTrace::INITIATOR_TEXT_EXCERPT_CHARS) . '…' : $text;
    }

    /**
     * Who wrote the message that started a turn.
     *
     * @param AIConversation $conversation
     * @param AIConversationMessage $initiatorMessage
     * @return string one of the AgentTurnTrace::INITIATOR_AUTHOR_* constants
     */
    protected function resolveInitiatorAuthor(AIConversation $conversation, AIConversationMessage $initiatorMessage): string
    {
        if (($initiatorMessage->messageType ?? null) === AIConversationMessage::MESSAGE_SIGNAL) {
            return AgentTurnTrace::INITIATOR_AUTHOR_SIGNAL;
        }
        if ($conversation->isDelegationChild()) {
            return AgentTurnTrace::INITIATOR_AUTHOR_ORCHESTRATOR;
        }
        if (($conversation->initiatorType ?? null) === AIConversation::INITIATOR_TYPE_ADMIN_TASK) {
            return AgentTurnTrace::INITIATOR_AUTHOR_PLATFORM;
        }
        return AgentTurnTrace::INITIATOR_AUTHOR_OWNER;
    }

    /**
     * The narrated line of a tool-call message an `activityLine` event carries; null for an event without one. Which
     * line of a message is kept is the set's rule ({@see AgentTraceActivityLines::keepLine()}). Pure.
     *
     * @param AIConversationTurnEvent $turnEvent
     * @return AgentTraceActivityLine|null
     */
    protected function readActivityLine(AIConversationTurnEvent $turnEvent): ?AgentTraceActivityLine
    {
        $payload = $turnEvent->getPayloadArray();
        $toolCallMessageId = (int)($payload['toolCallMessageId'] ?? 0);
        $line = is_string($payload['line'] ?? null) ? $payload['line'] : '';
        if ($toolCallMessageId <= 0 || $line === '') {
            return null;
        }
        $agentTraceActivityLine = new AgentTraceActivityLine();
        $agentTraceActivityLine->toolCallMessageId = $toolCallMessageId;
        $agentTraceActivityLine->line = $line;
        $agentTraceActivityLine->state = (string)($payload['state'] ?? '');
        return $agentTraceActivityLine;
    }

    /**
     * The events of the window by the position of their turn: an event belongs to the turn whose initiator it names,
     * else to the turn whose rows hold its evaluation position (an event that names an owner message which arrived
     * while a turn ran belongs to the turn that was running at its position).
     *
     * @param AIConversationTurnEvents $turnEvents oldest first
     * @param AgentTraceTurnMessageGroups $turnMessageGroups
     * @param int $firstTurnPosition
     * @param int $lastTurnPosition
     * @return AgentTraceTurnEventGroups
     */
    protected function groupTurnEventsByTurnPosition(AIConversationTurnEvents $turnEvents, AgentTraceTurnMessageGroups $turnMessageGroups, int $firstTurnPosition, int $lastTurnPosition): AgentTraceTurnEventGroups
    {
        $turnPositionByInitiatorIndex = [];
        $restartedTurnByQuotedOwnerIndex = [];
        $turnRanges = [];
        for ($turnPosition = $firstTurnPosition; $turnPosition <= $lastTurnPosition; $turnPosition++) {
            $turnMessages = $turnMessageGroups->getTurnMessages($turnPosition);
            $firstIndex = (int)($turnMessages->first()->indexInConversation ?? 0);
            $lastIndex = (int)($turnMessages->last()->indexInConversation ?? 0);
            $turnRanges[$turnPosition] = [$firstIndex, $lastIndex];
            if (AIConversationMessages::isTurnInitiatorMessage($turnMessages->first())) {
                $turnPositionByInitiatorIndex[$firstIndex] = $turnPosition;
                continue;
            }
            // a turn the loop started with its note about owner messages that arrived while the turn before ran
            foreach ($this->readOwnerMessageIndexesQuotedByNote($turnMessages->first()) as $quotedOwnerMessageIndex) {
                if ($quotedOwnerMessageIndex < $firstIndex) {
                    $restartedTurnByQuotedOwnerIndex[$quotedOwnerMessageIndex] = ['turnPosition' => $turnPosition, 'startedAt' => $turnMessages->first()->getCreatedTime()?->getTimestamp()];
                }
            }
        }
        $turnEventGroups = new AgentTraceTurnEventGroups();
        foreach ($turnEvents->getElements() as $turnEvent) {
            $initiatorIndex = $turnEvent->initiatorMessageIndex ?? null;
            $turnPositionOfEvent = $initiatorIndex !== null ? ($turnPositionByInitiatorIndex[$initiatorIndex] ?? null) : null;
            if ($turnPositionOfEvent === null) {
                $evaluationIndex = $turnEvent->evaluationMessageIndex ?? null;
                $restartedTurn = $evaluationIndex === null && $initiatorIndex !== null ? ($restartedTurnByQuotedOwnerIndex[$initiatorIndex] ?? null) : null;
                $eventTimestamp = $restartedTurn !== null ? $turnEvent->getCreatedTime()?->getTimestamp() : null;
                if ($restartedTurn !== null && $eventTimestamp !== null && $restartedTurn['startedAt'] !== null && $eventTimestamp >= $restartedTurn['startedAt']) {
                    // an event without a position that names an owner message the loop started a later turn for:
                    // written once that turn had started, it belongs to it
                    $turnPositionOfEvent = $restartedTurn['turnPosition'];
                }
                $position = $evaluationIndex ?? $initiatorIndex;
                foreach ($turnRanges as $turnPosition => [$firstIndex, $lastIndex]) {
                    if ($turnPositionOfEvent === null && $position !== null && $position >= $firstIndex && $position <= $lastIndex) {
                        $turnPositionOfEvent = $turnPosition;
                        break;
                    }
                }
            }
            if ($turnPositionOfEvent !== null) {
                $turnEventGroups->addTurnEvent($turnPositionOfEvent, $turnEvent);
            }
        }
        return $turnEventGroups;
    }

    /**
     * The compaction nodes written during a turn: from the creation of its first row up to the first row of the next.
     *
     * @param AIConversationCompactionNodes $compactionNodes
     * @param AIConversationMessage $firstMessageOfTurn
     * @param AIConversationMessage|null $firstMessageOfNextTurn
     * @return AIConversationCompactionNodes
     */
    protected function selectCompactionNodesOfTurn(AIConversationCompactionNodes $compactionNodes, AIConversationMessage $firstMessageOfTurn, ?AIConversationMessage $firstMessageOfNextTurn): AIConversationCompactionNodes
    {
        $compactionNodesOfTurn = AIConversationCompactionNodes::newInstance();
        $compactionNodesOfTurn->setAddAsChild(false);
        $turnStart = $firstMessageOfTurn->getCreatedTime()?->getTimestamp();
        $nextTurnStart = $firstMessageOfNextTurn?->getCreatedTime()?->getTimestamp();
        if ($turnStart === null) {
            return $compactionNodesOfTurn;
        }
        foreach ($compactionNodes->getElements() as $compactionNode) {
            $createdAt = $compactionNode->getCreatedTime()?->getTimestamp();
            if ($createdAt !== null && $createdAt >= $turnStart && ($nextTurnStart === null || $createdAt < $nextTurnStart)) {
                $compactionNodesOfTurn->add($compactionNode);
            }
        }
        return $compactionNodesOfTurn;
    }

    /**
     * The position of the newest row of a turn written at or before a moment.
     *
     * @param AIConversationMessages $turnMessages
     * @param DateTime|null $moment
     * @param int $fallbackMessageIndex
     * @return int
     */
    protected function findNewestMessageIndexAtOrBefore(AIConversationMessages $turnMessages, ?DateTime $moment, int $fallbackMessageIndex): int
    {
        $messageIndex = $fallbackMessageIndex;
        if ($moment === null) {
            return $messageIndex;
        }
        foreach ($turnMessages->getElements() as $message) {
            $createdAt = $message->getCreatedTime();
            if ($createdAt !== null && $createdAt->getTimestamp() <= $moment->getTimestamp()) {
                $messageIndex = (int)($message->indexInConversation ?? $messageIndex);
            }
        }
        return $messageIndex;
    }

    /**
     * @param AIConversationFileChanges $fileChanges oldest first
     * @param int|null $toolCallMessageId
     * @return AIConversationFileChanges The changes the tool-call row made, oldest first; empty for a row without an id
     */
    public function selectFileChangesOfMessage(AIConversationFileChanges $fileChanges, ?int $toolCallMessageId): AIConversationFileChanges
    {
        $fileChangesOfMessage = AIConversationFileChanges::newInstance();
        $fileChangesOfMessage->setAddAsChild(false);
        if ($toolCallMessageId === null) {
            return $fileChangesOfMessage;
        }
        foreach ($fileChanges->getElements() as $fileChange) {
            if (($fileChange->aiConversationMessageId ?? null) === $toolCallMessageId) {
                $fileChangesOfMessage->add($fileChange);
            }
        }
        return $fileChangesOfMessage;
    }

    /**
     * Sets the plan each plan-tool row stamped on the loaded rows that do not hold it: the message read leaves the
     * column out, and a TASK_PLAN step lists the items of that plan. Read only when a row called a plan tool.
     *
     * @param AIConversation $conversation
     * @param AIConversationMessages $messages
     * @return void
     */
    protected function fillTaskPlanSnapshots(AIConversation $conversation, AIConversationMessages $messages): void
    {
        $planCallMessages = array_filter(
            $messages->getElements(),
            static fn (AIConversationMessage $message): bool => !isset($message->taskPlanSnapshot)
                && in_array($message->toolCall->name ?? null, TaskPlan::PLAN_TOOL_NAMES, true)
        );
        if ($planCallMessages === []) {
            return;
        }
        $taskPlanSnapshots = $this->findTaskPlanSnapshotsByMessageIndex($conversation);
        foreach ($planCallMessages as $planCallMessage) {
            $taskPlan = $this->findTaskPlanOfMessageIndex($taskPlanSnapshots, (int)($planCallMessage->indexInConversation ?? -1));
            if ($taskPlan !== null) {
                $planCallMessage->taskPlanSnapshot = $taskPlan;
            }
        }
    }

    // ---- the reads (each one query; a test replaces them) ----

    /**
     * Every message of the conversation in order, with the loaded-skills chain of each row resolved. Truncated rows
     * are part of the read only when asked for.
     *
     * @param AIConversation $conversation
     * @param bool $includeTruncated
     * @return AIConversationMessages in order
     */
    protected function findMessagesInOrder(AIConversation $conversation, bool $includeTruncated): AIConversationMessages
    {
        $messagesInOrder = AIConversationMessages::newInstance();
        $messagesInOrder->setAddAsChild(false);
        if (!isset($conversation->id)) {
            return $messagesInOrder;
        }
        $includeTruncatedBefore = DBAIConversationMessage::$includeTruncated;
        DBAIConversationMessage::$includeTruncated = $includeTruncated || $includeTruncatedBefore;
        try {
            $messages = $conversation->findMessagesInOrder();
        } finally {
            DBAIConversationMessage::$includeTruncated = $includeTruncatedBefore;
        }
        foreach ($messages?->getRowsSortedByIndex() ?? [] as $message) {
            // the truncated rows are left out by the read rights of the rows; a read with the rights lifted still holds them
            if ($includeTruncated || ($message->truncatedAt ?? null) === null) {
                $messagesInOrder->add($message);
            }
        }
        return $messagesInOrder;
    }

    /**
     * One text, widget or signal row of a conversation by its message id (a tool-call row is never read here), truncated
     * rows included, or null. One query.
     *
     * @param AIConversation $conversation
     * @param int $messageId
     * @return AIConversationMessage|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function findTextOrSignalMessage(AIConversation $conversation, int $messageId): ?AIConversationMessage
    {
        if (!isset($conversation->id)) {
            return null;
        }
        $repoClass = AIConversationMessages::getRepoClassInstance();
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder();
        $queryBuilder
            ->andWhere("$alias.aiConversationId = :aiConversationId")
            ->andWhere("$alias.id = :messageId")
            ->andWhere("$alias.messageType IN (:messageTypes)")
            ->setParameter('aiConversationId', $conversation->id)
            ->setParameter('messageId', $messageId)
            ->setParameter('messageTypes', [AIConversationMessage::MESSAGE_TEXT, AIConversationMessage::MESSAGE_TOOL_MESSAGE, AIConversationMessage::MESSAGE_SIGNAL])
            ->setMaxResults(1);
        $includeTruncatedBefore = DBAIConversationMessage::$includeTruncated;
        DBAIConversationMessage::$includeTruncated = true;
        try {
            $messages = $repoClass->find($queryBuilder)?->getElements() ?? [];
        } finally {
            DBAIConversationMessage::$includeTruncated = $includeTruncatedBefore;
        }
        return $messages !== [] ? $messages[array_key_first($messages)] : null;
    }

    /**
     * The turn events of a range of positions: the narrated lines and the turn ends, at the DEBUG level also the
     * decisions, the other recorded events and the decision requests. One query.
     *
     * @param AIConversation $conversation
     * @param int $fromMessageIndex
     * @param int $toMessageIndex
     * @param AgentTraceOptions $options
     * @return AIConversationTurnEvents oldest first
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function findTurnEventsOfIndexRange(AIConversation $conversation, int $fromMessageIndex, int $toMessageIndex, AgentTraceOptions $options): AIConversationTurnEvents
    {
        if (!isset($conversation->id)) {
            return AIConversationTurnEvents::newInstance();
        }
        $kinds = $options->isDebug()
            ? [...self::STEPS_TURN_EVENT_KINDS, ...self::DECISION_STEP_TURN_EVENT_KINDS, ...self::DECISION_DETAIL_TURN_EVENT_KINDS]
            : self::STEPS_TURN_EVENT_KINDS;
        $repoClass = AIConversationTurnEvents::getRepoClassInstance();
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder();
        $queryBuilder
            ->andWhere("$alias.aiConversationId = :aiConversationId")
            ->andWhere("$alias.kind IN (:kinds)")
            ->andWhere("COALESCE($alias.initiatorMessageIndex, $alias.evaluationMessageIndex, 0) <= :toMessageIndex")
            ->andWhere("COALESCE($alias.evaluationMessageIndex, $alias.initiatorMessageIndex, 0) >= :fromMessageIndex")
            ->setParameter('aiConversationId', $conversation->id)
            ->setParameter('kinds', $kinds)
            ->setParameter('fromMessageIndex', $fromMessageIndex)
            ->setParameter('toMessageIndex', $toMessageIndex)
            ->addOrderBy("$alias.id", 'ASC')
            ->setMaxResults(self::MAX_TURN_EVENTS_PER_READ);
        $turnEvents = $repoClass->find($queryBuilder);
        return $turnEvents instanceof AIConversationTurnEvents ? $turnEvents : AIConversationTurnEvents::newInstance();
    }

    /**
     * The decision log of the conversation, oldest first: the records the conversation row itself holds (bounded; the
     * oldest leave first). No query.
     *
     * @param AIConversation $conversation
     * @return AgentDecisionRecords
     */
    protected function findDecisionRecords(AIConversation $conversation): AgentDecisionRecords
    {
        $agentDecisionRecords = new AgentDecisionRecords();
        $agentDecisionRecords->setAddAsChild(false);
        foreach ($conversation->getAgentWorkingState()?->decisions ?? [] as $agentDecisionRecord) {
            $agentDecisionRecords->add($agentDecisionRecord);
        }
        return $agentDecisionRecords;
    }

    /**
     * The recorded file changes of a set of tool-call messages. One query.
     *
     * @param int[] $toolCallMessageIds
     * @return AIConversationFileChanges oldest first
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function findFileChangesOfToolCallMessageIds(array $toolCallMessageIds): AIConversationFileChanges
    {
        if ($toolCallMessageIds === []) {
            return AIConversationFileChanges::newInstance();
        }
        /** @var AIConversationFileChangesService $fileChangesService */
        $fileChangesService = DDDService::instance()->getService(AIConversationFileChangesService::class);
        return $fileChangesService->findOfToolCallMessageIds($toolCallMessageIds);
    }

    /**
     * The background jobs the tool-call rows of a window started, under the caller's read rights, oldest first: one
     * query of {@see AgentBackgroundJobsService::findJobsOfToolCallMessageIds()}; none without ids.
     *
     * @param int[] $toolCallMessageIds
     * @throws Throwable
     */
    protected function findBackgroundJobsOfToolCallMessageIds(array $toolCallMessageIds): AgentBackgroundJobs
    {
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        return $agentBackgroundJobsService->findJobsOfToolCallMessageIds($toolCallMessageIds);
    }

    /**
     * Puts the job a tool-call row started on the step of that call ({@see AgentTraceStep::$backgroundJob}). A row
     * starts at most one job; with several (a provider that started again) the newest is told.
     *
     * @param AgentTraceStep $agentTraceStep the TOOL_CALL step of the row
     * @param AgentBackgroundJobs $backgroundJobsOfWindow oldest first
     * @param int|null $toolCallMessageId the id of the row; null = a transient row, no job
     * @return void
     */
    public function applyBackgroundJobOfToolCallMessage(AgentTraceStep $agentTraceStep, AgentBackgroundJobs $backgroundJobsOfWindow, ?int $toolCallMessageId): void
    {
        if ($toolCallMessageId === null) {
            return;
        }
        foreach ($backgroundJobsOfWindow->getElements() as $agentBackgroundJob) {
            if (($agentBackgroundJob->toolCallMessageId ?? null) === $toolCallMessageId) {
                $agentTraceStep->backgroundJob = AgentTraceBackgroundJob::fromBackgroundJob($agentBackgroundJob);
            }
        }
    }

    /**
     * The plan each message stamped (its `taskPlanSnapshot` column), by message index. The message read leaves the
     * column out (it is no context of a model call), so the trace reads it apart. One query.
     *
     * @param AIConversation $conversation
     * @return AIConversationRunReportTaskPlanSnapshots each plan with the message index it was stamped at
     */
    protected function findTaskPlanSnapshotsByMessageIndex(AIConversation $conversation): AIConversationRunReportTaskPlanSnapshots
    {
        if (!isset($conversation->id)) {
            return new AIConversationRunReportTaskPlanSnapshots();
        }
        /** @var AIConversationRunReportService $runReportService */
        $runReportService = DDDService::instance()->getService(AIConversationRunReportService::class);
        return $runReportService->findTaskPlanSnapshotsOfConversation($conversation);
    }

    /**
     * @param AIConversationRunReportTaskPlanSnapshots $taskPlanSnapshots
     * @param int $messageIndex
     * @return TaskPlan|null The newest plan stamped at a message index, or null
     */
    protected function findTaskPlanOfMessageIndex(AIConversationRunReportTaskPlanSnapshots $taskPlanSnapshots, int $messageIndex): ?TaskPlan
    {
        $foundTaskPlanSnapshot = null;
        foreach ($taskPlanSnapshots->getElements() as $taskPlanSnapshot) {
            if ($taskPlanSnapshot->messageIndex === $messageIndex) {
                $foundTaskPlanSnapshot = $taskPlanSnapshot;
            }
        }
        return $foundTaskPlanSnapshot?->buildTaskPlan();
    }

    /**
     * Every compaction node of the conversation, in order. One query.
     *
     * @param AIConversation $conversation
     * @return AIConversationCompactionNodes
     */
    protected function findCompactionNodes(AIConversation $conversation): AIConversationCompactionNodes
    {
        return $conversation->findCompactionNodesInOrder() ?? AIConversationCompactionNodes::newInstance();
    }

    /**
     * The run state of the sub-agent conversations a set of `delegate` calls started, by conversation. One query.
     *
     * @param int[] $delegateCallMessageIds
     * @return string[] run state by conversation id
     */
    public function findChildRunStatesOfDelegateCalls(array $delegateCallMessageIds): array
    {
        /** @var AIConversationsService $conversationsService */
        $conversationsService = DDDService::instance()->getService(AIConversationsService::class);
        $childRunStateByConversationId = [];
        foreach ($conversationsService->findDelegationChildrenOfMessages($delegateCallMessageIds)->getElements() as $childConversation) {
            if (isset($childConversation->id)) {
                $childRunStateByConversationId[$childConversation->id] = (string)($childConversation->runState ?? '');
            }
        }
        return $childRunStateByConversationId;
    }

    /**
     * The cost rows of the tree of a conversation, by conversation: what each sub-agent conversation cost, its tokens,
     * its models. One query.
     *
     * @param AIConversation $conversation
     * @return AIConversationCostRows one row per conversation of the tree
     */
    public function findCostRowsOfTree(AIConversation $conversation): AIConversationCostRows
    {
        if (!isset($conversation->id)) {
            return new AIConversationCostRows();
        }
        /** @var AIConversationsService $conversationsService */
        $conversationsService = DDDService::instance()->getService(AIConversationsService::class);
        return $conversationsService->findConversationTreeCostRows($conversation->getTreeRootConversationId());
    }
}
