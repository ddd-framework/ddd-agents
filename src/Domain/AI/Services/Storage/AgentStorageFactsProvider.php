<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Storage;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Storage\AgentStoragePlaces;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * The places where a package's tools keep files, read from its LIVE configuration (the drive service's system folders
 * and trash, the sandbox's zone lifetimes, the browser's web root folder), so the agent's knowledge of its own storage
 * never drifts from what the platform does. Every service carrying the tag contributes
 * ({@see AgentStorageFactsService}); `describeStorage` lists the places, a tool that stores a file names the lifetime of
 * its folder ({@see AgentStorageFactsService::describeStoredUnder()}).
 *
 * Keep it cheap: no write, at most one read the package caches anyway. A setting that cannot be read is stated in the
 * place (`lifetime unknown: …`), never left out silently.
 */
#[AutoconfigureTag(AgentStorageFactsProvider::TAG)]
interface AgentStorageFactsProvider
{
    public const string TAG = 'ai.agent_storage_facts_provider';

    /**
     * The places of this package for the call (null: no call, e.g. a console or an answer text built outside a tool);
     * empty when the package keeps nothing in this installation (switched off).
     */
    public function findStoragePlaces(?AgentToolCallProvenance $callProvenance): AgentStoragePlaces;
}
