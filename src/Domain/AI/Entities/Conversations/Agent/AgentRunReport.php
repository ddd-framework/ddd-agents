<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\RunReportTexts\AgentRunReportTexts;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolAttributeCatalog;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolOverlays;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolOwnerFacingSubject;
use DDD\Domain\AI\Services\Conversations\AgentOwnerFacingTextTranslationService;
use DDD\Domain\Base\Entities\Translatable\Translatable;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Services\DDDService;
use Throwable;

/**
 * The RUN REPORT of an agent run that ended on an abnormal/unattended terminal: the honest, delivered
 * account of WHAT was completed, WHAT remains (as task-plan tree paths), WHICH items are blocked and why (with the
 * `requiresUserAction` call-to-action and the `retryable` "will retry" wording), and WHY the run stopped.
 *
 * STRICTLY TEMPLATE-BASED — ZERO model calls (on the budget terminal any model call
 * re-throws AiBudgetExceededException, the exact poison loop that forced the finalize handler's budget exemption).
 * The summary outcome is read ONLY when already loaded (`isset` — the summary is an Argus READ-THROUGH cache whose
 * lazy-load IS a generation; the composer must never trigger it). ValueObject, transient — the delivered TEXT is
 * what persists (as the terminal chat message); the obligation bookkeeping lives on
 * {@see AIConversation::$reportOwedAt}/{@see AIConversation::$reportDeliveredAt}.
 *
 * TRANSLATION: one app translation key per rendered LINE, every dynamic part a `%placeholder%` — word order and
 * punctuation belong to the translation, never to code. Count-dependent lines are one key whose plural wording is
 * selected through the MANY context ({@see translatePlural}); only list joiners (`; `, ` | `) stay in code.
 *
 * @phpstan-consistent-constructor
 */
class AgentRunReport extends ValueObject
{
    // The KNOWN stop reasons — the report OWNS this vocabulary (every string doubles as its translation key in
    // the app translation admin, so a wording tweak at a call site would silently drop the translation; call
    // sites reference the consts instead of re-typing the sentence).
    public const string STOP_REASON_REPEATED_STEP_WITHOUT_PROGRESS = AgentRunReportTexts::STOP_REASON_REPEATED_STEP_WITHOUT_PROGRESS_MESSAGE;
    public const string STOP_REASON_COST_BUDGET_USED_UP = AgentRunReportTexts::STOP_REASON_COST_BUDGET_USED_UP_MESSAGE;
    public const string STOP_REASON_STEP_BUDGET_USED_UP = AgentRunReportTexts::STOP_REASON_STEP_BUDGET_USED_UP_MESSAGE;
    /** The model ended its step with neither a text nor a tool call, also after being asked again (the stall give-up). */
    public const string STOP_REASON_MODEL_GAVE_NO_ANSWER = AgentRunReportTexts::STOP_REASON_MODEL_GAVE_NO_ANSWER_MESSAGE;
    public const string STOP_REASON_RUN_ENDED_UNEXPECTEDLY = AgentRunReportTexts::STOP_REASON_RUN_ENDED_UNEXPECTEDLY_MESSAGE;
    public const string STOP_REASON_NO_PROGRESS_ON_REQUEST = AgentRunReportTexts::STOP_REASON_NO_PROGRESS_ON_REQUEST_MESSAGE;
    /** Owner-facing sentences the inline terminals translate before the report names them ({@see AgentRunTerminalReport}). */
    public const string STOP_REASON_MONTHLY_AI_BUDGET_USED_UP = AgentRunReportTexts::STOP_REASON_MONTHLY_AI_BUDGET_USED_UP_MESSAGE;
    public const string STOP_REASON_AI_SERVICE_ERROR = AgentRunReportTexts::STOP_REASON_AI_SERVICE_ERROR_MESSAGE;

    /**
     * @var string[] The stop reasons of a safety brake (the step and the cost budget): the run stopped although nothing
     *      went wrong. Only these may end on the closing message ({@see deliversClosingMessage()}); an error or failure
     *      stop (a provider error, the monthly AI budget, a run that ended unexpectedly, a stall or repeat give-up)
     *      keeps the report that names its reason.
     */
    public const array SAFETY_BRAKE_STOP_REASONS = [
        self::STOP_REASON_STEP_BUDGET_USED_UP,
        self::STOP_REASON_COST_BUDGET_USED_UP,
    ];

    /** @var int Open items shown by TITLE in the report — beyond this only a "… and N more" count (a 25-item plan rendered as an unreadable wall). */
    public const int MAX_OPEN_ITEMS_IN_REPORT = 3;


    /** @var string WHY the run stopped, in plain words — one of the STOP_REASON_* constants (or a caller-derived line). */
    public string $stopReason = '';

    /**
     * @var string The customer's configured interface language — drives the translation of the report ({@see AgentOwnerFacingTextTranslationService})
     * SCAFFOLD (the item paths and statusNotes are already in the conversation's language, the model wrote
     * them; a hardcoded English frame would be delivered verbatim into non-English conversations). Keys = the
     * English source strings (app translation admin); a missing key degrades to the English key itself.
     * Stamped by {@see composeFromConversation}.
     */
    public string $languageCode = 'en';

    /** @var string[] Completed items as tree paths. */
    public array $doneItemPaths = [];

    /** @var string[] Still-open items as tree paths — the work the run did NOT finish. */
    public array $openItemPaths = [];

    /**
     * @var string[] The {@see TaskPlanItem::$ownerFacingTitle}s of the still-open leaves that carry one —
     * the ONLY item names the customer message quotes ("Next up: …"). Items without a title are counted
     * (via {@see $openItemPaths}) but never named.
     */
    public array $openItemOwnerFacingTitles = [];

    /** @var string[] Blocked items as already translated "title — reason" lines (call-to-action/retry wording included). */
    public array $blockedItemLines = [];

    /**
     * @var string[] Not-applicable items as translated "title — reason" lines — judged irrelevant to this space, NOT a
     * blocker.
     */
    public array $notApplicableItemLines = [];

    /** @var bool Whether the conversation has a task plan — without one, whether work remains is unknown. */
    public bool $hasTaskPlan = false;

    /**
     * @var bool Whether the plan still has items the agent owes ({@see TaskPlanItems::hasOwedOpenItems()}). A plan
     *      without them (all done, or the rest blocked or not applicable) gets the closing message
     *      ({@see toChatMessageText()}): "reply continue" there asked the owner to resume work that was over.
     */
    public bool $hasOwedOpenItems = false;

    /**
     * @var bool Whether the plan was written in the CURRENT turn ({@see TaskPlan::wasUpdatedInTurn()} under the newest
     *      turn initiator). A finished plan of an EARLIER request stays the active plan where it is not retired; a stop
     *      on the owner's next request is no closing of that plan.
     */
    public bool $taskPlanWasUpdatedInCurrentTurn = false;

    /**
     * @var int Open leaves that wait only for the owner's answer to their widget ({@see TaskPlanItem::isAwaitingOwnerOffer()}):
     *      not owed by the agent, not done either — the closing message says it waits for the owner's answer.
     */
    public int $awaitingOwnerAnswerItemCount = 0;

    /** @var string|null The last persisted summary OUTCOME — enrichment only, never freshly generated. */
    public ?string $summaryOutcome = null;

    /**
     * @var string[] The owner-facing titles of what the cut turn SAVED ({@see AgentPausedTurnRecord::savedWriteToolNames()}
     *      through the tool's {@see MCPToolOwnerFacingSubject}) — the line the owner never got before: a turn cut by the
     *      step budget had saved several things, and the report counted items instead.
     */
    public array $savedTitles = [];

    /**
     * Compose the report from the conversation's PERSISTED state — pure assembly, no repo, no model call.
     * `$stopReason` comes from the terminal that stamps the obligation (the loop knows it directly; the sweep
     * derives it from the newest ERROR message or falls back to a generic line) and is already translated by
     * the caller.
     */
    public static function composeFromConversation(AIConversation $conversation, string $stopReason, ?AgentPausedTurnRecord $pausedTurnRecord = null): static
    {
        $agentRunReport = new static();
        $agentRunReport->stopReason = $stopReason;
        foreach ($pausedTurnRecord?->savedWriteToolNames() ?? [] as $savedWriteToolName) {
            $savedTitle = self::ownerFacingTitleForWriteTool($savedWriteToolName);
            if (!in_array($savedTitle, $agentRunReport->savedTitles, true)) {
                $agentRunReport->savedTitles[] = $savedTitle;
            }
        }
        $agentRunReport->languageCode = $conversation->resolveReplyLanguageCode();
        // isset, never `->summary` — the summary lazy-load is an Argus read-through GENERATION.
        $summary = isset($conversation->summary) ? $conversation->summary : null;
        $agentRunReport->summaryOutcome = ($summary !== null && isset($summary->outcome)) ? $summary->outcome : null;

        $taskPlan = $conversation->getTaskPlan();
        if ($taskPlan?->items !== null) {
            $agentRunReport->hasTaskPlan = true;
            $agentRunReport->hasOwedOpenItems = $taskPlan->items->hasOwedOpenItems();
            $currentTurnInitiatorMessageIndex = isset($conversation->messages) ? $conversation->messages->getNewestInitiatorMessageIndex() : null;
            $agentRunReport->taskPlanWasUpdatedInCurrentTurn = $currentTurnInitiatorMessageIndex !== null
                && $taskPlan->wasUpdatedInTurn($currentTurnInitiatorMessageIndex);
            $agentRunReport->collectItemPaths($taskPlan->items);
        }
        return $agentRunReport;
    }

    /** Sort every node of the plan into done/open/blocked report buckets (paths like "Bookings > Confirm slot"). */
    protected function collectItemPaths(TaskPlanItems $taskPlanItems): void
    {
        foreach ($taskPlanItems->buildItemAddresses()->getElements() as $taskPlanItemAddress) {
            // a blocked or not-applicable container prunes its subtree — its own line covers the children
            if ($taskPlanItemAddress->isInsideTerminalContainer) {
                continue;
            }
            $taskPlanItem = $taskPlanItemAddress->item;
            $itemPath = $taskPlanItemAddress->textPath;
            if ($taskPlanItem->status === TaskPlanItem::STATUS_BLOCKED) {
                // Item names come EXCLUSIVELY from ownerFacingTitle (blueprint-maintained customer copy);
                // an item without one falls back to its statusNote alone — the model wrote the note short
                // and in the conversation's language. Never quote $text: it is agent instruction prose.
                $blockedItemTitle = $taskPlanItem->ownerFacingTitle !== null ? $this->translate($taskPlanItem->ownerFacingTitle) : null;
                // A note the platform wrote in fixed English is translated here like the fixed suffixes; the
                // model's own notes are already in the conversation's language.
                $fixedEnglishBlockedStatusNote = $taskPlanItem->getFixedEnglishBlockedStatusNote();
                $blockedStatusNote = $fixedEnglishBlockedStatusNote !== null
                    ? $this->translate($fixedEnglishBlockedStatusNote)
                    : (string)($taskPlanItem->statusNote ?? $this->translate(AgentRunReportTexts::NO_REASON_GIVEN_MESSAGE));
                $this->blockedItemLines[] = $this->renderBlockedItemLine(
                    $blockedItemTitle,
                    $blockedStatusNote,
                    $taskPlanItem->requiresUserAction,
                    $taskPlanItem->retryable
                );
                continue; // blocked prunes its subtree — the named blocker covers the children
            }
            if ($taskPlanItem->status === TaskPlanItem::STATUS_NOT_APPLICABLE) {
                $notApplicableItemTitle = $taskPlanItem->ownerFacingTitle !== null ? $this->translate($taskPlanItem->ownerFacingTitle) : null;
                $notApplicableStatusNote = (string)($taskPlanItem->statusNote ?? $this->translate(AgentRunReportTexts::NOT_APPLICABLE_MESSAGE));
                // Without a title the bare note IS the line — model text or the already translated fallback.
                $this->notApplicableItemLines[] = $notApplicableItemTitle !== null
                    ? $this->translate(AgentRunReportTexts::ITEM_LINE_MESSAGE, ['title' => $notApplicableItemTitle, 'note' => $notApplicableStatusNote])
                    : $notApplicableStatusNote;
                continue; // not-applicable prunes its subtree — the judgment covers the children
            }
            if ($taskPlanItem->isOpen()) {
                // an open container is named by its open descendants, which name the remainder precisely
                if ($taskPlanItemAddress->isLeaf) {
                    $this->openItemPaths[] = $itemPath;
                    if ($taskPlanItem->isAwaitingOwnerOffer()) {
                        $this->awaitingOwnerAnswerItemCount++;
                    }
                    if ($taskPlanItem->ownerFacingTitle !== null) {
                        $this->openItemOwnerFacingTitles[] = $taskPlanItem->ownerFacingTitle;
                    }
                }
                continue;
            }
            // A done PARENT is not counted: the progress line counts LEAVES only (a parent and its children counted
            // twice made "9 of 17" mean nothing to the owner); its children are walked and counted themselves.
            if (!$taskPlanItemAddress->isLeaf) {
                continue;
            }
            $statusNote = trim((string)($taskPlanItem->statusNote ?? ''));
            $this->doneItemPaths[] = $itemPath . ($statusNote !== '' ? ' — ' . $statusNote : '');
        }
    }

    /**
     * One blocked item as ONE translated line: the call-to-action / retry wording is part of the key, so each
     * language places it itself. Without a title and without a suffix the bare note is the line (no key: it is
     * model text or the already translated "no reason given").
     */
    protected function renderBlockedItemLine(?string $blockedItemTitle, string $blockedStatusNote, bool $requiresUserAction, bool $retryable): string
    {
        $linePlaceholders = ['title' => (string)$blockedItemTitle, 'note' => $blockedStatusNote];
        if ($blockedItemTitle !== null) {
            if ($requiresUserAction) {
                return $this->translate(AgentRunReportTexts::ITEM_LINE_NEEDS_OWNER_ACTION_MESSAGE, $linePlaceholders);
            }
            if ($retryable) {
                return $this->translate(AgentRunReportTexts::ITEM_LINE_WILL_BE_RETRIED_MESSAGE, $linePlaceholders);
            }
            return $this->translate(AgentRunReportTexts::ITEM_LINE_MESSAGE, $linePlaceholders);
        }
        if ($requiresUserAction) {
            return $this->translate(AgentRunReportTexts::NOTE_NEEDS_OWNER_ACTION_MESSAGE, $linePlaceholders);
        }
        if ($retryable) {
            return $this->translate(AgentRunReportTexts::NOTE_WILL_BE_RETRIED_MESSAGE, $linePlaceholders);
        }
        return $blockedStatusNote;
    }

    /**
     * The owner-facing stop reason of a turn that ended because automated work is not permitted right now. The entity
     * next to the account is named with the application's word ({@see AgentApplicationWording::$billingEntityName}).
     */
    public static function buildStopReasonAutomationPaused(): string
    {
        return 'automated work is paused for your account or ' . AgentApplicationWording::current()->billingEntityName
            . ' — I continue once it is active again.';
    }

    /**
     * The user-facing report TEXT — the terminal chat message's content (replaces the generic fallback texts at
     * loop terminals; the sweep delivers the same text late). Plain sections, no markdown tables; empty buckets
     * are omitted so a plan-less run still yields an honest two-liner.
     */
    public function toChatMessageText(): string
    {
        if ($this->deliversClosingMessage()) {
            return $this->toClosingMessageText();
        }
        $reportLines = [
            $this->translate(AgentRunReportTexts::PAUSED_HERE_WITH_REASON_MESSAGE, ['reason' => $this->translate($this->stopReason)]),
        ];
        // The customer WATCHED the completed work happen in the chat right above — a progress counter is honest
        // and readable; re-listing every internal task title plus its status note produced an unreadable insider
        // wall (every path of a seeded plan, like "Step 1 — Intake: …", dumped
        // into one paragraph).
        $doneCount = count($this->doneItemPaths);
        $totalCount = $doneCount + count($this->openItemPaths)
            + count($this->blockedItemLines) + count($this->notApplicableItemLines);
        if ($this->savedTitles !== []) {
            // The cut turn's landed writes, by subject — the owner was never told before the pause.
            $reportLines[] = '';
            $reportLines[] = $this->translate(AgentRunReportTexts::SAVED_IN_THIS_STRETCH_MESSAGE) . ' ' . implode(', ', array_map(fn (string $savedTitle): string => $this->translate($savedTitle), $this->savedTitles)) . '.';
        }
        if ($totalCount > 0) {
            $reportLines[] = '';
            $reportLines[] = $this->translatePlural(
                AgentRunReportTexts::PROGRESS_SO_FAR_MESSAGE,
                AgentRunReportTexts::PROGRESS_SO_FAR_STEPS_MESSAGE,
                $totalCount,
                ['done' => (string)$doneCount, 'total' => (string)$totalCount]
            );
        }
        // Only EXPLICIT customer titles are ever named ({@see TaskPlanItem::$ownerFacingTitle}, blueprint-
        // maintained English source strings run through the translation layer). Items without one — every
        // model-created item, and untitled seed items — stay in the progress counter only. This replaces the
        // former 60-char length heuristic, which let short internal titles leak verbatim.
        $shownOpenItemTitles = [];
        foreach (array_unique($this->openItemOwnerFacingTitles) as $openItemOwnerFacingTitle) {
            if (count($shownOpenItemTitles) >= self::MAX_OPEN_ITEMS_IN_REPORT) {
                break;
            }
            $shownOpenItemTitles[] = $this->translate($openItemOwnerFacingTitle);
        }
        if ($shownOpenItemTitles !== []) {
            $shownOpenItemsText = implode('; ', $shownOpenItemTitles);
            $remainingOpenCount = count($this->openItemPaths) - count($shownOpenItemTitles);
            $reportLines[] = '';
            $reportLines[] = $remainingOpenCount > 0
                ? $this->translatePlural(
                    AgentRunReportTexts::NEXT_UP_AND_MORE_MESSAGE,
                    AgentRunReportTexts::NEXT_UP_AND_MORE_MESSAGE,
                    $remainingOpenCount,
                    ['items' => $shownOpenItemsText, 'count' => (string)$remainingOpenCount]
                )
                : $this->translate(AgentRunReportTexts::NEXT_UP_MESSAGE, ['items' => $shownOpenItemsText]);
        }
        if ($this->blockedItemLines !== []) {
            // blocked stays DETAILED — the reason + call-to-action is exactly what the customer must act on
            $reportLines[] = '';
            $reportLines[] = $this->translate(AgentRunReportTexts::BLOCKED_MESSAGE, ['items' => implode(' | ', $this->blockedItemLines)]);
        }
        if ($this->notApplicableItemLines !== []) {
            $reportLines[] = '';
            $reportLines[] = $this->translate(
                AgentApplicationWording::current()->runReportNotApplicableItemsSentence,
                ['items' => implode(' | ', $this->notApplicableItemLines)]
            );
        }
        $reportLines[] = '';
        $reportLines[] = $this->translate(AgentRunReportTexts::REPLY_CONTINUE_MESSAGE);
        return implode("\n", $reportLines);
    }

    /**
     * Whether the task plan owes nothing: a plan without owed open items (every item done, or the rest blocked or not
     * applicable, or open only on the owner's answer to its widget). Without a plan whether work remains is unknown.
     * A plan fact only — whether the report becomes the closing message is {@see deliversClosingMessage()}.
     */
    public function endsWithoutOwedWork(): bool
    {
        return $this->hasTaskPlan && !$this->hasOwedOpenItems;
    }

    /** Whether the stop reason is a safety brake ({@see SAFETY_BRAKE_STOP_REASONS}), not an error or a failure. */
    public function stoppedOnSafetyBrake(): bool
    {
        return in_array($this->stopReason, self::SAFETY_BRAKE_STOP_REASONS, true);
    }

    /**
     * Whether {@see toChatMessageText()} is the closing message instead of the pause report: the plan owes nothing
     * ({@see endsWithoutOwedWork()}), it was written in the current turn (a finished plan of an earlier request says
     * nothing about this one) and the run stopped on a safety brake. An error or failure stop keeps its reason.
     */
    public function deliversClosingMessage(): bool
    {
        return $this->endsWithoutOwedWork() && $this->taskPlanWasUpdatedInCurrentTurn && $this->stoppedOnSafetyBrake();
    }

    /**
     * The signal source the report's chat row carries: the closing message hands the turn to the owner
     * ({@see AIConversationMessage::SIGNAL_SOURCE_OWNER_REPORT_WITH_QUESTION}: the owner's next row is a real reply,
     * no "continue after pause" note), the pause report is {@see AIConversationMessage::SIGNAL_SOURCE_OWNER_REPORT}
     * (the owner's next row continues the paused work). The same split as the budget closing step.
     */
    public function getChatMessageSignalSource(): string
    {
        return $this->deliversClosingMessage()
            ? AIConversationMessage::SIGNAL_SOURCE_OWNER_REPORT_WITH_QUESTION
            : AIConversationMessage::SIGNAL_SOURCE_OWNER_REPORT;
    }

    /**
     * The terminal message of a run a safety brake stopped after its plan had no owed item left: no "I paused here",
     * no stop reason and no "reply continue" — there is nothing to continue. Its first line: waiting for the owner's
     * answer (an item open only on the owner's answer to its widget), "Nothing of the plan could be done." (no item
     * done: all blocked or not applicable), "done as far as I could take it" (a blocked item) or "The task is done.".
     * Then what was saved, the done count (left out at 0 done) and every blocked and not-applicable item with its
     * reason, which is what the owner acts on.
     */
    public function toClosingMessageText(): string
    {
        $doneCount = count($this->doneItemPaths);
        if ($this->awaitingOwnerAnswerItemCount > 0) {
            $closingLine = $this->translate(AgentRunReportTexts::WAITING_FOR_ANSWER_MESSAGE);
        } elseif ($doneCount === 0) {
            $closingLine = $this->translate(AgentRunReportTexts::NOTHING_OF_THE_PLAN_DONE_MESSAGE);
        } elseif ($this->blockedItemLines !== []) {
            $closingLine = $this->translate(AgentRunReportTexts::TASK_DONE_AS_FAR_AS_POSSIBLE_MESSAGE);
        } else {
            $closingLine = $this->translate(AgentRunReportTexts::TASK_DONE_MESSAGE);
        }
        $reportLines = [$closingLine];
        if ($this->savedTitles !== []) {
            $reportLines[] = '';
            $reportLines[] = $this->translate(AgentRunReportTexts::SAVED_IN_THIS_STRETCH_MESSAGE) . ' ' . implode(', ', array_map(fn (string $savedTitle): string => $this->translate($savedTitle), $this->savedTitles)) . '.';
        }
        $totalCount = $doneCount + count($this->openItemPaths) + count($this->blockedItemLines) + count($this->notApplicableItemLines);
        if ($doneCount > 0) {
            $reportLines[] = '';
            $reportLines[] = $this->translatePlural(
                AgentRunReportTexts::DONE_COUNT_MESSAGE,
                AgentRunReportTexts::DONE_COUNT_PLURAL_WORDING,
                $totalCount,
                ['done' => (string)$doneCount, 'total' => (string)$totalCount]
            );
        }
        if ($this->blockedItemLines !== []) {
            $reportLines[] = '';
            $reportLines[] = $this->translate(AgentRunReportTexts::BLOCKED_MESSAGE, ['items' => implode(' | ', $this->blockedItemLines)]);
        }
        if ($this->notApplicableItemLines !== []) {
            $reportLines[] = '';
            $reportLines[] = $this->translate(
                AgentApplicationWording::current()->runReportNotApplicableItemsSentence,
                ['items' => implode(' | ', $this->notApplicableItemLines)]
            );
        }
        return implode("\n", $reportLines);
    }

    /**
     * The two-line pause FOOTER under a model-written closing message (the budget closing step): the progress line
     * and the continue invitation — what the eval's pause definition and the owner's "continue" key on. Appended by
     * the loop only when autonomous work remains; a closing message that ends on an owner question gets none.
     * `$invitesOwnerToContinue` false (an unattended scheduled run: nobody reads the chat, the text goes out by mail)
     * leaves the continue invitation out.
     */
    public function toPauseFooterText(bool $invitesOwnerToContinue = true): string
    {
        $doneCount = count($this->doneItemPaths);
        $totalCount = $doneCount + count($this->openItemPaths) + count($this->blockedItemLines) + count($this->notApplicableItemLines);
        $footerLines = [$this->translate(AgentRunReportTexts::PAUSED_HERE_MESSAGE) . ' ' . $this->translate($this->stopReason)];
        if ($totalCount > 0) {
            $footerLines[] = $this->translate(
                AgentRunReportTexts::PROGRESS_SO_FAR_STEPS_MESSAGE,
                ['done' => (string)$doneCount, 'total' => (string)$totalCount]
            );
        }
        if ($invitesOwnerToContinue) {
            $footerLines[] = $this->translate(AgentRunReportTexts::REPLY_CONTINUE_MESSAGE);
        }
        return implode("\n", $footerLines);
    }

    /**
     * The owner-facing title of a write tool's subject, untranslated source string: the subject of the application's
     * tool overlay ({@see MCPToolOverlays}), else the subject the tool declares ({@see MCPToolOwnerFacingSubject}); a write tool without one is named by its verb-less camel-case words — readable,
     * never a raw tool name.
     */
    public static function ownerFacingTitleForWriteTool(string $toolName): string
    {
        $overlaidOwnerFacingSubject = MCPToolOverlays::getApplicationOverlays()->findOverlayOfTool($toolName)?->ownerFacingSubject;
        if ($overlaidOwnerFacingSubject !== null) {
            return $overlaidOwnerFacingSubject;
        }
        $ownerFacingSubject = MCPToolAttributeCatalog::getAttributeOfToolName($toolName, MCPToolOwnerFacingSubject::class);
        if ($ownerFacingSubject !== null) {
            return $ownerFacingSubject->subject;
        }
        // "updateFooBar" → "Foo bar": the verb goes, the rest reads as words
        $words = preg_split('/(?=[A-Z])/', $toolName) ?: [$toolName];
        array_shift($words);
        $title = trim(strtolower(implode(' ', $words)));
        return $title === '' ? $toolName : ucfirst($title);
    }

    /**
     * One scaffold string through the app translation layer, in the report's language — key = the English
     * source string; a key missing in the translation store degrades to the English text itself. The known
     * stop-reason lines run through the same path, so their translations are admin-managed too. NOT free:
     * each key is a Redis get and, on a cache miss, one translation-store query — acceptable on the run-failure
     * path this report is composed on, but the reason the container-less unit tests exercise the degradation
     * branch.
     */
    protected function translate(string $englishSourceKey, array $placeholders = []): string
    {
        return $this->translateInContext($englishSourceKey, $englishSourceKey, Translatable::CONTEXT_ONE, $placeholders);
    }

    /**
     * A count-dependent line: ONE key (the singular English) whose plural wording lives in the key's MANY
     * value. The plural English is the degradation text for any count but 1, so a store without values still
     * renders correct English.
     */
    protected function translatePlural(string $singularEnglishKey, string $pluralEnglishWording, int $count, array $placeholders): string
    {
        if ($count === 1) {
            return $this->translateInContext($singularEnglishKey, $singularEnglishKey, Translatable::CONTEXT_ONE, $placeholders);
        }
        $pluralLine = $this->translateInContext($singularEnglishKey, $pluralEnglishWording, Translatable::CONTEXT_MANY, $placeholders);
        // an application's translation layer may answer the KEY (the English singular) and ignore the fallback — never
        // serve the English singular for a plural count.
        $englishSingularLine = Translatable::replacePlaceholders($singularEnglishKey, $placeholders);
        return $pluralLine === $englishSingularLine
            ? Translatable::replacePlaceholders($pluralEnglishWording, $placeholders)
            : $pluralLine;
    }

    /**
     * The shared translation of {@see translate} and {@see translatePlural}
     * ({@see AgentOwnerFacingTextTranslationService::translateOwnerFacingText()}), with the failure-path degradation for
     * a process without the service (a container-less unit test).
     */
    protected function translateInContext(string $englishSourceKey, string $englishFallbackText, string $translationContext, array $placeholders): string
    {
        try {
            /** @var AgentOwnerFacingTextTranslationService $agentOwnerFacingTextTranslationService */
            $agentOwnerFacingTextTranslationService = DDDService::instance()->getService(AgentOwnerFacingTextTranslationService::class);
            return $agentOwnerFacingTextTranslationService->translateOwnerFacingText(
                $englishSourceKey,
                $this->languageCode,
                $placeholders,
                $englishFallbackText,
                $translationContext
            );
        } catch (Throwable $translationError) {
            // The report runs on the run's FAILURE path — a missing translation service must never take the delivered
            // report down with it; the English text (placeholders applied) is the honest degradation.
            try {
                DDDService::instance()->getLogger()->error(
                    'AgentRunReport: translation failed, degrading to English: ' . $translationError->getMessage()
                );
            } catch (Throwable) {
            }

            // The English text with its placeholders filled — a degraded report still says "3 of 5", never "%done%".
            $placeholderMap = [];
            foreach ($placeholders as $placeholderName => $placeholderValue) {
                $placeholderMap['%' . $placeholderName . '%'] = (string)$placeholderValue;
            }
            return $placeholderMap === [] ? $englishFallbackText : strtr($englishFallbackText, $placeholderMap);
        }
    }
}
