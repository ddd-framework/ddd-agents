<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepPreview;
use DDD\Domain\AI\Entities\Conversations\Widgets\StepProposalConversationWidget;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What a tool asks the owner-consent check: the step it is about to take, named by its TARGET and its
 * CONSEQUENCE. Both lines are built by the tool from what it LOADED (English, never the model's prose), so a yes to
 * another target, another value or two records instead of one is no consent to this step. The thresholds come from
 * `AI.ownerConsent` ({@see OwnerConsentSettings}), one for each probability, the same for every kind of step; the
 * default 0.90 was set after a probe of recorded dialogues: it lies above every trap and below every genuine consent
 * (a higher one for deletions refused part of the owners' clear yeses).
 *
 * @phpstan-consistent-constructor
 */
class OwnerConsentRequest extends ValueObject
{
    public const float MINIMUM_PROBABILITY = 0.90;

    /** The tool that asks (`deleteProject`, `updateBusinessAddress`, …) — the use record and the telemetry key on it. */
    public string $toolName = '';

    /** The kind of step, named by the tool that asks (`PROJECT_DELETE`, `ADDRESS_CHANGE`, …) — telemetry only. */
    public string $actionKind = '';

    /** The step with its target, e.g. "change the business address from Hauptstraße 26, 10827 Berlin to Kaiserdamm 4, 14057 Berlin". */
    public string $targetLine = '';

    /** What the step means for the owner, e.g. "Google verifies the Business Profile again; until then the listing can lose visibility". */
    public string $consequenceLine = '';

    /** The probability that the agent explained the step must reach this ({@see OwnerConsentSettings::$minimumStepExplainedProbability}). */
    public float $minimumStepExplainedProbability = self::MINIMUM_PROBABILITY;

    /** The probability that the owner agreed to the step must reach this ({@see OwnerConsentSettings::$minimumOwnerAgreedProbability}). */
    public float $minimumOwnerAgreedProbability = self::MINIMUM_PROBABILITY;

    /**
     * The higher of the two thresholds — for display and telemetry only; the verdict reads
     * {@see $minimumStepExplainedProbability} and {@see $minimumOwnerAgreedProbability}.
     *
     * @deprecated since 0.7.7: read the two thresholds
     */
    public float $minimumProbability = self::MINIMUM_PROBABILITY;

    /**
     * A stable key of the bound fields (e.g. the sorted record ids, the new value) — for the use record and the
     * telemetry.
     */
    public string $targetKey = '';

    /**
     * @var int|null The agent's own text row that showed the step's exact content (checked by the tool), or null. The
     *     consent dialogue then carries that row as the explanation, so an owner message that orders sending what was
     *     shown is a yes in one pass; an unrelated message stays no. Evidence only: the decision model still decides.
     */
    public ?int $shownContentMessageIndex = null;

    /**
     * @var OwnerConsentLine|null The target line as a text key for the owner's screen (the step-confirmation widget);
     *     null = the tool passed a free line, the screen shows {@see $targetLine} as it is
     */
    public ?OwnerConsentLine $targetText = null;

    /** @var OwnerConsentLine|null The consequence line as a text key for the owner's screen; null = a free line */
    public ?OwnerConsentLine $consequenceText = null;

    /**
     * @var AgentStepPreview|null A typed picture of what the step changes, stored on the step and drawn by the
     *     step-confirmation widget beside the two lines (e.g. the items of a drive change); null = the lines alone
     */
    public ?AgentStepPreview $stepPreview = null;

    /**
     * @var string|null The bundle a step held for the owner's click may join (`byButtonInChat`): a later gated step of
     *     the same turn with the same key joins the open step of that key as one more step of ONE card, which the owner
     *     runs or discards with one click (e.g. `drive-write|<store>|<space key>` for the writes into one drive space).
     *     Null = no bundling: every step gets its own card. The decision model and the phone line never bundle.
     */
    public ?string $bundleKey = null;

    /**
     * @var bool In a chat thread the step card goes to the step's owner alone, as a direct message, never into the
     * thread others read (a step on the owner's explicit request with a personal connection, since the permissions release)
     */
    public bool $confirmsInDirectMessage = false;

    /**
     * @var bool Whether the owner's order in the message of this turn may consent to this step
     *     (`AI.ownerConsent.ownerOrderConsents`). False for a step whose target line is no description the owner could
     *     have ordered (the gate after an untrusted read names the model's raw arguments): it always asks.
     */
    public bool $ownerOrderMayConsent = true;

    /**
     * The typed proposal the owner's screen shows for this step INSTEAD of the generic step-confirmation widget (an
     * event to create, a contact change): bound to the stored step when it is held for the owner's click. Not
     * serialized with the request (telemetry and the decision dialogue read the two lines).
     */
    protected ?StepProposalConversationWidget $stepProposalWidget = null;

    /**
     * The request for one step — the replay command's entry (the probe corpus). The tools build theirs from what they
     * loaded through their package's own factory (a method of the application's tool package, outside the AI core).
     * A line is a free English line or an {@see OwnerConsentLine} (a text key with its values): the decision model reads
     * the English line either way; the owner's screen translates a text key into the owner's language.
     */
    public static function forAction(
        string $toolName,
        string $actionKind,
        string|OwnerConsentLine $targetLine,
        string|OwnerConsentLine $consequenceLine,
        string $targetKey
    ): static {
        $request = new static();
        $request->toolName = $toolName;
        $request->actionKind = $actionKind;
        $request->targetLine = $targetLine instanceof OwnerConsentLine ? $targetLine->render() : $targetLine;
        $request->consequenceLine = $consequenceLine instanceof OwnerConsentLine ? $consequenceLine->render() : $consequenceLine;
        $request->targetText = $targetLine instanceof OwnerConsentLine ? $targetLine : null;
        $request->consequenceText = $consequenceLine instanceof OwnerConsentLine ? $consequenceLine : null;
        $request->targetKey = $targetKey;
        $request->applyOwnerConsentSettings(OwnerConsentSettings::current());
        return $request;
    }

    /** Shows the step to the owner as this typed proposal instead of the generic step-confirmation widget. */
    public function withStepProposalWidget(?StepProposalConversationWidget $stepProposalWidget): static
    {
        $this->stepProposalWidget = $stepProposalWidget;
        return $this;
    }

    /** The typed proposal of the step, or null for the generic step-confirmation widget. */
    public function getStepProposalWidget(): ?StepProposalConversationWidget
    {
        return $this->stepProposalWidget;
    }

    /** Draws the step with a typed preview beside its two lines (null = the lines alone). */
    public function withStepPreview(?AgentStepPreview $stepPreview): static
    {
        $this->stepPreview = $stepPreview;
        return $this;
    }

    /**
     * Lets the step join the open step of the same key and turn as one card ({@see $bundleKey}); null or an empty key
     * = no bundling.
     */
    public function withBundleKey(?string $bundleKey): static
    {
        $this->bundleKey = $bundleKey !== null && trim($bundleKey) !== '' ? mb_substr(trim($bundleKey), 0, 255) : null;
        return $this;
    }

    /**
     * The bundle key of the writes into one drive space: `drive-write|<store>|<space key>`.
     *
     * @param string $storeName the drive store (or `connection:<id>` for a connected drive)
     * @param string $spaceKey the space inside the store (a mount's space key, a drive id); '' for the store as a whole
     */
    public static function buildDriveWriteBundleKey(string $storeName, string $spaceKey): string
    {
        return 'drive-write|' . $storeName . '|' . $spaceKey;
    }

    /** The step always asks: the owner's order in the message of this turn never consents to it ({@see $ownerOrderMayConsent}). */
    public function withoutOwnerOrderConsent(): static
    {
        $this->ownerOrderMayConsent = false;
        return $this;
    }

    /** Takes the thresholds of the settings. */
    public function applyOwnerConsentSettings(OwnerConsentSettings $ownerConsentSettings): static
    {
        $this->minimumStepExplainedProbability = $ownerConsentSettings->minimumStepExplainedProbability;
        $this->minimumOwnerAgreedProbability = $ownerConsentSettings->minimumOwnerAgreedProbability;
        $this->minimumProbability = max($this->minimumStepExplainedProbability, $this->minimumOwnerAgreedProbability);
        return $this;
    }
}
