<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\Advisor\AgentAdvisorConsultation;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTier;
use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationModelTierSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoal;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ModelSwitchConversationSignalSource;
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

    /**
     * The words in the head line of an ANSWERED consultation (`consultAdvisor`'s result). A row carrying them counts per
     * turn, and so does a completed row whose result text was rewritten ({@see countConsultationsOfCurrentTurn()}).
     */
    public const string ANSWERED_CONSULTATION_MARK = 'answers — weigh it, you decide:';

    /**
     * The answered consultations a turn allows when its most important goal is the key (COST, SPEED); a goal not named
     * here (QUALITY) and no goal keep {@see findMaxConsultationsPerTurn()}.
     *
     * @var int[]
     */
    public const array MAX_CONSULTATIONS_PER_TURN_BY_GOAL = [
        AgentOptimisationGoal::COST => 1,
        AgentOptimisationGoal::SPEED => 1,
    ];

    /** The refusal of a consultation beyond the limit of the turn's most important goal (`%s`: the goal in words). */
    public const string GOAL_LIMIT_REFUSAL = 'The %s goal allows one consultation per turn and it is used: check the fix yourself (viewImages on the rendered pages) and go on. Nothing was asked.';

    /** The refusal of a call by the advisor's model or a stronger one: nothing is called, nothing counts. */
    public const string STRONGEST_MODEL_REFUSAL = 'You are the strongest model here: you run on the advisor\'s model or a stronger one, so the advisor would add nothing. Decide yourself (for a final check, viewImages on the rendered pages) and go on. Nothing was asked.';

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

    /**
     * Whether a model may be offered the advisor: an advisor model is configured, and the model is neither that model
     * nor of a tier at or above the advisor's (the advisor's tier is the one its model is mapped to; an advisor model
     * mapped to no tier counts as above every tier but the highest). A model mapped to no tier is offered it. Asking
     * the own model, or a weaker one, only adds a slow call.
     */
    public function isAdvisorOfferedToModel(?string $ownModelName): bool
    {
        $advisorModelName = $this->findAdvisorModelName();
        if ($advisorModelName === null) {
            return false;
        }
        if ($ownModelName === null || $ownModelName === '') {
            return true;
        }
        if (strcasecmp($ownModelName, $advisorModelName) === 0) {
            return false;
        }
        $agentDelegationModelTierSettings = $this->findDelegationModelTierSettings();
        if ($agentDelegationModelTierSettings === null) {
            return true;
        }
        $ownTier = $agentDelegationModelTierSettings->findTierOfModelName($ownModelName);
        if ($ownTier === null) {
            return true;
        }
        $advisorTier = $agentDelegationModelTierSettings->findTierOfModelName($advisorModelName);
        if ($advisorTier === null) {
            $mappedTierNames = $agentDelegationModelTierSettings->getMappedTierNames();
            return $ownTier !== ($mappedTierNames[count($mappedTierNames) - 1] ?? null);
        }
        return (int)AgentDelegationModelTier::findRankOfTier($ownTier) < (int)AgentDelegationModelTier::findRankOfTier($advisorTier);
    }

    /** The delegation tiers ({@see AgentDelegationModelTiersService::getModelTierSettings()}); null on a failed read. */
    protected function findDelegationModelTierSettings(): ?AgentDelegationModelTierSettings
    {
        try {
            /** @var AgentDelegationModelTiersService $agentDelegationModelTiersService */
            $agentDelegationModelTiersService = DDDService::instance()->getService(AgentDelegationModelTiersService::class);
            return $agentDelegationModelTiersService->getModelTierSettings();
        } catch (Throwable) {
            return null;
        }
    }

    /** {@see isAdvisorOfferedToModel()} for the model the conversation runs on; false on a failed read. */
    public function isAdvisorOfferedToConversation(AIConversation $conversation): bool
    {
        return $this->isAdvisorOfferedToConversationOnModel($conversation, null);
    }

    /**
     * {@see isAdvisorOfferedToModel()} for the model a turn of the conversation runs on: `$turnModelName` (the run's
     * model override, or the model that made the call), else the conversation's model, else the agent default. A run
     * on a named model is judged by that model, never by the stored one. False on a failed read.
     */
    public function isAdvisorOfferedToConversationOnModel(AIConversation $conversation, ?string $turnModelName): bool
    {
        try {
            return $this->isAdvisorOfferedToModel(
                $turnModelName !== null && $turnModelName !== '' ? $turnModelName : $this->findModelNameOfConversation($conversation)
            );
        } catch (Throwable) {
            return false;
        }
    }

    /** The model the conversation runs on ({@see AgentDelegationModelTiersService::findModelNameOfConversation()}). */
    protected function findModelNameOfConversation(AIConversation $conversation): ?string
    {
        /** @var AgentDelegationModelTiersService $agentDelegationModelTiersService */
        $agentDelegationModelTiersService = DDDService::instance()->getService(AgentDelegationModelTiersService::class);
        return $agentDelegationModelTiersService->findModelNameOfConversation($conversation, null);
    }

    /** The pictures one consultation may carry. */
    public function findMaxPictures(): int
    {
        return static::readPositiveIntSetting(self::SETTING_MAX_PICTURES, self::DEFAULT_MAX_PICTURES);
    }

    /** The consultations one turn may make (a supervisor's correction opens no new count). */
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
     * Refuses a consultation the limits forbid: no advisor model, a conversation on the advisor's model or a stronger
     * one, an empty or too long brief, too many pictures, the turn's consultations used up. Nothing is called.
     *
     * @throws BadRequestException
     */
    public function refuseConsultationOutsideLimits(?AIConversation $conversation, string $brief, int $pictureCount): void
    {
        $this->refuseConsultationOutsideLimitsOfCallingModel($conversation, $brief, $pictureCount, null);
    }

    /**
     * {@see refuseConsultationOutsideLimits()} for a call made by `$callingModelName` (the model of the step that called
     * `consultAdvisor`; null = the conversation's model): a calling model that is the advisor's model or of a tier at
     * or above it is refused first ({@see isAdvisorOfferedToModel()}), whatever the offer said. A refusal calls nothing
     * and does not count against the turn's consultations.
     *
     * @throws BadRequestException
     */
    public function refuseConsultationOutsideLimitsOfCallingModel(?AIConversation $conversation, string $brief, int $pictureCount, ?string $callingModelName): void
    {
        if ($this->findAdvisorModelName() === null) {
            throw new BadRequestException('No advisor model is configured here. Decide yourself and go on. Nothing was asked.');
        }
        $callsOnNamedModel = $callingModelName !== null && $callingModelName !== '';
        if (($callsOnNamedModel && !$this->isAdvisorOfferedToModel($callingModelName))
            || (!$callsOnNamedModel && $conversation !== null && !$this->isAdvisorOfferedToConversation($conversation))) {
            throw new BadRequestException(self::STRONGEST_MODEL_REFUSAL);
        }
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
        $limitingGoal = $this->findGoalLimitingConsultations($conversation);
        if ($limitingGoal !== null && $consultationsOfTurn >= static::MAX_CONSULTATIONS_PER_TURN_BY_GOAL[$limitingGoal]) {
            throw new BadRequestException(sprintf(static::GOAL_LIMIT_REFUSAL, strtolower($limitingGoal)));
        }
        if ($consultationsOfTurn >= $this->findMaxConsultationsPerTurn()) {
            throw new BadRequestException(sprintf('The advisor was asked %d times in this turn, the most allowed. Decide yourself and go on. Nothing was asked.', $consultationsOfTurn));
        }
    }

    /**
     * The goal that limits the turn's consultations ({@see MAX_CONSULTATIONS_PER_TURN_BY_GOAL}): the conversation's
     * MOST IMPORTANT goal when the map names it; null under QUALITY, without goals or on a failed read.
     */
    public function findGoalLimitingConsultations(?AIConversation $conversation): ?string
    {
        try {
            $firstGoal = $this->findOptimisationGoalsService()->findGoalsOfConversation($conversation)->goals[0] ?? null;
        } catch (Throwable) {
            return null;
        }
        return is_string($firstGoal) && array_key_exists($firstGoal, static::MAX_CONSULTATIONS_PER_TURN_BY_GOAL) ? $firstGoal : null;
    }

    /** The goals service — resolved inline (DI rule); a test double replaces it. */
    protected function findOptimisationGoalsService(): AgentOptimisationGoalsService
    {
        /** @var AgentOptimisationGoalsService $agentOptimisationGoalsService */
        $agentOptimisationGoalsService = DDDService::instance()->getService(AgentOptimisationGoalsService::class);
        return $agentOptimisationGoalsService;
    }

    /**
     * The earlier ANSWERED consultations of the current turn ({@see findRowsOfCurrentConsultationTurn()}: a
     * supervisor's correction and the continuation of a model switch do not restart the count): its tool-call rows of
     * `consultAdvisor` that completed (only an answer completes the call) or whose result carries the answer's head line
     * ({@see ANSWERED_CONSULTATION_MARK}). A refused or failed one ("Nothing was asked", pictures that could not be
     * read, a busy workspace, no answer) does not count. The running call has no completed row yet. 0 without a
     * conversation or messages.
     */
    public function countConsultationsOfCurrentTurn(?AIConversation $conversation): int
    {
        if ($conversation === null || !isset($conversation->messages)) {
            return 0;
        }
        $consultations = 0;
        foreach (static::findRowsOfCurrentConsultationTurn($conversation->messages) as $turnMessage) {
            if (isset($turnMessage->toolCall) && ($turnMessage->toolCall->name ?? null) === self::TOOL_NAME
                && (($turnMessage->toolCall->status ?? null) === AIConversationMessage::STATUS_COMPLETED
                    || str_contains((string)($turnMessage->toolCall->result ?? ''), self::ANSWERED_CONSULTATION_MARK))
            ) {
                $consultations++;
            }
        }
        return $consultations;
    }

    /**
     * The loaded rows the consultations are counted over, in set order: from the newest row that restarts the count
     * ({@see restartsConsultationCount()}) on; the whole loaded set without one (a delegation child).
     *
     * @return AIConversationMessage[]
     */
    public static function findRowsOfCurrentConsultationTurn(AIConversationMessages $aIConversationMessages): array
    {
        $rows = array_values($aIConversationMessages->getElements());
        $countStart = 0;
        foreach ($rows as $position => $message) {
            if (static::restartsConsultationCount($message)) {
                $countStart = $position;
            }
        }
        return array_slice($rows, $countStart);
    }

    /**
     * Whether a row restarts the consultation count: every turn start ({@see AIConversationMessages::isTurnInitiatorMessage()}:
     * the owner's message or form submit, a work order such as a purpose kickoff) except a supervisor's correction
     * ({@see ConversationSignalSource::startsASupervisorTurn()}), which corrects the running work, and the continuation
     * of a model switch ({@see ModelSwitchConversationSignalSource::MODEL_SWITCH_CONTINUE}), which carries on the
     * owner's request that asked for the switch: both stay counted with the turn they continue.
     */
    public static function restartsConsultationCount(AIConversationMessage $message): bool
    {
        if (AIConversationMessages::isOwnerFormSubmitInitiator($message)) {
            return true;
        }
        if (!AIConversationMessages::isTurnInitiatorMessage($message)) {
            return false;
        }
        $signalSource = $message->getSignalSource();
        return $signalSource === null
            || (!$signalSource->startsASupervisorTurn() && $signalSource !== ModelSwitchConversationSignalSource::MODEL_SWITCH_CONTINUE);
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
