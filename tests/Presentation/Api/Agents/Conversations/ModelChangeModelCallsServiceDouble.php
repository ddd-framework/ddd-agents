<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\Domain\AI\Entities\Models\CustomerSelection\AgentCustomerSelectableModel;
use DDD\Domain\AI\Entities\Models\CustomerSelection\AgentCustomerSelectableModels;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationModelCallsService;

/** A picker list of fixed model names. */
class ModelChangeModelCallsServiceDouble extends AIConversationModelCallsService
{
    /** @var string[] The model names of the picker list */
    public array $selectableModelNames = [];

    public function __construct()
    {
    }

    public function getCustomerSelectableAgentModels(): AgentCustomerSelectableModels
    {
        $agentCustomerSelectableModels = new AgentCustomerSelectableModels();
        foreach ($this->selectableModelNames as $selectableModelName) {
            $agentCustomerSelectableModel = new AgentCustomerSelectableModel();
            $agentCustomerSelectableModel->name = $selectableModelName;
            $agentCustomerSelectableModel->displayName = $selectableModelName;
            $agentCustomerSelectableModel->description = '';
            $agentCustomerSelectableModel->strengthLevel = 3;
            $agentCustomerSelectableModel->speedLevel = 3;
            $agentCustomerSelectableModel->creditsMultiplier = 1.0;
            $agentCustomerSelectableModels->add($agentCustomerSelectableModel);
        }
        return $agentCustomerSelectableModels;
    }
}
