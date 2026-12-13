<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Turns;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\AgentMetaTools;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ContextRetentionSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallFailedReadStreak;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Libs\Config;
use Throwable;

/**
 * Whether one tool call repeats earlier work of the conversation (formerly asked separately
 * by the dispatch and by the fork admission, each building the same history reads): the identical call past the
 * per-turn guard, a read that already failed twice, a read the current turn already answered, a write already
 * persisted, a write whose identical call the current turn already saw refused finally. Two callers, two questions, each
 * in today's order:
 * - the dispatch asks {@see findFinalRefusalOfTheSameWriteInTurn()} first, then {@see verdictForRepeatGuard()}, and the
 *   three findings later in its branch chain;
 * - the fork admission asks {@see wouldInterceptBeforeAppend()} before the call's row exists.
 * Every answer is read from the history when asked, never cached: the dispatch's branch order decides which reads run.
 *
 * @phpstan-consistent-constructor
 */
class AgentRepeatedToolCallCheck extends ValueObject
{
    /** Identical calls of one signature per turn before the corrective (the third) and the abort (the fourth). */
    public const int MAX_REPEATED_TOOL_CALLS = 3;

    /**
     * `load_skills` calls of one turn that ran and brought nothing the model asked for (skills loaded already, names
     * that are no skill, names a gate refused — any names, not only identical ones) before the answer carries the
     * corrective that lists what is loaded and what can be loaded ({@see countUnproductiveSkillLoadsInTurn()}); more
     * than this many calls that loaded nothing with no progress between them
     * ({@see countUnproductiveSkillLoadsSinceLastProgressInTurn()}) make the next step answer without tools.
     */
    public const int MAX_UNPRODUCTIVE_SKILL_LOADS_PER_TURN = 3;

    /**
     * Identical calls (same tool, same arguments) of one turn that may be refused for now
     * ({@see ToolCall::isRefusedTemporarily()}) before the next is refused without running
     * ({@see findMaxTemporaryRefusalsPerTurn()}, setting {@see MAX_TEMPORARY_REFUSALS_PER_TURN_SETTING}): a refusal for now
     * escapes {@see MAX_REPEATED_TOOL_CALLS}, and a cause that never heals (a configuration fault answered with a
     * constant retry time) would otherwise be retried until the step budget ends.
     */
    public const int DEFAULT_MAX_TEMPORARY_REFUSALS_PER_TURN = 4;

    /** The setting of {@see DEFAULT_MAX_TEMPORARY_REFUSALS_PER_TURN} (`config/app/AI/toolCallRepeats.php`). */
    public const string MAX_TEMPORARY_REFUSALS_PER_TURN_SETTING = 'AI.toolCallRepeats.maxTemporaryRefusalsPerTurn';

    /**
     * The answer to an identical call past {@see findMaxTemporaryRefusalsPerTurn()} (`%1$s` the tool, `%2$d` the
     * refusals): not run, nothing done, stop retrying — tell the owner or mark the item blocked.
     */
    public const string TEMPORARY_REFUSAL_CAP_REFUSAL = 'NOT executed: `%1$s` with these exact arguments was refused for now %2$d times in this turn — '
        . 'what it needs stayed busy every time, so stop retrying it in this turn. Nothing of it ran and the work is NOT '
        . 'done: tell the owner plainly what could not be done and why, or mark its plan item blocked with "retryable": '
        . 'true and that reason as statusNote, and go on with the other open items.';

    /**
     * The answer to an identical call made before the retry time an earlier refusal named (`%1$s` the tool, `%2$d` the
     * seconds left): not run, counted as a refusal for now; it carries the words of a busy service's refusal so no plan
     * note asks to hold the call back.
     */
    public const string EARLY_RETRY_REFUSAL = 'NOT executed: `%1$s` — a service it needs is busy right now and named its retry time, which has '
        . 'not passed: call it again in %2$d s, not sooner. Nothing ran and nothing changed; do other open work meanwhile.';

    public const string VERDICT_NONE = 'none';
    /** The identical call ran past the corrective: the turn aborts. */
    public const string VERDICT_ABORT = 'abort';
    /** The identical call reached the cap: it does not run, the model gets the corrective. */
    public const string VERDICT_CORRECTIVE = 'corrective';

    protected ToolCall $toolCall;

    protected AIConversation $conversation;

    public static function forToolCall(ToolCall $toolCall, AIConversation $conversation): static
    {
        $check = new static();
        $check->toolCall = $toolCall;
        $check->conversation = $conversation;
        return $check;
    }

    protected function getToolName(): string
    {
        return (string)($this->toolCall->name ?? '');
    }

    /**
     * Identical calls (same name, same arguments) in the current turn; gate refusals never count. For a read, only those
     * since the last change between them (a shell step, a file write, a generation — what it reads may be new:
     * {@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationToolCallHistory::countCallsWithSignatureSinceLastChange()}).
     */
    public function countIdenticalCallsInTurn(): int
    {
        return $this->conversation->messages->buildCurrentTurn()->buildToolCallHistory()->countCallsWithSignatureSinceLastChange($this->toolCall);
    }

    /** Identical calls of the current turn that FAILED. */
    public function countIdenticalFailedCallsInTurn(): int
    {
        return $this->conversation->messages->buildCurrentTurn()->buildToolCallHistory()->countFailedCallsWithSignature($this->toolCall->signature());
    }

    /** The tool declares #[MCPToolRefreshesState]: an identical call may report changed state. */
    public function toolRefreshesStateOnEveryCall(): bool
    {
        $toolName = $this->getToolName();
        if ($toolName === '') {
            return false;
        }
        $toolDefinition = $this->conversation->buildLoadedToolDefinitions()->getByName($toolName);
        return $toolDefinition !== null && $toolDefinition->refreshesStateOnEveryCall;
    }

    /**
     * Exempt from both repeat-guard branches: the status poll and the plan tools always, a state-refreshing tool and
     * the sub-agent wait while their identical calls succeed (MAX identical failures end the exemption).
     */
    public function isRepeatGuardExempt(): bool
    {
        return in_array($this->getToolName(), AgentMetaTools::REPEAT_GUARD_EXEMPT_NAMES, true)
            || (($this->toolRefreshesStateOnEveryCall() || in_array($this->getToolName(), AgentMetaTools::REPEAT_GUARD_EXEMPT_WHILE_SUCCEEDING_NAMES, true))
                && $this->countIdenticalFailedCallsInTurn() < self::MAX_REPEATED_TOOL_CALLS);
    }

    /**
     * The per-turn repeat guard as the dispatch sees it (the call's own row already appended, so it counts itself):
     * abort past the cap, the corrective at the cap, otherwise none.
     */
    public function verdictForRepeatGuard(): string
    {
        $repeatCount = $this->countIdenticalCallsInTurn();
        $isRepeatGuardExempt = $this->isRepeatGuardExempt();
        if ($repeatCount > self::MAX_REPEATED_TOOL_CALLS && !$isRepeatGuardExempt
            && !in_array($this->getToolName(), AgentMetaTools::REPEAT_ABORT_EXEMPT_NAMES, true)
        ) {
            return self::VERDICT_ABORT;
        }
        if ($repeatCount >= self::MAX_REPEATED_TOOL_CALLS && !$isRepeatGuardExempt) {
            return self::VERDICT_CORRECTIVE;
        }
        return self::VERDICT_NONE;
    }

    /**
     * The earlier call of the current turn with the same normalized arguments that saved NOTHING
     * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationToolCallHistory::getNewestEarlierUnsavedIdenticalCall()}):
     * the repeat gets the same answer, so it is not executed again. Null for an exempt or state-refreshing tool.
     */
    public function findEarlierUnsavedIdenticalCallInTurn(): ?ToolCall
    {
        if (!isset($this->conversation->messages) || $this->isRepeatGuardExempt() || $this->toolRefreshesStateOnEveryCall()) {
            return null;
        }
        return $this->conversation->messages->buildCurrentTurn()->buildToolCallHistory()->getNewestEarlierUnsavedIdenticalCall($this->toolCall);
    }

    /**
     * The repeat guard's answer when an identical call of the turn SUCCEEDED earlier (`%1$s` the tool, `%2$d` the
     * identical calls): the work is done, continue with the next open item.
     */
    public const string REPEAT_AFTER_SUCCESS_CORRECTIVE = 'NOT executed: you have already called `%1$s` with these exact arguments %2$d times and it '
        . 'SUCCEEDED earlier in this turn, so the work IS done — nothing failed and nothing is unavailable, so NEVER tell the '
        . 'user you lack access: the platform closes the matching plan item from the record; continue with the NEXT open item.';

    /**
     * The repeat guard's answer when NO identical call of the turn succeeded (`%1$s` the tool, `%2$d` the identical
     * calls): nothing is done, the same arguments end the same way — never "the work IS done" (after it a model told the
     * owner a file existed that was never made).
     */
    public const string REPEAT_WITHOUT_SUCCESS_CORRECTIVE = 'NOT executed: you have already called `%1$s` with these exact arguments %2$d times in this '
        . 'turn and NONE of them succeeded — the work is NOT done and nothing was saved. The same call ends the same way: '
        . 'read the earlier results and change something (other arguments, another tool, a smaller step), or tell the user '
        . 'plainly what failed and that the work is not done, and end your turn.';

    /** Whether an identical call (same tool, same arguments) of the current turn completed before this one, not a guarded repeat. */
    public function hasEarlierSucceededIdenticalCallInTurn(): bool
    {
        if (!isset($this->conversation->messages)) {
            return false;
        }
        $signature = $this->toolCall->signature();
        foreach ($this->conversation->messages->buildCurrentTurn()->getRows() as $turnMessage) {
            $priorCall = $turnMessage->toolCall ?? null;
            if ($priorCall instanceof ToolCall && $priorCall !== $this->toolCall && !$priorCall->wasRefusedAsDuplicate
                && $priorCall->status === AIConversationMessage::STATUS_COMPLETED && $priorCall->signature() === $signature
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * The repeat guard's answer to the identical call at the cap: the work is done when an identical call succeeded
     * earlier ({@see REPEAT_AFTER_SUCCESS_CORRECTIVE}), else that nothing is done ({@see REPEAT_WITHOUT_SUCCESS_CORRECTIVE}).
     */
    public function buildRepeatGuardCorrective(int $repeatCount): string
    {
        return sprintf(
            $this->hasEarlierSucceededIdenticalCallInTurn() ? static::REPEAT_AFTER_SUCCESS_CORRECTIVE : static::REPEAT_WITHOUT_SUCCESS_CORRECTIVE,
            $this->getToolName(),
            $repeatCount
        );
    }

    /** The refusals for now an identical call may meet per turn ({@see DEFAULT_MAX_TEMPORARY_REFUSALS_PER_TURN}); at least 1. */
    public function findMaxTemporaryRefusalsPerTurn(): int
    {
        $settingValue = static::readSettingValue(static::MAX_TEMPORARY_REFUSALS_PER_TURN_SETTING);
        return is_numeric($settingValue) ? max(1, (int)$settingValue) : static::DEFAULT_MAX_TEMPORARY_REFUSALS_PER_TURN;
    }

    /** A setting's value; null when it is not set or cannot be read. */
    protected static function readSettingValue(string $settingPath): mixed
    {
        try {
            return Config::getSetting($settingPath);
        } catch (Throwable) {
            return null;
        }
    }

    /** Identical calls (same tool, same arguments) of the current turn refused for now ({@see ToolCall::isRefusedTemporarily()}), this call not included. */
    public function countTemporaryRefusalsOfTheSameCallInTurn(): int
    {
        $temporaryRefusals = 0;
        foreach ($this->findEarlierIdenticalCallsInTurn() as $earlierIdenticalCall) {
            if ($earlierIdenticalCall->isRefusedTemporarily()) {
                $temporaryRefusals++;
            }
        }
        return $temporaryRefusals;
    }

    /** Whether the identical call met {@see findMaxTemporaryRefusalsPerTurn()} refusals for now in this turn: it is not run again. */
    public function hasReachedTheTemporaryRefusalCap(): bool
    {
        return $this->countTemporaryRefusalsOfTheSameCallInTurn() >= $this->findMaxTemporaryRefusalsPerTurn();
    }

    public function buildTemporaryRefusalCapRefusal(): string
    {
        return sprintf(static::TEMPORARY_REFUSAL_CAP_REFUSAL, $this->getToolName(), $this->countTemporaryRefusalsOfTheSameCallInTurn());
    }

    /**
     * The seconds left before the identical call may run again: the newest earlier identical call of the turn that a
     * busy service refused with a retry time ({@see ToolCall::findRetryNotBeforeUnixTime()}), when no identical call
     * completed after it. Null when the time has passed or none is named.
     */
    public function findSecondsUntilRetryOfTheSameCall(): ?int
    {
        $retryNotBeforeUnixTime = null;
        foreach ($this->findEarlierIdenticalCallsInTurn() as $earlierIdenticalCall) {
            if (($earlierIdenticalCall->status ?? null) === AIConversationMessage::STATUS_COMPLETED && !$earlierIdenticalCall->wasRefusedAsDuplicate) {
                $retryNotBeforeUnixTime = null;
                continue;
            }
            $retryNotBeforeUnixTime = $earlierIdenticalCall->findRetryNotBeforeUnixTime() ?? $retryNotBeforeUnixTime;
        }
        $secondsLeft = $retryNotBeforeUnixTime === null ? 0 : $retryNotBeforeUnixTime - static::readCurrentUnixTime();
        return $secondsLeft > 0 ? $secondsLeft : null;
    }

    public function buildEarlyRetryRefusal(int $secondsLeft): string
    {
        return sprintf(static::EARLY_RETRY_REFUSAL, $this->getToolName(), $secondsLeft);
    }

    /** The clock {@see findSecondsUntilRetryOfTheSameCall()} reads. */
    protected static function readCurrentUnixTime(): int
    {
        return time();
    }

    /**
     * The earlier calls of the current turn with this call's tool and arguments, in order, this call not included.
     *
     * @return ToolCall[]
     */
    protected function findEarlierIdenticalCallsInTurn(): array
    {
        if (!isset($this->conversation->messages)) {
            return [];
        }
        $signature = $this->toolCall->signature();
        $earlierIdenticalCalls = [];
        foreach ($this->conversation->messages->buildCurrentTurn()->getRows() as $turnMessage) {
            $priorCall = $turnMessage->toolCall ?? null;
            if ($priorCall instanceof ToolCall && $priorCall !== $this->toolCall && $priorCall->signature() === $signature) {
                $earlierIdenticalCalls[] = $priorCall;
            }
        }
        return $earlierIdenticalCalls;
    }

    /** Calls of the current turn with this call's normalized arguments that the loop already refused as repeats. */
    public function countRefusedRepeatsOfTheSameCallInTurn(): int
    {
        if (!isset($this->conversation->messages)) {
            return 0;
        }
        return $this->conversation->messages->buildCurrentTurn()->buildToolCallHistory()->countRefusedRepeatsWithNormalizedIdentityKey($this->toolCall);
    }

    /**
     * Whether the repeat guard already answered a `load_skills` call in an earlier model step of the current turn
     * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnMessages::hasSkillLoadCallAnsweredByTheRepeatGuardBeforeTheNewestModelStep()});
     * the checked call's own row is part of the newest step.
     */
    public function hasRepeatGuardAnsweredASkillLoadInAnEarlierStepOfTheTurn(): bool
    {
        if (!isset($this->conversation->messages)) {
            return false;
        }
        return $this->conversation->messages->buildCurrentTurn()->hasSkillLoadCallAnsweredByTheRepeatGuardBeforeTheNewestModelStep();
    }

    /**
     * The `load_skills` calls of the current turn that ran and brought nothing the model asked for
     * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnMessages::countUnproductiveSkillLoadCalls()}),
     * the checked call included once its flags are set.
     */
    public function countUnproductiveSkillLoadsInTurn(): int
    {
        if (!isset($this->conversation->messages)) {
            return 0;
        }
        return $this->conversation->messages->buildCurrentTurn()->countUnproductiveSkillLoadCalls();
    }

    /**
     * The `load_skills` calls of the current turn that loaded nothing since the turn's last completed tool call that
     * brought something ({@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnMessages::countUnproductiveSkillLoadCallsSinceLastProgress()}):
     * the escalation to a step without tools reads it, so scattered repeats in a long turn of real work never end it.
     */
    public function countUnproductiveSkillLoadsSinceLastProgressInTurn(): int
    {
        if (!isset($this->conversation->messages)) {
            return 0;
        }
        return $this->conversation->messages->buildCurrentTurn()->countUnproductiveSkillLoadCallsSinceLastProgress();
    }

    /** The head of the earlier result quoted in {@see buildUnsavedRepeatCorrective()}. */
    public const int MAX_QUOTED_UNSAVED_RESULT_CHARS = 600;

    /**
     * The answer to a repeat of a call that saved nothing: NOT executed, nothing saved, the earlier result's own words
     * (they name the next move), and the two moves left — follow that result, or tell the owner plainly and end the
     * turn. Never "the work IS done" (after that sentence the model told the owner the goal was recorded).
     */
    public function buildUnsavedRepeatCorrective(ToolCall $earlierUnsavedCall): string
    {
        $earlierResult = trim($earlierUnsavedCall->getResultTextHead(self::MAX_QUOTED_UNSAVED_RESULT_CHARS));
        return sprintf(
            'NOT executed: `%s` with these arguments already ran in this turn and saved NOTHING — the same call gets the same '
            . 'answer. Its result: «%s» Nothing is saved, so never tell the owner it is. Your next move is the one that result '
            . 'names (different arguments, another step, or the question it names — then END YOUR TURN); if you cannot do it, '
            . 'tell the owner plainly what is missing and end your turn.',
            $this->getToolName(),
            $earlierResult
        );
    }

    /**
     * The answer to an identical read whose earlier result the tool-result screening REMOVED: the call is not run
     * again (a page read returns the same text, a card tool would write its card twice), and the earlier removal notice
     * is not served as "the same result again" — the model read that as a failure of the step itself and marked the
     * plan item blocked although the call had worked. `%s` is the tool name.
     */
    public const string REPEAT_OF_REMOVED_RESULT_NOTICE = 'NOT run again: `%s` with these exact arguments already ran in this turn and COMPLETED. '
        . 'The security screen removed only the text it returned (it read as an instruction aimed at an AI); an identical call '
        . 'returns the same text. What the call did happened all the same — a card or widget it wrote is shown to the owner. '
        . 'Do not call it again with these arguments: count what it did as done and continue; when you needed its text, tell '
        . 'the owner briefly that it could not be used.';

    /** The answer to a repeat of a read whose earlier result was removed for security ({@see REPEAT_OF_REMOVED_RESULT_NOTICE}). */
    public function buildRepeatOfRemovedResultNotice(): string
    {
        return sprintf(self::REPEAT_OF_REMOVED_RESULT_NOTICE, $this->getToolName());
    }

    /**
     * The answer to an identical read while the tool-result screening of the earlier result is still `pending`: a
     * POINTER to the earlier call's row, without its text. A copy of the text would sit in a row that holds only
     * platform text ({@see ToolCall::holdsOnlyPlatformText()}) and is never screened, so a later removal of the original
     * would leave the text in the copy; with the pointer the original's removal covers the repeat too. `%1$s` is the
     * tool name, `%2$s` the earlier row ("message 14" or "earlier in this turn").
     */
    public const string REPEAT_WHILE_SCREENING_PENDING_NOTICE = 'NOT run again: `%1$s` with these exact arguments already ran in this turn '
        . '(%2$s) and COMPLETED; nothing changed its data since. Its result is that earlier result, unchanged — it is not repeated here.';

    /**
     * The answer to a repeat of a read whose earlier result is still being screened ({@see REPEAT_WHILE_SCREENING_PENDING_NOTICE}),
     * naming the earlier call's row by its index when it has one.
     */
    public function buildRepeatWhileScreeningPendingNotice(?int $earlierCallMessageIndex): string
    {
        return sprintf(
            self::REPEAT_WHILE_SCREENING_PENDING_NOTICE,
            $this->getToolName(),
            $earlierCallMessageIndex !== null ? 'message ' . $earlierCallMessageIndex : 'earlier in this turn'
        );
    }

    /** The call row of the current turn that carries `$earlierToolCall` (by identity), or null. */
    public function findCallMessageOfEarlierCallInTurn(ToolCall $earlierToolCall): ?AIConversationMessage
    {
        if (!isset($this->conversation->messages)) {
            return null;
        }
        foreach (array_reverse($this->conversation->messages->buildCurrentTurn()->getRows()) as $turnRow) {
            if (isset($turnRow->toolCall) && $turnRow->toolCall === $earlierToolCall) {
                return $turnRow;
            }
        }
        return null;
    }

    /**
     * The most of a final refusal quoted in {@see buildRepeatAfterFinalRefusalCorrective()}: above the longest refusal
     * the package writes (the executor's mandate refusal, about 600 characters with its names), so its closing
     * instruction is quoted whole.
     */
    public const int MAX_QUOTED_FINAL_REFUSAL_CHARS = 1000;

    /**
     * The call of the current turn whose final refusal this WRITE repeats: the newest earlier call of the same tool with
     * the same normalized arguments, refused finally by the executor, with no signal row and no completed write since
     * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationToolCallHistory::getNewestEarlierIdenticalCallWhenRefusedAsFinal()}).
     * Null for a call whose tool changes nothing, and otherwise.
     */
    public function findFinalRefusalOfTheSameWriteInTurn(): ?ToolCall
    {
        if (!isset($this->conversation->messages) || !$this->toolCall->changesState()) {
            return null;
        }
        return $this->conversation->messages->buildCurrentTurn()->buildToolCallHistory()->getNewestEarlierIdenticalCallWhenRefusedAsFinal($this->toolCall);
    }

    /**
     * The answer to the identical repeat of a write that was refused finally: not executed, nothing done, the refusal's own
     * words, and the one move left — the answer, on a step without tools.
     */
    public function buildRepeatAfterFinalRefusalCorrective(ToolCall $finallyRefusedCall): string
    {
        $refusalText = self::cutAtSentenceEnd(trim($finallyRefusedCall->getResultTextHead(PHP_INT_MAX)), self::MAX_QUOTED_FINAL_REFUSAL_CHARS);
        return sprintf(
            'NOT executed: `%s` with these arguments was already refused in this turn, and that refusal is final — the same '
            . 'call is refused again, and nothing was done. The refusal: «%s» Write your answer now from what it says; the '
            . 'next step has no tools.',
            $this->getToolName(),
            $refusalText !== '' ? $refusalText : '(no refusal text)'
        );
    }

    /**
     * `$text` whole when it has at most `$maxChars` characters; otherwise cut after the last sentence end (`.`, `!` or
     * `?` followed by white space) at or below the limit, else after the last whole word, else at the limit, and marked
     * with " …".
     */
    public static function cutAtSentenceEnd(string $text, int $maxChars): string
    {
        if (mb_strlen($text) <= $maxChars) {
            return $text;
        }
        // one character beyond the limit: a sentence or word that ends exactly at the limit is followed by white space
        $window = mb_substr($text, 0, $maxChars + 1);
        if (preg_match('/^(.*[.!?])\s/su', $window, $sentenceMatch) === 1) {
            return $sentenceMatch[1] . ' …';
        }
        if (preg_match('/^(.*\S)\s/su', $window, $wordMatch) === 1) {
            return $wordMatch[1] . ' …';
        }
        return mb_substr($text, 0, $maxChars) . ' …';
    }

    /**
     * An identical read that already failed twice in the conversation (and nothing changed since): its failure count
     * and last failure text. Null for a state-refreshing tool.
     *
     * @return ToolCallFailedReadStreak|null
     */
    public function findRepeatedFailedRead(): ?ToolCallFailedReadStreak
    {
        if ($this->toolRefreshesStateOnEveryCall()) {
            return null;
        }
        return $this->conversation->messages->buildToolCallHistory()->getRepeatedFailedReadResult($this->toolCall);
    }

    /**
     * The identical read the current turn already ran whose result the wire still carries (clearing- and
     * picture-aware). Null for a state-refreshing tool.
     */
    public function findReusablePriorRead(): ?ToolCall
    {
        if ($this->toolRefreshesStateOnEveryCall()) {
            return null;
        }
        // clearing-aware: a prior result the wire already stubbed must not be refused as "still above".
        $toolResultRetention = $this->conversation->resolveToolResultRetention(array_values($this->conversation->messages->getElements()));
        return $this->conversation->messages->buildCurrentTurn()->buildToolCallHistory()->getReusablePriorReadCall(
            $this->toolCall,
            $toolResultRetention->fromIndex,
            // picture-aware: a prior result whose pictures no longer ride (cap-evicted, or inline bytes this
            // invocation never captured) is not "still above" either — the re-look must run.
            isset($this->conversation->contextRetentionSettings)
                ? $this->conversation->contextRetentionSettings->getMaxToolCallImagesOnWire()
                : ContextRetentionSettings::DEFAULT_MAX_TOOL_CALL_IMAGES_ON_WIRE,
            array_keys($this->conversation->getTransientToolCallImages()),
            $toolResultRetention->stubbedIndexes
        );
    }

    /** The index of the newest earlier COMPLETED write with byte-identical normalized arguments. */
    public function findEarlierIdenticalWriteIndex(): ?int
    {
        return $this->conversation->messages->buildToolCallHistory()->getEarlierCompletedIdenticalWriteIndex($this->toolCall);
    }

    /**
     * Whether the dispatch would answer this call WITHOUT executing it — asked by the fork admission BEFORE the
     * call's row is appended (the repeat count therefore counts one more). Today's order: no name, the repeat cap,
     * the identical write (also one that saved nothing or was refused finally), a tool a delegated run is never offered
     * ({@see AIConversation::findToolNamesLeftOutOfADelegatedRun()}), a tool outside $loadedToolNames, the failed read,
     * the reused read.
     *
     * @param string[] $loadedToolNames the newest loaded capabilities' tool names
     */
    public function wouldInterceptBeforeAppend(array $loadedToolNames): bool
    {
        $toolName = $this->getToolName();
        if ($toolName === '' || !isset($this->conversation->messages)) {
            return true;
        }
        if ($this->countIdenticalCallsInTurn() + 1 >= self::MAX_REPEATED_TOOL_CALLS) {
            return true;
        }
        if ($this->hasReachedTheTemporaryRefusalCap() || $this->findSecondsUntilRetryOfTheSameCall() !== null) {
            return true;
        }
        if ($this->findEarlierIdenticalWriteIndex() !== null || $this->findEarlierUnsavedIdenticalCallInTurn() !== null
            || $this->findFinalRefusalOfTheSameWriteInTurn() !== null
        ) {
            return true;
        }
        if (in_array($toolName, $this->conversation->findToolNamesLeftOutOfADelegatedRun(), true)
            || !in_array($toolName, $loadedToolNames, true)
        ) {
            return true;
        }
        return $this->findRepeatedFailedRead() !== null || $this->findReusablePriorRead() !== null;
    }
}
