<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Storage;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Files\Images\AgentImageGenerationSettings;
use DDD\Domain\AI\Entities\Storage\AgentStoragePlace;
use DDD\Domain\AI\Entities\Storage\AgentStoragePlaces;
use DDD\Domain\AI\Services\Files\AgentImageGenerationService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * The storage place of the image tools for `describeStorage`: the visible folder `AI.agentImageGeneration.folderName`
 * of the own drive. Its lifetime, scan and cleanup are the drive's place of that path
 * ({@see AgentStoragePlace::$lifetimeFromDrivePath}), so only the drive states them. Nothing while the tools are not
 * offered.
 */
class AgentImageGenerationStorageFactsProviderService extends Service implements AgentConditionalStorageFactsProvider
{
    /** The images folder is a place only while the image tools can run (a provider is configured, a sink keeps files) */
    public function isStatingStorage(): bool
    {
        /** @var AgentImageGenerationService $agentImageGenerationService */
        $agentImageGenerationService = DDDService::instance()->getService(AgentImageGenerationService::class);
        return $agentImageGenerationService->isAvailable();
    }

    public function findStoragePlaces(?AgentToolCallProvenance $callProvenance): AgentStoragePlaces
    {
        $agentStoragePlaces = new AgentStoragePlaces();
        if (!$this->isStatingStorage()) {
            return $agentStoragePlaces;
        }
        $folderPath = AgentImageGenerationSettings::fromConfig()->folderName . '/';
        $imagesPlace = new AgentStoragePlace();
        $imagesPlace->system = 'AI images';
        $imagesPlace->location = $folderPath;
        $imagesPlace->drivePathPrefix = $folderPath;
        $imagesPlace->lifetimeFromDrivePath = $folderPath;
        $imagesPlace->holds = 'every picture the image tools made (generated, edited, enhanced, cut out), each a new file with prompt, model and sources in its description';
        $imagesPlace->note = 'Visible to the people of the space. Delete a result only when the owner asks; the originals of an edit are never touched.';
        $agentStoragePlaces->add($imagesPlace);
        return $agentStoragePlaces;
    }
}
