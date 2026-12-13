<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\AI\Entities\Conversations\Agent\Advisor\AgentAdvisorConsultation;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTierSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Conversations\Agent\AgentAdvisorConsultationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentOptimisationGoalsService;
use LogicException;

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

    /** The goals service of the test; null = the container's (none in a unit test: no goal limits) */
    public ?AgentOptimisationGoalsService $optimisationGoalsService = null;

    protected function findOptimisationGoalsService(): AgentOptimisationGoalsService
    {
        return $this->optimisationGoalsService ?? parent::findOptimisationGoalsService();
    }

    /** The calls that reached the advisor's model */
    public int $consultAdvisorCalls = 0;

    public function consultAdvisor(?AIConversation $conversation, string $brief, array $pictures): AgentAdvisorConsultation
    {
        $this->consultAdvisorCalls++;
        throw new LogicException('the advisor must not be called here');
    }
}
