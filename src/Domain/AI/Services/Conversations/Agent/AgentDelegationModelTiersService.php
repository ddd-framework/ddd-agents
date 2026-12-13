<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelChoice;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTier;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTierSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Models\Settings\AILanguageModelSetting;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Entities\Skills\AISkillOfferRestrictions;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Domain\AI\Services\Skills\AISkillsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use Throwable;

/**
 * The model tiers of delegation: which model a sub-agent runs on when its request names a `tier` (or the host sets a
 * default tier), and the facts a model that can delegate reads about the tiers (its own tier, the price and speed of
 * each tier against its own model, the start cost of a sub-agent).
 *
 * The rules of {@see chooseModelOfSubAgent()}: the model names a tier, never a model; an unknown or unmapped tier, a
 * tier whose model the catalog does not offer to agents, a tier above the parent's and a blind model for a task whose
 * skills need pictures all leave the child on the parent's model, with a note for the requester. A tool that pins its
 * children's model (`delegationModelName`) wins over every tier.
 */
class AgentDelegationModelTiersService extends Service
{
    /** Input tokens per output token of a typical agent step, the weight of the blended price of {@see findBlendedPricePerMillionTokens()}. */
    public const int INPUT_TOKENS_PER_OUTPUT_TOKEN = 10;

    /** A price or speed within this factor of the own model's counts as the same. */
    public const float SAME_FACTOR_TOLERANCE = 1.25;

    /** The fact of a model below the highest tier while the advisor is offered: when unsure of produced work, a stronger model can look at it. */
    public const string ADVISOR_WHEN_UNSURE_FACT = 'When you are unsure whether a produced document or picture set is right, pass its rendered pages or '
        . 'pictures to `consultAdvisor` (skill Agent.Advisor, a stronger model); fix every finding, never explain it away. '
        . 'No routine check: a result you can judge in one look needs none. A document whose order asked for pictures is '
        . 'not done without generated ones (`generateImageSet`).';

    /** @var string[] the picture qualities whose price the facts name, cheapest first */
    public const array PRICED_PICTURE_QUALITIES = ['low', 'medium', 'high'];

    /** The host's tier settings ({@see AgentDelegationModelTierSettings::current()}). */
    public function getModelTierSettings(): AgentDelegationModelTierSettings
    {
        return AgentDelegationModelTierSettings::current();
    }

    /**
     * The model a sub-agent runs on: the requested tier (null = the host's default tier) mapped to its model, unless a
     * rule of this class keeps it on the parent's model.
     *
     * @param string|null $requestedTier the tier the request named, as written
     * @param string|null $parentModelName the model the parent runs on this step; null when unknown
     * @param string[] $requestedSkillNames the skills the child preloads (the vision check)
     */
    public function chooseModelOfSubAgent(?string $requestedTier, ?string $parentModelName, array $requestedSkillNames): AgentDelegationModelChoice
    {
        $agentDelegationModelTierSettings = $this->getModelTierSettings();
        $parentTier = $agentDelegationModelTierSettings->findTierOfModelName($parentModelName);
        $tier = AgentDelegationModelTier::normalizeTierName($requestedTier) ?? $agentDelegationModelTierSettings->defaultTier;
        if ($tier === null) {
            return AgentDelegationModelChoice::onParentModel(null, $parentModelName, $parentTier, null);
        }
        if (!AgentDelegationModelTier::isKnownTier($tier)) {
            return AgentDelegationModelChoice::onParentModel($tier, $parentModelName, $parentTier, 'Tier ' . $tier . ' does not exist (tiers: '
                . implode(', ', AgentDelegationModelTier::TIERS_FROM_LOWEST) . '); the sub-agent runs on your model.');
        }
        $tierModelName = $agentDelegationModelTierSettings->findModelNameOfTier($tier);
        if ($tierModelName === null) {
            return AgentDelegationModelChoice::onParentModel($tier, $parentModelName, $parentTier, 'Tier ' . $tier . ' is not mapped here; the sub-agent runs on your model.');
        }
        if ($tierModelName === $parentModelName) {
            return AgentDelegationModelChoice::onParentModel($tier, $parentModelName, $parentTier ?? $tier, null);
        }
        $tierModel = $this->findAIModelByName($tierModelName);
        if ($tierModel === null || !$tierModel->agentEligible) {
            return AgentDelegationModelChoice::onParentModel($tier, $parentModelName, $parentTier, 'The model of tier ' . $tier
                . ' is not available to agents here; the sub-agent runs on your model.');
        }
        if ($this->isTierAboveParent($tier, $tierModel, $parentTier, $parentModelName)) {
            return AgentDelegationModelChoice::onParentModel($tier, $parentModelName, $parentTier, 'Tier ' . $tier . ' is above '
                . ($parentTier !== null ? 'your tier (' . $parentTier . ')' : 'your model') . '; a sub-agent never runs above you, it runs on your model.');
        }
        if ($tierModel->hasVisionCapabilities === false) {
            $skillNamesNeedingVision = $this->findSkillNamesNeedingVision($requestedSkillNames);
            if ($skillNamesNeedingVision !== []) {
                return AgentDelegationModelChoice::onParentModel($tier, $parentModelName, $parentTier, 'The model of tier ' . $tier
                    . ' cannot see pictures, which ' . implode(', ', $skillNamesNeedingVision) . ' needs; the sub-agent runs on your model.');
            }
        }
        return AgentDelegationModelChoice::onTierModel($tier, $tierModelName);
    }

    /**
     * The problems of the host's tier configuration (`AI.delegation.modelTiers` and `AI.delegation.defaultTier` as
     * written), one sentence each: an unknown tier, a blank model name, a model the catalog does not know or offers to
     * no agent, a lower tier priced above a higher one, a default tier that does not exist or is not mapped. Empty = fine
     * (also without tiers).
     *
     * @return string[]
     */
    public function findModelTierConfigurationProblems(mixed $modelTiersValue, mixed $defaultTierValue): array
    {
        $problems = [];
        if ($modelTiersValue !== null && !is_array($modelTiersValue)) {
            $problems[] = AgentDelegationModelTierSettings::SETTING_MODEL_TIERS . ' is no map of tier => model name; no tier is mapped.';
            $modelTiersValue = [];
        }
        foreach ((array)$modelTiersValue as $tierName => $modelName) {
            $normalizedTierName = AgentDelegationModelTier::normalizeTierName($tierName);
            if (!AgentDelegationModelTier::isKnownTier($normalizedTierName)) {
                $problems[] = 'Tier ' . var_export($tierName, true) . ' of ' . AgentDelegationModelTierSettings::SETTING_MODEL_TIERS . ' does not exist (tiers: '
                    . implode(', ', AgentDelegationModelTier::TIERS_FROM_LOWEST) . '); the entry is ignored.';
                continue;
            }
            if (!is_string($modelName) || trim($modelName) === '') {
                $problems[] = 'Tier ' . $normalizedTierName . ' names no model; it is unmapped.';
                continue;
            }
            $tierModel = $this->findAIModelByName(trim($modelName));
            if ($tierModel === null) {
                $problems[] = 'Tier ' . $normalizedTierName . ' names ' . trim($modelName) . ', which the model catalog does not know; its sub-agents run on their parent\'s model.';
            } elseif (!$tierModel->agentEligible) {
                $problems[] = 'Tier ' . $normalizedTierName . ' names ' . trim($modelName) . ', which the catalog offers to no agent; its sub-agents run on their parent\'s model.';
            }
        }
        $agentDelegationModelTierSettings = AgentDelegationModelTierSettings::fromSettingValues($modelTiersValue, $defaultTierValue, null);
        $lowerTierName = null;
        $lowerTierPrice = null;
        foreach ($agentDelegationModelTierSettings->modelNamesByTier as $tierName => $tierModelName) {
            $tierModel = $this->findAIModelByName($tierModelName);
            $tierPrice = $tierModel !== null ? $this->findBlendedPricePerMillionTokens($tierModel) : null;
            if ($tierPrice !== null && $lowerTierPrice !== null && $tierPrice < $lowerTierPrice) {
                $problems[] = 'Tier ' . $lowerTierName . ' costs more per token than tier ' . $tierName . ': a model asking for the cheaper tier gets the dearer model.';
            }
            if ($tierPrice !== null) {
                [$lowerTierName, $lowerTierPrice] = [$tierName, $tierPrice];
            }
        }
        $defaultTier = AgentDelegationModelTier::normalizeTierName($defaultTierValue);
        if ($defaultTier !== null && !AgentDelegationModelTier::isKnownTier($defaultTier)) {
            $problems[] = AgentDelegationModelTierSettings::SETTING_DEFAULT_TIER . ' names ' . $defaultTier . ', which does not exist; sub-agents run on their parent\'s model.';
        } elseif ($defaultTier !== null && $agentDelegationModelTierSettings->findModelNameOfTier($defaultTier) === null) {
            $problems[] = AgentDelegationModelTierSettings::SETTING_DEFAULT_TIER . ' names ' . $defaultTier . ', which is not mapped; sub-agents run on their parent\'s model.';
        }
        return $problems;
    }

    /**
     * Whether the tier's model would run above the parent: by rank when the parent's model is mapped to a tier, else
     * by the blended catalog price (a price that cannot be compared counts as above — never above the parent).
     */
    public function isTierAboveParent(string $tier, AIModel $tierModel, ?string $parentTier, ?string $parentModelName): bool
    {
        if ($parentTier !== null) {
            return (int)AgentDelegationModelTier::findRankOfTier($tier) > (int)AgentDelegationModelTier::findRankOfTier($parentTier);
        }
        $parentModel = $parentModelName !== null && $parentModelName !== '' ? $this->findAIModelByName($parentModelName) : null;
        $parentPrice = $parentModel !== null ? $this->findBlendedPricePerMillionTokens($parentModel) : null;
        $tierPrice = $this->findBlendedPricePerMillionTokens($tierModel);
        if ($parentPrice === null || $tierPrice === null) {
            return true;
        }
        return $tierPrice > $parentPrice;
    }

    /**
     * The facts a model that can delegate reads about the tiers (in `delegate`'s description): its own tier, each
     * mapped tier's price and speed against its own model, the default, the cap and the start cost of a sub-agent.
     * Null without a mapped tier. Stable for a model and a configuration (part of the cached prefix).
     */
    public function buildModelTierFactsText(?string $ownModelName): ?string
    {
        $agentDelegationModelTierSettings = $this->getModelTierSettings();
        if (!$agentDelegationModelTierSettings->hasMappedTiers()) {
            return null;
        }
        $ownTier = $agentDelegationModelTierSettings->findTierOfModelName($ownModelName);
        $ownModel = $ownModelName !== null && $ownModelName !== '' ? $this->findAIModelByName($ownModelName) : null;
        $factLines = ['Your tier: ' . ($ownTier ?? 'none (your model is mapped to no tier)') . '.'];
        foreach ($agentDelegationModelTierSettings->modelNamesByTier as $tierName => $tierModelName) {
            $factLines[] = '- ' . $tierName . ': ' . $this->describeTierAgainstOwnModel($tierName, $tierModelName, $ownTier, $ownModelName, $ownModel);
        }
        $defaultTier = $agentDelegationModelTierSettings->defaultTier;
        $factLines[] = 'Without `tier` a sub-agent runs on ' . ($defaultTier !== null && $agentDelegationModelTierSettings->findModelNameOfTier($defaultTier) !== null
            ? $defaultTier
            : 'your model') . '; a tier above yours runs on your model. Starting a sub-agent costs about '
            . $agentDelegationModelTierSettings->subAgentStartSeconds . ' s before its first step.';
        $mappedTierNames = $agentDelegationModelTierSettings->getMappedTierNames();
        if ($ownTier !== $mappedTierNames[count($mappedTierNames) - 1] && $this->isAdvisorOfferedToModel($ownModelName)) {
            $factLines[] = static::ADVISOR_WHEN_UNSURE_FACT;
        }
        $picturePricesFactLine = $this->findPicturePricesFactLine();
        if ($picturePricesFactLine !== null) {
            $factLines[] = $picturePricesFactLine;
        }
        return 'Sub-agent tiers (prices per token against your model): ' . "\n" . implode("\n", $factLines);
    }

    /** Whether a model is offered the advisor ({@see AgentAdvisorConsultationsService::isAdvisorOfferedToModel()}); false on a failed read. */
    protected function isAdvisorOfferedToModel(?string $ownModelName): bool
    {
        if (!$this->isAdvisorAvailable()) {
            return false;
        }
        try {
            /** @var AgentAdvisorConsultationsService $agentAdvisorConsultationsService */
            $agentAdvisorConsultationsService = DDDService::instance()->getService(AgentAdvisorConsultationsService::class);
            return $agentAdvisorConsultationsService->isAdvisorOfferedToModel($ownModelName);
        } catch (Throwable) {
            return false;
        }
    }

    /** Whether the advisor (`consultAdvisor`) has a model here ({@see AgentAdvisorConsultationsService::findAdvisorModelName()}); false on a failed read. */
    protected function isAdvisorAvailable(): bool
    {
        try {
            /** @var AgentAdvisorConsultationsService $agentAdvisorConsultationsService */
            $agentAdvisorConsultationsService = DDDService::instance()->getService(AgentAdvisorConsultationsService::class);
            return $agentAdvisorConsultationsService->findAdvisorModelName() !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /** The price of a new picture per quality beside the tier prices ({@see buildPicturePricesFactLine()}); null on a failed read. */
    protected function findPicturePricesFactLine(): ?string
    {
        try {
            return $this->buildPicturePricesFactLine();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The price of one new picture per quality at the default picture model ("A new picture costs about $0.011 (low),
     * $0.042 (medium), $0.167 (high)."), the cost fact beside the tier prices: at many pictures they outweigh the model.
     * Null when no picture model is configured or no price is known.
     */
    public function buildPicturePricesFactLine(): ?string
    {
        $priceTexts = [];
        foreach (static::PRICED_PICTURE_QUALITIES as $quality) {
            $priceInUSD = $this->findPicturePriceInUSD($quality);
            if ($priceInUSD !== null) {
                $priceTexts[] = '$' . static::formatPicturePrice($priceInUSD) . ' (' . $quality . ')';
            }
        }
        return $priceTexts === [] ? null : 'A new picture costs about ' . implode(', ', $priceTexts) . '; at many pictures this outweighs the model.';
    }

    /** The price of one new picture of `$quality` at the default picture model; null when none is configured or priced. */
    protected function findPicturePriceInUSD(string $quality): ?float
    {
        try {
            return AgentImageGenerationMCPPackage::estimateToolCallCostInUSD('generateImages', ['quality' => $quality]);
        } catch (Throwable) {
            return null;
        }
    }

    protected static function formatPicturePrice(float $priceInUSD): string
    {
        return rtrim(rtrim(number_format($priceInUSD, 3, '.', ''), '0'), '.');
    }

    /** One tier's line of {@see buildModelTierFactsText()}: its price and speed against the own model, or why it runs on the own model. */
    protected function describeTierAgainstOwnModel(string $tierName, string $tierModelName, ?string $ownTier, ?string $ownModelName, ?AIModel $ownModel): string
    {
        if ($tierModelName === $ownModelName) {
            return 'your model';
        }
        if ($ownTier !== null && (int)AgentDelegationModelTier::findRankOfTier($tierName) > (int)AgentDelegationModelTier::findRankOfTier($ownTier)) {
            return 'above your tier (runs on your model)';
        }
        $tierModel = $this->findAIModelByName($tierModelName);
        if ($tierModel === null || !$tierModel->agentEligible) {
            return 'not available here (runs on your model)';
        }
        $ownPrice = $ownModel !== null ? $this->findBlendedPricePerMillionTokens($ownModel) : null;
        $tierPrice = $this->findBlendedPricePerMillionTokens($tierModel);
        if ($ownTier === null && ($ownPrice === null || $tierPrice === null || $tierPrice > $ownPrice)) {
            return 'not below your model (runs on your model)';
        }
        $parts = [$ownPrice !== null && $tierPrice !== null && $ownPrice > 0.0 ? $this->describeFactor($tierPrice / $ownPrice, 'price') : 'price unknown'];
        $ownSpeed = $ownModel !== null ? $this->findTokensPerSecondOfModel($ownModel) : null;
        $tierSpeed = $this->findTokensPerSecondOfModel($tierModel);
        if ($ownSpeed !== null && $tierSpeed !== null && $ownSpeed > 0.0) {
            $speedFactor = $tierSpeed / $ownSpeed;
            if ($speedFactor >= self::SAME_FACTOR_TOLERANCE) {
                $parts[] = '≈ ' . $this->formatFactor($speedFactor) . '× your speed';
            } elseif ($speedFactor <= 1 / self::SAME_FACTOR_TOLERANCE) {
                $parts[] = 'slower than you';
            }
        }
        if ($tierModel->hasVisionCapabilities === false) {
            $parts[] = 'cannot see pictures';
        }
        return implode(', ', $parts);
    }

    /** "≈ 1/40 of your price", "about your price" or "≈ 2× your price" for a factor against the own model. */
    public function describeFactor(float $factor, string $quantityName): string
    {
        if ($factor <= 1 / self::SAME_FACTOR_TOLERANCE) {
            return '≈ 1/' . max(2, (int)round(1 / $factor)) . ' of your ' . $quantityName;
        }
        if ($factor >= self::SAME_FACTOR_TOLERANCE) {
            return '≈ ' . $this->formatFactor($factor) . '× your ' . $quantityName;
        }
        return 'about your ' . $quantityName;
    }

    /** A factor with one decimal below 10, whole above ("2.5", "40"). */
    protected function formatFactor(float $factor): string
    {
        return $factor >= 10 ? (string)(int)round($factor) : rtrim(rtrim(number_format($factor, 1, '.', ''), '0'), '.');
    }

    /**
     * The catalog price of a model per million tokens of a typical agent step: {@see INPUT_TOKENS_PER_OUTPUT_TOKEN}
     * input tokens per output token, cache discounts not counted. Null for a model without language-model prices.
     */
    public function findBlendedPricePerMillionTokens(AIModel $aiModel): ?float
    {
        $modelSettings = isset($aiModel->settings) ? $aiModel->settings : null;
        if (!$modelSettings instanceof AILanguageModelSetting || !isset($modelSettings->costsPer1000KInputTokens, $modelSettings->costsPer1000KOutputTokens)) {
            return null;
        }
        $inputPrice = (float)($modelSettings->costsPer1000KInputTokens->amount ?? 0.0);
        $outputPrice = (float)($modelSettings->costsPer1000KOutputTokens->amount ?? 0.0);
        if ($inputPrice <= 0.0 && $outputPrice <= 0.0) {
            return null;
        }
        return (self::INPUT_TOKENS_PER_OUTPUT_TOKEN * $inputPrice + $outputPrice) / (self::INPUT_TOKENS_PER_OUTPUT_TOKEN + 1);
    }

    /** The measured output speed of a model (tokens per second of the catalog); null when unmeasured. */
    protected function findTokensPerSecondOfModel(AIModel $aiModel): ?float
    {
        try {
            return $aiModel->getTokensPerSecond();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The model a conversation runs on: the turn's override, else the conversation's own, else the agent default the
     * egress resolves. Null when none resolves.
     */
    public function findModelNameOfConversation(AIConversation $conversation, ?string $turnModelNameOverride): ?string
    {
        foreach ([$turnModelNameOverride, $conversation->aiModelNameOverride ?? null] as $modelName) {
            if ($modelName !== null && $modelName !== '') {
                return $modelName;
            }
        }
        return $this->findDefaultAgentModelName();
    }

    /** The model of a conversation without an override, as the egress resolves it; null when none resolves. */
    protected function findDefaultAgentModelName(): ?string
    {
        try {
            return ArgusAIAgentConversation::newInstance()->getAIModel()?->name;
        } catch (Throwable) {
            return null;
        }
    }

    /** The catalog model of a name; null for a name the catalog does not know. */
    protected function findAIModelByName(string $aiModelName): ?AIModel
    {
        try {
            /** @var AIModelsService $aiModelsService */
            $aiModelsService = DDDService::instance()->getService(AIModelsService::class);
            return $aiModelsService->getAIModelByName($aiModelName);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The skills of the list a blind model is not offered (they need pictures); every skill when the catalog cannot be read.
     *
     * @param string[] $skillNames
     * @return string[]
     */
    protected function findSkillNamesNeedingVision(array $skillNames): array
    {
        if ($skillNames === []) {
            return [];
        }
        $aISkillOfferRestrictions = new AISkillOfferRestrictions();
        $aISkillOfferRestrictions->modelHasVision = false;
        try {
            /** @var AISkillsService $aiSkillsService */
            $aiSkillsService = AISkill::getService();
            $visionFreeSkillNames = $aISkillOfferRestrictions->filterVisionCapableSkillNames($aiSkillsService->resolveRequestedSkills($skillNames, []));
        } catch (Throwable) {
            return array_values($skillNames); // unknown: the child stays on the parent's model
        }
        return array_values(array_diff($skillNames, $visionFreeSkillNames));
    }
}
