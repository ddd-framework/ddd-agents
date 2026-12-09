<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Exceptions\Connections\AgentConnectionInboundDroppedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionDroppedInboundsService;

/**
 * The list of recent drops and the warning throttle in memory instead of the cache; the issues log warnings are
 * recorded (the exception, its context and section) instead of written.
 */
class InMemoryAgentConnectionDroppedInboundsService extends AgentConnectionDroppedInboundsService
{
    /** @var array<int, array<string, mixed>> the stored drop documents, newest first */
    public array $storedDrops = [];

    /** @var array<string, bool> throttle key => set */
    public array $warningMarkers = [];

    /** @var AgentConnectionInboundDroppedException[] the warnings written, in their order (a list kept by the test) */
    public array $loggedWarnings = [];

    /** @var array<int, array<string, mixed>> the context of each warning */
    public array $loggedWarningContexts = [];

    /** @var string[] the issues log section of each warning */
    public array $loggedWarningSections = [];

    public ?string $cacheGroup = 'redis';

    public bool $sharedWithWebProcesses = true;

    public function findCacheGroup(): ?string
    {
        return $this->cacheGroup;
    }

    public function isCacheSharedWithWebProcesses(): bool
    {
        return $this->sharedWithWebProcesses;
    }

    public function describeCacheBackend(): string
    {
        return $this->sharedWithWebProcesses ? 'Redis' : 'Apc';
    }

    protected function readStoredDrops(): array
    {
        return $this->storedDrops;
    }

    protected function writeStoredDrops(array $storedDrops): void
    {
        $this->storedDrops = $storedDrops;
    }

    protected function hasWarningMarker(string $throttleKey): bool
    {
        return isset($this->warningMarkers[$throttleKey]);
    }

    protected function writeWarningMarker(string $throttleKey): void
    {
        $this->warningMarkers[$throttleKey] = true;
    }

    protected function logIssuesWarning(AgentConnectionInboundDroppedException $agentConnectionInboundDroppedException, array $context, string $section): void
    {
        $this->loggedWarnings[] = $agentConnectionInboundDroppedException;
        $this->loggedWarningContexts[] = $context;
        $this->loggedWarningSections[] = $section;
    }
}
