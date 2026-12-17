<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters\Slack;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatFile;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatFiles;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatMessage;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatUpload;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatUploads;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatFileDownload;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatButton;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatButtons;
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
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionChatFilesDroppedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionGrantRevokedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionMissingScopeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRateLimitedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolExecutionTimeoutException;
use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\ChatAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\ChatChannelHistoryAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\InboundAgentConnectionAdapter;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\UnauthorizedException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LogLevel;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Throwable;

/**
 * Slack in mode 2: the agent's own bot. Posts and threads through the Web API with the bot token (the environment
 * variable `botTokenEnvironmentVariable` names; the name stored in the connection's credentials only as a fallback),
 * buttons as Block Kit actions whose value names an approval request
 * by its token, and inbound through the Events API (production: a signed HTTPS delivery, answered within 3 s) or
 * Socket Mode (local and dev: the same payloads over a WebSocket, see the Socket Mode runner).
 *
 * Text that goes out is escaped ({@see escapeText()}): `&`, `<` and `>` become entities, so model or third-party text
 * can neither notify a channel (`<!channel>`) nor spoof a link; code fences inside quoted content are neutralised
 * ({@see fenceAsCode()}). The Web API is called only on the fixed host {@see API_BASE_URL}.
 *
 * Parsing ({@see parsePayload()}) is shared by both inbound ways: an event callback (a direct message, an app mention,
 * every message of a person in a public or private channel the bot is in, with its files) or a block action (a button).
 * A message is a person's when its `user` is a person and not the agent: also when another app posted it in the
 * person's name (a user token: `user` plus that app's `bot_id` / `app_id`). Ignored are the agent's own messages
 * ({@see isOwnMessageOfEvent()}), pure bot and integration posts ({@see isPureBotMessageOfEvent()}), edits and other
 * subtypes, except a broadcast thread reply and a message with files. A message and its app_mention share one
 * delivery key, so the core reads it once.
 */
#[Exclude]
class SlackAgentConnectionAdapter extends AgentConnectionAdapter implements ChatAgentConnectionAdapter, ChatChannelHistoryAgentConnectionAdapter, InboundAgentConnectionAdapter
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

    /** @var string The only host the bot token is sent to for file bytes */
    public const string FILE_BASE_URL = 'https://files.slack.com/';

    /** @var string[] The subtypes of a human message that are read (a broadcast thread reply, a message with files) */
    public const array READ_MESSAGE_SUBTYPES = ['thread_broadcast', 'file_share'];

    /**
     * @var string[] The subtypes a channel history read keeps besides a plain message: a person's (as
     * {@see READ_MESSAGE_SUBTYPES}), an app's post and a `/me` line; joins, topic changes and other housekeeping are left out
     */
    public const array HISTORY_MESSAGE_SUBTYPES = ['thread_broadcast', 'file_share', 'bot_message', 'me_message'];

    /** @var string The event type a dropped delivery is named by when its signed body is no JSON object */
    public const string UNPARSEABLE_PAYLOAD_TYPE = 'unparseable';

    /** @var string The prefix of the option of a permission card's button (`permission:<token>:<option>` arrives as `P_<option>`) */
    public const string PERMISSION_OPTION_PREFIX = 'P_';

    /** @var string[] The channel types whose messages are delivered to the core (public and private channels) */
    public const array READ_CHANNEL_TYPES = ['channel', 'group'];

    /**
     * @var int The most files of one message that are taken when the setting
     *      `AI.agentConnections.operationLimits.slackMaxFilesPerMessage` is not set ({@see getMaximumFilesPerMessage()});
     *      every further file is named in the issues log ({@see reportDroppedFilesOfEvent()}), never dropped silently
     */
    public const int MAXIMUM_FILES_PER_MESSAGE = 10;

    /** @var int The most files Slack shows under one message: a post with more completes its uploads in several messages */
    public const int MAXIMUM_FILES_PER_UPLOAD_MESSAGE = 10;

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
            if (!is_array($slackMessage)) {
                continue;
            }
            $chatMessage = static::buildChatMessageOfSlackMessage($slackMessage, $channelId);
            $chatMessage->threadId = $threadId;
            $chatMessages->add($chatMessage);
        }
        return $chatMessages;
    }

    /**
     * The channel's history (`conversations.history`, scopes `channels:history` / `groups:history`, the same as a
     * thread read): top-level messages only, newest first from Slack, returned oldest first. Housekeeping subtypes
     * (joins, topic changes …) are left out ({@see HISTORY_MESSAGE_SUBTYPES}); a thread's replies are not read (the
     * message names its thread and the reply count).
     */
    public function readChatChannelHistory(string $channelId, int $maximumMessages, ?string $beforeMessageId = null, ?DateTime $notBefore = null): AgentConnectionChatMessages
    {
        $parameters = ['channel' => $channelId, 'limit' => max(1, min(200, $maximumMessages))];
        if ($beforeMessageId !== null && $beforeMessageId !== '') {
            // `latest` is exclusive unless `inclusive` is set: the message itself is not read
            $parameters['latest'] = $beforeMessageId;
        }
        if ($notBefore !== null) {
            $parameters['oldest'] = (string)$notBefore->getTimestamp();
        }
        $answer = $this->callApi('conversations.history', $parameters, 'GET');
        $newestFirst = [];
        foreach ($answer['messages'] ?? [] as $slackMessage) {
            if (!is_array($slackMessage)) {
                continue;
            }
            $subtype = $slackMessage['subtype'] ?? null;
            if ($subtype !== null && !in_array($subtype, static::HISTORY_MESSAGE_SUBTYPES, true)) {
                continue;
            }
            $chatMessage = static::buildChatMessageOfSlackMessage($slackMessage, $channelId);
            $replyCount = $slackMessage['reply_count'] ?? 0;
            if (is_int($replyCount) && $replyCount > 0) {
                $chatMessage->replyCount = $replyCount;
                $chatMessage->threadId = (string)($slackMessage['thread_ts'] ?? $chatMessage->messageId);
            }
            $newestFirst[] = $chatMessage;
        }
        $chatMessages = new AgentConnectionChatMessages();
        foreach (array_reverse(array_slice($newestFirst, 0, max(1, $maximumMessages))) as $chatMessage) {
            $chatMessages->add($chatMessage);
        }
        return $chatMessages;
    }

    /**
     * One message of a Slack read (thread or history): ids, author, text (cut to 4,000 characters), time. `isFromAgent`
     * is true for every post through a bot or app (`bot_id`), as Slack does not tell the agent's own from another's here;
     * `isFromPureBot` only for a post no person wrote ({@see isPureBotMessageOfEvent()}).
     *
     * @param array<string, mixed> $slackMessage
     */
    protected static function buildChatMessageOfSlackMessage(array $slackMessage, string $channelId): AgentConnectionChatMessage
    {
        $chatMessage = new AgentConnectionChatMessage();
        $chatMessage->channelId = $channelId;
        $chatMessage->messageId = (string)($slackMessage['ts'] ?? '');
        $chatMessage->authorExternalUserId = isset($slackMessage['user']) && is_string($slackMessage['user']) ? $slackMessage['user'] : null;
        $chatMessage->text = static::shorten((string)($slackMessage['text'] ?? ''), 4000);
        $chatMessage->postedAt = isset($slackMessage['ts']) && is_numeric($slackMessage['ts']) ? DateTime::fromTimestamp((int)$slackMessage['ts']) : null;
        $chatMessage->isFromAgent = isset($slackMessage['bot_id']);
        $chatMessage->isFromPureBot = static::isPureBotMessageOfEvent($slackMessage);
        return $chatMessage;
    }

    public function postChatMessage(AgentConnectionChatPost $chatPost): AgentConnectionSendResult
    {
        $parameters = ['channel' => $chatPost->channelId, 'text' => static::escapeTextAsMrkdwn($chatPost->text, null, $chatPost->labelledLinkUrls), 'unfurl_links' => false, 'unfurl_media' => false];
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

    /**
     * Posts several files as ONE message (Slack's external upload, scope `files:write`): for each file
     * files.getUploadURLExternal (name, length) and the bytes to the upload url Slack named (only on files.slack.com),
     * then ONE files.completeUploadExternal with every file, the channel, the thread and the text as initial comment.
     * More than {@see MAXIMUM_FILES_PER_UPLOAD_MESSAGE} files are completed in groups of that size: the first group
     * carries the text, every further group follows in the same channel and thread without text.
     * The bytes come from the caller (the backend's file source), never from a link.
     *
     * @throws AgentConnectionProviderException
     */
    public function postChatMessageWithFiles(AgentConnectionChatPost $chatPost, AgentConnectionChatUploads $chatUploads): AgentConnectionSendResult
    {
        if ($chatUploads->count() === 0) {
            return $this->postChatMessage($chatPost);
        }
        $completedFiles = [];
        foreach ($chatUploads->getElements() as $chatUpload) {
            $uploadAnswer = $this->callApi('files.getUploadURLExternal', ['filename' => $chatUpload->fileName, 'length' => $chatUpload->getSizeBytes()], 'FORM');
            $uploadUrl = (string)($uploadAnswer['upload_url'] ?? '');
            $fileId = (string)($uploadAnswer['file_id'] ?? '');
            if (!static::isSlackFileUrl($uploadUrl) || $fileId === '') {
                throw new AgentConnectionProviderException('Slack files.getUploadURLExternal named no upload url on files.slack.com.');
            }
            $this->sendUploadBytes($uploadUrl, $chatUpload);
            $completedFiles[] = ['id' => $fileId, 'title' => $chatUpload->fileName];
        }
        $firstCompleteAnswer = null;
        foreach (array_chunk($completedFiles, static::MAXIMUM_FILES_PER_UPLOAD_MESSAGE) as $groupIndex => $completedFileGroup) {
            $completeParameters = ['files' => json_encode($completedFileGroup, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'channel_id' => $chatPost->channelId];
            if ($chatPost->threadId !== null) {
                $completeParameters['thread_ts'] = $chatPost->threadId;
            }
            if ($groupIndex === 0 && trim($chatPost->text) !== '') {
                $completeParameters['initial_comment'] = static::escapeTextAsMrkdwn($chatPost->text, null, $chatPost->labelledLinkUrls);
            }
            $completeAnswer = $this->callApi('files.completeUploadExternal', $completeParameters, 'FORM');
            $firstCompleteAnswer ??= $completeAnswer;
        }
        $sendResult = new AgentConnectionSendResult();
        $sendResult->externalId = (string)($firstCompleteAnswer['files'][0]['id'] ?? ($completedFiles[0]['id'] ?? ''));
        $sendResult->channelId = $chatPost->channelId;
        $sendResult->threadId = $chatPost->threadId;
        foreach ($completedFiles as $completedFile) {
            $sendResult->writtenLines[] = 'posted file ' . $completedFile['title'];
        }
        return $sendResult;
    }

    /** @throws AgentConnectionProviderException */
    protected function sendUploadBytes(string $uploadUrl, AgentConnectionChatUpload $chatUpload): void
    {
        $httpClient = $this->httpClient ?? new HttpClient(['timeout' => 60]);
        try {
            $response = $httpClient->request('POST', $uploadUrl, [
                'headers' => ['Content-Type' => 'application/octet-stream'],
                'body' => $chatUpload->getContent(),
                'allow_redirects' => false,
            ]);
        } catch (AgentToolExecutionTimeoutException $executionTimeout) {
            // the tool's time limit reaches the loop as itself, never wrapped as a provider error
            throw $executionTimeout;
        } catch (Throwable $uploadFailure) {
            throw new AgentConnectionProviderException('Slack file upload failed: ' . mb_substr($uploadFailure->getMessage(), 0, 200), previous: $uploadFailure);
        }
        if ($response->getStatusCode() !== 200) {
            throw new AgentConnectionProviderException('Slack file upload answered HTTP ' . $response->getStatusCode() . '.');
        }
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
        $slackBotIdentity->teamUrl = is_string($answer['url'] ?? null) ? $answer['url'] : '';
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

    /**
     * Escaped text in Slack's mrkdwn: the model writes Markdown (`**bold**`, `# heading`, `[text](https://…)`), Slack
     * shows `*bold*`, a bold line and links. Code (fenced and inline) stays as it is; only http(s) links and host paths
     * become links. A label is kept only where it cannot hide where a link goes: a host path (`/admin/drive?…`, the open
     * link of a drive file, becomes a full link of the application with its label) and an http(s) URL of
     * `$labelledLinkUrls` (one an owner message or a tool result showed, {@see AgentConnectionChatPost::$labelledLinkUrls});
     * any other `[label](https://…)` is posted as the raw URL. The escaping of {@see escapeText()} holds: nothing of the
     * text can form a mention or a link of its own.
     *
     * @param string[] $labelledLinkUrls
     */
    public static function escapeTextAsMrkdwn(string $text, ?string $publicBaseUrl = null, array $labelledLinkUrls = []): string
    {
        $publicBaseUrl = rtrim($publicBaseUrl ?? AgentConnectionsConfiguration::current()->getPublicBaseUrl(), '/');
        $parts = preg_split('/(```[\s\S]*?```|`[^`\n]+`)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
        $converted = '';
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                $converted .= static::escapeText($part);
                continue;
            }
            $part = static::escapeText($part);
            $part = (string)preg_replace('/^#{1,6}[ \t]+(.+?)[ \t]*#*[ \t]*$/mu', '*$1*', $part);
            $part = (string)preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '*$1*', $part);
            $part = (string)preg_replace('/__(?=\S)(.+?)(?<=\S)__/u', '*$1*', $part);
            $part = (string)preg_replace('/~~(?=\S)(.+?)(?<=\S)~~/u', '~$1~', $part);
            $converted .= static::convertMarkdownLinks($part, $publicBaseUrl, $labelledLinkUrls);
        }
        return $converted;
    }

    /**
     * The Markdown links of an escaped part as Slack links ({@see escapeTextAsMrkdwn()}); `[label](url)` of any other
     * target stays as it is.
     *
     * @param string[] $labelledLinkUrls
     */
    protected static function convertMarkdownLinks(string $part, string $publicBaseUrl, array $labelledLinkUrls): string
    {
        if (preg_match_all('/\[([^\]\n]+)\]\(((?:https?:\/\/|\/(?!\/))[^\s)|]+)\)/u', $part, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
            return $part;
        }
        $converted = '';
        $copiedUpTo = 0;
        foreach ($matches as $match) {
            [$wholeLink, $offset] = $match[0];
            $converted .= substr($part, $copiedUpTo, $offset - $copiedUpTo) . static::convertMarkdownLink($match[1][0], $match[2][0], $publicBaseUrl, $labelledLinkUrls);
            $copiedUpTo = $offset + strlen($wholeLink);
        }
        return $converted . substr($part, $copiedUpTo);
    }

    /**
     * One Markdown link as a Slack link: a host path with its label (a full link when the application's public base URL
     * is known, else the label and the path), a shown http(s) URL with its label, any other URL raw
     *
     * @param string[] $labelledLinkUrls
     */
    protected static function convertMarkdownLink(string $label, string $target, string $publicBaseUrl, array $labelledLinkUrls): string
    {
        $label = str_replace('|', '/', $label);
        if (str_starts_with($target, '/')) {
            return $publicBaseUrl !== '' ? '<' . $publicBaseUrl . $target . '|' . $label . '>' : $label . ' (' . $target . ')';
        }
        // the escaped part holds `&amp;` where the model wrote `&`: compare the URL as it was written
        if (in_array(htmlspecialchars_decode($target, ENT_NOQUOTES), $labelledLinkUrls, true) || in_array($target, $labelledLinkUrls, true)) {
            return '<' . $target . '|' . $label . '>';
        }
        return '<' . $target . '>';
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
            // a signed body that is no JSON object (or a form without its payload): dropped, but never without a trace
            $unparseableInbounds = new AgentConnectionInbounds();
            $unparseableInbound = static::buildIgnoredInbound(static::UNPARSEABLE_PAYLOAD_TYPE, AgentConnectionInbound::IGNORED_PAYLOAD_TYPE_NOT_HANDLED, null);
            $unparseableInbounds->add($unparseableInbound);
            return $unparseableInbounds;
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
                if (($action['url'] ?? null) !== null && $actionValue === '') {
                    // a link button (a permission card's "Why?"): Slack opens the link and reports the click; nothing to do
                    $approvalActionCount++;
                    continue;
                }
                // `approval:<token>:<option>` (an approval request, a step card) or `permission:<token>:<option>` (a
                // permission card, since the permissions release: its option arrives with the prefix P_)
                if (!preg_match('/^(approval|permission):([0-9a-f]{32}):([A-Z_]{1,20})$/', $actionValue, $actionMatches)) {
                    continue;
                }
                $matches = [$actionMatches[0], $actionMatches[2], ($actionMatches[1] === 'permission' ? static::PERMISSION_OPTION_PREFIX : '') . $actionMatches[3]];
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
                $inbound->providerAppId = static::findAppIdOfPayload($payload);
                $inbounds->add($inbound);
                $approvalActionCount++;
            }
            if ($approvalActionCount === 0) {
                $ignoredInbound = static::buildIgnoredInbound($payloadType, AgentConnectionInbound::IGNORED_PAYLOAD_TYPE_NOT_HANDLED, is_string($payload['team']['id'] ?? null) ? $payload['team']['id'] : null);
                $ignoredInbound->providerAppId = static::findAppIdOfPayload($payload);
                $inbounds->add($ignoredInbound);
            }
            return $inbounds;
        }
        if ($payloadType !== 'event_callback') {
            $ignoredInbound = static::buildIgnoredInbound($payloadType !== '' ? $payloadType : 'unknown', AgentConnectionInbound::IGNORED_PAYLOAD_TYPE_NOT_HANDLED, is_string($payload['team_id'] ?? null) ? $payload['team_id'] : null);
            $ignoredInbound->providerAppId = static::findAppIdOfPayload($payload);
            $inbounds->add($ignoredInbound);
            return $inbounds;
        }
        $event = is_array($payload['event'] ?? null) ? $payload['event'] : [];
        $eventType = (string)($event['type'] ?? '');
        $inbound = new AgentConnectionInbound();
        $inbound->providerEventId = (string)($payload['event_id'] ?? '');
        $inbound->providerEventType = $eventType;
        $inbound->externalAccountId = $payload['team_id'] ?? null;
        $inbound->providerAppId = static::findAppIdOfPayload($payload);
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
        $inbound->channelType = isset($event['channel_type']) ? (string)$event['channel_type'] : null;
        $inbound->messageId = $event['ts'] ?? null;
        $inbound->postedAtTimestamp = isset($event['ts']) ? (string)$event['ts'] : null;
        $inbound->threadId = $event['thread_ts'] ?? ($event['ts'] ?? null);
        $inbound->isThreadReply = isset($event['thread_ts']) && (string)$event['thread_ts'] !== (string)($event['ts'] ?? '');
        // `user` is an object on some events (team_join, user_change): no user id of a message then
        $inbound->externalUserId = is_string($event['user'] ?? null) ? $event['user'] : null;
        $inbound->agentUserId = static::findAgentUserIdOfPayload($payload);
        $inbound->authorName = static::findAuthorNameOfEvent($event);
        $rawText = is_string($event['text'] ?? null) ? $event['text'] : '';
        $inbound->text = $rawText;
        // a message and its app_mention arrive as two events with two ids: one delivery key per message, the first wins
        $inbound->providerEventId = ($inbound->channelId !== null && $inbound->messageId !== null && in_array($eventType, ['message', 'app_mention'], true))
            ? 'message:' . $inbound->channelId . ':' . $inbound->messageId
            : (string)($payload['event_id'] ?? '');
        $subtype = isset($event['subtype']) ? (string)$event['subtype'] : null;
        $inbound->isAuthoredByBotOrAgent = static::isEventAuthoredByBotOrAgent($event, $inbound->agentUserId, $inbound->providerAppId);
        $inbound->hasBotId = isset($event['bot_id']);
        $inbound->authorAppId = static::findAuthorAppIdOfEvent($event);
        $inbound->providerEventSubtype = $subtype;
        // only the agent's own messages and posts without a person are bot messages; a person's post through another
        // app (a user token) is that person's message
        $isOwnOrPureBotMessage = static::isOwnMessageOfEvent($event, $inbound->agentUserId, $inbound->providerAppId)
            || static::isPureBotMessageOfEvent($event);
        if ($isOwnOrPureBotMessage || ($subtype !== null && !in_array($subtype, static::READ_MESSAGE_SUBTYPES, true)) || $inbound->externalUserId === null) {
            $inbound->kind = AgentConnectionInbound::KIND_IGNORED;
            if ($isOwnOrPureBotMessage) {
                $inbound->ignoredReason = AgentConnectionInbound::IGNORED_BOT_MESSAGE;
            } elseif ($subtype !== null && !in_array($subtype, static::READ_MESSAGE_SUBTYPES, true)) {
                $inbound->ignoredReason = AgentConnectionInbound::IGNORED_SUBTYPE;
                $inbound->providerEventType = $eventType . ':' . (is_string($event['subtype']) ? $event['subtype'] : 'unknown');
            } else {
                $inbound->ignoredReason = AgentConnectionInbound::IGNORED_NO_USER;
            }
            $inbounds->add($inbound);
            return $inbounds;
        }
        $inbound->mentionsAgent = $eventType === 'app_mention'
            || ($inbound->agentUserId !== null && str_contains($rawText, '<@' . $inbound->agentUserId . '>'));
        $inbound->repliesToAgent = $inbound->isThreadReply && $inbound->agentUserId !== null
            && (string)($event['parent_user_id'] ?? '') === $inbound->agentUserId;
        $inbound->files = static::buildChatFilesOfEvent($event);
        if ($eventType === 'message' && $inbound->channelType === 'im') {
            $inbound->kind = AgentConnectionInbound::KIND_DIRECT_MESSAGE;
        } elseif ($inbound->mentionsAgent) {
            $inbound->kind = AgentConnectionInbound::KIND_MENTION;
        } elseif ($eventType === 'message' && in_array($inbound->channelType, static::READ_CHANNEL_TYPES, true)) {
            // every human message of a channel; the core decides whether a conversation reads it
            $inbound->kind = AgentConnectionInbound::KIND_MESSAGE;
        } elseif ($eventType === 'message' && $inbound->channelType === null && isset($event['thread_ts'])) {
            // a thread reply of a delivery without channel_type (older fixtures)
            $inbound->kind = AgentConnectionInbound::KIND_MESSAGE;
        } else {
            $inbound->kind = AgentConnectionInbound::KIND_IGNORED;
            $inbound->ignoredReason = AgentConnectionInbound::IGNORED_EVENT_TYPE_NOT_HANDLED;
        }
        // the mention of the bot itself is no content
        $inbound->text = trim((string)preg_replace('/<@' . ($inbound->agentUserId !== null ? preg_quote($inbound->agentUserId, '/') : '[A-Z0-9]+') . '>/', '', $rawText));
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

    /** The app a message was posted through (`app_id`, else `bot_profile.app_id`), else null */
    public static function findAuthorAppIdOfEvent(array $event): ?string
    {
        $appId = $event['app_id'] ?? (is_array($event['bot_profile'] ?? null) ? ($event['bot_profile']['app_id'] ?? null) : null);
        return is_string($appId) && $appId !== '' ? $appId : null;
    }

    /**
     * Whether a message with a `bot_id` names a person as its author through another app (a person's user token used by
     * an app): a `user` that is not the agent's bot user, no `bot_message` subtype, and an app other than the one the
     * delivery was sent to (the agent's).
     *
     * @deprecated since 0.40.2: such a message is no longer dropped but read as the person's message
     * ({@see isOwnMessageOfEvent()}, {@see isPureBotMessageOfEvent()}); the adapter no longer calls it and never sets
     * {@see AgentConnectionInbound::IGNORED_BOT_MESSAGE_WITH_PERSON}. Kept for callers of 0.40.1.
     */
    public static function isBotMessageWithPerson(AgentConnectionInbound $inbound): bool
    {
        if (!$inbound->hasBotId || $inbound->externalUserId === null || $inbound->providerEventSubtype === 'bot_message') {
            return false;
        }
        if ($inbound->agentUserId === null && $inbound->providerAppId === null) {
            return false;
        }
        if ($inbound->agentUserId !== null && $inbound->externalUserId === $inbound->agentUserId) {
            return false;
        }
        return $inbound->authorAppId === null || $inbound->authorAppId !== $inbound->providerAppId;
    }

    /**
     * Whether one Slack message (an event, or the `message` / `previous_message` an edit names) is the agent's own: its
     * `user` or its bot user (`bot_profile.user_id`) is the agent's user (`authorizations` of the delivery), or it was
     * posted through the agent's app (`app_id` / `bot_profile.app_id` equals the delivery's `api_app_id`; also with a
     * person as `user`). A message with a `bot_id` in a delivery that names neither the agent's user nor its app counts
     * as own: the agent's post cannot be ruled out there.
     *
     * @param array<string, mixed> $message
     */
    public static function isOwnMessageOfEvent(array $message, ?string $agentUserId, ?string $providerAppId): bool
    {
        $botProfile = is_array($message['bot_profile'] ?? null) ? $message['bot_profile'] : [];
        if ($agentUserId !== null && (($message['user'] ?? null) === $agentUserId || ($botProfile['user_id'] ?? null) === $agentUserId)) {
            return true;
        }
        $authorAppId = static::findAuthorAppIdOfEvent($message);
        if ($providerAppId !== null && $authorAppId !== null && $authorAppId === $providerAppId) {
            return true;
        }
        return isset($message['bot_id']) && $agentUserId === null && $providerAppId === null;
    }

    /**
     * Whether one Slack message has no person as its author: the `bot_message` subtype, a `bot_id` without a `user`, or
     * a `user` that is the posting bot's own bot user (`bot_profile.user_id`). A person's post through an app (a user
     * token: `user` is the person, the app's `bot_profile.user_id` is not) is no pure bot message.
     *
     * @param array<string, mixed> $message
     */
    public static function isPureBotMessageOfEvent(array $message): bool
    {
        if (($message['subtype'] ?? null) === 'bot_message') {
            return true;
        }
        $user = is_string($message['user'] ?? null) && $message['user'] !== '' ? $message['user'] : null;
        if (isset($message['bot_id']) && $user === null) {
            return true;
        }
        $botProfile = is_array($message['bot_profile'] ?? null) ? $message['bot_profile'] : [];
        return $user !== null && is_string($botProfile['user_id'] ?? null) && $botProfile['user_id'] === $user;
    }

    /** The app the delivery was sent to (`api_app_id`), else null */
    public static function findAppIdOfPayload(array $payload): ?string
    {
        $appId = $payload['api_app_id'] ?? null;
        return is_string($appId) && $appId !== '' ? $appId : null;
    }

    /**
     * Whether a bot or the agent itself wrote the message: the agent's own message ({@see isOwnMessageOfEvent()}) or a
     * pure bot post ({@see isPureBotMessageOfEvent()}), on the event or, for an edit or a deletion, on the message it
     * names (`message`, `previous_message`). A person's post through another app is not.
     */
    public static function isEventAuthoredByBotOrAgent(array $event, ?string $agentUserId, ?string $providerAppId = null): bool
    {
        foreach ([$event, $event['message'] ?? null, $event['previous_message'] ?? null] as $namedMessage) {
            if (is_array($namedMessage) && (static::isOwnMessageOfEvent($namedMessage, $agentUserId, $providerAppId) || static::isPureBotMessageOfEvent($namedMessage))) {
                return true;
            }
        }
        return false;
    }

    /** The agent's own user id: the bot authorization of the delivery (Events API and Socket Mode carry it) */
    public static function findAgentUserIdOfPayload(array $payload): ?string
    {
        foreach (is_array($payload['authorizations'] ?? null) ? $payload['authorizations'] : [] as $authorization) {
            if (is_array($authorization) && ($authorization['is_bot'] ?? false) && is_string($authorization['user_id'] ?? null) && $authorization['user_id'] !== '') {
                return $authorization['user_id'];
            }
        }
        return null;
    }

    /** The author's name a message event carries (`user_profile`), else null (read later through users.info) */
    public static function findAuthorNameOfEvent(array $event): ?string
    {
        $userProfile = is_array($event['user_profile'] ?? null) ? $event['user_profile'] : [];
        foreach (['display_name', 'real_name', 'name'] as $nameKey) {
            $name = $userProfile[$nameKey] ?? null;
            if (is_string($name) && trim($name) !== '') {
                return mb_substr(trim($name), 0, 120);
            }
        }
        return null;
    }

    /** The files of a message event (`files[]`): id, name, declared type and size, the private url; null without files */
    public static function buildChatFilesOfEvent(array $event): ?AgentConnectionChatFiles
    {
        $slackFiles = is_array($event['files'] ?? null) ? $event['files'] : [];
        if ($slackFiles === []) {
            return null;
        }
        $chatFiles = new AgentConnectionChatFiles();
        $maximumFilesPerMessage = static::getMaximumFilesPerMessage();
        if (count($slackFiles) > $maximumFilesPerMessage) {
            static::reportDroppedFilesOfEvent($event, count($slackFiles), $maximumFilesPerMessage);
        }
        foreach (array_slice($slackFiles, 0, $maximumFilesPerMessage) as $slackFile) {
            if (!is_array($slackFile) || !is_string($slackFile['id'] ?? null) || !preg_match('/^[A-Z0-9]{5,32}$/', $slackFile['id'])) {
                continue;
            }
            $chatFile = new AgentConnectionChatFile();
            $chatFile->fileId = $slackFile['id'];
            $chatFile->name = mb_substr((string)($slackFile['name'] ?? ($slackFile['title'] ?? $slackFile['id'])), 0, 255);
            $chatFile->declaredContentType = isset($slackFile['mimetype']) ? mb_substr((string)$slackFile['mimetype'], 0, 128) : null;
            $chatFile->declaredSizeBytes = isset($slackFile['size']) && is_numeric($slackFile['size']) ? (int)$slackFile['size'] : null;
            $privateUrl = (string)($slackFile['url_private_download'] ?? ($slackFile['url_private'] ?? ''));
            $chatFile->privateUrl = static::isSlackFileUrl($privateUrl) ? $privateUrl : null;
            $chatFiles->add($chatFile);
        }
        return $chatFiles->count() > 0 ? $chatFiles : null;
    }

    /** The most files of one message that are taken: `AI.agentConnections.operationLimits.slackMaxFilesPerMessage` */
    public static function getMaximumFilesPerMessage(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::SLACK_MAX_FILES_PER_MESSAGE, static::MAXIMUM_FILES_PER_MESSAGE);
    }

    /**
     * A message brought more files than are taken: one WARNING of the issues log names the channel, the message, the
     * count and the limit (never a file name or text), so the files beyond the limit are never lost silently. A
     * failing issues log falls back to the PHP error log.
     *
     * @param array<string, mixed> $event
     */
    public static function reportDroppedFilesOfEvent(array $event, int $fileCount, int $maximumFilesPerMessage): void
    {
        $context = [
            'provider' => 'SLACK',
            'channelId' => is_string($event['channel'] ?? null) ? mb_substr($event['channel'], 0, 64) : null,
            'messageId' => is_scalar($event['ts'] ?? null) ? mb_substr((string)$event['ts'], 0, 64) : null,
            'fileCount' => $fileCount,
            'takenFileCount' => $maximumFilesPerMessage,
            'droppedFileCount' => $fileCount - $maximumFilesPerMessage,
            'setting' => AgentLimitSettings::SLACK_MAX_FILES_PER_MESSAGE,
        ];
        $message = sprintf(
            'A Slack message carried %d files; the first %d were taken, %d were dropped (%s).',
            $fileCount,
            $maximumFilesPerMessage,
            $fileCount - $maximumFilesPerMessage,
            AgentLimitSettings::SLACK_MAX_FILES_PER_MESSAGE
        );
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable(new AgentConnectionChatFilesDroppedException($message), LogLevel::WARNING, $context);
        } catch (Throwable) {
            error_log('SlackAgentConnectionAdapter: ' . $message);
        }
    }

    /** Only Slack's own file host is ever fetched with the bot token */
    public static function isSlackFileUrl(string $url): bool
    {
        return str_starts_with($url, static::FILE_BASE_URL);
    }

    /**
     * The bytes of a file posted in the workspace, read with the bot token (`files:read`): files.info for the
     * current private url and size, the size checked against `$maxBytes` before and after the download. Only Slack's
     * file host is called; the declared type is never used (the caller measures the bytes).
     *
     * @throws AgentConnectionProviderException
     * @throws AgentConnectionRefusedException when the file is larger than `$maxBytes`
     */
    public function downloadChatFile(string $fileId, int $maxBytes): AgentConnectionChatFileDownload
    {
        $answer = $this->callApi('files.info', ['file' => $fileId], 'GET');
        $slackFile = is_array($answer['file'] ?? null) ? $answer['file'] : [];
        $declaredSize = isset($slackFile['size']) && is_numeric($slackFile['size']) ? (int)$slackFile['size'] : null;
        if ($declaredSize !== null && $declaredSize > $maxBytes) {
            throw new AgentConnectionRefusedException(sprintf('The file is larger than %d bytes.', $maxBytes));
        }
        $privateUrl = (string)($slackFile['url_private_download'] ?? ($slackFile['url_private'] ?? ''));
        if (!static::isSlackFileUrl($privateUrl)) {
            throw new AgentConnectionProviderException('Slack files.info named no file url on files.slack.com.');
        }
        $httpClient = $this->httpClient ?? new HttpClient(['timeout' => 30]);
        try {
            $response = $httpClient->request('GET', $privateUrl, [
                'headers' => ['Authorization' => 'Bearer ' . (string)$this->readSecrets()->get('token')],
                'allow_redirects' => false,
                'stream' => true,
            ]);
            $body = $response->getBody();
            $content = '';
            while (!$body->eof()) {
                $content .= $body->read(65536);
                if (strlen($content) > $maxBytes) {
                    throw new AgentConnectionRefusedException(sprintf('The file is larger than %d bytes.', $maxBytes));
                }
            }
        } catch (AgentConnectionRefusedException $tooLarge) {
            throw $tooLarge;
        } catch (AgentToolExecutionTimeoutException $executionTimeout) {
            // the tool's time limit reaches the loop as itself, never wrapped as a provider error
            throw $executionTimeout;
        } catch (Throwable $downloadFailure) {
            throw new AgentConnectionProviderException('Slack file download failed: ' . mb_substr($downloadFailure->getMessage(), 0, 200), previous: $downloadFailure);
        }
        if ($response->getStatusCode() !== 200) {
            throw new AgentConnectionProviderException('Slack file download answered HTTP ' . $response->getStatusCode() . '.');
        }
        return AgentConnectionChatFileDownload::fromNameAndContent((string)($slackFile['name'] ?? $fileId), $content);
    }

    /** The link to one message (chat.getPermalink); null when Slack names none */
    public function findPermalink(string $channelId, string $messageId): ?string
    {
        $answer = $this->callApi('chat.getPermalink', ['channel' => $channelId, 'message_ts' => $messageId], 'GET');
        $permalink = $answer['permalink'] ?? null;
        return is_string($permalink) && str_starts_with($permalink, 'https://') ? mb_substr($permalink, 0, 512) : null;
    }

    /** The name a person shows in the workspace (users.info): display name, else real name; null when Slack names none */
    public function findDisplayNameOfUser(string $externalUserId): ?string
    {
        $answer = $this->callApi('users.info', ['user' => $externalUserId], 'GET');
        $user = is_array($answer['user'] ?? null) ? $answer['user'] : [];
        $profile = is_array($user['profile'] ?? null) ? $user['profile'] : [];
        foreach ([$profile['display_name'] ?? null, $profile['real_name'] ?? null, $user['real_name'] ?? null, $user['name'] ?? null] as $name) {
            if (is_string($name) && trim($name) !== '') {
                return mb_substr(trim($name), 0, 120);
            }
        }
        return null;
    }

    /**
     * The approval card of a stored step ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionChatStepCardsService}):
     * `$cardMrkdwn` is mrkdwn the core built and escaped itself (it may name the channel as `<#C…>`), the buttons carry
     * `approval:<token>:<option>`. With `$replacesMessageId` the card is updated in place (`chat.update`): an outcome
     * line replaces the buttons. `$fallbackText` is the plain text of notifications.
     */
    public function postStepCard(string $channelId, ?string $threadId, string $cardMrkdwn, ?AgentConnectionChatButtons $chatButtons, ?string $outcomeMrkdwn, ?string $replacesMessageId, string $fallbackText): AgentConnectionSendResult
    {
        $parameters = [
            'channel' => $channelId, 'text' => static::escapeText(mb_substr($fallbackText, 0, 300)), 'unfurl_links' => false, 'unfurl_media' => false,
            'blocks' => static::buildStepCardBlocks($cardMrkdwn, $chatButtons, $outcomeMrkdwn),
        ];
        if ($replacesMessageId !== null) {
            $parameters['ts'] = $replacesMessageId;
            $answer = $this->callApi('chat.update', $parameters);
        } else {
            if ($threadId !== null) {
                $parameters['thread_ts'] = $threadId;
            }
            $answer = $this->callApi('chat.postMessage', $parameters);
        }
        $sendResult = new AgentConnectionSendResult();
        $sendResult->externalId = (string)($answer['ts'] ?? ($replacesMessageId ?? ''));
        $sendResult->channelId = (string)($answer['channel'] ?? $channelId);
        $sendResult->threadId = $threadId ?? $sendResult->externalId;
        return $sendResult;
    }

    /**
     * A line only one person sees (`chat.postEphemeral`, scope chat:write): the answer to a click or a text answer that
     * changed nothing. The line is escaped.
     */
    public function postEphemeralLine(string $channelId, ?string $threadId, string $externalUserId, string $line): void
    {
        $parameters = ['channel' => $channelId, 'user' => $externalUserId, 'text' => static::escapeText($line)];
        if ($threadId !== null) {
            $parameters['thread_ts'] = $threadId;
        }
        $this->callApi('chat.postEphemeral', $parameters);
    }

    /**
     * Block Kit of a step card: the card's mrkdwn as a section, then its buttons, or — once answered — the outcome as a
     * context line (no buttons left).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function buildStepCardBlocks(string $cardMrkdwn, ?AgentConnectionChatButtons $chatButtons, ?string $outcomeMrkdwn): array
    {
        $blocks = [['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => mb_substr($cardMrkdwn, 0, 3000)]]];
        if ($outcomeMrkdwn !== null) {
            $blocks[] = ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => mb_substr($outcomeMrkdwn, 0, 3000)]]];
            return $blocks;
        }
        $buttonsPost = new AgentConnectionChatPost();
        $buttonsPost->buttons = $chatButtons;
        $actionsBlock = static::buildBlocks($buttonsPost)[1];
        if ($actionsBlock['elements'] !== []) {
            $blocks[] = $actionsBlock;
        }
        return $blocks;
    }

    /** @return array<int, array<string, mixed>> Block Kit: the text and one actions block with the buttons */
    public static function buildBlocks(AgentConnectionChatPost $chatPost): array
    {
        $elements = [];
        foreach ($chatPost->buttons?->getElements() ?? [] as $chatButton) {
            $elements[] = static::buildButtonElement($chatButton);
        }
        return [
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => mb_substr(static::escapeTextAsMrkdwn($chatPost->text, null, $chatPost->labelledLinkUrls), 0, 3000)]],
            ['type' => 'actions', 'elements' => $elements],
        ];
    }

    /**
     * One Block Kit button: its value and an action id derived from it; a link button (`url`, https only) has no value
     * and its action id from the link. Since the permissions release.
     *
     * @return array<string, mixed>
     */
    public static function buildButtonElement(AgentConnectionChatButton $chatButton): array
    {
        $element = ['type' => 'button', 'text' => ['type' => 'plain_text', 'text' => mb_substr($chatButton->label, 0, 75)]];
        if ($chatButton->url !== null && str_starts_with($chatButton->url, 'https://')) {
            $element['url'] = mb_substr($chatButton->url, 0, 3000);
            $element['action_id'] = 'link-' . substr(hash('sha256', $chatButton->url), 0, 27);
        } else {
            $element['value'] = $chatButton->actionValue;
            $element['action_id'] = substr(hash('sha256', $chatButton->actionValue), 0, 32);
        }
        if (in_array($chatButton->style, ['primary', 'danger'], true)) {
            $element['style'] = $chatButton->style;
        }
        return $element;
    }

    /**
     * Posts (or with `$replacesMessageId` updates in place) a message of ready Block Kit blocks; `$fallbackText` is the
     * plain text of notifications. The caller builds and escapes the blocks. Since the permissions release.
     *
     * @param array<int, array<string, mixed>> $blocks
     */
    public function postBlocks(string $channelId, ?string $threadId, array $blocks, string $fallbackText, ?string $replacesMessageId = null): AgentConnectionSendResult
    {
        $parameters = ['channel' => $channelId, 'text' => static::escapeText(mb_substr($fallbackText, 0, 300)), 'unfurl_links' => false, 'unfurl_media' => false, 'blocks' => $blocks];
        if ($replacesMessageId !== null) {
            $parameters['ts'] = $replacesMessageId;
            $answer = $this->callApi('chat.update', $parameters);
        } else {
            if ($threadId !== null) {
                $parameters['thread_ts'] = $threadId;
            }
            $answer = $this->callApi('chat.postMessage', $parameters);
        }
        $sendResult = new AgentConnectionSendResult();
        $sendResult->externalId = (string)($answer['ts'] ?? ($replacesMessageId ?? ''));
        $sendResult->channelId = (string)($answer['channel'] ?? $channelId);
        $sendResult->threadId = $threadId ?? $sendResult->externalId;
        return $sendResult;
    }

    /**
     * A message of ready Block Kit blocks only one person sees (`chat.postEphemeral`): an offer with buttons for the
     * owner alone. Returns the ephemeral message's `ts` (a click names it), empty when Slack names none. Since the
     * permissions release.
     *
     * @param array<int, array<string, mixed>> $blocks
     */
    public function postEphemeralBlocks(string $channelId, ?string $threadId, string $externalUserId, array $blocks, string $fallbackText): string
    {
        $parameters = ['channel' => $channelId, 'user' => $externalUserId, 'text' => static::escapeText(mb_substr($fallbackText, 0, 300)), 'blocks' => $blocks];
        if ($threadId !== null) {
            $parameters['thread_ts'] = $threadId;
        }
        $answer = $this->callApi('chat.postEphemeral', $parameters);
        return (string)($answer['message_ts'] ?? '');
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
            } elseif ($httpMethod === 'FORM') {
                // the file upload methods take form fields, not JSON
                $options['form_params'] = $parameters;
                $httpMethod = 'POST';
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
        } catch (AgentToolExecutionTimeoutException $executionTimeout) {
            // the tool's time limit reaches the loop as itself, never wrapped as a provider error
            throw $executionTimeout;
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
