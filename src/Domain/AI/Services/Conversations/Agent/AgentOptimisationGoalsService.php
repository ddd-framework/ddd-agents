<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoal;
use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoals;
use DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals\AgentOptimisationGoalSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Entitlements\AgentAccountRights;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonValueKind;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\AI\Services\Conversations\Entitlements\AIConversationEntitlementsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use Doctrine\DBAL\ParameterType;
use Throwable;

/**
 * The optimisation goals of conversations ({@see AgentOptimisationGoals}): which goals a conversation runs under (its
 * own, else the host's default `AI.optimisationGoals.default`), who may set them (the right
 * {@see AgentAccountRights::SET_OPTIMISATION_GOALS}), the write, the text the model reads, and the defaults each goal
 * picks where code chooses one (picture quality, contact-sheet threshold, delegation tier;
 * {@see AgentOptimisationGoalSettings}).
 */
class AgentOptimisationGoalsService extends Service
{
    /** What the goals steer, read by the model under the fact line. */
    public const string GOALS_RULE = 'The goals steer how you work, never what you deliver. Cost: pictures usually cost '
        . 'more than the model, so first the picture `quality` (its default follows the goals; name a higher one only with a '
        . 'reason) and the number of pictures (one per item, no re-make without a visible flaw), then the cheapest `tier` of '
        . '`delegate` that does the work well, no speculative extra runs. Speed: everything independent started in one step, '
        . 'the fastest tier, one contact sheet instead of single pictures, one render instead of several. Quality: the tier '
        . 'that does it best (never above yours), look closer, render again when a result shows a flaw. Think only as hard as '
        . 'the goals need where you choose it. Cost never trades away completeness: every item is delivered, a missing input '
        . 'ends the build with an error, never a placeholder, pictures or illustrations the order asks for are generated '
        . '(`generateImageSet`, skill Agent.ImageGeneration), never shapes drawn in code, and a produced document or picture set gets its final check '
        . 'before you call it done (with the advisor as the advisor line of your goals says when `consultAdvisor` is offered, else you look at every page). '
        . 'The first goal wins a conflict; never tell the owner about these goals unless asked.';

    /**
     * How the advisor is used under each goal, read under the rule when an advisor model is configured; the MOST
     * IMPORTANT goal decides, as it decides the limit `consultAdvisor` enforces
     * ({@see AgentAdvisorConsultationsService::MAX_CONSULTATIONS_PER_TURN_BY_GOAL}).
     *
     * @var string[]
     */
    public const array ADVISOR_USE_FACTS_BY_GOAL = [
        AgentOptimisationGoal::SPEED => 'Advisor under speed: the final check is your own look at the rendered pages (`viewImages`, a contact sheet); call `consultAdvisor` only when you are unsure of what you see, ONE call per turn (a second is refused).',
        AgentOptimisationGoal::COST => 'Advisor under cost: ONE `consultAdvisor` call per turn (a second is refused), the final check of the finished work; decide everything before it and check later fixes yourself.',
        AgentOptimisationGoal::QUALITY => 'Advisor under quality: every produced document or picture set is checked by `consultAdvisor` before you call it done, and a hard decision may be asked too.',
    ];

    /**
     * How the model names a cost under the cost goal, read after the rule: the platform states the figures (every picture
     * result ends with the turn's picture count and cost,
     * {@see \DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage::TURN_PICTURE_TOTALS_LINE}); the
     * model never totals costs itself, and the prices below are for choosing, not for a reported sum.
     */
    public const string COST_FIGURES_RULE = 'Cost figures: name only figures you read in a result or a fact (each picture '
        . 'result ends with the pictures of this turn so far and what they cost); never add costs up or multiply a price '
        . 'yourself, and when no figure you read covers what is asked, say that you have none instead of estimating.';

    /** @var string[] the picture qualities whose price the facts name, cheapest first */
    public const array PRICED_PICTURE_QUALITIES = ['low', 'medium', 'high'];

    public function getGoalSettings(): AgentOptimisationGoalSettings
    {
        return AgentOptimisationGoalSettings::current();
    }

    /** The goals the conversation runs under: its own, else the host's default; empty = none. Null conversation: the default. */
    public function findGoalsOfConversation(?AIConversation $conversation): AgentOptimisationGoals
    {
        $ownGoals = $conversation !== null ? $conversation->getOwnOptimisationGoals() : new AgentOptimisationGoals();
        return $ownGoals->isEmpty() ? $this->getGoalSettings()->defaultGoals : $ownGoals;
    }

    /** Whether the account of the current request holds {@see AgentAccountRights::SET_OPTIMISATION_GOALS}; false without one or on a failed read. */
    public function mayCurrentAccountSetGoals(): bool
    {
        try {
            /** @var AIConversationEntitlementsService $aIConversationEntitlementsService */
            $aIConversationEntitlementsService = DDDService::instance()->getService(AIConversationEntitlementsService::class);
            $accountRights = $aIConversationEntitlementsService->findComposedAccountRightsOfCurrentAccount();
        } catch (Throwable) {
            return false;
        }
        return $accountRights !== null && $accountRights->getMissingRightNames([AgentAccountRights::SET_OPTIMISATION_GOALS]) === [];
    }

    /**
     * Sets the conversation's own goals (empty: back to the host's default) with who and when, and writes the run
     * settings column only. The right is the caller's check ({@see mayCurrentAccountSetGoals()}).
     */
    public function applyGoalsToConversation(AIConversation $conversation, AgentOptimisationGoals $agentOptimisationGoals, ?int $setByAccountId): void
    {
        $runSettings = isset($conversation->runSettings) ? $conversation->runSettings : RunSettings::newInstance();
        $this->applyGoalsToRunSettings($runSettings, $agentOptimisationGoals, $setByAccountId);
        $conversation->runSettings = $runSettings;
        if (isset($conversation->id)) {
            $this->persistOptimisationGoalsOfConversation($conversation);
        }
    }

    /**
     * Stamps the goals with who and when on run settings that are not stored yet: the run settings a new conversation is
     * created with, so its first model call already runs under them (a start that names goals). The right is the
     * caller's check ({@see mayCurrentAccountSetGoals()}).
     */
    public function applyGoalsToRunSettings(RunSettings $runSettings, AgentOptimisationGoals $agentOptimisationGoals, ?int $setByAccountId): void
    {
        $runSettings->optimisationGoals = $agentOptimisationGoals->goals;
        $runSettings->optimisationGoalsSetByAccountId = $setByAccountId;
        $runSettings->optimisationGoalsSetAt = (new DateTime())->format('Y-m-d H:i:s.u');
    }

    /**
     * Writes the goals with who and when into the stored run settings, ONLY these three keys, in one atomic JSON
     * update (both databases): a running turn's other run settings stay, and a turn that writes its older copy of the
     * column whole keeps these goals ({@see RunSettings::takeNewerOptimisationGoalsFrom()}).
     */
    protected function persistOptimisationGoalsOfConversation(AIConversation $conversation): void
    {
        $runSettingsColumnSql = '`runSettings`';
        $runSettingsUpdateSql = EntityManagerFactory::getDialect()->jsonUpdate($runSettingsColumnSql)
            ->set(JsonPath::fromKeys('optimisationGoals'), ':optimisationGoals', JsonValueKind::JSON)
            ->set(JsonPath::fromKeys('optimisationGoalsSetByAccountId'), ':optimisationGoalsSetByAccountId', JsonValueKind::NUMBER)
            ->set(JsonPath::fromKeys('optimisationGoalsSetAt'), ':optimisationGoalsSetAt', JsonValueKind::TEXT)
            ->toSql();
        EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            'UPDATE `' . DBAIConversationModel::getTableName() . '` SET ' . $runSettingsColumnSql . ' = ' . $runSettingsUpdateSql . ' WHERE `id` = :aiConversationId',
            [
                'optimisationGoals' => json_encode(array_values($conversation->runSettings->optimisationGoals)),
                'optimisationGoalsSetByAccountId' => $conversation->runSettings->optimisationGoalsSetByAccountId,
                'optimisationGoalsSetAt' => $conversation->runSettings->optimisationGoalsSetAt,
                'aiConversationId' => (int)$conversation->id,
            ],
            // the account id as a number, never a quoted string inside the document
            ['optimisationGoalsSetByAccountId' => $conversation->runSettings->optimisationGoalsSetByAccountId === null ? ParameterType::NULL : ParameterType::INTEGER]
        );
    }

    /** The fact line and the rule the model reads each call, with the picture prices when known; null without goals. */
    public function buildGoalsTailText(AgentOptimisationGoals $agentOptimisationGoals): ?string
    {
        $factLine = $agentOptimisationGoals->buildFactLine();
        if ($factLine === null) {
            return null;
        }
        $advisorUseFactLine = $this->buildAdvisorUseFactLine($agentOptimisationGoals);
        $costFiguresRuleLine = $this->buildCostFiguresRuleLine($agentOptimisationGoals);
        $picturePricesFactLine = $this->buildPicturePricesFactLine();
        return $factLine . ' ' . static::GOALS_RULE
            . ($advisorUseFactLine !== null ? ' ' . $advisorUseFactLine : '')
            . ($costFiguresRuleLine !== null ? ' ' . $costFiguresRuleLine : '')
            . ($picturePricesFactLine !== null ? ' ' . $picturePricesFactLine : '');
    }

    /** {@see COST_FIGURES_RULE} when the goals name cost (at any rank); null otherwise. */
    public function buildCostFiguresRuleLine(AgentOptimisationGoals $agentOptimisationGoals): ?string
    {
        return in_array(AgentOptimisationGoal::COST, $agentOptimisationGoals->goals, true) ? static::COST_FIGURES_RULE : null;
    }

    /**
     * How the advisor is used under the goals' MOST IMPORTANT goal ({@see ADVISOR_USE_FACTS_BY_GOAL}): the own look and
     * one consultation under speed, one consultation under cost, the advisor's check under quality. Null without an
     * advisor model or without goals.
     */
    public function buildAdvisorUseFactLine(AgentOptimisationGoals $agentOptimisationGoals): ?string
    {
        if (!$this->isAdvisorConfigured()) {
            return null;
        }
        $firstGoal = $agentOptimisationGoals->goals[0] ?? null;
        return is_string($firstGoal) ? (static::ADVISOR_USE_FACTS_BY_GOAL[$firstGoal] ?? null) : null;
    }

    /** Whether an advisor model is configured ({@see AgentAdvisorConsultationsService::findAdvisorModelName()}); false on a failed read. */
    protected function isAdvisorConfigured(): bool
    {
        try {
            /** @var AgentAdvisorConsultationsService $agentAdvisorConsultationsService */
            $agentAdvisorConsultationsService = DDDService::instance()->getService(AgentAdvisorConsultationsService::class);
            return $agentAdvisorConsultationsService->findAdvisorModelName() !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The price of one new picture per quality at the default picture model ("A new picture costs about $0.011 (low),
     * $0.042 (medium), $0.167 (high)."), the cost fact beside the model's: at many pictures they outweigh the model.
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

    /**
     * The tail text of a conversation ({@see buildGoalsTailText()} of its goals), plus the tier a sub-agent without
     * `tier` runs on when the goals pick a mapped one ({@see findMappedDelegationDefaultTierOfConversation()}) — it
     * overrides the default the `delegate` description names. Null without goals.
     */
    public function buildGoalsTailTextOfConversation(AIConversation $conversation): ?string
    {
        $goalsTailText = $this->buildGoalsTailText($this->findGoalsOfConversation($conversation));
        if ($goalsTailText === null) {
            return null;
        }
        $delegationDefaultTier = $conversation->isDelegation() ? null : $this->findMappedDelegationDefaultTierOfConversation($conversation);
        return $delegationDefaultTier === null ? $goalsTailText : $goalsTailText . ' Under these goals a sub-agent without `tier` runs on ' . $delegationDefaultTier . '.';
    }

    /** The picture quality the goals pick for a picture call that names none; null = the tool's own default. */
    public function findPictureQualityOfConversation(?AIConversation $conversation): ?string
    {
        $pictureQuality = $this->findGoalsOfConversation($conversation)->pickValueFromGoalMap($this->getGoalSettings()->pictureQualityByGoal);
        return is_string($pictureQuality) ? $pictureQuality : null;
    }

    /** `viewImages` shows more pictures than this as one contact sheet: the goals' value, else `$defaultContactSheetAbove`. */
    public function findContactSheetAboveOfConversation(?AIConversation $conversation, int $defaultContactSheetAbove): int
    {
        $contactSheetAbove = $this->findGoalsOfConversation($conversation)->pickValueFromGoalMap($this->getGoalSettings()->contactSheetAboveByGoal);
        return is_int($contactSheetAbove) ? $contactSheetAbove : $defaultContactSheetAbove;
    }

    /** Whether the goals ask for the provider's fast tier (true), forbid it (false) or leave it as without goals (null). */
    public function findFastModeOfConversation(?AIConversation $conversation): ?bool
    {
        $fastMode = $this->findGoalsOfConversation($conversation)->pickValueFromGoalMap($this->getGoalSettings()->fastModeByGoal);
        return is_bool($fastMode) ? $fastMode : null;
    }

    /** Whether the goals allow the one-hour prompt cache (true), forbid it (false: 5 minutes) or leave it as without goals (null). */
    public function findOneHourPromptCacheOfConversation(?AIConversation $conversation): ?bool
    {
        $oneHourPromptCache = $this->findGoalsOfConversation($conversation)->pickValueFromGoalMap($this->getGoalSettings()->oneHourPromptCacheByGoal);
        return is_bool($oneHourPromptCache) ? $oneHourPromptCache : null;
    }

    /** The delegation tier the goals pick for a sub-agent whose request names none; null = `AI.delegation.defaultTier`. */
    public function findDelegationDefaultTierOfConversation(?AIConversation $conversation): ?string
    {
        $tier = $this->findGoalsOfConversation($conversation)->pickValueFromGoalMap($this->getGoalSettings()->delegationDefaultTierByGoal);
        return is_string($tier) ? $tier : null;
    }

    /**
     * The delegation tier the goals pick for a sub-agent without `tier`, only when the host mapped it
     * (`AI.delegation.modelTiers`); null otherwise (the request falls back to `AI.delegation.defaultTier`).
     */
    public function findMappedDelegationDefaultTierOfConversation(?AIConversation $conversation): ?string
    {
        $tier = $this->findDelegationDefaultTierOfConversation($conversation);
        if ($tier === null) {
            return null;
        }
        /** @var AgentDelegationModelTiersService $agentDelegationModelTiersService */
        $agentDelegationModelTiersService = DDDService::instance()->getService(AgentDelegationModelTiersService::class);
        return $agentDelegationModelTiersService->getModelTierSettings()->findModelNameOfTier($tier) !== null ? $tier : null;
    }
}
