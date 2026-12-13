<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentOfferedToolsInputs;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdvisorConsultationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentDelegationModelTiersService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFilePicturesService;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Presentation\Mcp\Client\Agents\AgentAdvisorMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentAdvisorConsultRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ModelTiers\AgentDelegationModelTiersServiceDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The advisor is judged by the model a turn actually runs on, not by the conversation's stored model: a run on the
 * advisor's model (a per-turn pick, a console or eval run on a named model) is not offered Agent.Advisor, its tier
 * facts are those of that model, and `consultAdvisor` called by that model is refused without a call and without
 * counting; a weaker model keeps the offer.
 */
class AdvisorFollowsTheModelOfTheRunTest extends IntegrationTestCase
{
    protected AgentAdvisorConsultationsServiceDouble $agentAdvisorConsultationsService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agentAdvisorConsultationsService = new AgentAdvisorConsultationsServiceDouble();
        $this->agentAdvisorConsultationsService->conversationModelName = 'TEST.FAST';
        $this->replaceService(AgentAdvisorConsultationsService::class, $this->agentAdvisorConsultationsService);
    }

    public function testARunOnTheAdvisorsModelIsNotOfferedTheAdvisor(): void
    {
        $conversation = AIConversation::newInstance();

        self::assertSame([], $this->findWithheldSkillNames($conversation, null), 'the stored model is weaker: offered');
        self::assertSame([AISkill::AGENT_ADVISOR], $this->findWithheldSkillNames($conversation, $this->runOnModel('TEST.STRONG')));
        self::assertSame([], $this->findWithheldSkillNames($conversation, $this->runOnModel('TEST.BALANCED')), 'a weaker run model keeps the offer');
        self::assertSame([], $this->findWithheldSkillNames($conversation, $this->runOnModel(null)), 'a run without a model of its own: the stored model decides');

        $this->agentAdvisorConsultationsService->conversationModelName = 'TEST.STRONG';
        self::assertSame([], $this->findWithheldSkillNames($conversation, $this->runOnModel('TEST.FAST')), 'a weaker run on a strong conversation is offered it');
    }

    public function testTheTierFactsAreThoseOfTheRunsModel(): void
    {
        $this->replaceService(AgentDelegationModelTiersService::class, new AgentDelegationModelTiersServiceDouble());
        $conversation = AIConversation::newInstance();
        $conversation->aiModelNameOverride = 'TEST.FAST';

        $agentOfferedToolsInputs = new AgentOfferedToolsInputs();
        $this->invokeProtectedMethod($conversation, 'putDelegationModelTiersOfRunIntoOfferedToolsInputs', [$agentOfferedToolsInputs, $this->runOnModel('TEST.STRONG')]);
        self::assertStringContainsString('Your tier: STRONG.', (string)$agentOfferedToolsInputs->delegationModelTierFacts);
        self::assertStringNotContainsString(AgentDelegationModelTiersService::ADVISOR_WHEN_UNSURE_FACT, (string)$agentOfferedToolsInputs->delegationModelTierFacts);

        $agentOfferedToolsInputs = new AgentOfferedToolsInputs();
        $this->invokeProtectedMethod($conversation, 'putDelegationModelTiersOfRunIntoOfferedToolsInputs', [$agentOfferedToolsInputs, null]);
        self::assertStringContainsString('Your tier: FAST.', (string)$agentOfferedToolsInputs->delegationModelTierFacts);
    }

    public function testTheAdvisorsModelCallingTheToolIsRefusedWithoutACall(): void
    {
        $conversation = AIConversation::newInstance();
        $conversation->messages = new AIConversationMessages();
        $agentAdvisorConsultRequestDto = new AgentAdvisorConsultRequestDto();
        $agentAdvisorConsultRequestDto->brief = 'Final check: is every card complete?';

        try {
            $this->callConsultAdvisor($agentAdvisorConsultRequestDto, $this->provenanceOfCallByModel($conversation, 'TEST.STRONG'));
            self::fail('expected the strongest model to be refused');
        } catch (BadRequestException $refusal) {
            self::assertSame(AgentAdvisorConsultationsService::STRONGEST_MODEL_REFUSAL, $refusal->getMessage());
            self::assertStringContainsString('strongest model here', $refusal->getMessage());
        }
        self::assertSame(0, $this->agentAdvisorConsultationsService->consultAdvisorCalls, 'nothing was called');

        $toolCallMessage = new AIConversationMessage();
        $toolCallMessage->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $toolCallMessage->role = AIConversationMessage::ROLE_ASSISTANT;
        $toolCall = new ToolCall();
        $toolCall->name = AgentAdvisorConsultationsService::TOOL_NAME;
        $toolCall->result = AgentAdvisorConsultationsService::STRONGEST_MODEL_REFUSAL;
        $toolCallMessage->toolCall = $toolCall;
        $conversation->messages->add($toolCallMessage);
        self::assertSame(0, $this->agentAdvisorConsultationsService->countConsultationsOfCurrentTurn($conversation), 'the refusal does not count against the cap');
    }

    public function testAWeakerCallingModelPassesTheLimits(): void
    {
        $conversation = AIConversation::newInstance();
        $this->agentAdvisorConsultationsService->conversationModelName = 'TEST.STRONG';

        $this->agentAdvisorConsultationsService->refuseConsultationOutsideLimitsOfCallingModel($conversation, 'Which of the two?', 1, 'TEST.BALANCED');
        $this->expectException(BadRequestException::class);
        $this->agentAdvisorConsultationsService->refuseConsultationOutsideLimitsOfCallingModel($conversation, 'Which of the two?', 1, null);
    }

    /** @return string[] */
    protected function findWithheldSkillNames(AIConversation $conversation, ?AgentRun $agentRun): array
    {
        return $this->invokeProtectedMethod($conversation, 'findSkillNamesWithheldFromModelOfRun', [$agentRun]);
    }

    protected function runOnModel(?string $modelNameOverride): AgentRun
    {
        /** @var AgentRun $agentRun */
        $agentRun = $this->instantiateWithoutConstructor(AgentRun::class);
        $agentRun->modelNameOverride = $modelNameOverride;
        return $agentRun;
    }

    protected function provenanceOfCallByModel(AIConversation $conversation, string $callingModelName): AgentToolCallProvenance
    {
        $callMessage = new AIConversationMessage();
        $callMessage->aiModelName = $callingModelName;
        $agentToolCallProvenance = new AgentToolCallProvenance();
        $agentToolCallProvenance->toolCallOriginMessage = $callMessage;
        $agentToolCallProvenance->conversation = $conversation;
        return $agentToolCallProvenance;
    }

    protected function callConsultAdvisor(AgentAdvisorConsultRequestDto $agentAdvisorConsultRequestDto, AgentToolCallProvenance $agentToolCallProvenance): void
    {
        /** @var AgentAdvisorMCPPackage $agentAdvisorMCPPackage */
        $agentAdvisorMCPPackage = $this->instantiateWithoutConstructor(AgentAdvisorMCPPackage::class);
        $agentAdvisorMCPPackage->consultAdvisor(
            $agentAdvisorConsultRequestDto,
            $this->agentAdvisorConsultationsService,
            $this->instantiateWithoutConstructor(AgentDriveStoresService::class),
            $this->instantiateWithoutConstructor(AgentFilePicturesService::class),
            $this->instantiateWithoutConstructor(FileSourcesService::class),
            $agentToolCallProvenance
        );
    }

    /** @param mixed[] $arguments */
    protected function invokeProtectedMethod(object $object, string $methodName, array $arguments): mixed
    {
        return (new ReflectionMethod($object, $methodName))->invokeArgs($object, $arguments);
    }

    /** @param class-string $className */
    protected function instantiateWithoutConstructor(string $className): object
    {
        return (new ReflectionClass($className))->newInstanceWithoutConstructor();
    }
}
