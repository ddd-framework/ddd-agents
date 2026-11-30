<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Skills;

use DDD\Domain\AI\Entities\Skills\AISkillOfferRestrictions;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentSkillPreloadDecisionQuestion;
use DDD\Domain\AI\Entities\Conversations\Agent\OfferedSkillCatalog;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Domain\AI\Services\Skills\AISkillFilesLintService;
use DDD\Infrastructure\Libs\Config;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * The sub-skill candidates of a root (frontmatter `baseSubSkillCandidateNames`): read on every root, never on a
 * sub-skill; the root's candidate pass answers over the candidates that are offered once their root is assumed loaded,
 * the root stays the only parent (no hierarchy edge, the catalog and `load_skills` unchanged); a pick loads its root
 * with it; the lint allows the key on no sub-skill and each entry only as a sub-skill.
 */
class BaseSubSkillCandidatesTest extends TestCase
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
     * @param string[] $baseSkills the configured `AI.baseSkills`
     */
    protected function configure(array $binding, array $baseSkills): void
    {
        (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->setValue(null, $binding);
        $configValues = $this->configValuesBefore;
        $configValues['AI']['baseSkills'] = $baseSkills;
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $configValues);
    }

    /** @return array<string, string[]> */
    protected function binding(): array
    {
        return ['Agent.Files' => [], 'Agent.Connections.Overview' => [], 'Agent.Connections.Documents' => [], 'Agent.Connections.Files' => [], 'Shop.Orders' => []];
    }

    protected function buildSkillsService(string $filesFrontmatter = "baseSubSkillCandidateNames: [Agent.Connections.Documents, Agent.Connections.Files]\n"): AISkillsServiceWithRawSkillFilesDouble
    {
        return new AISkillsServiceWithRawSkillFilesDouble([
            'Agent.Files' => "---\ndescription: files in every place\n" . $filesFrontmatter . "---\nFiles body",
            'Agent.Connections.Overview' => "---\ndescription: connections\nsubSkillNames: [Agent.Connections.Documents, Agent.Connections.Files]\n---\nOverview body",
            'Agent.Connections.Documents' => "---\ndescription: docs and sheets\nisSubSkill: true\n---\nDocuments body",
            'Agent.Connections.Files' => "---\ndescription: connected drive items\nisSubSkill: true\n---\nConnected files body",
            'Shop.Orders' => "---\ndescription: orders\nbaseSubSkillCandidateNames: [Agent.Connections.Documents]\n---\nOrders body",
        ]);
    }

    protected function buildCatalog(AISkillsServiceWithRawSkillFilesDouble $aISkillsService): AISkills
    {
        $catalog = new AISkills();
        foreach (array_keys($this->binding()) as $skillName) {
            $aISkill = $aISkillsService->getAISkillByName($skillName);
            $catalog->add($aISkill);
        }
        return $catalog;
    }

    protected function buildOffer(AISkills $catalog, array $assumeLoadedSkillNames): OfferedSkillCatalog
    {
        return OfferedSkillCatalog::buildFor($catalog, new AISkillOfferRestrictions(), null, ['Agent.Files', ...$assumeLoadedSkillNames]);
    }

    public function testEveryRootCarriesItsCandidatesAndTheHierarchyStaysAsItIs(): void
    {
        $this->configure($this->binding(), ['Agent.Files']);
        $aISkillsService = $this->buildSkillsService();

        $files = $aISkillsService->getAISkillByName('Agent.Files');
        self::assertSame(['Agent.Connections.Documents', 'Agent.Connections.Files'], $files->baseSubSkillCandidateNames);
        self::assertSame([], $files->subSkillNames, 'no hierarchy edge from the base skill');
        self::assertSame(['Agent.Connections.Documents'], $aISkillsService->getAISkillByName('Shop.Orders')->baseSubSkillCandidateNames, 'a root that is no base skill reads its candidates too');
        $this->configure($this->binding(), []);
        self::assertSame(['Agent.Connections.Documents', 'Agent.Connections.Files'], $this->buildSkillsService()->getAISkillByName('Agent.Files')->baseSubSkillCandidateNames, 'no base skills configured: the key still holds');
        self::assertSame(['Agent.Connections.Documents', 'Agent.Connections.Files'], $aISkillsService->getAISkillByName('Agent.Connections.Overview')->subSkillNames);
    }

    public function testTheBasePassAnswersOverTheCandidatesOnlyWhileTheirRootIsAssumedLoaded(): void
    {
        $this->configure($this->binding(), ['Agent.Files']);
        $catalog = $this->buildCatalog($this->buildSkillsService());

        $turnOffer = $this->buildOffer($catalog, []);
        self::assertSame([], $turnOffer->getPreloadableBaseSubSkillCandidateNames('Agent.Files'), 'without the root the candidates are not offered');
        self::assertNotContains('Agent.Connections.Documents', $turnOffer->getLoadableSkillNames(), 'load_skills stays without the sub-skill');
        self::assertSame(['Agent.Connections.Overview'], $turnOffer->getOfferedRootSkillNamesListing('Agent.Connections.Documents'));
        self::assertSame([], $turnOffer->getLoadedSkillNamesWithPreloadableSubSkills(), 'the base skill gets no hierarchy pass');

        $passOffer = $this->buildOffer($catalog, ['Agent.Connections.Overview']);
        self::assertSame(['Agent.Connections.Documents', 'Agent.Connections.Files'], $passOffer->getPreloadableBaseSubSkillCandidateNames('Agent.Files'));
        self::assertSame(['Agent.Connections.Documents'], $passOffer->getPreloadableBaseSubSkillCandidateNames('Shop.Orders'), 'a root that is no base skill has its candidate pass');
        self::assertSame([], $passOffer->getPreloadableBaseSubSkillCandidateNames('Agent.Connections.Documents'), 'a sub-skill has none');

        $documentsLoaded = OfferedSkillCatalog::buildFor($catalog, new AISkillOfferRestrictions(), null, ['Agent.Files', 'Agent.Connections.Overview', 'Agent.Connections.Documents']);
        self::assertSame(['Agent.Connections.Files'], $documentsLoaded->getPreloadableBaseSubSkillCandidateNames('Agent.Files'), 'a loaded candidate is no answer');
    }

    public function testAPickOfTheBasePassLoadsItsRootFirst(): void
    {
        $question = new AgentSkillPreloadDecisionQuestion();
        $question->rootSkillNameBySubSkillName = ['Agent.Connections.Documents' => 'Agent.Connections.Overview'];

        self::assertSame(['Agent.Connections.Overview', 'Agent.Connections.Documents'], $question->buildSkillNamesLoadedWithPick('Agent.Connections.Documents'));
        self::assertSame(['Shop.Orders'], (new AgentSkillPreloadDecisionQuestion())->buildSkillNamesLoadedWithPick('Shop.Orders'), 'every other pass loads the pick alone');
    }

    public function testTheLintAllowsTheKeyOnNoSubSkillAndEachEntryOnlyAsASubSkill(): void
    {
        $this->configure($this->binding(), ['Agent.Files']);
        $aISkillsService = $this->buildSkillsService();
        $lint = new AISkillFilesLintService();

        self::assertSame([], $lint->findBaseSubSkillCandidateProblems('Files.md', ['baseSubSkillCandidateNames' => ['Agent.Connections.Documents', 'Agent.Connections.Files']], $aISkillsService));
        $problems = $lint->findBaseSubSkillCandidateProblems('Docs.md', ['isSubSkill' => true, 'baseSubSkillCandidateNames' => ['Agent.Connections.Overview', 'Agent.Files', 'No.Such']], $aISkillsService);
        self::assertCount(4, $problems);
        self::assertStringContainsString("'baseSubSkillCandidateNames' on a sub-skill", $problems[0]);
        self::assertStringContainsString("'Agent.Connections.Overview' is a root", $problems[1]);
        self::assertStringContainsString("'Agent.Files' is a base skill", $problems[2]);
        self::assertStringContainsString("'No.Such' resolves to no skill file", $problems[3]);
    }

    public function testTheBaseSkillLintChecksTheBoundCandidatesOfAConfiguredBaseSkill(): void
    {
        $binding = $this->binding();
        $this->configure($binding, ['Agent.Files']);
        self::assertSame([], (new AISkillFilesLintService())->findBaseSkillProblems($binding, $this->buildSkillsService()));

        $problems = (new AISkillFilesLintService())->findBaseSkillProblems($binding, $this->buildSkillsService("baseSubSkillCandidateNames: [Shop.Orders, Not.Bound]\n"));
        self::assertSame(["base skill 'Agent.Files': base sub-skill candidate 'Shop.Orders' is no sub-skill in this binding"], $problems, 'an unbound candidate is never asked about');

        $this->configure($binding, []);
        $problems = (new AISkillFilesLintService())->findBaseSkillProblems($binding, $this->buildSkillsService("baseSubSkillCandidateNames: [Shop.Orders]\n"));
        self::assertSame(["root 'Agent.Files': sub-skill candidate 'Shop.Orders' is no sub-skill in this binding"], $problems, 'every bound root is checked');
    }
}
