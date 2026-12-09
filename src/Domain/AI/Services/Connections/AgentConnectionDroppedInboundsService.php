<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbound;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDroppedInbounds;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionInboundDroppedException;
use DDD\Infrastructure\Cache\Apc;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use Psr\Log\LogLevel;
use Throwable;

/**
 * The inbound events that may have cost a person's message ({@see AgentConnectionDroppedInbound::isReportedAsWarning()}):
 *
 * - a WARNING of the issues log ({@see AgentConnectionInboundDroppedException}), one error group per reason, adapter
 *   reason and workspace, at most one line per group every {@see WARNING_INTERVAL_SECONDS} (a channel full of edits
 *   is not a flood of lines);
 * - the list of recent drops ({@see findRecentDroppedInbounds()}, `app:agent:connections:inbound-drops`): the newest
 *   {@see MAXIMUM_KEPT_DROPS} in the cache of the connections' locks and counters ({@see AgentConnectionLockCacheService}:
 *   `lockCacheGroup`, else Redis or Valkey when configured), kept {@see KEPT_DROPS_TTL_SECONDS}. Two drops of the same
 *   moment may overwrite each other's entry: a diagnosis aid, never a record.
 *
 * Nothing here ever throws into the dispatch: a cache or log that fails costs its entry, never the delivery's answer.
 * Override points: {@see getCache()}, {@see readStoredDrops()}, {@see writeStoredDrops()}, {@see hasWarningMarker()},
 * {@see writeWarningMarker()}, {@see logIssuesWarning()}.
 */
class AgentConnectionDroppedInboundsService
{
    public const string RECENT_DROPS_CACHE_KEY = 'agentConnectionInboundDrops.recent';
    public const string WARNING_THROTTLE_CACHE_KEY_PREFIX = 'agentConnectionInboundDrops.warned.';
    public const int MAXIMUM_KEPT_DROPS = 100;
    public const int KEPT_DROPS_TTL_SECONDS = Cache::CACHE_TTL_ONE_WEEK;
    public const int WARNING_INTERVAL_SECONDS = Cache::CACHE_TTL_TEN_MINUTES;

    /** Keeps the drop in the list of recent drops and writes its warning when its group's interval has passed */
    public function reportDroppedInbound(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): void
    {
        $this->rememberDroppedInbound($agentConnectionDroppedInbound);
        if ($this->claimWarningOfGroup($agentConnectionDroppedInbound)) {
            $this->writeIssuesLogWarning($agentConnectionDroppedInbound);
        }
    }

    /** Puts the drop in front of the list of recent drops, cut at {@see MAXIMUM_KEPT_DROPS} */
    public function rememberDroppedInbound(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): void
    {
        try {
            $storedDrops = $this->readStoredDrops();
            array_unshift($storedDrops, $agentConnectionDroppedInbound->toStoredArray());
            $this->writeStoredDrops(array_slice($storedDrops, 0, static::MAXIMUM_KEPT_DROPS));
        } catch (Throwable) {
            // a cache that fails costs the entry, never the dispatch
        }
    }

    /** The newest drops first, at most `$limit` (1 to {@see MAXIMUM_KEPT_DROPS}) */
    public function findRecentDroppedInbounds(int $limit): AgentConnectionDroppedInbounds
    {
        $agentConnectionDroppedInbounds = new AgentConnectionDroppedInbounds();
        $limit = max(1, min($limit, static::MAXIMUM_KEPT_DROPS));
        try {
            $storedDrops = $this->readStoredDrops();
        } catch (Throwable) {
            return $agentConnectionDroppedInbounds;
        }
        foreach (array_slice($storedDrops, 0, $limit) as $storedDrop) {
            if (is_array($storedDrop)) {
                $agentConnectionDroppedInbound = AgentConnectionDroppedInbound::fromStoredArray($storedDrop);
                $agentConnectionDroppedInbounds->add($agentConnectionDroppedInbound);
            }
        }
        return $agentConnectionDroppedInbounds;
    }

    /** The cache group of the list ({@see AgentConnectionLockCacheService::resolveLockAndCounterCacheGroup()}); null = Core's default group */
    public function findCacheGroup(): ?string
    {
        /** @var AgentConnectionLockCacheService $agentConnectionLockCacheService */
        $agentConnectionLockCacheService = DDDService::instance()->getService(AgentConnectionLockCacheService::class);
        return $agentConnectionLockCacheService->resolveLockAndCounterCacheGroup();
    }

    /**
     * Whether the console sees what the web processes kept: false for APCu, which every process family (PHP-FPM, each
     * console run) keeps for itself — then the list shows only the drops of the process that reads it
     */
    public function isCacheSharedWithWebProcesses(): bool
    {
        try {
            return !$this->getCache() instanceof Apc;
        } catch (Throwable) {
            return false;
        }
    }

    /** The short class name of the cache backend (`Redis`, `Apc`, …), for the command's header */
    public function describeCacheBackend(): string
    {
        try {
            $cacheClassNameParts = explode('\\', get_class($this->getCache()));
            return (string)end($cacheClassNameParts);
        } catch (Throwable $cacheFailure) {
            return 'unavailable (' . get_class($cacheFailure) . ')';
        }
    }

    /**
     * Whether this drop writes the warning of its group now: the first drop of a group within
     * {@see WARNING_INTERVAL_SECONDS} does. A cache that cannot answer lets every drop write it.
     */
    protected function claimWarningOfGroup(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): bool
    {
        $throttleKey = static::WARNING_THROTTLE_CACHE_KEY_PREFIX . sha1($agentConnectionDroppedInbound->buildIssuesGroupKey());
        try {
            if ($this->hasWarningMarker($throttleKey)) {
                return false;
            }
            $this->writeWarningMarker($throttleKey);
        } catch (Throwable) {
            return true;
        }
        return true;
    }

    protected function hasWarningMarker(string $throttleKey): bool
    {
        return $this->getCache()->get($throttleKey) !== null;
    }

    protected function writeWarningMarker(string $throttleKey): void
    {
        $this->getCache()->set($throttleKey, 1, static::WARNING_INTERVAL_SECONDS);
    }

    /** One WARNING of the issues log: the drop's line as message, its names and keys as context; never text or user content */
    protected function writeIssuesLogWarning(AgentConnectionDroppedInbound $agentConnectionDroppedInbound): void
    {
        $section = $agentConnectionDroppedInbound->inboundMode === AgentConnectionsConfiguration::SLACK_INBOUND_SOCKET_MODE
            ? IssuesLogService::LOG_MESSAGE_SECTION_CLI
            : IssuesLogService::LOG_MESSAGE_SECTION_HTTP;
        try {
            $this->logIssuesWarning(
                AgentConnectionInboundDroppedException::ofDroppedInbound($agentConnectionDroppedInbound),
                ['agentConnectionInboundDrop' => $agentConnectionDroppedInbound->toStoredArray()],
                $section,
            );
        } catch (Throwable) {
            error_log('AgentConnectionDroppedInboundsService: ' . $agentConnectionDroppedInbound->describe());
        }
    }

    /** @param array<string, mixed> $context */
    protected function logIssuesWarning(AgentConnectionInboundDroppedException $agentConnectionInboundDroppedException, array $context, string $section): void
    {
        /** @var IssuesLogService $issuesLogService */
        $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
        $issuesLogService->logThrowable($agentConnectionInboundDroppedException, LogLevel::WARNING, $context, section: $section);
    }

    protected function getCache(): Cache
    {
        return Cache::instance($this->findCacheGroup());
    }

    /**
     * The kept drops, newest first, as storage documents
     *
     * @return array<int, mixed>
     */
    protected function readStoredDrops(): array
    {
        $storedDrops = $this->getCache()->get(static::RECENT_DROPS_CACHE_KEY);
        return is_array($storedDrops) ? array_values($storedDrops) : [];
    }

    /** @param array<int, array<string, mixed>> $storedDrops the kept drops, newest first */
    protected function writeStoredDrops(array $storedDrops): void
    {
        $this->getCache()->set(static::RECENT_DROPS_CACHE_KEY, $storedDrops, static::KEPT_DROPS_TTL_SECONDS);
    }
}
