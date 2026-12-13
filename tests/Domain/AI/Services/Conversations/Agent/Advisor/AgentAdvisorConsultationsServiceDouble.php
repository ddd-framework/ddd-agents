<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTierSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdvisorConsultationsService;

/** The advisor's service on a fixed model name and the default limits, without container. */
class AgentAdvisorConsultationsServiceDouble extends AgentAdvisorConsultationsService
{
    public ?string $advisorModelName = 'TEST.STRONG';

    public function findAdvisorModelName(): ?string
    {
        return $this->advisorModelName;
    }

    /** The model the conversation runs on */
    public ?string $conversationModelName = 'TEST.FAST';

    protected static function readSettingValue(string $settingPath): mixed
    {
        return null;
    }

    protected function findDelegationModelTierSettings(): ?AgentDelegationModelTierSettings
    {
        return AgentDelegationModelTierSettings::fromSettingValues(['FAST' => 'TEST.FAST', 'BALANCED' => 'TEST.BALANCED', 'STRONG' => 'TEST.STRONG'], null, null);
    }

    protected function findModelNameOfConversation(AIConversation $conversation): ?string
    {
        return $this->conversationModelName;
    }
}
