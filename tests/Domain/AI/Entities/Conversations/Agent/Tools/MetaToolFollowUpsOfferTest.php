<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Tools;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\OfferedSkillCatalog;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItems;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\AgentMetaToolFollowUps;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\CheckDelegationsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\DelegateTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\GetTaskPlansTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\MessageSubAgentTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\SetTaskStatusTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\UpdateTaskPlanTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WaitForSubAgentsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentOfferedTools;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentOfferedToolsInputs;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinitions;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The follow-up tools of an opening meta tool ({@see AgentMetaToolFollowUps}): `delegate` and `update_task_plan` are
 * always offered; `check_delegations`, `message_sub_agent`, `wait_for_sub_agents` join after the first delegation,
 * `set_task_status` and `get_task_plans` after the first plan — and stay, also when the conversation is read again
 * (a cold start reads the stored rows). A delegation child never gets the delegation follow-ups; it gets the plan
 * follow-ups only for its own plan.
 */
class MetaToolFollowUpsOfferTest extends UnitTestCase
{
    public function testBeforeTheOpeningToolsOnlyTheOpeningToolsAreOffered(): void
    {
        $names = AgentOfferedTools::buildFor($this->emptySkillCatalog(), $this->offerInputs(false, false))->getToolNames();

        self::assertContains(DelegateTool::NAME, $names);
        self::assertContains(UpdateTaskPlanTool::NAME, $names);
        foreach (AgentMetaToolFollowUps::getFollowUpToolNames() as $followUpToolName) {
            self::assertNotContains($followUpToolName, $names, $followUpToolName . ' waits for its opening tool');
        }
    }

    public function testAfterTheOpeningToolsTheirFollowUpsAreOfferedInTheirFixedOrder(): void
    {
        $names = AgentOfferedTools::buildFor($this->emptySkillCatalog(), $this->offerInputs(true, true))->getToolNames();

        $delegatePosition = (int)array_search(DelegateTool::NAME, $names, true);
        self::assertSame([DelegateTool::NAME, CheckDelegationsTool::NAME, MessageSubAgentTool::NAME], array_slice($names, $delegatePosition, 3));
        self::assertNotContains(WaitForSubAgentsTool::NAME, $names, 'the wait joins only on a notification turn while another sub-agent runs');
        $notificationTurnInputs = $this->offerInputs(true, true);
        $notificationTurnInputs->offersWaitForSubAgents = true;
        self::assertContains(WaitForSubAgentsTool::NAME, AgentOfferedTools::buildFor($this->emptySkillCatalog(), $notificationTurnInputs)->getToolNames());
        $updatePosition = (int)array_search(UpdateTaskPlanTool::NAME, $names, true);
        self::assertSame([UpdateTaskPlanTool::NAME, SetTaskStatusTool::NAME], array_slice($names, $updatePosition, 2));
        self::assertContains(GetTaskPlansTool::NAME, $names, 'append-only: the finished-plans read joins with the plan');
    }

    public function testOutsideAppendOnlyTheWaitStaysOnNotificationTurnsAndTheFinishedPlansReadOnFinishedPlans(): void
    {
        $agentOfferedToolsInputs = $this->offerInputs(true, true);
        $agentOfferedToolsInputs->offersConditionalMetaToolsFromTheStart = false;
        $names = AgentOfferedTools::buildFor($this->emptySkillCatalog(), $agentOfferedToolsInputs)->getToolNames();

        self::assertContains(CheckDelegationsTool::NAME, $names);
        self::assertNotContains(WaitForSubAgentsTool::NAME, $names, 'an owner turn of the swap never sees the wait');
        self::assertContains(SetTaskStatusTool::NAME, $names);
        self::assertNotContains(GetTaskPlansTool::NAME, $names, 'no finished plan yet');
    }

    public function testASubAgentIsNeverOfferedTheDelegationFollowUps(): void
    {
        $agentOfferedToolsInputs = $this->offerInputs(true, true);
        $agentOfferedToolsInputs->allowThreads = false;
        $names = AgentOfferedTools::buildFor($this->emptySkillCatalog(), $agentOfferedToolsInputs)->getToolNames();

        self::assertSame([], array_values(array_intersect($names, AgentMetaToolFollowUps::getFollowUpToolNames([AgentMetaToolFollowUps::GROUP_DELEGATION]))));
        self::assertContains(SetTaskStatusTool::NAME, $names, 'its own plan opens the plan follow-ups');
    }

    public function testAConversationOpensTheDelegationGroupWithItsFirstDelegateRowAndKeepsIt(): void
    {
        $conversation = $this->conversation();
        self::assertFalse($conversation->unlocksMetaToolFollowUps(AgentMetaToolFollowUps::GROUP_DELEGATION));

        $conversation->messages = $this->messages($this->call(DelegateTool::NAME, 4));
        self::assertTrue($conversation->unlocksMetaToolFollowUps(AgentMetaToolFollowUps::GROUP_DELEGATION));
        self::assertFalse($conversation->unlocksMetaToolFollowUps(AgentMetaToolFollowUps::GROUP_TASK_PLAN), 'a delegation opens no plan');
    }

    public function testAResumedConversationReadsTheStoredRowsBehindTheLoadedWindow(): void
    {
        $conversation = $this->conversation([DelegateTool::NAME, UpdateTaskPlanTool::NAME]);
        $conversation->id = 812;

        self::assertTrue($conversation->unlocksMetaToolFollowUps(AgentMetaToolFollowUps::GROUP_DELEGATION), 'a delegate row behind the compaction edge');
        self::assertTrue($conversation->unlocksMetaToolFollowUps(AgentMetaToolFollowUps::GROUP_TASK_PLAN), 'an earlier plan call');
        self::assertSame(1, $conversation->storedReads, 'one read per conversation object');
    }

    public function testAPlanInTheWorkingStateOrAFinishedPlanOpensThePlanGroup(): void
    {
        $withPlan = $this->conversation();
        $withPlan->agentWorkingState = new AgentWorkingState();
        $withPlan->agentWorkingState->taskPlan = $this->taskPlan();
        self::assertTrue($withPlan->unlocksMetaToolFollowUps(AgentMetaToolFollowUps::GROUP_TASK_PLAN));

        $withFinishedPlan = $this->conversation();
        $withFinishedPlan->agentWorkingState = new AgentWorkingState();
        $finishedPlan = $this->taskPlan();
        $finishedPlan->items->getElements()[0]->status = TaskPlanItem::STATUS_DONE;
        $withFinishedPlan->agentWorkingState->taskPlan = $finishedPlan;
        self::assertNotNull($withFinishedPlan->agentWorkingState->retireFinishedTaskPlan(9, '2026-11-30 10:00:00'));
        self::assertNull($withFinishedPlan->getTaskPlan());
        self::assertTrue($withFinishedPlan->unlocksMetaToolFollowUps(AgentMetaToolFollowUps::GROUP_TASK_PLAN), 'a finished plan keeps the group open');

        $withPlanCall = $this->conversation();
        $withPlanCall->messages = $this->messages($this->call(UpdateTaskPlanTool::NAME, 2));
        self::assertTrue($withPlanCall->unlocksMetaToolFollowUps(AgentMetaToolFollowUps::GROUP_TASK_PLAN));
    }

    public function testADelegationChildNeverOpensTheDelegationGroup(): void
    {
        $child = $this->conversation([DelegateTool::NAME]);
        $child->id = 913;
        $child->delegatedFromMessageId = 77;
        $child->rootConversationId = 812;

        self::assertFalse($child->unlocksMetaToolFollowUps(AgentMetaToolFollowUps::GROUP_DELEGATION));
        self::assertFalse($child->unlocksMetaToolFollowUps(AgentMetaToolFollowUps::GROUP_TASK_PLAN), 'no plan of its own');
    }

    public function testAHostOffersAGroupFromTheStartThroughTheOverridePoint(): void
    {
        $conversation = $this->conversation();
        $conversation->groupsFromTheStart = [AgentMetaToolFollowUps::GROUP_TASK_PLAN];

        self::assertTrue($conversation->unlocksMetaToolFollowUps(AgentMetaToolFollowUps::GROUP_TASK_PLAN));
        self::assertFalse($conversation->unlocksMetaToolFollowUps(AgentMetaToolFollowUps::GROUP_DELEGATION));
    }

    /** @param string[] $storedOpeningToolNames what the stored rows called */
    protected function conversation(array $storedOpeningToolNames = []): MetaToolFollowUpsConversation
    {
        /** @var MetaToolFollowUpsConversation $conversation */
        $conversation = self::instantiateWithoutConstructor(MetaToolFollowUpsConversation::class);
        $conversation->messages = new AIConversationMessages();
        $conversation->storedOpeningToolNamesOfTheTest = $storedOpeningToolNames;
        return $conversation;
    }

    protected function taskPlan(): TaskPlan
    {
        $item = new TaskPlanItem();
        $item->text = 'Read the campaigns';
        $item->status = TaskPlanItem::STATUS_OPEN;
        $items = new TaskPlanItems();
        $items->add($item);
        $taskPlan = new TaskPlan();
        $taskPlan->items = $items;
        return $taskPlan;
    }

    protected function call(string $toolName, int $index): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->message = '';
        $message->indexInConversation = $index;
        /** @var ToolCall $toolCall */
        $toolCall = self::instantiateWithoutConstructor(ToolCall::class);
        $toolCall->name = $toolName;
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $toolCall->arguments = [];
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

    protected function emptySkillCatalog(): OfferedSkillCatalog
    {
        /** @var OfferedSkillCatalog $offeredSkillCatalog */
        $offeredSkillCatalog = self::instantiateWithoutConstructor(OfferedSkillCatalog::class);
        $offeredSkillCatalog->skills = new AISkills();
        $offeredSkillCatalog->alreadyLoadedSkillNames = [];
        return $offeredSkillCatalog;
    }

    protected function offerInputs(bool $hasDelegateCall, bool $hasTaskPlan): AgentOfferedToolsInputs
    {
        $agentOfferedToolsInputs = new AgentOfferedToolsInputs();
        $agentOfferedToolsInputs->allowThreads = true;
        $agentOfferedToolsInputs->hasDelegateCall = $hasDelegateCall;
        $agentOfferedToolsInputs->hasTaskPlan = $hasTaskPlan;
        $agentOfferedToolsInputs->offersConditionalMetaToolsFromTheStart = true;
        $agentOfferedToolsInputs->loadedSkillToolDefinitions = new ToolDefinitions();
        return $agentOfferedToolsInputs;
    }
}

/** A conversation whose stored rows and start-of-conversation groups the test names (no database, no configuration). */
class MetaToolFollowUpsConversation extends AIConversation
{
    /** @var string[] */
    public array $storedOpeningToolNamesOfTheTest = [];

    /** @var string[] */
    public array $groupsFromTheStart = [];

    public int $storedReads = 0;

    public function offersMetaToolFollowUpsFromTheStart(string $group): bool
    {
        return in_array($group, $this->groupsFromTheStart, true);
    }

    public function findPurpose(): ?\DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose
    {
        return null;
    }

    protected function findStoredOpeningMetaToolNames(): array
    {
        if (!isset($this->id)) {
            return [];
        }
        if ($this->storedOpeningMetaToolNames === null) {
            $this->storedReads++;
            $this->storedOpeningMetaToolNames = $this->storedOpeningToolNamesOfTheTest;
        }
        return $this->storedOpeningMetaToolNames;
    }
}
