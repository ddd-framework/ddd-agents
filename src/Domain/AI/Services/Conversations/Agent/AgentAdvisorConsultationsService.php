<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\Advisor\AgentAdvisorConsultation;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTier;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Repo\Argus\Conversations\Agent\ArgusAgentAdvisorConsultation;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Domain\AI\Services\AIModelsService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * The advisor: ONE call to a stronger model, without tools, with the agent's brief and the pictures it names, answered
 * inline as the result of `consultAdvisor` ({@see \DDD\Presentation\Mcp\Client\Agents\AgentAdvisorMCPPackage}). Unlike
 * `delegate` it is synchronous and its answer is never cut. The model is `AI.advisor.modelName`, else the STRONG tier
 * of `AI.delegation.modelTiers` ({@see findAdvisorModelName()}). The call books its cost under
 * `AI.AGENT.CONSULT.ADVISOR`, billed like the conversation; run inside a tool call, the booking lands on the call's
 * execution costs and so in the turn's cost (and its cost brake).
 */
class AgentAdvisorConsultationsService extends Service
{
    public const string SETTING_MODEL_NAME = 'AI.advisor.modelName';

    public const string SETTING_MAX_PICTURES = 'AI.advisor.maxPictures';

    public const string SETTING_MAX_CONSULTATIONS_PER_TURN = 'AI.advisor.maxConsultationsPerTurn';

    public const string SETTING_MAX_BRIEF_CHARACTERS = 'AI.advisor.maxBriefCharacters';

    public const int DEFAULT_MAX_PICTURES = 8;

    public const int DEFAULT_MAX_CONSULTATIONS_PER_TURN = 3;

    public const int DEFAULT_MAX_BRIEF_CHARACTERS = 12000;

    /** The tool's wire name, counted per turn. */
    public const string TOOL_NAME = 'consultAdvisor';

    /** The advisor's model: `AI.advisor.modelName`, else the model of the STRONG delegation tier; null = none configured. */
    public function findAdvisorModelName(): ?string
    {
        $configuredModelName = trim((string)(static::readSettingValue(self::SETTING_MODEL_NAME) ?? ''));
        if ($configuredModelName !== '') {
            return $configuredModelName;
        }
        try {
            /** @var AgentDelegationModelTiersService $agentDelegationModelTiersService */
            $agentDelegationModelTiersService = DDDService::instance()->getService(AgentDelegationModelTiersService::class);
            return $agentDelegationModelTiersService->getModelTierSettings()->findModelNameOfTier(AgentDelegationModelTier::STRONG);
        } catch (Throwable) {
            return null;
        }
    }

    /** The pictures one consultation may carry. */
    public function findMaxPictures(): int
    {
        return static::readPositiveIntSetting(self::SETTING_MAX_PICTURES, self::DEFAULT_MAX_PICTURES);
    }

    /** The consultations one owner turn may make. */
    public function findMaxConsultationsPerTurn(): int
    {
        return static::readPositiveIntSetting(self::SETTING_MAX_CONSULTATIONS_PER_TURN, self::DEFAULT_MAX_CONSULTATIONS_PER_TURN);
    }

    /** The longest brief, in characters. */
    public function findMaxBriefCharacters(): int
    {
        return static::readPositiveIntSetting(self::SETTING_MAX_BRIEF_CHARACTERS, self::DEFAULT_MAX_BRIEF_CHARACTERS);
    }

    /**
     * Refuses a consultation the limits forbid: an empty or too long brief, too many pictures, the turn's consultations
     * used up, no advisor model. Nothing is called.
     *
     * @throws BadRequestException
     */
    public function refuseConsultationOutsideLimits(?AIConversation $conversation, string $brief, int $pictureCount): void
    {
        if (trim($brief) === '') {
            throw new BadRequestException('consultAdvisor needs `brief`: the situation, what you ask and what you already know. The advisor sees nothing else. Nothing was asked.');
        }
        if (mb_strlen($brief) > $this->findMaxBriefCharacters()) {
            throw new BadRequestException(sprintf('The brief has %d characters; at most %d. Shorten it to what the advisor needs. Nothing was asked.', mb_strlen($brief), $this->findMaxBriefCharacters()));
        }
        if ($pictureCount > $this->findMaxPictures()) {
            throw new BadRequestException(sprintf('%d pictures were named; at most %d per consultation (a contact sheet of pages counts as one). Nothing was asked.', $pictureCount, $this->findMaxPictures()));
        }
        $consultationsOfTurn = $this->countConsultationsOfCurrentTurn($conversation);
        if ($consultationsOfTurn >= $this->findMaxConsultationsPerTurn()) {
            throw new BadRequestException(sprintf('The advisor was asked %d times in this turn, the most allowed. Decide yourself and go on. Nothing was asked.', $consultationsOfTurn));
        }
        if ($this->findAdvisorModelName() === null) {
            throw new BadRequestException('No advisor model is configured here. Decide yourself and go on. Nothing was asked.');
        }
    }

    /**
     * The earlier consultations of the current owner turn: its tool-call rows of `consultAdvisor` (the running call has
     * no row yet). 0 without a conversation or messages.
     */
    public function countConsultationsOfCurrentTurn(?AIConversation $conversation): int
    {
        if ($conversation === null || !isset($conversation->messages)) {
            return 0;
        }
        $consultations = 0;
        foreach ($conversation->messages->buildCurrentTurn()->getRows() as $turnMessage) {
            if (isset($turnMessage->toolCall) && ($turnMessage->toolCall->name ?? null) === self::TOOL_NAME) {
                $consultations++;
            }
        }
        return $consultations;
    }

    /**
     * Asks the advisor once: the brief and the pictures, on the advisor's model, billed like the conversation. The
     * answer or the reason there is none is on the returned consultation.
     *
     * @param ToolResultImage[] $pictures the pictures, rendered for a model
     */
    public function consultAdvisor(?AIConversation $conversation, string $brief, array $pictures): AgentAdvisorConsultation
    {
        $argusAgentAdvisorConsultation = $this->buildAdvisorConsultation($conversation, $brief, $pictures);
        $argusAgentAdvisorConsultation->argusLoad();
        return $argusAgentAdvisorConsultation;
    }

    /**
     * The loader of one consultation, model and payer set, not yet loaded: the brief, each picture as a data URL.
     *
     * @param ToolResultImage[] $pictures
     */
    public function buildAdvisorConsultation(?AIConversation $conversation, string $brief, array $pictures): ArgusAgentAdvisorConsultation
    {
        $argusAgentAdvisorConsultation = ArgusAgentAdvisorConsultation::newInstance();
        $argusAgentAdvisorConsultation->brief = $brief;
        foreach ($pictures as $toolResultImage) {
            $argusAgentAdvisorConsultation->pictureDataUrls[] = 'data:' . $toolResultImage->mimeType . ';base64,' . $toolResultImage->base64Data;
        }
        $advisorModel = $this->findAdvisorModel();
        if ($advisorModel !== null) {
            $argusAgentAdvisorConsultation->useModel($advisorModel);
            $argusAgentAdvisorConsultation->modelName = $advisorModel->name;
        }
        if ($conversation !== null) {
            $this->billConsultationLikeConversation($argusAgentAdvisorConsultation, $conversation);
        }
        return $argusAgentAdvisorConsultation;
    }

    /** The advisor's catalog model; null when none is configured or the catalog does not know it. */
    protected function findAdvisorModel(): ?AIModel
    {
        $advisorModelName = $this->findAdvisorModelName();
        if ($advisorModelName === null) {
            return null;
        }
        try {
            /** @var AIModelsService $aiModelsService */
            $aiModelsService = DDDService::instance()->getService(AIModelsService::class);
            return $aiModelsService->getAIModelByName($advisorModelName);
        } catch (Throwable) {
            return null;
        }
    }

    /** The payer of the conversation's other side calls (its space's billing entity), when it has one. */
    protected function billConsultationLikeConversation(ArgusAgentAdvisorConsultation $argusAgentAdvisorConsultation, AIConversation $conversation): void
    {
        try {
            /** @var AgentSpacesService $agentSpacesService */
            $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
            $billingEntity = $agentSpacesService->findBillingEntityOfConversation($conversation);
            if ($billingEntity !== null) {
                $argusAgentAdvisorConsultation->billAICostsTo(entityWithinAccount: $billingEntity);
            }
        } catch (Throwable) {
            // no payer found: the call books without one, like any call outside a space
        }
    }

    protected static function readPositiveIntSetting(string $settingPath, int $defaultValue): int
    {
        $settingValue = static::readSettingValue($settingPath);
        return is_numeric($settingValue) && (int)$settingValue > 0 ? (int)$settingValue : $defaultValue;
    }

    protected static function readSettingValue(string $settingPath): mixed
    {
        try {
            return Config::getSetting($settingPath);
        } catch (Throwable) {
            return null;
        }
    }
}
