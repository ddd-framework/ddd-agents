<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffer;
use DDD\Domain\AI\Entities\ImageGeneration\AIImageModelOffers;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Entities\Models\Settings\AIImageModelSetting;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageModelCapabilities;
use DDD\Domain\AI\Entities\Models\Settings\Images\AIImageQualityPrices;
use DDD\Domain\AI\Services\ImageGeneration\AIImageGenerationService;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentImageModelsListRequestDto;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The field case behind the guidance: 26 different pictures asked as 26 image calls in one response ran one after
 * another (about 30 s each), and the model guessed the price of a quality. `listImageModels` names the price of EVERY
 * quality, the skill and the tool texts send several different pictures through ONE `delegate` call with one tool-run
 * item each, and medium is the default quality.
 */
class AgentImageGenerationGuidanceTest extends UnitTestCase
{
    public function testTheModelListNamesThePriceOfEveryQuality(): void
    {
        $capabilities = new AIImageModelCapabilities();
        $capabilities->qualities = ['low', 'medium', 'high'];
        $capabilities->defaultQuality = 'medium';
        $aiImageModelSetting = new AIImageModelSetting();
        $aiImageModelSetting->imageCapabilities = $capabilities;
        $aiImageModelSetting->costsPerImageByQuality = AIImageQualityPrices::fromQualityMap(['low' => 0.03, 'medium' => 0.05, 'high' => 0.1]);
        $aiModel = new AIModel();
        $aiModel->name = 'TEST.IMAGE_MODEL';
        $aiModel->externalId = 'test-image-model';
        $aiModel->settings = $aiImageModelSetting;
        $aiImageModelOffer = AIImageModelOffer::of($aiModel, 'testProvider');
        $aiImageModelOffer->isDefault = true;
        $aiImageModelOffers = new AIImageModelOffers();
        $aiImageModelOffers->add($aiImageModelOffer);
        $aiImageGenerationService = new class ($aiImageModelOffers) extends AIImageGenerationService {
            public function __construct(protected AIImageModelOffers $fixedOffers)
            {
            }

            public function findModelOffers(): AIImageModelOffers
            {
                return $this->fixedOffers;
            }
        };
        $mcpToolResponse = (new AgentImageGenerationMCPPackage())->listImageModels(new AgentImageModelsListRequestDto(), $aiImageGenerationService);
        $text = json_encode($mcpToolResponse->toObject(forPersistence: false), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertIsString($text);
        self::assertStringContainsString('low $0.030, medium $0.050 (default), high $0.100', $text);
        self::assertStringContainsString('Leave `quality` out (the default, `medium`)', $text);
        self::assertStringNotContainsString('goal', $text);
        self::assertStringNotContainsString('Pick `medium`', $text);
        self::assertStringContainsString('ONE delegate call with one tool-run item each', $text);
    }

    public function testTheSkillSendsAPictureSetThroughOneCall(): void
    {
        $skillText = (string)file_get_contents(dirname(__DIR__, 4) . '/config/app/AI/Skills/Agent/ImageGeneration.md');
        self::assertStringContainsString('ONE `generateImageSet` call: the shared look ONCE', $skillText);
        self::assertStringContainsString('the calls of one response run side by side', $skillText);
        self::assertStringContainsString('gallery once all ended', $skillText);
        self::assertStringContainsString('leave `quality` OUT', $skillText);
        self::assertStringNotContainsString('`medium` unless the owner asks for print quality', $skillText);
    }

    public function testTheAgenticRulesNoLongerForbidTheToolRunMode(): void
    {
        $agenticText = (string)file_get_contents(dirname(__DIR__, 4) . '/config/app/AI/Prompts/AI/Agent/Agentic.md');
        self::assertStringNotContainsString('never' . "\n" . '   for a single tool call', $agenticText);
        self::assertStringContainsString('one tool call per sub-agent IS the tool-run mode', $agenticText);
        self::assertStringContainsString('the platform runs the calls of tools that are safe to run together side by side', $agenticText);
    }

    public function testEveryWritingImageToolSaysItIsSlowAndRunsSideBySide(): void
    {
        foreach (AgentImageGenerationMCPPackageSchemaTest::WRITE_TOOL_NAMES as $writeToolName) {
            $method = new \ReflectionMethod(AgentImageGenerationMCPPackage::class, $writeToolName);
            $summary = $method->getAttributes(\DDD\Domain\AI\Entities\MCPPackages\MCPToolSummary::class)[0]->newInstance()->summary;
            self::assertStringContainsString('About 30 s; several', $summary, $writeToolName);
            self::assertStringContainsString('run side by side', $summary, $writeToolName);
        }
    }
}
