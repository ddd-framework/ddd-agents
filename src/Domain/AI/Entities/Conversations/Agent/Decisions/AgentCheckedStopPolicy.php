<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentApplicationWording;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanEvidence;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The CHECKED-STOP policy of a final answer, pure: whether a
 * premature final answer is bounced back to the model (one rule), the text that bounces it, and whether the
 * turn-closing decision model is asked at all. The loop reads the plan and the turn's facts and asks this policy; nothing here reads a repository.
 */
class AgentCheckedStopPolicy extends ValueObject
{
    /**
     * Checked-stop bounce cap PER CHUNK: one rejection, then the stop is accepted — the anti-infinite-loop
     * escape valve. Per chunk, not per turn: a long run yields into chunks and each chunk may stop early once.
     */
    public const int MAX_BOUNCES_PER_CHUNK = 1;

    /**
     * The ONE checked-stop rule, pure: a final answer is rejected when ALL hold —
     * - a task plan exists and THIS turn touched it (an item written or resolved in the turn — a leftover plan of an
     *   earlier turn never rejects a conversational reply) or a work signal started the turn (a work order re-seeds its
     *   plan unstamped, and no owner opened the turn);
     * - the model still owes open items once the candidate text's own evidence is counted (`$candidateTextEvidence`:
     *   a widget or a delivered answer in this text closes its leaf at the turn end; blocked items satisfy the stop);
     * - the text hands nothing to the owner — no question, no widget awaiting the owner or ending the purpose;
     * - the chunk has not used its one rejection;
     * - the text is not the opener of a kickoff the present owner has not answered yet
     *   (`$answersKickoffBeforeTheOwnerSpoke`: nothing can be owed before the owner spoke);
     * - no work runs whose end wakes the conversation (`$workThatWakesTheConversationIsUnfinished`: a sub-agent, a
     *   background job, a wake-up): the text then ends only this stretch, the open items wait for that end, the plan stays
     *   active, and the stretch the end opens is checked again.
     * A model that never creates a plan is never rejected.
     */
    public static function shouldBounceCheckedStop(
        ?TaskPlan $taskPlan,
        int $currentTurnInitiatorMessageIndex,
        int $bounceSignalsInCurrentChunk,
        bool $turnInitiatedByWorkSignal,
        bool $finalTextHandsTheTurnToTheOwner,
        ?TaskPlanEvidence $candidateTextEvidence = null,
        bool $answersKickoffBeforeTheOwnerSpoke = false,
        bool $workThatWakesTheConversationIsUnfinished = false
    ): bool {
        if ($taskPlan === null || !isset($taskPlan->items)
            || $finalTextHandsTheTurnToTheOwner
            || $answersKickoffBeforeTheOwnerSpoke
            || $workThatWakesTheConversationIsUnfinished
            || $bounceSignalsInCurrentChunk >= self::MAX_BOUNCES_PER_CHUNK
        ) {
            return false;
        }
        $planTouchedThisTurn = $taskPlan->wasUpdatedInTurn($currentTurnInitiatorMessageIndex)
            || $taskPlan->wasResolvedInTurn($currentTurnInitiatorMessageIndex);
        if (!$planTouchedThisTurn && !$turnInitiatedByWorkSignal) {
            return false;
        }
        return $candidateTextEvidence !== null
            ? $taskPlan->items->hasOwedOpenItemsAfterCandidateTextEvidence($candidateTextEvidence)
            : $taskPlan->items->hasOwedOpenItems();
    }

    /**
     * The ONE checked-stop bounce text: the open items by key and plan-line title, split the way the
     * plan line splits them — the items the model ticks (finish and tick `done` with a `statusNote`, or mark them
     * `blocked` / `not_applicable` with a concrete `statusNote`) and the items the record closes (do their work; never
     * tick them done), and the items whose result is text in the answer (write that text now; never tick them) — or end
     * on the one question an item needs; when the owner ordered a stop (stop, wait, not now),
     * no item is worked and the final answer repeats what was said and names the items that stay open; otherwise the final
     * answer reports the result of every item. The next answer is accepted as it is
     * ({@see MAX_BOUNCES_PER_CHUNK}). A stretch that reads the results of background work (sub-agents, jobs, wake-ups) is
     * told to tick from them, never to run again what already ran (the results arrive as notifications; a delegation stored
     * before the sub-agent records existed carries them in its `delegate` tool result). A call the platform refused for
     * now in this stretch and nothing has run since (`$toolNamesOfStandingTemporaryRefusals`) is named: its item is marked
     * blocked and retryable, the call is not repeated.
     *
     * @param string[] $toolNamesOfStandingTemporaryRefusals {@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnMessages::getToolNamesOfStandingTemporaryRefusals()}
     */
    public static function buildCheckedStopBounceText(TaskPlan $taskPlan, bool $isFoldTurn = false, array $toolNamesOfStandingTemporaryRefusals = []): string
    {
        return static::buildCheckedStopBounceTextWithBusyServiceRefusals($taskPlan, $isFoldTurn, $toolNamesOfStandingTemporaryRefusals, []);
    }

    /**
     * {@see buildCheckedStopBounceText()}, with the standing refusals of a busy service that named its retry time
     * (`$toolNamesOfStandingBusyServiceRefusals`, {@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnMessages::getToolNamesOfStandingBusyServiceRefusals()})
     * named apart: their own answer said to retry after that time, so the bounce says to wait and retry, and to mark
     * the item blocked once the call met the cap of refusals for now
     * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentRepeatedToolCallCheck::findMaxTemporaryRefusalsPerTurn()}).
     * A name in both lists is named as a busy service's only.
     *
     * @param string[] $toolNamesOfStandingTemporaryRefusals
     * @param string[] $toolNamesOfStandingBusyServiceRefusals
     */
    public static function buildCheckedStopBounceTextWithBusyServiceRefusals(TaskPlan $taskPlan, bool $isFoldTurn, array $toolNamesOfStandingTemporaryRefusals, array $toolNamesOfStandingBusyServiceRefusals): string
    {
        $toolNamesOfStandingTemporaryRefusals = array_values(array_diff($toolNamesOfStandingTemporaryRefusals, $toolNamesOfStandingBusyServiceRefusals));
        // an answer-text item is never ticked: it is named in its own group
        $modelTickedItemLines = $taskPlan->items?->getOwedOpenItemTitleLines(false, false) ?? [];
        $recordClosedItemLines = $taskPlan->items?->getOwedOpenItemTitleLines(true, false) ?? [];
        $answerTextItemLines = $taskPlan->items?->getOwedOpenAnswerTextItemTitleLines() ?? [];
        $foldPrefix = $isFoldTurn
            ? 'The results of your background work are above (its notifications, or the `delegate` tool result of an earlier delegation) — tick the item(s) it completed via set_task_status '
                . 'with the result as the statusNote (do NOT run again what already ran, do NOT call check_delegations), '
                . 'then CONTINUE with the items that are still open. '
            : '';
        $bounceText = $foldPrefix . 'Your task plan still has OPEN items. Your previous answer was discarded: it ended the turn while they are open and asked the owner nothing.';
        if ($modelTickedItemLines !== []) {
            $bounceText .= ' Items you tick: ' . implode('; ', $modelTickedItemLines) . '. For each, use set_task_status.'
                . ($toolNamesOfStandingTemporaryRefusals !== []
                    ? ' A call the platform refused in this turn (' . implode(', ', $toolNamesOfStandingTemporaryRefusals) . ') was not run: do not repeat it — mark its item '
                        . '{"updates":[{"task":"<number>","status":"blocked","statusNote":"<the refusal in one line>","retryable":true}]}.'
                    : '')
                . ($toolNamesOfStandingBusyServiceRefusals !== []
                    ? ' A call a busy service refused in this turn (' . implode(', ', $toolNamesOfStandingBusyServiceRefusals) . ') was not run: wait the time '
                        . 'its refusal named and call it again; once it is refused with "stop retrying it in this turn", mark its item '
                        . '{"updates":[{"task":"<number>","status":"blocked","statusNote":"<the refusal in one line>","retryable":true}]}.'
                    : '')
                . ' An item whose work you have not done yet: do it now, then tick it: '
                . '{"updates":[{"task":"<number>","status":"done","statusNote":"<one line: what you produced/found>"}]}.'
                . ' An item that cannot be done: '
                . '{"updates":[{"task":"<number>","status":"blocked","statusNote":"<the concrete obstacle>","requiresUserAction":true|false,"retryable":true|false}]}.'
                . ' An item that does not apply to this ' . AgentApplicationWording::current()->agentSpaceContextSubjectName . ': '
                . '{"updates":[{"task":"<number>","status":"not_applicable","statusNote":"<why it does not apply>"}]}.';
        }
        if ($recordClosedItemLines !== []) {
            $bounceText .= ' Items that close themselves from the record: ' . implode('; ', $recordClosedItemLines)
                . ' — do their work now (the call, the widget or the answer the item names); never tick them done.';
        }
        if ($answerTextItemLines !== []) {
            $bounceText .= ' Items whose result is text in your answer: ' . implode('; ', $answerTextItemLines)
                . '. Write that text in the answer you give now: an answer that ends without a question to the owner closes these items itself — do not tick them; an answer that ends with askOwner closes them only when you tick each one done in the same turn.';
        }
        return $bounceText . ' An item only the owner\'s reply can resolve: resolve every other item first, then end with the ONE question that unblocks it. '
            . 'When the owner asked you to stop after a part and check back with them: report that part and end with that ONE question — the items after it stay open. '
            . 'When the owner said stop, wait or not now: work no item — your final answer repeats what you said and names the items that stay open. '
            . 'Otherwise give your final answer. The owner never saw the discarded answer: write its content again in full — '
            . 'the results themselves (the list, the figures, the drafts), not a line saying that they exist — and report the '
            . 'result of every item' . ($answerTextItemLines !== []
                ? '. This answer is accepted as it is: an item whose result is text in your answer closes only when that'
                    . ' text stands in it — when it is missing, the item stays open and the owner has not received it.'
                : '; this answer is accepted as it is.');
    }

    /**
     * The pure GATE of the turn-closing decision: ask the decision model only when its verdict
     * could matter and would be safe — a plan exists with OPEN items owing tool/widget evidence and none blocked on
     * the owner, the per-chunk bounce cap is not reached, this is not a delegation fold turn, the turn RESOLVED no
     * item (the progress exemption of the deterministic guard applies here too: a resolved turn's answer is
     * legitimately the next item's question), no work tool ran this turn (a delivered turn is never an announce),
     * no work runs whose end wakes the conversation (the checked stop waits for that end too) and there is a text to
     * judge.
     */
    public static function shouldAskTurnClosingDecision(
        ?TaskPlan $taskPlan,
        int $currentTurnInitiatorMessageIndex,
        int $bounceSignalsInCurrentChunk,
        bool $isFoldTurn,
        bool $workToolRanThisTurn,
        string $answerText,
        bool $workThatWakesTheConversationIsUnfinished = false
    ): bool {
        if ($taskPlan === null || $isFoldTurn || $workToolRanThisTurn || $workThatWakesTheConversationIsUnfinished || trim($answerText) === ''
            || $bounceSignalsInCurrentChunk >= self::MAX_BOUNCES_PER_CHUNK
            || $taskPlan->wasResolvedInTurn($currentTurnInitiatorMessageIndex)
        ) {
            return false;
        }
        $taskPlanItems = isset($taskPlan->items) ? $taskPlan->items : null;
        return $taskPlanItems !== null
            && $taskPlanItems->hasOpenItemsRequiringDoneEvidence()
            && !$taskPlanItems->hasBlockedItemRequiringUserAction();
    }
}
