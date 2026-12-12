<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationTurnBudget;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\CheckDelegationsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\DelegateTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WaitForSubAgentsTool;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A field case: the owner asked for many pictures, the model started them as sub-agents and then polled
 * `check_delegations` ten times in twenty seconds, met the step budget's closing step and told the owner the work had
 * paused while every run was fine. Now:
 * - a check without news since the previous one (no run end, no signal, no owner row in between) is answered with the
 *   way out instead of the report ({@see CheckDelegationsTool::isRepeatWithoutNews()});
 * - a step that only follows up running work is free of the step budget, up to
 *   {@see AIConversationTurnMessages::FREE_DELEGATION_FOLLOW_UP_STEPS_PER_TURN} per stretch;
 * - the sub-agents a turn started raise its step budget like a plan's items, without the planned turn's cost cap.
 */
class DelegationFollowUpPollingAndBudgetTest extends UnitTestCase
{
    public function testASecondCheckWithoutNewsIsARepeatAndARunEndInBetweenIsNews(): void
    {
        $firstCheck = $this->modelCall(CheckDelegationsTool::NAME, AIConversationMessage::STATUS_COMPLETED, 2, []);
        $secondCheck = $this->modelCall(CheckDelegationsTool::NAME, AIConversationMessage::STATUS_PENDING, 3, []);
        $secondCheck->id = 303;
        $withoutNews = $this->messages($this->ownerText('Draw 26 animal cards.', 0), $this->delegateCall(1), $firstCheck, $secondCheck);
        self::assertTrue(CheckDelegationsTool::isRepeatWithoutNews($withoutNews, 303));

        $withRunEnd = $this->messages(
            $this->ownerText('Draw 26 animal cards.', 0),
            $this->delegateCall(1),
            $firstCheck,
            $this->signal(AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED, 3),
            $secondCheck
        );
        self::assertFalse(CheckDelegationsTool::isRepeatWithoutNews($withRunEnd, 303), 'a run ended since the previous check');
    }

    public function testTheFirstCheckAndADrillDownAreNoRepeat(): void
    {
        $onlyCheck = $this->modelCall(CheckDelegationsTool::NAME, AIConversationMessage::STATUS_PENDING, 2, []);
        $onlyCheck->id = 302;
        self::assertFalse(CheckDelegationsTool::isRepeatWithoutNews($this->messages($this->ownerText('Draw cards.', 0), $this->delegateCall(1), $onlyCheck), 302));

        $drillDown = $this->modelCall(CheckDelegationsTool::NAME, AIConversationMessage::STATUS_COMPLETED, 2, ['subAgent' => 3]);
        $overview = $this->modelCall(CheckDelegationsTool::NAME, AIConversationMessage::STATUS_PENDING, 3, []);
        $overview->id = 303;
        self::assertFalse(CheckDelegationsTool::isRepeatWithoutNews($this->messages($this->ownerText('Draw cards.', 0), $drillDown, $overview), 303), 'the previous call looked at one sub-agent only');
    }

    public function testTheAnswerToARepeatPointsToWaitForSubAgents(): void
    {
        $answer = CheckDelegationsTool::answerNothingNewSinceTheLastCheck();
        self::assertStringContainsString('Nothing new since your last check_delegations', $answer->text);
        self::assertStringContainsString(WaitForSubAgentsTool::NAME, $answer->text);
    }

    public function testFollowUpOnlyStepsAreFreeUpToTheCapAndOtherStepsCount(): void
    {
        $rows = [$this->ownerText('Draw 26 animal cards.', 0), $this->delegateCall(1)];
        for ($checkNumber = 0; $checkNumber < 10; $checkNumber++) {
            $rows[] = $this->modelCall(CheckDelegationsTool::NAME, AIConversationMessage::STATUS_COMPLETED, 2 + $checkNumber, []);
        }
        $turn = $this->messages(...$rows)->buildCurrentTurn();
        self::assertSame(11, $turn->countModelCallSteps());
        // the delegate step counts; six of the ten checks are free
        self::assertSame(1 + 10 - AIConversationTurnMessages::FREE_DELEGATION_FOLLOW_UP_STEPS_PER_TURN, $turn->countModelCallStepsAgainstTheBudget());
    }

    public function testAStepWithACheckBesideAnotherCallCounts(): void
    {
        $readHead = $this->modelCall('readFile', AIConversationMessage::STATUS_COMPLETED, 2, ['path' => 'a.md']);
        $checkOfTheSameStep = $this->modelCall(CheckDelegationsTool::NAME, AIConversationMessage::STATUS_COMPLETED, 3, []);
        $checkOfTheSameStep->inputTokens = 0;
        $turn = $this->messages($this->ownerText('Draw cards.', 0), $this->delegateCall(1), $readHead, $checkOfTheSameStep)->buildCurrentTurn();
        self::assertSame([], $turn->findDelegationFollowUpOnlyStepPositions());
        self::assertSame(2, $turn->countModelCallStepsAgainstTheBudget());
    }

    public function testTheSubAgentsATurnStartedRaiseItsStepsWithoutTheCostCap(): void
    {
        $rows = [$this->ownerText('Draw 26 animal cards.', 0)];
        for ($itemNumber = 0; $itemNumber < 10; $itemNumber++) {
            $delegateRow = $this->delegateCall(1 + $itemNumber);
            if ($itemNumber > 0) {
                $delegateRow->inputTokens = 0;
            }
            $rows[] = $delegateRow;
        }
        $conversation = new AIConversation();
        $conversation->messages = $this->messages(...$rows);

        $turnBudget = AIConversationTurnBudget::buildForConversation($conversation, false);
        self::assertSame(10, $conversation->messages->buildCurrentTurn()->countSubAgentsStarted());
        // a working turn: its steps and its cost brake (high enough for the sub-agents' own spend)
        self::assertSame(AIConversationTurnBudget::WORKING_TURN_DEFAULT_MAX_STEPS, $turnBudget->totalMaxSteps);
        self::assertSame(AIConversationTurnBudget::WORKING_TURN_DEFAULT_MAX_COST_USD, $turnBudget->maxTurnCostUsd);
    }

    public function testManySubAgentsGetTheWorkingTurnSteps(): void
    {
        $rows = [$this->ownerText('Draw 30 cards.', 0)];
        for ($itemNumber = 0; $itemNumber < 30; $itemNumber++) {
            $rows[] = $this->delegateCall(1 + $itemNumber);
        }
        $conversation = new AIConversation();
        $conversation->messages = $this->messages(...$rows);
        // the sub-agents' floor (6 + 3 × 30) stays capped at 60; the working turn gets its 80 steps
        self::assertSame(60, min(AIConversationTurnBudget::PLANNED_TURN_MAX_STEPS_CEILING, AIConversationTurnBudget::findSubAgentsStepFloorOfCurrentTurn($conversation)));
        self::assertSame(AIConversationTurnBudget::WORKING_TURN_DEFAULT_MAX_STEPS, AIConversationTurnBudget::buildForConversation($conversation, false)->totalMaxSteps);
    }

    protected function delegateCall(int $index): AIConversationMessage
    {
        return $this->modelCall(DelegateTool::NAME, AIConversationMessage::STATUS_COMPLETED, $index, ['toolName' => 'generateImages']);
    }

    protected function ownerText(string $text, int $index): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->message = $text;
        $message->indexInConversation = $index;
        return $message;
    }

    protected function signal(string $signalSource, int $index): AIConversationMessage
    {
        $message = $this->ownerText('[SIGNAL] ' . $signalSource, $index);
        $message->role = AIConversationMessage::ROLE_SYSTEM;
        $message->authorType = AIConversationMessage::AUTHOR_AGENT;
        $message->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $message->signalSource = $signalSource;
        return $message;
    }

    /** @param array<string, mixed> $arguments */
    protected function modelCall(string $toolName, string $status, int $index, array $arguments): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->message = '';
        $message->indexInConversation = $index;
        $message->inputTokens = 1000;
        /** @var ToolCall $toolCall */
        $toolCall = self::instantiateWithoutConstructor(ToolCall::class);
        $toolCall->name = $toolName;
        $toolCall->status = $status;
        $toolCall->arguments = $arguments;
        $message->toolCall = $toolCall;
        return $message;
    }

    protected function messages(AIConversationMessage ...$rows): AIConversationMessages
    {
        $messages = new AIConversationMessages();
        foreach ($rows as $row) {
            $messages->add($row);
        }
        return $messages;
    }
}
