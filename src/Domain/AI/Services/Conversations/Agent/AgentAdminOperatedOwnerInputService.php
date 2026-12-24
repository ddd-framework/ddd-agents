<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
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

    /** @var string The prefix of the cache key that carries a conversation's stamps to the worker (+ the conversation id) */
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

    /**
     * The admin account id stamped on the owner input at `$messageIndex` (id `$messageId`) of `$conversation`: this
     * process's stamp, else the cache entry a dispatching process wrote. Null without a stamp — fail closed: an expired
     * or deleted entry, a cache that is down or not shared with the worker, a recovered turn.
     */
    public function findAdminAccountIdOfOwnerInput(AIConversation $conversation, int $messageIndex, int $messageId): ?int
    {
        $adminAccountId = $conversation->getAgentWorkingState()?->findAdminAccountIdOfOwnerMessage($messageIndex, $messageId);
        if ($adminAccountId !== null || !isset($conversation->id)) {
            return $adminAccountId;
        }
        $stamp = $this->readStampsFromCache((int)$conversation->id)[$messageIndex] ?? null;
        return is_array($stamp) && (int)($stamp['messageId'] ?? 0) === $messageId && (int)($stamp['adminAccountId'] ?? 0) > 0
            ? (int)$stamp['adminAccountId']
            : null;
    }

    /**
     * Deletes the stamps of the rows a finished turn answered (index at or below `$answeredUpToMessageIndex`) from the
     * cache and from this process: execution state ends with the turn. A stamp of a newer row stays for its own turn.
     */
    public function forgetStampsAnsweredByTurn(AIConversation $conversation, int $answeredUpToMessageIndex): void
    {
        $agentWorkingState = $conversation->getAgentWorkingState();
        if ($agentWorkingState?->adminOperatedOwnerMessages !== null) {
            foreach ($agentWorkingState->adminOperatedOwnerMessages->getElements() as $adminOperatedOwnerMessage) {
                if ($adminOperatedOwnerMessage->messageIndex <= $answeredUpToMessageIndex) {
                    $agentWorkingState->adminOperatedOwnerMessages->remove($adminOperatedOwnerMessage);
                }
            }
        }
        if (!isset($conversation->id)) {
            return;
        }
        $stamps = $this->readStampsFromCache((int)$conversation->id);
        if ($stamps === []) {
            return;
        }
        $remainingStamps = array_filter($stamps, static fn (int $messageIndex): bool => $messageIndex > $answeredUpToMessageIndex, ARRAY_FILTER_USE_KEY);
        if (count($remainingStamps) !== count($stamps)) {
            $this->writeStampsToCache((int)$conversation->id, $remainingStamps);
        }
    }

    /** Adds one stamp to the conversation's cache entry (read, add, write; the TTL restarts) */
    protected function writeStampToCache(int $conversationId, int $messageIndex, int $messageId, int $adminAccountId): void
    {
        $stamps = $this->readStampsFromCache($conversationId);
        $stamps[$messageIndex] = ['messageId' => $messageId, 'adminAccountId' => $adminAccountId];
        $this->writeStampsToCache($conversationId, $stamps);
    }

    /**
     * The conversation's stamps in the cache, message index => [messageId, adminAccountId]; empty on a miss or a cache
     * error (fail closed).
     *
     * @return array<int, array{messageId: int, adminAccountId: int}>
     */
    protected function readStampsFromCache(int $conversationId): array
    {
        $stampsCache = $this->findStampsCache();
        if ($stampsCache === null) {
            return [];
        }
        try {
            $stamps = $stampsCache->get(static::CACHE_KEY_PREFIX . $conversationId);
        } catch (\Throwable) {
            return [];
        }
        return is_array($stamps) ? $stamps : [];
    }

    /**
     * Writes the conversation's stamps (empty = deletes the entry). A cache error is swallowed: the fact is lost and
     * reads as "no admin".
     *
     * @param array<int, array{messageId: int, adminAccountId: int}> $stamps
     */
    protected function writeStampsToCache(int $conversationId, array $stamps): void
    {
        $stampsCache = $this->findStampsCache();
        if ($stampsCache === null) {
            return;
        }
        try {
            if ($stamps === []) {
                $stampsCache->delete(static::CACHE_KEY_PREFIX . $conversationId);
                return;
            }
            $stampsCache->set(static::CACHE_KEY_PREFIX . $conversationId, $stamps, static::CACHE_TTL_SECONDS);
        } catch (\Throwable) {
        }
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
