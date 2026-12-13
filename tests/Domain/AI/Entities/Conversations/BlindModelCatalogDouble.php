<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations;

use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Services\AIModelsService;

/** A model catalog that knows a seeing model and a blind one; every other name is unknown. */
class BlindModelCatalogDouble extends AIModelsService
{
    public function getAIModelByName(string $aiModelName): ?AIModel
    {
        if (!in_array($aiModelName, ['TEST.SEEING', 'TEST.BLIND'], true)) {
            return null;
        }
        $aIModel = new AIModel();
        $aIModel->name = $aiModelName;
        $aIModel->hasVisionCapabilities = $aiModelName === 'TEST.SEEING';
        return $aIModel;
    }
}
