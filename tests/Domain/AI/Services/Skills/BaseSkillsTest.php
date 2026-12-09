<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Skills;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\LoadSkillsTool;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapabilities;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapability;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedCapabilityOrigin;
use DDD\Domain\AI\Entities\Conversations\Messages\LoadedSkillToolDefinitions;
use DDD\Domain\AI\Entities\Skills\RequestedAISkills;
use DDD\Presentation\Mcp\Client\Agents\AgentMandatesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\AgentMemoryMCPPackage;
use DDD\Tests\Agents\Presentation\Mcp\Client\Agents\AISkillOfPackagesDouble;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Domain\AI\Services\Skills\AISkillFilesLintService;
use DDD\Domain\AI\Services\Skills\AISkillsService;
use DDD\Infrastructure\Libs\Config;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Base skills (config `AI.baseSkills`): a configured root is parsed as a base skill and pinned, a sub-skill never is;
 * the catalog block carries no line of a base skill; the set filter answers the base skills in order; the lint reports
 * a configured name outside the binding, a sub-skill as base and a package of a base skill another skill binds too.
 */
class BaseSkillsTest extends TestCase
{
    protected mixed $bindingBefore = null;

    /** @var array<string, mixed> */
    protected array $configValuesBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bindingBefore = (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->getValue();
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $this->configValuesBefore = $configTree->isInitialized() ? (array)$configTree->getValue() : [];
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->setValue(null, $this->bindingBefore);
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $this->configValuesBefore);
        parent::tearDown();
    }

    /**
     * @param array<string, string[]> $binding
     * @param mixed $baseSkills the configured `AI.baseSkills`
     */
    protected function configure(array $binding, mixed $baseSkills): void
    {
        (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->setValue(null, $binding);
        $configValues = $this->configValuesBefore;
        $configValues['AI']['baseSkills'] = $baseSkills;
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $configValues);
    }

    protected function buildSkillsService(): AISkillsServiceWithRawSkillFilesDouble
    {
        return new AISkillsServiceWithRawSkillFilesDouble([
            'Records.Finder' => "---\ndescription: finder\n---\nFinder body",
            'Shop.Orders' => "---\ndescription: orders\nsubSkillNames: [Shop.Refunds]\n---\nOrders body",
            'Shop.Refunds' => "---\ndescription: refunds\nisSubSkill: true\n---\nRefunds body",
        ]);
    }

    public function testAConfiguredRootIsABaseSkillAndPinnedASubSkillNever(): void
    {
        $this->configure(['Records.Finder' => [], 'Shop.Orders' => [], 'Shop.Refunds' => []], [' Records.Finder ', 'Shop.Refunds', 7, '', 'Records.Finder']);
        $aISkillsService = $this->buildSkillsService();

        self::assertSame(['Records.Finder', 'Shop.Refunds'], $aISkillsService->getConfiguredBaseSkillNames());
        $finder = $aISkillsService->getAISkillByName('Records.Finder');
        self::assertTrue($finder->isBaseSkill);
        self::assertTrue($finder->nonEvictable, 'a base skill is pinned');
        self::assertFalse($aISkillsService->getAISkillByName('Shop.Refunds')->isBaseSkill, 'a sub-skill is never a base skill');
        self::assertFalse($aISkillsService->getAISkillByName('Shop.Orders')->isBaseSkill);
        self::assertFalse($aISkillsService->getAISkillByName('Shop.Orders')->nonEvictable);
        self::assertSame(['Records.Finder'], $aISkillsService->getBaseSkillNames());
    }

    public function testWithoutTheConfigurationThereIsNoBaseSkill(): void
    {
        $this->configure(['Records.Finder' => []], null);
        $aISkillsService = $this->buildSkillsService();

        self::assertSame([], $aISkillsService->getConfiguredBaseSkillNames());
        self::assertFalse($aISkillsService->getAISkillByName('Records.Finder')->isBaseSkill);
        self::assertSame([], $aISkillsService->getBaseSkillNames());
    }

    public function testTheCatalogBlockCarriesNoLineOfABaseSkillAndTheFilterAnswersThem(): void
    {
        $catalog = new AISkills();
        $finder = $this->skill('Records.Finder', 'Find worlds, accounts, campaigns');
        $finder->isBaseSkill = true;
        $catalog->add($finder);
        $skill = $this->skill('Shop.Orders', 'Orders of the shop');
        $catalog->add($skill);

        $block = LoadSkillsTool::renderCatalogBlock($catalog, topLevelOnly: true);
        self::assertStringNotContainsString('Records.Finder', $block);
        self::assertStringContainsString('- Shop.Orders — Orders of the shop', $block);
        self::assertStringNotContainsString('Records.Finder', LoadSkillsTool::renderCatalogBlock($catalog, topLevelOnly: true, skillNamesOfTheLoadedSkillsBlock: ['Records.Finder']));

        $baseSkills = $catalog->filterBaseSkills();
        self::assertSame(1, $baseSkills->count());
        self::assertSame('Records.Finder', $baseSkills->first()->name);
        self::assertSame(2, $catalog->count(), 'the filter answers a new set');
    }

    public function testAPlaceholderSkillHasNoCatalogLineAndIsNoPick(): void
    {
        $catalog = new AISkills();
        $images = $this->skill('Agent.Images', 'See again a picture of an earlier tool result');
        $images->isPreloadedOnImagePlaceholder = true;
        $catalog->add($images);
        $skill = $this->skill('Shop.Orders', 'Orders of the shop');
        $catalog->add($skill);

        self::assertStringNotContainsString('Agent.Images', LoadSkillsTool::renderCatalogBlock($catalog, topLevelOnly: true));
        self::assertSame(['Agent.Images'], array_map(static fn (AISkill $aISkill): string => $aISkill->name, $catalog->filterSkillsPreloadedOnImagePlaceholder()->getElements()));
        self::assertSame(0, $catalog->filterBaseSkills()->count(), 'a placeholder skill is no base skill');
    }

    public function testTheLintReportsAnUnboundBaseASubSkillAndASharedPackage(): void
    {
        $binding = ['Records.Finder' => ['FinderPackage'], 'Shop.Orders' => ['OrdersPackage', 'FinderPackage'], 'Shop.Refunds' => ['RefundsPackage']];
        $this->configure($binding, ['Records.Finder', 'Shop.Refunds', 'No.Such']);
        $problems = (new AISkillFilesLintService())->findBaseSkillProblems($binding, $this->buildSkillsService());

        self::assertCount(3, $problems);
        self::assertStringContainsString("'Shop.Refunds' is a sub-skill", $problems[0]);
        self::assertStringContainsString("'No.Such' (" . AISkillsService::CONFIG_BASE_SKILLS . ') is not in the skill binding', $problems[1]);
        self::assertStringContainsString("'Shop.Orders' binds FinderPackage, which the base skill 'Records.Finder' loads", $problems[2]);

        $cleanBinding = ['Records.Finder' => ['FinderPackage'], 'Shop.Orders' => ['OrdersPackage']];
        $this->configure($cleanBinding, ['Records.Finder']);
        self::assertSame([], (new AISkillFilesLintService())->findBaseSkillProblems($cleanBinding, $this->buildSkillsService()));
    }

    public function testTheToolsOfABaseSkillArePinnedWithItsBodyAndOtherToolsAreNot(): void
    {
        $baseSkill = new AISkillOfPackagesDouble();
        $baseSkill->name = 'Agent.Mandates';
        $baseSkill->packageClasses = [AgentMandatesMCPPackage::class];
        $baseSkill->isBaseSkill = true;
        $baseSkill->nonEvictable = true;
        $otherSkill = new AISkillOfPackagesDouble();
        $otherSkill->name = 'Agent.Memory';
        $otherSkill->packageClasses = [AgentMemoryMCPPackage::class];
        $requestedAISkills = new RequestedAISkills();
        $requestedAISkills->requestedSkillNames = ['Agent.Mandates', 'Agent.Memory'];
        $requestedAISkills->addResolvedSkill($baseSkill);
        $requestedAISkills->addResolvedSkill($otherSkill);

        $loadedCapabilities = (new LoadedCapabilities())->withSkillsPromoted($requestedAISkills, LoadedSkillToolDefinitions::fromRequestedSkills($requestedAISkills, null), true, LoadedCapabilityOrigin::atTurn(0, 0));

        $pinnedByParent = [];
        foreach ($loadedCapabilities->getElements() as $loadedCapability) {
            $key = $loadedCapability->type === LoadedCapability::TYPE_SKILL ? 'skill ' . $loadedCapability->name : $loadedCapability->parentSkillNames[0];
            $pinnedByParent[$key][] = $loadedCapability->nonEvictable;
        }
        self::assertSame([true], array_values(array_unique($pinnedByParent['skill Agent.Mandates'])));
        self::assertSame([true], array_values(array_unique($pinnedByParent['Agent.Mandates'])), 'every tool of the base skill is pinned');
        self::assertSame([false], array_values(array_unique($pinnedByParent['Agent.Memory'])), 'the tools of another skill are not');
    }

    protected function skill(string $name, string $description): AISkill
    {
        $skill = new AISkill();
        $skill->name = $name;
        $skill->description = $description;
        return $skill;
    }
}
