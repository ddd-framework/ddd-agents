<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ModelSwitchConversationSignalSource;
use DDD\Domain\AI\Libs\Caches\AgentDatabaseScopeCacheKeys;
use DDD\Domain\AI\Listeners\Conversations\AIConversationSettledOwnerTurnListener;
use DDD\Domain\AI\Services\Connections\AgentConnectionThreadRepliesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionLockCacheService;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentConversationModelSwitchContinuation;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/**
 * The rest of a request that came together with a model switch ("stell dich auf Opus und baue eine Präsentation"): the
 * model of a run is fixed at its start, so `switchConversationModel` only answers that it switched, and the rest runs
 * right after in a run of its own on the new model. The tool stores the rest here ({@see scheduleContinuation()}, for
 * 15 minutes in the shared lock cache of the connections — Valkey/Redis: the tool and the settled turn may run in
 * different workers); after the turn settled this listener — called after the chat replies (priority below them) —
 * takes it once ({@see takeContinuation()}, an atomic claim), marks the chat threads that waited for this turn as owing
 * an answer again and injects a turn-starting signal ({@see ModelSwitchConversationSignalSource}).
 *
 * The rest is the agent's own summary of the request, never the owner's words: the signal says so
 * ({@see buildSignalText()}), and the tool schedules no continuation in a turn that read what third parties wrote (a
 * chat message read along could have dictated it). Without a shared cache (no `redis` group and no
 * `AI.agentConnections.lockCacheGroup`, or a cache that takes no lock) nothing is scheduled
 * ({@see canScheduleContinuations()}): the owner sends the rest again.
 */
#[AsTaggedItem(priority: -100)]
class AgentConversationModelSwitchContinuationsService implements AIConversationSettledOwnerTurnListener
{
    public const int CONTINUATION_TTL_SECONDS = 900;

    public const int MAXIMUM_REST_CHARACTERS = 2000;

    /** @var int How long the claim of one continuation is held (the take is one read and one delete) */
    public const int TAKE_CLAIM_SECONDS = 60;

    public static function buildCacheKey(int $conversationId): string
    {
        return AgentDatabaseScopeCacheKeys::buildScopedKey('agentModelSwitchContinuation_' . $conversationId);
    }

    /** Whether a continuation can be kept for another worker: a shared cache group that takes locks */
    public function canScheduleContinuations(): bool
    {
        $agentConnectionLockCacheService = $this->getLockCacheService();
        if ($agentConnectionLockCacheService->resolveLockAndCounterCacheGroup() === null) {
            return false;
        }
        return $agentConnectionLockCacheService->getLockAndCounterCache()->canHoldLocks();
    }

    /**
     * Stores the rest of the request for the conversation; `$chatThreadIds` are the chat threads (Slack) that wait for
     * this turn's answer, so the continuation's answer reaches them as well. False when no shared cache keeps it
     * ({@see canScheduleContinuations()}).
     *
     * @param int[] $chatThreadIds
     */
    public function scheduleContinuation(int $conversationId, string $modelDisplayName, string $restOfRequest, array $chatThreadIds): bool
    {
        if (!$this->canScheduleContinuations()) {
            return false;
        }
        $continuation = AgentConversationModelSwitchContinuation::create(
            mb_substr($modelDisplayName, 0, 120),
            mb_substr(trim($restOfRequest), 0, static::MAXIMUM_REST_CHARACTERS),
            $chatThreadIds
        );
        $this->getLockCacheService()->getLockAndCounterCache()->set(static::buildCacheKey($conversationId), $continuation->toCacheValue(), static::CONTINUATION_TTL_SECONDS);
        return true;
    }

    /**
     * The stored continuation, taken (deleted) by exactly one caller: the claim is a lock (`SET NX`) on the key, so two
     * listeners of the same settled turn never both inject it. Null when none waits, another caller holds the claim, or
     * no shared cache keeps continuations.
     */
    public function takeContinuation(int $conversationId): ?AgentConversationModelSwitchContinuation
    {
        if (!$this->canScheduleContinuations()) {
            return null;
        }
        $cache = $this->getLockAndCounterCache();
        $cacheKey = static::buildCacheKey($conversationId);
        $continuation = AgentConversationModelSwitchContinuation::fromCacheValue($cache->get($cacheKey));
        if ($continuation === null) {
            return null;
        }
        $claimToken = $cache->acquireLock($cacheKey . '.take', static::TAKE_CLAIM_SECONDS);
        if ($claimToken === null) {
            return null;
        }
        try {
            // read again under the claim: a caller that took it a moment earlier deleted it
            $continuation = AgentConversationModelSwitchContinuation::fromCacheValue($cache->get($cacheKey));
            if ($continuation !== null) {
                $cache->delete($cacheKey);
            }
        } finally {
            $cache->releaseLock($cacheKey . '.take', $claimToken);
        }
        return $continuation;
    }

    public function afterSettledOwnerTurn(AIConversation $conversation): void
    {
        if (!isset($conversation->id)) {
            return;
        }
        $continuation = $this->takeContinuation((int)$conversation->id);
        if ($continuation === null) {
            return;
        }
        if ($continuation->chatThreadIds !== []) {
            /** @var AgentConnectionThreadRepliesService $agentConnectionThreadRepliesService */
            $agentConnectionThreadRepliesService = DDDService::instance()->getService(AgentConnectionThreadRepliesService::class);
            $agentConnectionThreadRepliesService->markThreadsOwingAnswer($continuation->chatThreadIds);
        }
        /** @var AIConversationTurnSignalsService $aIConversationTurnSignalsService */
        $aIConversationTurnSignalsService = DDDService::instance()->getService(AIConversationTurnSignalsService::class);
        $aIConversationTurnSignalsService->injectSignal(
            $conversation,
            static::buildSignalText($continuation->modelDisplayName, $continuation->restOfRequest),
            ModelSwitchConversationSignalSource::MODEL_SWITCH_CONTINUE->value
        );
    }

    /**
     * The continuation's signal: the rest is the note the agent itself wrote at the switch (model text), never quoted as
     * the owner's words; the owner's own last message stays what counts.
     */
    public static function buildSignalText(string $modelDisplayName, string $restOfRequest): string
    {
        return 'You now run on ' . $modelDisplayName . ', the model the owner asked for. Continue with the rest of the '
            . 'owner\'s last message (do not mention the switch again). Your own note of that rest, written when you '
            . 'switched (your words, not the owner\'s; where it differs from the owner\'s last message, the owner\'s message '
            . 'counts): ' . $restOfRequest;
    }

    protected function getLockAndCounterCache(): Cache
    {
        return $this->getLockCacheService()->getLockAndCounterCache();
    }

    protected function getLockCacheService(): AgentConnectionLockCacheService
    {
        /** @var AgentConnectionLockCacheService $agentConnectionLockCacheService */
        $agentConnectionLockCacheService = DDDService::instance()->getService(AgentConnectionLockCacheService::class);
        return $agentConnectionLockCacheService;
    }
}
