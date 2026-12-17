<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Libs\Config;

/**
 * The settings `AI.ownerConsent` (`config/app/AI/ownerConsent.php`): the thresholds the owner-consent check applies.
 * A step is consented only when the decision model's probability that the agent EXPLAINED the step reaches
 * {@see $minimumStepExplainedProbability} AND its probability that the owner AGREED reaches
 * {@see $minimumOwnerAgreedProbability}. Both default to {@see OwnerConsentRequest::MINIMUM_PROBABILITY} (0.90).
 *
 * `stepConfirmation.byButtonInChat`: in an attended CHAT the owner confirms a step
 * by the button of a tool-written widget that runs exactly the stored step; the decision model then decides only on
 * the phone. Default false (the decision model reads the chat as before). `stepConfirmation.openHours`: how long a
 * stored step waits for the click (default 24).
 *
 * `stepConfirmation.typedAgreementAlsoConfirms`: the card keeps its run button, AND the owner's own typed agreement in
 * the chat confirms the same stored step: when the owner's next message arrives while exactly one step of the
 * conversation waits, the platform asks the owner-consent decision whether that message agrees to that step and runs it
 * as a click would ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService::answerOpenStepByTypedAgreement()}).
 * Default false (only the click runs a stored step).
 *
 * `ownerOrderConsents`: the owner's own typed message that started THIS turn and orders exactly the step (the action
 * and its target: records, or a set the owner defines), or plainly agrees to the agent's proposal of exactly this step
 * right before, is the consent — no card, no second yes. The platform asks the owner-order decision before a step would
 * be stored for the click or refused for a missing yes
 * ({@see \DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService::decideOwnerOrderOfThisTurn()}). Default
 * TRUE. A tool that must always show its card declares `MCPToolRequiresOwnerConfirmation(orderInMessageConsents: false)`.
 */
class OwnerConsentSettings extends ValueObject
{
    public const string CONFIG_KEY = 'AI.ownerConsent';

    /** @var float The probability that the agent explained the step (target and consequence) must reach this */
    public float $minimumStepExplainedProbability = OwnerConsentRequest::MINIMUM_PROBABILITY;

    /** @var float The probability that the owner agreed to that step must reach this */
    public float $minimumOwnerAgreedProbability = OwnerConsentRequest::MINIMUM_PROBABILITY;

    /** @var bool Whether an attended chat confirms a step by the button of a stored step instead of the decision model */
    public bool $confirmsStepsByButtonInChat = false;

    /**
     * @var bool Whether the owner's own typed agreement in the chat also confirms the one stored step that waits for the
     *     click (the card keeps its button)
     */
    public bool $typedAgreementAlsoConfirms = false;

    /**
     * @var bool Whether the owner's own typed order in the message of this turn (or a plain go-ahead to the agent's
     *     proposal of exactly this step right before it) consents to the step that carries it out
     */
    public bool $ownerOrderConsents = true;

    /** @var int How long a stored step waits for the owner's click, in hours */
    public int $stepConfirmationOpenHours = 24;

    /** @var OwnerConsentSettings|null A test seam: the settings {@see current()} answers with in this process */
    protected static ?OwnerConsentSettings $forCurrentProcess = null;

    /** The settings of the application (`Config::get('AI.ownerConsent')`), or those a test set for the process. */
    public static function current(): OwnerConsentSettings
    {
        return static::$forCurrentProcess ?? static::fromConfigNode(Config::get(static::CONFIG_KEY));
    }

    /** Makes {@see current()} answer with these settings for the rest of the process (null = the config again). Tests only. */
    public static function useForCurrentProcess(?OwnerConsentSettings $ownerConsentSettings): void
    {
        static::$forCurrentProcess = $ownerConsentSettings;
    }

    /**
     * The config array as settings. A missing or invalid value (not a number between 0 and 1) keeps the default.
     */
    public static function fromConfigNode(mixed $configNode): OwnerConsentSettings
    {
        $ownerConsentSettings = new static();
        if (!is_array($configNode)) {
            return $ownerConsentSettings;
        }
        $minimumProbabilityNode = is_array($configNode['minimumProbability'] ?? null) ? $configNode['minimumProbability'] : [];
        $ownerConsentSettings->minimumStepExplainedProbability = static::readProbability(
            $minimumProbabilityNode['stepExplained'] ?? null,
            $ownerConsentSettings->minimumStepExplainedProbability
        );
        $ownerConsentSettings->minimumOwnerAgreedProbability = static::readProbability(
            $minimumProbabilityNode['ownerAgreed'] ?? null,
            $ownerConsentSettings->minimumOwnerAgreedProbability
        );
        // only an explicit false switches it off: a missing or invalid value keeps the default
        $ownerConsentSettings->ownerOrderConsents = ($configNode['ownerOrderConsents'] ?? true) !== false;
        $stepConfirmationNode = is_array($configNode['stepConfirmation'] ?? null) ? $configNode['stepConfirmation'] : [];
        $ownerConsentSettings->confirmsStepsByButtonInChat = ($stepConfirmationNode['byButtonInChat'] ?? false) === true;
        $ownerConsentSettings->typedAgreementAlsoConfirms = ($stepConfirmationNode['typedAgreementAlsoConfirms'] ?? false) === true;
        $openHours = $stepConfirmationNode['openHours'] ?? null;
        if (is_int($openHours) && $openHours > 0) {
            $ownerConsentSettings->stepConfirmationOpenHours = $openHours;
        }
        return $ownerConsentSettings;
    }

    /** A configured probability (int or float in [0, 1]), else the default. */
    protected static function readProbability(mixed $configuredValue, float $defaultProbability): float
    {
        if ((!is_int($configuredValue) && !is_float($configuredValue)) || $configuredValue < 0 || $configuredValue > 1) {
            return $defaultProbability;
        }
        return (float)$configuredValue;
    }
}
