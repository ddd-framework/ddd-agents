<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Widgets\ShownConversationWidgets;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetOrigin;
use DDD\Domain\AI\Entities\Conversations\Widgets\MailDraftPreviewConversationWidget;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use ArrayObject;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentDecisionResult;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentDialogue;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentUse;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentMandateCoverage;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStep;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStepDecision;
use DDD\Domain\AI\Services\Mandates\AgentMandatesService;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentDialogueLine;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\AskOwnerTool;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Widgets\OwnerQuestionConversationWidget;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Exceptions\Conversations\OwnerConsentMissingException;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentDecisions;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentOwnerConsentDecision;
use DDD\Domain\AI\Repo\Argus\Conversations\Decisions\ArgusAgentOwnerOrderDecision;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerOrderJudgement;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatStepCardsService;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionContextSettings;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\TurnEvents\AIConversationTurnEventsService;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionCallOutcome;
use DDD\Domain\AI\Services\Decisions\AgentDecisionCallsService;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonValueKind;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * The owner-consent check: the one place a tool asks whether the owner explicitly agreed to the step
 * it is about to take. FAIL-CLOSED — every path that is not a decision model's answer above the threshold is NOT a
 * consent, the site `off` included (after the switch there is no deterministic fallback, and the row kill switch
 * does not lift the gate). The order: no agent provenance → ungated (HTTP MCP and the harness's direct calls); a delegation child → refused (only the root can ask the owner); the site mode; a live owner; the
 * dialogue; the decision (through the one runner, {@see AgentDecisionCallsService::runDecisionBatch()}). Every checked
 * call writes one turn event (site `ownerConsent`).
 *
 * Only the site mode `on` decides. Obtained via `DDDService::instance()->getService(OwnerConsentsService::class)`.
 */
class OwnerConsentsService extends Service
{
    /** @var string The working-state key of the records by `<tool>:<owner row>` ({@see OwnerConsentUse::getKey()}) */
    protected const string USES_KEY = 'ownerConsentUses';

    /** @var string The working-state key of the tools' windows by tool name */
    protected const string WINDOWS_KEY = 'ownerConsentWindows';

    /** @var string The working-state key of the tools' refusal floors by tool name */
    protected const string REFUSED_THROUGH_KEY = 'ownerConsentRefusedThrough';

    /** @var string The SQL of the stored working state in the statements of this service */
    protected const string WORKING_STATE_COLUMN_SQL = '`agentWorkingState`';

    /** @var string The kind of step on the turn event of a typed agreement to a stored step (telemetry) */
    public const string TYPED_AGREEMENT_ACTION_KIND = 'typedAgreementToStoredStep';

    /**
     * @var string The WIDGET line of a stored step's card in the dialogue of a typed agreement (`%s` = the step's target
     *     line, then its consequence line): what the owner saw above the button
     */
    public const string STEP_CARD_LINE = 'step card shown to the owner, with a button that carries it out: %s — what follows: %s · buttons: Run | Discard';

    /**
     * @var int The stored rows read right before the owner's message of a typed agreement when the turn did not load
     *     them (a compacted conversation loads only the rows above its cover edge): enough for the agent's text the owner
     *     answered and a question widget in between ({@see findTypedAgreementDialogueMessages()}); each line is cut by
     *     the decision's own line limits
     */
    public const int TYPED_AGREEMENT_PRECEDING_ROWS = 12;

    /**
     * @var int The longest owner message the owner-order decision judges: a longer one is mostly pasted text (a mail, a
     *     ticket), where an order may stand in someone else's words; the step then asks as before
     */
    public const int MAXIMUM_OWNER_ORDER_CHARACTERS = 1500;

    /** Why the owner's message of this turn was not judged as an order ({@see findOwnerOrderSkipReason()}) */
    public const string OWNER_ORDER_SKIP_SETTING_OFF = 'settingOff';
    public const string OWNER_ORDER_SKIP_TOOL_OPTED_OUT = 'toolOptedOut';
    public const string OWNER_ORDER_SKIP_STEP_OPTED_OUT = 'stepOptedOut';
    public const string OWNER_ORDER_SKIP_CLICK_ONLY = 'clickOnly';
    public const string OWNER_ORDER_SKIP_CONVERSATION_NOT_OPEN = 'conversationNotOpen';
    public const string OWNER_ORDER_SKIP_NOT_OWNER_MESSAGE = 'notOwnerMessage';
    public const string OWNER_ORDER_SKIP_ALREADY_DECIDED = 'alreadyDecided';
    public const string OWNER_ORDER_SKIP_OWNER_MESSAGE_EMPTY = 'ownerMessageEmpty';
    public const string OWNER_ORDER_SKIP_OWNER_MESSAGE_TOO_LONG = 'ownerMessageTooLong';
    public const string OWNER_ORDER_SKIP_WRITTEN_BY_PLATFORM = 'writtenByPlatform';
    public const string OWNER_ORDER_SKIP_VOICE_TRANSCRIPT = 'voiceTranscript';
    public const string OWNER_ORDER_SKIP_SECURITY_FILTERED = 'securityFiltered';
    public const string OWNER_ORDER_SKIP_CHECK_FAILED = 'checkFailed';

    /**
     * The owner-consent step of a tool's write in one call: the tool's window and refusal floor are
     * read from the row, the decision model judges the owner rows after them, a decided refusal raises the floor,
     * and a consent is reserved for this call in one guarded statement. UNGATED (no provenance, a harness call) and
     * RESERVED allow the write; NOT_RESERVED does not — its {@see OwnerConsentReservation::buildModelFacingText()} is
     * what the model reads. Any failure in here is NOT_RESERVED (fail closed); a lost run claim still stops the turn.
     *
     * Call it AFTER the domain's own refusals that cost nothing (unknown ids, the build admission, the geocode) — a
     * refusal recorded for a call the domain refuses anyway would use up the owner's answer.
     *
     * @throws AgentRunClaimLostException
     */
    public function reserveOwnerConsentForStep(?AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): OwnerConsentReservation
    {
        $reservation = $this->findOwnerConsentReservationForStep($callProvenance, $request);
        if ($callProvenance !== null && $reservation->isConsentedByOwnerOrder()) {
            // the write runs on the owner's order of this turn: the agent reports it with the records afterwards
            $callProvenance->isWriteConsentedByOwnerOrder = true;
        }
        if (!$reservation->isWriteAllowed() && $callProvenance !== null && !$reservation->isRefusedWithoutOwnerQuestion()) {
            // the call's write was held: the answer contract asks for the confirmation, never reports it as done
            $callProvenance->isWriteHeldForOwnerConsent = true;
            // a stored step: its widget asks, the chat adds no approval card of its own
            $callProvenance->isWriteAwaitingOwnerClick = $reservation->isAwaitingOwnerClick();
        }
        return $reservation;
    }

    /**
     * The decision and reservation of {@see reserveOwnerConsentForStep()}, without marking the call.
     *
     * @throws AgentRunClaimLostException
     */
    protected function findOwnerConsentReservationForStep(?AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): OwnerConsentReservation
    {
        $verdict = OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_ERROR);
        try {
            if ($this->isClickedStepChanged($callProvenance, $request)) {
                return OwnerConsentReservation::notReserved($request, OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_STEP_CHANGED_SINCE_SHOWN));
            }
            // a step only the owner's click confirms: no standing mandate replaces that click
            $mandateVerdict = $request->confirmsInDirectMessage ? null : $this->findMandateVerdictForStep($callProvenance, $request);
            if ($mandateVerdict !== null) {
                return $mandateVerdict->consented
                    ? OwnerConsentReservation::coveredByMandate($request, $mandateVerdict)
                    : OwnerConsentReservation::notReserved($request, $mandateVerdict);
            }
            $conversation = $callProvenance?->conversation;
            $windowStart = $conversation instanceof AIConversation ? $this->findOwnerConsentWindowStart($conversation, $request->toolName) : -1;
            $refusedThrough = $conversation instanceof AIConversation ? $this->findOwnerConsentRefusedThrough($conversation, $request->toolName) : -1;
            $verdict = $this->runConsentCheck($callProvenance, $request, max($windowStart, $refusedThrough));
            if ($verdict->decidedBy === OwnerConsentVerdict::DECIDED_BY_UNGATED) {
                return OwnerConsentReservation::ungated($request, $verdict);
            }
            $toolCallId = $callProvenance?->toolCallId;
            if (!$conversation instanceof AIConversation || $verdict->decidedBy !== OwnerConsentVerdict::DECIDED_BY_DECISION_MODEL
                || $verdict->consentingOwnerMessageIndex === null
            ) {
                return OwnerConsentReservation::notReserved($request, $verdict);
            }
            if ($verdict->isConsentedByOwnerOrder()) {
                return $this->reserveOwnerOrderForCall($conversation, $request, $verdict, $toolCallId);
            }
            if (!isset($conversation->id)) {
                // a transient conversation (an eval run) has no row to record the use on: the yes is decided and the
                // step may run, but it is not single-use there
                return $verdict->consented && $toolCallId !== null
                    ? OwnerConsentReservation::reserved($request, $verdict, OwnerConsentUse::reservedFor($request, $verdict->consentingOwnerMessageIndex, $windowStart, $toolCallId))
                    : OwnerConsentReservation::notReserved($request, $verdict);
            }
            $runToken = $this->runClaimsService()->getRunTokenClaimedInThisProcess($conversation);
            if (!$verdict->consented) {
                $this->recordOwnerConsentRefusal($conversation, OwnerConsentUse::refusedFor($request, $verdict->consentingOwnerMessageIndex, $windowStart, $toolCallId), $runToken);
                return OwnerConsentReservation::notReserved($request, $verdict);
            }
            if ($toolCallId === null) {
                return OwnerConsentReservation::notReserved($request, OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_ERROR, $verdict->consentingOwnerMessageIndex));
            }
            $reservedUse = OwnerConsentUse::reservedFor($request, $verdict->consentingOwnerMessageIndex, $windowStart, $toolCallId);
            return $this->recordOwnerConsentReservation($conversation, $reservedUse, $runToken)
                ? OwnerConsentReservation::reserved($request, $verdict, $reservedUse)
                : OwnerConsentReservation::notReserved($request, $verdict);
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable $reservationError) {
            DDDService::instance()->getLogger()->warning('[OwnerConsent] reservation failed', ['tool' => $request->toolName, 'reason' => $reservationError::class . ': ' . mb_substr($reservationError->getMessage(), 0, 200)]);
            return OwnerConsentReservation::notReserved($request, $verdict->consented ? OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_ERROR) : $verdict);
        }
    }

    /**
     * Whether the owner's click runs a stored step that the tool, building its consent request again from what it loads
     * now, describes differently than the step the owner saw (another target key, target or consequence line — the
     * record changed in the meantime). Then the step does not run: the request as it reads now goes on the call
     * ({@see AgentToolCallProvenance::$changedStepConsentRequest}) and the step is shown anew. A step stored before its
     * lines were hashed is compared by its arguments only (the content hash of the click).
     */
    protected function isClickedStepChanged(?AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): bool
    {
        if ($callProvenance?->stepConfirmationId === null) {
            return false;
        }
        $clickedStep = $this->findClickedStep($callProvenance->stepConfirmationId);
        $storedLinesHash = $clickedStep?->linesHash ?? null;
        $clickedStepConversationId = isset($clickedStep->aiConversationId) ? (int)$clickedStep->aiConversationId : null;
        if ($storedLinesHash === null || $storedLinesHash === AgentStepConfirmation::computeLinesHash($request, $clickedStepConversationId)) {
            return false;
        }
        $callProvenance->changedStepConsentRequest = $request;
        return true;
    }

    /** The stored step the owner's click runs */
    protected function findClickedStep(int $stepConfirmationId): ?AgentStepConfirmation
    {
        /** @var AgentStepConfirmationsService $agentStepConfirmationsService */
        $agentStepConfirmationsService = DDDService::instance()->getService(AgentStepConfirmationsService::class);
        return $agentStepConfirmationsService->findIgnoringRights($stepConfirmationId);
    }

    /**
     * The verdict of a standing mandate over the step, or null when no mandate decides it (the tool declares no covering
     * action class, no standing mandate is active, or the host says it does not apply to this call): then the consent
     * step runs as without a mandate. A covered step and a step the host refused under the mandate write one turn event
     * of site `ownerConsent` (`decidedBy` `mandate` / `mandate:refused`, the mandate's id and class).
     *
     * @throws AgentRunClaimLostException
     */
    protected function findMandateVerdictForStep(?AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): ?OwnerConsentVerdict
    {
        $actionClass = $callProvenance?->ownerConsentCoveringMandateActionClass;
        $conversation = $callProvenance?->conversation;
        // a conversation without an id (a transient eval run) is covered like a stored one: the account is its owner's
        if ($actionClass === null || $callProvenance->isEvalHarnessCall || !$conversation instanceof AIConversation) {
            return null;
        }
        $startedAt = hrtime(true);
        // an owner-absent run of a managed schedule: its approved order decides, never the account's mandates
        $scheduleStepDecision = $this->decideScheduleStepForConsent($callProvenance, $request, $actionClass);
        if ($scheduleStepDecision->isNotCovered()) {
            $verdict = OwnerConsentVerdict::notCoveredByOrder($actionClass, $scheduleStepDecision->orderMandateId, $scheduleStepDecision->reason);
            $this->recordTurnEvent($conversation, $request, $verdict, null, null, (int)round((hrtime(true) - $startedAt) / 1e6));
            return $verdict;
        }
        $agentMandate = $scheduleStepDecision->isCovered()
            ? ($scheduleStepDecision->coveringMandate ?? $this->findOrderPermissionRow((int)$scheduleStepDecision->mandateId))
            : $this->findStandingMandateCoveringStep($callProvenance, $actionClass);
        if ($agentMandate === null || !isset($agentMandate->id)) {
            return null;
        }
        $ownerConsentMandateCoverage = $this->decideMandateCoverage($agentMandate, $callProvenance, $request);
        if ($ownerConsentMandateCoverage->outcome === OwnerConsentMandateCoverage::OUTCOME_NOT_APPLICABLE) {
            return null;
        }
        $verdict = $ownerConsentMandateCoverage->outcome === OwnerConsentMandateCoverage::OUTCOME_REFUSED
            ? OwnerConsentVerdict::refusedUnderMandate((int)$agentMandate->id, $actionClass, (string)$ownerConsentMandateCoverage->reasonForTheModel)
            : OwnerConsentVerdict::coveredByMandate((int)$agentMandate->id, $actionClass);
        $this->recordTurnEvent($conversation, $request, $verdict, null, null, (int)round((hrtime(true) - $startedAt) / 1e6));
        return $verdict;
    }

    /**
     * The schedule gate for a consent step ({@see AgentMandatesService::decideScheduleStep()}): the tool's covering
     * action class and its arguments (a host's constraints of its own classes read them).
     */
    protected function decideScheduleStepForConsent(AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request, string $actionClass): AgentMandateStepDecision
    {
        if ($callProvenance->scheduleId === null) {
            return AgentMandateStepDecision::notApplicable('no scheduled run');
        }
        /** @var AgentMandatesService $agentMandatesService */
        $agentMandatesService = DDDService::instance()->getService(AgentMandatesService::class);
        return $agentMandatesService->decideScheduleStep($callProvenance, $this->buildScheduleStepForConsent($callProvenance, $request, $actionClass));
    }

    /**
     * The step of a consent site as the permission rows of an order see it: the tool's covering action class and its
     * arguments. An application whose constraints classes bound its own action classes by facts the arguments do not
     * carry (the tickets of a support write, the moment the run started) builds a subclass of
     * {@see AgentMandateStep} with those facts here (a same-path subclass of this service).
     */
    protected function buildScheduleStepForConsent(AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request, string $actionClass): AgentMandateStep
    {
        return AgentMandateStep::forToolCall($actionClass, $request->toolName, $callProvenance->toolArguments ?? []);
    }

    /** The permission row of an order that covered a step, read without the entity rights (the run's gate decided). */
    protected function findOrderPermissionRow(int $mandateId): ?AgentMandate
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentMandate = AgentMandate::getService()->find($mandateId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentMandate instanceof AgentMandate ? $agentMandate : null;
    }

    /**
     * The STANDING mandate (TIME_WINDOW or UNLIMITED, active and currently valid) of the action class for the
     * conversation's account and its space (or account-wide), null when none. A ONE_INSTRUCTION mandate never covers a
     * consent step: it is granted from the same dialogue the consent step reads, so it would replace the owner's yes to
     * THIS step by a yes to the request. Read live on every call: a revoked or expired mandate no longer covers — also in
     * a scheduled run that started under it.
     */
    protected function findStandingMandateCoveringStep(AgentToolCallProvenance $callProvenance, string $actionClass): ?AgentMandate
    {
        $accountId = $callProvenance->getConversationOwnerAccountIdOrAuthAccountId(null);
        if ($accountId === null) {
            return null;
        }
        /** @var AgentMandatesService $agentMandatesService */
        $agentMandatesService = DDDService::instance()->getService(AgentMandatesService::class);
        $agentMandate = $agentMandatesService->findActiveMandateFor($accountId, $callProvenance->agentSpace, $actionClass);
        return $agentMandate !== null && !$agentMandate->hasOneInstructionScope() ? $agentMandate : null;
    }

    /**
     * Whether the standing mandate covers THIS call — the host's hook (a same-path subclass of this service). The
     * default covers every call of the tool. A host narrows it to a context (a purpose, a scheduled run, an argument
     * such as a ticket id: {@see AgentToolCallProvenance::$toolArguments}) with
     * {@see OwnerConsentMandateCoverage::notApplicable()} — the step then asks the owner as without a mandate — and refuses
     * a single case (unsure, a trigger) with {@see OwnerConsentMandateCoverage::refused()}: nothing runs and the model
     * reads the reason (say what to do instead, for example mark the case for a person).
     */
    protected function decideMandateCoverage(
        AgentMandate $agentMandate,
        AgentToolCallProvenance $callProvenance,
        OwnerConsentRequest $request
    ): OwnerConsentMandateCoverage {
        return OwnerConsentMandateCoverage::covered();
    }

    /**
     * {@see reserveOwnerConsentForStep()} for a tool that answers a missing consent as a gate refusal: throws
     * {@see OwnerConsentMissingException} (the model-facing text as its message) unless the write is allowed.
     *
     * @throws OwnerConsentMissingException
     * @throws AgentRunClaimLostException
     */
    public function requireOwnerConsentForStep(?AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): OwnerConsentReservation
    {
        $reservation = $this->reserveOwnerConsentForStep($callProvenance, $request);
        if (!$reservation->isWriteAllowed()) {
            throw new OwnerConsentMissingException($reservation->buildModelFacingText());
        }
        return $reservation;
    }

    /**
     * The write went through — or its outcome is unknown: the owner row never authorises the tool again. Nothing to do for
     * an ungated call.
     *
     * @throws AgentRunClaimLostException
     */
    public function markConsentUsed(?AgentToolCallProvenance $callProvenance, OwnerConsentReservation $reservation): void
    {
        $conversation = $callProvenance?->conversation;
        if ($reservation->reservedUse !== null && $conversation instanceof AIConversation && isset($conversation->id)) {
            $this->markOwnerConsentUseUsed($conversation, $reservation->reservedUse, $this->runClaimsService()->getRunTokenClaimedInThisProcess($conversation));
        }
    }

    /**
     * The write reported that it changed nothing: the same owner row may authorise the retry. Nothing to
     * do for an ungated call.
     *
     * @throws AgentRunClaimLostException
     */
    public function releaseConsent(?AgentToolCallProvenance $callProvenance, OwnerConsentReservation $reservation): void
    {
        $conversation = $callProvenance?->conversation;
        if ($reservation->reservedUse !== null && $conversation instanceof AIConversation && isset($conversation->id)) {
            $this->releaseOwnerConsentUse($conversation, $reservation->reservedUse, $this->runClaimsService()->getRunTokenClaimedInThisProcess($conversation));
        }
    }

    /**
     * The tool's owner-consent WINDOW as stored: the newest owner row a reservation or use of the tool
     * was recorded at, -1 when none — the value a reservation is guarded on ({@see recordOwnerConsentReservation()}).
     * Read from the row, never from a loaded copy. A wrong value can only narrow what a reservation may record: the
     * reservation is guarded on the stored window and the refusal floor, so a value read too low fails there.
     */
    public function findOwnerConsentWindowStart(AIConversation $conversation, string $toolName): int
    {
        return $this->findOwnerConsentWorkingStateNumber($conversation, self::buildWindowPath(), $toolName);
    }

    /**
     * The newest owner row the decision model REFUSED for the tool, -1 when none — a floor that only rises: no
     * reservation records at or below it, and a release never lowers it.
     */
    public function findOwnerConsentRefusedThrough(AIConversation $conversation, string $toolName): int
    {
        return $this->findOwnerConsentWorkingStateNumber($conversation, self::buildRefusedThroughPath(), $toolName);
    }

    /**
     * The number stored at `$toolPath` (a path whose last segment is the bound `:toolName`) for `$toolName`, -1 when
     * none.
     *
     * @throws \InvalidArgumentException when `$toolName` is no tool name
     */
    protected function findOwnerConsentWorkingStateNumber(AIConversation $conversation, JsonPath $toolPath, string $toolName): int
    {
        if (!isset($conversation->id)) {
            return -1;
        }
        $number = EntityManagerFactory::getInstance()->getConnection()->fetchOne(
            'SELECT ' . EntityManagerFactory::getDialect()->jsonInt(self::WORKING_STATE_COLUMN_SQL, $toolPath)
            . ' FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` = :id',
            ['toolName' => OwnerConsentUse::requireToolName($toolName), 'id' => $conversation->id]
        );
        return is_numeric($number) ? (int)$number : -1;
    }

    /** The path of a tool's window; its last segment is the bound `:toolName`. */
    protected static function buildWindowPath(): JsonPath
    {
        return JsonPath::fromKeys(self::WINDOWS_KEY)->withParameter(':toolName');
    }

    /** The path of a tool's refusal floor; its last segment is the bound `:toolName`. */
    protected static function buildRefusedThroughPath(): JsonPath
    {
        return JsonPath::fromKeys(self::REFUSED_THROUGH_KEY)->withParameter(':toolName');
    }

    /** The path of one record; its last segment is the bound `:useKey` ({@see OwnerConsentUse::getKey()}). */
    protected static function buildUsePath(): JsonPath
    {
        return JsonPath::fromKeys(self::USES_KEY)->withParameter(':useKey');
    }

    /** The SQL of the window of the bound `:toolName` as a whole number; NULL when none is stored. */
    protected static function buildStoredWindowSql(): string
    {
        return EntityManagerFactory::getDialect()->jsonInt(self::WORKING_STATE_COLUMN_SQL, self::buildWindowPath());
    }

    /** The SQL of the refusal floor of the bound `:toolName`, -1 when none is stored. */
    protected static function buildStoredRefusedThroughOrMinusOneSql(): string
    {
        return 'COALESCE(' . EntityManagerFactory::getDialect()->jsonInt(self::WORKING_STATE_COLUMN_SQL, self::buildRefusedThroughPath()) . ', -1)';
    }

    /** The SQL of "no record is stored under the bound `:useKey`" (a missing path, also in a NULL column). */
    protected static function buildUseIsNotStoredSql(): string
    {
        return EntityManagerFactory::getDialect()->jsonType(self::WORKING_STATE_COLUMN_SQL, self::buildUsePath()) . ' IS NULL';
    }

    /**
     * The tool name and the record key of `$ownerConsentUse` as the bound parameters `:toolName` and `:useKey`.
     *
     * @return array<string, string>
     * @throws \InvalidArgumentException when the tool name is no tool name
     */
    protected static function buildToolNameAndUseKeyParameters(OwnerConsentUse $ownerConsentUse): array
    {
        return ['toolName' => OwnerConsentUse::requireToolName($ownerConsentUse->toolName), 'useKey' => $ownerConsentUse->getKey()];
    }

    /**
     * Reserves an owner consent for one write in ONE guarded statement: only while the tool's
     * window is still the one the decision read ({@see OwnerConsentUse::$windowStart}), the owner row lies above the
     * refusal floor, and no record of the same row exists — a stale window, a second call on the same row, forked calls
     * and a refused row cannot reserve. The window moves to the reserved row in the same statement. True = reserved.
     * Token-fenced: under a held claim a lost claim throws.
     *
     * @throws AgentRunClaimLostException
     */
    public function recordOwnerConsentReservation(AIConversation $conversation, OwnerConsentUse $reservedUse, ?string $runToken): bool
    {
        if (!isset($conversation->id) || $reservedUse->ownerMessageIndex <= $reservedUse->windowStart || $reservedUse->toolCallId === null) {
            return false;
        }
        // the window always moves (the owner row lies above it) and the record is new: a matched row is a changed row
        $reserved = $this->executeOwnerConsentStatement(
            $conversation,
            EntityManagerFactory::getDialect()->jsonUpdate(self::WORKING_STATE_COLUMN_SQL)->mergePatch(':slice')->toSql(),
            [
                'slice' => (string)json_encode([
                    self::USES_KEY => [$reservedUse->getKey() => $reservedUse->toRepositoryArray()],
                    self::WINDOWS_KEY => [$reservedUse->toolName => $reservedUse->ownerMessageIndex],
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ],
            'COALESCE(' . self::buildStoredWindowSql() . ', -1) = :windowStart'
            . ' AND ' . self::buildStoredRefusedThroughOrMinusOneSql() . ' < :ownerMessageIndex'
            . ' AND ' . self::buildUseIsNotStoredSql(),
            self::buildToolNameAndUseKeyParameters($reservedUse) + [
                'windowStart' => $reservedUse->windowStart,
                'ownerMessageIndex' => $reservedUse->ownerMessageIndex,
            ],
            $runToken
        );
        if ($reserved) {
            $conversation->getOrCreateAgentWorkingState()->getOrCreateOwnerConsentUses()->replaceUse($reservedUse);
        }
        return $reserved;
    }

    /**
     * The reservation of a step the owner ordered in the message of this turn: one use per tool, owner row and TARGET
     * ({@see OwnerConsentUse::reservedForOwnerOrder()}), recorded without moving the tool's window — the same order may
     * name several records, one call each, but each target runs once on it. A transient conversation (an eval run) has
     * no row: the step may run, not single-use there. A target the order already ran answers
     * {@see OwnerConsentVerdict::FAILURE_ORDER_ALREADY_USED}.
     *
     * @throws AgentRunClaimLostException
     */
    protected function reserveOwnerOrderForCall(AIConversation $conversation, OwnerConsentRequest $request, OwnerConsentVerdict $verdict, ?string $toolCallId): OwnerConsentReservation
    {
        $ownerMessageIndex = (int)$verdict->consentingOwnerMessageIndex;
        if ($toolCallId === null) {
            return OwnerConsentReservation::notReserved($request, OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_ERROR, $ownerMessageIndex));
        }
        $reservedUse = OwnerConsentUse::reservedForOwnerOrder($request, $ownerMessageIndex, $toolCallId);
        if (!isset($conversation->id)) {
            return OwnerConsentReservation::reserved($request, $verdict, $reservedUse);
        }
        return $this->recordOwnerOrderReservation($conversation, $reservedUse, $this->runClaimsService()->getRunTokenClaimedInThisProcess($conversation))
            ? OwnerConsentReservation::reserved($request, $verdict, $reservedUse)
            : OwnerConsentReservation::notReserved($request, OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_ORDER_ALREADY_USED, $ownerMessageIndex));
    }

    /**
     * Reserves a use of the owner's ORDER in ONE guarded statement: only while the owner row lies above the tool's
     * refusal floor and no record of the same tool, row and target exists. The tool's window does NOT move (a further
     * call of the same order on another target is judged on the same row). True = reserved. Token-fenced like every
     * owner-consent record.
     *
     * @throws AgentRunClaimLostException
     */
    public function recordOwnerOrderReservation(AIConversation $conversation, OwnerConsentUse $reservedUse, ?string $runToken): bool
    {
        if (!isset($conversation->id) || !$reservedUse->isOwnerOrderUse() || $reservedUse->toolCallId === null) {
            return false;
        }
        $reserved = $this->executeOwnerConsentStatement(
            $conversation,
            EntityManagerFactory::getDialect()->jsonUpdate(self::WORKING_STATE_COLUMN_SQL)->mergePatch(':slice')->toSql(),
            [
                'slice' => (string)json_encode([
                    self::USES_KEY => [$reservedUse->getKey() => $reservedUse->toRepositoryArray()],
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ],
            self::buildStoredRefusedThroughOrMinusOneSql() . ' < :ownerMessageIndex AND ' . self::buildUseIsNotStoredSql(),
            self::buildToolNameAndUseKeyParameters($reservedUse) + ['ownerMessageIndex' => $reservedUse->ownerMessageIndex],
            $runToken
        );
        if ($reserved) {
            $conversation->getOrCreateAgentWorkingState()->getOrCreateOwnerConsentUses()->replaceUse($reservedUse);
        }
        return $reserved;
    }

    /**
     * Records a decision-model REFUSAL of the tool on owner rows up to `$refusedUse->ownerMessageIndex`: the
     * refusal floor rises to that row (GREATEST — never lowered, not even by a release racing it), so the next decision
     * reads only the rows after it and no reservation can use them. Independent of the window and of a reservation of
     * the same row: neither can make the refusal disappear. True when the row changed (the floor rose or the entry was
     * added): the statement matches only a row it changes, so the answer is the same on MariaDB (changed rows) and on
     * PostgreSQL (matched rows).
     *
     * @throws AgentRunClaimLostException
     */
    public function recordOwnerConsentRefusal(AIConversation $conversation, OwnerConsentUse $refusedUse, ?string $runToken): bool
    {
        // the floor ALWAYS rises — also when a reservation holds the same owner row (a refused row must never authorise,
        // whatever happens to that reservation); the REFUSED entry is added only where the key is free. The merged
        // slice names the floors' object, so the floor of the tool has its parent before it is set.
        $recorded = $this->executeOwnerConsentStatement(
            $conversation,
            EntityManagerFactory::getDialect()->jsonUpdate(self::WORKING_STATE_COLUMN_SQL)
                ->mergePatch('CASE WHEN ' . self::buildUseIsNotStoredSql() . ' THEN :sliceWithRecord ELSE :sliceWithoutRecord END')
                ->set(self::buildRefusedThroughPath(), 'GREATEST(' . self::buildStoredRefusedThroughOrMinusOneSql() . ', :ownerMessageIndex)', JsonValueKind::NUMBER)
                ->toSql(),
            [
                'sliceWithRecord' => (string)json_encode([
                    self::USES_KEY => [$refusedUse->getKey() => $refusedUse->toRepositoryArray()],
                    self::REFUSED_THROUGH_KEY => (object)[],
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'sliceWithoutRecord' => (string)json_encode([self::REFUSED_THROUGH_KEY => (object)[]], JSON_UNESCAPED_SLASHES),
                'ownerMessageIndex' => $refusedUse->ownerMessageIndex,
            ],
            // nothing to change: the entry is stored and the floor is at or above the row already
            '(' . self::buildUseIsNotStoredSql() . ' OR ' . self::buildStoredRefusedThroughOrMinusOneSql() . ' < :ownerMessageIndex)',
            self::buildToolNameAndUseKeyParameters($refusedUse),
            $runToken
        );
        if ($recorded) {
            $conversation->getOrCreateAgentWorkingState()->getOrCreateOwnerConsentUses()->replaceUse($refusedUse);
        }
        return $recorded;
    }

    /**
     * Marks a RESERVED use USED — the write went through, or its outcome is unknown: the owner row never authorises the
     * tool again. Guarded on the record still being RESERVED by the same tool call.
     *
     * @throws AgentRunClaimLostException
     */
    public function markOwnerConsentUseUsed(AIConversation $conversation, OwnerConsentUse $reservedUse, ?string $runToken): bool
    {
        $usedUse = $reservedUse->withState(OwnerConsentUse::STATE_USED);
        $marked = $this->executeOwnerConsentStatement(
            $conversation,
            EntityManagerFactory::getDialect()->jsonUpdate(self::WORKING_STATE_COLUMN_SQL)->mergePatch(':slice')->toSql(),
            ['slice' => (string)json_encode([self::USES_KEY => [$reservedUse->getKey() => $usedUse->toRepositoryArray()]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)],
            self::buildOwnerConsentReservedByTheCallGuard(),
            $this->buildOwnerConsentReservationParameters($reservedUse),
            $runToken
        );
        if ($marked) {
            $conversation->getOrCreateAgentWorkingState()->getOrCreateOwnerConsentUses()->replaceUse($usedUse);
        }
        return $marked;
    }

    /**
     * Releases a RESERVED use — the write reported that it changed nothing: the record goes, and while the tool's window
     * still stands on the released row it returns to the window the reservation STORED, so the same owner row authorises
     * the retry. A window a later record moved stays; the refusal floor is never touched. Guarded on the record still
     * being RESERVED by the same tool call.
     *
     * @throws AgentRunClaimLostException
     */
    public function releaseOwnerConsentUse(AIConversation $conversation, OwnerConsentUse $reservedUse, ?string $runToken): bool
    {
        $sqlDialect = EntityManagerFactory::getDialect();
        if ($reservedUse->isOwnerOrderUse()) {
            // a use of the owner's order moved no window: only the record goes, the same order may run the target again
            $released = $this->executeOwnerConsentStatement(
                $conversation,
                $sqlDialect->jsonUpdate(self::WORKING_STATE_COLUMN_SQL)->remove(self::buildUsePath())->toSql(),
                [],
                self::buildOwnerConsentReservedByTheCallGuard(),
                $this->buildOwnerConsentReservationParameters($reservedUse),
                $runToken
            );
            if ($released) {
                $conversation->getOrCreateAgentWorkingState()->getOrCreateOwnerConsentUses()->removeUseWithKey($reservedUse->getKey());
            }
            return $released;
        }
        $storedWindowSql = self::buildStoredWindowSql();
        // the record is removed, so a matched row is a changed row
        $released = $this->executeOwnerConsentStatement(
            $conversation,
            $sqlDialect->jsonUpdate(self::WORKING_STATE_COLUMN_SQL)
                ->set(
                    self::buildWindowPath(),
                    'CASE WHEN ' . $storedWindowSql . ' = ' . $sqlDialect->jsonInt(self::WORKING_STATE_COLUMN_SQL, self::buildUsePath()->withKey('ownerMessageIndex'))
                    . ' THEN ' . $sqlDialect->jsonInt(self::WORKING_STATE_COLUMN_SQL, self::buildUsePath()->withKey('windowStart'))
                    . ' ELSE ' . $storedWindowSql . ' END',
                    JsonValueKind::NUMBER
                )
                ->remove(self::buildUsePath())
                ->toSql(),
            ['toolName' => OwnerConsentUse::requireToolName($reservedUse->toolName)],
            self::buildOwnerConsentReservedByTheCallGuard(),
            $this->buildOwnerConsentReservationParameters($reservedUse),
            $runToken
        );
        if ($released) {
            $conversation->getOrCreateAgentWorkingState()->getOrCreateOwnerConsentUses()->removeUseWithKey($reservedUse->getKey());
        }
        return $released;
    }

    /** The guard of a use's conclusion: the record under the bound `:useKey` is still RESERVED, by the same tool call. */
    protected static function buildOwnerConsentReservedByTheCallGuard(): string
    {
        $sqlDialect = EntityManagerFactory::getDialect();
        return $sqlDialect->jsonText(self::WORKING_STATE_COLUMN_SQL, self::buildUsePath()->withKey('state')) . ' = :reserved'
            . ' AND ' . $sqlDialect->jsonText(self::WORKING_STATE_COLUMN_SQL, self::buildUsePath()->withKey('toolCallId')) . ' = :toolCallId';
    }

    /**
     * The parameters of {@see buildOwnerConsentReservedByTheCallGuard()}, the record key `:useKey` included.
     *
     * @return array<string, string>
     */
    protected function buildOwnerConsentReservationParameters(OwnerConsentUse $reservedUse): array
    {
        return [
            'useKey' => $reservedUse->getKey(),
            'reserved' => OwnerConsentUse::STATE_RESERVED,
            'toolCallId' => (string)$reservedUse->toolCallId,
        ];
    }

    /**
     * One guarded write of the owner-consent keys: `SET agentWorkingState = <$newStateExpression>` where the row matches
     * `$guard`; true when it matched and changed. A guard matches only a row the expression changes, so the count is
     * the same on MariaDB (changed rows) and on PostgreSQL (matched rows). Token-fenced like the other working-state
     * slices.
     *
     * @param array<string, int|string> $expressionParameters
     * @param array<string, int|string> $guardParameters
     * @throws AgentRunClaimLostException
     */
    protected function executeOwnerConsentStatement(
        AIConversation $conversation,
        string $newStateExpression,
        array $expressionParameters,
        string $guard,
        array $guardParameters,
        ?string $runToken
    ): bool {
        if (!isset($conversation->id)) {
            return false;
        }
        $parameters = $expressionParameters + $guardParameters + ['id' => $conversation->id];
        $fenceClause = '';
        if ($runToken !== null) {
            $fenceClause = ' AND `runToken` = :runToken';
            $parameters['runToken'] = $runToken;
        }
        $affectedRows = (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '`'
            . ' SET ' . self::WORKING_STATE_COLUMN_SQL . ' = ' . $newStateExpression
            . ' WHERE `id` = :id AND ' . $guard . $fenceClause,
            $parameters
        );
        if ($affectedRows === 0 && $runToken !== null && !$this->runClaimsService()->holdsRunClaim($conversation, $runToken)) {
            throw new AgentRunClaimLostException('Run-claim lost before an owner-consent record — another worker owns this conversation.');
        }
        return $affectedRows === 1;
    }

    /** The run claim the owner-consent records are fenced on. */
    protected function runClaimsService(): AIConversationRunClaimsService
    {
        /** @var AIConversationRunClaimsService $aIConversationRunClaimsService */
        $aIConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        return $aIConversationRunClaimsService;
    }

    /**
     * Hook: whether a direct call without an agent ({@see AgentToolCallProvenance::$isDirectCallWithoutAgent}: the
     * HTTP-MCP server, executor-direct code, an operator's console call) is ungated because its authenticated caller is
     * the consent-giver. Default yes. A host whose HTTP-MCP clients are other software agents answers no: such a call
     * is then refused (`noConversation`), as there is no dialogue to read a yes from.
     */
    protected function isDirectCallerTheConsentGiver(AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): bool
    {
        return true;
    }

    /**
     * The check itself for {@see reserveOwnerConsentForStep()}. Ungated ONLY for a caller that is the consent-giver
     * itself or no agent: an eval harness step ({@see AgentToolCallProvenance::$isEvalHarnessCall}) and a direct call
     * without an agent ({@see AgentToolCallProvenance::$isDirectCallWithoutAgent}, no conversation). Every other call
     * without a conversation — no provenance at all, or one that names none — is refused (fail-closed); a conversation
     * without an id (a transient eval run) is decided like a stored one, its turn event is not written. Else the
     * decision and one turn event.
     *
     * @throws AgentRunClaimLostException
     */
    protected function runConsentCheck(?AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request, int $afterOwnerMessageIndex): OwnerConsentVerdict
    {
        $conversation = $callProvenance?->conversation;
        if ($callProvenance !== null && ($callProvenance->isEvalHarnessCall
            || ($callProvenance->isDirectCallWithoutAgent && !$conversation instanceof AIConversation
                && $this->isDirectCallerTheConsentGiver($callProvenance, $request)))
        ) {
            return OwnerConsentVerdict::ungated();
        }
        if ($callProvenance === null || !$conversation instanceof AIConversation) {
            return OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_CONVERSATION);
        }
        $startedAt = hrtime(true);
        try {
            $ownerConsentDecisionResult = $this->decide($callProvenance, $conversation, $request, $afterOwnerMessageIndex);
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable $checkError) {
            $this->logCheckFailedInOurCode($checkError);
            $ownerConsentDecisionResult = OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_ERROR));
        }
        $this->recordTurnEvent(
            $conversation,
            $request,
            $ownerConsentDecisionResult->verdict,
            $ownerConsentDecisionResult->dialogue,
            $ownerConsentDecisionResult->callOutcome,
            (int)round((hrtime(true) - $startedAt) / 1e6),
            $ownerConsentDecisionResult
        );
        return $ownerConsentDecisionResult->verdict;
    }

    /**
     * The decision path past the ungated check; the result carries the dialogue and the call outcome for the turn event.
     * Our own error after the dialogue was built is a failed verdict WITH that dialogue (the event counts its lines).
     *
     * @throws AgentRunClaimLostException
     */
    protected function decide(
        AgentToolCallProvenance $callProvenance,
        AIConversation $conversation,
        OwnerConsentRequest $request,
        int $afterOwnerMessageIndex
    ): OwnerConsentDecisionResult {
        if ($conversation->isDelegation()) {
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_DELEGATION_CHILD));
        }
        if ($request->confirmsInDirectMessage) {
            // only the owner's click on the stored step's card confirms it: no decision model, no typed yes
            return OwnerConsentDecisionResult::create($this->holdStepForCardClick($callProvenance, $conversation, $request));
        }
        $decisionModelSettings = AgentDecisionModelSettings::current();
        $siteMode = $decisionModelSettings->siteModeForConversation(AgentDecisionModelSettings::SITE_OWNER_CONSENT, $conversation);
        // only `on` decides — `off` and `shadow` are no consent (there is no other mechanism any more)
        if ($siteMode !== AgentDecisionModelSettings::MODE_ON) {
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_SITE_OFF));
        }
        if (!$conversation->isUserPresentRun() || $conversation->findPurpose()?->usesSynthesizedOwnerText === true) {
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_LIVE_OWNER));
        }
        $messages = $callProvenance->conversationMessages ?? (isset($conversation->messages) ? $conversation->messages : null);
        if (!$messages instanceof AIConversationMessages) {
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_OWNER_ROW));
        }
        // the owner's word: an order of exactly this step in the owner's message of THIS turn is the consent — before a
        // card is stored or a yes is asked for. Below the threshold everything goes on as without it.
        try {
            $ownerOrderSkipReason = $this->findOwnerOrderSkipReason($callProvenance, $conversation, $request, $messages, $afterOwnerMessageIndex);
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable $checkError) {
            // the order check failed in our code: the step asks as without it
            $this->logCheckFailedInOurCode($checkError);
            $ownerOrderSkipReason = static::OWNER_ORDER_SKIP_CHECK_FAILED;
        }
        if ($ownerOrderSkipReason === null) {
            $startedAt = hrtime(true);
            $ownerOrderResult = $this->decideOwnerOrderOfThisTurn($callProvenance, $conversation, $request, $messages);
            if ($ownerOrderResult->verdict->consented || $ownerOrderResult->verdict->failure === OwnerConsentVerdict::FAILURE_ORDER_ALREADY_USED) {
                return $ownerOrderResult;
            }
            // the order's own no (or no answer): its event, then the step asks as before
            $this->recordTurnEvent(
                $conversation,
                $request,
                $ownerOrderResult->verdict,
                $ownerOrderResult->dialogue,
                $ownerOrderResult->callOutcome,
                (int)round((hrtime(true) - $startedAt) / 1e6),
                $ownerOrderResult
            );
        }
        $ownerConsentDecisionResult = $this->decideAfterOwnerOrder($callProvenance, $conversation, $request, $messages, $afterOwnerMessageIndex);
        $ownerConsentDecisionResult->ownerOrderSkipReason = $ownerOrderSkipReason;
        return $ownerConsentDecisionResult;
    }

    /**
     * The decision path after the owner's order did not consent ({@see decide()}): the owner's click on a stored step,
     * else the decision model over the dialogue since the tool's window (explanation and yes).
     *
     * @throws AgentRunClaimLostException
     */
    protected function decideAfterOwnerOrder(
        AgentToolCallProvenance $callProvenance,
        AIConversation $conversation,
        OwnerConsentRequest $request,
        AIConversationMessages $messages,
        int $afterOwnerMessageIndex
    ): OwnerConsentDecisionResult {
        $stepConfirmationVerdict = $this->holdStepForOwnerClick($callProvenance, $conversation, $request, $messages);
        if ($stepConfirmationVerdict !== null) {
            return OwnerConsentDecisionResult::create($stepConfirmationVerdict);
        }
        $dialogue = $this->buildOwnerConsentDialogue($messages, $afterOwnerMessageIndex, $conversation->getAgentWorkingState());
        if ($this->addShownContentLine($dialogue, $messages, $request)) {
            // the step's exact content stood in the agent's own text before the owner's message (checked by the tool
            // against the rows): that answers "was the step explained"; whether the owner agreed stays the model's call
            $request->minimumStepExplainedProbability = 0.0;
            $request->minimumProbability = $request->minimumOwnerAgreedProbability;
        }
        if (!$dialogue->hasOwnerLine()) {
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_OWNER_ROW), $dialogue);
        }
        try {
            $channel = $conversation->isOwnerOnThePhoneLine($messages->getElements())
                ? ArgusAgentOwnerConsentDecision::CHANNEL_PHONE
                : ArgusAgentOwnerConsentDecision::CHANNEL_CHAT;
            /** @var AgentSpacesService $agentSpacesService */
            $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
            return $this->decideDialogue(
                $request,
                $dialogue,
                $channel,
                $agentSpacesService->findLoadedBillingEntityOfConversation($conversation),
                isset($conversation->account) ? $conversation->account : null,
                OwnerConsentVerdict::DECIDED_BY_DECISION_MODEL
            );
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable $checkError) {
            $this->logCheckFailedInOurCode($checkError);
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_ERROR), $dialogue);
        }
    }

    /**
     * Why the owner's message of this turn is not judged as an order of this step, null when it is
     * (`AI.ownerConsent.ownerOrderConsents`). Judged only: with the setting on; for a tool that allows it
     * ({@see AgentToolCallProvenance::$ownerOrderMayConsent}, from the attribute) and a step that allows it
     * ({@see OwnerConsentRequest::$ownerOrderMayConsent}); never for a click-only step; in a conversation open to it
     * ({@see isConversationOpenToOwnerOrder()}); when the row that started THIS turn is the owner's own typed text — not a
     * signal, a delegation's task, a row the platform wrote in the owner's name, a voice transcript or a row the injection
     * screen filtered —, non-empty, at most {@see MAXIMUM_OWNER_ORDER_CHARACTERS} long, and above the tool's window and
     * refusal floor (`$afterOwnerMessageIndex`: a yes of this row used or refused for the tool already). Pure but for the
     * hook.
     */
    protected function findOwnerOrderSkipReason(
        AgentToolCallProvenance $callProvenance,
        AIConversation $conversation,
        OwnerConsentRequest $request,
        AIConversationMessages $messages,
        int $afterOwnerMessageIndex
    ): ?string {
        if (!OwnerConsentSettings::current()->ownerOrderConsents) {
            return static::OWNER_ORDER_SKIP_SETTING_OFF;
        }
        if (!$callProvenance->ownerOrderMayConsent) {
            return static::OWNER_ORDER_SKIP_TOOL_OPTED_OUT;
        }
        if (!$request->ownerOrderMayConsent) {
            return static::OWNER_ORDER_SKIP_STEP_OPTED_OUT;
        }
        if ($request->confirmsInDirectMessage) {
            return static::OWNER_ORDER_SKIP_CLICK_ONLY;
        }
        if (!$this->isConversationOpenToOwnerOrder($conversation, $messages)) {
            return static::OWNER_ORDER_SKIP_CONVERSATION_NOT_OPEN;
        }
        $ownerRow = $messages->getNewestInitiatorMessage();
        if ($ownerRow === null || !$ownerRow->isOwnerText()) {
            return static::OWNER_ORDER_SKIP_NOT_OWNER_MESSAGE;
        }
        $ownerMessageIndex = (int)$ownerRow->indexInConversation;
        if ($ownerMessageIndex <= $afterOwnerMessageIndex) {
            return static::OWNER_ORDER_SKIP_ALREADY_DECIDED;
        }
        $ownerText = trim((string)($ownerRow->message ?? ''));
        if ($ownerText === '') {
            return static::OWNER_ORDER_SKIP_OWNER_MESSAGE_EMPTY;
        }
        if (mb_strlen($ownerText) > static::MAXIMUM_OWNER_ORDER_CHARACTERS) {
            return static::OWNER_ORDER_SKIP_OWNER_MESSAGE_TOO_LONG;
        }
        $agentWorkingState = $conversation->getAgentWorkingState();
        if ($agentWorkingState !== null) {
            if (in_array($ownerMessageIndex, $agentWorkingState->platformWrittenOwnerMessageIndexes, true)) {
                return static::OWNER_ORDER_SKIP_WRITTEN_BY_PLATFORM;
            }
            if (in_array($ownerMessageIndex, $agentWorkingState->voiceTranscriptOwnerMessageIndexes, true)) {
                return static::OWNER_ORDER_SKIP_VOICE_TRANSCRIPT;
            }
            if ($agentWorkingState->isOwnerMessageSecurityFiltered($ownerMessageIndex)) {
                return static::OWNER_ORDER_SKIP_SECURITY_FILTERED;
            }
        }
        return null;
    }

    /**
     * Hook: whether the owner's typed message may order a step in this conversation. Default: the root conversation of
     * a live owner's written chat — not a delegation, not a run without the owner (a schedule, a background run), not a
     * phone call or the owner on the phone line, not a purpose that writes the owner's text itself, and not a
     * conversation that answers in a chat thread of a connection (others write there, and a yes posted through an app
     * with the owner's token reads as the owner's).
     */
    protected function isConversationOpenToOwnerOrder(AIConversation $conversation, AIConversationMessages $messages): bool
    {
        if ($conversation->isDelegation() || !$conversation->isUserPresentRun()
            || ($conversation->initiatorType ?? null) === AIConversation::INITIATOR_TYPE_PHONE_CALL
            || $conversation->findPurpose()?->usesSynthesizedOwnerText === true
            || $conversation->isOwnerOnThePhoneLine($messages->getElements())
        ) {
            return false;
        }
        return !isset($conversation->id) || !$this->isConversationAnsweredInConnectionChatThread($conversation);
    }

    /** Whether the stored conversation answers in a chat thread of a connection (others write there). */
    protected function isConversationAnsweredInConnectionChatThread(AIConversation $conversation): bool
    {
        /** @var AgentConnectionChatStepCardsService $agentConnectionChatStepCardsService */
        $agentConnectionChatStepCardsService = DDDService::instance()->getService(AgentConnectionChatStepCardsService::class);
        return $agentConnectionChatStepCardsService->isConversationAnsweredInChatThread((int)$conversation->id);
    }

    /**
     * The owner-order decision over the owner's message that started this turn ({@see findOwnerOrderSkipReason()} passed):
     * a target this order already ran is {@see OwnerConsentVerdict::FAILURE_ORDER_ALREADY_USED} without a call; else the
     * dialogue (the owner's message, the agent's text and `askOwner` question right before it) and the decision
     * ({@see decideOwnerOrderDialogue()}). Never throws for our own error: a failed verdict (no consent).
     *
     * @throws AgentRunClaimLostException
     */
    protected function decideOwnerOrderOfThisTurn(
        AgentToolCallProvenance $callProvenance,
        AIConversation $conversation,
        OwnerConsentRequest $request,
        AIConversationMessages $messages
    ): OwnerConsentDecisionResult {
        $ownerMessageIndex = (int)$messages->getNewestInitiatorMessageIndex();
        try {
            $orderUseKey = OwnerConsentUse::reservedForOwnerOrder($request, $ownerMessageIndex, (string)$callProvenance->toolCallId)->getKey();
            if ($conversation->getAgentWorkingState()?->ownerConsentUses?->hasUseWithKey($orderUseKey) === true) {
                return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_ORDER_ALREADY_USED, $ownerMessageIndex));
            }
            $dialogue = $this->buildOwnerOrderDialogue($messages, $ownerMessageIndex, $conversation->getAgentWorkingState());
            if ($dialogue->getNewestOwnerMessageIndex() !== $ownerMessageIndex) {
                return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_OWNER_ROW), $dialogue);
            }
            /** @var AgentSpacesService $agentSpacesService */
            $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
            return $this->decideOwnerOrderDialogue(
                $request,
                $dialogue,
                $agentSpacesService->findLoadedBillingEntityOfConversation($conversation),
                isset($conversation->account) ? $conversation->account : null
            );
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable $checkError) {
            $this->logCheckFailedInOurCode($checkError);
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_ERROR, $ownerMessageIndex));
        }
    }

    /**
     * The dialogue of the owner-order decision: the ONE owner row `$ownerMessageIndex` (eligible as
     * {@see buildOwnerConsentDialogue()} reads owner rows), the agent's text right before it and the `askOwner` question
     * it answers, if any. Empty when that row is not eligible. Pure — the live check and the decision fixtures build the
     * same dialogue.
     */
    public function buildOwnerOrderDialogue(AIConversationMessages $messages, int $ownerMessageIndex, ?AgentWorkingState $agentWorkingState): OwnerConsentDialogue
    {
        $dialogue = $this->buildOwnerConsentDialogue($messages, $ownerMessageIndex - 1, $agentWorkingState);
        return $dialogue->getNewestOwnerMessageIndex() === $ownerMessageIndex ? $dialogue : new OwnerConsentDialogue();
    }

    /**
     * The owner-order decision itself over a built dialogue — no gate, no turn event; the caller supplies the usage
     * envelope (the live tool runs inside the turn's, the fixtures open one). Six single-judgment questions
     * ({@see ArgusAgentOwnerOrderDecision}); PHP decides ({@see OwnerOrderJudgement::isOrderOfStep()} at
     * `minimumProbability.ownerAgreed`). Through the one runner ({@see AgentDecisionCallsService::runDecisionBatch()}: the
     * breaker applies). A call without an answer is a failed verdict: no consent.
     *
     * @throws AgentRunClaimLostException
     */
    public function decideOwnerOrderDialogue(
        OwnerConsentRequest $request,
        OwnerConsentDialogue $dialogue,
        ?Entity $billingEntity,
        ?Account $budgetAccount,
        ?float $timeoutSeconds = null
    ): OwnerConsentDecisionResult {
        $ownerMessageIndex = $dialogue->getNewestOwnerMessageIndex();
        if ($ownerMessageIndex === null) {
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_OWNER_ROW), $dialogue);
        }
        $argusDecision = ArgusAgentOwnerOrderDecision::forRequest($request, $dialogue);
        $argusDecision->billingEntity = $billingEntity;
        $argusDecision->budgetAccount = $budgetAccount;
        $decisionModelSettings = AgentDecisionModelSettings::current();
        $outcome = $this->decisionCallsService()->runDecisionBatch(
            ArgusAgentDecisions::forChild($argusDecision, AgentDecisionModelSettings::SITE_OWNER_CONSENT),
            $argusDecision,
            $timeoutSeconds ?? $decisionModelSettings->timeoutSeconds,
            $decisionModelSettings->breakerSeconds,
            AgentDecisionModelSettings::SITE_OWNER_CONSENT
        );
        $this->decisionCallsService()->closeCircuitBreakerAfter($outcome, $argusDecision->decided);
        $failure = match ($outcome->outcome) {
            AgentDecisionCallOutcome::OUTCOME_BREAKER_OPEN => OwnerConsentVerdict::FAILURE_BREAKER,
            AgentDecisionCallOutcome::OUTCOME_TRANSPORT_FAILED => OwnerConsentVerdict::FAILURE_TRANSPORT,
            AgentDecisionCallOutcome::OUTCOME_REFUSED => OwnerConsentVerdict::FAILURE_REFUSED,
            AgentDecisionCallOutcome::OUTCOME_ERROR => OwnerConsentVerdict::FAILURE_ERROR,
            default => $argusDecision->decided && $argusDecision->judgement !== null ? null : OwnerConsentVerdict::FAILURE_UNPARSABLE,
        };
        if ($failure !== null) {
            $failedVerdict = OwnerConsentVerdict::failed($failure, $ownerMessageIndex);
            $failedVerdict->askedSource = OwnerConsentVerdict::ASKED_SOURCE_OWNER_ORDER;
            return OwnerConsentDecisionResult::create($failedVerdict, $dialogue, $outcome);
        }
        return OwnerConsentDecisionResult::create(
            OwnerConsentVerdict::decidedByOwnerOrder($request, $argusDecision->judgement, $ownerMessageIndex),
            $dialogue,
            $outcome
        );
    }

    /**
     * The chat channel with the run button (`AI.ownerConsent.stepConfirmation.byButtonInChat`):
     * the step is stored exactly as called and shown in the chat with "Ausführen"; this call changes nothing and the
     * owner's click runs the stored step ({@see AgentStepConfirmationsService}). A step whose request carries a
     * `bundleKey` and that joined the open card of its bundle writes no widget: the head's card lists it; neither does a
     * repeat of a step stored earlier in the same owner turn (same tool and arguments, still open). Null when the
     * button does not apply —
     * switched off, the owner is on the phone line (the decision model stays there), the conversation is not stored
     * (an evaluation's transient run keeps the decision model), or the call names no tool call or package.
     */
    protected function holdStepForOwnerClick(
        AgentToolCallProvenance $callProvenance,
        AIConversation $conversation,
        OwnerConsentRequest $request,
        AIConversationMessages $messages
    ): ?OwnerConsentVerdict {
        if (!$this->isStepConfirmedByButton($callProvenance, $conversation, $messages)) {
            return null;
        }
        return $this->storeStepForOwnerClick($callProvenance, $conversation, $request, $messages);
    }

    /**
     * A step only the owner's click on its card confirms ({@see OwnerConsentRequest::$confirmsInDirectMessage}, since
     * 0.47.0): it is always stored and its card shown (in a chat thread others read, as a direct message to the owner),
     * whatever `AI.ownerConsent.stepConfirmation.byButtonInChat` says. Where no card is possible (no live owner, the
     * phone line, a call without tool call or package, a conversation that is not stored) the step is refused
     * ({@see OwnerConsentVerdict::FAILURE_NO_CLICK_CARD}); the decision model never reads a yes for it.
     */
    protected function holdStepForCardClick(AgentToolCallProvenance $callProvenance, AIConversation $conversation, OwnerConsentRequest $request): OwnerConsentVerdict
    {
        if (!$conversation->isUserPresentRun() || $conversation->findPurpose()?->usesSynthesizedOwnerText === true) {
            return OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_LIVE_OWNER);
        }
        $messages = $callProvenance->conversationMessages ?? (isset($conversation->messages) ? $conversation->messages : null);
        if (!$messages instanceof AIConversationMessages || !$this->isStepConfirmableByClick($callProvenance, $conversation, $messages)) {
            return OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_CLICK_CARD);
        }
        return $this->storeStepForOwnerClick($callProvenance, $conversation, $request, $messages)
            ?? OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_CLICK_CARD);
    }

    /**
     * Stores the step as called and shows it for the owner's click ({@see holdStepForOwnerClick()}); null when it could
     * not be stored.
     */
    protected function storeStepForOwnerClick(
        AgentToolCallProvenance $callProvenance,
        AIConversation $conversation,
        OwnerConsentRequest $request,
        AIConversationMessages $messages
    ): ?OwnerConsentVerdict {
        /** @var AgentStepConfirmationsService $agentStepConfirmationsService */
        $agentStepConfirmationsService = DDDService::instance()->getService(AgentStepConfirmationsService::class);
        // a step of the same tool from an earlier turn still waits and this call would put a second card beside it (other
        // arguments, e.g. after a compaction): nothing is stored, the model reads how to show the waiting step again or
        // how to store this call as a step of its own (the same call again in this turn)
        $earlierWaitingStep = $this->findEarlierWaitingStepOfSameToolToNameFirst($agentStepConfirmationsService, $callProvenance, $conversation, $request, $messages);
        if ($earlierWaitingStep !== null) {
            $callProvenance->isWriteHeldForEarlierWaitingStep = true;
            return OwnerConsentVerdict::heldForEarlierWaitingStepOfSameTool((int)$earlierWaitingStep->id, $earlierWaitingStep->buildWaitingStepShortLine());
        }
        $agentStepConfirmation = $agentStepConfirmationsService->openForStep($callProvenance, $conversation, $request);
        if ($agentStepConfirmation === null) {
            return null;
        }
        // the same step called again in this owner turn (same tool, same arguments, still open): nothing new is stored
        // and no second widget is written; the model reads that the step already waits
        $isRepeatOfStepStoredInThisTurn = $agentStepConfirmationsService->isOpenStepAskedEarlierInTheSameOwnerTurn($agentStepConfirmation, $callProvenance, $messages);
        if (!$isRepeatOfStepStoredInThisTurn && $agentStepConfirmationsService->isOpenStepOfAnEarlierCall($agentStepConfirmation, $callProvenance)) {
            // a step asked in an earlier owner turn that still waits: shown again (same step), once per turn
            $isRepeatOfStepStoredInThisTurn = $agentStepConfirmationsService->isWaitingStepShownAgainInTheSameOwnerTurn($agentStepConfirmation, $callProvenance, $messages);
            if (!$isRepeatOfStepStoredInThisTurn) {
                return $this->showWaitingStepAgain($callProvenance, $agentStepConfirmation, $request);
            }
        }
        if ($agentStepConfirmation->isBundleMember()) {
            // a step that joined the open card of its bundle: no card of its own, the head's card lists it
            $verdict = OwnerConsentVerdict::awaitingOwnerClickInBundle(
                (int)$agentStepConfirmation->id,
                (int)$agentStepConfirmation->bundleStepConfirmationId,
                $agentStepConfirmationsService->findStepsOfBundle($agentStepConfirmation)->count()
            );
            $verdict->isRepeatOfStepStoredInThisTurn = $isRepeatOfStepStoredInThisTurn;
            return $verdict;
        }
        if ($isRepeatOfStepStoredInThisTurn) {
            $verdict = OwnerConsentVerdict::awaitingOwnerClick((int)$agentStepConfirmation->id, true);
            $verdict->isBundleHead = $agentStepConfirmation->isBundleHead();
            $verdict->isRepeatOfStepStoredInThisTurn = true;
            return $verdict;
        }
        $isShownInChat = $agentStepConfirmationsService->showStepInChat($callProvenance, $agentStepConfirmation, $request);
        $verdict = OwnerConsentVerdict::awaitingOwnerClick((int)$agentStepConfirmation->id, $isShownInChat);
        $verdict->isBundleHead = $agentStepConfirmation->isBundleHead();
        return $verdict;
    }

    /**
     * The waiting step of the same tool from an earlier turn that a new step of this call would stand beside
     * ({@see AgentStepConfirmationsService::findEarlierWaitingStepOfSameToolToNameFirst()}). The check only spares the
     * owner a second card: when it fails, the step is stored as before (logged), never refused.
     *
     * @throws AgentRunClaimLostException
     */
    protected function findEarlierWaitingStepOfSameToolToNameFirst(
        AgentStepConfirmationsService $agentStepConfirmationsService,
        AgentToolCallProvenance $callProvenance,
        AIConversation $conversation,
        OwnerConsentRequest $request,
        AIConversationMessages $messages
    ): ?AgentStepConfirmation {
        try {
            return $agentStepConfirmationsService->findEarlierWaitingStepOfSameToolToNameFirst($callProvenance, $conversation, $request, $messages);
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable $checkError) {
            DDDService::instance()->getLogger()->warning('[StepConfirmation] the waiting steps of the same tool were not read', [
                'conversationId' => $conversation->id ?? null,
                'toolName' => $callProvenance->toolName,
                'exception' => $checkError->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * A step asked again in a LATER owner turn while it still waits (same tool and arguments, OPEN, not expired): nothing
     * is stored and nothing superseded; the widget of the SAME step — for a member of a list, the card of its list — is
     * written into this reply again ({@see AgentStepConfirmationsService::showOpenStepAgain()}), so the owner can click it
     * where the conversation now stands, and the model reads that the waiting step was shown again
     * ({@see OwnerConsentVerdict::$isWaitingStepShownAgain}). When nothing could be written the model reads the plain
     * "waits for the owner's click".
     */
    protected function showWaitingStepAgain(
        AgentToolCallProvenance $callProvenance,
        AgentStepConfirmation $agentStepConfirmation,
        OwnerConsentRequest $request
    ): OwnerConsentVerdict {
        /** @var AgentStepConfirmationsService $agentStepConfirmationsService */
        $agentStepConfirmationsService = DDDService::instance()->getService(AgentStepConfirmationsService::class);
        $isShownInChat = $agentStepConfirmationsService->showOpenStepAgain($callProvenance, $agentStepConfirmation, $request);
        if ($agentStepConfirmation->isBundleMember()) {
            $verdict = OwnerConsentVerdict::awaitingOwnerClickInBundle(
                (int)$agentStepConfirmation->id,
                (int)$agentStepConfirmation->bundleStepConfirmationId,
                $agentStepConfirmationsService->findStepsOfBundle($agentStepConfirmation)->count()
            );
            $verdict->isStepConfirmationShownInChat = $isShownInChat;
        } else {
            $verdict = OwnerConsentVerdict::awaitingOwnerClick((int)$agentStepConfirmation->id, $isShownInChat);
            $verdict->isBundleHead = $agentStepConfirmation->isBundleHead();
        }
        $verdict->isWaitingStepShownAgain = $isShownInChat;
        return $verdict;
    }

    /**
     * The owner's typed agreement to a stored step (`AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms`): asks
     * the owner-consent decision whether the owner's message row `$ownerMessageIndex` agrees to the step stored as
     * `$agentStepConfirmation`, whose card the conversation shows at row `$stepMessageIndex`. The card is the explanation
     * the owner read ({@see buildTypedAgreementRequest()}: the step-explained threshold is 0, as for shown content); only
     * whether the owner agreed to exactly this step is judged, against `minimumProbability.ownerAgreed`. Called by the
     * platform ({@see AgentStepConfirmationsService::answerOpenStepByTypedAgreement()}), never by a tool or the chat
     * model. FAIL-CLOSED like every consent: the site not `on`, no live owner, a delegation, no eligible owner row, any
     * failure of the call is no consent. Writes one turn event (site `ownerConsent`, kind of step
     * {@see TYPED_AGREEMENT_ACTION_KIND}); records no use (the stored step runs once through its compare-and-set).
     *
     * @throws AgentRunClaimLostException
     */
    public function decideTypedAgreementToStoredStep(
        AIConversation $conversation,
        AgentStepConfirmation $agentStepConfirmation,
        int $stepMessageIndex,
        int $ownerMessageIndex
    ): OwnerConsentVerdict {
        $request = static::buildTypedAgreementRequest($agentStepConfirmation);
        $startedAt = hrtime(true);
        try {
            $ownerConsentDecisionResult = $this->decideTypedAgreement($conversation, $request, $stepMessageIndex, $ownerMessageIndex);
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable $checkError) {
            $this->logCheckFailedInOurCode($checkError);
            $ownerConsentDecisionResult = OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_ERROR));
        }
        $this->recordTurnEvent(
            $conversation,
            $request,
            $ownerConsentDecisionResult->verdict,
            $ownerConsentDecisionResult->dialogue,
            $ownerConsentDecisionResult->callOutcome,
            (int)round((hrtime(true) - $startedAt) / 1e6),
            $ownerConsentDecisionResult
        );
        return $ownerConsentDecisionResult->verdict;
    }

    /**
     * The decision of {@see decideTypedAgreementToStoredStep()}: the gates of a consent (site `on`, the root
     * conversation of a live owner who writes their own words), the dialogue of that one owner row and the decision.
     *
     * @throws AgentRunClaimLostException
     */
    protected function decideTypedAgreement(
        AIConversation $conversation,
        OwnerConsentRequest $request,
        int $stepMessageIndex,
        int $ownerMessageIndex
    ): OwnerConsentDecisionResult {
        if ($conversation->isDelegation()) {
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_DELEGATION_CHILD));
        }
        $siteMode = AgentDecisionModelSettings::current()->siteModeForConversation(AgentDecisionModelSettings::SITE_OWNER_CONSENT, $conversation);
        if ($siteMode !== AgentDecisionModelSettings::MODE_ON) {
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_SITE_OFF));
        }
        if (!$conversation->isUserPresentRun() || $conversation->findPurpose()?->usesSynthesizedOwnerText === true) {
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_LIVE_OWNER));
        }
        $messages = $this->findTypedAgreementDialogueMessages($conversation, $stepMessageIndex, $ownerMessageIndex);
        if (!$messages instanceof AIConversationMessages) {
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_OWNER_ROW));
        }
        $dialogue = $this->buildTypedAgreementDialogue($messages, $request, $stepMessageIndex, $ownerMessageIndex, $conversation->getAgentWorkingState());
        if ($dialogue->getNewestOwnerMessageIndex() !== $ownerMessageIndex) {
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_OWNER_ROW), $dialogue);
        }
        /** @var AgentSpacesService $agentSpacesService */
        $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
        return $this->decideDialogue(
            $request,
            $dialogue,
            ArgusAgentOwnerConsentDecision::CHANNEL_CHAT,
            $agentSpacesService->findLoadedBillingEntityOfConversation($conversation),
            isset($conversation->account) ? $conversation->account : null,
            OwnerConsentVerdict::DECIDED_BY_DECISION_MODEL
        );
    }

    /**
     * The rows the dialogue of a typed agreement is built from: the turn's loaded rows, and — when they do not reach back
     * to the step's card or {@see TYPED_AGREEMENT_PRECEDING_ROWS} rows before the owner's message (a compacted
     * conversation loads only the rows above its cover edge) — the stored rows right before the owner's message, at most
     * {@see TYPED_AGREEMENT_PRECEDING_ROWS} (one bounded read, truncated rows excluded). So the agent's text the owner
     * answered, or a question widget it answered, is still read after a compaction, and a yes to something else is not
     * taken for a yes to the step. Null when the turn loaded no rows.
     *
     * @throws \Doctrine\DBAL\Exception
     */
    public function findTypedAgreementDialogueMessages(AIConversation $conversation, int $stepMessageIndex, int $ownerMessageIndex): ?AIConversationMessages
    {
        $loadedMessages = isset($conversation->messages) ? $conversation->messages : null;
        if (!$loadedMessages instanceof AIConversationMessages || !isset($conversation->id)) {
            return $loadedMessages instanceof AIConversationMessages ? $loadedMessages : null;
        }
        $loadedIndexes = [];
        foreach ($loadedMessages->getElements() as $loadedMessage) {
            if (isset($loadedMessage->indexInConversation)) {
                $loadedIndexes[(int)$loadedMessage->indexInConversation] = true;
            }
        }
        $lowestNeededIndex = max($stepMessageIndex + 1, $ownerMessageIndex - static::TYPED_AGREEMENT_PRECEDING_ROWS, 0);
        $lowestLoadedIndex = $loadedIndexes === [] ? null : min(array_keys($loadedIndexes));
        if ($lowestNeededIndex >= $ownerMessageIndex || ($lowestLoadedIndex !== null && $lowestLoadedIndex <= $lowestNeededIndex)) {
            return $loadedMessages;
        }
        $ownerMessageProbe = AIConversationMessage::newInstance();
        $ownerMessageProbe->aiConversationId = (int)$conversation->id;
        $ownerMessageProbe->indexInConversation = $ownerMessageIndex;
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $precedingMessages = $aIConversationMessagesService->findMessagesBefore($ownerMessageProbe, static::TYPED_AGREEMENT_PRECEDING_ROWS);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $dialogueMessages = AIConversationMessages::newInstance();
        foreach ($precedingMessages->getElements() as $precedingMessage) {
            if (isset($precedingMessage->indexInConversation) && !isset($loadedIndexes[(int)$precedingMessage->indexInConversation])) {
                $dialogueMessages->add($precedingMessage);
            }
        }
        foreach ($loadedMessages->getElements() as $loadedMessage) {
            $dialogueMessages->add($loadedMessage);
        }
        return $dialogueMessages;
    }

    /**
     * The consent request of a stored step as its card shows it: the stored target and consequence lines and target key.
     * The card is what explained the step to the owner, so the step-explained threshold is 0 (as for shown content,
     * {@see addShownContentLine()}); the owner-agreed threshold is the setting's. Pure.
     */
    public static function buildTypedAgreementRequest(AgentStepConfirmation $agentStepConfirmation): OwnerConsentRequest
    {
        $request = OwnerConsentRequest::forAction(
            $agentStepConfirmation->toolName ?? '',
            static::TYPED_AGREEMENT_ACTION_KIND,
            $agentStepConfirmation->targetLine ?? '',
            $agentStepConfirmation->consequenceLine ?? '',
            $agentStepConfirmation->targetKey ?? ('step:' . ($agentStepConfirmation->id ?? 0))
        );
        $request->minimumStepExplainedProbability = 0.0;
        $request->minimumProbability = $request->minimumOwnerAgreedProbability;
        return $request;
    }

    /**
     * The dialogue of a typed agreement: the ONE owner row `$ownerMessageIndex` (an eligible owner text row as
     * {@see buildOwnerConsentDialogue()} reads them: never a platform-written, filtered or agent-authored row), the
     * assistant text right before it, the `askOwner` question it answers if any, and the stored step's card as a WIDGET
     * line at `$stepMessageIndex` ({@see STEP_CARD_LINE}) when the card stood before the owner's row. Empty when that row
     * is not eligible or a newer owner row exists (only the newest message is judged). Pure — the live check and the
     * decision fixtures build the same dialogue.
     */
    public function buildTypedAgreementDialogue(
        AIConversationMessages $messages,
        OwnerConsentRequest $request,
        int $stepMessageIndex,
        int $ownerMessageIndex,
        ?AgentWorkingState $agentWorkingState
    ): OwnerConsentDialogue {
        $dialogue = $this->buildOwnerConsentDialogue($messages, $ownerMessageIndex - 1, $agentWorkingState);
        if ($dialogue->getNewestOwnerMessageIndex() !== $ownerMessageIndex || $stepMessageIndex >= $ownerMessageIndex) {
            return new OwnerConsentDialogue();
        }
        $stepCardLine = OwnerConsentDialogueLine::create(
            OwnerConsentDialogueLine::SPEAKER_WIDGET,
            $stepMessageIndex,
            sprintf(static::STEP_CARD_LINE, $request->targetLine, $request->consequenceLine)
        );
        $dialogue->add($stepCardLine);
        $dialogue->sortByMessageIndex();
        return $dialogue;
    }

    /** Hook: whether this step is confirmed by the owner's click instead of the decision model reading the chat. */
    protected function isStepConfirmedByButton(AgentToolCallProvenance $callProvenance, AIConversation $conversation, AIConversationMessages $messages): bool
    {
        return OwnerConsentSettings::current()->confirmsStepsByButtonInChat && $this->isStepConfirmableByClick($callProvenance, $conversation, $messages);
    }

    /**
     * Whether a step of this call can be stored and shown for the owner's click at all: a stored conversation, a call
     * that names its tool call and package, the owner not on the phone line. Since 0.47.0.
     */
    protected function isStepConfirmableByClick(AgentToolCallProvenance $callProvenance, AIConversation $conversation, AIConversationMessages $messages): bool
    {
        return isset($conversation->id)
            && $callProvenance->toolCallId !== null
            && $callProvenance->toolPackageClass !== null
            && !$conversation->isOwnerOnThePhoneLine($messages->getElements());
    }

    /**
     * Adds the agent's own text row that showed the step's content ({@see OwnerConsentRequest::$shownContentMessageIndex})
     * as an assistant line read as the owner saw it, when it is an assistant text before the newest owner line. Only the
     * agent's own words count as shown: its text, the mail preview the mail tool wrote for exactly this step, or the
     * question of its own `askOwner` widget (a WIDGET line); never another widget or a tool result. True when the
     * dialogue carries it.
     */
    public function addShownContentLine(OwnerConsentDialogue $dialogue, AIConversationMessages $messages, OwnerConsentRequest $request): bool
    {
        $shownContentMessageIndex = $request->shownContentMessageIndex;
        $newestOwnerMessageIndex = $dialogue->getNewestOwnerMessageIndex();
        if ($shownContentMessageIndex === null || $newestOwnerMessageIndex === null || $shownContentMessageIndex >= $newestOwnerMessageIndex) {
            return false;
        }
        $shownPreviewText = static::composeShownMailPreviewText($messages, $request, $shownContentMessageIndex);
        if ($shownPreviewText !== null) {
            $previewLine = OwnerConsentDialogueLine::create(OwnerConsentDialogueLine::SPEAKER_WIDGET, $shownContentMessageIndex, $shownPreviewText);
            $dialogue->add($previewLine);
            $dialogue->sortByMessageIndex();
            return true;
        }
        foreach ($messages->getRowsSortedByIndex() as $row) {
            if (($row->indexInConversation ?? null) !== $shownContentMessageIndex || !$row->isAssistantText()) {
                continue;
            }
            $shownText = static::composeReadableAssistantText(AIConversationMessage::stripPreCallMessageMarker(trim((string)$row->message)));
            foreach ($dialogue->getElements() as $dialogueLine) {
                if ($dialogueLine->messageIndex === $shownContentMessageIndex) {
                    // already the text before an owner line: the same row, read as the owner saw it
                    $dialogueLine->text = $shownText;
                    return true;
                }
            }
            $shownLine = OwnerConsentDialogueLine::create(OwnerConsentDialogueLine::SPEAKER_ASSISTANT, $shownContentMessageIndex, $shownText);
            $dialogue->add($shownLine);
            $dialogue->sortByMessageIndex();
            return true;
        }
        return $this->addShownOwnerQuestionLine($dialogue, $messages, $shownContentMessageIndex);
    }

    /**
     * The agent's own `askOwner` question at the shown row (a tool checked that it names the step's content, e.g. a new
     * file's name, text and drive): the dialogue carries it as the WIDGET line, as the owner saw it above the options.
     * True when the dialogue carries it; never for a widget another tool or the platform wrote.
     */
    protected function addShownOwnerQuestionLine(OwnerConsentDialogue $dialogue, AIConversationMessages $messages, int $shownContentMessageIndex): bool
    {
        foreach ($messages->buildShownWidgets()->getElements() as $shownConversationWidget) {
            $origin = $shownConversationWidget->getOrigin();
            if ($shownConversationWidget->hostIndexInConversation !== $shownContentMessageIndex
                || $origin->type !== ConversationWidgetOrigin::TYPE_TOOL || $origin->toolName !== AskOwnerTool::NAME
            ) {
                continue;
            }
            $ownerQuestionWidget = $shownConversationWidget->buildWidget();
            if (!$ownerQuestionWidget instanceof OwnerQuestionConversationWidget) {
                continue;
            }
            foreach ($dialogue->getElements() as $dialogueLine) {
                if ($dialogueLine->messageIndex === $shownContentMessageIndex) {
                    // already the widget the owner answered
                    return true;
                }
            }
            $widgetLine = OwnerConsentDialogueLine::create(OwnerConsentDialogueLine::SPEAKER_WIDGET, $shownContentMessageIndex, self::composeOwnerQuestionWidgetLineText($ownerQuestionWidget));
            $dialogue->add($widgetLine);
            $dialogue->sortByMessageIndex();
            return true;
        }
        return false;
    }

    /**
     * The mail preview a tool wrote for exactly this step (its `contentHash` is the request's target key) at the shown
     * row, read as the owner saw it; null when that row holds none.
     */
    public static function composeShownMailPreviewText(AIConversationMessages $messages, OwnerConsentRequest $request, int $shownContentMessageIndex): ?string
    {
        if (AgentConnectionOperationsService::findShownMailPreviewIndex($messages, $request->targetKey, $shownContentMessageIndex + 1) !== $shownContentMessageIndex) {
            return null;
        }
        foreach (ShownConversationWidgets::buildFor($messages)->getElements() as $shownConversationWidget) {
            $mailDraftPreviewWidget = $shownConversationWidget->hostIndexInConversation === $shownContentMessageIndex ? $shownConversationWidget->buildWidget() : null;
            if ($mailDraftPreviewWidget instanceof MailDraftPreviewConversationWidget && $mailDraftPreviewWidget->contentHash === $request->targetKey) {
                return $mailDraftPreviewWidget->buildReadableText();
            }
        }
        return null;
    }

    /**
     * The agent's text as the owner saw it: a widget block the agent wrote into its own text (a preview) is replaced by
     * its text fields (markdown, text, title), so the decision model reads the shown content, not escaped JSON. Pure.
     */
    public static function composeReadableAssistantText(string $assistantText): string
    {
        return (string)preg_replace_callback('/```widget\s*(\{.*?\})\s*```/s', [static::class, 'composeReadableWidgetBlock'], $assistantText);
    }

    /** @param array<int, string> $widgetMatch */
    public static function composeReadableWidgetBlock(array $widgetMatch): string
    {
        $widgetFields = json_decode($widgetMatch[1], true);
        if (!is_array($widgetFields)) {
            return $widgetMatch[0];
        }
        $readableParts = [];
        $collectedTexts = new ArrayObject();
        array_walk_recursive($widgetFields, [static::class, 'collectReadableField'], $collectedTexts);
        foreach ($collectedTexts as $collectedText) {
            $readableParts[] = $collectedText;
        }
        return $readableParts === [] ? $widgetMatch[0] : implode("\n", $readableParts);
    }

    public static function collectReadableField(mixed $fieldValue, int|string $fieldName, ArrayObject $collectedTexts): void
    {
        if (is_string($fieldValue) && in_array($fieldName, ['title', 'markdown', 'text', 'question'], true) && trim($fieldValue) !== '') {
            $collectedTexts->append($fieldValue);
        }
    }

    protected function logCheckFailedInOurCode(Throwable $checkError): void
    {
        DDDService::instance()->getLogger()->warning('[OwnerConsent] check failed in our code', ['reason' => $checkError::class . ': ' . mb_substr($checkError->getMessage(), 0, 200)]);
    }

    /**
     * The dialogue the owner-consent check reads from the rows of `$messages`: the eligible owner rows
     * AFTER `$afterMessageIndex` (the newest used consent of the tool; -1 for none), the newest
     * {@see OwnerConsentDialogue::MAX_OWNER_LINES} of them, each with the assistant text right before it and, when it is
     * the first owner text after an owner-question widget, that widget — in conversation order. Eligible: the owner's own
     * TEXT rows (typed, a pill answer, a phone transcript), never a row the platform wrote (admin console, a relayed call
     * task) or one the injection check blocked ({@see AgentWorkingState}), never a signal or an agent-authored
     * row. The widget is the newest owner-question widget before the row, keyed or not, read through the shown-widget
     * view. Empty when no eligible row exists. Pure — the live check and the probe
     * (the host's owner-consent replay command) build the same dialogue.
     */
    public function buildOwnerConsentDialogue(AIConversationMessages $messages, int $afterMessageIndex, ?AgentWorkingState $agentWorkingState): OwnerConsentDialogue
    {
        $sortedRows = $messages->getRowsSortedByIndex();
        $ownerRows = [];
        foreach ($sortedRows as $row) {
            $rowIndex = $row->indexInConversation ?? null;
            if ($rowIndex === null || $rowIndex <= $afterMessageIndex || !$row->isOwnerText() || trim((string)($row->message ?? '')) === '') {
                continue;
            }
            if ($agentWorkingState !== null
                && (in_array($rowIndex, $agentWorkingState->platformWrittenOwnerMessageIndexes, true)
                    || $agentWorkingState->isOwnerMessageSecurityFiltered($rowIndex))
            ) {
                continue;
            }
            $ownerRows[] = $row;
        }
        $shownConversationWidgets = $messages->buildShownWidgets();
        $dialogue = new OwnerConsentDialogue();
        foreach (array_slice($ownerRows, -OwnerConsentDialogue::MAX_OWNER_LINES) as $ownerRow) {
            $ownerRowIndex = (int)$ownerRow->indexInConversation;
            $precedingAssistantRow = null;
            foreach ($sortedRows as $row) {
                if (($row->indexInConversation ?? PHP_INT_MAX) >= $ownerRowIndex) {
                    break;
                }
                if ($row->isAssistantText() && trim((string)($row->message ?? '')) !== '') {
                    $precedingAssistantRow = $row;
                }
            }
            if ($precedingAssistantRow !== null) {
                $assistantLine = OwnerConsentDialogueLine::create(
                    OwnerConsentDialogueLine::SPEAKER_ASSISTANT,
                    (int)$precedingAssistantRow->indexInConversation,
                    AIConversationMessage::stripPreCallMessageMarker(trim((string)$precedingAssistantRow->message))
                );
                $dialogue->add($assistantLine);
            }
            // the widget the owner row answers, with or without a questionKey: a keyless one carries the explained step too
            $answeredQuestionWidget = AskOwnerTool::findNewestShownOwnerQuestionWidget($shownConversationWidgets, null, $ownerRowIndex, acceptKeylessWidgets: true);
            $answeredOwnerQuestionWidget = $answeredQuestionWidget?->buildWidget();
            if ($answeredQuestionWidget !== null && $answeredOwnerQuestionWidget instanceof OwnerQuestionConversationWidget
                && AskOwnerTool::isFirstOwnerTextAfterWidget($answeredQuestionWidget, $ownerRowIndex)
            ) {
                $widgetLine = OwnerConsentDialogueLine::create(
                    OwnerConsentDialogueLine::SPEAKER_WIDGET,
                    (int)$answeredQuestionWidget->hostIndexInConversation,
                    self::composeOwnerQuestionWidgetLineText($answeredOwnerQuestionWidget)
                );
                $dialogue->add($widgetLine);
            }
            $ownerLine = OwnerConsentDialogueLine::create(OwnerConsentDialogueLine::SPEAKER_OWNER, $ownerRowIndex, trim((string)$ownerRow->message));
            $dialogue->add($ownerLine);
        }
        $dialogue->sortByMessageIndex();
        return $dialogue;
    }

    /**
     * The dialogue line of the widget an owner row answers: its own question — a yes under a widget that asked something
     * else is no yes to the explained step — with its catalogue key and its option labels. Pure.
     */
    protected static function composeOwnerQuestionWidgetLineText(OwnerQuestionConversationWidget $ownerQuestionWidget): string
    {
        $questionKey = $ownerQuestionWidget->getQuestionKey();
        $questionText = trim((string)$ownerQuestionWidget->question);
        return 'widget' . ($questionKey !== null ? ' "' . $questionKey . '"' : '') . ($questionText !== '' ? ' asks: ' . $questionText : '')
            . ' · options: ' . implode(' | ', $ownerQuestionWidget->getOptionLabels());
    }

    /**
     * The decision itself over a built dialogue — no site gate, no turn event; the caller supplies the envelope (the live
     * tool runs inside the turn's, the probe opens one). Shared by the live check and the probe
     * (the host's owner-consent replay command), so both send the same request.
     *
     * @param OwnerConsentRequest $request the step, its target and its consequence
     * @param OwnerConsentDialogue $dialogue the dialogue; must hold an owner line
     * @param string $channel {@see ArgusAgentOwnerConsentDecision::CHANNEL_CHAT} or `CHANNEL_PHONE`
     * @param Entity|null $billingEntity the billing entity of the conversation's space the call is booked on
     * @param Account|null $budgetAccount the account the call is booked on when there is no billing entity
     * @param string $decidedBy {@see OwnerConsentVerdict::DECIDED_BY_DECISION_MODEL} or `DECIDED_BY_SHADOW`
     * @param float|null $timeoutSeconds the call's timeout; null = the decision settings' (the probe allows a cold start)
     * @return OwnerConsentDecisionResult the verdict, the dialogue and how the call went (for the caller's telemetry)
     */
    public function decideDialogue(
        OwnerConsentRequest $request,
        OwnerConsentDialogue $dialogue,
        string $channel,
        ?Entity $billingEntity,
        ?Account $budgetAccount,
        string $decidedBy,
        ?float $timeoutSeconds = null
    ): OwnerConsentDecisionResult {
        $ownerMessageIndex = $dialogue->getNewestOwnerMessageIndex();
        if ($ownerMessageIndex === null) {
            return OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed(OwnerConsentVerdict::FAILURE_NO_OWNER_ROW), $dialogue);
        }
        $argusDecision = ArgusAgentOwnerConsentDecision::forRequest($request, $dialogue, $channel);
        $argusDecision->billingEntity = $billingEntity;
        $argusDecision->budgetAccount = $budgetAccount;
        $outcome = $this->runOwnerConsentDecisionPass($argusDecision, $timeoutSeconds);
        $failure = $this->findOwnerConsentPassFailure($outcome, $argusDecision);
        if ($failure !== null) {
            $failedResult = OwnerConsentDecisionResult::create(OwnerConsentVerdict::failed($failure, $ownerMessageIndex), $dialogue, $outcome);
            $failedResult->dialogueWasCut = $argusDecision->isDialogueCut();
            return $failedResult;
        }
        $verdict = OwnerConsentVerdict::decided(
            $request,
            (float)$argusDecision->stepExplainedProbability,
            (float)$argusDecision->ownerAgreedProbability,
            $ownerMessageIndex,
            $decidedBy
        );
        $result = OwnerConsentDecisionResult::create($verdict, $dialogue, $outcome);
        $result->dialogueWasCut = $argusDecision->isDialogueCut();
        $result->contextSufficientProbability = $argusDecision->contextSufficientProbability;
        $secondPassReason = $this->findSecondPassReason($request, $argusDecision, $verdict);
        if ($secondPassReason === null) {
            return $result;
        }
        // ONE second pass over the same dialogue with every line up to the expanded limit; the thresholds stay
        $expandedDecision = $argusDecision->buildExpandedPass();
        $expandedOutcome = $this->runOwnerConsentDecisionPass($expandedDecision, $timeoutSeconds);
        $expandedFailure = $this->findOwnerConsentPassFailure($expandedOutcome, $expandedDecision);
        $result->secondPassReason = $secondPassReason;
        $result->firstStepExplainedProbability = $argusDecision->stepExplainedProbability;
        $result->firstOwnerAgreedProbability = $argusDecision->ownerAgreedProbability;
        $result->callOutcome = $expandedOutcome;
        if ($expandedFailure !== null) {
            // the second pass brought no answer: the first pass's verdict (no consent) stands
            return $result;
        }
        $result->verdict = OwnerConsentVerdict::decided(
            $request,
            (float)$expandedDecision->stepExplainedProbability,
            (float)$expandedDecision->ownerAgreedProbability,
            $ownerMessageIndex,
            $decidedBy
        );
        return $result;
    }

    /**
     * One pass of the owner-consent decision through the runner (the breaker is closed after it): how the call went.
     *
     * @throws AgentRunClaimLostException
     */
    protected function runOwnerConsentDecisionPass(ArgusAgentOwnerConsentDecision $argusDecision, ?float $timeoutSeconds): AgentDecisionCallOutcome
    {
        $decisionModelSettings = AgentDecisionModelSettings::current();
        $outcome = $this->decisionCallsService()->runDecisionBatch(
            ArgusAgentDecisions::forChild($argusDecision, AgentDecisionModelSettings::SITE_OWNER_CONSENT),
            $argusDecision,
            $timeoutSeconds ?? $decisionModelSettings->timeoutSeconds,
            $decisionModelSettings->breakerSeconds,
            AgentDecisionModelSettings::SITE_OWNER_CONSENT
        );
        $this->decisionCallsService()->closeCircuitBreakerAfter($outcome, $argusDecision->decided);
        return $outcome;
    }

    /** The verdict's failure of one pass ({@see OwnerConsentVerdict}::FAILURE_*), null when the decision answered. */
    protected function findOwnerConsentPassFailure(AgentDecisionCallOutcome $outcome, ArgusAgentOwnerConsentDecision $argusDecision): ?string
    {
        return match ($outcome->outcome) {
            AgentDecisionCallOutcome::OUTCOME_BREAKER_OPEN => OwnerConsentVerdict::FAILURE_BREAKER,
            AgentDecisionCallOutcome::OUTCOME_TRANSPORT_FAILED => OwnerConsentVerdict::FAILURE_TRANSPORT,
            AgentDecisionCallOutcome::OUTCOME_REFUSED => OwnerConsentVerdict::FAILURE_REFUSED,
            AgentDecisionCallOutcome::OUTCOME_ERROR => OwnerConsentVerdict::FAILURE_ERROR,
            default => $argusDecision->decided ? null : OwnerConsentVerdict::FAILURE_UNPARSABLE,
        };
    }

    /**
     * Why the first pass is followed by a second one over the expanded lines, or null: only when the first pass read a
     * cut dialogue, did not consent, the second pass is switched on and reads more than the first; then when the model
     * says the excerpt does not show what the answer refers to, or when the owner's yes reached its threshold and the
     * step-explained probability lies between the near-miss floor and its threshold.
     */
    protected function findSecondPassReason(OwnerConsentRequest $request, ArgusAgentOwnerConsentDecision $argusDecision, OwnerConsentVerdict $verdict): ?string
    {
        $agentDecisionContextSettings = AgentDecisionContextSettings::current();
        if ($verdict->wouldConsent || !$agentDecisionContextSettings->ownerConsentSecondPass || !$argusDecision->isDialogueCut()
            || !$argusDecision->buildExpandedPass()->readsMoreThan($argusDecision)
        ) {
            return null;
        }
        if ($argusDecision->contextSufficientProbability !== null
            && $argusDecision->contextSufficientProbability < $agentDecisionContextSettings->ownerConsentContextSufficientMinimum
        ) {
            return OwnerConsentDecisionResult::SECOND_PASS_REASON_CONTEXT_INSUFFICIENT;
        }
        $stepExplainedProbability = (float)$argusDecision->stepExplainedProbability;
        if ((float)$argusDecision->ownerAgreedProbability >= $request->minimumOwnerAgreedProbability
            && $stepExplainedProbability >= $agentDecisionContextSettings->ownerConsentNearMissFloor
            && $stepExplainedProbability < $request->minimumStepExplainedProbability
        ) {
            return OwnerConsentDecisionResult::SECOND_PASS_REASON_NEAR_MISS;
        }
        return null;
    }

    /**
     * One turn event per checked call — telemetry only, never fails the check.
     *
     * @throws AgentRunClaimLostException the run claim was lost while the event was written
     */
    protected function recordTurnEvent(
        AIConversation $conversation,
        OwnerConsentRequest $request,
        OwnerConsentVerdict $verdict,
        ?OwnerConsentDialogue $dialogue,
        ?AgentDecisionCallOutcome $outcome,
        int $elapsedMs,
        ?OwnerConsentDecisionResult $ownerConsentDecisionResult = null
    ): void {
        // a conversation without an id (a transient eval run) has no row to hang an event on
        if (!isset($conversation->id)) {
            return;
        }
        try {
            $event = AIConversationTurnEvent::newInstance();
            $event->aiConversationId = (int)$conversation->id;
            $event->initiatorMessageIndex = isset($conversation->messages) ? $conversation->messages->getNewestInitiatorMessageIndex() : null;
            $event->evaluationMessageIndex = $verdict->consentingOwnerMessageIndex;
            $event->kind = AIConversationTurnEvent::KIND_DECISION;
            $event->site = AgentDecisionModelSettings::SITE_OWNER_CONSENT;
            $event->subject = mb_substr($request->toolName . ' ' . $request->targetKey, 0, 180);
            $event->evalRun = isset($conversation->runSettings) ? ($conversation->runSettings->evalRun ?? null) : null;
            $event->elapsedMs = $elapsedMs;
            $event->setPayloadArray([
                'decidedBy' => $verdict->getDecisionStamp(),
                'applied' => $verdict->decidedBy === OwnerConsentVerdict::DECIDED_BY_DECISION_MODEL,
                'consented' => $verdict->consented,
                'stepExplainedProbability' => $verdict->stepExplainedProbability,
                'ownerAgreedProbability' => $verdict->ownerAgreedProbability,
                'minimumProbability' => $request->minimumProbability,
                'minimumStepExplainedProbability' => $request->minimumStepExplainedProbability,
                'minimumOwnerAgreedProbability' => $request->minimumOwnerAgreedProbability,
                'consentingOwnerMessageIndex' => $verdict->consentingOwnerMessageIndex,
                'failure' => $verdict->failure,
                'actionKind' => $request->actionKind,
                'targetLine' => mb_substr($request->targetLine, 0, 200),
                'dialogueLines' => $dialogue !== null ? $dialogue->count() : 0,
                'transportFailureReason' => $outcome?->failureReason,
                'coveringMandateId' => $verdict->coveringMandateId,
                'coveringMandateActionClass' => $verdict->coveringMandateActionClass,
                'dialogueWasCut' => $ownerConsentDecisionResult?->dialogueWasCut ?? false,
                'contextSufficientProbability' => $ownerConsentDecisionResult?->contextSufficientProbability,
                'secondPassReason' => $ownerConsentDecisionResult?->secondPassReason,
                'firstStepExplainedProbability' => $ownerConsentDecisionResult?->firstStepExplainedProbability,
                'firstOwnerAgreedProbability' => $ownerConsentDecisionResult?->firstOwnerAgreedProbability,
                // the owner's order of this turn: which question ran (also on a refusal), where a consent came from (only
                // when consented), the six answers, or why it was not judged
                'askedSource' => $verdict->askedSource,
                'consentSource' => $verdict->consented ? $verdict->consentSource : null,
                'ownerOrder' => $verdict->ownerOrderJudgement?->toPayloadArray(),
                'ownerOrderSkipReason' => $ownerConsentDecisionResult?->ownerOrderSkipReason,
            ]);
            /** @var AIConversationTurnEventsService $aIConversationTurnEventsService */
            $aIConversationTurnEventsService = DDDService::instance()->getService(AIConversationTurnEventsService::class);
            $aIConversationTurnEventsService->recordEvent($event, isset($conversation->runToken) ? $conversation->runToken : null);
        } catch (AgentRunClaimLostException $claimLost) {
            throw $claimLost;
        } catch (Throwable) {
            // telemetry only
        }
    }

    protected function decisionCallsService(): AgentDecisionCallsService
    {
        /** @var AgentDecisionCallsService $agentDecisionCallsService */
        $agentDecisionCallsService = DDDService::instance()->getService(AgentDecisionCallsService::class);
        return $agentDecisionCallsService;
    }
}
