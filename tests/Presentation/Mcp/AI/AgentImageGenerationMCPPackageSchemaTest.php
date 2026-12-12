<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Entitlements\AgentAccountRights;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackageDocumentation;
use DDD\Domain\AI\Entities\MCPPackages\MCPRequiresAccountRights;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolExecutionTimeout;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolParallelSafe;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The image tools' schema builds with its five tools; the four writing tools are WRITE with new work on every repeat,
 * run in the turn with a time limit above OpenAI's two minutes and are not parallel-safe (they write the gallery);
 * the package needs `useImageGeneration`; the package's default binding offers it under `Agent.ImageGeneration`.
 */
class AgentImageGenerationMCPPackageSchemaTest extends UnitTestCase
{
    public const array TOOL_NAMES = ['editImage', 'enhanceImage', 'generateImageSet', 'generateImages', 'listImageModels', 'removeBackground'];

    public const array WRITE_TOOL_NAMES = ['generateImages', 'editImage', 'enhanceImage', 'removeBackground'];

    protected function setUp(): void
    {
        parent::setUp();
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
    }

    public function testTheSchemaBuildsAndExposesTheSixTools(): void
    {
        $packageDocumentation = MCPPackageDocumentation::createFromClassName(AgentImageGenerationMCPPackage::class);
        $toolNames = [];
        foreach ($packageDocumentation->functions as $toolDocumentation) {
            $toolNames[] = $toolDocumentation->name;
            self::assertNotSame('', trim((string)$toolDocumentation->description), $toolDocumentation->name);
        }
        sort($toolNames);
        self::assertSame(self::TOOL_NAMES, $toolNames);
        self::assertSame('agent.imageGeneration', $packageDocumentation->name);
        $serializedDocumentation = json_encode($packageDocumentation->toObject(forPersistence: false));
        self::assertIsString($serializedDocumentation);
        self::assertStringNotContainsString('array<', $serializedDocumentation);
    }

    public function testTheWritingToolsDoNewWorkAndRunSideBySideWritingOwnRows(): void
    {
        foreach (self::WRITE_TOOL_NAMES as $writeToolName) {
            $method = new ReflectionMethod(AgentImageGenerationMCPPackage::class, $writeToolName);
            /** @var MCPToolEffect $effect */
            $effect = $method->getAttributes(MCPToolEffect::class)[0]->newInstance();
            self::assertSame(MCPToolEffect::WRITE, $effect->effect, $writeToolName);
            self::assertTrue($effect->identicalRepeatDoesNewWork, $writeToolName);
            /** @var MCPToolExecutionTimeout $timeout */
            $timeout = $method->getAttributes(MCPToolExecutionTimeout::class)[0]->newInstance();
            self::assertGreaterThanOrEqual(120, $timeout->seconds, $writeToolName);
            self::assertCount(1, $method->getAttributes(MCPToolParallelSafe::class), $writeToolName);
            self::assertCount(1, $method->getAttributes(\DDD\Domain\AI\Entities\MCPPackages\MCPToolCallsWriteOwnRows::class), $writeToolName);
            self::assertSame([], $method->getAttributes(\DDD\Domain\AI\Entities\MCPPackages\MCPToolImageBudget::class), $writeToolName . ' attaches no picture');
        }
        $listMethod = new ReflectionMethod(AgentImageGenerationMCPPackage::class, 'listImageModels');
        self::assertSame(MCPToolEffect::READ, $listMethod->getAttributes(MCPToolEffect::class)[0]->newInstance()->effect);
    }

    public function testThePackageNeedsTheImageRight(): void
    {
        $rightAttributes = (new ReflectionClass(AgentImageGenerationMCPPackage::class))->getAttributes(MCPRequiresAccountRights::class);
        self::assertCount(1, $rightAttributes);
        self::assertContains(AgentAccountRights::USE_IMAGE_GENERATION, $rightAttributes[0]->getArguments());
    }

    public function testThePackagesBindingOffersTheToolsUnderAgentImageGeneration(): void
    {
        $packageBinding = require dirname(__DIR__, 4) . '/config/app/AI/skillPackages.php';
        self::assertSame([AgentImageGenerationMCPPackage::class], $packageBinding[AISkill::AGENT_IMAGE_GENERATION] ?? null);
        self::assertFileExists(dirname(__DIR__, 4) . '/config/app/AI/Skills/Agent/ImageGeneration.md');
    }
}
