<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\ToolRunSets;

use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffer;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffers;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Models\Settings\AIImageModelSetting;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageModelCapabilities;
use DDD\Domain\AI\Services\AIModelCallGateService;
use DDD\Domain\AI\Services\AIModelCallUsageRecorderService;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationProviderAdapter;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService;

/** ddd-ai's image service with one fixed model on the fake provider, the module's open gate and a counting ledger */
class FakeProviderImageGenerationService extends AIImageGenerationService
{
    public ConcurrentFakeImageProviderAdapter $fakeAdapter;

    public RecordingImageUsageRecorderService $recordingLedger;

    public function __construct()
    {
        $this->fakeAdapter = new ConcurrentFakeImageProviderAdapter();
        $this->recordingLedger = new RecordingImageUsageRecorderService();
    }

    public function findModelOffers(): AIImageModelOffers
    {
        $aiModel = new AIModel();
        $aiModel->name = 'TEST.IMAGES';
        $aiModel->externalId = 'test-images';
        $aiModel->type = AIModel::TYPE_IMAGE;
        $aiImageModelSetting = new AIImageModelSetting();
        $aiImageModelSetting->imageCapabilities = AIImageModelCapabilities::fromArray([
            'textToImage' => true, 'maxImagesPerCall' => 4, 'qualities' => ['low', 'medium', 'high'], 'defaultQuality' => 'medium',
            'presetSizes' => ['square' => '1024x1024'],
        ]);
        $aiModel->settings = $aiImageModelSetting;
        $aiImageModelOffers = new AIImageModelOffers();
        $aiImageModelOffer = AIImageModelOffer::of($aiModel, 'fake');
        $aiImageModelOffers->add($aiImageModelOffer);
        return $aiImageModelOffers;
    }

    public function findProviderAdapter(string $providerName): ?AIImageGenerationProviderAdapter
    {
        return $this->fakeAdapter;
    }

    protected function getAIModelCallGateService(): AIModelCallGateService
    {
        return new AIModelCallGateService();
    }

    protected function getAIModelCallUsageRecorderService(): AIModelCallUsageRecorderService
    {
        return $this->recordingLedger;
    }
}
