<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallRecordChanges;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubjects;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One step of a turn: a model call, a tool call, a loaded skill, a sub-agent, a widget, a signal, a decision. Built
 * from one stored row or one turn event; several steps may come from one row (the model call a tool-call row heads,
 * then the call).
 *
 * Three levels ({@see AgentTraceOptions}). At RESULT no step is delivered at all. The fields marked DEBUG are built at
 * the DEBUG level only; at STEPS they are never set, so they are no part of the output. Arguments, results and terminal output have passed the secret shortener.
 */
class AgentTraceStep extends ValueObject
{
    /** @var string A model call that reasoned before it answered: duration, at DEBUG the reasoning tokens */
    public const string KIND_THINKING = 'THINKING';

    /** @var string DEBUG: one call of the model with its facts ({@see AgentTraceModelCall}) */
    public const string KIND_MODEL_CALL = 'MODEL_CALL';

    /** @var string A call of a tool */
    public const string KIND_TOOL_CALL = 'TOOL_CALL';

    /** @var string A call that loads skills or a tool; at DEBUG also the skills a row holds without a call of the model ({@see AgentTraceSkillLoad}) */
    public const string KIND_SKILL_LOAD = 'SKILL_LOAD';

    /** @var string A sub-agent the turn started ({@see AgentTraceSubAgent}) */
    public const string KIND_SUB_AGENT = 'SUB_AGENT';

    /** @var string A widget shown in the conversation ({@see AgentTraceWidget}) */
    public const string KIND_WIDGET = 'WIDGET';

    /** @var string DEBUG: a compaction of older rows ({@see AgentTraceCompaction}) */
    public const string KIND_COMPACTION = 'COMPACTION';

    /** @var string DEBUG: a signal written into the turn (a nudge, a notification, a note of the platform) */
    public const string KIND_SIGNAL = 'SIGNAL';

    /** @var string DEBUG: a decision or another recorded event of the turn ({@see AgentTraceDecision}: a decision site, an eviction, a forced call) */
    public const string KIND_DECISION = 'DECISION';

    /** @var string A change of the task plan */
    public const string KIND_TASK_PLAN = 'TASK_PLAN';

    /** @var string An error row of the turn */
    public const string KIND_ERROR = 'ERROR';

    /** @var string[] The kinds of a step */
    public const array KINDS = [
        self::KIND_THINKING, self::KIND_MODEL_CALL, self::KIND_TOOL_CALL, self::KIND_SKILL_LOAD, self::KIND_SUB_AGENT,
        self::KIND_WIDGET, self::KIND_COMPACTION, self::KIND_SIGNAL, self::KIND_DECISION, self::KIND_TASK_PLAN, self::KIND_ERROR,
    ];

    /** @var string[] The kinds built at the DEBUG level only */
    public const array DEBUG_ONLY_KINDS = [self::KIND_MODEL_CALL, self::KIND_COMPACTION, self::KIND_SIGNAL, self::KIND_DECISION];

    /** @var string The status of a step that is neither a stored row status nor finished: an error */
    public const string STATUS_ERROR = 'ERROR';

    /**
     * @var string The status of a call a control tool of the loop refused by design: the tool told the model that the
     *     turn must go on or answer (`wait_for_sub_agents` on a turn that owes an answer). Nothing failed; the stored
     *     status of the call stands in {@see $storedStatus} and the reason in {@see $refusalReason}.
     */
    public const string STATUS_REFUSED = 'REFUSED';

    /** @var string The part of a step id that names the model call of a row */
    public const string STEP_PART_MODEL = 'model';

    /** @var string The part of a step id that names the tool call of a row (a call, a load, a plan change) */
    public const string STEP_PART_CALL = 'call';

    /** @var string The part of a step id that names a sub-agent of a `delegate` row; its number follows */
    public const string STEP_PART_AGENT = 'agent';

    /** @var string The part of a step id that names a widget of a row; its ordinal follows */
    public const string STEP_PART_WIDGET = 'widget';

    /** @var string The part of a step id that names the error of a row */
    public const string STEP_PART_ERROR = 'error';

    /** @var string The part of a step id that names the signal of a row */
    public const string STEP_PART_SIGNAL = 'signal';

    /** @var string The part of a step id that names the skills a row holds without a call of the model */
    public const string STEP_PART_PRELOAD = 'preload';

    /** @var int Skills named for the tool of one call at most */
    public const int MAX_TOOL_SKILL_NAMES = 20;

    /** @var int Characters of the line of a signal step */
    public const int SIGNAL_LINE_MAX_CHARS = 160;

    /** @var string The detail of a tool-call step that ran a shell command ({@see $terminal}) */
    public const string DETAIL_TERMINAL = 'TERMINAL';

    /** @var string The detail of a tool-call step that wrote or edited a file ({@see $fileChanges}) */
    public const string DETAIL_FILE_EDIT = 'FILE_EDIT';

    /** @var int Characters of a tool result in the trace; the whole text is a read of its own */
    public const int RESULT_MAX_CHARS = 20000;

    /** @var int Characters of the arguments JSON in the trace */
    public const int ARGUMENTS_MAX_CHARS = 20000;

    /** @var int Characters of the text of a signal, an error or a decision payload in the trace */
    public const int EXCERPT_MAX_CHARS = 2000;

    /** @var int Entity references read from one list argument at most */
    public const int MAX_ENTITY_REFERENCES_PER_LIST = 20;

    /** @var string One of the KIND_* constants */
    public string $kind = self::KIND_TOOL_CALL;

    /**
     * @var string|null The id of the step: stable, unique within the conversation, so a reader can link to one step.
     *     Derived from the row, the turn event or the node the step comes from ({@see self::buildStepIdOfMessage()});
     *     compare it, never parse it.
     */
    public ?string $stepId = null;

    /** @var int|null The number of the turn the step belongs to */
    public ?int $turnNumber = null;

    /** @var string|null What a tool-call step shows beside its row: one of the DETAIL_* constants */
    public ?string $detailKind = null;

    /** @var int|null The id of the stored message the step comes from; null for a step from an event or a node */
    public ?int $messageId = null;

    /** @var int|null The position of that message (`indexInConversation`) */
    public ?int $messageIndex = null;

    /** @var string|null The provider's id of the tool call */
    public ?string $toolCallId = null;

    /** @var string|null The tool that was called: the real tool, also when the model called it through `call_tool` */
    public ?string $toolName = null;

    /** @var bool Whether the model made the call through `call_tool` */
    public bool $deliveredThroughCallTool = false;

    /** @var string|null The effect the tool declared when the call was stored (`READ`, `WRITE`, `DELETE`, …) */
    public ?string $effect = null;

    /**
     * @var string|null The status of the step: the stored status of the call (`PENDING`, `RUNNING`, `COMPLETED`,
     *     `FAILED`, `CANCEL_REQUESTED`, `CANCELLED`), {@see self::STATUS_ERROR}, or {@see self::STATUS_REFUSED} for a
     *     call a control tool of the loop refused by design (no failure)
     */
    public ?string $status = null;

    /** @var string|null The stored status of the call when {@see $status} tells something else (a refused call is stored as `FAILED`) */
    public ?string $storedStatus = null;

    /**
     * @var string|null Why a control tool of the loop refused the call, as a stable id
     *     ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Tools\WaitForSubAgentsTool} REFUSAL_REASON_*:
     *     `turnAnswersOwner`, `ownerWroteDuringTurn`, `noSubAgentRunning`, `other`); null for every other step
     */
    public ?string $refusalReason = null;

    /** @var DateTime|null When the step started: the execution of a call, the sending of a model call, else the row's creation */
    public ?DateTime $startedAt = null;

    /** @var int|null How long the step took */
    public ?int $durationMs = null;

    /**
     * @var string|null The line of the step for people: the narrated activity line of a tool call, as the owner read
     *     it; at the DEBUG level also the line of a decision, a compaction, a signal and a load without a call. Null
     *     when the step has none.
     */
    public ?string $line = null;

    /** @var string|null The model of a THINKING or MODEL_CALL step in words (its catalog name without the provider) */
    public ?string $modelLabel = null;

    /** @var int|null Tokens the model spent reasoning at a THINKING or MODEL_CALL step, when the provider reported them */
    public ?int $reasoningTokens = null;

    /** The longest thinking summary a step carries, in characters. */
    public const int THINKING_SUMMARY_MAX_CHARS = 2000;

    /**
     * @var string|null What the model wrote about its thinking at a THINKING or MODEL_CALL step, where the provider
     *      returned it readable (Anthropic's summarised thinking blocks, a Responses reasoning summary, a Chat
     *      Completions reasoning summary or text), read from the call's stored reasoning items, credentials shortened,
     *      at most {@see THINKING_SUMMARY_MAX_CHARS} characters; null when the provider returned none (encrypted
     *      reasoning only)
     */
    public ?string $thinkingSummary = null;

    /** @var bool|null Whether {@see $thinkingSummary} was cut; null without one */
    public ?bool $isThinkingSummaryCut = null;

    public function __construct()
    {
        parent::__construct();
        $this->entityReferences = new AgentTraceEntityReferences();
        $this->fileChanges = new AgentTraceFileChanges();
    }

    /**
     * The readable thinking of one model call from its stored reasoning items ({@see
     * \DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot::$wireReasoningItemsJson}), per wire API:
     * `messages` → the `thinking` text of each thinking block; `responses` → the `summary_text` parts of each reasoning
     * item's summary; `chatCompletions` → `reasoning.summary` and `reasoning.text` details. Null when none is readable.
     *
     * @param string|null $wireReasoningApi
     * @param string|null $wireReasoningItemsJson
     * @return string|null
     */
    public static function readThinkingSummaryOfReasoningItems(?string $wireReasoningApi, ?string $wireReasoningItemsJson): ?string
    {
        if ($wireReasoningItemsJson === null || $wireReasoningItemsJson === '') {
            return null;
        }
        $reasoningItems = json_decode($wireReasoningItemsJson, true);
        if (!is_array($reasoningItems)) {
            return null;
        }
        $summaryParts = [];
        foreach ($reasoningItems as $reasoningItem) {
            if (!is_array($reasoningItem)) {
                continue;
            }
            $itemType = (string)($reasoningItem['type'] ?? '');
            if ($itemType === 'thinking' && is_string($reasoningItem['thinking'] ?? null)) {
                $summaryParts[] = $reasoningItem['thinking'];
                continue;
            }
            if ($itemType === 'reasoning' && is_array($reasoningItem['summary'] ?? null)) {
                foreach ($reasoningItem['summary'] as $summaryPart) {
                    if (is_array($summaryPart) && is_string($summaryPart['text'] ?? null)) {
                        $summaryParts[] = $summaryPart['text'];
                    }
                }
                continue;
            }
            if ($itemType === 'reasoning.summary' && is_string($reasoningItem['summary'] ?? null)) {
                $summaryParts[] = $reasoningItem['summary'];
                continue;
            }
            if ($itemType === 'reasoning.text' && is_string($reasoningItem['text'] ?? null)) {
                $summaryParts[] = $reasoningItem['text'];
            }
        }
        $thinkingSummary = trim(implode("\n\n", array_map('trim', $summaryParts)));
        return $thinkingSummary !== '' ? $thinkingSummary : null;
    }

    /**
     * Puts the readable thinking of the call on the step: credentials shortened, cut at
     * {@see THINKING_SUMMARY_MAX_CHARS}. Leaves the step as it is without one.
     *
     * @param string|null $wireReasoningApi
     * @param string|null $wireReasoningItemsJson
     * @return void
     */
    public function applyThinkingSummaryOfReasoningItems(?string $wireReasoningApi, ?string $wireReasoningItemsJson): void
    {
        $thinkingSummary = static::readThinkingSummaryOfReasoningItems($wireReasoningApi, $wireReasoningItemsJson);
        if ($thinkingSummary === null) {
            return;
        }
        $thinkingSummary = RequestSnapshot::shortenSecretsInText($thinkingSummary);
        $this->isThinkingSummaryCut = mb_strlen($thinkingSummary) > self::THINKING_SUMMARY_MAX_CHARS;
        $this->thinkingSummary = $this->isThinkingSummaryCut ? mb_substr($thinkingSummary, 0, self::THINKING_SUMMARY_MAX_CHARS) : $thinkingSummary;
    }

    /**
     * @var string|null A model call that wrote a text AND issued tool calls: that interim text, as stored (the
     *     status-line marker removed), credentials shortened, at most {@see AgentTraceMessage::TEXT_MAX_CHARS}
     *     characters. Null for a model call that only issued calls or only answered (the answer is one of
     *     {@see AgentTurnTrace::$answerMessages}). Built at both levels.
     */
    public ?string $assistantText = null;

    /** @var int|null Characters of the whole interim text; null without one */
    public ?int $assistantTextChars = null;

    /** @var bool|null Whether {@see $assistantText} was cut; null without one */
    public ?bool $isAssistantTextCut = null;

    /** @var string|null The tool name in words (`searchServiceAreas` reads "search service areas") */
    public ?string $toolNameInWords = null;

    /** @var bool Whether the tool shows no activity line by its own declaration (a load, a plan update, a status read) */
    public bool $isSilent = false;

    /** @var AgentTraceEntityReferences The records the call's arguments name by id */
    public AgentTraceEntityReferences $entityReferences;

    /**
     * @var ToolCallRecordChanges|null The records the call created, changed or deleted, each field before and after
     *      the call (captured at its write statements, {@see ToolCall::$recordChanges}); null for a read and a call
     *      that changed nothing the capture could read
     */
    public ?ToolCallRecordChanges $recordChanges = null;

    /**
     * @var AIConversationSubjects|null The records the call worked on, as the loop bound them
     *      ({@see ToolCall::$workedSubjects}); null for a read and a call that bound nothing
     */
    public ?AIConversationSubjects $workedSubjects = null;

    /** @var int The records of the call beyond the binding cap: not bound ({@see ToolCall::$workedSubjectsOmittedCount}) */
    public int $workedSubjectsOmittedCount = 0;

    /**
     * @var ToolCallOutcome|null What the call did as typed facts ({@see ToolCall::$outcome}): the view composes the step's
     *      sentence from it in the reader's language. Levels STEPS and DEBUG; free of secrets and raw arguments.
     */
    public ?ToolCallOutcome $outcome = null;

    /** @var int|null The group position of the call among the turn's calls with the same attempt key ("Logo 2/3"), from 1 */
    public ?int $attemptNumber = null;

    /** @var int|null How many calls of the turn share the attempt key; set only with {@see $attemptNumber} */
    public ?int $attemptCount = null;

    /**
     * @var bool The call is a run: its tool is declared to run as a background job
     *      ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolRunsAsBackgroundJob}), or the call announced a job through a
     *      phase ({@see ToolCallOutcome::announcesBackgroundJob()})
     */
    public bool $runsAsBackgroundJobTool = false;

    /**
     * @var bool|null Whether the run of this step counts ({@see AgentInspectRun::countsAsRun()}): only a counted run gets
     *      its line at the step and counts in the round's chip; null for a step that is no run
     */
    public ?bool $isCountedRun = null;

    /**
     * @var int|null The files of the conversation this step stored or named first: each file counts once, at the first
     *      step that has it, so the steps add up to the round's count and the rounds to the conversation's. Levels STEPS
     *      and DEBUG; null when unknown (a tool-call step at RESULT, a step of another kind)
     */
    public ?int $fileCount = null;

    /**
     * @var int|null The milliseconds the call held the turn in the foreground: its own duration (for a detached call
     *      the time until it detached), or the foreground phases it reported; set for a background-job tool
     */
    public ?int $foregroundMs = null;

    /** @var int|null The detach window of the call (`AI.backgroundJobs.detachWindowSeconds` in ms); set for a background-job tool */
    public ?int $detachWindowMs = null;

    /** Whether the call held the turn longer than its detach window (the wait bar of the view, an "Auffällig" rule) */
    public function exceedsDetachWindow(): bool
    {
        return $this->foregroundMs !== null && $this->detachWindowMs !== null && $this->foregroundMs > $this->detachWindowMs;
    }

    /**
     * @var bool Whether the owner-consent check held a write of the call back and the owner answers in the chat (the
     *      approval card); false for a step stored for the owner's click ({@see $isAwaitingOwnerClick})
     */
    public bool $wasHeldForOwnerConsent = false;

    /** @var bool Whether the held write of the call waits for the owner's click on its step widget (no approval card) */
    public bool $isAwaitingOwnerClick = false;

    /** @var bool Whether a gate (a mandate, an owner confirmation) refused the call before it ran */
    public bool $wasRefusedByGate = false;

    /** @var bool Whether the call was refused as an identical repeat */
    public bool $wasRefusedAsDuplicate = false;

    /** @var bool Whether the call was refused finally: the same arguments are refused again */
    public bool $wasRefusedAsFinal = false;

    /** @var bool Whether the call was refused temporarily: nothing ran, the same call can run later */
    public bool $wasRefusedTemporarily = false;

    /** @var bool Whether the call is a `call_tool` call that named no tool */
    public bool $isCallToolWithoutToolName = false;

    /** @var bool Whether the result was removed because it carried instructions aimed at the assistant */
    public bool $wasRemovedForSecurity = false;

    /** @var string|null The id the calls of one model step share; null on a step with one call */
    public ?string $emittedBatchId = null;

    /** @var bool Whether the row belongs to a branch an admin truncated */
    public bool $isTruncated = false;

    /** @var AgentTraceTerminal|null The shell command of the call (the output at DEBUG only) */
    public ?AgentTraceTerminal $terminal = null;

    /** @var AgentTraceFileChanges The files the call changed (the diff preview at DEBUG only) */
    public AgentTraceFileChanges $fileChanges;

    /** @var AgentTraceSubAgent|null The sub-agent of a SUB_AGENT step */
    public ?AgentTraceSubAgent $subAgent = null;

    /** @var AgentTraceWidget|null The widget of a WIDGET step */
    public ?AgentTraceWidget $widget = null;

    /** @var AgentTraceCompaction|null DEBUG: the node of a COMPACTION step */
    public ?AgentTraceCompaction $compaction = null;

    /** @var string|null The title of the task plan after a TASK_PLAN step */
    public ?string $taskPlanTitle = null;

    /** @var int|null Open top-level items of the task plan after a TASK_PLAN step (neither done nor blocked) */
    public ?int $taskPlanOpenItemCount = null;

    /** @var int|null Done top-level items of the task plan after a TASK_PLAN step (done or does not apply) */
    public ?int $taskPlanDoneItemCount = null;

    /** @var int|null Blocked top-level items of the task plan after a TASK_PLAN step */
    public ?int $taskPlanBlockedItemCount = null;

    /** @var int|null Items of the task plan after a TASK_PLAN step */
    public ?int $taskPlanItemCount = null;

    /** @var string|null What a TASK_PLAN call did to the plan (`appliedAsFullReplace`, `appliedKeyed`, `unchanged`, `refused`), when stored */
    public ?string $taskPlanCallOutcome = null;

    /** @var AgentTraceTaskPlanItems|null The items of the task plan after a TASK_PLAN step, with their states */
    public ?AgentTraceTaskPlanItems $taskPlanItems = null;

    /** @var AgentTraceTaskPlanRejections|null DEBUG: the rejection lines a refused TASK_PLAN call returned to the agent */
    public ?AgentTraceTaskPlanRejections $taskPlanRejections = null;

    /** @var AgentTraceSkillLoad|null What a SKILL_LOAD step loaded (also on a TOOL_CALL step whose call loaded skills) */
    public ?AgentTraceSkillLoad $skillLoad = null;

    /** @var string|null The start of the text of an ERROR step */
    public ?string $errorText = null;

    /** @var string|null The code of an ERROR step (a budget code, …) */
    public ?string $errorCode = null;

    /** @var string|null The kind of an ERROR step in words (its code in words; `error` for a row without a code) */
    public ?string $errorKind = null;

    /** @var bool|null Whether the turn went on with another model call after an ERROR step */
    public ?bool $wasRetried = null;

    /** @var string|null DEBUG: the arguments of the call as JSON */
    public ?string $argumentsJson = null;

    /** @var bool|null DEBUG: whether {@see $argumentsJson} was cut */
    public ?bool $isArgumentsCut = null;

    /** @var string|null DEBUG: the stored result of the call, at most {@see self::RESULT_MAX_CHARS} characters */
    public ?string $result = null;

    /** @var int|null DEBUG: characters of the whole stored result */
    public ?int $resultChars = null;

    /** @var bool|null DEBUG: whether {@see $result} was cut */
    public ?bool $isResultCut = null;

    /** @var float|null DEBUG: what the execution of the call booked beside the model call (a search fee, a page reading) */
    public ?float $executionCostInUSD = null;

    /** @var string|null The step of a background job in the trace of its own conversation: the operation it ran (`executeTool` or the application's operation) */
    public ?string $backgroundOperationName = null;

    /** @var string|null The step of a background job: its stable id ({@see AgentTraceSubAgent::buildBackgroundJobKey()}) */
    public ?string $backgroundJobKey = null;

    /**
     * @var AgentTraceBackgroundJob|null The job of the background-jobs table this call started (a command still running
     *      after the detach window, a wake-up): its state, deadline and checks; null for a call that started none. Not
     *      to be confused with {@see $backgroundJobKey}, the step of a background operation.
     */
    public ?AgentTraceBackgroundJob $backgroundJob = null;

    /** @var int|null The files of the step the drive still scans for the reader (the chip "N in Prüfung"); null without */
    public ?int $pendingScanFileCount = null;

    /**
     * @var int|null The job whose result this row carries: the platform-written result row of a detached call
     *      (`bgjob-<job>`, {@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$isBackgroundJobResult}) —
     *      no call of the model, so the model step before it does not list it; null for every other step
     */
    public ?int $resultOfBackgroundJobId = null;

    /** @var string[]|null DEBUG: the skills the call loaded */
    public ?array $loadedSkillNames = null;

    /** @var AgentTraceModelCall|null DEBUG: the facts of a MODEL_CALL or THINKING step */
    public ?AgentTraceModelCall $modelCall = null;

    /**
     * @var AgentTraceLoadedSkills|null DEBUG: the skills loaded at a MODEL_CALL step with their tools. Built for the
     *     first model call of a turn and for each one whose set differs from the call before; null otherwise
     *     ({@see $loadedSkillsSameAsPreviousModelCall}).
     */
    public ?AgentTraceLoadedSkills $loadedSkills = null;

    /** @var bool|null DEBUG: whether the loaded skills and tools are those of the model call before */
    public ?bool $loadedSkillsSameAsPreviousModelCall = null;

    /** @var string[]|null DEBUG: the skills that bring the tool of the call, by the tool catalog */
    public ?array $toolSkillNames = null;

    /** @var string|null DEBUG: the MCP package of the tool of the call, by the tool catalog */
    public ?string $toolPackageName = null;

    /** @var string|null DEBUG: the source of a SIGNAL step */
    public ?string $signalSource = null;

    /**
     * @var string|null DEBUG: the kind of a SIGNAL step in words: the tag of a text that starts with `[SIGNAL:<kind>]`,
     *     else its source in words; `step confirmed by message` for a step's outcome the owner's typed message confirmed
     *     (source `STEP_CONFIRMATION`, shared with the click)
     */
    public ?string $signalKind = null;

    /** @var string|null DEBUG: the tag of a SIGNAL step whose text starts with `[SIGNAL:<tag>]`, as written; null otherwise (the source stays in {@see $signalSource}) */
    public ?string $signalTag = null;

    /** @var string|null DEBUG: the start of the text of a SIGNAL step */
    public ?string $signalText = null;

    /** @var int|null DEBUG: characters of the whole text of a SIGNAL step */
    public ?int $signalTextChars = null;

    /** @var bool|null DEBUG: whether {@see $signalText} was cut */
    public ?bool $isSignalTextCut = null;

    /** @var AgentTraceDecision|null DEBUG: the decision of a DECISION step */
    public ?AgentTraceDecision $decision = null;

    /** @var string|null DEBUG: the kind of the turn event behind a DECISION step (`decision`, `request`, `eviction`, …) */
    public ?string $eventKind = null;

    /** @var string|null DEBUG: the decision site of a DECISION step */
    public ?string $eventSite = null;

    /** @var string|null DEBUG: the subject of the turn event behind a DECISION step */
    public ?string $eventSubject = null;

    /** @var string|null DEBUG: the start of the payload of the turn event behind a DECISION step, as JSON */
    public ?string $eventPayloadExcerpt = null;

    /**
     * @param string $kind
     * @return static
     */
    public static function ofKind(string $kind): static
    {
        $agentTraceStep = new static();
        $agentTraceStep->kind = $kind;
        return $agentTraceStep;
    }

    /**
     * The id of a step that comes from a stored row: the row and the part of the row the step tells. A row without an
     * id (a transient conversation) is named by its position.
     *
     * @param int|null $messageId
     * @param int|null $messageIndex
     * @param string $part one of the STEP_PART_* constants, with the number of a sub-agent or a widget where several exist
     * @return string
     */
    public static function buildStepIdOfMessage(?int $messageId, ?int $messageIndex, string $part): string
    {
        return ($messageId !== null ? 'm' . $messageId : 'i' . (int)$messageIndex) . '.' . $part;
    }

    /**
     * @param int|null $turnEventId
     * @param string $fallbackKey what names the event when it has no id (a fixture, a transient run)
     * @return string The id of a step that comes from a turn event
     */
    public static function buildStepIdOfTurnEvent(?int $turnEventId, string $fallbackKey): string
    {
        return 'e' . ($turnEventId !== null ? (string)$turnEventId : '-' . substr(hash('xxh64', $fallbackKey), 0, 12));
    }

    /**
     * @param int|null $ownerMessageIndex the position of the owner message the decision belongs to
     * @param string $site
     * @param int $ordinal the position of the record among the records of that site and owner message, from 1
     * @return string The id of a step that comes from a record of the decision log
     */
    public static function buildStepIdOfDecisionRecord(?int $ownerMessageIndex, string $site, int $ordinal): string
    {
        return 'd' . (int)$ownerMessageIndex . '.' . $site . '.' . $ordinal;
    }

    /**
     * @param int|null $compactionNodeId
     * @param string $fallbackKey what names the node when it has no id
     * @return string The id of a step that comes from a compaction node
     */
    public static function buildStepIdOfCompactionNode(?int $compactionNodeId, string $fallbackKey): string
    {
        return 'c' . ($compactionNodeId !== null ? (string)$compactionNodeId : '-' . $fallbackKey);
    }

    /** @return bool Whether the step comes from a tool-call row (a call, a load, a plan change, a sub-agent) */
    public function isOfToolCallRow(): bool
    {
        return in_array($this->kind, [self::KIND_TOOL_CALL, self::KIND_SKILL_LOAD, self::KIND_TASK_PLAN, self::KIND_SUB_AGENT], true);
    }
}
