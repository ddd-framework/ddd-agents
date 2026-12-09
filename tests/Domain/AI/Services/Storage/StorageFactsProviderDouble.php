<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Storage;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Storage\AgentStoragePlace;
use DDD\Domain\AI\Entities\Storage\AgentStoragePlaces;
use DDD\Domain\AI\Services\Storage\AgentStorageFactsProvider;

/** A provider that answers the places it was given (a fresh copy each time, as a live provider builds them anew) */
class StorageFactsProviderDouble implements AgentStorageFactsProvider
{
    /** @var array<int, array<string, mixed>> the places as property maps */
    protected array $placeProperties;

    /** @param array<int, array<string, mixed>> $placeProperties */
    public function __construct(array $placeProperties)
    {
        $this->placeProperties = $placeProperties;
    }

    public function findStoragePlaces(?AgentToolCallProvenance $callProvenance): AgentStoragePlaces
    {
        $agentStoragePlaces = new AgentStoragePlaces();
        foreach ($this->placeProperties as $properties) {
            $agentStoragePlace = new AgentStoragePlace();
            foreach ($properties as $propertyName => $propertyValue) {
                $agentStoragePlace->$propertyName = $propertyValue;
            }
            $agentStoragePlaces->add($agentStoragePlace);
        }
        return $agentStoragePlaces;
    }
}
