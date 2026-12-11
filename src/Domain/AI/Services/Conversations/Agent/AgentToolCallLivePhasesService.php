<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallLivePhase;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallLivePhases;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallPhase;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallPhases;
use DDD\Domain\AI\Libs\Caches\AgentDatabaseScopeCacheKeys;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * The phase a running tool call is in, for the live strip of the conversation view ("erfasst die Seite · 0:48 von
 * höchstens 190 s"): held in the shared cache per conversation and call, never a row per tick
 *. The finished phases land in the call's outcome when it ends.
 *
 * Fail-open: a cache that cannot be reached loses the live phase, never the call.
 */
class AgentToolCallLivePhasesService extends Service
{
    /** How long a phase stays readable without a refresh; longer than every tool's own limit */
    public const int LIVE_PHASE_TTL_SECONDS = 3600;

    /** Keeps the phase of a running call readable for the readers of its conversation */
    public function holdLivePhase(int $conversationId, string $toolCallId, ToolCallPhase $toolCallPhase): void
    {
        try {
            $cache = $this->cache();
            if ($cache === null) {
                return;
            }
            $livePhasesKey = static::buildLivePhasesKey($conversationId);
            $livePhases = $cache->get($livePhasesKey);
            $livePhases = is_array($livePhases) ? $livePhases : [];
            $livePhases[$toolCallId] = $toolCallPhase->toObject();
            $cache->set($livePhasesKey, $livePhases, self::LIVE_PHASE_TTL_SECONDS);
        } catch (Throwable $cacheFailure) {
            DDDService::instance()->getLogger()->info('[AgentToolCallLivePhases] not held', ['reason' => $cacheFailure::class . ': ' . mb_substr($cacheFailure->getMessage(), 0, 200)]);
        }
    }

    /** Forgets the live phase of a call that ended */
    public function forgetLivePhase(int $conversationId, string $toolCallId): void
    {
        try {
            $cache = $this->cache();
            if ($cache === null) {
                return;
            }
            $livePhasesKey = static::buildLivePhasesKey($conversationId);
            $livePhases = $cache->get($livePhasesKey);
            if (!is_array($livePhases) || !array_key_exists($toolCallId, $livePhases)) {
                return;
            }
            unset($livePhases[$toolCallId]);
            $livePhases === [] ? $cache->delete($livePhasesKey) : $cache->set($livePhasesKey, $livePhases, self::LIVE_PHASE_TTL_SECONDS);
        } catch (Throwable $cacheFailure) {
            DDDService::instance()->getLogger()->info('[AgentToolCallLivePhases] not forgotten', ['reason' => $cacheFailure::class . ': ' . mb_substr($cacheFailure->getMessage(), 0, 200)]);
        }
    }

    /**
     * The live phases of the running calls of a conversation, keyed by the provider's call id; empty when none runs
     * or the cache is not reachable.
     *
     * @return ToolCallLivePhases
     */
    public function findLivePhases(int $conversationId): ToolCallLivePhases
    {
        $toolCallLivePhases = new ToolCallLivePhases();
        try {
            $livePhases = $this->cache()?->get(static::buildLivePhasesKey($conversationId));
        } catch (Throwable) {
            return $toolCallLivePhases;
        }
        if (!is_array($livePhases)) {
            return $toolCallLivePhases;
        }
        foreach ($livePhases as $toolCallId => $storedPhase) {
            $storedObject = json_decode((string)json_encode($storedPhase));
            if (!is_object($storedObject)) {
                continue;
            }
            $toolCallPhase = new ToolCallPhase();
            $toolCallPhase->setPropertiesFromObject($storedObject, false);
            $toolCallLivePhase = ToolCallLivePhase::of((string)$toolCallId, $toolCallPhase);
            $toolCallLivePhases->add($toolCallLivePhase);
        }
        return $toolCallLivePhases;
    }

    /** The phases of a call as one set, for a reader of the running call */
    public function findLivePhasesOfCall(int $conversationId, string $toolCallId): ToolCallPhases
    {
        $toolCallPhases = new ToolCallPhases();
        $livePhase = $this->findLivePhases($conversationId)->findPhaseOfCall($toolCallId);
        if ($livePhase !== null) {
            $toolCallPhases->add($livePhase);
        }
        return $toolCallPhases;
    }

    public static function buildLivePhasesKey(int $conversationId): string
    {
        return AgentDatabaseScopeCacheKeys::buildScopedKey('agent.toolCallLivePhases.' . $conversationId);
    }

    protected function cache(): ?Cache
    {
        try {
            return Cache::instance(Cache::CACHE_GROUP_REDIS);
        } catch (Throwable) {
            return null;
        }
    }
}
