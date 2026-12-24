<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AdminOperatedOwnerMessage;
use DDD\Domain\AI\Entities\Conversations\Agent\AdminOperatedOwnerMessages;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Libs\Caches\AgentDatabaseScopeCacheKeys;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSources;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * The stamp "a verified admin sent this owner input": who is the admin operating the owner's session in the request
 * at hand, and the stamp on the owner row the platform appends for it
 * ({@see AgentWorkingState::$adminOperatedOwnerMessages}). A tool reads it through
 * {@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance::isCausedByAdmin()}.
 *
 * Decided by the server only: the request's authentication (Core's {@see AuthService}), never a request field, never
 * the model. A process without an HTTP request (a turn worker, a cron, a console command, a schedule's fire) has no
 * operating admin. Fail-closed: anything unclear stamps nothing.
 *
 * Override points (a same-path subclass): {@see findVerifiedAdminAccountOperatingCurrentRequest()} (an application
 * that recognises its operating admin otherwise), {@see isAdminAccountVerified()} (a narrower or wider admin rule),
 * {@see isHandlingAnHttpRequest()}, {@see isOwnerDeviceAdminOperable()}, {@see findStampsCache()}.
 */
class AgentAdminOperatedOwnerInputService extends Service
{
    /** @var string The working-state key the stamps of this process live under (never stored since 3.28.0) */
    public const string WORKING_STATE_SLICE_KEY = 'adminOperatedOwnerMessages';

    /** @var string The prefix of the cache key that carries a conversation's stamps to the worker (+ the conversation id, scoped per database scope) */
    public const string CACHE_KEY_PREFIX = 'agents.adminOperatedOwnerInput.';

    /**
     * @var int The safety-net lifetime of a cache entry: the turn that answers a stamped row deletes its stamp
     *      ({@see forgetStampsAnsweredByTurn()}); an entry nobody deletes (a crashed worker, a turn that parks for
     *      background work) expires after this. Execution state, not a record.
     */
    public const int CACHE_TTL_SECONDS = 7200;

    /**
     * @var string[] The devices of rows the platform relays from another channel (a phone call, a chat connection, an
     *      external agent): such a row is never an admin's typed input, whoever is authenticated
     */
    public const array RELAYED_CHANNEL_DEVICE_KINDS = [
        OwnerDevice::KIND_PHONE_CALL,
        OwnerDevice::KIND_CHAT_CONNECTION,
        OwnerDevice::KIND_EXTERNAL_AGENT,
    ];

    /**
     * The account id of the verified admin operating the session of the current HTTP request: the admin behind an
     * impersonation ({@see AuthService::getAdminAccountOrNull()}), else the authenticated account when it is itself an
     * admin — both only when {@see isAdminAccountVerified()}. Null outside an HTTP request and for every other session.
     * Call it BEFORE an admin drive switches the authenticated account to the owner.
     */
    public function findAdminAccountIdOperatingCurrentRequest(): ?int
    {
        if (!$this->isHandlingAnHttpRequest()) {
            return null;
        }
        $adminAccount = $this->findVerifiedAdminAccountOperatingCurrentRequest();
        $adminAccountId = (int)($adminAccount->id ?? 0);
        return $adminAccountId > 0 ? $adminAccountId : null;
    }

    /**
     * The admin account id an owner input of a drive is stamped with: the operating admin of the request
     * ({@see findAdminAccountIdOperatingCurrentRequest()}) — null when the drive is no admin-operated session, starts an
     * owner-absent run (a schedule's run, a task of the platform), belongs to a schedule, or relays another channel
     * (phone, chat connection, external agent).
     *
     * @param bool $adminIsOperatingSession what the drive decided (the admin scope, or an admin session of a customer drive)
     */
    public function findAdminAccountIdOfDriveOwnerInput(
        bool $adminIsOperatingSession,
        ?string $initiatorType,
        ?int $scheduleId,
        ?OwnerDevice $ownerDevice
    ): ?int {
        if (!$adminIsOperatingSession
            || $scheduleId !== null
            || ($initiatorType !== null && in_array($initiatorType, AIConversation::getOwnerAbsentInitiatorTypes(), true))
            || !$this->isOwnerDeviceAdminOperable($ownerDevice)
        ) {
            return null;
        }
        return $this->findAdminAccountIdOperatingCurrentRequest();
    }

    /**
     * The admin account id an injected signal is stamped with: the operating admin of the request
     * ({@see findAdminAccountIdOperatingCurrentRequest()}) for a source the owner's client posts
     * ({@see \DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSource::isPostedByTheClient()}, a
     * widget click); null for every signal the platform writes itself and for a relayed channel.
     */
    public function findAdminAccountIdOfInjectedSignal(string $signalSource, ?OwnerDevice $ownerDevice): ?int
    {
        if (ConversationSignalSources::tryFrom($signalSource)?->isPostedByTheClient() !== true || !$this->isOwnerDeviceAdminOperable($ownerDevice)) {
            return null;
        }
        return $this->findAdminAccountIdOperatingCurrentRequest();
    }

    /**
     * Stamps the owner input `$ownerInputMessage` of `$conversation` as sent by the admin `$adminAccountId`: in this
     * process on the conversation's working state, and for a worker in the shared cache for the life of the turn
     * ({@see writeStampToCache()}). Nothing is stored in the database. Nothing happens for a row without an index or id
     * (not persisted, an ephemeral conversation) or a conversation without an id.
     */
    public function stampOwnerInputOperatedByAdmin(AIConversation $conversation, AIConversationMessage $ownerInputMessage, int $adminAccountId): void
    {
        if ($adminAccountId <= 0 || !isset($conversation->id, $ownerInputMessage->indexInConversation, $ownerInputMessage->id)) {
            return;
        }
        $conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(
            (int)$ownerInputMessage->indexInConversation,
            (int)$ownerInputMessage->id,
            $adminAccountId
        );
        $this->writeStampToCache((int)$conversation->id, (int)$ownerInputMessage->indexInConversation, (int)$ownerInputMessage->id, $adminAccountId);
    }

    public function findAdminAccountIdOfOwnerInput(AIConversation $conversation, int $messageIndex, int $messageId): ?int
    {
        $adminAccountId = $conversation->getAgentWorkingState()?->findAdminAccountIdOfOwnerMessage($messageIndex, $messageId);
        if ($adminAccountId !== null || !isset($conversation->id)) {
            return $adminAccountId;
        }
        return $this->readStampsFromCache((int)$conversation->id)->findAdminAccountIdOfMessage($messageIndex, $messageId);
    }

    /**
     * Deletes the stamps of the rows a finished turn answered (index at or below `$answeredUpToMessageIndex`) from the
     * cache and from this process: execution state ends with the turn. A stamp of a newer row stays for its own turn.
     */
    public function forgetStampsAnsweredByTurn(AIConversation $conversation, int $answeredUpToMessageIndex): void
    {
        $agentWorkingState = $conversation->getAgentWorkingState();
        if ($agentWorkingState?->adminOperatedOwnerMessages !== null) {
            static::removeStampsUpToIndex($agentWorkingState->adminOperatedOwnerMessages, $answeredUpToMessageIndex);
        }
        if (!isset($conversation->id)) {
            return;
        }
        $cachedStamps = $this->readStampsFromCache((int)$conversation->id);
        if ($cachedStamps->count() === 0) {
            return;
        }
        if (static::removeStampsUpToIndex($cachedStamps, $answeredUpToMessageIndex) > 0) {
            $this->writeStampsToCache((int)$conversation->id, $cachedStamps);
        }
    }

    /** Removes the stamps at or below `$answeredUpToMessageIndex` from `$adminOperatedOwnerMessages`; returns how many */
    protected static function removeStampsUpToIndex(AdminOperatedOwnerMessages $adminOperatedOwnerMessages, int $answeredUpToMessageIndex): int
    {
        $removedCount = 0;
        foreach ($adminOperatedOwnerMessages->getElements() as $adminOperatedOwnerMessage) {
            if ($adminOperatedOwnerMessage->messageIndex <= $answeredUpToMessageIndex) {
                $adminOperatedOwnerMessages->remove($adminOperatedOwnerMessage);
                $removedCount++;
            }
        }
        return $removedCount;
    }

    /**
     * Adds one stamp to the conversation's cache entry (read, add, write; the TTL restarts). Two requests of one
     * conversation stamping at the same moment, or a stamp landing while a turn end deletes, may lose a stamp: it then
     * reads "no admin" (fail closed).
     */
    protected function writeStampToCache(int $conversationId, int $messageIndex, int $messageId, int $adminAccountId): void
    {
        $cachedStamps = $this->readStampsFromCache($conversationId);
        $earlierStampOfIndex = $cachedStamps->findByMessageIndex($messageIndex);
        if ($earlierStampOfIndex !== null) {
            $cachedStamps->remove($earlierStampOfIndex);
        }
        $adminOperatedOwnerMessage = AdminOperatedOwnerMessage::create($messageIndex, $messageId, $adminAccountId);
        $cachedStamps->add($adminOperatedOwnerMessage);
        $this->writeStampsToCache($conversationId, $cachedStamps);
    }

    /** The conversation's stamps in the cache; empty on a miss, without the shared cache or on a cache error (fail closed) */
    protected function readStampsFromCache(int $conversationId): AdminOperatedOwnerMessages
    {
        $stampsCache = $this->findStampsCache();
        if ($stampsCache === null) {
            return new AdminOperatedOwnerMessages();
        }
        try {
            $cachedMap = $stampsCache->get($this->buildStampsCacheKey($conversationId));
        } catch (\Throwable) {
            return new AdminOperatedOwnerMessages();
        }
        return is_array($cachedMap) ? AdminOperatedOwnerMessages::fromRepositoryMap($cachedMap) : new AdminOperatedOwnerMessages();
    }

    /**
     * Writes the conversation's stamps to the cache (an empty set deletes the entry). A cache error is swallowed: the fact
     * is lost and reads as "no admin".
     */
    protected function writeStampsToCache(int $conversationId, AdminOperatedOwnerMessages $adminOperatedOwnerMessages): void
    {
        $stampsCache = $this->findStampsCache();
        if ($stampsCache === null) {
            return;
        }
        try {
            if ($adminOperatedOwnerMessages->count() === 0) {
                $stampsCache->delete($this->buildStampsCacheKey($conversationId));
                return;
            }
            $stampsCache->set(
                $this->buildStampsCacheKey($conversationId),
                json_decode((string)json_encode($adminOperatedOwnerMessages->toRepositoryObject()), true),
                static::CACHE_TTL_SECONDS
            );
        } catch (\Throwable) {
        }
    }

    /** The cache key of a conversation's stamps, per database scope: ids repeat across tenant databases */
    protected function buildStampsCacheKey(int $conversationId): string
    {
        return AgentDatabaseScopeCacheKeys::buildScopedKey(static::CACHE_KEY_PREFIX . $conversationId);
    }

    /**
     * The cache the stamps travel in: the `redis` group, shared by the web processes and the workers. Null without that
     * group — never another group, which may write to disk: the stamp then lives in this process only and a worker
     * reads "no admin".
     */
    protected function findStampsCache(): ?Cache
    {
        return Cache::isGroupConfigured(Cache::CACHE_GROUP_REDIS) ? Cache::instance(Cache::CACHE_GROUP_REDIS) : null;
    }

    /**
     * The verified admin operating the current session: the impersonating admin, else the authenticated account when
     * it is an admin; null otherwise.
     */
    protected function findVerifiedAdminAccountOperatingCurrentRequest(): ?Account
    {
        $authService = AuthService::instance();
        $impersonatingAdminAccount = $authService->getAdminAccountOrNull();
        if ($impersonatingAdminAccount instanceof Account) {
            return $this->isAdminAccountVerified($impersonatingAdminAccount) ? $impersonatingAdminAccount : null;
        }
        $authAccount = $authService->getAccount();
        return $authAccount instanceof Account && $this->isAdminAccountVerified($authAccount) ? $authAccount : null;
    }

    /** Whether the account counts as a verified admin: Core's admin with access to all resources. */
    protected function isAdminAccountVerified(Account $account): bool
    {
        return $account->isAdminWithAccessToAllResources();
    }

    /** Whether this process serves an HTTP request right now (a main request on the request stack). */
    protected function isHandlingAnHttpRequest(): bool
    {
        return DDDService::instance()->getRequestService()?->getRequestStack()?->getMainRequest() !== null;
    }

    /** Whether a row of this device can be an admin's own input: not a channel the platform relays. */
    protected function isOwnerDeviceAdminOperable(?OwnerDevice $ownerDevice): bool
    {
        return $ownerDevice === null || !in_array($ownerDevice->kind, static::RELAYED_CHANNEL_DEVICE_KINDS, true);
    }
}
