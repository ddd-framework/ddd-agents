<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The clicks of the evaluation owner on shown steps during one case ({@see AgentEvalOwnerStepClick}), in click order.
 *
 * Where the result of a run step stands: the model's tool call that stored the step keeps its answer ("NOT DONE YET …
 * the step is stored …"); the click runs the stored step outside the model's loop, keeps the first lines of the result
 * on the step row and writes them into the chat as a STEP_CONFIRMATION signal the agent's next turn answers. For the
 * evaluation, {@see applyRunStepResultsToToolCalls()} puts the outcome of a run step onto the tool call that stored it,
 * in memory only: `tool`, `status`, `resultContains` / `resultNotContains` then read what the confirmed call did. A
 * discarded step leaves the call as it is.
 *
 * @property AgentEvalOwnerStepClick[] $elements
 * @method AgentEvalOwnerStepClick[] getElements()
 * @method AgentEvalOwnerStepClick|null first()
 * @method AgentEvalOwnerStepClick|null getByUniqueKey(string $uniqueKey)
 * @phpstan-consistent-constructor
 */
class AgentEvalOwnerStepClicks extends ObjectSet
{
    /** @return string[] One failure per click that clicked nothing, in click order */
    public function buildFailures(): array
    {
        $failures = [];
        foreach ($this->getElements() as $agentEvalOwnerStepClick) {
            $failure = $agentEvalOwnerStepClick->buildFailure();
            if ($failure !== null) {
                $failures[] = $failure;
            }
        }
        return $failures;
    }

    /** @return string[] One line per click, for the reload diagnostics */
    public function describeAll(): array
    {
        return array_map(static fn (AgentEvalOwnerStepClick $agentEvalOwnerStepClick): string => $agentEvalOwnerStepClick->describe(), $this->getElements());
    }

    /**
     * Puts the outcome of every run step (EXECUTED or FAILED) onto the model's tool call that stored it, in memory: the
     * call's result becomes the step's result (the step row's excerpt) and its status COMPLETED or FAILED. Nothing is
     * written to the database.
     *
     * @param AIConversationMessages $messages the rows of the conversation the steps were shown in
     * @param int|null $conversationId that conversation; a click of another conversation is left out
     * @return string[] the ids of the tool calls that now carry a step's outcome
     */
    public function applyRunStepResultsToToolCalls(AIConversationMessages $messages, ?int $conversationId): array
    {
        $amendedToolCallIds = [];
        foreach ($this->getElements() as $agentEvalOwnerStepClick) {
            if (!$agentEvalOwnerStepClick->ranStep() || $agentEvalOwnerStepClick->toolCallId === null
                || ($conversationId !== null && $agentEvalOwnerStepClick->conversationId !== $conversationId)
            ) {
                continue;
            }
            foreach ($messages->getElements() as $message) {
                if (($message->messageType ?? null) !== AIConversationMessage::MESSAGE_TOOL_CALL || !isset($message->toolCall)
                    || $message->toolCall->toolCallId !== $agentEvalOwnerStepClick->toolCallId
                ) {
                    continue;
                }
                $stepFailed = $agentEvalOwnerStepClick->stepStatus === AgentStepConfirmation::STATUS_FAILED;
                $message->toolCall->result = static::buildToolResultText((string)$agentEvalOwnerStepClick->resultExcerpt, $stepFailed);
                $message->toolCall->status = $stepFailed ? AIConversationMessage::STATUS_FAILED : AIConversationMessage::STATUS_COMPLETED;
                $amendedToolCallIds[] = $agentEvalOwnerStepClick->toolCallId;
            }
        }
        return $amendedToolCallIds;
    }

    /**
     * @param string $resultText the step's result as the owner reads it
     * @param bool $isError whether running the step failed
     * @return string The result in the form a tool call stores (an MCP response with one text item)
     */
    public static function buildToolResultText(string $resultText, bool $isError): string
    {
        $toolResult = ['content' => [['type' => 'text', 'text' => $resultText]]];
        if ($isError) {
            $toolResult['isError'] = true;
        }
        return (string)json_encode($toolResult, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
