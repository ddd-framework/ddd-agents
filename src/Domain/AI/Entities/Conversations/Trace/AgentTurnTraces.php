<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The turn trace of one conversation: a window of its turns, oldest first, each with its steps. A projection over the
 * stored rows (messages, tool calls, turn events, file changes, compaction nodes); nothing of it is stored.
 *
 * The paging facts, the same in every read mode ({@see $windowMode}):
 *  - a turn number ({@see AgentTurnTrace::$turnNumber}, {@see $firstTurnNumber}, {@see $lastTurnNumber}) is the
 *    position of the turn among ALL turns of the conversation, from 1, oldest first — never a position in the answer;
 *  - {@see $totalTurnCount} counts all turns of the conversation at the read, also when the answer holds none;
 *  - {@see $hasOlderTurns} and {@see $hasNewerTurns} are facts of the two page reads
 *    ({@see AgentTraceOptions::WINDOW_MODE_NEWEST}, {@see AgentTraceOptions::WINDOW_MODE_FROM_TURN}): whether turns
 *    exist before the first and after the last turn of the page. A follow-up read
 *    ({@see AgentTraceOptions::WINDOW_MODE_FOLLOW_UP}) is no page — it answers "which turns hold a row after this
 *    position", through the newest turn — so both are false there and a reader keeps the paging facts of its page
 *    reads (it can tell from {@see $firstTurnNumber} which turns the answer replaces).
 *
 * The turns of the window are the elements of the set, oldest first.
 *
 * @property AgentTurnTrace[] $elements
 * @method AgentTurnTrace[] getElements()
 * @method AgentTurnTrace|null first()
 * @method AgentTurnTrace|null last()
 * @method AgentTurnTrace|null getByUniqueKey(string $uniqueKey)
 */
class AgentTurnTraces extends ObjectSet
{
    /** @var int|null The conversation the trace belongs to */
    public ?int $aiConversationId = null;

    /** @var string The level the trace was built at ({@see AgentTraceOptions::DETAIL_LEVELS}) */
    public string $detailLevel = AgentTraceOptions::DETAIL_LEVEL_STEPS;

    /** @var string How the window was asked for: one of the {@see AgentTraceOptions} WINDOW_MODE_* constants */
    public string $windowMode = AgentTraceOptions::WINDOW_MODE_NEWEST;

    /** @var int Turns of the whole conversation at the read, in every read mode and also when the set holds no turn */
    public int $totalTurnCount = 0;

    /** @var int|null The number of the first turn of the set; null when the answer holds no turn */
    public ?int $firstTurnNumber = null;

    /** @var int|null The number of the last turn of the set; null when the answer holds no turn */
    public ?int $lastTurnNumber = null;

    /**
     * @var bool A page read: whether turns exist before the first turn of the page (a page asked beyond the last turn
     *     holds no turn and says true when the conversation has turns). Always false on a follow-up read.
     */
    public bool $hasOlderTurns = false;

    /**
     * @var bool A page read: whether turns exist after the last turn of the page (never for the page of the newest
     *     turns). Always false on a follow-up read, which reads through the newest turn.
     */
    public bool $hasNewerTurns = false;

    /** @var int|null The position of the newest row read (`indexInConversation`): the next follow-up read asks after it */
    public ?int $newestMessageIndex = null;

    /** @var AgentTraceChatThread|null Where the conversation runs in a chat channel; null outside one */
    public ?AgentTraceChatThread $chatThread = null;

    /** @var bool Whether the conversation holds a live turn (running, queued or waiting for its sub-agents) */
    public bool $isRunLive = false;

    /** @var string|null The run state of the conversation at the read */
    public ?string $runState = null;

    /**
     * @var AgentTraceNotableIssues|null The union of the notable issues of the window's rounds ("Auffällig im
     *      Gespräch"), oldest round first; null at RESULT and when there is none
     */
    public ?AgentTraceNotableIssues $notableIssues = null;

    /**
     * @param int $turnNumber
     * @return AgentTurnTrace|null
     */
    public function findTurnByNumber(int $turnNumber): ?AgentTurnTrace
    {
        foreach ($this->getElements() as $agentTurnTrace) {
            if ($agentTurnTrace->turnNumber === $turnNumber) {
                return $agentTurnTrace;
            }
        }
        return null;
    }

    /**
     * Every step of every turn of the window, in order.
     *
     * @return AgentTraceSteps
     */
    public function getSteps(): AgentTraceSteps
    {
        $agentTraceSteps = new AgentTraceSteps();
        $agentTraceSteps->setAddAsChild(false);
        foreach ($this->getElements() as $agentTurnTrace) {
            foreach ($agentTurnTrace->steps->getElements() as $agentTraceStep) {
                $agentTraceSteps->add($agentTraceStep);
            }
        }
        return $agentTraceSteps;
    }
}
