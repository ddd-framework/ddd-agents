<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\LoadSkillsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentRepeatedToolCallCheck;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Which `load_skills` calls of a turn count as unproductive (loaded nothing, or a gate refused a name; never a call that
 * did not run), and the corrective that lists what is loaded and what can still be loaded.
 */
class UnproductiveSkillLoadsTest extends UnitTestCase
{
    public function testTheTurnCountsLoadsThatBroughtNothingOrWereRefusedAndNoCallThatDidNotRun(): void
    {
        $previousOwner = $this->row(AIConversationMessage::ROLE_USER, 'earlier request', 0);
        $earlierTurnLoad = $this->loadCall(1, loadedNothing: true);
        $owner = $this->row(AIConversationMessage::ROLE_USER, 'save the logo and show it here', 2);
        $loadedNothing = $this->loadCall(3, loadedNothing: true);
        $refusedASubSkill = $this->loadCall(4, refusedASkill: true);
        $productive = $this->loadCall(5);
        $answeredByTheGuard = $this->loadCall(6, loadedNothing: false);
        $answeredByTheGuard->toolCall->wasRefusedAsDuplicate = true;
        $heldBack = $this->loadCall(7, loadedNothing: true);
        $heldBack->toolCall->wasWithheldOnStep = true;

        $messages = new AIConversationMessages();
        foreach ([$previousOwner, $earlierTurnLoad, $owner, $loadedNothing, $refusedASubSkill, $productive, $answeredByTheGuard, $heldBack] as $row) {
            $messages->add($row);
        }

        self::assertSame(2, $messages->buildCurrentTurn()->countUnproductiveSkillLoadCalls());
        self::assertTrue($refusedASubSkill->toolCall->isUnproductiveSkillLoad());
        self::assertFalse($productive->toolCall->isUnproductiveSkillLoad());
    }

    public function testTheEscalationCountsOnlyLoadsInARowSinceTheLastProgress(): void
    {
        $owner = $this->row(AIConversationMessage::ROLE_USER, 'show me the logo here', 0);
        // a first load refused by a gate, then a different, valid load: the valid load is progress
        $refusedByAGate = $this->loadCall(1, loadedNothing: true, refusedASkill: true);
        $validLoad = $this->loadCall(2);
        // a long turn: a repeated load between real work, again and again
        $repeatedLoadA = $this->loadCall(3, loadedNothing: true);
        $workA = $this->otherToolCall(4, AIConversationMessage::STATUS_COMPLETED);
        $repeatedLoadB = $this->loadCall(5, loadedNothing: true);
        $workB = $this->otherToolCall(6, AIConversationMessage::STATUS_COMPLETED);
        $repeatedLoadC = $this->loadCall(7, loadedNothing: true);
        $repeatedLoadD = $this->loadCall(8, loadedNothing: true);
        $heldBack = $this->loadCall(9, loadedNothing: true);
        $heldBack->toolCall->wasWithheldOnStep = true;
        $notRunYet = $this->otherToolCall(10, AIConversationMessage::STATUS_PENDING);

        $messages = new AIConversationMessages();
        foreach ([$owner, $refusedByAGate, $validLoad, $repeatedLoadA, $workA, $repeatedLoadB, $workB, $repeatedLoadC, $repeatedLoadD, $heldBack, $notRunYet] as $row) {
            $messages->add($row);
        }
        $currentTurn = $messages->buildCurrentTurn();

        self::assertSame(5, $currentTurn->countUnproductiveSkillLoadCalls(), 'the corrective counts the whole turn');
        self::assertSame(2, $currentTurn->countUnproductiveSkillLoadCallsSinceLastProgress(), 'the escalation counts the loads since the last work');
        self::assertLessThanOrEqual(AgentRepeatedToolCallCheck::MAX_UNPRODUCTIVE_SKILL_LOADS_PER_TURN, $currentTurn->countUnproductiveSkillLoadCallsSinceLastProgress());
    }

    public function testTheCorrectiveNamesWhatIsLoadedAndWhatCanStillBeLoaded(): void
    {
        $loadableSkillNames = [];
        for ($skillNumber = 1; $skillNumber <= 17; $skillNumber++) {
            $loadableSkillNames[] = 'Shop.Area' . $skillNumber;
        }
        $corrective = LoadSkillsTool::buildCorrectiveAfterUnproductiveLoads(3, ['Agent.Files'], ['showImages', 'viewImages'], ['Agent.Files', ...$loadableSkillNames]);
        self::assertSame(
            'STOP loading: this turn made 3 `load_skills` calls that loaded nothing new or were refused. Loaded right now: Agent.Files — '
                . 'their tools are ALREADY in your tool list (showImages, viewImages). The only skills you can still load here: '
                . implode(', ', array_slice($loadableSkillNames, 0, 15)) . ' and 2 more. A name refused in this turn stays refused: never ask '
                . 'for it again. Next: call a tool of the loaded skills directly, load one skill of that list by its exact name, or answer the owner.',
            $corrective
        );
        self::assertStringEndsWith(
            'No other skill can be loaded here. A name refused in this turn stays refused: never ask for it again. Your next step has no '
                . 'tools: answer the owner now from what you have; a part that needed a tool you do not have is not done — say so plainly.',
            LoadSkillsTool::buildCorrectiveAfterUnproductiveLoads(4, [], [], [], true)
        );
    }

    protected function row(string $role, string $text, int $index): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->role = $role;
        $message->authorType = $role === AIConversationMessage::ROLE_USER ? AIConversationMessage::AUTHOR_USER : AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->message = $text;
        $message->indexInConversation = $index;
        return $message;
    }

    protected function otherToolCall(int $index, string $status): AIConversationMessage
    {
        $message = $this->row(AIConversationMessage::ROLE_ASSISTANT, '', $index);
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        /** @var ToolCall $toolCall */
        $toolCall = self::instantiateWithoutConstructor(ToolCall::class);
        $toolCall->name = 'listFiles';
        $toolCall->status = $status;
        $toolCall->arguments = [];
        $message->toolCall = $toolCall;
        return $message;
    }

    protected function loadCall(int $index, bool $loadedNothing = false, bool $refusedASkill = false): AIConversationMessage
    {
        $message = $this->row(AIConversationMessage::ROLE_ASSISTANT, '', $index);
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        /** @var ToolCall $toolCall */
        $toolCall = self::instantiateWithoutConstructor(ToolCall::class);
        $toolCall->name = LoadSkillsTool::NAME;
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $toolCall->arguments = ['skill_names' => ['Agent.Files.Pictures' . $index]];
        $toolCall->loadSkillsCallLoadedNothing = $loadedNothing;
        $toolCall->loadSkillsCallRefusedASkill = $refusedASkill;
        $message->toolCall = $toolCall;
        return $message;
    }
}
