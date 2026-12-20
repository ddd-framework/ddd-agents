<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent;

use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecision;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\ShowOwnerStepTool;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The owner-consent check's answer for one step. FAIL-CLOSED: every failure — the site off (there
 * is no deterministic fallback after the switch), the breaker, a transport failure, an unparsable answer, an error, no
 * eligible owner row, no live owner — is NOT a consent. Only a call without agent provenance (HTTP MCP, the harness's
 * direct calls) is `ungated` and passes. Renders the text the model reads when the step is not done.
 *
 * @phpstan-consistent-constructor
 */
class OwnerConsentVerdict extends ValueObject
{
    public const string DECIDED_BY_DECISION_MODEL = 'jev';
    public const string DECIDED_BY_SHADOW = 'shadow';
    public const string DECIDED_BY_UNGATED = 'ungated';
    public const string DECIDED_BY_MANDATE = 'mandate';

    /** The decision stamp of a step the host refused under a standing mandate */
    public const string STAMP_REFUSED_UNDER_MANDATE = 'mandate:refused';

    public const string FAILURE_SITE_OFF = 'siteOff';
    public const string FAILURE_NO_OWNER_ROW = 'noOwnerRow';
    public const string FAILURE_NO_LIVE_OWNER = 'noLiveOwner';
    public const string FAILURE_DELEGATION_CHILD = 'delegationChild';
    public const string FAILURE_BREAKER = 'breaker';
    public const string FAILURE_TRANSPORT = 'transport';
    public const string FAILURE_REFUSED = 'refused';
    public const string FAILURE_UNPARSABLE = 'unparsable';
    public const string FAILURE_ERROR = 'error';

    /** No agent context: a call without provenance, or with one that names no conversation and no direct caller */
    public const string FAILURE_NO_CONVERSATION = 'noConversation';
    /** A standing mandate covered the step and the host refused it for this call (unsure, a trigger): nothing runs */
    public const string FAILURE_REFUSED_UNDER_MANDATE = 'refusedUnderMandate';
    /** An owner-absent run of a managed schedule: the run's approved order does not cover the step (no fallback) */
    public const string FAILURE_NOT_COVERED_BY_ORDER = 'notCoveredByOrder';
    /** The step is stored and shown to the owner with a run button; it runs on the click, not in this call. */
    public const string FAILURE_AWAITING_OWNER_CLICK = 'awaitingOwnerClick';

    /** The owner clicked a stored step that the tool now describes differently: not run, shown anew */
    public const string FAILURE_STEP_CHANGED_SINCE_SHOWN = 'stepChangedSinceShown';

    /**
     * A step that only the owner's click on its card may confirm ({@see OwnerConsentRequest::$confirmsInDirectMessage})
     * and no card can be stored or shown here (the owner is on the phone line, the call names no tool call): refused,
     * never decided from a typed yes. Since 0.47.0.
     */
    public const string FAILURE_NO_CLICK_CARD = 'noClickCard';

    /**
     * The owner's message of this turn ordered exactly this step and that order already ran it once for the same target
     * (a second call with the same target in the same turn): nothing runs a second time on the same order
     */
    public const string FAILURE_ORDER_ALREADY_USED = 'orderAlreadyUsed';

    /**
     * @var string The consent source of a step the owner ordered in the message that started this turn
     *     ({@see \DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService::decideOwnerOrderOfThisTurn()}): the
     *     order is the consent, no card and no second yes
     */
    public const string CONSENT_SOURCE_ORDERED_IN_THIS_TURN = 'orderedInThisTurn';

    /**
     * @var string The question the owner-order decision asked ({@see $askedSource}): whether the owner's message of this
     *     turn orders the step, asked whatever its answer
     */
    public const string ASKED_SOURCE_OWNER_ORDER = 'ownerOrder';

    /**
     * @var string What the model reads beside the result of a call that ran on the owner's order of this turn: say what
     *     was done, on which records, so the owner can take it back
     */
    public const string ORDERED_IN_THIS_TURN_REPORT_TEXT = 'This step ran on the owner\'s order in their message of this turn '
        . '(no confirmation card was shown). In your reply, say plainly what you did and name every record it changed (name, '
        . 'number or date as the owner knows it), so the owner can check it and ask you to take it back.';

    /** @var string[] The failures that mean "the confirmation could not be checked" — not "the owner did not agree". */
    public const array UNCHECKABLE_FAILURES = [self::FAILURE_SITE_OFF, self::FAILURE_BREAKER, self::FAILURE_TRANSPORT, self::FAILURE_REFUSED, self::FAILURE_UNPARSABLE, self::FAILURE_ERROR];

    /**
     * @var string What the step result says about calling the tool again: not in this turn; in a later turn the same
     *     call shows the same waiting step again (nothing new is stored), and after the step ended it asks anew
     */
    public const string CALL_AGAIN_WHILE_WAITING_TEXT = 'do not call this tool again for it in this turn (this limit ends with '
        . 'the turn: when the owner asks in a later message to change the step, call this tool again with the changed arguments; '
        . 'the changed step replaces the waiting one). If the owner '
        . 'later says the widget cannot be clicked, or asks to see the step again, call ' . ShowOwnerStepTool::NAME . ' with the '
        . 'step\'s number (or this tool again with exactly the same arguments): the same waiting step is shown again (nothing new '
        . 'is stored, nothing runs). If you are told later that '
        . 'the step expired or no longer waits, nothing of it was done and its widget can no longer be clicked: never point '
        . 'the owner at it then; call the tool again when the owner still wants the step';

    /** Whether the step may run NOW — only a binding (`jev`) or `ungated` verdict; a `shadow` verdict never consents. */
    public bool $consented = false;

    /** Whether the decision model's answer reached the threshold — under `shadow` too (recorded, never acted on). */
    public bool $wouldConsent = false;

    /** The owner row the consent is recorded on (the dialogue's newest owner row); null when none was read. */
    public ?int $consentingOwnerMessageIndex = null;

    public ?float $stepExplainedProbability = null;

    public ?float $ownerAgreedProbability = null;

    /** One of the FAILURE_* constants, null when the decision model answered. */
    public ?string $failure = null;

    /** One of the DECIDED_BY_* constants, null when nothing decided (a failure). */
    public ?string $decidedBy = null;

    /** The standing mandate that covered the step (DECIDED_BY_MANDATE) or under which the host refused it; null otherwise */
    public ?int $coveringMandateId = null;

    /** The action class of {@see $coveringMandateId} */
    public ?string $coveringMandateActionClass = null;

    /** The host's reason for the model when it refused the step under a mandate ({@see FAILURE_REFUSED_UNDER_MANDATE}) */
    public ?string $refusalReasonUnderMandate = null;

    /** @var int|null The stored step the owner confirms by its button (FAILURE_AWAITING_OWNER_CLICK) */
    public ?int $stepConfirmationId = null;

    /** @var bool Whether the step's button reached the chat (false: the owner confirms it in the step list) */
    public bool $isStepConfirmationShownInChat = false;

    /**
     * @var int|null The head of the bundle the stored step joined (FAILURE_AWAITING_OWNER_CLICK): its card lists the
     *     step; null when the step has a card of its own
     */
    public ?int $bundleHeadStepConfirmationId = null;

    /** @var int How many steps the bundle of the stored step lists now (1 without a bundle) */
    public int $bundleStepCount = 1;

    /** @var bool Whether the stored step heads a bundle: further steps of the same kind in this turn join its card */
    public bool $isBundleHead = false;

    /**
     * @var bool Whether the call repeated a step stored earlier in the same owner turn (same tool, same arguments, still
     *     OPEN): nothing new was stored and no widget was written again; the model reads that the step already waits
     */
    public bool $isRepeatOfStepStoredInThisTurn = false;

    /**
     * @var bool Whether the call asked again, in a LATER owner turn, for a step that still waits (same tool, same
     *     arguments, OPEN and not expired): nothing new was stored, and the widget of the SAME step (for a step of a list:
     *     the card of its list) was written again into this reply
     */
    public bool $isWaitingStepShownAgain = false;

    /**
     * @var bool Whether the call stored NOTHING because a step of the same tool, asked in an earlier owner turn, still
     *     waits and this call (other arguments) would put a second card beside it
     *     ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService::findEarlierWaitingStepOfSameToolToNameFirst()}):
     *     {@see $stepConfirmationId} is that waiting step; the model reads how to show it again or how to store this call
     *     as a step of its own
     */
    public bool $isHeldForEarlierWaitingStepOfSameTool = false;

    /** @var string|null The line of the waiting step the held call names ({@see $isHeldForEarlierWaitingStepOfSameTool}) */
    public ?string $earlierWaitingStepLine = null;

    /**
     * @var string|null Where the consent came from: {@see CONSENT_SOURCE_ORDERED_IN_THIS_TURN} for the owner's order in the
     *     message of this turn; null for every other verdict (the dialogue after an explanation, a mandate, a click) and
     *     for every verdict that did not consent (a refused or failed order names its question in {@see $askedSource})
     */
    public ?string $consentSource = null;

    /**
     * @var string|null Which consent question was asked, whatever its answer: {@see ASKED_SOURCE_OWNER_ORDER} for the
     *     owner-order decision (consented, refused or failed); null for the other paths. A refusal names its question here
     *     and carries no {@see $consentSource}
     */
    public ?string $askedSource = null;

    /** @var OwnerOrderJudgement|null The answers of the owner-order decision, when it was asked */
    public ?OwnerOrderJudgement $ownerOrderJudgement = null;

    /**
     * The owner-order decision's answer over the owner's message of this turn: it consents when the judgement orders
     * exactly this step at the owner-agreed threshold ({@see OwnerOrderJudgement::isOrderOfStep()}). The consent source
     * is {@see CONSENT_SOURCE_ORDERED_IN_THIS_TURN} (set only when it consents), the asked question
     * {@see ASKED_SOURCE_OWNER_ORDER} (always), the consenting row the owner's message.
     */
    public static function decidedByOwnerOrder(OwnerConsentRequest $request, OwnerOrderJudgement $ownerOrderJudgement, int $ownerMessageIndex): static
    {
        $verdict = new static();
        $verdict->ownerOrderJudgement = $ownerOrderJudgement;
        $verdict->consentingOwnerMessageIndex = $ownerMessageIndex;
        $verdict->decidedBy = self::DECIDED_BY_DECISION_MODEL;
        $verdict->askedSource = self::ASKED_SOURCE_OWNER_ORDER;
        $verdict->ownerAgreedProbability = $ownerOrderJudgement->isOrderInOwnWords($request->minimumOwnerAgreedProbability)
            ? $ownerOrderJudgement->ownerOrderedProbability
            : $ownerOrderJudgement->ownerAgreedToProposalProbability;
        $verdict->wouldConsent = $ownerOrderJudgement->isOrderOfStep($request->minimumOwnerAgreedProbability);
        $verdict->consented = $verdict->wouldConsent;
        // only a consent has a source: a refused order is no "ordered in this turn"
        $verdict->consentSource = $verdict->consented ? self::CONSENT_SOURCE_ORDERED_IN_THIS_TURN : null;
        return $verdict;
    }

    /** Whether the step runs on the owner's order in the message of this turn. */
    public function isConsentedByOwnerOrder(): bool
    {
        return $this->consented && $this->consentSource === self::CONSENT_SOURCE_ORDERED_IN_THIS_TURN;
    }

    /** The step runs under a standing mandate: no consent question was asked. */
    public static function coveredByMandate(int $mandateId, string $actionClass): static
    {
        $verdict = new static();
        $verdict->coveringMandateActionClass = $actionClass;
        $verdict->consented = true;
        $verdict->wouldConsent = true;
        $verdict->decidedBy = self::DECIDED_BY_MANDATE;
        $verdict->coveringMandateId = $mandateId;
        return $verdict;
    }

    /** A standing mandate covered the step and the host refused it for this call: nothing runs, the model reads the reason. */
    public static function refusedUnderMandate(int $mandateId, string $actionClass, string $refusalReason): static
    {
        $verdict = static::failed(self::FAILURE_REFUSED_UNDER_MANDATE);
        $verdict->coveringMandateActionClass = $actionClass;
        $verdict->coveringMandateId = $mandateId;
        $verdict->refusalReasonUnderMandate = $refusalReason;
        return $verdict;
    }

    /** The approved order of the run's schedule does not cover the step: nothing runs, a person decides. */
    public static function notCoveredByOrder(string $actionClass, ?int $orderMandateId, ?string $reason): static
    {
        $verdict = static::failed(self::FAILURE_NOT_COVERED_BY_ORDER);
        $verdict->coveringMandateActionClass = $actionClass;
        $verdict->coveringMandateId = $orderMandateId;
        $verdict->refusalReasonUnderMandate = $reason;
        return $verdict;
    }

    /** The step is stored as asked and waits for the owner's click on its button. */
    public static function awaitingOwnerClick(int $stepConfirmationId, bool $isShownInChat): static
    {
        $verdict = static::failed(self::FAILURE_AWAITING_OWNER_CLICK);
        $verdict->stepConfirmationId = $stepConfirmationId;
        $verdict->isStepConfirmationShownInChat = $isShownInChat;
        return $verdict;
    }

    /**
     * Nothing was stored: step #`$waitingStepConfirmationId` of the same tool, asked in an earlier owner turn, still waits
     * for the owner's click, and this call (other arguments) would put a second card beside it. The call waits on that
     * step like a stored one (no question of the tool's own, no approval card); the model reads how to show the waiting
     * step again, or that the same call repeated in this turn stores a step of its own.
     */
    public static function heldForEarlierWaitingStepOfSameTool(int $waitingStepConfirmationId, string $waitingStepLine): static
    {
        $verdict = static::awaitingOwnerClick($waitingStepConfirmationId, false);
        $verdict->isHeldForEarlierWaitingStepOfSameTool = true;
        $verdict->earlierWaitingStepLine = $waitingStepLine;
        return $verdict;
    }

    /**
     * The step is stored as asked and joined the open card of step #`$bundleHeadStepConfirmationId`, which now lists
     * `$bundleStepCount` steps: no card of its own, the owner runs or discards the list with one click.
     */
    public static function awaitingOwnerClickInBundle(int $stepConfirmationId, int $bundleHeadStepConfirmationId, int $bundleStepCount): static
    {
        $verdict = static::awaitingOwnerClick($stepConfirmationId, true);
        $verdict->bundleHeadStepConfirmationId = $bundleHeadStepConfirmationId;
        $verdict->bundleStepCount = max(1, $bundleStepCount);
        return $verdict;
    }

    /** Passes without a check: no agent provenance (HTTP MCP, the harness's direct calls). */
    public static function ungated(): static
    {
        $verdict = new static();
        $verdict->consented = true;
        $verdict->wouldConsent = true;
        $verdict->decidedBy = self::DECIDED_BY_UNGATED;
        return $verdict;
    }

    /** Not a consent, for the given failure; the owner row the dialogue offered, when there was one. */
    public static function failed(string $failure, ?int $ownerMessageIndex = null): static
    {
        $verdict = new static();
        $verdict->failure = $failure;
        $verdict->consentingOwnerMessageIndex = $ownerMessageIndex;
        return $verdict;
    }

    /**
     * The decision model's answer: it reaches the thresholds only when BOTH probabilities reach theirs
     * ({@see OwnerConsentRequest::$minimumStepExplainedProbability}, {@see OwnerConsentRequest::$minimumOwnerAgreedProbability}); it CONSENTS only when it is
     * binding (`jev`) — a `shadow` verdict is recorded as {@see $wouldConsent} and never lets the step run.
     */
    public static function decided(OwnerConsentRequest $request, float $stepExplainedProbability, float $ownerAgreedProbability, ?int $ownerMessageIndex, string $decidedBy): static
    {
        $verdict = new static();
        $verdict->stepExplainedProbability = $stepExplainedProbability;
        $verdict->ownerAgreedProbability = $ownerAgreedProbability;
        $verdict->consentingOwnerMessageIndex = $ownerMessageIndex;
        $verdict->decidedBy = $decidedBy;
        $verdict->wouldConsent = $stepExplainedProbability >= $request->minimumStepExplainedProbability
            && $ownerAgreedProbability >= $request->minimumOwnerAgreedProbability;
        $verdict->consented = $verdict->wouldConsent && $decidedBy === self::DECIDED_BY_DECISION_MODEL;
        return $verdict;
    }

    /**
     * The `decidedBy` stamp of this verdict on the decision log (the turn event) — the one stamp rule of every decision
     * site: who decided (`jev`, `shadow`, `ungated`), else the
     * `fallback:*` of a decision-model call that brought no usable answer (breaker, our own gate's refusal, transport,
     * unparsable, our own error); null when no call was made for the step (the site off, no owner row, no live owner,
     * a delegation child). The verdict itself keeps its FAILURE_* vocabulary.
     */
    public function getDecisionStamp(): ?string
    {
        return $this->decidedBy ?? match ($this->failure) {
            self::FAILURE_BREAKER => AgentDecision::FALLBACK_BREAKER,
            self::FAILURE_REFUSED => AgentDecision::FALLBACK_REFUSED,
            self::FAILURE_TRANSPORT => AgentDecision::FALLBACK_TRANSPORT,
            self::FAILURE_UNPARSABLE => AgentDecision::FALLBACK_UNPARSABLE,
            self::FAILURE_ERROR => AgentDecision::FALLBACK_ERROR,
            self::FAILURE_REFUSED_UNDER_MANDATE => self::STAMP_REFUSED_UNDER_MANDATE,
            default => null,
        };
    }

    /** Whether the confirmation could not be checked (the site off, the model unavailable) — the "call again once" text. */
    public function isUncheckable(): bool
    {
        return $this->failure !== null && in_array($this->failure, self::UNCHECKABLE_FAILURES, true);
    }

    /** The text the model reads when the step is NOT done; '' for a consent. */
    public function buildModelFacingText(OwnerConsentRequest $request): string
    {
        if ($this->consented) {
            return '';
        }
        if ($this->failure === self::FAILURE_REFUSED_UNDER_MANDATE) {
            return 'NOT DONE — nothing was changed. ' . ($this->refusalReasonUnderMandate ?? 'This application does not take this step on its own here.')
                . ' Do not retry this step in this run.';
        }
        if ($this->failure === self::FAILURE_NOT_COVERED_BY_ORDER) {
            return 'NOT DONE — nothing was changed. The approved order of this scheduled task does not cover this step ('
                . ($this->refusalReasonUnderMandate ?? 'outside its permissions') . '). Do not retry it in this run: report '
                . 'that a person must decide about exactly this step — ' . $request->targetLine . '.';
        }
        if ($this->failure === self::FAILURE_AWAITING_OWNER_CLICK && $this->isHeldForEarlierWaitingStepOfSameTool) {
            $waitingStepId = $this->stepConfirmationId ?? 0;
            return 'NOT DONE YET — nothing was changed, and nothing was stored. A step of this tool, asked in an earlier turn, '
                . 'still waits for the owner\'s click: ' . ($this->earlierWaitingStepLine ?? ('#' . $waitingStepId)) . '. This call has other '
                . 'arguments. If you meant that waiting step (the owner asks to see it again, or cannot find or click its widget), '
                . 'call ' . ShowOwnerStepTool::NAME . ' with {"step": ' . $waitingStepId . '}: its widget is shown again (nothing runs). If '
                . 'the owner wants this call as a further step beside step #' . $waitingStepId . ', call this tool again with exactly '
                . 'these arguments in this turn: it is then stored as a step of its own with its own widget, and step #' . $waitingStepId
                . ' keeps waiting. The button is the question: do not ask for a yes in your text, and never say that anything ran.';
        }
        if ($this->failure === self::FAILURE_AWAITING_OWNER_CLICK && $this->isRepeatOfStepStoredInThisTurn) {
            $widgetStepId = $this->bundleHeadStepConfirmationId ?? $this->stepConfirmationId ?? 0;
            return 'NOT DONE YET — nothing was changed, and nothing new was stored: you already called this tool with exactly '
                . 'these arguments in this turn. That step (#' . ($this->stepConfirmationId ?? 0) . ') — ' . $request->targetLine
                . ' — still waits for the owner\'s click in the widget of step #' . $widgetStepId . ', which is already shown; '
                . 'no second widget was written. Do not show the step again in this turn and ' . static::CALL_AGAIN_WHILE_WAITING_TEXT . '.';
        }
        if ($this->failure === self::FAILURE_AWAITING_OWNER_CLICK && $this->isWaitingStepShownAgain) {
            $shownWidgetLine = $this->bundleHeadStepConfirmationId !== null
                ? 'the card of step #' . $this->bundleHeadStepConfirmationId . ', which lists it with the other steps of its list ('
                    . $this->bundleStepCount . ' steps), is shown again now in this reply'
                : 'its widget is shown again now in this reply';
            return 'NOT DONE YET — nothing was changed, and nothing new was stored: this step (#' . ($this->stepConfirmationId ?? 0)
                . ') — ' . $request->targetLine . ' — was asked earlier and still waits for the owner\'s click; ' . $shownWidgetLine
                . ' (the same step: the owner can click it here). It runs as stored only when the owner clicks it; you then get '
                . 'the result as a message. The button is the question: do not ask for a yes in your text (no "Shall I …?", in no '
                . 'language), do not show the step again in this turn and ' . static::CALL_AGAIN_WHILE_WAITING_TEXT . '. Tell the '
                . 'owner in one short sentence, as a statement, that the waiting step is shown again and waits for their click.';
        }
        if ($this->failure === self::FAILURE_AWAITING_OWNER_CLICK && $this->bundleHeadStepConfirmationId !== null) {
            return 'NOT DONE YET — nothing was changed in this call. The step is stored exactly as you called it (#'
                . ($this->stepConfirmationId ?? 0) . ') — ' . $request->targetLine . ' — and added to step #'
                . $this->bundleHeadStepConfirmationId . ' (' . $this->bundleStepCount . ' steps, waiting for the owner): the card of '
                . 'step #' . $this->bundleHeadStepConfirmationId . ' in the chat lists every step, and the owner runs or discards '
                . 'the whole list with one click; you then get the outcome of every step as one message. The card is the '
                . 'question: do not ask for a yes in your text (no "Shall I …?", in no language), do not show the step again in this turn and '
                . static::CALL_AGAIN_WHILE_WAITING_TEXT . '. Once all steps of the task are asked, tell the owner in one short '
                . 'sentence, as a statement, that the ' . $this->bundleStepCount . ' steps wait for their click.';
        }
        if ($this->failure === self::FAILURE_AWAITING_OWNER_CLICK) {
            return 'NOT DONE YET — nothing was changed in this call. The step is stored exactly as you called it (#'
                . ($this->stepConfirmationId ?? 0) . ') — ' . $request->targetLine . ' — and '
                . ($this->isStepConfirmationShownInChat ? 'the owner sees it in the chat now with a button to run it' : 'waits for the owner\'s click')
                . '. It runs as stored only when the owner clicks it; you then get the result as a message. The button is the '
                . 'question: do not ask for a yes in your text (no "Shall I …?", in no language), do not show the step again in this turn and '
                . static::CALL_AGAIN_WHILE_WAITING_TEXT . '. Tell the owner in one short sentence, as a statement, that the step waits '
                . 'for their click and what follows from it: ' . $request->consequenceLine . '.'
                . ($this->isBundleHead ? ' Further steps of the same kind in this turn join this card as a list; the owner runs them with the same click.' : '');
        }
        if ($this->failure === self::FAILURE_STEP_CHANGED_SINCE_SHOWN) {
            return 'NOT DONE — nothing was changed. The step the owner clicked now reads differently: ' . $request->targetLine
                . ' — ' . $request->consequenceLine . '. It needs the owner\'s click on the step as it reads now.';
        }
        if ($this->failure === self::FAILURE_ORDER_ALREADY_USED) {
            return 'NOT DONE — nothing was changed. The owner\'s order in this turn already ran this step once for this target — '
                . $request->targetLine . '. It does not run a second time on the same order. If the owner wants it again, ask them.';
        }
        if ($this->failure === self::FAILURE_NO_CLICK_CARD) {
            return 'NOT DONE — nothing was changed. This step runs only on the owner\'s click on its card, and no card can '
                . 'reach the owner here; a typed yes never counts for it. Tell the owner that this step — ' . $request->targetLine
                . ' — needs their click and that they can ask for it again in a written chat. Do not retry it here.';
        }
        if ($this->failure === self::FAILURE_DELEGATION_CHILD) {
            return 'NOT DONE — this step needs the owner\'s explicit confirmation, which only the main conversation can obtain. '
                . 'Report back that the owner must confirm: ' . $request->targetLine . '. Do not retry.';
        }
        if ($this->failure === self::FAILURE_NO_CONVERSATION) {
            return 'NOT DONE — nothing was changed. This step needs the owner\'s explicit confirmation, and this call carries no '
                . 'conversation to read it from. Do not retry.';
        }
        if ($this->failure === self::FAILURE_NO_LIVE_OWNER) {
            return 'NOT DONE — this step needs the owner\'s explicit confirmation, and no owner takes part in this run. Report '
                . 'that the owner must confirm: ' . $request->targetLine . '. Do not retry.';
        }
        if ($this->isUncheckable()) {
            return 'NOT DONE — nothing was changed. The owner\'s confirmation could not be checked right now. Call this tool '
                . 'again once; if it fails again, tell the owner the step could not be done right now.';
        }
        return 'NOT DONE — nothing was changed. This step needs the owner\'s explicit confirmation. Ask the owner explicitly '
            . 'about exactly this step — ' . $request->targetLine . ' — and tell them the consequence: ' . $request->consequenceLine
            . '. A decision model evaluates the owner\'s answer; call this tool again with the SAME arguments only AFTER the '
            . 'owner confirmed.';
    }
}
