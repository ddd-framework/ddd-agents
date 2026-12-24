<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\AI\Entities\Conversations\Messages\Metrics\ToolCallMetric;
use DDD\Domain\AI\Entities\Conversations\Messages\Metrics\ToolCallMetrics;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallPhase;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallPhases;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdminOperatedOwnerInputService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallLivePhasesService;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSpeaker;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubject;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubjects;
use DDD\Domain\AI\Entities\MCPPackages\MCPServerProvidedInput;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Traits\Serializer\Attributes\HideProperty;

/**
 * The provenance of the running agent tool call — the two messages it traces back to. Built in
 * {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService::executeToolCall()} (which holds the conversation) and
 * injected into any tool that declares it: it is a {@see MCPServerProvidedInput}, so it is invisible to the model
 * (never in the tool JSON-Schema) and supplied by the server. On the HTTP-MCP path nothing populates it → both
 * messages are null.
 *
 * First use: the explicit `remember`/`updateMemory` tools stamp {@see $sourceUserMessage}'s id onto the memory's
 * `sourceMessageId`, so a via-skill memory carries the same source-message lineage the async curator already records
 * (provenance for conflict-resolution + audit). {@see $toolCallOriginMessage} (the assistant message that emitted the
 * call) is carried for future server-side consumers (audit, the owner's original wording, security taint).
 *
 * A transient in-memory injection carrier: never persisted, never returned to the model; the held messages are
 * `#[HideProperty]` so an accidental serialization never walks the message graph.
 *
 * @phpstan-consistent-constructor
 */
class AgentToolCallProvenance extends ValueObject implements MCPServerProvidedInput
{
    /** The USER message the tool call traces back to (the turn's triggering message); null on the HTTP-MCP path. */
    #[HideProperty]
    public ?AIConversationMessage $sourceUserMessage = null;

    /** The ASSISTANT message that emitted this tool call (ToolCall's parent); null on the HTTP-MCP path. */
    #[HideProperty]
    public ?AIConversationMessage $toolCallOriginMessage = null;

    /** The conversation id this call runs in — the DELEGATION CHILD when the call runs inside a delegated sub-task; null on the HTTP-MCP path. */
    public ?int $conversationId = null;

    /**
     * The ROOT conversation of the delegation tree — the USER-FACING thread. For a delegation child this is the root's
     * id; for a root dialog it is the conversation's own id (`rootConversationId ?? id`, the same canonical form the
     * realtime signal + cost attribution use). A tool that must reach the USER (proactive signal, notification) targets
     * THIS, not {@see $conversationId} (which is the ephemeral child when delegated). Null on the HTTP-MCP path.
     */
    public ?int $rootConversationId = null;

    /**
     * The space the conversation of this call works for — the AUTHORITATIVE work context a tool acts on.
     * Server-injected so a tool need not (and should not) trust the model to echo it back — same contract as
     * "account from auth". Null for a conversation without a space (account level) and on the HTTP-MCP path. The
     * space a call TARGETS (an argument of the tool may name another one) is asked from
     * {@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService::findAgentSpaceOfToolCall()}.
     */
    #[HideProperty]
    public ?AgentSpace $agentSpace = null;

    /** The id of {@see $agentSpace}; null without one. */
    public ?int $agentSpaceId = null;

    /**
     * The LIVE message set of the conversation this call runs in — server-only reference (provenance never
     * serializes to the wire), so the executor can check conversation state the model cannot forge: the
     * owner-consent check reads the owner's rows from it
     * ({@see \DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService::reserveOwnerConsentForStep()}). Null on the HTTP-MCP path.
     */
    #[HideProperty]
    public ?AIConversationMessages $conversationMessages = null;

    /**
     * The schedule this conversation is a RUN of (null = not a scheduled run). Server-injected so the
     * schedule tools can structurally refuse schedule administration from within a scheduled run (the 2410
     * self-replication class) — a DB fact, never a text heuristic.
     */
    public ?int $scheduleId = null;

    /** The name of the tool this call runs — the provenance a tool-emitted message carries. Null on the HTTP-MCP path. */
    public ?string $toolName = null;

    /**
     * @var array<array-key, mixed>|null The arguments of this call as the tool's request DTOs are filled from them (the
     *      space defaults applied) — set by the executor on every path. A package tool hands them to
     *      {@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService::findAgentSpaceOfToolCall()}, so an argument the
     *      application names (`AI.agentSpaceToolArgument`) reaches its resolver although no DTO declares it. Null
     *      before the executor filled it.
     */
    #[HideProperty]
    public ?array $toolArguments = null;

    /**
     * The LIVE conversation this call runs in (the delegation CHILD when delegated) — what a tool's row is appended to
     * ({@see getConversationToWriteInto()}). Held directly because the tool-call row's parent link is not guaranteed to be wired in memory
     * (a plain `$message->toolCall = $toolCall` assignment sets no parent). Server-only, never serialised. Null on the
     * HTTP-MCP path.
     */
    #[HideProperty]
    public ?AIConversation $conversation = null;

    /**
     * True for a call the EVAL HARNESS makes itself (a case's setup, capture, restore and after steps): it carries
     * a space like an agent call, but no conversation and no customer — the consent gates (mandate, owner
     * confirmation) are about what the AGENT may do for a customer and do not apply to it. Set only by the eval
     * runners through {@see forEvalHarness()}; the loop never sets it, the model never sees it.
     */
    public bool $isEvalHarnessCall = false;

    /**
     * True for a call whose caller passed NO agent context: the executor injected an empty provenance
     * ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService}) — the HTTP-MCP server of the authenticated owner,
     * executor-direct code of the host, an operator's console call ({@see forDirectCallWithoutAgent()}). Such a caller
     * is the consent-giver itself: the owner-consent step does not gate it. A provenance the agent loop builds never
     * carries it, and a provenance without a conversation that does not carry it is refused by the consent step.
     */
    public bool $isDirectCallWithoutAgent = false;

    /**
     * True for a call whose answer only a person's screen shows and no model reads: the file search widget's reads
     * (the next page of a place, "Search again", {@see \DDD\Domain\AI\Services\Drives\AgentFileSearchResultsService}).
     * A tool leaves out the work only a model needs (`findFiles`: the first page of a single hit, a store's model rerank).
     * Not set for a direct call of an MCP client: a model reads that one.
     */
    public bool $isReadByPersonOnly = false;

    /**
     * Whether a schedule tool applies the schedule offer of the run purpose the call picks
     * ({@see \DDD\Domain\AI\Entities\Conversations\Purposes\ScheduleRunOffer}: its task text, permissions and rhythm).
     * True for the agent and an MCP client; false for the owner's settings form, which shows the offer's defaults
     * itself and sends what the owner kept ({@see \DDD\Domain\AI\Services\Conversations\Schedules\AgentScheduleAdministrationService}).
     */
    public bool $appliesScheduleRunOfferDefaults = true;

    /**
     * The provenance of a call a person makes directly, without an agent (an operator's console call on one space):
     * {@see $isDirectCallWithoutAgent}.
     */
    public static function forDirectCallWithoutAgent(?AgentSpace $agentSpace = null): static
    {
        $provenance = new static(agentSpace: $agentSpace);
        $provenance->isDirectCallWithoutAgent = true;
        return $provenance;
    }

    /**
     * @var string|null The workspace a WORKSPACE tool works in for this call
     * ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect::WORKSPACE}): the conversation's
     * {@see \DDD\Domain\AI\Entities\Conversations\Messages\RunSettings::$workspaceKey} — an evaluation sets one per
     * case and repetition. Null = the tool derives its own key (from the agent space, or the account at account level).
     * The package owns no workspace: the key is the application's to interpret.
     */
    public ?string $workspaceKey = null;

    /**
     * The provenance of a deterministic eval-harness call on one space (null: account level) — with the JUDGED conversation when the
     * call reads the end state for the judge: the read tools then see what the agent sees on a resumed turn (the
     * decided variants, the owner rows), while the tool writer writes no row for it (a harness read never writes the
     * customer's transcript — {@see \DDD\Domain\AI\Services\Conversations\AIConversationMessagesService::appendWidget()}).
     */
    public static function forEvalHarness(?AgentSpace $agentSpace, ?AIConversation $conversation = null, ?string $workspaceKey = null): static
    {
        $provenance = new static(
            conversationId: isset($conversation->id) ? (int)$conversation->id : null,
            agentSpace: $agentSpace,
            rootConversationId: $conversation !== null ? (int)(($conversation->rootConversationId ?? null) ?? ($conversation->id ?? 0)) ?: null : null,
            conversationMessages: $conversation !== null && isset($conversation->messages) ? $conversation->messages : null,
            conversation: $conversation,
        );
        $provenance->isEvalHarnessCall = true;
        // the harness reads and restores in the workspace of the case run, like the agent's own calls
        $provenance->workspaceKey = $workspaceKey
            ?? ($conversation !== null && isset($conversation->runSettings) ? $conversation->runSettings->workspaceKey : null);
        return $provenance;
    }

    public function __construct(
        ?AIConversationMessage $sourceUserMessage = null,
        ?AIConversationMessage $toolCallOriginMessage = null,
        ?int $conversationId = null,
        ?AgentSpace $agentSpace = null,
        ?int $rootConversationId = null,
        ?AIConversationMessages $conversationMessages = null,
        ?int $scheduleId = null,
        ?string $toolName = null,
        ?AIConversation $conversation = null,
    ) {
        parent::__construct();
        $this->toolName = $toolName;
        $this->conversation = $conversation;
        $this->sourceUserMessage = $sourceUserMessage;
        $this->toolCallOriginMessage = $toolCallOriginMessage;
        $this->conversationId = $conversationId;
        $this->agentSpace = $agentSpace;
        // the conversation's stored space id when its space object did not load (rights of the reader, a lazy relation)
        $this->agentSpaceId = $agentSpace !== null && isset($agentSpace->id)
            ? (int)$agentSpace->id
            : ($conversation !== null && isset($conversation->agentSpaceId) ? (int)$conversation->agentSpaceId : null);
        $this->rootConversationId = $rootConversationId;
        $this->conversationMessages = $conversationMessages;
        $this->scheduleId = $scheduleId;
    }

    /**
     * The zone this call thinks in ({@see AIConversation::getTimezone()} — the zone of the conversation's space as read for this call, a schedule-bound run's frozen one), or null on the HTTP-MCP path
     * (no conversation) and for a legacy conversation (no frozen zone) — null means "no conversion", today's behaviour.
     */
    public function getTimezone(): ?\DateTimeZone
    {
        return $this->conversation?->getTimezone();
    }

    /** Whether {@see getTimezone()} is a country default the owner has not confirmed; false without a conversation. */
    public function isTimezoneUnverified(): bool
    {
        return $this->conversation?->isTimezoneUnverified() ?? false;
    }

    /**
     * The provider's id of THIS tool call (the `tool_call_id` the model's response carried) — present on every agent-loop
     * call, unlike the origin message, whose link is not always wired. The owner-consent use record binds a reservation to
     * it ({@see \DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService::reserveOwnerConsentForStep()}). Null off the loop.
     */
    public ?string $toolCallId = null;

    /**
     * True for a call that runs in a fork-join child process (a parallel call of one model response,
     * {@see \DDD\Domain\AI\Services\Conversations\AgentToolCallForkJoinService}): the child writes only its own call
     * row, never a conversation row, so a parallel-safe tool that writes a widget only now and then (an owner's button)
     * writes none here and says so in its result. Set by {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService}
     * from {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService::$executesInForkedChildProcess}.
     */
    #[HideProperty]
    public bool $isInParallelToolCallChild = false;

    /**
     * Set by {@see \DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService::reserveOwnerConsentForStep()} when
     * a write of THIS call was held for the owner's confirmation (NOT_RESERVED): the tool answered without changing
     * anything. The loop copies it onto the call ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$wasHeldForOwnerConsent}).
     */
    #[HideProperty]
    public bool $isWriteHeldForOwnerConsent = false;

    /**
     * Set with {@see $isWriteHeldForOwnerConsent} when the held write was stored as a step that waits for the owner's
     * click on its widget ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation::isAwaitingOwnerClick()}):
     * the widget is the question, so the chat shows no second approval card for the call
     * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$wasHeldForOwnerClick}).
     */
    #[HideProperty]
    public bool $isWriteAwaitingOwnerClick = false;

    /**
     * Set with {@see $isWriteAwaitingOwnerClick} when NOTHING was stored for the call because a step of the same tool from
     * an earlier owner turn still waits ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict::$isHeldForEarlierWaitingStepOfSameTool}):
     * a tool shows no preview or widget of its own for such a call, its answer is the consent step's text.
     */
    #[HideProperty]
    public bool $isWriteHeldForEarlierWaitingStep = false;

    /**
     * Set by the executor from the tool's {@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresOwnerConfirmation::$coveredByMandateActionClass}:
     * the action class whose standing mandate covers this call's owner-consent step; null = none.
     */
    #[HideProperty]
    public ?string $ownerConsentCoveringMandateActionClass = null;

    /**
     * Set by the executor from the tool's {@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolRequiresOwnerConfirmation::$orderInMessageConsents}:
     * whether the owner's order in the message of this turn may consent to this call's owner-consent step. False for a
     * call of a tool without the attribute (fail closed: such a tool keeps asking).
     */
    #[HideProperty]
    public bool $ownerOrderMayConsent = false;

    /**
     * Set by {@see \DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService::reserveOwnerConsentForStep()} when
     * this call's write runs on the owner's order in the message of this turn: the loop puts
     * {@see \DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict::ORDERED_IN_THIS_TURN_REPORT_TEXT}
     * beside the result, so the agent says what it did, with the records.
     */
    #[HideProperty]
    public bool $isWriteConsentedByOwnerOrder = false;

    /**
     * Set by the executor: the MCP package class whose tool this call runs. A step held for the owner's click
     * ({@see \DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation}) is run later through it.
     */
    #[HideProperty]
    public ?string $toolPackageClass = null;

    /**
     * @var int|null The account that owns the conversation, for a call whose conversation object is not loaded (the
     *     owner's click on a stored step, {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService::buildStoredStepProvenance()});
     *     {@see getConversationOwnerAccountIdOrAuthAccountId()} reads it after the conversation's own account
     */
    public ?int $conversationOwnerAccountId = null;

    /**
     * Set only by {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService} when the owner's
     * click runs a stored step: the call IS the step the owner confirmed (its id). Never set from a model's call.
     */
    #[HideProperty]
    public ?int $stepConfirmationId = null;

    /**
     * The account id of the verified admin whose click runs the stored step of this call, while the admin operates the
     * owner's session. Set only through {@see recordOwnerClickByAdmin()} by
     * {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService::buildStoredStepProvenance()};
     * not public, so no hydration and no serialization reaches it. Read through {@see getAdminAccountId()}.
     */
    protected ?int $adminAccountIdOfOwnerClick = null;

    /**
     * Set by the executor from the pass ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolGatePass::$isContinuationOfTurnCall})
     * when the body runs as the background rest of a call that its turn handed over
     * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\ToolCalls\AgentToolCallBackgroundJobsService::continueCallAsBackgroundJob()}):
     * what the turn decided (the owner's consent, the plan) is not asked again. Never set from a model's call.
     */
    #[HideProperty]
    public bool $isBackgroundContinuationOfTurnCall = false;

    /**
     * Set when the body handed its rest to a background job (the job's id): the loop stamps the call row detached
     * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$isDetachedToBackgroundJob}), so the repeat
     * guards read the row and the job's result row as one call. Null for every other call.
     */
    #[HideProperty]
    public ?int $continuedAsBackgroundJobId = null;

    /**
     * Set by the owner-consent step when the owner's click runs a stored step that the tool, building its consent
     * request again, now describes differently (another target, another consequence): the request as it reads now. The
     * step is not run; {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService} shows it anew.
     */
    #[HideProperty]
    public ?OwnerConsentRequest $changedStepConsentRequest = null;

    /**
     * The records the tool reported it worked on ({@see addWorkedSubject()}); read by the loop after the call, next to
     * the records its {@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolWorksOnSubject} declarations name.
     */
    #[HideProperty]
    public ?AIConversationSubjects $reportedWorkedSubjects = null;

    /**
     * Set by the loop BEFORE the call: the rows of an {@see \DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationOwnedSubjectInterface}
     * class the call's declarations name (class and id), read so their owners are known also when the call deletes
     * them ({@see \DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService::readOwningSubjectsBeforeCall()}).
     */
    #[HideProperty]
    public ?AIConversationSubjects $ownedRecordsOfCall = null;

    /** Set by the loop BEFORE the call: the records those rows belonged to then. */
    #[HideProperty]
    public ?AIConversationSubjects $owningSubjectsBeforeCall = null;

    /** @var int The rows of the call's declarations beyond the cap, not read before the call (counted on the call) */
    public int $ownedRecordsOmittedCount = 0;

    /**
     * Reports a record this call works on when the tool knows it only from a row it loaded (the customer of an order it
     * changed, the case of an attachment). The loop binds it to the conversation after the call
     * ({@see \DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationWorkedSubject}) — only for a WRITE or DELETE
     * tool and only when the call answers without an error; a read's report is ignored. Bound is the record a person
     * would open (the customer, never the order). Nothing else happens here: no database write, no check.
     *
     * @param AIConversationSubject $aIConversationSubject
     * @return void
     */
    public function addWorkedSubject(AIConversationSubject $aIConversationSubject): void
    {
        $this->reportedWorkedSubjects ??= new AIConversationSubjects();
        $this->reportedWorkedSubjects->addSubjectOnce($aIConversationSubject);
    }

    /**
     * The outcome the tool reported through its call context ({@see reportOutcome()}); the loop stores it on the call
     * when the call ends, unless the result carried one of its own
     * ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolResponseOutcomeProvider}).
     */
    #[HideProperty]
    public ?ToolCallOutcome $reportedOutcome = null;

    /** The phases the tool reported through {@see startPhase()}, in order; the open one is ended when the call ends. */
    #[HideProperty]
    public ?ToolCallPhases $reportedPhases = null;

    /**
     * Reports what the call did as typed facts for the conversation view: action, target, status, counts, issues, notes, attempt key, files. A later report replaces an earlier
     * one. The model's result text does not change; nothing is written here.
     */
    public function reportOutcome(ToolCallOutcome $toolCallOutcome): void
    {
        $this->reportedOutcome = $toolCallOutcome;
    }

    /** The metrics the tool reported through {@see reportMetric()}; the loop stores them on the call when it ends. */
    #[HideProperty]
    public ?ToolCallMetrics $reportedMetrics = null;

    /**
     * Reports a measured fact of the call as a whole number of zero or more (key `<package>.<name>`: a count,
     * milliseconds, a flag as 0 / 1), stored on the call ({@see \DDD\Domain\AI\Entities\Conversations\Messages\ToolCall::$metrics})
     * and summed over the turn (the `turnEnd` event's `toolCallMetrics`, `app:agent:inspect <id> --tool-metrics`). A
     * second report of a key replaces the first; a key without a package prefix and a negative value are dropped.
     * Stored also when the call throws or times out afterwards (report as the work goes, not only at the end), and only
     * for calls the loop executes ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallExecutionService}):
     * a step run by an owner's click, an eval-harness call and a direct console call have no tool row to store them on.
     * Telemetry only: nothing decides on it, never shown to the model.
     */
    public function reportMetric(string $metricKey, int $value): void
    {
        $toolCallMetric = ToolCallMetric::of($metricKey, $value);
        if ($toolCallMetric === null) {
            return;
        }
        $this->reportedMetrics ??= new ToolCallMetrics();
        $this->reportedMetrics->setMetric($toolCallMetric);
    }

    /**
     * Starts a phase of the call ("captures the page", budget 190 s, followed by a background job): the phase before
     * ends now, the new one is held for the live strip of the conversation view
     * ({@see AgentToolCallLivePhasesService}) and lands in the call's outcome when the call ends. Never throws.
     */
    public function startPhase(string $phaseKey, ?int $budgetSeconds = null, bool $inForeground = true, ?string $followedByKey = null): ToolCallPhase
    {
        $this->reportedPhases ??= new ToolCallPhases();
        $this->reportedPhases->findOpenPhase()?->end();
        $toolCallPhase = ToolCallPhase::start($phaseKey, $budgetSeconds, $inForeground, $followedByKey);
        $this->reportedPhases->add($toolCallPhase);
        $conversationId = $this->conversationId;
        if ($conversationId !== null && $this->toolCallId !== null) {
            /** @var AgentToolCallLivePhasesService $agentToolCallLivePhasesService */
            $agentToolCallLivePhasesService = DDDService::instance()->getService(AgentToolCallLivePhasesService::class);
            $agentToolCallLivePhasesService->holdLivePhase($conversationId, $this->toolCallId, $toolCallPhase);
        }
        return $toolCallPhase;
    }

    /** Ends the open phase of the call (the call itself ending ends it too) */
    public function endPhase(): void
    {
        $this->reportedPhases?->findOpenPhase()?->end();
    }

    public function getSourceUserMessageId(): ?int
    {
        $id = $this->sourceUserMessage->id ?? null;
        return $id !== null ? (int)$id : null;
    }

    public function getToolCallOriginMessageId(): ?int
    {
        $id = $this->toolCallOriginMessage->id ?? null;
        return $id !== null ? (int)$id : null;
    }

    /**
     * Records that the click running this stored step came from the verified admin `$adminAccountId` operating the
     * owner's session. Only {@see \DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService} calls it,
     * on the call of a stored step ({@see $stepConfirmationId}); on any other call it is never read.
     */
    public function recordOwnerClickByAdmin(int $adminAccountId): void
    {
        $this->adminAccountIdOfOwnerClick = $adminAccountId > 0 ? $adminAccountId : null;
    }

    /**
     * Whether the owner input that caused THIS call was sent by a verified admin operating the owner's session (the
     * admin console, a customer session under an admin login or impersonation, an admin's widget click, an admin's click
     * on a stored step). Fail-closed: false without a stamp ({@see getAdminAccountId()}).
     */
    public function isCausedByAdmin(): bool
    {
        return $this->getAdminAccountId() !== null;
    }

    /**
     * The account id of the verified admin who sent the owner input that caused THIS call; null for every other call.
     *
     * - The click on a stored step: the admin recorded for the click ({@see recordOwnerClickByAdmin()}), else null.
     * - A call of the agent: the owner input that caused the call ({@see findOwnerInputCausingCall()}) — the turn's
     *   owner message, or a newer owner or platform signal before the call — and its stamp, matched by index AND row id:
     *   this process's stamp on the working state, else the short-lived cache entry of the turn
     *   ({@see AgentAdminOperatedOwnerInputService::findAdminAccountIdOfOwnerInput()}; nothing of it is stored).
     * - Null: an eval-harness call, a direct call without the agent, a call in a sub-agent, a scheduled run, a row
     *   relayed from a phone call, a chat connection or an external agent, a conversation or row without a stamp (also
     *   every row written before the stamp existed), a later owner message nobody stamped, a call without a source, a
     *   stamp the finished turn deleted or that expired, a turn recovered after a crash (fail closed).
     */
    public function getAdminAccountId(): ?int
    {
        if ($this->isEvalHarnessCall) {
            return null;
        }
        if ($this->stepConfirmationId !== null) {
            return $this->adminAccountIdOfOwnerClick;
        }
        if ($this->isDirectCallWithoutAgent || $this->scheduleId !== null || $this->isInDelegationChild()) {
            return null;
        }
        $conversation = $this->conversation;
        if (!$conversation instanceof AIConversation || $conversation->isDelegation() || isset($conversation->scheduleId)) {
            return null;
        }
        $ownerInputMessage = $this->findOwnerInputCausingCall();
        if ($ownerInputMessage === null
            || !isset($ownerInputMessage->indexInConversation, $ownerInputMessage->id)
            || in_array($ownerInputMessage->ownerDevice->kind ?? null, AgentAdminOperatedOwnerInputService::RELAYED_CHANNEL_DEVICE_KINDS, true)
        ) {
            return null;
        }
        /** @var AgentAdminOperatedOwnerInputService $agentAdminOperatedOwnerInputService */
        $agentAdminOperatedOwnerInputService = DDDService::instance()->getService(AgentAdminOperatedOwnerInputService::class);
        return $agentAdminOperatedOwnerInputService->findAdminAccountIdOfOwnerInput(
            $conversation,
            (int)$ownerInputMessage->indexInConversation,
            (int)$ownerInputMessage->id
        );
    }

    /**
     * The owner input that caused THIS call: {@see $sourceUserMessage}, unless the conversation holds a newer inbound
     * input before the call's own row ({@see $toolCallOriginMessage}) — the owner's text, or a signal of the owner or the
     * platform that owes work (a widget click, a work order); then the newest of those. The loop's own notes and the
     * agent's own work coming back (a sub-agent's or background job's end) do not count. Null without a source message.
     */
    public function findOwnerInputCausingCall(): ?AIConversationMessage
    {
        $sourceUserMessage = $this->sourceUserMessage;
        if ($sourceUserMessage === null || !isset($sourceUserMessage->indexInConversation)) {
            return null;
        }
        $causingMessage = $sourceUserMessage;
        $causingIndex = (int)$sourceUserMessage->indexInConversation;
        $callIndex = isset($this->toolCallOriginMessage->indexInConversation) ? (int)$this->toolCallOriginMessage->indexInConversation : null;
        $conversationMessages = ($this->conversation !== null && isset($this->conversation->messages)) ? $this->conversation->messages : $this->conversationMessages;
        foreach ($conversationMessages?->getRowsSortedByIndex() ?? [] as $conversationMessage) {
            if (!isset($conversationMessage->indexInConversation)) {
                continue;
            }
            $messageIndex = (int)$conversationMessage->indexInConversation;
            if ($messageIndex <= $causingIndex || ($callIndex !== null && $messageIndex >= $callIndex)) {
                continue;
            }
            if (static::isInboundInputThatCausesCalls($conversationMessage)) {
                $causingMessage = $conversationMessage;
                $causingIndex = $messageIndex;
            }
        }
        return $causingMessage;
    }

    /**
     * Whether a row is an inbound input a later call answers: the owner's text, or a signal of the owner or the
     * platform that owes work; a signal of an unknown source counts too (fail-closed: an unstamped row reads as no
     * admin input).
     */
    protected static function isInboundInputThatCausesCalls(AIConversationMessage $conversationMessage): bool
    {
        if ($conversationMessage->isOwnerOrLegacyUserRoleRow()) {
            return true;
        }
        if (($conversationMessage->messageType ?? null) !== AIConversationMessage::MESSAGE_SIGNAL) {
            return false;
        }
        $signalSource = $conversationMessage->getSignalSource();
        if ($signalSource === null) {
            return true;
        }
        return $signalSource->owesWork()
            && in_array($signalSource->getSpeaker(), [ConversationSignalSpeaker::OWNER, ConversationSignalSpeaker::PLATFORM], true);
    }

    /**
     * The conversation a tool's row is written into ({@see \DDD\Domain\AI\Services\Conversations\AIConversationMessagesService::appendWidget()}):
     * the live conversation the executor handed over; the origin message's back-reference is the fallback (isset walks
     * the chain null-safely AND tolerates an uninitialised `aiConversation` on a loaded message). Null on the HTTP-MCP
     * path.
     */
    public function getConversationToWriteInto(): ?AIConversation
    {
        $conversation = $this->conversation
            ?? (isset($this->toolCallOriginMessage->aiConversation) ? $this->toolCallOriginMessage->aiConversation : null);
        return $conversation instanceof AIConversation ? $conversation : null;
    }

    /**
     * Whether the owner is on a call over the PHONE LINE right now (the channel
     * decides, never the purpose name) — {@see AIConversation::isOwnerOnThePhoneLine()} of the call's conversation.
     * False without a conversation (the HTTP-MCP path). The one test the writer and the widget emitters ask.
     */
    public function isOwnerOnThePhoneLine(): bool
    {
        return $this->getConversationToWriteInto()?->isOwnerOnThePhoneLine() ?? false;
    }

    /**
     * The live message set of the OWNER'S own thread this call runs in — what a check of the owner's words reads: the
     * conversation's messages, else {@see $conversationMessages}; null where there is no owner thread to read (an
     * eval-harness call, a call inside a delegation child, the HTTP-MCP path).
     */
    public function getOwnerThreadMessages(): ?AIConversationMessages
    {
        if ($this->isEvalHarnessCall
            || ($this->conversationId !== null && $this->rootConversationId !== null && $this->conversationId !== $this->rootConversationId)
        ) {
            return null;
        }
        if ($this->conversation !== null && isset($this->conversation->messages)) {
            return $this->conversation->messages;
        }
        return $this->conversationMessages;
    }

    /**
     * Whether this call runs in a delegation CHILD — not the owner's thread (the one predicate the widget
     * emitters ask, and the tool writer itself; a host package's own delegation-child check may also
     * require a conversation id, a named divergence).
     */
    public function isInDelegationChild(): bool
    {
        return $this->rootConversationId !== null && $this->conversationId !== $this->rootConversationId;
    }

    /**
     * The id of the ROOT conversation of the delegation tree the call runs in — the calling conversation's own id when
     * it is the root; null on the HTTP-MCP path, where no conversation exists.
     */
    public function getTreeRootConversationIdForToolCall(): ?int
    {
        return $this->rootConversationId ?? $this->conversationId;
    }

    /** The calling conversation when it IS the tree's root ({@see getTreeRootConversationIdForToolCall()}) — no load needed; null otherwise. */
    public function getCallingConversationWhenItIsTheTreeRoot(): ?AIConversation
    {
        $treeRootConversationId = $this->getTreeRootConversationIdForToolCall();
        if ($treeRootConversationId === null) {
            return null;
        }
        $callingConversation = $this->conversation;
        if ($callingConversation instanceof AIConversation && (int)($callingConversation->id ?? 0) === (int)$treeRootConversationId) {
            return $callingConversation;
        }
        return null;
    }

    /**
     * The account a tool reads and writes for: the OWNER of the conversation this call runs in (a delegation child
     * carries its root's account), else `$authAccountId` — a call without a conversation (the HTTP-MCP path, an
     * eval-harness call). A tool scopes its rows on this account as a query filter, never through the read rights alone:
     * those are lifted inside many service paths of a turn, and the auth account is not always the owner (an admin
     * driving the conversation). Null when neither names an account.
     */
    public function getConversationOwnerAccountIdOrAuthAccountId(?int $authAccountId): ?int
    {
        $ownerAccountId = (int)($this->conversation->accountId ?? $this->conversationOwnerAccountId ?? $authAccountId ?? 0);
        return $ownerAccountId > 0 ? $ownerAccountId : null;
    }

    /**
     * The further drive mounts a store keeps writable in an evaluation case's workspace (the conversation's
     * {@see \DDD\Domain\AI\Entities\Conversations\Messages\RunSettings::$writableMountNamePatterns}): patterns of mount
     * names or space keys, `*` as wildcard; empty outside such a case or when the case names none.
     *
     * @return string[]
     */
    public function getWritableMountNamePatterns(): array
    {
        if ($this->workspaceKey === null || $this->conversation === null || !isset($this->conversation->runSettings)) {
            return [];
        }
        return $this->conversation->runSettings->writableMountNamePatterns;
    }

    /**
     * Whether a mount name or space key matches one of the case's `writableMounts` patterns
     * ({@see getWritableMountNamePatterns()})
     *
     * @param string ...$mountNamesOrSpaceKeys the mount's name and its space key; an empty one is skipped
     * @return bool
     */
    public function isMountWritableInEvalWorkspace(string ...$mountNamesOrSpaceKeys): bool
    {
        foreach ($this->getWritableMountNamePatterns() as $pattern) {
            foreach ($mountNamesOrSpaceKeys as $mountNameOrSpaceKey) {
                if ($mountNameOrSpaceKey !== '' && fnmatch($pattern, $mountNameOrSpaceKey, FNM_CASEFOLD)) {
                    return true;
                }
            }
        }
        return false;
    }

}
