<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations;

use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\ModelCalls\ModelCallProvider;
use DDD\Domain\AI\Entities\ModelCalls\ModelCallSettings;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIConversationCompaction;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIConversationSummary;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusSearchRerank;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusUserMessageLanguageDetection;
use DDD\Domain\AI\Repo\Argus\Conversations\Memories\ArgusAgentMemoryExtraction;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentWireConfiguration;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Agent turns and the agent's other model calls of a model a configured alternative to OpenRouter serves
 * (`AI.modelCalls.providers`, catalog `modelCallProvider`): Chat Completions to the provider, none of OpenRouter's
 * fields, the reasoning effort in the provider's format.
 */
class ModelCallProviderEgressTest extends IntegrationTestCase
{
    protected const string PROVIDER_CHAT_COMPLETIONS_ENDPOINT = 'POST:https://llm.example.com/v1/chat/completions';

    protected const string PROVIDER_API_KEY_ENV_NAME = 'AI_MODEL_CALLS_EXAMPLE_PROVIDER_API_KEY';

    protected function setUp(): void
    {
        parent::setUp();
        $_ENV[self::PROVIDER_API_KEY_ENV_NAME] = 'example-provider-key';
        $this->configureProvider(ModelCallProvider::REASONING_FORMAT_REASONING_OBJECT);
    }

    protected function tearDown(): void
    {
        unset($_ENV[self::PROVIDER_API_KEY_ENV_NAME]);
        Config::resetSettingOverridesForTest();
        ModelCallSettings::forgetSettingsOfThisProcess();
        parent::tearDown();
    }

    protected function configureProvider(string $reasoningFormat): void
    {
        Config::overrideSettingForTest(ModelCallSettings::CONFIG_PATH, ['providers' => ['example' => [
            'baseUrl' => 'https://llm.example.com/v1',
            'apiKeyEnvName' => self::PROVIDER_API_KEY_ENV_NAME,
            'reasoningFormat' => $reasoningFormat,
        ]]]);
        ModelCallSettings::forgetSettingsOfThisProcess();
    }

    protected function createModelOfTheProvider(string $aiModelName = AIModel::MODEL_ANTHROPIC_CLAUDE_OPUS_5_5, ?string $modelCallProvider = 'example'): AIModel
    {
        /** @var AIModelsService $aiModelsService */
        $aiModelsService = DDDService::instance()->getService(AIModelsService::class);
        $aiModel = clone $aiModelsService->getAIModelByName($aiModelName);
        $aiModel->modelCallProvider = $modelCallProvider;
        $aiModel->modelCallProviderModelId = $modelCallProvider !== null ? 'example/model-1' : null;
        return $aiModel;
    }

    protected function buildEgress(AIModel $aiModel): ArgusAIAgentConversation
    {
        $egress = new ArgusAIAgentConversation();
        (new ReflectionProperty($egress, 'aiModel'))->setValue($egress, $aiModel);
        (new ReflectionProperty($egress, 'userContent'))->setValue($egress, [
            ['role' => 'system', 'content' => 'You are the agent.'],
            ['role' => 'user', 'content' => 'Where do both orders go?'],
        ]);
        return $egress;
    }

    protected function applyTheResolvedWireConfiguration(ArgusAIAgentConversation $egress, AIModel $aiModel): AgentWireConfiguration
    {
        $agentWireConfiguration = AgentWireConfiguration::resolveFor($aiModel, null, null, $egress->targetsDirectOpenRouterEgress());
        $egress->applyAgentWireConfiguration($agentWireConfiguration);
        return $agentWireConfiguration;
    }

    public function testAModelOfAProviderSpeaksChatCompletionsWithoutCarriedReasoning(): void
    {
        $aiModel = $this->createModelOfTheProvider();
        $egress = $this->buildEgress($aiModel);

        $agentWireConfiguration = $this->applyTheResolvedWireConfiguration($egress, $aiModel);

        self::assertSame(AIModel::AGENT_WIRE_API_MESSAGES, $aiModel->getAgentWireApi(), 'the catalog names the Messages API for the model');
        self::assertFalse($egress->targetsDirectOpenRouterEgress());
        self::assertSame(AIModel::AGENT_WIRE_API_CHAT_COMPLETIONS, $agentWireConfiguration->wireApi);
        self::assertNull($agentWireConfiguration->rejectionReason);
        self::assertSame(RunSettings::PREVIOUS_REASONING_CARRY_OVER_OFF, $agentWireConfiguration->previousReasoningCarryOver);
    }

    public function testTheSameModelWithoutAProviderKeepsItsWireApi(): void
    {
        $aiModel = $this->createModelOfTheProvider(modelCallProvider: null);
        $egress = $this->buildEgress($aiModel);

        self::assertTrue($egress->targetsDirectOpenRouterEgress());
        self::assertSame(AIModel::AGENT_WIRE_API_MESSAGES, $this->applyTheResolvedWireConfiguration($egress, $aiModel)->wireApi);
    }

    public function testTheAgentTurnGoesToTheProviderWithoutOpenRoutersFields(): void
    {
        $aiModel = $this->createModelOfTheProvider();
        $egress = $this->buildEgress($aiModel);
        $this->applyTheResolvedWireConfiguration($egress, $aiModel);
        $egress->toolSchemas = [['type' => 'function', 'function' => ['name' => 'lookUpOrders', 'parameters' => ['type' => 'object', 'properties' => new \stdClass()]]]];

        (new ReflectionMethod($egress, 'prepareLoadEndpointInternal'))->invoke($egress);
        $loadPayload = (new ReflectionMethod($egress, 'getLoadPayloadInternal'))->invoke($egress);
        $encodedBody = (string)json_encode($loadPayload['body']);

        self::assertSame(self::PROVIDER_CHAT_COMPLETIONS_ENDPOINT, $egress->getArgusSettings()->getLoadEndpoint());
        self::assertSame('Bearer example-provider-key', $loadPayload['headers']['Authorization']);
        self::assertSame('example/model-1', $loadPayload['body']['model']);
        self::assertArrayHasKey('messages', $loadPayload['body']);
        self::assertSame('lookUpOrders', $loadPayload['body']['tools'][0]['function']['name']);
        self::assertArrayNotHasKey('provider', $loadPayload['body']);
        self::assertStringNotContainsString('cache_control', $encodedBody);
        self::assertStringNotContainsString('reasoning_details', $encodedBody);
        self::assertStringNotContainsString('"context"', $encodedBody, 'no OpenRouter reasoning context');
    }

    public function testTheReasoningEffortOfAnAgentTurnTakesTheFormatOfTheProvider(): void
    {
        $sentReasoningByFormat = [];
        foreach (ModelCallProvider::REASONING_FORMATS as $reasoningFormat) {
            $this->configureProvider($reasoningFormat);
            $aiModel = $this->createModelOfTheProvider();
            $aiModel->isReasoningModel = true;
            $egress = $this->buildEgress($aiModel);
            $this->applyTheResolvedWireConfiguration($egress, $aiModel);
            $egress->reasoningEffortOverride = 'low';
            (new ReflectionMethod($egress, 'prepareLoadEndpointInternal'))->invoke($egress);
            $body = (new ReflectionMethod($egress, 'getLoadPayloadInternal'))->invoke($egress)['body'];
            $sentReasoningByFormat[$reasoningFormat] = [$body['reasoning'] ?? null, $body['reasoning_effort'] ?? null];
        }

        self::assertSame('low', $sentReasoningByFormat[ModelCallProvider::REASONING_FORMAT_REASONING_OBJECT][0]['effort'] ?? null);
        self::assertNull($sentReasoningByFormat[ModelCallProvider::REASONING_FORMAT_REASONING_OBJECT][1]);
        self::assertSame([null, 'low'], $sentReasoningByFormat[ModelCallProvider::REASONING_FORMAT_REASONING_EFFORT]);
        self::assertSame([null, null], $sentReasoningByFormat[ModelCallProvider::REASONING_FORMAT_NONE]);
    }

    public function testTheOtherModelCallsOfTheAgentGoToTheProviderToo(): void
    {
        foreach ([
            ArgusAIConversationCompaction::class,
            ArgusAIConversationSummary::class,
            ArgusAgentMemoryExtraction::class,
            ArgusUserMessageLanguageDetection::class,
            ArgusSearchRerank::class,
        ] as $argusClassName) {
            $argusModelCall = new $argusClassName();
            (new ReflectionProperty($argusModelCall, 'aiModel'))->setValue($argusModelCall, $this->createModelOfTheProvider(AIModel::MODEL_OPENAI_GPT5_4_MINI));

            (new ReflectionMethod($argusModelCall, 'prepareLoadEndpointInternal'))->invoke($argusModelCall);

            self::assertSame(self::PROVIDER_CHAT_COMPLETIONS_ENDPOINT, $argusModelCall->getArgusSettings()->getLoadEndpoint(), $argusClassName);
        }
    }

    public function testAModelNamingAnUnknownProviderFailsWhenTheWireIsResolved(): void
    {
        $egress = $this->buildEgress($this->createModelOfTheProvider(modelCallProvider: 'unknown-provider'));

        $this->expectException(InternalErrorException::class);
        $this->expectExceptionMessage('unknown-provider');

        $egress->targetsDirectOpenRouterEgress();
    }
}
