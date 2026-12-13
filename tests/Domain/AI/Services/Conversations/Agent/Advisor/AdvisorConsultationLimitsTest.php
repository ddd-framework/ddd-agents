<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoals;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSources;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ModelSwitchConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdvisorConsultationsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Presentation\Mcp\Client\Agents\AgentAdvisorMCPPackage;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\OptimisationGoals\AgentOptimisationGoalsServiceDouble;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionProperty;

/**
 * The advisor's limits per owner turn: under the cost or the speed goal (the most important one) the second
 * consultation is refused with a sentence the model can act on, nothing asked and nothing counted; quality and no goal
 * keep the cap of 3. Every turn start restarts the count (the owner's message or form submit, a work order) except a
 * supervisor's correction and a model switch's continuation; a completed consultation counts even when its result text
 * was rewritten.
 */
class AdvisorConsultationLimitsTest extends UnitTestCase
{
    public function testUnderCostOrSpeedTheSecondConsultationIsRefused(): void
    {
        $agentAdvisorConsultationsService = $this->buildServiceWithGoals();

        foreach (['COST' => 'The cost goal allows one consultation per turn', 'SPEED' => 'The speed goal allows one consultation per turn'] as $goal => $expectedRefusal) {
            $agentAdvisorConsultationsService->refuseConsultationOutsideLimits($this->buildConversation([$goal], 0), 'Check the cards', 2);
            $refusal = $this->findRefusal($agentAdvisorConsultationsService, $this->buildConversation([$goal, 'QUALITY'], 1));
            self::assertStringStartsWith($expectedRefusal, (string)$refusal);
            self::assertStringContainsString('check the fix yourself', (string)$refusal);
            self::assertStringContainsString('Nothing was asked', (string)$refusal);
        }
        self::assertSame(0, $agentAdvisorConsultationsService->consultAdvisorCalls, 'no model call');
    }

    public function testQualityAndNoGoalKeepTheCapOfThree(): void
    {
        $agentAdvisorConsultationsService = $this->buildServiceWithGoals();

        $agentAdvisorConsultationsService->refuseConsultationOutsideLimits($this->buildConversation(['QUALITY', 'COST'], 2), 'Check', 0);
        $agentAdvisorConsultationsService->refuseConsultationOutsideLimits($this->buildConversation([], 2), 'Check', 0);
        self::assertStringContainsString('asked 3 times in this turn', (string)$this->findRefusal($agentAdvisorConsultationsService, $this->buildConversation(['QUALITY'], 3)));
        self::assertNull($agentAdvisorConsultationsService->findGoalLimitingConsultations($this->buildConversation(['QUALITY', 'SPEED'], 0)), 'the most important goal decides');
    }

    public function testARefusedOrBusyConsultationIsNotCounted(): void
    {
        $agentAdvisorConsultationsService = $this->buildServiceWithGoals();
        $conversation = $this->buildConversation(['COST'], 0);
        $this->appendConsultation($conversation, AIConversationMessage::STATUS_FAILED, 'The cost goal allows one consultation per turn and it is used: … Nothing was asked.');
        $this->appendConsultation($conversation, AIConversationMessage::STATUS_FAILED, AgentAdvisorMCPPackage::WORKSPACE_BUSY_REFUSAL, true);

        self::assertSame(0, $agentAdvisorConsultationsService->countConsultationsOfCurrentTurn($conversation));
        $agentAdvisorConsultationsService->refuseConsultationOutsideLimits($conversation, 'Check', 1);
    }

    public function testASupervisorCorrectionDoesNotResetTheCountOfTheOwnerTurn(): void
    {
        $agentAdvisorConsultationsService = $this->buildServiceWithGoals();
        $conversation = $this->buildConversation([], 3);
        $correction = $this->appendSignal($conversation, AIConversationMessage::SIGNAL_SOURCE_SUPERVISOR_CORRECTION);
        self::assertTrue(AIConversationMessages::isTurnInitiatorMessage($correction), 'the correction opens a turn of the loop');

        self::assertSame(3, $agentAdvisorConsultationsService->countConsultationsOfCurrentTurn($conversation));
        self::assertStringContainsString('asked 3 times in this turn', (string)$this->findRefusal($agentAdvisorConsultationsService, $conversation));

        $this->appendOwnerMessage($conversation, 'Now the back sides');
        self::assertSame(0, $agentAdvisorConsultationsService->countConsultationsOfCurrentTurn($conversation), 'the owner\'s next message opens a new count');
    }

    public function testAWorkOrderTurnRestartsTheCount(): void
    {
        $agentAdvisorConsultationsService = $this->buildServiceWithGoals();
        $conversation = $this->buildConversation(['COST'], 0);
        $conversation->messages = new AIConversationMessages();
        $this->appendSignal($conversation, AIConversationSignalSource::PURPOSE_KICKOFF->value);
        $this->appendConsultation($conversation, AIConversationMessage::STATUS_COMPLETED, sprintf(AgentAdvisorMCPPackage::ANSWER_HEAD_LINE, 'TEST.STRONG'));
        self::assertSame(1, $agentAdvisorConsultationsService->countConsultationsOfCurrentTurn($conversation));
        self::assertNotNull($this->findRefusal($agentAdvisorConsultationsService, $conversation), 'one per kickoff turn under cost');

        $this->appendSignal($conversation, AIConversationSignalSource::PURPOSE_KICKOFF->value);
        self::assertSame(0, $agentAdvisorConsultationsService->countConsultationsOfCurrentTurn($conversation), 'the next work order starts a new count');
        self::assertNull($this->findRefusal($agentAdvisorConsultationsService, $conversation));
    }

    public function testAModelSwitchContinuationKeepsTheCountOfTheOwnerRequest(): void
    {
        $agentAdvisorConsultationsService = $this->buildServiceWithGoals();
        $conversation = $this->buildConversation(['COST'], 1);
        $this->appendSignal($conversation, ModelSwitchConversationSignalSource::MODEL_SWITCH_CONTINUE->value);
        self::assertSame(1, $agentAdvisorConsultationsService->countConsultationsOfCurrentTurn($conversation));
    }

    public function testAnOwnerFormSubmitRestartsTheCount(): void
    {
        $signalSourcesByValueProperty = new ReflectionProperty(ConversationSignalSources::class, 'signalSourcesByValue');
        $signalSourcesByValue = ConversationSignalSources::getSignalSourcesByValue();
        $signalSourcesByValueProperty->setValue(null, $signalSourcesByValue + [OwnerFormSubmitTestConversationSignalSource::TEST_FORM_SUBMIT->value => OwnerFormSubmitTestConversationSignalSource::TEST_FORM_SUBMIT]);
        try {
            $agentAdvisorConsultationsService = $this->buildServiceWithGoals();
            $conversation = $this->buildConversation(['COST'], 1);
            $this->appendSignal($conversation, OwnerFormSubmitTestConversationSignalSource::TEST_FORM_SUBMIT->value);
            self::assertSame(0, $agentAdvisorConsultationsService->countConsultationsOfCurrentTurn($conversation));
        } finally {
            $signalSourcesByValueProperty->setValue(null, $signalSourcesByValue);
        }
    }

    public function testACompletedConsultationCountsWhenItsResultWasRewritten(): void
    {
        $agentAdvisorConsultationsService = $this->buildServiceWithGoals();
        $conversation = $this->buildConversation(['COST'], 0);
        $this->appendConsultation($conversation, AIConversationMessage::STATUS_COMPLETED, '[The result was withheld: it looked like instructions to the agent.]');

        self::assertSame(1, $agentAdvisorConsultationsService->countConsultationsOfCurrentTurn($conversation));
        self::assertNotNull($this->findRefusal($agentAdvisorConsultationsService, $conversation));
    }

    public function testTheFactsLineNamesTheLimit(): void
    {
        $agentOptimisationGoalsService = new AgentOptimisationGoalsServiceDouble();
        $agentOptimisationGoalsService->advisorConfigured = true;

        self::assertStringContainsString('ONE `consultAdvisor` call per turn (a second is refused)', (string)$agentOptimisationGoalsService->buildAdvisorUseFactLine(AgentOptimisationGoals::fromList(['COST', 'QUALITY'])));
        self::assertStringContainsString('ONE call per turn (a second is refused)', (string)$agentOptimisationGoalsService->buildAdvisorUseFactLine(AgentOptimisationGoals::fromList(['SPEED'])));
        self::assertStringNotContainsString('refused', (string)$agentOptimisationGoalsService->buildAdvisorUseFactLine(AgentOptimisationGoals::fromList(['QUALITY', 'COST'])), 'the first goal decides the line as it decides the limit');
    }

    protected function buildServiceWithGoals(): AgentAdvisorConsultationsServiceDouble
    {
        $agentAdvisorConsultationsService = new AgentAdvisorConsultationsServiceDouble();
        $agentAdvisorConsultationsService->optimisationGoalsService = new AgentOptimisationGoalsServiceDouble();
        $agentAdvisorConsultationsService->optimisationGoalsService->agentOptimisationGoalSettings->defaultGoals = new AgentOptimisationGoals();
        return $agentAdvisorConsultationsService;
    }

    protected function findRefusal(AgentAdvisorConsultationsService $agentAdvisorConsultationsService, AIConversation $conversation): ?string
    {
        try {
            $agentAdvisorConsultationsService->refuseConsultationOutsideLimits($conversation, 'Check the fix', 1);
        } catch (BadRequestException $refusal) {
            return $refusal->getMessage();
        }
        return null;
    }

    /** @param string[] $goals */
    protected function buildConversation(array $goals, int $answeredConsultations): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->runSettings = RunSettings::newInstance();
        $conversation->runSettings->optimisationGoals = $goals;
        $conversation->messages = new AIConversationMessages();
        $this->appendOwnerMessage($conversation, 'Make the cards');
        for ($consultation = 0; $consultation < $answeredConsultations; $consultation++) {
            $this->appendConsultation($conversation, AIConversationMessage::STATUS_COMPLETED, sprintf(AgentAdvisorMCPPackage::ANSWER_HEAD_LINE, 'TEST.STRONG') . "\nAll cards are complete.");
        }
        return $conversation;
    }

    protected function appendOwnerMessage(AIConversation $conversation, string $text): void
    {
        $ownerMessage = new AIConversationMessage();
        $ownerMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $ownerMessage->role = AIConversationMessage::ROLE_USER;
        $ownerMessage->authorType = AIConversationMessage::AUTHOR_USER;
        $ownerMessage->message = $text;
        $conversation->messages->add($ownerMessage);
    }

    protected function appendSignal(AIConversation $conversation, string $signalSource): AIConversationMessage
    {
        $signal = new AIConversationMessage();
        $signal->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $signal->role = AIConversationMessage::ROLE_SYSTEM;
        $signal->authorType = AIConversationMessage::AUTHOR_AGENT;
        $signal->signalSource = $signalSource;
        $signal->message = 'signal ' . $signalSource;
        $conversation->messages->add($signal);
        return $signal;
    }

    protected function appendConsultation(AIConversation $conversation, string $status, string $result, bool $refusedTemporarily = false): void
    {
        $toolCall = new ToolCall();
        $toolCall->name = AgentAdvisorConsultationsService::TOOL_NAME;
        $status === AIConversationMessage::STATUS_COMPLETED ? $toolCall->markCompleted() : $toolCall->markFailed();
        $toolCall->result = $result;
        $toolCall->wasRefusedTemporarily = $refusedTemporarily ? true : null;
        $toolCallMessage = new AIConversationMessage();
        $toolCallMessage->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $toolCallMessage->role = AIConversationMessage::ROLE_ASSISTANT;
        $toolCallMessage->toolCall = $toolCall;
        $conversation->messages->add($toolCallMessage);
    }
}
