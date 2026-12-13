<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentWakingWork;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The `wait_for_sub_agents` meta tool: the way a turn that the notifications of ended background work (sub-agent runs,
 * background jobs, wake-ups) started ends WITHOUT a text while other such work still runs. No required argument. Offered
 * only to a root conversation, only on a turn opened by such notifications alone (no owner row, no other signal since the
 * last answer) and only while work whose end wakes the conversation was unfinished at the turn's start or after a step
 * that started such work ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentOfferedTools::buildFor()}).
 * A completed call ends the turn after its step ({@see AgentAfterStepRequest::endTurnWithoutText()}): no assistant text,
 * no owner-facing message; the next end's notification resumes the conversation. The tool never waits itself — it
 * ends the turn, and the notifier is what resumes it. The name stays (stored rows and stall texts read it).
 *
 * @phpstan-consistent-constructor
 */
class WaitForSubAgentsTool extends ValueObject implements AgentMetaTool
{
    public const string NAME = 'wait_for_sub_agents';

    /** Neither a read nor a write ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog}). */
    public const ?string DECLARED_EFFECT = null;

    /** How many unfinished sub-agents and background jobs the answer names by number, in all; the rest are counted. */
    public const int NAMED_SUB_AGENTS_LIMIT = 8;

    /** A refused call: the owner wrote while the turn ran, so the turn answers them. */
    public const string REFUSAL_REASON_OWNER_WROTE_DURING_TURN = 'ownerWroteDuringTurn';

    /** A refused call: the owner (or another inbound) started the turn, so the turn owes an answer. */
    public const string REFUSAL_REASON_TURN_ANSWERS_OWNER = 'turnAnswersOwner';

    /** A refused call: no sub-agent runs any more, so no notification would resume the conversation. */
    public const string REFUSAL_REASON_NO_SUB_AGENT_RUNNING = 'noSubAgentRunning';

    /** A refused call whose answer names none of the reasons above (an answer of another package version). */
    public const string REFUSAL_REASON_OTHER = 'other';

    /** The start of the answer to a call refused because the owner wrote while the turn ran. */
    public const string REFUSAL_TEXT_OWNER_WROTE_DURING_TURN = 'Not done: the owner wrote while you worked';

    /** The start of the answer to a call refused on a turn the owner started. */
    public const string REFUSAL_TEXT_TURN_ANSWERS_OWNER = 'Not done: wait_for_sub_agents ends only a turn that a sub-agent notification started.';

    /** The start of the answer to a call refused because no sub-agent runs any more. */
    public const string REFUSAL_TEXT_NO_SUB_AGENT_RUNNING = 'Not done: no sub-agent is running any more';

    /**
     * The start of the answer to a call on a notification turn whose other sub-agents ended while the call was made (their
     * notifications follow the call): no refusal — the call was right when it was made; the next step answers the owner.
     */
    public const string ALL_ENDED_MEANWHILE_TEXT = 'Every sub-agent has ended meanwhile';

    /**
     * The step after every run ended meanwhile: go on with the TASK with the results — never "answer now", which ended
     * a turn after a picture set without the document the task asked for.
     */
    public const string ALL_ENDED_MEANWHILE_NEXT_STEP_TEXT = 'Do not wait any longer: every result is in the notifications. Go on with the task with them; answer the owner when the task is done or when you need a decision.';

    /** What follows {@see ALL_ENDED_MEANWHILE_TEXT} in the answer (the start stays: it is read back). */
    public const string ALL_ENDED_MEANWHILE_REST_TEXT = ' and no background job runs any more — every result is in the notifications (the newest follow this call).';

    /** @var string[] The start of each refusal answer by its reason: what {@see findRefusalReasonOfResultText()} reads back */
    public const array REFUSAL_TEXT_BY_REASON = [
        self::REFUSAL_REASON_OWNER_WROTE_DURING_TURN => self::REFUSAL_TEXT_OWNER_WROTE_DURING_TURN,
        self::REFUSAL_REASON_TURN_ANSWERS_OWNER => self::REFUSAL_TEXT_TURN_ANSWERS_OWNER,
        self::REFUSAL_REASON_NO_SUB_AGENT_RUNNING => self::REFUSAL_TEXT_NO_SUB_AGENT_RUNNING,
    ];

    public function __construct()
    {
        parent::__construct();
        unset($this->objectType);
    }

    public static function create(): static
    {
        return new static();
    }

    /**
     * The answer to a call: COMPLETED with the sub-agents and background jobs it waits for when the turn was opened by
     * the notifications of ended background work only and work whose end wakes the conversation still runs
     * (`$agentWakingWork`) — the call then ends the turn. Refused (FAILED) on a turn the owner (or any other inbound)
     * started: the owner waits for an answer. Answered with a tool-less answer step when nothing runs any more: no
     * notification will come, so the turn must answer now. Refused with a tool-less answer step, before anything else,
     * when the owner wrote while the turn ran (`$freshOwnerInboundNoteText`: the note quoting their rows) — the owner is
     * never waited past.
     */
    public static function answerCall(
        bool $turnOpenedBySubAgentNotificationsOnly,
        AgentWakingWork $agentWakingWork,
        DelegationSubAgentRecords $unfinishedSubAgentRecords,
        ?string $freshOwnerInboundNoteText = null,
        ?string $declaredNextStep = null
    ): AgentMetaToolCallAnswer {
        $hasUnfinishedWorkThatWakes = $agentWakingWork->hasAny();
        if ($freshOwnerInboundNoteText !== null) {
            // the owner wrote while this turn ran (their message's resume met the held claim): this turn answers them
            return AgentMetaToolCallAnswer::failed(
                self::REFUSAL_TEXT_OWNER_WROTE_DURING_TURN . " — this turn answers them now.\n" . $freshOwnerInboundNoteText
            )->withToolLessAnswerStep();
        }
        if (!$turnOpenedBySubAgentNotificationsOnly) {
            return AgentMetaToolCallAnswer::failed(
                self::REFUSAL_TEXT_TURN_ANSWERS_OWNER . ' This turn answers '
                . 'the owner — answer them now (say in ONE sentence what is still running).'
            );
        }
        // the turn's notifications said another sub-agent still ran, and it ended while this call was made: the call was
        // right, so it is no refusal — the turn goes on (it does not end, see afterStep()) and the next step answers
        if (!$hasUnfinishedWorkThatWakes && $declaredNextStep !== null) {
            // the requesting tool named what comes next (a research run's close, a build's rebuild): that step may need a
            // tool, so it is named and no tool-less answer is forced (a research root wrote its summary instead of closing
            // the research)
            return AgentMetaToolCallAnswer::completed(self::ALL_ENDED_MEANWHILE_TEXT . self::ALL_ENDED_MEANWHILE_REST_TEXT . ' ' . $declaredNextStep);
        }
        if (!$hasUnfinishedWorkThatWakes) {
            // the next step keeps its tools: the task may need them (a document built from the results)
            return AgentMetaToolCallAnswer::completed(
                self::ALL_ENDED_MEANWHILE_TEXT . self::ALL_ENDED_MEANWHILE_REST_TEXT . ' ' . self::ALL_ENDED_MEANWHILE_NEXT_STEP_TEXT
            );
        }
        return AgentMetaToolCallAnswer::completed(self::buildWaitingText($unfinishedSubAgentRecords, $agentWakingWork->unreportedBackgroundJobs));
    }

    /**
     * The answer on a turn the owner started that went on while a set that wakes once still runs (a picture set): the
     * call ends the turn without a text (COMPLETED), the set's end opens the next turn with its summary. Refused with a
     * tool-less answer step when the owner wrote while the turn ran.
     */
    public static function answerCallWhileToolRunSetsRun(DelegationSubAgentRecords $unfinishedSetItems, ?string $freshOwnerInboundNoteText = null): AgentMetaToolCallAnswer
    {
        if ($freshOwnerInboundNoteText !== null) {
            return AgentMetaToolCallAnswer::failed(
                self::REFUSAL_TEXT_OWNER_WROTE_DURING_TURN . " — this turn answers them now.\n" . $freshOwnerInboundNoteText
            )->withToolLessAnswerStep();
        }
        return AgentMetaToolCallAnswer::completed(sprintf(
            'Waiting for the set: %d %s still running — the set\'s end opens your next step with its summary.',
            $unfinishedSetItems->count(),
            $unfinishedSetItems->count() === 1 ? 'item is' : 'items are'
        ));
    }

    /**
     * Why a call was refused, read from its stored answer: one of the REFUSAL_REASON_* constants. A refused call is no
     * failure of the tool: the tool only ever answers FAILED to say that the turn must go on or answer
     * ({@see answerCall()}). Null for an answer that is no refusal (a completed call, an empty answer). Pure.
     *
     * @param string|null $resultText the stored answer of a `wait_for_sub_agents` call
     * @return string|null
     */
    public static function findRefusalReasonOfResultText(?string $resultText): ?string
    {
        $trimmedResultText = ltrim((string)($resultText ?? ''));
        if ($trimmedResultText === '') {
            return null;
        }
        foreach (self::REFUSAL_TEXT_BY_REASON as $refusalReason => $refusalText) {
            if (str_starts_with($trimmedResultText, $refusalText)) {
                return $refusalReason;
            }
        }
        return str_starts_with($trimmedResultText, 'Not done:') ? self::REFUSAL_REASON_OTHER : null;
    }

    /**
     * "Waiting for sub-agent #2 and background jobs #12, #14 — each one's end arrives as a notification." The numbered
     * unfinished sub-agents in order, then the unreported background jobs (wake-ups included), at most
     * {@see NAMED_SUB_AGENTS_LIMIT} numbers in all, the rest counted; unfinished sub-agents without a number (a legacy
     * delegation) are named "your sub-agents".
     */
    public static function buildWaitingText(DelegationSubAgentRecords $unfinishedSubAgentRecords, AgentBackgroundJobs $unreportedBackgroundJobs): string
    {
        $subAgentNumbers = [];
        foreach ($unfinishedSubAgentRecords->getNumbered()->getElements() as $unfinishedSubAgentRecord) {
            $subAgentNumbers[] = '#' . $unfinishedSubAgentRecord->number;
        }
        $backgroundJobNumbers = [];
        foreach ($unreportedBackgroundJobs->getElements() as $unreportedBackgroundJob) {
            $backgroundJobNumbers[] = '#' . ($unreportedBackgroundJob->id ?? '?');
        }
        if ($subAgentNumbers === [] && $backgroundJobNumbers === []) {
            return 'Waiting for your sub-agents — each one\'s end arrives as a notification.';
        }
        $namedSubAgentNumbers = array_slice($subAgentNumbers, 0, self::NAMED_SUB_AGENTS_LIMIT);
        $namedBackgroundJobNumbers = array_slice($backgroundJobNumbers, 0, self::NAMED_SUB_AGENTS_LIMIT - count($namedSubAgentNumbers));
        $countedRest = count($subAgentNumbers) + count($backgroundJobNumbers) - count($namedSubAgentNumbers) - count($namedBackgroundJobNumbers);
        $waitedForParts = [];
        if ($namedSubAgentNumbers !== []) {
            $waitedForParts[] = (count($subAgentNumbers) === 1 ? 'sub-agent ' : 'sub-agents ') . implode(', ', $namedSubAgentNumbers);
        } elseif ($subAgentNumbers === [] && $unfinishedSubAgentRecords->count() > 0) {
            $waitedForParts[] = 'your sub-agents';
        }
        if ($namedBackgroundJobNumbers !== []) {
            $waitedForParts[] = (count($backgroundJobNumbers) === 1 ? 'background job ' : 'background jobs ') . implode(', ', $namedBackgroundJobNumbers);
        }
        return 'Waiting for ' . implode(' and ', $waitedForParts)
            . ($countedRest > 0 ? ' and ' . $countedRest . ' more' : '')
            . ' — each one\'s end arrives as a notification.';
    }

    /** A completed call that waits ends the turn after its step; one answered "every sub-agent has ended" and a refused one change nothing. */
    public static function afterStep(ToolCall $toolCall): ?AgentAfterStepRequest
    {
        return ($toolCall->status ?? null) === AIConversationMessage::STATUS_COMPLETED && self::isTurnEndAnswer((string)($toolCall->result ?? ''))
            ? AgentAfterStepRequest::endTurnWithoutText()
            : null;
    }

    /** Whether a COMPLETED call's answer ended the turn: every one but "every sub-agent has ended meanwhile". Pure. */
    public static function isTurnEndAnswer(string $resultText): bool
    {
        return !str_starts_with(ltrim($resultText), self::ALL_ENDED_MEANWHILE_TEXT);
    }

    /** No work request: the dispatch gathers the facts and the tool answers its call itself. */
    public static function workRequest(ToolCall $toolCall): ?AgentToolCallWorkRequest
    {
        return null;
    }

    public function getToolName(): string
    {
        return self::NAME;
    }

    /** @return array<string, mixed> the OpenAI function-tool wire entry */
    public function toOpenAiToolSchema(): array
    {
        return [
            'type' => 'function',
            'function' => [
                'name' => self::NAME,
                'description' => 'End this turn WITHOUT a message and wait for your other sub-agents and background jobs — '
                    . 'only on a turn a notification started whose "Still running:" line names one (or right after you set '
                    . 'a wake-up on such a turn), and only when nothing in it is worth telling the owner yet and no work is '
                    . 'left that does not need them. Each end arrives as its own notification and starts your next turn. '
                    . 'Never on the owner\'s turn (answer, saying in one sentence what still runs), never when everything '
                    . 'has reported.',
                'parameters' => [
                    'type' => 'object',
                    // one optional property: an object schema without properties is refused by a model of the
                    // catalog; the call needs no argument
                    'properties' => [
                        'reason' => [
                            'type' => 'string',
                            'description' => 'Optional: what you wait for, in a few words (never shown to the owner).',
                        ],
                    ],
                    'required' => [],
                ],
            ],
        ];
    }
}
