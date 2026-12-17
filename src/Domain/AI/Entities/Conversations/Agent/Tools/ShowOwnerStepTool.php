<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepShowAgainOutcome;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The `show_owner_step` meta tool: the agent shows a step that waits for the owner's click again by its NUMBER
 * ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService::showWaitingStepOfConversationAgain()}),
 * without the stored arguments it may no longer see (a compacted conversation). It only SHOWS: the widget of the same
 * stored step is written into the reply; nothing is stored, nothing runs — only the owner's click runs a step. Only
 * steps of the conversation itself, once per owner turn. A follow-up tool of the group `ownerSteps` (opened by the
 * conversation's first stored step, it stays); never offered to a sub-agent. The dispatch asks the service; the answers
 * are built here.
 *
 * @phpstan-consistent-constructor
 */
class ShowOwnerStepTool extends ValueObject implements AgentMetaTool
{
    public const string NAME = 'show_owner_step';

    /** Neither a read nor a write of the space's data ({@see \DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog}). */
    public const ?string DECLARED_EFFECT = null;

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
     * The step number the call names (`step`): an integer or a numeric text, `#` allowed; null when it names none.
     *
     * @param array<string, mixed> $arguments
     */
    public static function readStepNumberFromArguments(array $arguments): ?int
    {
        $stepArgument = $arguments['step'] ?? null;
        if (is_int($stepArgument)) {
            return $stepArgument > 0 ? $stepArgument : null;
        }
        if (is_string($stepArgument) && preg_match('/^\s*#?(\d+)\s*$/', $stepArgument, $numberMatch) === 1) {
            return (int)$numberMatch[1] > 0 ? (int)$numberMatch[1] : null;
        }
        return null;
    }

    /** The answer to a call that names no step number. */
    public static function answerWithoutStepNumber(): AgentMetaToolCallAnswer
    {
        return AgentMetaToolCallAnswer::failed('Not shown: name the step by its number, e.g. {"step": 12} — the steps that wait are listed with their numbers beside the conversation.');
    }

    /** The answer to a call from a sub-agent: the steps belong to the main conversation. */
    public static function answerInASubAgent(): AgentMetaToolCallAnswer
    {
        return AgentMetaToolCallAnswer::failed('Not shown: a sub-agent has no steps waiting for the owner. Say in your result which step the owner should see.');
    }

    /** The answer to the service's outcome. */
    public static function answerOutcome(AgentStepShowAgainOutcome $agentStepShowAgainOutcome): AgentMetaToolCallAnswer
    {
        $stepNumber = $agentStepShowAgainOutcome->stepConfirmationId;
        $stepName = '#' . $stepNumber . ($agentStepShowAgainOutcome->toolName !== null ? ' ' . $agentStepShowAgainOutcome->toolName : '')
            . ($agentStepShowAgainOutcome->targetLine !== null && trim($agentStepShowAgainOutcome->targetLine) !== '' ? ' (' . trim($agentStepShowAgainOutcome->targetLine) . ')' : '');
        $cardLine = $agentStepShowAgainOutcome->cardStepConfirmationId !== null && $agentStepShowAgainOutcome->cardStepConfirmationId !== $stepNumber
            ? 'the card of step #' . $agentStepShowAgainOutcome->cardStepConfirmationId . ', which lists it with the other steps of its list (' . $agentStepShowAgainOutcome->cardStepCount . ' steps),'
            : 'its widget';
        return match ($agentStepShowAgainOutcome->outcome) {
            AgentStepShowAgainOutcome::OUTCOME_SHOWN => AgentMetaToolCallAnswer::completed(
                'Shown again: ' . $cardLine . ' is in this reply now — step ' . $stepName . ', the same stored step (nothing new was '
                . 'stored, nothing ran). It runs as stored only when the owner clicks it; you then get the result as a message. The '
                . 'button is the question: do not ask for a yes in your text (no "Shall I …?", in no language) and do not call the '
                . 'step\'s tool for it. Tell the owner in one short sentence, as a statement, that the waiting step is shown again.'
            ),
            AgentStepShowAgainOutcome::OUTCOME_ALREADY_SHOWN_IN_THIS_TURN => AgentMetaToolCallAnswer::completed(
                'Nothing shown again: step ' . $stepName . ' waits for the owner\'s click and ' . $cardLine . ' already stands in '
                . 'this turn. Do not show it again in this turn and do not call the step\'s tool for it.'
            ),
            AgentStepShowAgainOutcome::OUTCOME_NOT_SHOWN_HERE => AgentMetaToolCallAnswer::failed(
                'Not shown: step ' . $stepName . ' still waits for the owner\'s click, but no widget can be shown here (no written '
                . 'chat). Tell the owner that the step waits for their click in the written chat. Nothing ran.'
            ),
            AgentStepShowAgainOutcome::OUTCOME_NO_LONGER_WAITS => AgentMetaToolCallAnswer::failed(static::buildNoLongerWaitsText($agentStepShowAgainOutcome, $stepName)),
            default => AgentMetaToolCallAnswer::failed(
                'Not shown: no step #' . $stepNumber . ' of this conversation exists. Only the steps listed as waiting can be '
                . 'shown again; nothing was shown and nothing ran.'
            ),
        };
    }

    /** The answer for a step that no longer waits: what its state means and the next move. */
    protected static function buildNoLongerWaitsText(AgentStepShowAgainOutcome $agentStepShowAgainOutcome, string $stepName): string
    {
        $stepStatus = (string)($agentStepShowAgainOutcome->stepStatus ?? '');
        $toolName = $agentStepShowAgainOutcome->toolName ?? 'its tool';
        return match ($stepStatus) {
            AgentStepConfirmation::STATUS_EXECUTED => 'Not shown: step ' . $stepName . ' already RAN on the owner\'s confirmation; do not repeat it.',
            AgentStepConfirmation::STATUS_RUNNING => 'Not shown: step ' . $stepName . ' is RUNNING now on the owner\'s confirmation; its result follows as a message.',
            AgentStepConfirmation::STATUS_DISCARDED => 'Not shown: the owner DISCARDED step ' . $stepName . '; nothing of it was done. Ask the owner before you call ' . $toolName . ' for it again.',
            default => 'Not shown: step ' . $stepName . ' no longer waits (' . ($stepStatus !== '' ? $stepStatus : 'ended') . '); nothing of it '
                . 'was done and its widget can no longer be clicked. If the owner still wants the step, call ' . $toolName . ' again with '
                . 'the arguments it needs now.',
        };
    }

    /** Nothing for the loop to do after this tool's call. */
    public static function afterStep(ToolCall $toolCall): ?AgentAfterStepRequest
    {
        return null;
    }

    /** No work request: the dispatch answers the call. */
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
                'description' => 'Show a step that waits for the owner\'s click again, by its number (#N), when the owner cannot '
                    . 'find or click its widget or asks to see it. Shows only: nothing runs, nothing new is stored. The waiting '
                    . 'steps are listed with their numbers beside the conversation.',
                'parameters' => [
                    'type' => 'object',
                    'properties' => [
                        'step' => [
                            'type' => 'integer',
                            'description' => 'The number of the waiting step (#N) to show again.',
                        ],
                    ],
                    'required' => ['step'],
                ],
            ],
        ];
    }
}
