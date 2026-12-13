<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Skills;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentSkillPreloadDecision;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentSkillPreloadDecisionQuestion;
use DDD\Domain\AI\Entities\Conversations\Agent\OfferedSkillCatalog;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Entities\Skills\AISkillOfferRestrictions;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Domain\AI\Services\Conversations\Agent\AgentSkillPreloadDecisionsService;
use DDD\Domain\AI\Services\Skills\AISkillFilesLintService;
use DDD\Domain\AI\Services\Skills\AISkillsService;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The companion pass of the skill preload: one pass picks ONE skill, so an order for a document with drawn pictures got
 * the document skill and never Agent.ImageGeneration (every such run drew its pictures as shapes). A root names the
 * skills it is a companion of (frontmatter `companionOf`); at the end of a turn's preload chain the deepest pick that
 * has an offered companion that is not loaded gets one question over its companions, under the pick, subject
 * `companion:<pick>`; never after a companion pass, never without a companion (no inputs are read then).
 */
class CompanionSkillPreloadTest extends IntegrationTestCase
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
        (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->setValue(null, array_fill_keys(['Work.Shell', 'Work.Documents', 'Work.Pdf', 'Agent.Pictures', 'Agent.Files'], []));
        $configValues = $this->configValuesBefore;
        $configValues['AI']['baseSkills'] = [];
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $configValues);
        (new ReflectionProperty(AISkillsService::class, 'companionSkillNamesOfHostByBindingSignature'))->setValue(null, []);
        $this->replaceService(AISkillsService::class, $this->buildSkillsService());
    }

    protected function onTearDown(): void
    {
        (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->setValue(null, $this->bindingBefore);
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $this->configValuesBefore);
        (new ReflectionProperty(AISkillsService::class, 'companionSkillNamesOfHostByBindingSignature'))->setValue(null, []);
    }

    public function testADocumentOrderAsksOnceWhetherItAlsoNeedsThePictureSkillUnderTheDeepestPick(): void
    {
        $companionPreloadServiceDouble = new CompanionPreloadServiceDouble();
        $companionPreloadServiceDouble->offeredSkillCatalog = $this->offer(['Work.Shell', 'Work.Documents', 'Work.Pdf']);

        $companionPreloadServiceDouble->decideCompanionPass($this->conversation(), $this->question(['Work.Shell', 'Work.Documents'], 3, null), $this->admittedDecision(['Work.Pdf']));

        self::assertSame([['Work.Shell', 'Work.Documents', 'Work.Pdf']], $companionPreloadServiceDouble->turnInputBuildsAssuming);
        self::assertSame(
            [[['Agent.Pictures'], ['Work.Shell', 'Work.Documents', 'Work.Pdf'], 'Work.Pdf', 4, AgentSkillPreloadDecisionsService::SKILL_PRELOAD_SUBJECT_COMPANION]],
            $companionPreloadServiceDouble->questionsBuilt,
            'one question over the companion, under the deepest pick'
        );
        self::assertCount(1, $companionPreloadServiceDouble->questionsAsked);
    }

    public function testNothingIsAskedWhenThePictureSkillIsLoadedOrAfterACompanionPass(): void
    {
        $companionPreloadServiceDouble = new CompanionPreloadServiceDouble();
        $companionPreloadServiceDouble->offeredSkillCatalog = $this->offer(['Work.Shell', 'Work.Documents', 'Agent.Pictures']);
        $companionPreloadServiceDouble->decideCompanionPass($this->conversation(), $this->question(['Work.Shell'], 2, null), $this->admittedDecision(['Work.Documents']));
        self::assertSame([], $companionPreloadServiceDouble->questionsAsked, 'a loaded companion is no answer');

        $companionPreloadServiceDouble->offeredSkillCatalog = $this->offer(['Work.Shell', 'Work.Documents']);
        $companionPreloadServiceDouble->decideCompanionPass($this->conversation(), $this->question(['Work.Shell', 'Work.Documents'], 3, AgentSkillPreloadDecisionsService::SKILL_PRELOAD_SUBJECT_COMPANION), $this->admittedDecision(['Agent.Pictures']));
        self::assertSame([], $companionPreloadServiceDouble->questionsAsked, 'never a companion pass after a companion pass');
    }

    public function testAPickWithoutCompanionsReadsNoInputs(): void
    {
        $companionPreloadServiceDouble = new CompanionPreloadServiceDouble();
        $companionPreloadServiceDouble->offeredSkillCatalog = $this->offer(['Agent.Files']);

        $companionPreloadServiceDouble->decideCompanionPass($this->conversation(), $this->question([], 1, null), $this->admittedDecision(['Agent.Files']));
        $companionPreloadServiceDouble->decideCompanionPass($this->conversation(), $this->question([], 1, null), $this->admittedDecision([]));

        self::assertSame([], $companionPreloadServiceDouble->turnInputBuildsAssuming);
        self::assertSame([], $companionPreloadServiceDouble->questionsAsked);
    }

    public function testTheFrontmatterIsReadOnARootAndLinted(): void
    {
        /** @var AISkillsService $aISkillsService */
        $aISkillsService = AISkill::getService();
        self::assertSame(['Work.Documents', 'Work.Pdf', 'Other.Package.Skill'], $aISkillsService->getAISkillByName('Agent.Pictures')->companionOf);
        self::assertSame(['Work.Documents' => ['Agent.Pictures'], 'Work.Pdf' => ['Agent.Pictures']], $aISkillsService->getCompanionSkillNamesByHostName(), 'a skill that is not registered is no host');

        $aISkillFilesLintService = new AISkillFilesLintService();
        self::assertSame([], $aISkillFilesLintService->findCompanionOfProblems('Pictures.md', 'Agent.Pictures', ['companionOf' => ['Work.Pdf', 'Other.Package.Skill']]), 'a skill of a package not installed is no problem');
        $problems = $aISkillFilesLintService->findCompanionOfProblems('Pdf.md', 'Work.Pdf', ['isSubSkill' => true, 'companionOf' => ['Work.Pdf']]);
        self::assertCount(2, $problems);
        self::assertStringContainsString("'companionOf' on a sub-skill", $problems[0]);
        self::assertStringContainsString("'companionOf' names the skill itself", $problems[1]);
        self::assertSame(["Pictures.md: 'companionOf' names no skill"], $aISkillFilesLintService->findCompanionOfProblems('Pictures.md', 'Agent.Pictures', ['companionOf' => []]));
    }

    protected function buildSkillsService(): AISkillsServiceWithRawSkillFilesDouble
    {
        return new AISkillsServiceWithRawSkillFilesDouble([
            'Work.Shell' => "---\ndescription: the workspace\nsubSkillNames: [Work.Documents, Work.Pdf]\n---\nShell body",
            'Work.Documents' => "---\ndescription: documents for people\nisSubSkill: true\nsubSkillNames: [Work.Pdf]\n---\nDocuments body",
            'Work.Pdf' => "---\ndescription: a PDF report\nisSubSkill: true\n---\nPdf body",
            'Agent.Pictures' => "---\ndescription: pictures made with AI\ncompanionOf: [Work.Documents, Work.Pdf, Other.Package.Skill]\n---\nPictures body",
            'Agent.Files' => "---\ndescription: files\n---\nFiles body",
        ]);
    }

    /** @param string[] $loadedSkillNames */
    protected function offer(array $loadedSkillNames): OfferedSkillCatalog
    {
        /** @var AISkillsService $aISkillsService */
        $aISkillsService = AISkill::getService();
        $catalog = new AISkills();
        foreach (['Work.Shell', 'Work.Documents', 'Work.Pdf', 'Agent.Pictures', 'Agent.Files'] as $skillName) {
            $aISkill = $aISkillsService->getAISkillByName($skillName);
            $catalog->add($aISkill);
        }
        return OfferedSkillCatalog::buildFor($catalog, new AISkillOfferRestrictions(), null, $loadedSkillNames);
    }

    /** @param string[] $assumeLoadedSkillNames the picks of the passes before */
    protected function question(array $assumeLoadedSkillNames, int $pass, ?string $subSkillPassSubject): AgentSkillPreloadDecisionQuestion
    {
        $skillPreloadQuestion = new AgentSkillPreloadDecisionQuestion();
        $skillPreloadQuestion->mode = AgentDecisionModelSettings::MODE_ON;
        $skillPreloadQuestion->assumeLoadedSkillNames = $assumeLoadedSkillNames;
        $skillPreloadQuestion->pass = $pass;
        $skillPreloadQuestion->subSkillPassSubject = $subSkillPassSubject;
        return $skillPreloadQuestion;
    }

    /** @param string[] $admittedSkillNames */
    protected function admittedDecision(array $admittedSkillNames): AgentSkillPreloadDecision
    {
        $agentSkillPreloadDecision = new AgentSkillPreloadDecision();
        $agentSkillPreloadDecision->wouldPreload = $admittedSkillNames !== [];
        $agentSkillPreloadDecision->pickedSkillName = $admittedSkillNames[0] ?? null;
        $agentSkillPreloadDecision->admittedSkillNames = $admittedSkillNames;
        return $agentSkillPreloadDecision;
    }

    protected function conversation(): AIConversation
    {
        return (new ReflectionClass(AIConversation::class))->newInstanceWithoutConstructor();
    }
}
