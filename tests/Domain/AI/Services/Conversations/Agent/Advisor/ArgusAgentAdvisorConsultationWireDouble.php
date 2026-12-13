<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Prompts\AIPrompt;
use DDD\Domain\AI\Repo\Argus\Conversations\Agent\ArgusAgentAdvisorConsultation;

/** The advisor's call without gates, prompt registry and credentials: the payload it would send, read in a test. */
class ArgusAgentAdvisorConsultationWireDouble extends ArgusAgentAdvisorConsultation
{
    protected function runModelCallGates(): ?AIModel
    {
        return $this->getAIModel();
    }

    public function getAIPrompt(): ?AIPrompt
    {
        $aIPrompt = new AIPrompt();
        $aIPrompt->name = 'AI.Agent.AdvisorConsultation';
        $aIPrompt->promptText = 'You are the advisor of an AI agent.';
        return $aIPrompt;
    }

    protected function applyEgressAuthentication(array $payload): array
    {
        return $payload;
    }

    /** @return array<string, mixed> the request body of the call */
    public function buildRequestBodyForTest(): array
    {
        return $this->getLoadPayloadInternal()['body'];
    }
}
