<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationStatusReport;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The `check_delegations` meta-tool: read-only status of the sub-agents this conversation started and of the root's
 * background jobs — offered from its first `delegate` row on (the delegation group) and from the root's first background
 * job on (the background-work group, {@see AgentMetaToolFollowUps::GROUP_BACKGROUND_WORK}). Without arguments every
 * sub-agent and the newest jobs in a line each; with `subAgent` one sub-agent in full. The report is
 * {@see DelegationStatusReport}, gathered by the dispatch. The name stays (stored rows and texts read it).
 *
 * @phpstan-consistent-constructor
 */
class CheckDelegationsTool extends ValueObject implements AgentMetaTool
{
    public const string NAME = 'check_delegations';

    /** The effect the stored-call readers see ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog}). */
    public const ?string DECLARED_EFFECT = MCPToolEffect::READ;

    /**
     * The answer to a check without news: the previous `check_delegations` of the same stretch saw the same work running,
     * and no notification, signal or owner message arrived since (a field case polled ten times in twenty seconds, ran
     * into the step budget and told the owner the work had paused while every run was fine).
     */
    public const string NOTHING_NEW_ANSWER = 'Nothing new since your last check_delegations: the sub-agents and background jobs are still running, '
        . 'and each end arrives as a notification by itself. Do not check again. Do the work that does not need their results; '
        . 'with nothing left, end the turn now with wait_for_sub_agents (or answer the owner with what you have and say in one '
        . 'sentence what is still running).';

    /** @var int Rows the look back for the previous check reads at most */
    public const int PREVIOUS_CHECK_LOOK_BACK_ROWS = 60;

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
     * The `check_delegations` answer: the status report the dispatch built from the sub-agent records
     * and the live look into the running children ({@see DelegationStatusReport::buildFor()}).
     */
    public static function answerCall(DelegationStatusReport $delegationStatusReport): AgentMetaToolCallAnswer
    {
        return AgentMetaToolCallAnswer::completed($delegationStatusReport->toModelText());
    }

    /**
     * Whether this call repeats the previous `check_delegations` overview without news: walking back from the newest row
     * (the call's own row `$callMessageId` skipped), a completed overview check comes before any signal (a run end, a
     * job end, a notification) and before any owner row. A drill-down (`subAgent`) is never such a repeat, and neither is
     * a check whose previous one lies before a signal. Pure.
     */
    public static function isRepeatWithoutNews(AIConversationMessages $aIConversationMessages, ?int $callMessageId): bool
    {
        $rows = array_values($aIConversationMessages->getElements());
        $lookedBackRows = 0;
        for ($position = count($rows) - 1; $position >= 0 && $lookedBackRows < self::PREVIOUS_CHECK_LOOK_BACK_ROWS; $position--) {
            $message = $rows[$position];
            if ($callMessageId !== null && ($message->id ?? null) === $callMessageId) {
                continue;
            }
            $lookedBackRows++;
            if (($message->messageType ?? null) === AIConversationMessage::MESSAGE_SIGNAL || $message->isOwnerAuthoredInbound()) {
                return false;
            }
            $toolCall = isset($message->toolCall) ? $message->toolCall : null;
            if ($toolCall !== null && ($toolCall->name ?? null) === self::NAME
                && ($toolCall->status ?? null) === AIConversationMessage::STATUS_COMPLETED
                && self::readSubAgentNumberFromArguments($toolCall->arguments ?? []) === null
            ) {
                return true;
            }
        }
        return false;
    }

    /** The answer to a check without news ({@see NOTHING_NEW_ANSWER}). */
    public static function answerNothingNewSinceTheLastCheck(): AgentMetaToolCallAnswer
    {
        return AgentMetaToolCallAnswer::completed(self::NOTHING_NEW_ANSWER);
    }

    /**
     * The sub-agent number the call asks about (`subAgent`), null for the overview — an integer or a numeric text,
     * `#` allowed.
     *
     * @param array<string, mixed> $arguments
     */
    public static function readSubAgentNumberFromArguments(array $arguments): ?int
    {
        $subAgentArgument = $arguments['subAgent'] ?? null;
        if (is_int($subAgentArgument)) {
            return $subAgentArgument > 0 ? $subAgentArgument : null;
        }
        if (is_string($subAgentArgument) && preg_match('/^\s*#?(\d+)\s*$/', $subAgentArgument, $numberMatch) === 1) {
            return (int)$numberMatch[1] > 0 ? (int)$numberMatch[1] : null;
        }
        return null;
    }

    /** Nothing for the loop to do after this tool's call. */
    public static function afterStep(ToolCall $toolCall): ?AgentAfterStepRequest
    {
        return null;
    }

    /** No work request: the tool answers its call itself. */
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
                'description' => 'Show your sub-agents and background jobs: each sub-agent\'s number, label, status (QUEUED, '
                    . 'RUNNING, COMPLETED, FAILED, TIMED_OUT, CANCELLED, NOT_RUN) and result, and what a running one is doing '
                    . 'right now; each background job\'s number (#N), label, state and how long it has run. Pass subAgent to see '
                    . 'one sub-agent in full (every run, its whole result, its last steps). Each end also arrives as a '
                    . 'notification by itself — no need to poll. Read-only.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'subAgent' => [
                            'type' => 'integer',
                            'description' => 'Optional: the number of one sub-agent (#N) to show in full.',
                        ],
                    ],
                    'required' => [],
                ],
            ],
        ];
    }
}
