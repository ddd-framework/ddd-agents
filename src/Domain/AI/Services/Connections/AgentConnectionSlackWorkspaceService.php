<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackBotIdentity;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackChannel;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackChannels;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackChannelsRead;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackUser;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackUsers;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackUsersRead;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSlackWorkspaceRead;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionInternalFailureException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionMissingScopeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRateLimitedException;
use DDD\Domain\AI\Libs\Caches\AgentDatabaseScopeCacheKeys;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\Base\Entities\ObjectSet;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Domain\AI\Libs\Connections\Slack\SlackWorkspaceLinks;
use Throwable;

/**
 * The bot's Slack workspace for the admin screens of a Slack connection: its channels (with the bot's membership, the
 * releases of the connection and their last activity) and its people (with their account links). Read only for the
 * admin; the agent's tools never read through it.
 *
 * - **Cache.** A read is kept in the connections' lock and counter cache
 *   ({@see AgentConnectionLockCacheService::getLockAndCounterCache()}) for {@see KEEP_SECONDS} and served without a
 *   provider call for {@see FRESH_SECONDS}; `refresh` asks Slack again (after an `/invite`).
 * - **Rate limits.** A 429 (or Slack's `ratelimited`) is counted against the connection like any provider error
 *   ({@see AgentConnectionsService::recordProviderCallFailure()}) and its `Retry-After` is kept: until then no read of
 *   the connection asks Slack, the screens get the last read marked stale (`isStale`) with `retryAfterSeconds`.
 * - **Missing scopes.** Without `channels:read` / `groups:read` (channels) or `users:read` (people) Slack answers
 *   `missing_scope`: the read degrades to what the connection stores (the released channels, the linked accounts) with
 *   status MISSING_SCOPE and the scopes to add. Never an error, never counted: the app has to be installed again.
 * - **Other failures** count as usual and degrade to the stored rows (status UNAVAILABLE, the last read when there is
 *   one).
 *
 * - **Workspace events** ({@see applyWorkspaceChange()}, since the bot subscribes to `member_joined_channel`,
 *   `member_left_channel`, `channel_created`, `channel_rename`, `group_rename`, `channel_archive`, `group_archive` and
 *   their unarchive): the bot joining or leaving a channel flips `botIsMember` in the cached read at once and is kept
 *   with its time (`botJoinedAt`: "invited today, 21:40"); another member's join is ignored; a created, renamed,
 *   archived or unarchived channel drops the cached read (the next read asks Slack); an archived released channel is
 *   shown as archived. A host without these events keeps the cache times above.
 *
 * Channel and user names are Slack's: foreign text. The screens show them as plain text; where a channel name reaches
 * the model or a consent card it is escaped ({@see \DDD\Infrastructure\Untrusted\UnsafeNameCharacters}).
 */
class AgentConnectionSlackWorkspaceService extends Service
{
    /** @var int A read younger than this is served from the cache */
    public const int FRESH_SECONDS = 300;

    /** @var int How long a read is kept (shown stale while Slack asks to wait or fails) */
    public const int KEEP_SECONDS = 86400;

    /** @var int How long the bot's name is kept */
    public const int BOT_NAME_SECONDS = 86400;

    /** @var string[] The scopes the channel read needs */
    public const array CHANNEL_READ_SCOPES = ['channels:read', 'groups:read'];

    /** @var string[] The scopes the people read needs (`users:read.email` adds the e-mail) */
    public const array USER_READ_SCOPES = ['users:read', 'users:read.email'];

    /** @var string The read of the channels ({@see SlackAgentConnectionAdapter::listWorkspaceChannels()}) */
    public const string READ_CHANNELS = 'channels';

    /** @var string The read of the people ({@see SlackAgentConnectionAdapter::listWorkspaceUsers()}) */
    public const string READ_USERS = 'users';

    /** @var int How long the bot's channel events (joined, left, archived) are kept */
    public const int CHANNEL_EVENTS_SECONDS = 86400 * 30;

    /** @var string[] The connection states in which the workspace is read (a person's pause included) */
    public const array READABLE_STATUSES = [AgentConnection::STATUS_CONNECTED, AgentConnection::STATUS_PAUSED];

    /**
     * The channels of the workspace merged with the connection's releases: a channel row per workspace channel, plus a
     * row per released channel the read did not return (no member data); each released row with its address id and
     * last activity.
     */
    public function readChannels(AgentConnection $agentConnection, bool $refresh = false): AgentConnectionSlackChannelsRead
    {
        $agentConnectionSlackChannelsRead = new AgentConnectionSlackChannelsRead();
        $workspaceChannels = $this->readWorkspaceRows($agentConnection, static::READ_CHANNELS, $refresh, $agentConnectionSlackChannelsRead->workspaceRead);
        $agentConnectionSlackChannelsRead->channels = $this->mergeChannelsWithReleases($agentConnection, $workspaceChannels instanceof AgentConnectionSlackChannels ? $workspaceChannels : null);
        $agentConnectionSlackChannelsRead->botName = $this->findBotName($agentConnection);
        return $agentConnectionSlackChannelsRead;
    }

    /**
     * The people of the workspace (no bots, no deleted users) merged with the connection's account links: a row per
     * person, plus a row per link whose user the read did not return; each linked row with its account, how it was
     * linked and when the account last wrote to the bot.
     */
    public function readUsers(AgentConnection $agentConnection, bool $refresh = false): AgentConnectionSlackUsersRead
    {
        $agentConnectionSlackUsersRead = new AgentConnectionSlackUsersRead();
        $workspaceUsers = $this->readWorkspaceRows($agentConnection, static::READ_USERS, $refresh, $agentConnectionSlackUsersRead->workspaceRead);
        $agentConnectionSlackUsersRead->users = $this->mergeUsersWithAccountLinks($agentConnection, $workspaceUsers instanceof AgentConnectionSlackUsers ? $workspaceUsers : null);
        return $agentConnectionSlackUsersRead;
    }

    /**
     * The bot's name in its workspace (the handle of `/invite @…`); null when it cannot be read
     * ({@see findBotIdentity()})
     */
    public function findBotName(AgentConnection $agentConnection): ?string
    {
        $botName = trim((string)$this->findBotIdentity($agentConnection)?->botName);
        return $botName !== '' ? $botName : null;
    }

    /**
     * The address of the workspace (`https://<workspace>.slack.com/`, Slack `auth.test` names it), read with the bot's
     * identity ({@see findBotIdentity()}); null when it cannot be read. Links into Slack carry it, so they open in this
     * workspace ({@see SlackWorkspaceLinks}).
     */
    public function findWorkspaceUrl(AgentConnection $agentConnection): ?string
    {
        return SlackWorkspaceLinks::normalizeWorkspaceUrl($this->findBotIdentity($agentConnection)?->teamUrl ?? null);
    }

    /**
     * Who the bot is in its workspace (Slack `auth.test`, no scope needed), cached for {@see BOT_NAME_SECONDS}; null when
     * it cannot be read. A failure here is not counted (the channel read of the same screen counts its own).
     */
    public function findBotIdentity(AgentConnection $agentConnection): ?AgentConnectionSlackBotIdentity
    {
        $cacheKey = AgentDatabaseScopeCacheKeys::buildScopedKey('agentConnectionSlackBotIdentity_' . (int)$agentConnection->id);
        $cachedBotIdentity = $this->readCache($cacheKey);
        if ($cachedBotIdentity instanceof AgentConnectionSlackBotIdentity && $cachedBotIdentity->botUserId !== '') {
            return $cachedBotIdentity;
        }
        if (!in_array($agentConnection->status, static::READABLE_STATUSES, true)) {
            return null;
        }
        try {
            $botIdentity = $this->findSlackAdapter($agentConnection)?->findBotIdentity();
        } catch (Throwable) {
            return null;
        }
        if ($botIdentity === null || $botIdentity->botUserId === '') {
            return null;
        }
        $this->writeCache($cacheKey, $botIdentity, static::BOT_NAME_SECONDS);
        return $botIdentity;
    }

    /**
     * Follows a change of the workspace's channels (an inbound of kind WORKSPACE_CHANGE): the bot joining or leaving a
     * channel updates the cached channel read and is kept with its time; another member's join or leave is ignored; a
     * created, renamed, archived or unarchived channel drops the cached read. Never calls Slack except for the bot's
     * own id (cached).
     *
     * @return string what happened (for the inbound event row and logs)
     */
    public function applyWorkspaceChange(AgentConnection $agentConnection, AgentConnectionInbound $inbound): string
    {
        $channelId = (string)$inbound->channelId;
        if ($channelId === '') {
            return 'ignored: no channel';
        }
        $occurredAt = $inbound->occurredAt ?? time();
        if (in_array($inbound->workspaceChange, [AgentConnectionInbound::WORKSPACE_CHANGE_MEMBER_JOINED, AgentConnectionInbound::WORKSPACE_CHANGE_MEMBER_LEFT], true)) {
            $botUserId = $this->findBotIdentity($agentConnection)?->botUserId;
            if ($botUserId === null) {
                return 'ignored: the bot\'s own id is not known';
            }
            if ((string)$inbound->externalUserId !== $botUserId) {
                return 'ignored: another member';
            }
            $botIsMember = $inbound->workspaceChange === AgentConnectionInbound::WORKSPACE_CHANGE_MEMBER_JOINED;
            $this->recordChannelEvent($agentConnection, $channelId, ['botIsMember' => $botIsMember, 'botMembershipChangedAt' => $occurredAt]);
            $this->setBotMembershipInCachedChannels($agentConnection, $channelId, $botIsMember);
            return ($botIsMember ? 'bot joined ' : 'bot left ') . $channelId;
        }
        if ($inbound->workspaceChange === AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_ARCHIVED) {
            $this->recordChannelEvent($agentConnection, $channelId, ['archivedAt' => $occurredAt]);
        } elseif ($inbound->workspaceChange === AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_UNARCHIVED) {
            $this->recordChannelEvent($agentConnection, $channelId, ['archivedAt' => null]);
        } elseif ($inbound->workspaceChange !== AgentConnectionInbound::WORKSPACE_CHANGE_CHANNEL_CHANGED) {
            return 'ignored: unknown workspace change';
        }
        $this->deleteCache($this->getWorkspaceCacheKey($agentConnection, static::READ_CHANNELS));
        return 'channel list changed (' . strtolower((string)$inbound->workspaceChange) . ' ' . $channelId . ')';
    }

    /** The bot's membership in the cached channel read; a channel the read does not hold drops the read (it was invisible) */
    /**
     * The name of one channel for a card or a consent line, as Slack has it (not escaped; the caller escapes it): from
     * the cached channel read (any age), else from its own cache, else `conversations.info` once, kept for
     * {@see KEEP_SECONDS}. Never waits and never fails: null while Slack's wait of a 429 runs, without the scope, on any
     * error (a miss is kept for {@see FRESH_SECONDS}), or for a connection that is not readable. Not counted against the
     * connection: a name is no work of the agent.
     */
    public function findChannelName(AgentConnection $agentConnection, string $channelId): ?string
    {
        $cachedEntry = $this->readCache($this->getWorkspaceCacheKey($agentConnection, static::READ_CHANNELS));
        $cachedChannels = is_array($cachedEntry) && ($cachedEntry['rows'] ?? null) instanceof AgentConnectionSlackChannels ? $cachedEntry['rows'] : null;
        $cachedChannel = $cachedChannels?->findByChannelId($channelId);
        if ($cachedChannel !== null && $cachedChannel->name !== '' && $cachedChannel->name !== $channelId) {
            return $cachedChannel->name;
        }
        $channelNameCacheKey = $this->getChannelNameCacheKey($agentConnection, $channelId);
        $cachedChannelName = $this->readCache($channelNameCacheKey);
        if (is_string($cachedChannelName)) {
            return $cachedChannelName !== '' ? $cachedChannelName : null;
        }
        if (!in_array($agentConnection->status, static::READABLE_STATUSES, true)) {
            return null;
        }
        $now = time();
        $retryUntil = $this->readCache($this->getRetryUntilKey($agentConnection));
        if (is_int($retryUntil) && $retryUntil > $now) {
            return null;
        }
        try {
            $channelName = $this->findSlackAdapter($agentConnection)?->findChannelName($channelId);
        } catch (AgentConnectionRateLimitedException $rateLimited) {
            $this->writeCache($this->getRetryUntilKey($agentConnection), $now + $rateLimited->getRetryAfterSeconds(), $rateLimited->getRetryAfterSeconds());
            return null;
        } catch (Throwable) {
            $this->writeCache($channelNameCacheKey, '', static::FRESH_SECONDS);
            return null;
        }
        $this->writeCache($channelNameCacheKey, (string)$channelName, $channelName !== null ? static::KEEP_SECONDS : static::FRESH_SECONDS);
        return $channelName;
    }

    protected function getChannelNameCacheKey(AgentConnection $agentConnection, string $channelId): string
    {
        return AgentDatabaseScopeCacheKeys::buildScopedKey('agentConnectionSlackChannelName_' . (int)$agentConnection->id . '_' . preg_replace('/[^A-Za-z0-9]/', '', $channelId));
    }

    protected function setBotMembershipInCachedChannels(AgentConnection $agentConnection, string $channelId, bool $botIsMember): void
    {
        $cacheKey = $this->getWorkspaceCacheKey($agentConnection, static::READ_CHANNELS);
        $cachedEntry = $this->readCache($cacheKey);
        $cachedChannels = is_array($cachedEntry) && ($cachedEntry['rows'] ?? null) instanceof AgentConnectionSlackChannels ? $cachedEntry['rows'] : null;
        $cachedChannel = $cachedChannels?->findByChannelId($channelId);
        if ($cachedChannel === null) {
            $this->deleteCache($cacheKey);
            return;
        }
        $cachedChannel->botIsMember = $botIsMember;
        $this->writeCache($cacheKey, $cachedEntry, static::KEEP_SECONDS);
    }

    /**
     * The kept events of the bot's channels: channel id => `botIsMember`, `botMembershipChangedAt`, `archivedAt` (unix
     * seconds). An implementation detail of the cache, never returned.
     *
     * @return array<string, array<string, int|bool|null>>
     */
    protected function readChannelEvents(AgentConnection $agentConnection): array
    {
        $channelEvents = $this->readCache('agentConnectionSlackChannelEvents_' . (int)$agentConnection->id);
        return is_array($channelEvents) ? $channelEvents : [];
    }

    /** @param array<string, int|bool|null> $values */
    protected function recordChannelEvent(AgentConnection $agentConnection, string $channelId, array $values): void
    {
        $channelEvents = $this->readChannelEvents($agentConnection);
        $channelEvents[$channelId] = $values + ($channelEvents[$channelId] ?? []);
        $this->writeCache('agentConnectionSlackChannelEvents_' . (int)$agentConnection->id, $channelEvents, static::CHANNEL_EVENTS_SECONDS);
    }

    protected function getWorkspaceCacheKey(AgentConnection $agentConnection, string $readKind): string
    {
        return AgentDatabaseScopeCacheKeys::buildScopedKey('agentConnectionSlackWorkspace_' . $readKind . '_' . (int)$agentConnection->id);
    }

    /**
     * The rows of one read: fresh from the cache, else from Slack (then cached), else the last read or null; the outcome
     * is written into `$workspaceRead`
     */
    protected function readWorkspaceRows(AgentConnection $agentConnection, string $readKind, bool $refresh, AgentConnectionSlackWorkspaceRead $workspaceRead): ?ObjectSet
    {
        $now = time();
        $cacheKey = $this->getWorkspaceCacheKey($agentConnection, $readKind);
        $cachedEntry = $this->readCache($cacheKey);
        $cachedRows = is_array($cachedEntry) && ($cachedEntry['rows'] ?? null) instanceof ObjectSet ? $cachedEntry['rows'] : null;
        $cachedReadAt = is_array($cachedEntry) && is_int($cachedEntry['readAt'] ?? null) ? $cachedEntry['readAt'] : null;

        if (!in_array($agentConnection->status, static::READABLE_STATUSES, true)) {
            return $this->degrade($workspaceRead, AgentConnectionSlackWorkspaceRead::STATUS_UNAVAILABLE, $cachedRows, $cachedReadAt,
                sprintf('The connection is %s: connect it again to read the workspace.', (string)$agentConnection->status));
        }
        if (!$refresh && $cachedRows !== null && $cachedReadAt !== null && $now - $cachedReadAt < static::FRESH_SECONDS) {
            $workspaceRead->status = AgentConnectionSlackWorkspaceRead::STATUS_READ;
            $workspaceRead->readAt = DateTime::fromTimestamp($cachedReadAt);
            return $cachedRows;
        }
        $retryUntil = $this->readCache($this->getRetryUntilKey($agentConnection));
        if (is_int($retryUntil) && $retryUntil > $now) {
            $workspaceRead->retryAfterSeconds = $retryUntil - $now;
            return $this->degrade($workspaceRead, AgentConnectionSlackWorkspaceRead::STATUS_RATE_LIMITED, $cachedRows, $cachedReadAt, 'Slack asked to wait before the next read.');
        }

        try {
            $slackAdapter = $this->findSlackAdapter($agentConnection);
            if ($slackAdapter === null) {
                throw new AgentConnectionInternalFailureException('The connection has no Slack adapter here.');
            }
            $workspaceRows = $readKind === static::READ_USERS ? $slackAdapter->listWorkspaceUsers() : $slackAdapter->listWorkspaceChannels();
        } catch (AgentConnectionMissingScopeException $missingScope) {
            // the app was installed without the scope: degrade to the stored rows, never count it against the connection
            $workspaceRead->missingScopes = $missingScope->getNeededScopes() !== [] ? $missingScope->getNeededScopes() : $this->getScopesOfRead($readKind);
            return $this->degrade($workspaceRead, AgentConnectionSlackWorkspaceRead::STATUS_MISSING_SCOPE, null, null,
                'The Slack app needs the scopes ' . implode(', ', $workspaceRead->missingScopes) . ': add them and install the app again.');
        } catch (AgentConnectionRateLimitedException $rateLimited) {
            $this->writeCache($this->getRetryUntilKey($agentConnection), $now + $rateLimited->getRetryAfterSeconds(), $rateLimited->getRetryAfterSeconds());
            $this->getAgentConnectionsService()->recordProviderCallFailure($agentConnection, $rateLimited, 'admin workspace read');
            $workspaceRead->retryAfterSeconds = $rateLimited->getRetryAfterSeconds();
            return $this->degrade($workspaceRead, AgentConnectionSlackWorkspaceRead::STATUS_RATE_LIMITED, $cachedRows, $cachedReadAt, 'Slack asked to wait before the next read.');
        } catch (Throwable $readFailure) {
            $this->getAgentConnectionsService()->recordProviderCallFailure($agentConnection, $readFailure, 'admin workspace read');
            return $this->degrade($workspaceRead, AgentConnectionSlackWorkspaceRead::STATUS_UNAVAILABLE, $cachedRows, $cachedReadAt, mb_substr($readFailure->getMessage(), 0, 300));
        }
        $this->writeCache($cacheKey, ['readAt' => $now, 'rows' => $workspaceRows], static::KEEP_SECONDS);
        $workspaceRead->status = AgentConnectionSlackWorkspaceRead::STATUS_READ;
        $workspaceRead->readAt = DateTime::fromTimestamp($now);
        return $workspaceRows;
    }

    /** A read that did not reach Slack: the status, a note and the last read (stale) when there is one */
    protected function degrade(AgentConnectionSlackWorkspaceRead $workspaceRead, string $status, ?ObjectSet $cachedRows, ?int $cachedReadAt, string $note): ?ObjectSet
    {
        $workspaceRead->status = $status;
        $workspaceRead->note = $note;
        if ($cachedRows === null) {
            return null;
        }
        $workspaceRead->isStale = true;
        $workspaceRead->readAt = $cachedReadAt !== null ? DateTime::fromTimestamp($cachedReadAt) : null;
        return $cachedRows;
    }

    /** @return string[] the scopes a read needs */
    protected function getScopesOfRead(string $readKind): array
    {
        return $readKind === static::READ_USERS ? static::USER_READ_SCOPES : static::CHANNEL_READ_SCOPES;
    }

    /** Workspace channels (copies) with the releases and their last activity; the released channels the read did not return added */
    protected function mergeChannelsWithReleases(AgentConnection $agentConnection, ?AgentConnectionSlackChannels $workspaceChannels): AgentConnectionSlackChannels
    {
        $agentConnectionSlackChannels = new AgentConnectionSlackChannels();
        foreach ($workspaceChannels?->getElements() ?? [] as $workspaceChannel) {
            $agentConnectionSlackChannel = clone $workspaceChannel;
            $agentConnectionSlackChannel->addressId = null;
            $agentConnectionSlackChannel->lastActiveAt = null;
            $agentConnectionSlackChannel->botJoinedAt = null;
            $agentConnectionSlackChannel->isArchived = false;
            $agentConnectionSlackChannels->add($agentConnectionSlackChannel);
        }
        $agentConnectionAddresses = $this->getAgentConnectionsService()->findAddressesOfConnection($agentConnection);
        $releasedChannelIds = [];
        foreach ($agentConnectionAddresses->getElements() as $agentConnectionAddress) {
            $channelId = (string)$agentConnectionAddress->externalAddress;
            if ($channelId === '') {
                continue;
            }
            $releasedChannelIds[] = $channelId;
            $agentConnectionSlackChannel = $agentConnectionSlackChannels->findByChannelId($channelId);
            if ($agentConnectionSlackChannel === null) {
                $agentConnectionSlackChannel = new AgentConnectionSlackChannel();
                $agentConnectionSlackChannel->channelId = $channelId;
                $agentConnectionSlackChannel->name = trim((string)$agentConnectionAddress->displayName) !== '' ? ltrim(trim((string)$agentConnectionAddress->displayName), '#') : $channelId;
                $agentConnectionSlackChannels->add($agentConnectionSlackChannel);
            }
            $agentConnectionSlackChannel->addressId = isset($agentConnectionAddress->id) ? (int)$agentConnectionAddress->id : null;
        }
        foreach ($this->readChannelEvents($agentConnection) as $channelId => $channelEvent) {
            $agentConnectionSlackChannel = $agentConnectionSlackChannels->findByChannelId((string)$channelId);
            if ($agentConnectionSlackChannel === null) {
                continue;
            }
            if (($channelEvent['botIsMember'] ?? null) === true && $agentConnectionSlackChannel->botIsMember !== false && is_int($channelEvent['botMembershipChangedAt'] ?? null)) {
                $agentConnectionSlackChannel->botJoinedAt = DateTime::fromTimestamp($channelEvent['botMembershipChangedAt']);
            }
            // an archived channel leaves the workspace read; a released one stays, marked
            $agentConnectionSlackChannel->isArchived = is_int($channelEvent['archivedAt'] ?? null);
        }
        if ($releasedChannelIds !== []) {
            $lastInbound = $this->getAgentConnectionThreadsService()->findLastInboundByChannelOfConnection($agentConnection);
            $lastDone = $this->getAgentConnectionActionTargetsService()->findLastDoneByTargetOfConnection($agentConnection, $releasedChannelIds);
            foreach ($releasedChannelIds as $channelId) {
                $agentConnectionSlackChannel = $agentConnectionSlackChannels->findByChannelId($channelId);
                $inboundAt = $lastInbound->findLastActiveAt($channelId);
                $doneAt = $lastDone->findLastActiveAt($channelId);
                $agentConnectionSlackChannel->lastActiveAt = $inboundAt !== null && ($doneAt === null || $inboundAt >= $doneAt) ? $inboundAt : $doneAt;
            }
        }
        return $agentConnectionSlackChannels->sortByName();
    }

    /** Workspace people (copies) with their account links; the links whose user the read did not return added */
    protected function mergeUsersWithAccountLinks(AgentConnection $agentConnection, ?AgentConnectionSlackUsers $workspaceUsers): AgentConnectionSlackUsers
    {
        $agentConnectionSlackUsers = new AgentConnectionSlackUsers();
        foreach ($workspaceUsers?->getElements() ?? [] as $workspaceUser) {
            $agentConnectionSlackUser = clone $workspaceUser;
            $agentConnectionSlackUser->accountLinkId = null;
            $agentConnectionSlackUser->accountId = null;
            $agentConnectionSlackUser->verificationMethod = null;
            $agentConnectionSlackUser->lastWithBotAt = null;
            $agentConnectionSlackUsers->add($agentConnectionSlackUser);
        }
        $agentConnectionAccountLinks = $this->getAgentConnectionsService()->findAccountLinksOfConnection($agentConnection);
        if ($agentConnectionAccountLinks->count() > 0) {
            $lastInboundByAccount = $this->getAgentConnectionThreadsService()->findLastInboundByOpeningAccountOfConnection($agentConnection);
            foreach ($agentConnectionAccountLinks->getElements() as $agentConnectionAccountLink) {
                $userId = (string)$agentConnectionAccountLink->externalUserId;
                if ($userId === '') {
                    continue;
                }
                $agentConnectionSlackUser = $agentConnectionSlackUsers->findByUserId($userId);
                if ($agentConnectionSlackUser === null) {
                    $agentConnectionSlackUser = new AgentConnectionSlackUser();
                    $agentConnectionSlackUser->userId = $userId;
                    $agentConnectionSlackUser->name = trim((string)$agentConnectionAccountLink->externalDisplayName) !== '' ? trim((string)$agentConnectionAccountLink->externalDisplayName) : $userId;
                    $agentConnectionSlackUsers->add($agentConnectionSlackUser);
                }
                $agentConnectionSlackUser->accountLinkId = isset($agentConnectionAccountLink->id) ? (int)$agentConnectionAccountLink->id : null;
                $agentConnectionSlackUser->accountId = $agentConnectionAccountLink->accountId;
                $agentConnectionSlackUser->verificationMethod = $agentConnectionAccountLink->verificationMethod;
                $agentConnectionSlackUser->lastWithBotAt = $agentConnectionAccountLink->accountId !== null ? $lastInboundByAccount->findLastActiveAt((string)$agentConnectionAccountLink->accountId) : null;
            }
        }
        return $agentConnectionSlackUsers->sortLinkedFirstByName();
    }

    /** The connection's Slack adapter; null when its provider is no Slack */
    protected function findSlackAdapter(AgentConnection $agentConnection): ?SlackAgentConnectionAdapter
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $adapter = $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
        return $adapter instanceof SlackAgentConnectionAdapter ? $adapter : null;
    }

    protected function getRetryUntilKey(AgentConnection $agentConnection): string
    {
        return AgentDatabaseScopeCacheKeys::buildScopedKey('agentConnectionSlackRetryUntil_' . (int)$agentConnection->id);
    }

    /** A cached value; null on a miss or when the cache fails (never an error) */
    protected function readCache(string $cacheKey): mixed
    {
        try {
            $cachedValue = $this->getWorkspaceCache()->get($cacheKey);
        } catch (Throwable) {
            return null;
        }
        return $cachedValue === false ? null : $cachedValue;
    }

    /** Stores a value; a cache that fails leaves the next read to ask Slack again */
    protected function writeCache(string $cacheKey, mixed $value, int $ttlSeconds): void
    {
        try {
            $this->getWorkspaceCache()->set($cacheKey, $value, $ttlSeconds);
        } catch (Throwable) {
            // not cached
        }
    }

    protected function deleteCache(string $cacheKey): void
    {
        try {
            $this->getWorkspaceCache()->delete($cacheKey);
        } catch (Throwable) {
            // the read ages out with its TTL
        }
    }

    /** The cache of the reads and the wait after a 429: the connections' lock and counter cache, shared by every process */
    protected function getWorkspaceCache(): Cache
    {
        /** @var AgentConnectionLockCacheService $agentConnectionLockCacheService */
        $agentConnectionLockCacheService = DDDService::instance()->getService(AgentConnectionLockCacheService::class);
        return $agentConnectionLockCacheService->getLockAndCounterCache();
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }

    protected function getAgentConnectionThreadsService(): AgentConnectionThreadsService
    {
        /** @var AgentConnectionThreadsService $agentConnectionThreadsService */
        $agentConnectionThreadsService = DDDService::instance()->getService(AgentConnectionThreadsService::class);
        return $agentConnectionThreadsService;
    }

    protected function getAgentConnectionActionTargetsService(): AgentConnectionActionTargetsService
    {
        /** @var AgentConnectionActionTargetsService $agentConnectionActionTargetsService */
        $agentConnectionActionTargetsService = DDDService::instance()->getService(AgentConnectionActionTargetsService::class);
        return $agentConnectionActionTargetsService;
    }
}
