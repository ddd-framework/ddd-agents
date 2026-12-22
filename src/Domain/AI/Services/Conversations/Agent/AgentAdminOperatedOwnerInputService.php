<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSources;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Common\Entities\Accounts\Account;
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
 * {@see isHandlingAnHttpRequest()}, {@see isOwnerDeviceAdminOperable()}, {@see persistAdminOperatedOwnerMessagesSlice()}.
 */
class AgentAdminOperatedOwnerInputService extends Service
{
    /** @var string The working-state slice the stamps are written to */
    public const string WORKING_STATE_SLICE_KEY = 'adminOperatedOwnerMessages';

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
     * Stamps the owner input `$ownerInputMessage` of `$conversation` as sent by the admin `$adminAccountId` and writes
     * the slice. Nothing happens for a row without an index or id (not persisted, an ephemeral conversation) or a
     * conversation without an id.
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
        $this->persistAdminOperatedOwnerMessagesSlice($conversation);
    }

    /** Writes the stamps' working-state slice of `$conversation` (merged key by key onto the stored map). */
    protected function persistAdminOperatedOwnerMessagesSlice(AIConversation $conversation): void
    {
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        $aIConversationsService->persistAgentWorkingStateSlice($conversation, static::WORKING_STATE_SLICE_KEY);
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
