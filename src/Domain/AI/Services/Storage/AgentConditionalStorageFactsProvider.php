<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Storage;

/**
 * A storage facts provider whose places exist only while its feature can run (the image tools need a configured
 * provider and a file sink). While {@see isStatingStorage()} is false it does not count for
 * {@see AgentStorageFactsService::hasProviders()}, so `describeStorage` is not offered on its account alone.
 */
interface AgentConditionalStorageFactsProvider extends AgentStorageFactsProvider
{
    /** Whether the provider has places in this installation now (cheap: configuration only, no write) */
    public function isStatingStorage(): bool;
}
