<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\ModelTiers;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTierSettings;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Models\Settings\AILanguageModelSetting;
use DDD\Domain\AI\Services\Conversations\Agent\AgentDelegationModelTiersService;
use DDD\Domain\Common\Entities\Money\MoneyAmount;

/**
 * The tiers service on a fixed catalog and fixed settings, without container: the catalog holds a strong, a balanced, a
 * fast and a blind model (prices per million tokens in/out like a real catalog), a model offered to no agent, and the
 * skills listed in {@see $skillNamesNeedingVision} need pictures.
 */
class AgentDelegationModelTiersServiceDouble extends AgentDelegationModelTiersService
{
    public AgentDelegationModelTierSettings $agentDelegationModelTierSettings;

    /** @var string[] */
    public array $skillNamesNeedingVision = ['Image.Analysis'];

    /** @var float[] tokens per second by model name */
    public array $tokensPerSecondByModelName = ['TEST.STRONG' => 40.0, 'TEST.FAST' => 120.0];

    public function __construct()
    {
        $this->agentDelegationModelTierSettings = AgentDelegationModelTierSettings::fromSettingValues(
            ['FAST' => 'TEST.FAST', 'BALANCED' => 'TEST.BALANCED', 'STRONG' => 'TEST.STRONG'],
            null,
            null
        );
    }

    /** The picture prices line the facts carry; null = no priced picture model */
    public ?string $picturePricesFactLine = null;

    /** Whether the advisor has a model here */
    public bool $advisorAvailable = true;

    protected function isAdvisorAvailable(): bool
    {
        return $this->advisorAvailable;
    }

    /** The advisor runs on the STRONG tier's model here */
    protected function isAdvisorOfferedToModel(?string $ownModelName): bool
    {
        return $this->advisorAvailable && $ownModelName !== 'TEST.STRONG';
    }

    protected function findPicturePricesFactLine(): ?string
    {
        return $this->picturePricesFactLine;
    }

    public function getModelTierSettings(): AgentDelegationModelTierSettings
    {
        return $this->agentDelegationModelTierSettings;
    }

    protected function findAIModelByName(string $aiModelName): ?AIModel
    {
        return match ($aiModelName) {
            'TEST.STRONG' => $this->buildModel($aiModelName, 4.0, 20.0, true, true),
            'TEST.BALANCED' => $this->buildModel($aiModelName, 2.0, 10.0, true, true),
            'TEST.FAST' => $this->buildModel($aiModelName, 0.1, 0.5, true, true),
            'TEST.BLIND' => $this->buildModel($aiModelName, 0.1, 0.5, false, true),
            'TEST.NOT_FOR_AGENTS' => $this->buildModel($aiModelName, 0.1, 0.5, true, false),
            default => null,
        };
    }

    protected function findTokensPerSecondOfModel(AIModel $aiModel): ?float
    {
        return $this->tokensPerSecondByModelName[$aiModel->name] ?? null;
    }

    protected function findSkillNamesNeedingVision(array $skillNames): array
    {
        return array_values(array_intersect($skillNames, $this->skillNamesNeedingVision));
    }

    protected function findDefaultAgentModelName(): ?string
    {
        return 'TEST.STRONG';
    }

    protected function buildModel(string $aiModelName, float $inputPrice, float $outputPrice, bool $hasVision, bool $agentEligible): AIModel
    {
        $aiModel = new AIModel();
        $aiModel->name = $aiModelName;
        $aiModel->hasVisionCapabilities = $hasVision;
        $aiModel->agentEligible = $agentEligible;
        $aiLanguageModelSetting = new AILanguageModelSetting();
        $aiLanguageModelSetting->costsPer1000KInputTokens = new MoneyAmount($inputPrice, 'USD');
        $aiLanguageModelSetting->costsPer1000KOutputTokens = new MoneyAmount($outputPrice, 'USD');
        $aiModel->settings = $aiLanguageModelSetting;
        return $aiModel;
    }
}
