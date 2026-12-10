<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatButton;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatButtons;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionLimit;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionPermissionRefusalConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ShownConversationWidgets;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationTurnSignalsService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Services\AccountsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use Throwable;

/**
 * The agent's permission cards in Slack (since the permissions release). A step refused for a
 * permission reason in a chat thread leaves its refusal row in the conversation
 * ({@see ConnectionPermissionRefusalConversationWidget}); after the turn's answer is posted
 * ({@see AgentConnectionThreadRepliesService}) this service turns each new row into:
 * - a card in the thread: the reason, the chain of the three limits, the connection "for the agent" that may act
 *   there, and the buttons "Send from <that connection>", "Ask <owner>" (another person asked) and "Why?" (a link
 *   into the profile);
 * - for the owner's own refused step with no connection "for the agent" there: an EPHEMERAL offer only the owner sees
 *   ("shall I send it through your own account?", "Yes, through my account" / "No"), never a card for all.
 * The wording follows the kind of step ({@see ConnectionPermissionRefusalConversationWidget::isSendStep()}): only a
 * send (a mail, a chat post) says "send it" / "Send from"; every other step (a calendar entry, a contact, a file, a
 * draft) says "do it" / "Do it with" under its own `…Step…` text key.
 *
 * Every button carries `permission:<cardToken>:<option>` (the refusal row's random token, never an id); a click is
 * matched to its card row ({@see AgentConnectionThreadMessage::MARKER_PERMISSION_CARD}) and the refusal row it names,
 * and the token must match:
 * - {@see OPTION_USE_AGENT_CONNECTION} (only the person who asked): that person's message "send it from <connection>"
 *   starts the turn in their conversation;
 * - {@see OPTION_ASK_OWNER} (only the person who asked): the owner gets a direct message "Release <capability> for
 *   <place>?" with before, after, who approves, and "Release" / "Choose a level" (a link) / "No";
 * - {@see OPTION_RELEASE} / {@see OPTION_DECLINE} (only the owner): the release is applied through the settings
 *   service ({@see AgentConnectionPermissionSettingsService::setPlaceLevel()}) or declined; the direct message shows
 *   the outcome, the thread the outcome line, and the asker's conversation is told and continues;
 * - {@see OPTION_OWN_ACCOUNT_ONCE} (only the owner): the owner's own yes ("through my own account") starts the turn —
 *   the request of {@see AgentConnectionAccess::KIND_OWNER_REQUEST}, confirmed by direct message;
 * - {@see OPTION_DISMISS}: nothing changes.
 * A click of anyone else on an owner-only button answers only to them: "Only <owner> can do that." A card answers one
 * click: the first allowed click marks it answered ({@see AgentConnectionThreadMessage::MARKER_PERMISSION_CARD_ANSWERED});
 * a later click, and any click on a card older than {@see MAXIMUM_CARD_AGE_SECONDS}, changes nothing and says so only to
 * the person who clicked.
 */
class AgentConnectionChatPermissionCardsService
{
    public const string OPTION_USE_AGENT_CONNECTION = 'AGENT';
    public const string OPTION_ASK_OWNER = 'ASK_OWNER';
    public const string OPTION_RELEASE = 'RELEASE';
    public const string OPTION_DECLINE = 'NO';
    public const string OPTION_OWN_ACCOUNT_ONCE = 'OWN_ONCE';
    public const string OPTION_DISMISS = 'DISMISS';

    /** @var string[] The options only the connection's owner may click */
    public const array OWNER_ONLY_OPTIONS = [self::OPTION_RELEASE, self::OPTION_DECLINE, self::OPTION_OWN_ACCOUNT_ONCE];

    /** @var string[] Every option a card offers: each one answers the card */
    public const array CARD_OPTIONS = [self::OPTION_USE_AGENT_CONNECTION, self::OPTION_ASK_OWNER, self::OPTION_RELEASE, self::OPTION_DECLINE, self::OPTION_OWN_ACCOUNT_ONCE, self::OPTION_DISMISS];

    /** @var string[] The options only the person who asked may click */
    public const array ASKER_ONLY_OPTIONS = [self::OPTION_USE_AGENT_CONNECTION, self::OPTION_ASK_OWNER];

    /** @var string The signal to the asker's conversation after the owner released (`%1$s` owner, `%2$s` capability, `%3$s` connection, `%4$s` level) */
    public const string RELEASED_SIGNAL = '%1$s (the connection\'s owner) released %2$s of "%3$s" for this space at %4$s through the direct message. Repeat the refused step once, with the same arguments; say in one line that it goes on.';

    /** @var string The signal after the owner declined (`%1$s` owner) */
    public const string DECLINED_SIGNAL = '%1$s (the connection\'s owner) declined the release; nothing changed. Do not try the step through that connection again.';

    /** @var int How long a permission card answers a click (7 days); an older one says so and changes nothing */
    public const int MAXIMUM_CARD_AGE_SECONDS = 604800;

    /** @var int Characters of a mail's text the owner's direct message quotes */
    public const int MAXIMUM_QUOTED_CHARACTERS = 700;

    /**
     * Posts the card (or the owner-only offer) of every refusal row among `$messages` that has none yet in this
     * thread. Called after the turn's answer was posted. A failed post is recorded on the connection.
     *
     * @return int how many cards or offers were posted
     */
    public function postRefusalCardsOfMessages(AIConversationMessages $messages, AgentConnection $chatConnection, AgentConnectionThread $agentConnectionThread, SlackAgentConnectionAdapter $slackAdapter): int
    {
        $postedCards = 0;
        $refusalRows = [];
        foreach (ShownConversationWidgets::buildFor($messages)->getElements() as $shownConversationWidget) {
            if ($shownConversationWidget->isOfType(ConnectionPermissionRefusalConversationWidget::WIDGET_TYPE) && $shownConversationWidget->hostIndexInConversation !== null) {
                $refusalWidget = $shownConversationWidget->buildWidget();
                if ($refusalWidget instanceof ConnectionPermissionRefusalConversationWidget && preg_match('/^[0-9a-f]{32}$/', $refusalWidget->cardToken) === 1) {
                    $refusalRows[(int)$shownConversationWidget->hostIndexInConversation] = $refusalWidget;
                }
            }
        }
        if ($refusalRows === []) {
            return 0;
        }
        $postedIndexes = $this->findCardedMessageIndexes($chatConnection, $agentConnectionThread);
        foreach ($refusalRows as $messageIndex => $refusalWidget) {
            if (in_array($messageIndex, $postedIndexes, true)) {
                continue;
            }
            try {
                $postedCards += $this->postRefusalCard($refusalWidget, $messageIndex, $chatConnection, $agentConnectionThread, $slackAdapter);
            } catch (Throwable $postFailure) {
                // recorded on the connection (a revoked grant sets its status); the refusal itself stands in the answer
                $this->getAgentConnectionsService()->recordProviderCallFailure($chatConnection, $postFailure, 'permission card');
            }
        }
        return $postedCards;
    }

    /** The card or the owner-only offer of one refusal row; 1 when something was posted */
    protected function postRefusalCard(
        ConnectionPermissionRefusalConversationWidget $refusalWidget,
        int $messageIndex,
        AgentConnection $chatConnection,
        AgentConnectionThread $agentConnectionThread,
        SlackAgentConnectionAdapter $slackAdapter
    ): int {
        $channelId = (string)$agentConnectionThread->externalChannelId;
        $threadId = $agentConnectionThread->externalThreadId ?? null;
        $posted = 0;
        if ($refusalWidget->kind !== ConnectionPermissionRefusalConversationWidget::KIND_OWNER_REQUEST_OFFER
            && (!$refusalWidget->isAskedByOwner() || $refusalWidget->findAgentConnectionId() !== null)) {
            $sendResult = $slackAdapter->postBlocks($channelId, $threadId, $this->buildRefusalCardBlocks($refusalWidget), $this->buildRefusalTitle($refusalWidget));
            if ($sendResult->externalId !== '') {
                $this->recordCardMessage($chatConnection, $agentConnectionThread, $sendResult->externalId, $messageIndex, 'permission card');
                $posted = 1;
            }
        }
        if ($refusalWidget->offersOwnerRequest && $refusalWidget->isAskedByOwner()) {
            $ownerExternalUserId = $this->findLinkedExternalUserId($chatConnection, (int)$refusalWidget->ownerAccountId);
            if ($ownerExternalUserId !== null) {
                $offerMessageId = $slackAdapter->postEphemeralBlocks($channelId, $threadId, $ownerExternalUserId, $this->buildOwnerRequestOfferBlocks($refusalWidget), $this->buildOwnerRequestOfferText($refusalWidget));
                if ($offerMessageId !== '') {
                    $this->recordCardMessage($chatConnection, $agentConnectionThread, $offerMessageId, $messageIndex, 'permission offer');
                    $posted = 1;
                }
            }
        }
        return $posted;
    }

    /**
     * A click on a permission card's button (the option arrives as `P_<option>`). Null when the click names no
     * permission card of this connection (the caller answers it as unknown). Otherwise what happened.
     */
    public function answerPermissionButton(AgentConnection $chatConnection, AgentConnectionInbound $inbound, int $accountId): ?string
    {
        $optionKey = substr((string)$inbound->optionKey, strlen(SlackAgentConnectionAdapter::PERMISSION_OPTION_PREFIX));
        $cardMessage = $this->findCardMessage($chatConnection, (string)$inbound->messageId);
        if (!$cardMessage instanceof AgentConnectionThreadMessage || $cardMessage->conversationMessageIndex === null) {
            return null;
        }
        $refusalWidget = $this->findRefusalWidget((int)$cardMessage->aiConversationId, (int)$cardMessage->conversationMessageIndex);
        if (!$refusalWidget instanceof ConnectionPermissionRefusalConversationWidget || !hash_equals($refusalWidget->cardToken, (string)$inbound->approvalToken)) {
            return null;
        }
        $agentConnectionThread = $this->findThreadIgnoringRights((int)$cardMessage->agentConnectionThreadId);
        if (!$agentConnectionThread instanceof AgentConnectionThread) {
            return null;
        }
        if (in_array($optionKey, static::OWNER_ONLY_OPTIONS, true) && ($refusalWidget->ownerAccountId === null || $refusalWidget->ownerAccountId !== $accountId)) {
            $this->postEphemeral($chatConnection, $inbound, $this->text('permissions.slack.onlyOwner', 'Only %s can do that.', $this->describeOwner($refusalWidget)));
            return 'permission card: ' . $optionKey . ' refused (not the owner, account ' . $accountId . ')';
        }
        if (in_array($optionKey, static::ASKER_ONLY_OPTIONS, true) && $refusalWidget->askerAccountId !== $accountId) {
            $this->postEphemeral($chatConnection, $inbound, $this->text('permissions.slack.onlyAsker', 'This belongs to another person\'s request; mention me to start your own.'));
            return 'permission card: ' . $optionKey . ' refused (not the asker, account ' . $accountId . ')';
        }
        if ($this->isCardExpired($cardMessage)) {
            $this->postEphemeral($chatConnection, $inbound, $this->text('permissions.slack.cardExpired', 'This card is too old to act on. Nothing changed; ask me again in the thread.'));
            return 'permission card: ' . $optionKey . ' refused (card expired)';
        }
        if (in_array($optionKey, static::CARD_OPTIONS, true) && !$this->claimCardAnswer($cardMessage)) {
            $this->postEphemeral($chatConnection, $inbound, $this->text('permissions.slack.cardAnswered', 'This was answered already. Nothing changed.'));
            return 'permission card: ' . $optionKey . ' refused (answered already)';
        }
        return match ($optionKey) {
            static::OPTION_USE_AGENT_CONNECTION => $this->useAgentConnection($chatConnection, $inbound, $refusalWidget, $agentConnectionThread, $accountId),
            static::OPTION_ASK_OWNER => $this->askOwner($chatConnection, $inbound, $refusalWidget, $agentConnectionThread, (int)$cardMessage->conversationMessageIndex, $accountId),
            static::OPTION_RELEASE => $this->release($chatConnection, $inbound, $refusalWidget, $agentConnectionThread, $accountId),
            static::OPTION_DECLINE => $this->decline($chatConnection, $inbound, $refusalWidget, $agentConnectionThread, (int)$cardMessage->conversationMessageIndex),
            static::OPTION_OWN_ACCOUNT_ONCE => $this->useOwnAccountOnce($chatConnection, $inbound, $refusalWidget, $agentConnectionThread, $accountId),
            static::OPTION_DISMISS => $this->dismiss($chatConnection, $inbound, $refusalWidget),
            default => $this->answerUnknownOption($chatConnection, $inbound),
        };
    }

    /** "Send from <the agent's connection>": the asker's own message names that connection and starts the turn */
    protected function useAgentConnection(AgentConnection $chatConnection, AgentConnectionInbound $inbound, ConnectionPermissionRefusalConversationWidget $refusalWidget, AgentConnectionThread $agentConnectionThread, int $accountId): string
    {
        $agentConnectionId = $refusalWidget->findAgentConnectionId();
        if ($agentConnectionId === null) {
            return $this->answerUnknownOption($chatConnection, $inbound);
        }
        $agentConnectionName = (string)$refusalWidget->findAgentConnectionName();
        $this->getInboundService()->startTurnFromButton($chatConnection, $agentConnectionThread, $inbound, $accountId, $this->buildUseAgentConnectionMessage($refusalWidget));
        $this->replaceButtonsByOutcome($chatConnection, $inbound, $refusalWidget,
            $this->text('permissions.slack.chosenAgentConnection', '%1$s chose: from "%2$s".', $this->buildPersonMention($inbound), $agentConnectionName));
        return 'permission card: turn with the agent\'s connection ' . $agentConnectionId;
    }

    /** "Ask <owner>": the release request as a direct message to the owner; the thread hears that it was asked */
    protected function askOwner(AgentConnection $chatConnection, AgentConnectionInbound $inbound, ConnectionPermissionRefusalConversationWidget $refusalWidget, AgentConnectionThread $agentConnectionThread, int $messageIndex, int $accountId): string
    {
        $slackAdapter = $this->findSlackAdapter($chatConnection);
        $ownerExternalUserId = $refusalWidget->ownerAccountId !== null ? $this->findLinkedExternalUserId($chatConnection, $refusalWidget->ownerAccountId) : null;
        if ($slackAdapter === null || $ownerExternalUserId === null) {
            $this->postEphemeral($chatConnection, $inbound, $this->text('permissions.slack.ownerNotReachable', '%s has no linked Slack account here: ask them directly.', $this->describeOwner($refusalWidget)));
            return 'permission card: owner not reachable';
        }
        $sendResult = $slackAdapter->postBlocks(
            $ownerExternalUserId,
            null,
            $this->buildReleaseRequestBlocks($refusalWidget, $this->describeAccount($accountId), (string)$agentConnectionThread->externalChannelId),
            $this->buildReleaseRequestTitle($refusalWidget)
        );
        if ($sendResult->externalId !== '') {
            $this->recordCardMessage($chatConnection, $agentConnectionThread, $sendResult->externalId, $messageIndex, 'permission release request');
        }
        $this->postThreadLine($chatConnection, $agentConnectionThread, $this->text('permissions.slack.ownerAsked', 'I asked %s. As soon as they answer, I will report back here.', $this->describeOwner($refusalWidget)));
        $this->replaceButtonsByOutcome($chatConnection, $inbound, $refusalWidget,
            $this->text('permissions.slack.ownerAskedBy', '%1$s asked %2$s.', $this->buildPersonMention($inbound), $this->describeOwner($refusalWidget)));
        return 'permission card: release request sent to the owner';
    }

    /** "Release" in the owner's direct message: the release through the settings service, as the owner */
    protected function release(AgentConnection $chatConnection, AgentConnectionInbound $inbound, ConnectionPermissionRefusalConversationWidget $refusalWidget, AgentConnectionThread $agentConnectionThread, int $accountId): string
    {
        $agentConnection = $this->getAgentConnectionsService()->findIgnoringRights($refusalWidget->connectionId);
        if (!$agentConnection instanceof AgentConnection || $refusalWidget->placeAgentSpaceId === null || $refusalWidget->releaseLevel === null) {
            return $this->answerUnknownOption($chatConnection, $inbound);
        }
        $previousAccount = AuthService::instance()->getAccount();
        $ownerAccount = $this->findAccount($accountId);
        if ($ownerAccount instanceof Account) {
            AuthService::instance()->setAccount($ownerAccount);
        }
        try {
            $this->getSettingsService()->setPlaceLevel($agentConnection, $refusalWidget->placeAgentSpaceId, $refusalWidget->capability, $refusalWidget->releaseLevel, $accountId);
        } catch (AgentConnectionRefusedException $releaseRefused) {
            // the settings refused (a personal account above "with approval" in a space, an unknown level): only the
            // owner hears why, nothing changed
            $this->postEphemeral($chatConnection, $inbound, $releaseRefused->getMessage());
            return 'permission card: release refused: ' . $releaseRefused->getMessage();
        } finally {
            AuthService::instance()->setAccount($previousAccount);
        }
        $capabilityName = $this->describeCapability($refusalWidget->capability);
        $levelBefore = $this->describeLevel($refusalWidget->capability, $refusalWidget->findReleaseLevelBefore());
        $levelAfter = $this->describeLevel($refusalWidget->capability, $refusalWidget->releaseLevel);
        $this->replaceCardByOutcome($chatConnection, $inbound,
            $this->text('permissions.slack.releasedDirectMessage', 'Released. It is in the permission history; you can take it back there any time.'),
            $this->text('permissions.slack.releasedChange', '%1$s · %2$s: %3$s → %4$s', $capabilityName, (string)$refusalWidget->placeLabel, $levelBefore, $levelAfter));
        $this->postThreadLine($chatConnection, $agentConnectionThread, $this->text('permissions.slack.releasedThread', '%1$s released "%2$s" for %3$s (%4$s, %5$s). I will go on.',
            $this->describeOwner($refusalWidget), (string)$refusalWidget->connectionName, (string)$refusalWidget->placeLabel, $capabilityName, $levelAfter));
        $this->signalConversation((int)$agentConnectionThread->aiConversationId, sprintf(static::RELEASED_SIGNAL, $this->describeOwner($refusalWidget), $refusalWidget->capability, (string)$refusalWidget->connectionName, $refusalWidget->releaseLevel));
        return 'permission card: released ' . $refusalWidget->capability . ' at ' . $refusalWidget->releaseLevel . ' for space ' . $refusalWidget->placeAgentSpaceId;
    }

    /** "No" in the owner's direct message: nothing changes; the thread offers the agent's own connection when one may */
    protected function decline(AgentConnection $chatConnection, AgentConnectionInbound $inbound, ConnectionPermissionRefusalConversationWidget $refusalWidget, AgentConnectionThread $agentConnectionThread, int $messageIndex): string
    {
        $this->replaceCardByOutcome($chatConnection, $inbound, $this->text('permissions.slack.declinedDirectMessage', 'Declined. Nothing changed.'), null);
        $declinedLine = $this->text('permissions.slack.declinedThread', '%s declined.', $this->describeOwner($refusalWidget));
        $slackAdapter = $this->findSlackAdapter($chatConnection);
        if ($refusalWidget->findAgentConnectionId() !== null && $slackAdapter !== null) {
            $agentConnectionName = (string)$refusalWidget->findAgentConnectionName();
            $offerLine = $refusalWidget->isSendStep()
                ? $this->text('permissions.slack.declinedAgentOffer', 'I can send it from "%s". Shall I?', $agentConnectionName)
                : $this->text('permissions.slack.declinedAgentStepOffer', 'I can do it with "%s". Shall I?', $agentConnectionName);
            $blocks = [
                $this->buildSection('*' . SlackAgentConnectionAdapter::escapeText($declinedLine) . '* ' . SlackAgentConnectionAdapter::escapeText($offerLine)),
                $this->buildActions([
                    $this->buildButton($this->buildUseAgentConnectionButtonLabel($refusalWidget, $agentConnectionName), $refusalWidget, static::OPTION_USE_AGENT_CONNECTION, 'primary'),
                    $this->buildButton($this->text('permissions.slack.dismissButton', 'Leave it'), $refusalWidget, static::OPTION_DISMISS, null),
                ]),
            ];
            $sendResult = $slackAdapter->postBlocks((string)$agentConnectionThread->externalChannelId, $agentConnectionThread->externalThreadId ?? null, $blocks, $declinedLine);
            if ($sendResult->externalId !== '') {
                $this->recordCardMessage($chatConnection, $agentConnectionThread, $sendResult->externalId, $messageIndex, 'permission declined');
            }
        } else {
            $this->postThreadLine($chatConnection, $agentConnectionThread, $declinedLine);
        }
        $this->signalConversation((int)$agentConnectionThread->aiConversationId, sprintf(static::DECLINED_SIGNAL, $this->describeOwner($refusalWidget)));
        return 'permission card: release declined';
    }

    /** "Yes, through my account" of the owner-only offer: the owner's own message is the request and starts the turn */
    protected function useOwnAccountOnce(AgentConnection $chatConnection, AgentConnectionInbound $inbound, ConnectionPermissionRefusalConversationWidget $refusalWidget, AgentConnectionThread $agentConnectionThread, int $accountId): string
    {
        $this->getInboundService()->startTurnFromButton($chatConnection, $agentConnectionThread, $inbound, $accountId, $this->buildOwnAccountOnceMessage($refusalWidget));
        $this->postEphemeral($chatConnection, $inbound, $this->text('permissions.slack.ownAccountOnceStarted', 'On it: the confirmation comes to you as a direct message.'));
        return 'permission card: turn on the owner\'s request through connection ' . $refusalWidget->connectionId;
    }

    protected function dismiss(AgentConnection $chatConnection, AgentConnectionInbound $inbound, ConnectionPermissionRefusalConversationWidget $refusalWidget): string
    {
        $this->postEphemeral($chatConnection, $inbound, $refusalWidget->isSendStep()
            ? $this->text('permissions.slack.dismissed', 'Okay, nothing was sent.')
            : $this->text('permissions.slack.dismissedStep', 'Okay, nothing was done.'));
        return 'permission card: dismissed';
    }

    // --- the wording by the kind of step: a send (a mail, a chat post) says "send it", every other step "do it" ---

    /** The asker's message of "from the agent's connection": it names that connection and starts the turn */
    public function buildUseAgentConnectionMessage(ConnectionPermissionRefusalConversationWidget $refusalWidget): string
    {
        $agentConnectionName = (string)$refusalWidget->findAgentConnectionName();
        $agentConnectionId = (string)$refusalWidget->findAgentConnectionId();
        return $refusalWidget->isSendStep()
            ? $this->text('permissions.slack.useAgentConnectionMessage', 'Send it from "%1$s" (connection %2$s).', $agentConnectionName, $agentConnectionId)
            : $this->text('permissions.slack.useAgentConnectionStepMessage', 'Do it with "%1$s" (connection %2$s).', $agentConnectionName, $agentConnectionId);
    }

    /** The label of the button "from the agent's connection" */
    public function buildUseAgentConnectionButtonLabel(ConnectionPermissionRefusalConversationWidget $refusalWidget, string $agentConnectionName): string
    {
        return $refusalWidget->isSendStep()
            ? $this->text('permissions.slack.useAgentConnectionButton', 'Send from "%s"', $agentConnectionName)
            : $this->text('permissions.slack.useAgentConnectionStepButton', 'Do it with "%s"', $agentConnectionName);
    }

    /** The owner's own message of "Yes, through my account": it is the request and starts the turn */
    public function buildOwnAccountOnceMessage(ConnectionPermissionRefusalConversationWidget $refusalWidget): string
    {
        return $refusalWidget->isSendStep()
            ? $this->text('permissions.slack.ownAccountOnceMessage', 'Yes, send it through my own account (connection %s), only this once.', (string)$refusalWidget->connectionId)
            : $this->text('permissions.slack.ownAccountOnceStepMessage', 'Yes, do it through my own account (connection %s), only this once.', (string)$refusalWidget->connectionId);
    }

    protected function answerUnknownOption(AgentConnection $chatConnection, AgentConnectionInbound $inbound): string
    {
        $this->postEphemeral($chatConnection, $inbound, $this->text('permissions.slack.unknownButton', 'This button is not known (any more). Nothing changed.'));
        return 'permission card: unknown option';
    }

    // --- the blocks ---

    /**
     * The refusal card in the thread: the reason in one line, the chain of the three limits, the connection
     * "for the agent" that may act there, who releases it, and the buttons
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildRefusalCardBlocks(ConnectionPermissionRefusalConversationWidget $refusalWidget): array
    {
        $reasonLines = ['*' . SlackAgentConnectionAdapter::escapeText($this->buildRefusalTitle($refusalWidget)) . '*'];
        foreach ($refusalWidget->limits as $limit) {
            $reasonLines[] = SlackAgentConnectionAdapter::escapeText($this->describeLimitLine($refusalWidget, $limit));
        }
        $agentConnectionName = $refusalWidget->findAgentConnectionName();
        if ($agentConnectionName !== null) {
            $agentConnectionAddress = is_string($refusalWidget->agentConnection['address'] ?? null) ? (string)$refusalWidget->agentConnection['address'] : null;
            $reasonLines[] = SlackAgentConnectionAdapter::escapeText($agentConnectionAddress !== null
                ? $this->text('permissions.slack.agentConnectionMayWithAddress', 'From "%1$s" (%2$s) I may do it here.', $agentConnectionName, $agentConnectionAddress)
                : $this->text('permissions.slack.agentConnectionMay', 'From "%s" I may do it here.', $agentConnectionName));
        }
        $blocks = [$this->buildSection(implode("\n", $reasonLines))];
        if ($refusalWidget->ownerAccountId !== null && !$refusalWidget->isAskedByOwner()) {
            $blocks[] = $this->buildContext($this->text('permissions.slack.onlyOwnerReleases', 'Only %1$s can release it. Through this account I act only on %1$s\'s own request.', $this->describeOwner($refusalWidget)));
        }
        $buttons = [];
        if ($agentConnectionName !== null) {
            $buttons[] = $this->buildButton($this->buildUseAgentConnectionButtonLabel($refusalWidget, $agentConnectionName), $refusalWidget, static::OPTION_USE_AGENT_CONNECTION, 'primary');
        }
        if ($refusalWidget->ownerAccountId !== null && !$refusalWidget->isAskedByOwner()
            && $refusalWidget->stoppingLimitKind !== AgentConnectionPermissionLimit::KIND_APPLICATION_CEILING) {
            $buttons[] = $this->buildButton($this->text('permissions.slack.askOwnerButton', 'Ask %s', $this->describeOwner($refusalWidget)), $refusalWidget, static::OPTION_ASK_OWNER, null);
        }
        if (static::isLinkButtonUrl($refusalWidget->permissionLink)) {
            $buttons[] = $this->buildLinkButton($this->text('permissions.slack.whyButton', 'Why?'), (string)$refusalWidget->permissionLink);
        }
        if ($buttons !== []) {
            $blocks[] = $this->buildActions($buttons);
        }
        return $blocks;
    }

    /**
     * The owner's direct message: who wanted what, "Release <capability> for <place>?" with the connection,
     * before, after and who approves, what comes with it, and "Release" / "Choose a level" (a link) / "No", then how to
     * send just the one item through the account
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildReleaseRequestBlocks(ConnectionPermissionRefusalConversationWidget $refusalWidget, string $askerLabel, string $channelId): array
    {
        $channelMention = preg_match('/^[CG][A-Z0-9]{2,30}$/', $channelId) === 1 ? '<#' . $channelId . '>' : SlackAgentConnectionAdapter::escapeText((string)$refusalWidget->placeLabel);
        $introLine = SlackAgentConnectionAdapter::escapeText($this->text('permissions.slack.releaseRequestIntro', '%1$s wanted to use your account "%2$s" for %3$s in', $askerLabel, (string)$refusalWidget->connectionName, $this->describeCapability($refusalWidget->capability)))
            . ' ' . $channelMention . '. ' . SlackAgentConnectionAdapter::escapeText($this->text('permissions.slack.releaseRequestMissing', 'A release is missing for that.'));
        $approverRule = $refusalWidget->ownerAccountId !== null ? $this->getAgentConnectionsService()->findApproverRuleOfConnection($this->buildConnectionOfWidget($refusalWidget)) : AgentConnection::APPROVER_ASKER;
        $factLines = [
            '*' . SlackAgentConnectionAdapter::escapeText($this->buildReleaseRequestTitle($refusalWidget)) . '*',
            '*' . SlackAgentConnectionAdapter::escapeText($this->text('permissions.slack.factConnection', 'Connection')) . ':* ' . SlackAgentConnectionAdapter::escapeText((string)$refusalWidget->connectionName),
            '*' . SlackAgentConnectionAdapter::escapeText($this->text('permissions.slack.factBefore', 'Before')) . ':* ' . SlackAgentConnectionAdapter::escapeText($this->describeLevel($refusalWidget->capability, $refusalWidget->findReleaseLevelBefore())),
            '*' . SlackAgentConnectionAdapter::escapeText($this->text('permissions.slack.factAfter', 'After')) . ':* ' . SlackAgentConnectionAdapter::escapeText($this->describeLevel($refusalWidget->capability, (string)$refusalWidget->releaseLevel)),
            '*' . SlackAgentConnectionAdapter::escapeText($this->text('permissions.slack.factApprover', 'Who approves')) . ':* ' . SlackAgentConnectionAdapter::escapeText($approverRule === AgentConnection::APPROVER_OWNER
                ? $this->text('permissions.slack.approverOwner', 'you, for every step')
                : $this->text('permissions.slack.approverAsker', 'the person who asks')),
        ];
        $buttons = [
            $this->buildButton($this->text('permissions.slack.releaseButton', 'Release'), $refusalWidget, static::OPTION_RELEASE, 'primary'),
        ];
        if (static::isLinkButtonUrl($refusalWidget->permissionLink)) {
            $buttons[] = $this->buildLinkButton($this->text('permissions.slack.chooseLevelButton', 'Choose a level'), (string)$refusalWidget->permissionLink);
        }
        $buttons[] = $this->buildButton($this->text('permissions.slack.declineButton', 'No'), $refusalWidget, static::OPTION_DECLINE, 'danger');
        return [
            $this->buildSection($introLine),
            $this->buildSection(implode("\n", $factLines)),
            $this->buildContext($this->text('permissions.slack.releaseRequestConsequence', 'Everybody in %1$s can then have me use your account at this level, also in its Slack channels. Reading comes with it.', (string)$refusalWidget->placeLabel)),
            $this->buildActions($buttons),
            $this->buildContext($refusalWidget->isSendStep()
                ? $this->text('permissions.slack.releaseRequestOnlyOnce', 'Only this once? Ask me yourself in the channel to send it with your account. Your account stays closed then.')
                : $this->text('permissions.slack.releaseRequestOnlyOnceStep', 'Only this once? Ask me yourself in the channel to do it with your account. Your account stays closed then.')),
        ];
    }

    /**
     * The ephemeral offer to the owner alone: no connection may act here, "shall I send it through your own
     * account?" ("shall I do it …" for a step that sends nothing), with "Yes, through my account" and "No"
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildOwnerRequestOfferBlocks(ConnectionPermissionRefusalConversationWidget $refusalWidget): array
    {
        return [
            $this->buildSection(SlackAgentConnectionAdapter::escapeText($this->buildOwnerRequestOfferText($refusalWidget))),
            $this->buildActions([
                $this->buildButton($this->text('permissions.slack.ownAccountOnceButton', 'Yes, through my account'), $refusalWidget, static::OPTION_OWN_ACCOUNT_ONCE, 'primary'),
                $this->buildButton($this->text('permissions.slack.declineButton', 'No'), $refusalWidget, static::OPTION_DISMISS, null),
            ]),
        ];
    }

    /** The owner-only offer's question: "send it" for a send (and without a refusal at hand), "do it" for every other step */
    public function buildOwnerRequestOfferText(?ConnectionPermissionRefusalConversationWidget $refusalWidget = null): string
    {
        return $refusalWidget === null || $refusalWidget->isSendStep()
            ? $this->text('permissions.slack.ownerRequestOffer', 'Shall I send it through your own account? Only this one, the confirmation comes as a direct message.')
            : $this->text('permissions.slack.ownerRequestOfferStep', 'Shall I do it through your own account? Only this one step, the confirmation comes as a direct message.');
    }

    /**
     * The direct message card of a step on the owner's explicit request: "Send this one mail?" with from, to,
     * subject, attachments and the quoted text, the line that nothing else is released or read; a step that is no mail
     * keeps the generic lines. Escaped mrkdwn.
     */
    public function buildOwnerRequestCardMrkdwn(AgentStepConfirmation $agentStepConfirmation, ?string $channelId): string
    {
        $toolArguments = $agentStepConfirmation->getToolArguments();
        $cardLines = [];
        if ($channelId !== null && preg_match('/^[CG][A-Z0-9]{2,30}$/', $channelId) === 1) {
            $cardLines[] = SlackAgentConnectionAdapter::escapeText($this->text('permissions.slack.ownerRequestCardIntro', 'You asked me in')) . ' <#' . $channelId . '> '
                . SlackAgentConnectionAdapter::escapeText($this->text('permissions.slack.ownerRequestCardIntroEnd', 'to do this with your own account. Is it right?'));
        }
        $isMail = is_array($toolArguments['to'] ?? null) && is_string($toolArguments['subject'] ?? null);
        if (!$isMail) {
            $cardLines[] = '*' . SlackAgentConnectionAdapter::escapeText($this->text('permissions.slack.ownerRequestStepTitle', 'Do this one step?')) . '*';
            $cardLines[] = SlackAgentConnectionAdapter::escapeText(trim((string)($agentStepConfirmation->targetLine ?? '')));
            $consequenceLine = trim((string)($agentStepConfirmation->consequenceLine ?? ''));
            if ($consequenceLine !== '') {
                $cardLines[] = SlackAgentConnectionAdapter::escapeText($consequenceLine);
            }
        } else {
            $cardLines[] = '*' . SlackAgentConnectionAdapter::escapeText($this->text('permissions.slack.ownerRequestMailTitle', 'Send this one mail?')) . '*';
            $connectionReference = is_scalar($toolArguments['connection'] ?? null) ? trim((string)$toolArguments['connection']) : '';
            $mailConnection = ctype_digit($connectionReference) ? $this->getAgentConnectionsService()->findIgnoringRights((int)$connectionReference) : null;
            $fromAddress = is_string($toolArguments['fromAddress'] ?? null) && trim($toolArguments['fromAddress']) !== '' ? trim($toolArguments['fromAddress']) : ($mailConnection?->externalAddress ?? $mailConnection?->getLabel());
            if ($fromAddress !== null) {
                $cardLines[] = $this->buildFieldLine($this->text('permissions.slack.fieldFrom', 'From'), $fromAddress);
            }
            $recipients = array_values(array_filter(array_map('strval', array_merge((array)$toolArguments['to'], is_array($toolArguments['cc'] ?? null) ? $toolArguments['cc'] : [])), 'strlen'));
            $cardLines[] = $this->buildFieldLine($this->text('permissions.slack.fieldTo', 'To'), implode(', ', array_slice($recipients, 0, 10)));
            $cardLines[] = $this->buildFieldLine($this->text('permissions.slack.fieldSubject', 'Subject'), (string)$toolArguments['subject']);
            $fileNames = AgentConnectionChatStepCardsService::findFileNamesOfStep($agentStepConfirmation, $toolArguments);
            if ($fileNames !== []) {
                $safeFileNames = [];
                foreach ($fileNames as $fileName) {
                    $safeFileNames[] = UnsafeNameCharacters::escapeUnsafeNameCharacters($fileName);
                }
                $cardLines[] = $this->buildFieldLine($this->text('permissions.slack.fieldAttachment', 'Attachment'), implode(', ', $safeFileNames));
            }
            $bodyText = trim(is_string($toolArguments['bodyText'] ?? null) ? $toolArguments['bodyText'] : '');
            if ($bodyText !== '') {
                $quotedText = mb_strlen($bodyText) > static::MAXIMUM_QUOTED_CHARACTERS ? mb_substr($bodyText, 0, static::MAXIMUM_QUOTED_CHARACTERS) . ' […]' : $bodyText;
                foreach (explode("\n", $quotedText) as $quotedLine) {
                    $cardLines[] = '>' . SlackAgentConnectionAdapter::escapeText($quotedLine);
                }
            }
        }
        $cardLines[] = '_' . SlackAgentConnectionAdapter::escapeText($this->text('permissions.slack.ownerRequestOnlyThis', 'Only this one. No release for the channel, and I read nothing in your account.')) . '_';
        return implode("\n", $cardLines);
    }

    /** The notification text of the owner's direct message card: "Send this one mail?" or "Do this one step?" */
    public function buildOwnerRequestCardTitle(AgentStepConfirmation $agentStepConfirmation): string
    {
        $toolArguments = $agentStepConfirmation->getToolArguments();
        return is_array($toolArguments['to'] ?? null) && is_string($toolArguments['subject'] ?? null)
            ? $this->text('permissions.slack.ownerRequestMailTitle', 'Send this one mail?')
            : $this->text('permissions.slack.ownerRequestStepTitle', 'Do this one step?');
    }

    public function buildRefusalTitle(ConnectionPermissionRefusalConversationWidget $refusalWidget): string
    {
        return $this->text('permissions.slack.refusalTitle', '"%1$s" is not released for %2$s here (%3$s).', (string)$refusalWidget->connectionName, $this->describeCapability($refusalWidget->capability), (string)$refusalWidget->placeLabel);
    }

    public function buildReleaseRequestTitle(ConnectionPermissionRefusalConversationWidget $refusalWidget): string
    {
        return $this->text('permissions.slack.releaseRequestTitle', 'Release %1$s for %2$s?', $this->describeCapability($refusalWidget->capability), (string)$refusalWidget->placeLabel);
    }

    /** One limit of the chain: its name, its level and whether it is enough or stops */
    protected function describeLimitLine(ConnectionPermissionRefusalConversationWidget $refusalWidget, array $limit): string
    {
        $limitName = match ((string)($limit['kind'] ?? '')) {
            AgentConnectionPermissionLimit::KIND_CONNECTION_LEVEL => $this->text('permissions.limit.connectionLevel', 'Level of the connection'),
            AgentConnectionPermissionLimit::KIND_RELEASE => $this->text('permissions.limit.release', 'Release for %s', (string)$refusalWidget->placeLabel),
            default => $this->text('permissions.limit.applicationCeiling', 'Ceiling of the application'),
        };
        $verdict = ($limit['isEnough'] ?? true) === true ? $this->text('permissions.limit.enough', 'enough') : $this->text('permissions.limit.stops', 'stops');
        return (($limit['isEnough'] ?? true) === true ? '✓ ' : '✗ ') . $limitName . ': ' . $this->describeLevel($refusalWidget->capability, (string)($limit['level'] ?? 'OFF')) . ' · ' . $verdict;
    }

    public function describeCapability(string $capability): string
    {
        return $this->text('permissions.capability.' . $capability, strtolower($capability));
    }

    /** A level of a capability in the owner's words (`permissions.level.<CAPABILITY>.<LEVEL>`), "as the connection" for FOLLOWS */
    public function describeLevel(string $capability, string $level): string
    {
        if ($level === AgentConnectionPermissionChangesService::VALUE_FOLLOWS_CONNECTION || $level === AgentConnectionRelease::CEILING_AS_CONNECTION) {
            return $this->text('permissions.level.followsConnection', 'as the connection');
        }
        if ($level === AgentConnectionPermission::LEVEL_OFF) {
            return $this->text('permissions.level.notReleased', 'not released');
        }
        return $this->text('permissions.level.' . $capability . '.' . $level, AgentConnectionPermission::labelOfLevel($capability, $level));
    }

    /** @return array<string, mixed> */
    protected function buildButton(string $label, ConnectionPermissionRefusalConversationWidget $refusalWidget, string $optionKey, ?string $style): array
    {
        $chatButton = new AgentConnectionChatButton();
        $chatButton->label = $label;
        $chatButton->actionValue = 'permission:' . $refusalWidget->cardToken . ':' . $optionKey;
        $chatButton->style = $style;
        return SlackAgentConnectionAdapter::buildButtonElement($chatButton);
    }

    /** Slack opens only an absolute https link from a button; a relative settings path (no public base url) gets no button */
    public static function isLinkButtonUrl(?string $url): bool
    {
        return $url !== null && str_starts_with($url, 'https://');
    }

    /**
     * The buttons of the owner's direct message card of a step on his request: "Send" (the step card's
     * approve option), "View in the admin" (a link into the connection's profile, when there is a public https base)
     * and "No" (the step card's cancel option)
     */
    public function buildOwnerRequestCardButtons(string $cardToken, string $approveOption, string $cancelOption, ?string $adminLink): AgentConnectionChatButtons
    {
        $chatButtons = new AgentConnectionChatButtons();
        $approveButton = new AgentConnectionChatButton();
        $approveButton->label = $this->text('permissions.slack.ownerRequestSendButton', 'Send');
        $approveButton->actionValue = 'approval:' . $cardToken . ':' . $approveOption;
        $approveButton->style = 'primary';
        $chatButtons->add($approveButton);
        if (static::isLinkButtonUrl($adminLink)) {
            $linkButton = new AgentConnectionChatButton();
            $linkButton->label = $this->text('permissions.slack.ownerRequestAdminButton', 'View in the admin');
            $linkButton->url = $adminLink;
            $chatButtons->add($linkButton);
        }
        $cancelButton = new AgentConnectionChatButton();
        $cancelButton->label = $this->text('permissions.slack.declineButton', 'No');
        $cancelButton->actionValue = 'approval:' . $cardToken . ':' . $cancelOption;
        $chatButtons->add($cancelButton);
        return $chatButtons;
    }

    /** @return array<string, mixed> */
    protected function buildLinkButton(string $label, string $url): array
    {
        $chatButton = new AgentConnectionChatButton();
        $chatButton->label = $label;
        $chatButton->url = $url;
        return SlackAgentConnectionAdapter::buildButtonElement($chatButton);
    }

    /** @return array<string, mixed> */
    protected function buildSection(string $mrkdwn): array
    {
        return ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => mb_substr($mrkdwn, 0, 3000)]];
    }

    /** @return array<string, mixed> the line as an escaped context block */
    protected function buildContext(string $line): array
    {
        return ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => mb_substr(SlackAgentConnectionAdapter::escapeText($line), 0, 3000)]]];
    }

    /**
     * @param array<int, array<string, mixed>> $buttons
     * @return array<string, mixed>
     */
    protected function buildActions(array $buttons): array
    {
        return ['type' => 'actions', 'elements' => $buttons];
    }

    protected function buildFieldLine(string $label, string $value): string
    {
        return '*' . SlackAgentConnectionAdapter::escapeText($label) . ':* ' . SlackAgentConnectionAdapter::escapeText($value);
    }

    // --- outcomes ---

    /** The clicked card keeps its text; its buttons become one outcome line (`chat.update`) */
    protected function replaceButtonsByOutcome(AgentConnection $chatConnection, AgentConnectionInbound $inbound, ConnectionPermissionRefusalConversationWidget $refusalWidget, string $outcomeMrkdwn): void
    {
        $slackAdapter = $this->findSlackAdapter($chatConnection);
        if ($slackAdapter === null || $inbound->channelId === null || $inbound->messageId === null) {
            return;
        }
        $blocks = [];
        foreach ($this->buildRefusalCardBlocks($refusalWidget) as $block) {
            if (($block['type'] ?? '') !== 'actions') {
                $blocks[] = $block;
            }
        }
        $blocks[] = ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => mb_substr($outcomeMrkdwn, 0, 3000)]]];
        try {
            $slackAdapter->postBlocks((string)$inbound->channelId, null, $blocks, $this->buildRefusalTitle($refusalWidget), (string)$inbound->messageId);
        } catch (Throwable $updateFailure) {
            // recorded on the connection; the outcome stands, only the card still shows its buttons
            $this->getAgentConnectionsService()->recordProviderCallFailure($chatConnection, $updateFailure, 'permission card update');
        }
    }

    /** The owner's direct message becomes its outcome: one line and, when given, the change as a context line */
    protected function replaceCardByOutcome(AgentConnection $chatConnection, AgentConnectionInbound $inbound, string $outcomeLine, ?string $changeLine): void
    {
        $slackAdapter = $this->findSlackAdapter($chatConnection);
        if ($slackAdapter === null || $inbound->channelId === null || $inbound->messageId === null) {
            return;
        }
        $blocks = [$this->buildSection(SlackAgentConnectionAdapter::escapeText($outcomeLine))];
        if ($changeLine !== null) {
            $blocks[] = $this->buildContext($changeLine);
        }
        try {
            $slackAdapter->postBlocks((string)$inbound->channelId, null, $blocks, $outcomeLine, (string)$inbound->messageId);
        } catch (Throwable $updateFailure) {
            $this->getAgentConnectionsService()->recordProviderCallFailure($chatConnection, $updateFailure, 'permission request update');
        }
    }

    protected function postThreadLine(AgentConnection $chatConnection, AgentConnectionThread $agentConnectionThread, string $line): void
    {
        $slackAdapter = $this->findSlackAdapter($chatConnection);
        if ($slackAdapter === null) {
            return;
        }
        try {
            $slackAdapter->postBlocks((string)$agentConnectionThread->externalChannelId, $agentConnectionThread->externalThreadId ?? null, [$this->buildSection(SlackAgentConnectionAdapter::escapeText($line))], $line);
        } catch (Throwable $postFailure) {
            $this->getAgentConnectionsService()->recordProviderCallFailure($chatConnection, $postFailure, 'permission outcome line');
        }
    }

    protected function postEphemeral(AgentConnection $chatConnection, AgentConnectionInbound $inbound, string $line): void
    {
        $slackAdapter = $this->findSlackAdapter($chatConnection);
        if ($slackAdapter === null || $inbound->externalUserId === null || $inbound->channelId === null) {
            return;
        }
        try {
            $slackAdapter->postEphemeralLine((string)$inbound->channelId, $inbound->threadId, $inbound->externalUserId, $line);
        } catch (Throwable $postFailure) {
            $this->getAgentConnectionsService()->recordProviderCallFailure($chatConnection, $postFailure, 'permission card line');
        }
    }

    /** The asker's conversation hears the owner's answer and continues; its answer goes into the thread */
    protected function signalConversation(int $aiConversationId, string $signalText): void
    {
        $this->getChatStepCardsService()->beforeStepAnswer($aiConversationId);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $conversation = AIConversation::getService()->find($aiConversationId, false);
            if (!$conversation instanceof AIConversation) {
                return;
            }
            /** @var AIConversationTurnSignalsService $turnSignalsService */
            $turnSignalsService = DDDService::instance()->getService(AIConversationTurnSignalsService::class);
            $turnSignalsService->injectSignal($conversation, $signalText, AIConversationMessage::SIGNAL_SOURCE_CONNECTION_APPROVAL);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    // --- reads and the trace ---

    /** The trace row of a posted card, offer or request: the conversation's refusal row it belongs to */
    protected function recordCardMessage(AgentConnection $chatConnection, AgentConnectionThread $agentConnectionThread, string $messageId, int $messageIndex, string $title): void
    {
        $cardMessage = AgentConnectionThreadMessage::newInstance();
        $cardMessage->agentConnectionId = (int)$chatConnection->id;
        $cardMessage->agentConnectionThreadId = (int)$agentConnectionThread->id;
        $cardMessage->aiConversationId = (int)$agentConnectionThread->aiConversationId;
        $cardMessage->externalMessageId = $messageId;
        $cardMessage->marker = AgentConnectionThreadMessage::MARKER_PERMISSION_CARD;
        $cardMessage->decidedBy = AgentConnectionThreadMessage::DECIDED_BY_SETTINGS;
        $cardMessage->conversationMessageIndex = $messageIndex;
        $cardMessage->text = $title;
        $cardMessage->postedAt = new DateTime();
        $this->getThreadMessagesService()->persistMessage($cardMessage);
    }

    /** Marks the card answered; false when another click did so first */
    protected function claimCardAnswer(AgentConnectionThreadMessage $cardMessage): bool
    {
        return $this->getThreadMessagesService()->claimPermissionCardAnswer($cardMessage);
    }

    /** Whether the card was posted longer ago than {@see MAXIMUM_CARD_AGE_SECONDS} (a card without its time counts as old) */
    protected function isCardExpired(AgentConnectionThreadMessage $cardMessage): bool
    {
        $postedAt = $cardMessage->postedAt ?? null;
        return $postedAt === null || time() - $postedAt->getTimestamp() > static::MAXIMUM_CARD_AGE_SECONDS;
    }

    /** @return int[] the refusal rows of the thread's conversation that have a card (or an offer) already */
    protected function findCardedMessageIndexes(AgentConnection $chatConnection, AgentConnectionThread $agentConnectionThread): array
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreadMessages::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionThreadId = :threadId")->setParameter('threadId', (int)$agentConnectionThread->id)
                ->andWhere("$alias.marker IN (:markers)")->setParameter('markers', AgentConnectionThreadMessage::PERMISSION_CARD_MARKERS)
                ->orderBy("$alias.id", 'DESC')->setMaxResults(200);
            $cardMessages = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $cardedIndexes = [];
        foreach ($cardMessages?->getElements() ?? [] as $cardMessage) {
            if ($cardMessage->conversationMessageIndex !== null) {
                $cardedIndexes[] = (int)$cardMessage->conversationMessageIndex;
            }
        }
        return $cardedIndexes;
    }

    /** The trace row of the permission card posted as `$messageId` on the connection (any channel: a direct message too) */
    protected function findCardMessage(AgentConnection $chatConnection, string $messageId): ?AgentConnectionThreadMessage
    {
        if ($messageId === '') {
            return null;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreadMessages::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$chatConnection->id)
                ->andWhere("$alias.externalMessageId = :messageId")->setParameter('messageId', $messageId)
                ->andWhere("$alias.marker IN (:markers)")->setParameter('markers', AgentConnectionThreadMessage::PERMISSION_CARD_MARKERS)
                ->orderBy("$alias.id", 'DESC')->setMaxResults(1);
            $cardMessage = $repository->find($queryBuilder, false)?->first();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $cardMessage instanceof AgentConnectionThreadMessage ? $cardMessage : null;
    }

    /** The refusal row at `$messageIndex` of the conversation, read without rights (the click's account is checked after) */
    protected function findRefusalWidget(int $aiConversationId, int $messageIndex): ?ConnectionPermissionRefusalConversationWidget
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $conversation = AIConversation::getService()->find($aiConversationId, false);
            /** @var AIConversationMessagesService $aIConversationMessagesService */
            $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
            $widgetRows = $conversation instanceof AIConversation ? $aIConversationMessagesService->findWidgetAndReactionRows($conversation) : null;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if ($widgetRows === null) {
            return null;
        }
        foreach (ShownConversationWidgets::buildFor($widgetRows)->getElements() as $shownConversationWidget) {
            if ($shownConversationWidget->hostIndexInConversation === $messageIndex && $shownConversationWidget->isOfType(ConnectionPermissionRefusalConversationWidget::WIDGET_TYPE)) {
                $refusalWidget = $shownConversationWidget->buildWidget();
                return $refusalWidget instanceof ConnectionPermissionRefusalConversationWidget ? $refusalWidget : null;
            }
        }
        return null;
    }

    /** The chat user linked to `$accountId` on the chat connection; null when the person has no verified link */
    protected function findLinkedExternalUserId(AgentConnection $chatConnection, int $accountId): ?string
    {
        foreach ($this->getAgentConnectionsService()->findAccountLinksOfConnection($chatConnection)->getElements() as $accountLink) {
            if ($accountLink->accountId !== null && (int)$accountLink->accountId === $accountId && $accountLink->verifiedAt !== null
                && ($accountLink->externalUserId ?? '') !== '') {
                return (string)$accountLink->externalUserId;
            }
        }
        return null;
    }

    /** The clicking person as Slack shows them (`<@U…>`), else the neutral owner label */
    protected function buildPersonMention(AgentConnectionInbound $inbound): string
    {
        return $inbound->externalUserId !== null && preg_match('/^[UW][A-Z0-9]{2,30}$/', $inbound->externalUserId) === 1 ? '<@' . $inbound->externalUserId . '>' : $this->text('permissions.slack.someone', 'someone');
    }

    protected function describeOwner(ConnectionPermissionRefusalConversationWidget $refusalWidget): string
    {
        return $refusalWidget->ownerLabel ?? ($refusalWidget->ownerAccountId !== null ? $this->describeAccount($refusalWidget->ownerAccountId) : $this->text('permissions.slack.ownerFallback', 'the owner'));
    }

    protected function describeAccount(int $accountId): string
    {
        return $this->getAgentConnectionsService()->describeAccount($accountId);
    }

    /** A connection of the refusal's facts (its owner), for the approver rule; the stored row when it is there */
    protected function buildConnectionOfWidget(ConnectionPermissionRefusalConversationWidget $refusalWidget): AgentConnection
    {
        $agentConnection = $this->getAgentConnectionsService()->findIgnoringRights($refusalWidget->connectionId);
        if ($agentConnection instanceof AgentConnection) {
            return $agentConnection;
        }
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = $refusalWidget->connectionId;
        $agentConnection->accountId = $refusalWidget->ownerAccountId;
        return $agentConnection;
    }

    protected function text(string $textKey, string $englishText, string ...$values): string
    {
        return $this->getAgentConnectionsService()->getOwnerFacingText($textKey, $englishText, ...$values);
    }

    protected function findThreadIgnoringRights(int $agentConnectionThreadId): ?AgentConnectionThread
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionThread = AgentConnectionThread::getService()->find($agentConnectionThreadId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentConnectionThread instanceof AgentConnectionThread ? $agentConnectionThread : null;
    }

    protected function findAccount(int $accountId): ?Account
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            /** @var AccountsService $accountsService */
            $accountsService = Account::getService();
            $account = $accountsService->find($accountId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $account instanceof Account ? $account : null;
    }

    protected function findSlackAdapter(AgentConnection $chatConnection): ?SlackAgentConnectionAdapter
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $chatAdapter = $agentConnectionAdaptersService->getAdapterOfConnection($chatConnection);
        return $chatAdapter instanceof SlackAgentConnectionAdapter ? $chatAdapter : null;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }

    protected function getSettingsService(): AgentConnectionPermissionSettingsService
    {
        /** @var AgentConnectionPermissionSettingsService $settingsService */
        $settingsService = DDDService::instance()->getService(AgentConnectionPermissionSettingsService::class);
        return $settingsService;
    }

    protected function getInboundService(): AgentConnectionInboundService
    {
        /** @var AgentConnectionInboundService $inboundService */
        $inboundService = DDDService::instance()->getService(AgentConnectionInboundService::class);
        return $inboundService;
    }

    protected function getChatStepCardsService(): AgentConnectionChatStepCardsService
    {
        /** @var AgentConnectionChatStepCardsService $chatStepCardsService */
        $chatStepCardsService = DDDService::instance()->getService(AgentConnectionChatStepCardsService::class);
        return $chatStepCardsService;
    }

    protected function getThreadMessagesService(): AgentConnectionThreadMessagesService
    {
        /** @var AgentConnectionThreadMessagesService $threadMessagesService */
        $threadMessagesService = DDDService::instance()->getService(AgentConnectionThreadMessagesService::class);
        return $threadMessagesService;
    }
}
