<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\Evals\AgentEvalRunCosts;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\UsageLogs\AIUsageBookedCosts;
use DDD\Domain\AI\Entities\Models\Settings\AILanguageModelSetting;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdvisorConsultationsService;
use DDD\Presentation\Mcp\Client\Agents\AgentAdvisorMCPPackage;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusApiOperation;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;

/**
 * The advisor (`consultAdvisor`): ONE call without tools whose payload carries the brief and the pictures as content
 * parts; its answer is read whole; the limits refuse before any call.
 */
class AgentAdvisorConsultationTest extends UnitTestCase
{
    public function testTheCallCarriesNoToolsTheBriefAndEveryPicture(): void
    {
        $argusAgentAdvisorConsultation = $this->consultationOnModel();
        $argusAgentAdvisorConsultation->brief = 'Final check: 24 cards, one picture each. Complete?';
        $argusAgentAdvisorConsultation->pictureDataUrls = ['data:image/png;base64,AAAA', 'data:image/png;base64,BBBB'];

        $requestBody = $argusAgentAdvisorConsultation->buildRequestBodyForTest();

        self::assertArrayNotHasKey('tools', $requestBody);
        self::assertArrayNotHasKey('tool_choice', $requestBody);
        self::assertArrayNotHasKey('response_format', $requestBody);
        self::assertSame('example/strong-1', $requestBody['model']);
        self::assertSame('system', $requestBody['messages'][0]['role']);
        $userParts = $requestBody['messages'][1]['content'];
        self::assertSame('text', $userParts[0]['type']);
        self::assertStringContainsString('Final check: 24 cards', $userParts[0]['text']);
        self::assertSame(['data:image/png;base64,AAAA', 'data:image/png;base64,BBBB'], [$userParts[1]['image_url']['url'], $userParts[2]['image_url']['url']]);
    }

    public function testTheAnswerLandsWholeAndNoAnswerKeepsItsReason(): void
    {
        $longAnswer = 'page 3: card 7 is a grey box. ' . str_repeat('A finding with its place. ', 600) . 'NOT DONE';
        $argusAgentAdvisorConsultation = $this->consultationOnModel();
        $responseBody = $this->chatCompletion($longAnswer);
        $apiOperation = $this->apiOperation(200);
        $argusAgentAdvisorConsultation->handleLoadResponseInternal($responseBody, $apiOperation);

        self::assertTrue($argusAgentAdvisorConsultation->hasAnswer());
        self::assertSame($longAnswer, $argusAgentAdvisorConsultation->answerText, 'never cut (delegate cuts at 8,000 characters)');
        self::assertGreaterThan(8000, mb_strlen((string)$argusAgentAdvisorConsultation->answerText));

        $failedConsultation = $this->consultationOnModel();
        $emptyResponseBody = $this->chatCompletion('');
        $failedConsultation->handleLoadResponseInternal($emptyResponseBody, $apiOperation);
        self::assertFalse($failedConsultation->hasAnswer());
        self::assertStringStartsWith('the advisor did not answer', (string)$failedConsultation->failureReason);
    }

    public function testTheLimitsRefuseBeforeAnyCall(): void
    {
        $agentAdvisorConsultationsService = new AgentAdvisorConsultationsServiceDouble();
        $agentAdvisorConsultationsService->refuseConsultationOutsideLimits(null, 'Which of the two?', 2);

        $this->assertRefused($agentAdvisorConsultationsService, null, '  ', 0, 'needs `brief`');
        $this->assertRefused($agentAdvisorConsultationsService, null, 'Check', AgentAdvisorConsultationsService::DEFAULT_MAX_PICTURES + 1, 'at most 8');
        $this->assertRefused($agentAdvisorConsultationsService, null, str_repeat('x', AgentAdvisorConsultationsService::DEFAULT_MAX_BRIEF_CHARACTERS + 1), 0, 'Shorten it');
        $this->assertRefused($agentAdvisorConsultationsService, $this->conversationWithConsultations(3), 'Check', 0, 'asked 3 times in this turn');
        $agentAdvisorConsultationsService->advisorModelName = null;
        $this->assertRefused($agentAdvisorConsultationsService, null, 'Check', 0, 'No advisor model');
    }

    public function testAnEvaluationRunShowsTheAdvisorsCostAsItsOwnPart(): void
    {
        $agentEvalRunCosts = AgentEvalRunCosts::newInstance();
        $agentEvalRunCosts->addCostOfUsageScope(AgentAIUsageScope::AI_AGENT_CONSULT_ADVISOR, 0.12);
        $agentEvalRunCosts->addCostOfUsageScope(AgentAIUsageScope::AI_CONVERSATION_SEND_MESSAGE, 0.30);

        self::assertEqualsWithDelta(0.42, $agentEvalRunCosts->getTotalCostUsd(), 0.000001);
        self::assertStringContainsString('+ advisor $0.1200', $agentEvalRunCosts->buildTotalCostLine());
        self::assertEqualsWithDelta(0.12, AgentEvalRunCosts::fromArray($agentEvalRunCosts->toArray())->advisorCostUsd, 0.000001);
        self::assertArrayNotHasKey('advisorCostUsd', AgentEvalRunCosts::newInstance()->toArray(), 'a run without the advisor keeps its stored shape');
    }

    public function testTheConsultationsBookedOnTheToolCallsMoveFromTheAgentsPartToTheAdvisors(): void
    {
        $agentEvalRunCosts = AgentEvalRunCosts::newInstance();
        $agentEvalRunCosts->agentCostUsd = 1.0;
        $toolCallBookedCosts = new AIUsageBookedCosts();
        $toolCallBookedCosts->addBookedCost(AgentAIUsageScope::AI_AGENT_CONSULT_ADVISOR, 0.3);
        $toolCallBookedCosts->addBookedCost('AI.IMAGE.GENERATE', 0.04);
        $toolCallBookedCosts->addBookedCost(AgentAIUsageScope::AI_AGENT_CONSULT_ADVISOR, 0.2);

        $agentEvalRunCosts->moveToolCallCostsOfOwnPartsOutOfAgentCost($toolCallBookedCosts);

        self::assertEqualsWithDelta(0.5, $agentEvalRunCosts->advisorCostUsd, 1e-9);
        self::assertEqualsWithDelta(0.5, $agentEvalRunCosts->agentCostUsd, 1e-9, 'the pictures stay the agent\'s tool costs');
        self::assertEqualsWithDelta(1.0, $agentEvalRunCosts->getTotalCostUsd(), 1e-9, 'counted once');
    }

    public function testTheConsultationsOfTheTurnAreCounted(): void
    {
        $agentAdvisorConsultationsService = new AgentAdvisorConsultationsServiceDouble();

        self::assertSame(2, $agentAdvisorConsultationsService->countConsultationsOfCurrentTurn($this->conversationWithConsultations(2)));
        self::assertSame(0, $agentAdvisorConsultationsService->countConsultationsOfCurrentTurn(null));
        self::assertSame(1, $agentAdvisorConsultationsService->countConsultationsOfCurrentTurn($this->conversationWithConsultations(1, 3)), 'refused or failed consultations do not count');
        $agentAdvisorConsultationsService->refuseConsultationOutsideLimits($this->conversationWithConsultations(2, 4), 'Check', 1);
    }

    public function testTheAdvisorIsOfferedOnlyToAWeakerModel(): void
    {
        $agentAdvisorConsultationsService = new AgentAdvisorConsultationsServiceDouble();

        self::assertTrue($agentAdvisorConsultationsService->isAdvisorOfferedToModel('TEST.FAST'));
        self::assertTrue($agentAdvisorConsultationsService->isAdvisorOfferedToModel('TEST.BALANCED'));
        self::assertTrue($agentAdvisorConsultationsService->isAdvisorOfferedToModel('Some.Unmapped'), 'a model of no tier is offered it');
        self::assertFalse($agentAdvisorConsultationsService->isAdvisorOfferedToModel('TEST.STRONG'), 'never its own model');
        self::assertFalse($agentAdvisorConsultationsService->isAdvisorOfferedToModel('test.strong'));
        $agentAdvisorConsultationsService->advisorModelName = 'TEST.BALANCED';
        self::assertFalse($agentAdvisorConsultationsService->isAdvisorOfferedToModel('TEST.STRONG'), 'never to a stronger tier');
        $agentAdvisorConsultationsService->advisorModelName = 'Outside.Model';
        self::assertTrue($agentAdvisorConsultationsService->isAdvisorOfferedToModel('TEST.BALANCED'));
        self::assertFalse($agentAdvisorConsultationsService->isAdvisorOfferedToModel('TEST.STRONG'), 'an advisor of no tier is not offered to the highest tier');
        $agentAdvisorConsultationsService->advisorModelName = null;
        self::assertFalse($agentAdvisorConsultationsService->isAdvisorOfferedToModel('TEST.FAST'));

        $agentAdvisorConsultationsService->advisorModelName = 'TEST.STRONG';
        $agentAdvisorConsultationsService->conversationModelName = 'TEST.STRONG';
        $this->assertRefused($agentAdvisorConsultationsService, $this->conversationWithConsultations(0), 'Check', 1, 'advisor\'s model or a stronger one');
    }

    protected function assertRefused(AgentAdvisorConsultationsService $agentAdvisorConsultationsService, ?AIConversation $conversation, string $brief, int $pictureCount, string $expectedText): void
    {
        try {
            $agentAdvisorConsultationsService->refuseConsultationOutsideLimits($conversation, $brief, $pictureCount);
            self::fail('expected a refusal: ' . $expectedText);
        } catch (BadRequestException $refusal) {
            self::assertStringContainsString($expectedText, $refusal->getMessage());
            self::assertStringContainsString('Nothing was asked', $refusal->getMessage());
        }
    }

    protected function consultationOnModel(): ArgusAgentAdvisorConsultationWireDouble
    {
        $aIModel = new AIModel();
        $aIModel->name = 'TEST.STRONG';
        $aIModel->vendor = AIModel::VENDOR_ANTHROPIC;
        $aIModel->externalId = 'example/strong-1';
        $aIModel->openRouterExternalId = 'example/strong-1';
        $aIModel->isReasoningModel = false;
        $aILanguageModelSetting = new AILanguageModelSetting();
        $aILanguageModelSetting->maxOutputTokens = 4096;
        $aIModel->settings = $aILanguageModelSetting;
        $argusAgentAdvisorConsultation = new ArgusAgentAdvisorConsultationWireDouble();
        $argusAgentAdvisorConsultation->useModel($aIModel);
        return $argusAgentAdvisorConsultation;
    }

    protected function chatCompletion(string $answerText): object
    {
        return (object)[
            'model' => 'example/strong-1',
            'choices' => [(object)['message' => (object)['role' => 'assistant', 'content' => $answerText], 'finish_reason' => 'stop']],
            'usage' => (object)['prompt_tokens' => 1200, 'completion_tokens' => 900],
        ];
    }

    protected function apiOperation(int $httpStatusCode): ArgusApiOperation
    {
        /** @var ArgusApiOperation $apiOperation */
        $apiOperation = (new ReflectionClass(ArgusApiOperation::class))->newInstanceWithoutConstructor();
        $apiOperation->responseStatusCode = $httpStatusCode;
        return $apiOperation;
    }

    /** @param int $refusedConsultations calls refused or failed before the answered ones */
    protected function conversationWithConsultations(int $consultations, int $refusedConsultations = 0): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->messages = new AIConversationMessages();
        $ownerMessage = new AIConversationMessage();
        $ownerMessage->messageType = AIConversationMessage::MESSAGE_TEXT;
        $ownerMessage->role = AIConversationMessage::ROLE_USER;
        $ownerMessage->message = 'Make the cards';
        $conversation->messages->add($ownerMessage);
        for ($consultation = 0; $consultation < $consultations + $refusedConsultations; $consultation++) {
            $toolCallMessage = new AIConversationMessage();
            $toolCallMessage->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
            $toolCallMessage->role = AIConversationMessage::ROLE_ASSISTANT;
            $toolCall = new ToolCall();
            $toolCall->name = AgentAdvisorConsultationsService::TOOL_NAME;
            $toolCall->result = $consultation < $refusedConsultations
                ? 'None of the pictures could be read, nothing was asked: drive/work/chk-1.png NOT shown: no such file.'
                : sprintf(AgentAdvisorMCPPackage::ANSWER_HEAD_LINE, 'TEST.STRONG') . "\nAll cards are complete.";
            $toolCallMessage->toolCall = $toolCall;
            $conversation->messages->add($toolCallMessage);
        }
        return $conversation;
    }
}
