<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionSettingsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Services\DDDService;

/**
 * "Change the release" (since the permissions release): the agent's proposal to release one capability of the owner's
 * connection to one place at one level, with before and after, who approves a step there, what comes with the level,
 * how to take it back, and the consent line. Written by `proposeConnectionPermission` only, in the connection owner's
 * own conversation, never by the model; the agent never changes a permission itself.
 *
 * The owner's "Release" arrives as a FRONTEND_WIDGET_CLICK signal naming the wire name, the capability, the level, the
 * space and the connection ({@see APPROVED_SENTENCE}); before the first model call of that turn the platform applies
 * exactly that release through the settings service
 * ({@see AgentConnectionPermissionSettingsService::setPlaceLevel()}, {@see applyOwnerEditAtTurnOpen()}) — only when the
 * conversation's account owns the connection — and a signal tells the model what was applied. "No" is
 * {@see DECLINED_SENTENCE}. The sentences are a stored contract pinned by
 * `connection-release-approval-widget-contract.json`; never reword them.
 */
class ConnectionReleaseApprovalConversationWidget extends ConversationWidget implements AnswerableConversationWidget
{
    public const string WIDGET_TYPE = 'ConnectionReleaseApproval';

    public const bool AWAITS_OWNER_INPUT = true;

    public const string OWNER_CONTROL = 'buttons (release, no)';

    public const string SUMMARY = 'The proposal to release one capability of the owner\'s connection to a place: before and after, who approves, what comes with it, how to take it back.';

    public const string WHEN_TO_USE = 'Written by proposeConnectionPermission only, for the connection\'s owner. The owner\'s click arrives as a signal naming the wire name; the platform applies the release before you are asked and tells you so: then repeat the refused step.';

    public const bool IS_WRITTEN_BY_TOOLS_ONLY = true;

    /** @var string The owner's yes (`%1$s` capability, `%2$s` level, `%3$d` space, `%4$d` connection). A stored contract. */
    public const string APPROVED_SENTENCE = 'User approved the release of %1$s at %2$s for the space %3$d of connection %4$d on the ConnectionReleaseApproval widget.';

    /** @var string The owner's no (`%d` connection). A stored contract. */
    public const string DECLINED_SENTENCE = 'User declined the release of connection %d on the ConnectionReleaseApproval widget.';

    public const string APPROVED_SENTENCE_PATTERN = '/^User approved the release of ([A-Z_]+) at ([A-Z_]+) for the space (\d+) of connection (\d+) on the ConnectionReleaseApproval widget\.$/';

    public const string DECLINED_SENTENCE_PATTERN = '/^User declined the release of connection (\d+) on the ConnectionReleaseApproval widget\.$/';

    /** @var string The signal after the platform applied the release (`%1$s` capability, `%2$s` connection, `%3$s` place, `%4$s` level) */
    public const string APPLIED_SIGNAL = 'The owner released %1$s of the connection "%2$s" to %3$s at %4$s; it holds now. Repeat the refused step once, with the same arguments.';

    /** @var string The signal when the release was not applied (`%1$s` the reason) */
    public const string NOT_APPLIED_SIGNAL = 'The release was NOT applied: %1$s Nothing changed; tell the owner in one line.';

    public int $connectionId = 0;

    public ?string $connectionName = null;

    public ?string $connectionAddress = null;

    public ?string $provider = null;

    public string $capability = '';

    /** @var int The space the release is for */
    public int $placeAgentSpaceId = 0;

    public ?string $placeLabel = null;

    /** @var string|null Who works in the place ("all 7 admins, also in 9 Slack channels"), from the host */
    public ?string $audienceLabel = null;

    /** @var string The release of the place now: OFF, a level, or FOLLOWS_CONNECTION */
    public string $levelBefore = 'OFF';

    /** @var string The release the click applies: a level, or FOLLOWS_CONNECTION */
    public string $levelAfter = '';

    /** @var string|null Who approves a step there: OWNER or ASKER */
    public ?string $approverRule = null;

    /** @var string|null The approver as people know them (the owner's name for OWNER) */
    public ?string $approverLabel = null;

    public static function forRelease(AgentConnection $agentConnection, string $capability, int $agentSpaceId, string $levelBefore, string $levelAfter): static
    {
        $releaseWidget = new static();
        $releaseWidget->connectionId = (int)$agentConnection->id;
        $releaseWidget->connectionName = $agentConnection->getLabel();
        $releaseWidget->connectionAddress = $agentConnection->externalAddress ?? null;
        $releaseWidget->provider = $agentConnection->provider ?? null;
        $releaseWidget->capability = $capability;
        $releaseWidget->placeAgentSpaceId = $agentSpaceId;
        $releaseWidget->levelBefore = $levelBefore;
        $releaseWidget->levelAfter = $levelAfter;
        return $releaseWidget;
    }

    public function buildApprovedSentence(): string
    {
        return sprintf(self::APPROVED_SENTENCE, $this->capability, $this->levelAfter, $this->placeAgentSpaceId, $this->connectionId);
    }

    public function buildDeclinedSentence(): string
    {
        return sprintf(self::DECLINED_SENTENCE, $this->connectionId);
    }

    public function isReactionToThisWidget(ConversationWidgetReaction $conversationWidgetReaction): bool
    {
        return $this->readAnswer($conversationWidgetReaction) !== null;
    }

    /** The decision a click carries when it names THIS proposal (its connection; a yes also its capability, level and space) */
    public function readAnswer(ConversationWidgetReaction $conversationWidgetReaction): ?ConnectionReleaseDecision
    {
        if (!$conversationWidgetReaction->isWidgetClickSignal()) {
            return null;
        }
        $sentence = trim($conversationWidgetReaction->text);
        $releaseDecision = new ConnectionReleaseDecision();
        $releaseDecision->reactionIndexInConversation = $conversationWidgetReaction->indexInConversation;
        if (preg_match(self::APPROVED_SENTENCE_PATTERN, $sentence, $approvedMatch) === 1) {
            if ($approvedMatch[1] !== $this->capability || $approvedMatch[2] !== $this->levelAfter || (int)$approvedMatch[3] !== $this->placeAgentSpaceId
                || (int)$approvedMatch[4] !== $this->connectionId) {
                return null;
            }
            $releaseDecision->isApproved = true;
        } elseif (preg_match(self::DECLINED_SENTENCE_PATTERN, $sentence, $declinedMatch) === 1) {
            if ((int)$declinedMatch[1] !== $this->connectionId) {
                return null;
            }
        } else {
            return null;
        }
        $releaseDecision->connectionId = $this->connectionId;
        $releaseDecision->capability = $this->capability;
        $releaseDecision->level = $this->levelAfter;
        $releaseDecision->agentSpaceId = $this->placeAgentSpaceId;
        return $releaseDecision;
    }

    public function isDeclined(ConversationWidgetReaction $conversationWidgetReaction): bool
    {
        $releaseDecision = $this->readAnswer($conversationWidgetReaction);
        return $releaseDecision !== null && !$releaseDecision->isApproved;
    }

    /**
     * The turn the owner opened with "Release": the platform applies exactly the shown release through the settings
     * service, only when the conversation's account owns the connection, before the first model call. Null without
     * such an unapplied yes. Idempotent per turn (an applied-edit signal after the click).
     */
    public static function applyOwnerEditAtTurnOpen(AIConversation $conversation): ?string
    {
        $messages = isset($conversation->messages) ? $conversation->messages : null;
        if (!$messages instanceof AIConversationMessages || !isset($conversation->accountId)) {
            return null;
        }
        $releaseDecision = static::findUnappliedApproval($messages);
        if ($releaseDecision === null) {
            return null;
        }
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        $agentConnection = $agentConnectionsService->findIgnoringRights($releaseDecision->connectionId);
        if (!$agentConnection instanceof AgentConnection) {
            return sprintf(self::NOT_APPLIED_SIGNAL, 'the connection no longer exists.');
        }
        if ($agentConnection->isAgentOwned() || $agentConnection->accountId === null || (int)$agentConnection->accountId !== (int)$conversation->accountId) {
            return sprintf(self::NOT_APPLIED_SIGNAL, 'only the connection\'s owner releases it.');
        }
        /** @var AgentConnectionPermissionSettingsService $settingsService */
        $settingsService = DDDService::instance()->getService(AgentConnectionPermissionSettingsService::class);
        try {
            $settingsService->setPlaceLevel($agentConnection, $releaseDecision->agentSpaceId, $releaseDecision->capability, $releaseDecision->level, (int)$conversation->accountId);
        } catch (AgentConnectionRefusedException $releaseRefused) {
            // the settings refused (a personal account above "with approval" in a space): the reason goes to the model
            return sprintf(self::NOT_APPLIED_SIGNAL, $releaseRefused->getMessage());
        }
        return sprintf(
            self::APPLIED_SIGNAL,
            $releaseDecision->capability,
            $agentConnection->getLabel(),
            $agentConnectionsService->describeAgentSpace($releaseDecision->agentSpaceId),
            $releaseDecision->level
        );
    }

    /** The owner's newest reaction when it approves a shown proposal and no applied-edit signal follows it; pure */
    public static function findUnappliedApproval(AIConversationMessages $messages): ?ConnectionReleaseDecision
    {
        $newestOwnerReaction = ConversationWidgetReaction::findNewestIn($messages);
        if ($newestOwnerReaction === null || !$newestOwnerReaction->isWidgetClickSignal()) {
            return null;
        }
        $releaseDecision = null;
        foreach ($messages->buildShownWidgets()->getElements() as $shownConversationWidget) {
            if (!$shownConversationWidget->isOfType(self::WIDGET_TYPE)) {
                continue;
            }
            $releaseWidget = $shownConversationWidget->buildWidget();
            if ($releaseWidget instanceof self) {
                $releaseDecision = $releaseWidget->readAnswer($newestOwnerReaction) ?? $releaseDecision;
            }
        }
        if ($releaseDecision === null || !$releaseDecision->isApproved) {
            return null;
        }
        $appliedSignal = $messages->findNewestSignalOfSources(AIConversationMessage::SIGNAL_SOURCES_OWNER_WIDGET_EDIT_APPLIED);
        if ($appliedSignal !== null && (int)($appliedSignal->indexInConversation ?? -1) > $newestOwnerReaction->indexInConversation) {
            return null;
        }
        return $releaseDecision;
    }

    protected function getWidgetFields(): array
    {
        return static::withoutNullWidgetFields([
            'connectionId' => $this->connectionId,
            'connectionName' => $this->connectionName,
            'connectionAddress' => $this->connectionAddress,
            'provider' => $this->provider,
            'capability' => $this->capability,
            'placeAgentSpaceId' => $this->placeAgentSpaceId,
            'placeLabel' => $this->placeLabel,
            'audienceLabel' => $this->audienceLabel,
            'levelBefore' => $this->levelBefore,
            'levelAfter' => $this->levelAfter,
            'approverRule' => $this->approverRule,
            'approverLabel' => $this->approverLabel,
        ]);
    }
}
