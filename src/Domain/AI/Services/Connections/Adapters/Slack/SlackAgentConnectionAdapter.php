<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters\Slack;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatMessage;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbounds;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackBotIdentity;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackChannel;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackChannels;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackUser;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackUsers;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionGrantRevokedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionMissingScopeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRateLimitedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\ChatAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\InboundAgentConnectionAdapter;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\UnauthorizedException;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Throwable;

/**
 * Slack in mode 2: the agent's own bot. Posts and threads through the Web API with the bot token (an environment
 * variable named by the connection's credentials), buttons as Block Kit actions whose value names an approval request
 * by its token, and inbound through the Events API (production: a signed HTTPS delivery, answered within 3 s) or
 * Socket Mode (local and dev: the same payloads over a WebSocket, see the Socket Mode runner).
 *
 * Text that goes out is escaped ({@see escapeText()}): `&`, `<` and `>` become entities, so model or third-party text
 * can neither notify a channel (`<!channel>`) nor spoof a link; code fences inside quoted content are neutralised
 * ({@see fenceAsCode()}). The Web API is called only on the fixed host {@see API_BASE_URL}.
 *
 * Parsing ({@see parsePayload()}) is shared by both inbound ways: an event callback (a message in a direct message, an
 * app mention, a reply in a thread the agent is in) or a block action (a button). The bot's own messages, edits and
 * other subtypes are ignored.
 */
#[Exclude]
class SlackAgentConnectionAdapter extends AgentConnectionAdapter implements ChatAgentConnectionAdapter, InboundAgentConnectionAdapter
{
    public const string PROVIDER = AgentConnection::PROVIDER_SLACK;

    public const string API_BASE_URL = 'https://slack.com/api/';

    /** @var int a delivery older than this is refused (replay protection, Slack's recommendation) */
    public const int MAXIMUM_DELIVERY_AGE_SECONDS = 300;

    /**
     * @var string[] the errors with which Slack refuses the token itself: a reconnect is needed (`GRANT_REVOKED`).
     * Not here: `not_authed` (no token sent: configuration), `token_expired` (a rotating token to renew),
     * `missing_scope`, `ratelimited`, `fatal_error` and the like (a provider error, the status stays).
     */
    public const array REVOKED_GRANT_ERRORS = ['invalid_auth', 'account_inactive', 'token_revoked'];

    /** @var int The page size of the workspace reads (Slack's recommended maximum is 200) */
    public const int WORKSPACE_PAGE_SIZE = 200;

    /** @var int The pages a workspace read follows at most (a workspace beyond this is cut, never read forever) */
    public const int WORKSPACE_MAXIMUM_PAGES = 25;

    /**
     * @var array<string, string> The workspace events the admin screens follow (Slack event type => the inbound's
     * `workspaceChange`); they need the bot events of the same names (and `channels:read` / `groups:read`). Every other
     * event type stays IGNORED.
     */
    public const array WORKSPACE_CHANGE_EVENTS = [
        'member_joined_channel' => AgentConnectionInbound::WORKSPACE_CHANGE_MEMBER_JOINED,
        'member_left_channel' => AgentConnectionInbound::WORKSPACE_CHANGE_MEMBER_LEFT,
        'channel_created' => AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_CHANGED,
        'channel_rename' => AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_CHANGED,
        'group_rename' => AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_CHANGED,
        'channel_archive' => AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_ARCHIVED,
        'group_archive' => AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_ARCHIVED,
        'channel_unarchive' => AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_UNARCHIVED,
        'group_unarchive' => AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_UNARCHIVED,
    ];

    /** @var string The channel kinds of the workspace reads: public and private channels, no direct messages */
    public const string WORKSPACE_CHANNEL_TYPES = 'public_channel,private_channel';

    protected ?HttpClient $httpClient = null;

    public function getCapabilities(): array
    {
        return [AgentConnectionPermission::CAPABILITY_CHAT];
    }

    /** A test sets a client with a mocked handler */
    public function setHttpClient(HttpClient $httpClient): void
    {
        $this->httpClient = $httpClient;
    }

    public function readChatThread(string $channelId, string $threadId, int $maximumMessages): AgentConnectionChatMessages
    {
        $answer = $this->callApi('conversations.replies', ['channel' => $channelId, 'ts' => $threadId, 'limit' => max(1, min(200, $maximumMessages))], 'GET');
        $chatMessages = new AgentConnectionChatMessages();
        foreach ($answer['messages'] ?? [] as $slackMessage) {
            $chatMessage = new AgentConnectionChatMessage();
            $chatMessage->channelId = $channelId;
            $chatMessage->threadId = $threadId;
            $chatMessage->messageId = (string)($slackMessage['ts'] ?? '');
            $chatMessage->authorExternalUserId = $slackMessage['user'] ?? null;
            $chatMessage->text = static::shorten((string)($slackMessage['text'] ?? ''), 4000);
            $chatMessage->postedAt = isset($slackMessage['ts']) && is_numeric($slackMessage['ts']) ? DateTime::fromTimestamp((int)$slackMessage['ts']) : null;
            $chatMessage->isFromAgent = isset($slackMessage['bot_id']);
            $chatMessages->add($chatMessage);
        }
        return $chatMessages;
    }

    public function postChatMessage(AgentConnectionChatPost $chatPost): AgentConnectionSendResult
    {
        $parameters = ['channel' => $chatPost->channelId, 'text' => static::escapeText($chatPost->text), 'unfurl_links' => false, 'unfurl_media' => false];
        if ($chatPost->buttons !== null && $chatPost->buttons->count() > 0) {
            $parameters['blocks'] = static::buildBlocks($chatPost);
        }
        if ($chatPost->replacesMessageId !== null) {
            $parameters['ts'] = $chatPost->replacesMessageId;
            $answer = $this->callApi('chat.update', $parameters);
        } else {
            if ($chatPost->threadId !== null) {
                $parameters['thread_ts'] = $chatPost->threadId;
            }
            $answer = $this->callApi('chat.postMessage', $parameters);
        }
        $sendResult = new AgentConnectionSendResult();
        $sendResult->externalId = (string)($answer['ts'] ?? '');
        $sendResult->channelId = (string)($answer['channel'] ?? $chatPost->channelId);
        $sendResult->threadId = $chatPost->threadId ?? $sendResult->externalId;
        return $sendResult;
    }

    /**
     * The name of one channel (`conversations.info`; scope `channels:read` or `groups:read`), null when Slack names
     * none. A 429 throws {@see AgentConnectionRateLimitedException}, a missing scope
     * {@see AgentConnectionMissingScopeException}.
     */
    public function findChannelName(string $channelId): ?string
    {
        $answer = $this->callApi('conversations.info', ['channel' => $channelId], 'GET');
        $channelName = $answer['channel']['name'] ?? null;
        return is_string($channelName) && $channelName !== '' ? static::shorten($channelName, 120) : null;
    }

    public function findVerifiedEmailOfUser(string $externalUserId): ?string
    {
        $answer = $this->callApi('users.info', ['user' => $externalUserId], 'GET');
        $user = $answer['user'] ?? [];
        if (($user['deleted'] ?? false) || ($user['is_bot'] ?? false) || ($user['is_restricted'] ?? false) || ($user['is_stranger'] ?? false)) {
            return null;
        }
        $email = $user['profile']['email'] ?? null;
        return is_string($email) && $email !== '' ? mb_strtolower($email) : null;
    }

    /** The bot's identity in its workspace (auth.test), to recognise mentions and own messages */
    public function findBotIdentity(): AgentConnectionSlackBotIdentity
    {
        $answer = $this->callApi('auth.test', [], 'POST');
        $slackBotIdentity = new AgentConnectionSlackBotIdentity();
        $slackBotIdentity->botUserId = (string)($answer['user_id'] ?? '');
        $slackBotIdentity->teamId = (string)($answer['team_id'] ?? '');
        $slackBotIdentity->teamName = (string)($answer['team'] ?? '');
        $slackBotIdentity->botName = (string)($answer['user'] ?? '');
        return $slackBotIdentity;
    }

    /**
     * The workspace's channels that are not archived (`conversations.list`, public and private; a private one only when
     * the bot is in it) with whether the bot is a member (`users.conversations`). Needs the scopes `channels:read` and
     * `groups:read`; without them Slack answers `missing_scope` ({@see AgentConnectionMissingScopeException}). Pages of
     * {@see WORKSPACE_PAGE_SIZE}, at most {@see WORKSPACE_MAXIMUM_PAGES}. Names are Slack's: foreign text.
     */
    public function listWorkspaceChannels(): AgentConnectionSlackChannels
    {
        $agentConnectionSlackChannels = new AgentConnectionSlackChannels();
        foreach ($this->readAllPages('conversations.list', ['types' => static::WORKSPACE_CHANNEL_TYPES, 'exclude_archived' => 'true'], 'channels') as $slackChannel) {
            $agentConnectionSlackChannel = static::buildWorkspaceChannel($slackChannel);
            if ($agentConnectionSlackChannel !== null && $agentConnectionSlackChannels->findByChannelId($agentConnectionSlackChannel->channelId) === null) {
                $agentConnectionSlackChannels->add($agentConnectionSlackChannel);
            }
        }
        $memberChannelIds = [];
        foreach ($this->readAllPages('users.conversations', ['types' => static::WORKSPACE_CHANNEL_TYPES, 'exclude_archived' => 'true'], 'channels') as $slackChannel) {
            $channelId = (string)($slackChannel['id'] ?? '');
            if ($channelId === '') {
                continue;
            }
            $memberChannelIds[$channelId] = true;
            if ($agentConnectionSlackChannels->findByChannelId($channelId) === null) {
                $agentConnectionSlackChannel = static::buildWorkspaceChannel($slackChannel);
                if ($agentConnectionSlackChannel !== null) {
                    $agentConnectionSlackChannels->add($agentConnectionSlackChannel);
                }
            }
        }
        foreach ($agentConnectionSlackChannels->getElements() as $agentConnectionSlackChannel) {
            $agentConnectionSlackChannel->botIsMember = isset($memberChannelIds[$agentConnectionSlackChannel->channelId]);
        }
        return $agentConnectionSlackChannels->sortByName();
    }

    /**
     * The workspace's people (`users.list`) without bots, Slackbot and deleted users. Needs `users:read`; the e-mail
     * needs `users:read.email` (without it the e-mail stays null). Names and e-mails are Slack's: foreign text.
     */
    public function listWorkspaceUsers(): AgentConnectionSlackUsers
    {
        $agentConnectionSlackUsers = new AgentConnectionSlackUsers();
        foreach ($this->readAllPages('users.list', [], 'members') as $slackUser) {
            if (($slackUser['deleted'] ?? false) || ($slackUser['is_bot'] ?? false) || ($slackUser['is_app_user'] ?? false) || ($slackUser['id'] ?? '') === 'USLACKBOT') {
                continue;
            }
            $userId = (string)($slackUser['id'] ?? '');
            if ($userId === '' || $agentConnectionSlackUsers->findByUserId($userId) !== null) {
                continue;
            }
            $profile = is_array($slackUser['profile'] ?? null) ? $slackUser['profile'] : [];
            $agentConnectionSlackUser = new AgentConnectionSlackUser();
            $agentConnectionSlackUser->userId = $userId;
            $agentConnectionSlackUser->name = static::shorten(static::firstNonEmptyText($profile['display_name'] ?? null, $profile['real_name'] ?? null, $slackUser['real_name'] ?? null, $slackUser['name'] ?? null) ?? $userId, 120);
            $email = $profile['email'] ?? null;
            $agentConnectionSlackUser->email = is_string($email) && $email !== '' ? mb_substr(mb_strtolower($email), 0, 255) : null;
            $agentConnectionSlackUser->isGuest = (bool)($slackUser['is_restricted'] ?? false) || (bool)($slackUser['is_ultra_restricted'] ?? false);
            $agentConnectionSlackUsers->add($agentConnectionSlackUser);
        }
        return $agentConnectionSlackUsers;
    }

    /** The channel id of an event: `channel` as an id, or the `id` of `channel` as an object; null without one */
    protected static function readChannelIdOfEvent(array $event): ?string
    {
        $channel = $event['channel'] ?? null;
        if (is_array($channel)) {
            $channel = $channel['id'] ?? null;
        }
        return is_string($channel) && $channel !== '' ? $channel : null;
    }

    /** One channel of a Slack answer; null for one without id */
    protected static function buildWorkspaceChannel(array $slackChannel): ?AgentConnectionSlackChannel
    {
        $channelId = (string)($slackChannel['id'] ?? '');
        if ($channelId === '') {
            return null;
        }
        $agentConnectionSlackChannel = new AgentConnectionSlackChannel();
        $agentConnectionSlackChannel->channelId = $channelId;
        $agentConnectionSlackChannel->name = static::shorten((string)($slackChannel['name'] ?? $channelId), 120);
        $agentConnectionSlackChannel->isPrivate = (bool)($slackChannel['is_private'] ?? false) || (bool)($slackChannel['is_group'] ?? false);
        $agentConnectionSlackChannel->isExternallyShared = (bool)($slackChannel['is_ext_shared'] ?? false) || (bool)($slackChannel['is_shared'] ?? false);
        $agentConnectionSlackChannel->memberCount = isset($slackChannel['num_members']) && is_numeric($slackChannel['num_members']) ? (int)$slackChannel['num_members'] : null;
        return $agentConnectionSlackChannel;
    }

    /**
     * The rows of every page of a cursor-paged read, at most {@see WORKSPACE_MAXIMUM_PAGES}
     *
     * @param array<string, mixed> $parameters
     * @return array<int, array<string, mixed>>
     */
    protected function readAllPages(string $method, array $parameters, string $rowsKey): array
    {
        $rows = [];
        $cursor = '';
        for ($page = 0; $page < static::WORKSPACE_MAXIMUM_PAGES; $page++) {
            $pageParameters = $parameters + ['limit' => static::WORKSPACE_PAGE_SIZE];
            if ($cursor !== '') {
                $pageParameters['cursor'] = $cursor;
            }
            $answer = $this->callApi($method, $pageParameters, 'GET');
            foreach ($answer[$rowsKey] ?? [] as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
            $cursor = (string)($answer['response_metadata']['next_cursor'] ?? '');
            if ($cursor === '') {
                break;
            }
        }
        return $rows;
    }

    protected static function firstNonEmptyText(mixed ...$candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                return trim($candidate);
            }
        }
        return null;
    }

    /** Slack's escaping of message text: no mention of a channel, no link markup from the text itself */
    public static function escapeText(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }

    /** Quoted content as a code block that cannot be closed from inside (its own fences are broken up) */
    public static function fenceAsCode(string $content): string
    {
        return "```\n" . str_replace('```', "`\u{200B}`\u{200B}`", $content) . "\n```";
    }

    /** Socket Mode: a fresh WebSocket URL from the app-level token */
    public function openSocketModeUrl(): string
    {
        $appToken = AgentConnectionsConfiguration::readEnvironmentValue($this->getSettings()->appTokenEnvironmentVariable);
        if ($appToken === null || $appToken === '') {
            throw new AgentConnectionRefusedException('Socket Mode needs the Slack app-level token in this stage.');
        }
        $answer = $this->callApiWithToken('apps.connections.open', [], 'POST', $appToken);
        return (string)($answer['url'] ?? '');
    }

    public function verifyAndParseDelivery(array $headers, string $rawBody, DateTime $receivedAt): AgentConnectionInbounds
    {
        $signingSecret = AgentConnectionsConfiguration::readEnvironmentValue($this->getSettings()->signingSecretEnvironmentVariable);
        if ($signingSecret === null || $signingSecret === '') {
            throw new UnauthorizedException('Slack signing secret is not set in this stage.');
        }
        $timestamp = (string)($headers['x-slack-request-timestamp'] ?? '');
        $signature = (string)($headers['x-slack-signature'] ?? '');
        if (!static::isSignatureValid($signingSecret, $timestamp, $rawBody, $signature, $receivedAt->getTimestamp())) {
            throw new UnauthorizedException('Invalid Slack signature.');
        }
        $contentType = (string)($headers['content-type'] ?? '');
        if (str_contains($contentType, 'application/x-www-form-urlencoded')) {
            parse_str($rawBody, $formFields);
            $payload = json_decode((string)($formFields['payload'] ?? ''), true);
        } else {
            $payload = json_decode($rawBody, true);
        }
        if (!is_array($payload)) {
            return new AgentConnectionInbounds();
        }
        return static::parsePayload($payload, (string)($headers['x-slack-retry-num'] ?? ''));
    }

    public static function isSignatureValid(string $signingSecret, string $timestamp, string $rawBody, string $signature, int $nowUnixTime): bool
    {
        if ($timestamp === '' || !ctype_digit($timestamp) || abs($nowUnixTime - (int)$timestamp) > static::MAXIMUM_DELIVERY_AGE_SECONDS) {
            return false;
        }
        $expectedSignature = 'v0=' . hash_hmac('sha256', 'v0:' . $timestamp . ':' . $rawBody, $signingSecret);
        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Turns one Slack payload (Events API body, Socket Mode envelope payload, or an interactivity payload) into typed
     * events. Pure, unit tested with recorded fixtures.
     *
     * @param array<string, mixed> $payload
     */
    public static function parsePayload(array $payload, string $retryNumber = ''): AgentConnectionInbounds
    {
        $inbounds = new AgentConnectionInbounds();
        $payloadType = (string)($payload['type'] ?? '');
        if ($payloadType === 'url_verification') {
            $inbound = new AgentConnectionInbound();
            $inbound->kind = AgentConnectionInbound::KIND_HANDSHAKE;
            $inbound->handshakeChallenge = (string)($payload['challenge'] ?? '');
            $inbounds->add($inbound);
            return $inbounds;
        }
        if ($payloadType === 'block_actions') {
            $approvalActionCount = 0;
            foreach ($payload['actions'] ?? [] as $action) {
                $actionValue = (string)($action['value'] ?? '');
                if (!preg_match('/^approval:([0-9a-f]{32}):([A-Z_]{1,20})$/', $actionValue, $matches)) {
                    continue;
                }
                // the dedup key: Slack's trigger id, else the action's own timestamp; a click without either is dropped
                $deliveryKey = (string)($payload['trigger_id'] ?? ($action['action_ts'] ?? ''));
                if ($deliveryKey === '') {
                    continue;
                }
                $inbound = new AgentConnectionInbound();
                $inbound->kind = AgentConnectionInbound::KIND_BUTTON;
                $inbound->providerEventId = 'action:' . $deliveryKey . ':' . $matches[1];
                $inbound->externalAccountId = $payload['team']['id'] ?? null;
                $inbound->channelId = $payload['channel']['id'] ?? ($payload['container']['channel_id'] ?? null);
                $inbound->messageId = $payload['container']['message_ts'] ?? ($payload['message']['ts'] ?? null);
                $inbound->threadId = $payload['message']['thread_ts'] ?? $inbound->messageId;
                $inbound->externalUserId = $payload['user']['id'] ?? null;
                $inbound->approvalToken = $matches[1];
                $inbound->optionKey = $matches[2];
                $inbound->providerEventType = $payloadType;
                $inbounds->add($inbound);
                $approvalActionCount++;
            }
            if ($approvalActionCount === 0) {
                $ignoredInbound = static::buildIgnoredInbound($payloadType, AgentConnectionInbound::IGNORED_PAYLOAD_TYPE_NOT_HANDLED, is_string($payload['team']['id'] ?? null) ? $payload['team']['id'] : null);
                $inbounds->add($ignoredInbound);
            }
            return $inbounds;
        }
        if ($payloadType !== 'event_callback') {
            $ignoredInbound = static::buildIgnoredInbound($payloadType !== '' ? $payloadType : 'unknown', AgentConnectionInbound::IGNORED_PAYLOAD_TYPE_NOT_HANDLED, is_string($payload['team_id'] ?? null) ? $payload['team_id'] : null);
            $inbounds->add($ignoredInbound);
            return $inbounds;
        }
        $event = $payload['event'] ?? [];
        $eventType = (string)($event['type'] ?? '');
        $inbound = new AgentConnectionInbound();
        $inbound->providerEventId = (string)($payload['event_id'] ?? '');
        $inbound->providerEventType = $eventType;
        $inbound->externalAccountId = $payload['team_id'] ?? null;
        // `channel` is an id, or an object with the id for channel_created, channel_rename and group_rename
        $inbound->channelId = static::readChannelIdOfEvent($event);
        $workspaceChange = static::WORKSPACE_CHANGE_EVENTS[$eventType] ?? null;
        if ($workspaceChange !== null) {
            $inbound->kind = $inbound->channelId !== null ? AgentConnectionInbound::KIND_WORKSPACE_CHANGE : AgentConnectionInbound::KIND_IGNORED;
            $inbound->ignoredReason = $inbound->channelId !== null ? null : AgentConnectionInbound::IGNORED_NO_CHANNEL;
            $inbound->workspaceChange = $workspaceChange;
            $inbound->externalUserId = is_string($event['user'] ?? null) ? $event['user'] : null;
            $inbound->occurredAt = is_numeric($payload['event_time'] ?? null) ? (int)$payload['event_time'] : null;
            $inbounds->add($inbound);
            return $inbounds;
        }
        $inbound->messageId = $event['ts'] ?? null;
        $inbound->threadId = $event['thread_ts'] ?? ($event['ts'] ?? null);
        // `user` is an object on some events (team_join, user_change): no user id of a message then
        $inbound->externalUserId = is_string($event['user'] ?? null) ? $event['user'] : null;
        $inbound->text = is_string($event['text'] ?? null) ? $event['text'] : '';
        if (isset($event['bot_id']) || (isset($event['subtype']) && $event['subtype'] !== 'thread_broadcast') || $inbound->externalUserId === null) {
            $inbound->kind = AgentConnectionInbound::KIND_IGNORED;
            if (isset($event['bot_id'])) {
                $inbound->ignoredReason = AgentConnectionInbound::IGNORED_BOT_MESSAGE;
            } elseif (isset($event['subtype']) && $event['subtype'] !== 'thread_broadcast') {
                $inbound->ignoredReason = AgentConnectionInbound::IGNORED_SUBTYPE;
                $inbound->providerEventType = $eventType . ':' . (is_string($event['subtype']) ? $event['subtype'] : 'unknown');
            } else {
                $inbound->ignoredReason = AgentConnectionInbound::IGNORED_NO_USER;
            }
            $inbounds->add($inbound);
            return $inbounds;
        }
        if ($eventType === 'app_mention') {
            $inbound->kind = AgentConnectionInbound::KIND_MENTION;
        } elseif ($eventType === 'message' && ($event['channel_type'] ?? '') === 'im') {
            $inbound->kind = AgentConnectionInbound::KIND_DIRECT_MESSAGE;
        } elseif ($eventType === 'message' && isset($event['thread_ts'])) {
            // a reply in a thread; the core decides whether the thread belongs to a conversation
            $inbound->kind = AgentConnectionInbound::KIND_MESSAGE;
        } else {
            $inbound->kind = AgentConnectionInbound::KIND_IGNORED;
            $inbound->ignoredReason = AgentConnectionInbound::IGNORED_EVENT_TYPE_NOT_HANDLED;
        }
        // the mention of the bot itself is no content
        $inbound->text = trim((string)preg_replace('/<@[A-Z0-9]+>/', '', $inbound->text));
        $inbounds->add($inbound);
        return $inbounds;
    }

    /** An IGNORED event that carries only its type, its reason and the workspace: what the log of dropped events shows */
    protected static function buildIgnoredInbound(string $providerEventType, string $ignoredReason, ?string $externalAccountId): AgentConnectionInbound
    {
        $inbound = new AgentConnectionInbound();
        $inbound->kind = AgentConnectionInbound::KIND_IGNORED;
        $inbound->providerEventType = $providerEventType;
        $inbound->ignoredReason = $ignoredReason;
        $inbound->externalAccountId = $externalAccountId;
        return $inbound;
    }

    /** @return array<int, array<string, mixed>> Block Kit: the text and one actions block with the buttons */
    public static function buildBlocks(AgentConnectionChatPost $chatPost): array
    {
        $elements = [];
        foreach ($chatPost->buttons?->getElements() ?? [] as $chatButton) {
            $element = [
                'type' => 'button',
                'text' => ['type' => 'plain_text', 'text' => mb_substr($chatButton->label, 0, 75)],
                'value' => $chatButton->actionValue,
                'action_id' => substr(hash('sha256', $chatButton->actionValue), 0, 32),
            ];
            if (in_array($chatButton->style, ['primary', 'danger'], true)) {
                $element['style'] = $chatButton->style;
            }
            $elements[] = $element;
        }
        return [
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => mb_substr(static::escapeText($chatPost->text), 0, 3000)]],
            ['type' => 'actions', 'elements' => $elements],
        ];
    }

    /** @param array<string, mixed> $parameters @return array<string, mixed> */
    protected function callApi(string $method, array $parameters, string $httpMethod = 'POST'): array
    {
        $botToken = (string)$this->readSecrets()->get('token');
        return $this->callApiWithToken($method, $parameters, $httpMethod, $botToken);
    }

    /** @param array<string, mixed> $parameters @return array<string, mixed> */
    protected function callApiWithToken(string $method, array $parameters, string $httpMethod, string $token): array
    {
        $httpClient = $this->httpClient ?? new HttpClient(['timeout' => 10]);
        try {
            $options = ['headers' => ['Authorization' => 'Bearer ' . $token]];
            if ($httpMethod === 'GET') {
                $options['query'] = $parameters;
            } else {
                $options['json'] = $parameters;
            }
            $response = $httpClient->request($httpMethod, static::API_BASE_URL . $method, $options);
            $answer = json_decode((string)$response->getBody(), true);
        } catch (RequestException $requestFailure) {
            $failedResponse = $requestFailure->getResponse();
            if ($failedResponse !== null && $failedResponse->getStatusCode() === 429) {
                throw AgentConnectionRateLimitedException::afterSeconds("Slack $method answered 429 (rate limited).", static::readRetryAfterSeconds($failedResponse), $requestFailure);
            }
            throw new AgentConnectionProviderException("Slack $method failed: " . mb_substr($requestFailure->getMessage(), 0, 200), previous: $requestFailure);
        } catch (Throwable $requestFailure) {
            throw new AgentConnectionProviderException("Slack $method failed: " . mb_substr($requestFailure->getMessage(), 0, 200), previous: $requestFailure);
        }
        if (!is_array($answer) || !($answer['ok'] ?? false)) {
            $error = (string)($answer['error'] ?? 'no answer');
            if (in_array($error, static::REVOKED_GRANT_ERRORS, true)) {
                throw new AgentConnectionGrantRevokedException("Slack refused the token ($error).");
            }
            if ($error === 'missing_scope') {
                // Slack names the scope it needs (`needed`), several comma-separated
                $neededScopes = explode(',', (string)($answer['needed'] ?? ''));
                throw AgentConnectionMissingScopeException::forNeededScopes("Slack $method answered missing_scope" . (trim((string)($answer['needed'] ?? '')) !== '' ? ' (needs ' . trim((string)$answer['needed']) . ')' : '') . '.', $neededScopes);
            }
            if ($error === 'ratelimited') {
                throw AgentConnectionRateLimitedException::afterSeconds("Slack $method answered ratelimited.", static::readRetryAfterSeconds($response));
            }
            if ($error === 'not_authed') {
                // no token reached Slack (an empty secret, a proxy that drops the header): a configuration error
                throw new AgentConnectionProviderException("Slack $method answered not_authed: no token was sent (check the connection's stored token).");
            }
            throw new AgentConnectionProviderException("Slack $method answered $error.");
        }
        return $answer;
    }

    /** The seconds of a `Retry-After` header (Slack sends seconds); null when absent or not a number */
    protected static function readRetryAfterSeconds(ResponseInterface $response): ?int
    {
        $retryAfter = trim($response->getHeaderLine('Retry-After'));
        return $retryAfter !== '' && ctype_digit($retryAfter) ? (int)$retryAfter : null;
    }
}
