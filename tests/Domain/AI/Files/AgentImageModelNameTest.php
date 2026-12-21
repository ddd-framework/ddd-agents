<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Files;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Files\AgentFileToStore;
use DDD\Domain\AI\Entities\Files\Images\AgentGeneratedImageFiles;
use DDD\Domain\AI\Entities\Files\Images\AgentImageGenerationSettings;
use DDD\Domain\AI\Entities\ImageGeneration\AIGeneratedImage;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageOperation;
use DDD\Domain\AI\Services\Files\AgentImageGenerationService;
use DDD\Domain\Common\Entities\MediaItems\AIImageKind;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A host that records where an AI picture came from ("AI · <model>") read only the AI mark of the file it got: the
 * file a picture tool hands to the sink now names the model beside the mark.
 */
class AgentImageModelNameTest extends UnitTestCase
{
    public function testTheFileOfAGeneratedPictureNamesTheModelBesideTheMark(): void
    {
        $agentFileToStore = $this->buildFileToStoreOfOperation(AIImageOperation::GENERATE, 'gpt-image-1');

        self::assertSame(AIImageKind::GENERATED, $agentFileToStore->aiImageKind);
        self::assertSame('gpt-image-1', $agentFileToStore->aiModelName);
    }

    public function testAnEditedPictureNamesItsModelToo(): void
    {
        $agentFileToStore = $this->buildFileToStoreOfOperation(AIImageOperation::EDIT, 'gemini-image');

        self::assertSame(AIImageKind::EDITED, $agentFileToStore->aiImageKind);
        self::assertSame('gemini-image', $agentFileToStore->aiModelName);
    }

    public function testWithoutAModelNameNoneIsRecorded(): void
    {
        self::assertNull($this->buildFileToStoreOfOperation(AIImageOperation::GENERATE, '  ')->aiModelName);
        self::assertNull((new AgentFileToStore())->aiModelName);
    }

    protected function buildFileToStoreOfOperation(string $operation, string $modelName): AgentFileToStore
    {
        $agentGeneratedImageFiles = new AgentGeneratedImageFiles();
        $agentGeneratedImageFiles->operation = $operation;
        $agentGeneratedImageFiles->modelName = $modelName;
        $aiGeneratedImage = new AIGeneratedImage();
        $aiGeneratedImage->bytes = 'not a picture';
        $agentImageGenerationService = new class extends AgentImageGenerationService {
            public function buildFileToStoreForTest(
                AIGeneratedImage $aiGeneratedImage,
                AgentGeneratedImageFiles $agentGeneratedImageFiles,
                AgentImageGenerationSettings $settings
            ): AgentFileToStore {
                return $this->buildFileToStore($aiGeneratedImage, $agentGeneratedImageFiles, 'a red bicycle', null, null, new AgentToolCallProvenance(), $settings);
            }
        };
        return $agentImageGenerationService->buildFileToStoreForTest($aiGeneratedImage, $agentGeneratedImageFiles, AgentImageGenerationSettings::fromConfig());
    }
}
