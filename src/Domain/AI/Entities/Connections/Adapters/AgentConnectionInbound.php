<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One inbound event an adapter verified and parsed: a Slack message or mention, a button, a new mail. Its text is written by others and stays data until the core decides who speaks.
 */
class AgentConnectionInbound extends ValueObject
{
    public const string KIND_MESSAGE = 'MESSAGE';
    public const string KIND_MENTION = 'MENTION';
    public const string KIND_DIRECT_MESSAGE = 'DIRECT_MESSAGE';
    public const string KIND_BUTTON = 'BUTTON';
    public const string KIND_NEW_MAIL = 'NEW_MAIL';
    /** @var string A provider handshake (Slack url_verification): answered by the controller, nothing else happens */
    public const string KIND_HANDSHAKE = 'HANDSHAKE';
    /** @var string Nothing the core handles (a bot's own message, an edit) */
    public const string KIND_IGNORED = 'IGNORED';
    /**
     * @var string A change of the workspace's channels the admin screens follow (`workspaceChange`): someone joined or
     * left a channel, a channel was created, renamed, archived or unarchived. Never a conversation (since 0.32.0)
     */
    public const string KIND_WORKSPACE_CHANGE = 'WORKSPACE_CHANGE';

    /** @var string `member_joined_channel`: `externalUserId` joined `channelId` */
    public const string WORKSPACE_CHANGE_MEMBER_JOINED = 'MEMBER_JOINED';
    /** @var string `member_left_channel`: `externalUserId` left `channelId` */
    public const string WORKSPACE_CHANGE_MEMBER_LEFT = 'MEMBER_LEFT';
    /** @var string `channel_created`, `channel_rename`, `group_rename`: names and the channel list changed */
    public const string WORKSPACE_CHANGE_CHANNEL_CHANGED = 'CHANNEL_CHANGED';
    /** @var string `channel_archive`, `group_archive` */
    public const string WORKSPACE_CHANGE_CHANNEL_ARCHIVED = 'CHANNEL_ARCHIVED';
    /** @var string `channel_unarchive`, `group_unarchive` */
    public const string WORKSPACE_CHANGE_CHANNEL_UNARCHIVED = 'CHANNEL_UNARCHIVED';

    /**
     * @var string IGNORED: the agent's own message (its user, its app or bot) or a post without a person (a `bot_message`,
     * a `bot_id` without a `user`, a bot's own bot user); a person's post through another app is read, never this
     */
    public const string IGNORED_BOT_MESSAGE = 'BOT_MESSAGE';
    /**
     * @var string IGNORED (until 0.40.1): a message with a `bot_id` that names a person as its author through another
     * app. Since 0.40.2 such a message is read as the person's message and never dropped; the constant stays only so
     * that drop records written by 0.40.1 still read (as a warning)
     */
    public const string IGNORED_BOT_MESSAGE_WITH_PERSON = 'BOT_MESSAGE_WITH_PERSON';
    /** @var string IGNORED: a message of a subtype (an edit, a join note, a deletion); `providerEventType` names it */
    public const string IGNORED_SUBTYPE = 'SUBTYPE';
    /** @var string IGNORED: an event without a user id */
    public const string IGNORED_NO_USER = 'NO_USER';
    /** @var string IGNORED: a workspace change without a channel id */
    public const string IGNORED_NO_CHANNEL = 'NO_CHANNEL';
    /** @var string IGNORED: an event type the core does not handle (a message outside a thread, not to the bot) */
    public const string IGNORED_EVENT_TYPE_NOT_HANDLED = 'EVENT_TYPE_NOT_HANDLED';
    /** @var string IGNORED: a payload type the adapter does not handle, or a button that is no approval */
    public const string IGNORED_PAYLOAD_TYPE_NOT_HANDLED = 'PAYLOAD_TYPE_NOT_HANDLED';

    public string $kind = self::KIND_IGNORED;
    /**
     * @var string The provider's name of the event (`app_mention`, `message`, `message:message_changed`,
     * `block_actions`): for the log of dropped events, never content
     */
    public string $providerEventType = '';
    /** @var string|null KIND_IGNORED: why (IGNORED_*); null for an event the core handles */
    public ?string $ignoredReason = null;
    /** @var string The provider's id of the delivery, for the dedup */
    public string $providerEventId = '';
    /** @var string|null The provider's id of the account the event belongs to (Slack team id, the mailbox) */
    public ?string $externalAccountId = null;
    /** @var string|null The provider's id of the app the delivery was sent to (Slack `api_app_id`): for the log of dropped events */
    public ?string $providerAppId = null;
    /**
     * @var bool The event was written by the agent itself or by a bot without a person (also on the message an edit or a
     * deletion names): its drop is level `debug` (listed, no issues log warning). A person's post through another app
     * is not (`SlackAgentConnectionAdapter::isEventAuthoredByBotOrAgent()`)
     */
    public bool $isAuthoredByBotOrAgent = false;
    /** @var bool The event carries a `bot_id` (posted through an app: by a bot, or with a person's user token) */
    public bool $hasBotId = false;
    /** @var string|null The app the event was posted through (Slack `app_id`, else `bot_profile.app_id`); not the app the delivery was sent to */
    public ?string $authorAppId = null;
    /** @var string|null The provider's subtype of the event as sent (Slack `subtype`: `bot_message`, `message_changed`), whatever the adapter did with it */
    public ?string $providerEventSubtype = null;
    public ?string $channelId = null;
    /** @var string|null The thread the event belongs to; a new top-level message opens its own (its message id) */
    public ?string $threadId = null;
    public ?string $messageId = null;
    public ?string $externalUserId = null;
    public ?string $senderAddress = null;
    public ?string $subject = null;
    public string $text = '';
    /** @var string|null KIND_BUTTON: the approval token */
    public ?string $approvalToken = null;
    /** @var string|null KIND_BUTTON: the option chosen */
    public ?string $optionKey = null;
    /** @var string|null KIND_HANDSHAKE: what the provider wants echoed */
    public ?string $handshakeChallenge = null;
    /** @var string|null KIND_WORKSPACE_CHANGE: what changed (WORKSPACE_CHANGE_*) */
    public ?string $workspaceChange = null;
    /** @var int|null KIND_WORKSPACE_CHANGE: when it happened (unix seconds; Slack's `event_time`) */
    public ?int $occurredAt = null;
    /** @var string|null The provider's kind of the channel (Slack: channel, group, im, mpim) */
    public ?string $channelType = null;
    /** @var bool The message is a reply inside a thread (not the thread's first message) */
    public bool $isThreadReply = false;
    /** @var bool The text mentions the agent (also when the provider delivered it as a plain message) */
    public bool $mentionsAgent = false;
    /** @var bool A thread reply whose thread starts with a post of the agent */
    public bool $repliesToAgent = false;
    /** @var string|null The agent's own user id in the workspace, as the delivery names it */
    public ?string $agentUserId = null;
    /** @var string|null The author's name as the delivery shows it (untrusted) */
    public ?string $authorName = null;
    /** @var string|null The provider's time of the message (Slack `ts`, seconds with a fraction) */
    public ?string $postedAtTimestamp = null;
    /** @var AgentConnectionChatFiles|null The files posted with the message */
    public ?AgentConnectionChatFiles $files = null;

    /** Whether the message addresses the agent by itself: a mention, a reply to its post, a direct message */
    public function isAddressedByItself(): bool
    {
        return $this->kind === self::KIND_MENTION || $this->kind === self::KIND_DIRECT_MESSAGE || $this->mentionsAgent || $this->repliesToAgent;
    }

    /** The external thread key of the message: the thread's id inside a thread, null for a top-level channel message */
    public function findExternalThreadKey(): ?string
    {
        return $this->isThreadReply ? $this->threadId : null;
    }
}
