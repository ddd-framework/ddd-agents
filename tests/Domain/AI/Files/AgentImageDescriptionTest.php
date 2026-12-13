<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Files;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Files\Images\AgentGeneratedImageFiles;
use DDD\Domain\AI\Entities\ImageGeneration\AIGeneratedImage;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageOperation;
use DDD\Domain\AI\Services\Files\AgentImageGenerationService;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImageSetGenerateRequestDto;
use PHPUnit\Framework\TestCase;

/**
 * The drive's search read an AI picture's whole prompt from its description: style words ("hand-drawn", "vocabulary
 * card") made almost every picture match. The description holds only what the picture shows; the prompt, the model and
 * the kind are the version comment, which the drive keeps but does not index.
 */
class AgentImageDescriptionTest extends TestCase
{
    public function testTheDescriptionIsTheSubjectElseTheFileNameElseAPlainLine(): void
    {
        self::assertSame('a lion cub sleeping on a rock', AgentImageGenerationService::buildDescription("  a lion cub\n sleeping on a rock ", 'lion'));
        self::assertSame('lion', AgentImageGenerationService::buildDescription(null, 'lion'));
        self::assertSame('lion', AgentImageGenerationService::buildDescription('  ', 'lion'));
        self::assertSame(AgentImageGenerationService::DESCRIPTION_WITHOUT_SUBJECT, AgentImageGenerationService::buildDescription(null, null));
        self::assertSame(AgentImageGenerationService::SUBJECT_MAX_CHARACTERS, mb_strlen(AgentImageGenerationService::buildDescription(str_repeat('a', 400), null)));
    }

    public function testTheProvenanceCarriesKindModelAndTheWholePrompt(): void
    {
        $agentGeneratedImageFiles = new AgentGeneratedImageFiles();
        $agentGeneratedImageFiles->operation = AIImageOperation::GENERATE;
        $agentGeneratedImageFiles->modelExternalId = 'image-model-1';
        $agentGeneratedImageFiles->providerName = 'provider';
        $agentGeneratedImageFiles->size = '1024x1024';
        $callProvenance = new AgentToolCallProvenance();
        $callProvenance->conversationId = 77;
        $prompt = "Precise, expressive hand-drawn artwork, vocabulary card\n\na lion cub sleeping on a rock";

        $provenance = (new AgentImageGenerationService())->buildProvenance($agentGeneratedImageFiles, $prompt, new AIGeneratedImage(), $callProvenance);

        self::assertStringStartsWith('AI image (generate) · model image-model-1 (provider)', $provenance);
        self::assertStringContainsString('Prompt: ' . $prompt, $provenance);
        self::assertStringContainsString('Conversation 77', $provenance);
        self::assertLessThanOrEqual(AgentImageGenerationService::PROVENANCE_MAX_CHARACTERS, mb_strlen((new AgentImageGenerationService())->buildProvenance($agentGeneratedImageFiles, str_repeat('word ', 1000), new AIGeneratedImage(), $callProvenance)));
    }

    public function testASetItemPassesItsOwnTextAsTheSubject(): void
    {
        $requestDto = new AgentImageSetGenerateRequestDto();
        $requestDto->sharedDescription = 'Precise, expressive hand-drawn artwork, vocabulary card';
        $requestDto->items = [['label' => 'lion', 'prompt' => 'a lion cub sleeping on a rock'], ['label' => 'zebra', 'prompt' => 'a zebra foal']];

        $delegationTasks = AgentImageGenerationMCPPackage::buildToolRunTasksOfImageSet($requestDto);

        self::assertSame('a lion cub sleeping on a rock', $delegationTasks[0]['toolArguments']['subject']);
        self::assertStringContainsString('hand-drawn', $delegationTasks[0]['toolArguments']['prompt'], 'the provider still gets the whole prompt');
    }
}
