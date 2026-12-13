<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Repo\Argus\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\Advisor\AgentAdvisorConsultation;
use DDD\Domain\AI\Entities\Conversations\Agent\Prompts\AgentAIPromptNames;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Prompts\AIPrompt;
use DDD\Domain\AI\Repo\Argus\Attributes\ArgusLanguageModel;
use DDD\Domain\AI\Repo\Argus\Traits\ArgusAILanguageModelTrait;
use DDD\Domain\Base\Repo\Argus\Attributes\ArgusLoad;
use DDD\Domain\Base\Repo\Argus\Traits\ArgusTrait;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusApiOperation;
use DDD\Domain\Base\Repo\Argus\Utils\ArgusCache;

/**
 * The advisor's ONE call: the system text {@see AgentAIPromptNames::APP_AI_AGENT_ADVISOR_CONSULTATION}, one user message
 * of the brief and the pictures (content parts, data URLs), no tools, no JSON format, no cache. The model is set by the
 * service before the load (`aiModel`); the attribute's default only stands when nothing set one. The cost is recorded
 * by the language-model trait under {@see AgentAIUsageScope::AI_AGENT_CONSULT_ADVISOR} and billed to the payer the
 * service sets; inside a tool call it lands on the call's execution costs and so in the turn's cost.
 */
#[ArgusLoad(
    loadEndpoint: 'POST:https://openrouter.ai/api/v1/chat/completions',
    cacheLevel: ArgusCache::CACHELEVEL_NONE,
    cacheTtl: ArgusCache::CACHELEVEL_NONE,
    timeout: self::CONSULTATION_TIMEOUT_SECONDS,
)]
#[ArgusLanguageModel(
    defaultAIModelName: AIModel::MODEL_OPENAI_GPT6_LUNA,
    defaultAIPromptName: AgentAIPromptNames::APP_AI_AGENT_ADVISOR_CONSULTATION,
    temperature: 0.2,
    aiUsageScope: AgentAIUsageScope::AI_AGENT_CONSULT_ADVISOR,
    enforceBudget: true,
)]
class ArgusAgentAdvisorConsultation extends AgentAdvisorConsultation
{
    use ArgusTrait, ArgusAILanguageModelTrait {
        ArgusAILanguageModelTrait::handleLoadResponseInternal as handleLanguageModelLoadResponse;
    }

    /** A strong model reading pages may think for a while; past this bound the consultation counts as failed. */
    public const float CONSULTATION_TIMEOUT_SECONDS = 150;

    /** The model that answers, set by the service before the load. */
    public function useModel(AIModel $aiModel): static
    {
        $this->aiModel = $aiModel;
        return $this;
    }

    public function getAIPromptWithParametersApplied(): AIPrompt
    {
        return $this->getAIPrompt();
    }

    /**
     * The brief as text, then each picture as an `image_url` part; a consultation without pictures sends the brief as
     * plain text.
     *
     * @return string|array<int, array<string, mixed>>
     */
    public function getUserContent(): string|array
    {
        $briefText = 'BRIEF FROM THE AGENT:' . "\n" . trim($this->brief);
        if ($this->pictureDataUrls === []) {
            return $briefText;
        }
        $contentParts = [['type' => 'text', 'text' => $briefText . "\n\n" . count($this->pictureDataUrls) . ' picture(s) follow, numbered in this order.']];
        foreach ($this->pictureDataUrls as $pictureDataUrl) {
            $contentParts[] = ['type' => 'image_url', 'image_url' => ['url' => $pictureDataUrl]];
        }
        return $contentParts;
    }

    protected function applyLoadResult(string $resultText): void
    {
        $this->answerText = trim($resultText) !== '' ? trim($resultText) : null;
    }

    /** The trait's handling, then: no answer (timeout, transport failure, empty text) records the reason. */
    public function handleLoadResponseInternal(
        mixed &$callResponseData = null,
        ?ArgusApiOperation &$apiOperation = null
    ): void {
        $this->handleLanguageModelLoadResponse($callResponseData, $apiOperation);
        if ($this->hasAnswer()) {
            return;
        }
        $rejectionReason = $apiOperation !== null ? trim((string)($apiOperation->rejectionReason ?? '')) : '';
        $this->failureReason = 'the advisor did not answer' . ($rejectionReason !== '' ? ': ' . mb_substr($rejectionReason, 0, 160) : '');
    }
}
