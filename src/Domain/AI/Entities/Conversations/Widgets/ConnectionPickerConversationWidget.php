<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentLine;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Services\DDDService;
use Throwable;

/**
 * "Which account should I use?": a step could run through several connections of one capability and none is the
 * default. Each connection with its provider, address and level for the capability; the ones that cannot do the step
 * (level too low, expired, paused) are shown greyed and cannot be picked. Written by the connection tools only, never
 * by the model: `AgentConnectionsBaseMCPPackage::resolveConnection()` writes it once per owner message in place of the
 * refusal "Several … connections are available".
 *
 * The pick arrives as a FRONTEND_WIDGET_CLICK signal naming the wire name and the connection
 * ({@see PICKED_SENTENCE}); with "always use this one" ticked the sentence also names the capability
 * ({@see PICKED_AND_REMEMBERED_SENTENCE}) and the platform makes the connection the default of its capabilities before
 * the model is asked ({@see applyOwnerEditAtTurnOpen()}). The agent repeats the call with `connection` = that id. The
 * sentences are a stored contract pinned by `connection-picker-widget-contract.json`; never reword them.
 */
class ConnectionPickerConversationWidget extends ConversationWidget implements AnswerableConversationWidget
{
    public const string WIDGET_TYPE = 'ConnectionPicker';

    public const bool AWAITS_OWNER_INPUT = true;

    public const string OWNER_CONTROL = 'pick one connection, optionally remember it as the default';

    public const string SUMMARY = 'The connections a step could run through, each with its address and level; the owner picks one and may keep it as the default.';

    public const string WHEN_TO_USE = 'Written by a connection tool only, when several connections of a capability fit a step and none is the default. The pick arrives as a signal naming the connection, e.g. `User picked the connection 12 on the ConnectionPicker widget.`: call the tool again with `connection` = that id.';

    public const bool IS_WRITTEN_BY_TOOLS_ONLY = true;

    /** @var int The most options one picker shows */
    public const int MAX_OPTIONS = 12;

    /** @var string The owner's pick (`%d` = the connection's id). A stored contract. */
    public const string PICKED_SENTENCE = 'User picked the connection %d on the ConnectionPicker widget.';

    /** @var string The owner's pick with "always use this one" (`%d` = the id, `%s` = the capability). A stored contract. */
    public const string PICKED_AND_REMEMBERED_SENTENCE = 'User picked the connection %d on the ConnectionPicker widget and made it the default for %s.';

    /** @var string Both sentences: group 1 the id, group 3 the capability when remembered */
    public const string PICKED_SENTENCE_PATTERN = '/^User picked the connection (\d+) on the ConnectionPicker widget( and made it the default for ([A-Z_]+))?\.$/';

    /** @var string The signal after the platform made the picked connection the default (`%s` name, `%s` capability) */
    public const string DEFAULT_REMEMBERED_SIGNAL = 'The connection "%s" is now the default for %s: a tool without `connection` uses it from now on.';

    /** @var string The signal when the default could not be remembered (`%s` name) */
    public const string DEFAULT_NOT_REMEMBERED_SIGNAL = 'The connection "%s" was picked for this step, but it could not be made the default (only its owner sets that in the connection settings).';

    /** @var string The capability of the step (MAIL, CALENDAR, CONTACTS, FILES, CHAT) */
    public string $capability = '';

    /** @var string|null The level the step needs (the tool's declared operation) */
    public ?string $neededLevel = null;

    /**
     * @var array<string, mixed>|null The step in the owner's words as a text key: `{template, replacements}`
     *     ({@see OwnerConsentLine}); the component translates the template. Null = no line.
     */
    public ?array $requestSummary = null;

    /**
     * @var array[] The connections, each `{connectionId, name, provider, externalAddress?, status, level, isDefault,
     *     isUsableForStep}`, at most {@see MAX_OPTIONS}
     */
    public array $options = [];

    /**
     * The picker for a step of `$capability`; the options are added with {@see addOption()}.
     */
    public static function forCapability(string $capability, ?string $neededLevel, ?OwnerConsentLine $requestSummary = null): static
    {
        $connectionPickerWidget = new static();
        $connectionPickerWidget->capability = $capability;
        $connectionPickerWidget->neededLevel = $neededLevel;
        $connectionPickerWidget->requestSummary = $requestSummary !== null
            ? ['template' => $requestSummary->template, 'replacements' => $requestSummary->replacements]
            : null;
        return $connectionPickerWidget;
    }

    /**
     * Adds one connection; a thirteenth is left out. `$isDefault`: the owner's standard account of the capability.
     *
     * @return bool Whether the option was added
     */
    public function addOption(AgentConnection $agentConnection, string $effectiveLevel, bool $isUsableForStep, bool $isDefault = false): bool
    {
        if (count($this->options) >= self::MAX_OPTIONS || !isset($agentConnection->id)) {
            return false;
        }
        $this->options[] = static::withoutNullWidgetFields([
            'connectionId' => (int)$agentConnection->id,
            'name' => $agentConnection->getLabel(),
            'provider' => (string)$agentConnection->provider,
            'externalAddress' => $agentConnection->externalAddress,
            'status' => $agentConnection->status,
            'level' => $effectiveLevel,
            'isDefault' => $isDefault,
            'isUsableForStep' => $isUsableForStep,
        ]);
        return true;
    }

    /** Whether at least two options can do the step (otherwise a pick is no choice). */
    public function hasChoice(): bool
    {
        $usableOptionCount = 0;
        foreach ($this->options as $option) {
            if (($option['isUsableForStep'] ?? false) === true) {
                $usableOptionCount++;
            }
        }
        return $usableOptionCount >= 2;
    }

    /** @return int[] The ids of the options, in order */
    public function getOptionConnectionIds(): array
    {
        $connectionIds = [];
        foreach ($this->options as $option) {
            $connectionIds[] = (int)($option['connectionId'] ?? 0);
        }
        return $connectionIds;
    }

    /** The sentence the component sends for a pick. */
    public function buildPickSentence(int $connectionId, bool $rememberAsDefault): string
    {
        return $rememberAsDefault
            ? sprintf(self::PICKED_AND_REMEMBERED_SENTENCE, $connectionId, $this->capability)
            : sprintf(self::PICKED_SENTENCE, $connectionId);
    }

    /** A widget click whose sentence picks one of THIS picker's options. */
    public function isReactionToThisWidget(ConversationWidgetReaction $conversationWidgetReaction): bool
    {
        return $this->readAnswer($conversationWidgetReaction) !== null;
    }

    /** The pick a click sentence carries, when it names one of this picker's options; null otherwise. */
    public function readAnswer(ConversationWidgetReaction $conversationWidgetReaction): ?ConnectionPick
    {
        if (!$conversationWidgetReaction->isWidgetClickSignal()) {
            return null;
        }
        $connectionPick = static::readPickSentence($conversationWidgetReaction->text);
        if ($connectionPick === null || ($this->options !== [] && !in_array($connectionPick->connectionId, $this->getOptionConnectionIds(), true))) {
            return null;
        }
        $connectionPick->reactionIndexInConversation = $conversationWidgetReaction->indexInConversation;
        return $connectionPick;
    }

    /** The picker has no decline: the owner names another account in words instead. */
    public function isDeclined(ConversationWidgetReaction $conversationWidgetReaction): bool
    {
        return false;
    }

    /** The pick a sentence carries ({@see PICKED_SENTENCE_PATTERN}), or null for any other text. */
    public static function readPickSentence(string $sentence): ?ConnectionPick
    {
        if (preg_match(self::PICKED_SENTENCE_PATTERN, trim($sentence), $sentenceMatch) !== 1) {
            return null;
        }
        $connectionPick = new ConnectionPick();
        $connectionPick->connectionId = (int)$sentenceMatch[1];
        $connectionPick->rememberAsDefault = ($sentenceMatch[3] ?? '') !== '';
        $connectionPick->capability = $connectionPick->rememberAsDefault ? $sentenceMatch[3] : null;
        return $connectionPick;
    }

    /**
     * The turn the owner opened by picking with "always use this one": the platform makes the picked connection the
     * default of its capabilities right here, before the first model call ({@see AgentConnectionsService::rememberDefaultConnection()},
     * only the connection's owner may), and the returned signal says so. Null without such an unapplied pick on a
     * shown picker. Idempotent per turn: a pick with an applied-edit signal after it is not applied again.
     */
    public static function applyOwnerEditAtTurnOpen(AIConversation $conversation): ?string
    {
        $messages = isset($conversation->messages) ? $conversation->messages : null;
        if (!$messages instanceof AIConversationMessages || !isset($conversation->accountId)) {
            return null;
        }
        $connectionPick = static::findUnappliedRememberedPick($messages);
        if ($connectionPick === null || $connectionPick->capability === null) {
            return null;
        }
        try {
            /** @var AgentConnectionsService $agentConnectionsService */
            $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
            $agentConnection = $agentConnectionsService->rememberDefaultConnection($connectionPick->connectionId, $connectionPick->capability, (int)$conversation->accountId);
            if ($agentConnection !== null) {
                return sprintf(self::DEFAULT_REMEMBERED_SIGNAL, $agentConnection->getLabel(), $connectionPick->capability);
            }
        } catch (Throwable) {
            // the pick itself stands: the agent uses the picked connection for the step
        }
        return sprintf(self::DEFAULT_NOT_REMEMBERED_SIGNAL, '#' . $connectionPick->connectionId);
    }

    /**
     * The owner's newest reaction, when it is a remembered pick on a shown picker and no applied-edit signal follows
     * it; null otherwise. Pure.
     */
    public static function findUnappliedRememberedPick(AIConversationMessages $messages): ?ConnectionPick
    {
        $newestOwnerReaction = ConversationWidgetReaction::findNewestIn($messages);
        if ($newestOwnerReaction === null || !$newestOwnerReaction->isWidgetClickSignal()) {
            return null;
        }
        $connectionPick = null;
        foreach ($messages->buildShownWidgets()->getElements() as $shownConversationWidget) {
            if (!$shownConversationWidget->isOfType(self::WIDGET_TYPE)) {
                continue;
            }
            $connectionPickerWidget = $shownConversationWidget->buildWidget();
            if ($connectionPickerWidget instanceof self) {
                $connectionPick = $connectionPickerWidget->readAnswer($newestOwnerReaction) ?? $connectionPick;
            }
        }
        if ($connectionPick === null || !$connectionPick->rememberAsDefault) {
            return null;
        }
        $appliedSignal = $messages->findNewestSignalOfSources(AIConversationMessage::SIGNAL_SOURCES_OWNER_WIDGET_EDIT_APPLIED);
        if ($appliedSignal !== null && (int)($appliedSignal->indexInConversation ?? -1) > $newestOwnerReaction->indexInConversation) {
            return null;
        }
        return $connectionPick;
    }

    protected function getWidgetFields(): array
    {
        return static::withoutNullWidgetFields([
            'capability' => $this->capability,
            'neededLevel' => $this->neededLevel,
            'requestSummary' => $this->requestSummary,
            'options' => array_values(array_slice($this->options, 0, self::MAX_OPTIONS)),
        ]);
    }
}
