<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecords;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The `wait_for_sub_agents` meta tool: the way a turn that sub-agent notifications
 * started ends WITHOUT a text while other sub-agents still run. No required argument. Offered only to a root conversation, only
 * on a turn opened by sub-agent notifications alone (no owner row, no other signal since the last answer) and only while
 * a sub-agent had an unfinished run at the turn's start ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentOfferedTools::buildFor()}).
 * A completed call ends the turn after its step ({@see AgentAfterStepRequest::endTurnWithoutText()}): no assistant text,
 * no owner-facing message; the next run end's notification resumes the conversation. The tool never waits itself — it
 * ends the turn, and the notifier is what resumes it.
 *
 * @phpstan-consistent-constructor
 */
class WaitForSubAgentsTool extends ValueObject implements AgentMetaTool
{
    public const string NAME = 'wait_for_sub_agents';

    /** Neither a read nor a write ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog}). */
    public const ?string DECLARED_EFFECT = null;

    /** How many unfinished sub-agents the answer names by number; the rest are counted. */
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
     * The answer to a call: COMPLETED with the sub-agents it waits for when the turn was opened by
     * sub-agent notifications only and a sub-agent still runs — the call then ends the turn. Refused (FAILED) on a turn
     * the owner (or any other inbound) started: the owner waits for an answer. Refused with a tool-less answer step when
     * nothing runs any more: no notification will come, so the turn must answer now. Refused with a tool-less answer step,
     * before anything else, when the owner wrote while the turn ran (`$freshOwnerInboundNoteText`: the note quoting
     * their rows) — the owner is never waited past.
     */
    public static function answerCall(
        bool $turnOpenedBySubAgentNotificationsOnly,
        bool $hasUnfinishedSubAgentRun,
        DelegationSubAgentRecords $unfinishedSubAgentRecords,
        ?string $freshOwnerInboundNoteText = null,
        ?string $declaredNextStep = null
    ): AgentMetaToolCallAnswer {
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
        if (!$hasUnfinishedSubAgentRun && $declaredNextStep !== null) {
            // the requesting tool named what comes next (a research run's close, a build's rebuild): that step may need a
            // tool, so it is named and no tool-less answer is forced (a research root wrote its summary instead of closing
            // the research)
            return AgentMetaToolCallAnswer::completed(self::ALL_ENDED_MEANWHILE_TEXT . ' — every result is in the notifications (the newest follow this call). ' . $declaredNextStep);
        }
        if (!$hasUnfinishedSubAgentRun) {
            return AgentMetaToolCallAnswer::completed(
                self::ALL_ENDED_MEANWHILE_TEXT . ' — every result is in the notifications (the newest follow this call). Do not wait: answer the owner now with every result.'
            )->withToolLessAnswerStep();
        }
        return AgentMetaToolCallAnswer::completed(self::buildWaitingText($unfinishedSubAgentRecords));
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
     * "Waiting for sub-agents #4, #5 — each one's end arrives as a notification." The numbered unfinished sub-agents in
     * order, at most {@see NAMED_SUB_AGENTS_LIMIT} named; without a numbered one (a legacy delegation) no number is named.
     */
    public static function buildWaitingText(DelegationSubAgentRecords $unfinishedSubAgentRecords): string
    {
        $subAgentNumbers = [];
        foreach ($unfinishedSubAgentRecords->getNumbered()->getElements() as $unfinishedSubAgentRecord) {
            $subAgentNumbers[] = '#' . $unfinishedSubAgentRecord->number;
        }
        if ($subAgentNumbers === []) {
            return 'Waiting for your sub-agents — each one\'s end arrives as a notification.';
        }
        $namedNumbers = array_slice($subAgentNumbers, 0, self::NAMED_SUB_AGENTS_LIMIT);
        $countedRest = count($subAgentNumbers) - count($namedNumbers);
        return 'Waiting for ' . (count($subAgentNumbers) === 1 ? 'sub-agent ' : 'sub-agents ') . implode(', ', $namedNumbers)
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
                'description' => 'End this turn WITHOUT a message and wait for your other sub-agents — only on a turn a '
                    . 'sub-agent notification started whose "Still running:" line names another sub-agent, and only when '
                    . 'nothing in it is worth telling the owner yet and no work is left that does not need them. Each '
                    . 'sub-agent\'s end arrives as its own notification and starts your next turn. Never on the owner\'s '
                    . 'turn (right after `delegate`: answer, saying in one sentence what still runs), never when every '
                    . 'sub-agent has reported.',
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
