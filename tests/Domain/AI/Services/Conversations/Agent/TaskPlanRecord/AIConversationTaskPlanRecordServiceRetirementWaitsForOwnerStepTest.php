<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\TaskPlanRecord;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversations;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationTaskPlanRecordService;
use DDD\Domain\Base\Entities\StaticRegistry;
use DDD\Tests\Agents\Domain\AI\Entities\Conversations\TaskPlan\Characterization\TaskPlanModuleItemTestCase;

/**
 * The retirement of a finished plan at the accepted final answer
 * ({@see AIConversationTaskPlanRecordService::retireFinishedTaskPlanIfDue()}) waits while an item is blocked on the
 * owner and an owner step of the conversation is still open: the click opens a turn by a signal, which reopens no
 * finished plan, so `set_task_status` on the item that waited for the click would find no plan.
 */
class AIConversationTaskPlanRecordServiceRetirementWaitsForOwnerStepTest extends TaskPlanModuleItemTestCase
{
    protected ConversationsServiceRecordingTaskPlanSlicesDouble $conversationsService;

    /** @var array<string, mixed> */
    protected array $entityServicesBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->entityServicesBefore = StaticRegistry::$entityServices;
        $this->conversationsService = self::instantiateWithoutConstructor(ConversationsServiceRecordingTaskPlanSlicesDouble::class);
        StaticRegistry::$entityServices[AIConversations::class] = $this->conversationsService;
        AgentDecisionModelSettings::useForCurrentProcess(AgentDecisionModelSettings::fromConfigured([
            'mode' => 'on',
            'sites' => [
                AgentDecisionModelSettings::SITE_PLAN_DYNAMICS => [
                    AgentDecisionModelSettings::PLAN_DYNAMICS_ASK_DECISION_MODEL => true,
                    AgentDecisionModelSettings::PLAN_DYNAMICS_MODEL_RECEIVES_VERDICT => true,
                ],
            ],
        ]));
    }

    protected function tearDown(): void
    {
        AgentDecisionModelSettings::useForCurrentProcess(null);
        StaticRegistry::$entityServices = $this->entityServicesBefore;
        parent::tearDown();
    }

    public function testAPlanBlockedOnTheOwnerStaysActiveWhileTheOwnersStepIsOpen(): void
    {
        $taskPlan = $this->planWithAnItemBlockedOnTheOwner();
        $conversation = $this->conversationWithPlan($taskPlan);
        $taskPlanRecordService = $this->recordServiceWithOpenOwnerStep(true);

        self::assertTrue($taskPlan->isFinished(), 'blocked counts as terminal: without the wait the plan would retire');
        $taskPlanRecordService->retireFinishedTaskPlanIfDue($conversation, null, false);

        self::assertSame($taskPlan, $conversation->getAgentWorkingState()->taskPlan, 'the step click finds the plan active');
        self::assertSame([], $this->conversationsService->persistedRetirements);
        self::assertSame([], $this->conversationsService->persistedWorkingStateSliceKeys, 'not even a decision stamp');
        self::assertSame(1, $taskPlanRecordService->openOwnerStepLookupCount);
    }

    public function testAPlanBlockedOnTheOwnerRetiresOnceNoOwnerStepIsOpen(): void
    {
        $conversation = $this->conversationWithPlan($this->planWithAnItemBlockedOnTheOwner());

        $this->recordServiceWithOpenOwnerStep(false)->retireFinishedTaskPlanIfDue($conversation, null, false);

        self::assertNull($conversation->getAgentWorkingState()->taskPlan);
        self::assertSame(1, $conversation->getAgentWorkingState()->countFinishedTaskPlans());
        self::assertCount(1, $this->conversationsService->persistedRetirements);
    }

    public function testAPlanWithoutAnItemBlockedOnTheOwnerRetiresWithoutLookingForSteps(): void
    {
        $conversation = $this->conversationWithPlan($this->taskPlan([
            $this->item('Gather the logos', TaskPlanItem::STATUS_DONE),
            $this->itemWithFields('Upload the logo', ['status' => TaskPlanItem::STATUS_BLOCKED, 'requiresUserAction' => false, 'retryable' => false]),
        ]));
        $taskPlanRecordService = $this->recordServiceWithOpenOwnerStep(true);

        $taskPlanRecordService->retireFinishedTaskPlanIfDue($conversation, null, false);

        self::assertNull($conversation->getAgentWorkingState()->taskPlan);
        self::assertSame(0, $taskPlanRecordService->openOwnerStepLookupCount);
    }

    protected function planWithAnItemBlockedOnTheOwner(): TaskPlan
    {
        return $this->taskPlan([
            $this->item('Gather the logos', TaskPlanItem::STATUS_DONE),
            $this->itemWithFields('Set the record image', ['status' => TaskPlanItem::STATUS_BLOCKED, 'requiresUserAction' => true, 'statusNote' => 'waits for the owner\'s step']),
        ]);
    }

    protected function conversationWithPlan(TaskPlan $taskPlan): AIConversation
    {
        $messages = new AIConversationMessages();
        // ObjectSet::add() is BY-REFERENCE — pass a variable, never a method return
        $ownerMessage = $this->ownerText(10, 'set the logos');
        $messages->add($ownerMessage);
        $answerMessage = $this->assistantText(11, 'Two steps wait for your click.');
        $messages->add($answerMessage);
        $conversation = new AIConversation();
        $conversation->id = 77;
        $conversation->messages = $messages;
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->taskPlan = $taskPlan;
        $conversation->agentWorkingState = $agentWorkingState;
        return $conversation;
    }

    protected function recordServiceWithOpenOwnerStep(bool $conversationHasOpenOwnerStep): TaskPlanRecordServiceWithAGivenOpenOwnerStepDouble
    {
        $taskPlanRecordService = new TaskPlanRecordServiceWithAGivenOpenOwnerStepDouble();
        $taskPlanRecordService->conversationHasOpenOwnerStep = $conversationHasOpenOwnerStep;
        return $taskPlanRecordService;
    }
}
