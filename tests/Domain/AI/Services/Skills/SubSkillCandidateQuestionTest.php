<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Skills;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentSkillPreloadDecisionQuestion;
use DDD\Domain\AI\Entities\Conversations\Agent\OfferedSkillCatalog;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Entities\Skills\AISkillOfferRestrictions;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Domain\AI\Services\Conversations\Agent\AgentSkillPreloadDecisionsService;
use DDD\Domain\AI\Services\Skills\AISkillsService;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The candidate question of a loaded root (`AgentSkillPreloadDecisionsService::buildSubSkillCandidateQuestion()`):
 * a root that is NO base skill asks over its `baseSubSkillCandidateNames` whose root is offered and not loaded, with
 * those roots assumed loaded, a pick loading root and candidate; a candidate whose root is loaded is left to that root's
 * pass; a root without candidates asks nothing and builds no catalog; the follow-up form (no catalog handed in) builds
 * the catalog with the pick assumed and assumes it in the question too.
 */
class SubSkillCandidateQuestionTest extends IntegrationTestCase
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
        (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->setValue(null, ['Agent.Files' => [], 'Agent.Connections.Overview' => [], 'Agent.Connections.Documents' => [], 'Agent.Connections.Files' => [], 'Shop.Orders' => []]);
        $configValues = $this->configValuesBefore;
        $configValues['AI']['baseSkills'] = []; // no base skills: the key holds on the root anyway
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $configValues);
        $this->replaceService(AISkillsService::class, $this->buildSkillsService());
    }

    protected function onTearDown(): void
    {
        (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->setValue(null, $this->bindingBefore);
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $this->configValuesBefore);
    }

    public function testALoadedRootAsksOverItsCandidatesWithTheirRootsAssumed(): void
    {
        $service = new CandidateQuestionRecordingPreloadService();
        $question = $service->askCandidateQuestion($this->conversation(), 'Agent.Files', $this->offer(['Agent.Files']), [], 2, AgentSkillPreloadDecisionsService::SKILL_PRELOAD_SUBJECT_LOADED_SKILL);

        self::assertNotNull($question);
        self::assertSame([[['Agent.Connections.Overview'], 'Agent.Files', 2, AgentSkillPreloadDecisionsService::SKILL_PRELOAD_SUBJECT_LOADED_SKILL]], $service->requests);
        self::assertSame(['Agent.Connections.Documents' => 'Agent.Connections.Overview', 'Agent.Connections.Files' => 'Agent.Connections.Overview'], $question->rootSkillNameBySubSkillName);
        self::assertSame(['Agent.Connections.Overview', 'Agent.Connections.Documents'], $question->buildSkillNamesLoadedWithPick('Agent.Connections.Documents'), 'a pick loads its root first');
    }

    public function testACandidateWhoseRootIsLoadedIsLeftToThatRootsOwnPass(): void
    {
        $service = new CandidateQuestionRecordingPreloadService();

        self::assertNull($service->askCandidateQuestion($this->conversation(), 'Agent.Files', $this->offer(['Agent.Files', 'Agent.Connections.Overview']), [], 2, null));
        self::assertSame([], $service->requests, 'no question is built');
    }

    public function testARootWithoutCandidatesAsksNothingAndBuildsNoCatalog(): void
    {
        $service = new CandidateQuestionRecordingPreloadService();
        $conversation = $this->conversation();

        self::assertNull($service->askCandidateQuestion($conversation, 'Shop.Orders', null, ['Shop.Orders'], 2, null));
        self::assertNull($service->askCandidateQuestion($conversation, 'Agent.Connections.Documents', null, [], 2, null), 'a sub-skill carries no candidates');
        self::assertSame([], $conversation->catalogBuildsAssuming, 'the catalog is built only for a root with candidates');
        self::assertSame([], $service->requests);
    }

    public function testTheFollowUpFormBuildsTheCatalogWithThePickAssumed(): void
    {
        $service = new CandidateQuestionRecordingPreloadService();
        $conversation = $this->conversation();
        $conversation->catalogToReturn = $this->offer(['Agent.Files']);

        $question = $service->askCandidateQuestion($conversation, 'Agent.Files', null, ['Agent.Files'], 3, null);

        self::assertNotNull($question);
        self::assertSame([['Agent.Files']], $conversation->catalogBuildsAssuming);
        self::assertSame([[['Agent.Files', 'Agent.Connections.Overview'], 'Agent.Files', 3, null]], $service->requests, 'the pick stays assumed beside the candidates\' roots');
    }

    protected function buildSkillsService(): AISkillsServiceWithRawSkillFilesDouble
    {
        return new AISkillsServiceWithRawSkillFilesDouble([
            'Agent.Files' => "---\ndescription: files in every place\nbaseSubSkillCandidateNames: [Agent.Connections.Documents, Agent.Connections.Files]\n---\nFiles body",
            'Agent.Connections.Overview' => "---\ndescription: connections\nsubSkillNames: [Agent.Connections.Documents, Agent.Connections.Files]\n---\nOverview body",
            'Agent.Connections.Documents' => "---\ndescription: docs and sheets\nisSubSkill: true\n---\nDocuments body",
            'Agent.Connections.Files' => "---\ndescription: connected drive items\nisSubSkill: true\n---\nConnected files body",
            'Shop.Orders' => "---\ndescription: orders\n---\nOrders body",
        ]);
    }

    /** @param string[] $loadedSkillNames */
    protected function offer(array $loadedSkillNames): OfferedSkillCatalog
    {
        /** @var AISkillsService $aISkillsService */
        $aISkillsService = AISkill::getService();
        $catalog = new AISkills();
        foreach (['Agent.Files', 'Agent.Connections.Overview', 'Agent.Connections.Documents', 'Agent.Connections.Files', 'Shop.Orders'] as $skillName) {
            $aISkill = $aISkillsService->getAISkillByName($skillName);
            $catalog->add($aISkill);
        }
        return OfferedSkillCatalog::buildFor($catalog, new AISkillOfferRestrictions(), null, $loadedSkillNames);
    }

    protected function conversation(): CatalogRecordingConversation
    {
        /** @var CatalogRecordingConversation $conversation */
        $conversation = (new ReflectionClass(CatalogRecordingConversation::class))->newInstanceWithoutConstructor();
        $conversation->catalogBuildsAssuming = [];
        $conversation->catalogToReturn = null;
        return $conversation;
    }
}

/** A conversation that records the catalog builds the candidate question asks for. */
class CatalogRecordingConversation extends AIConversation
{
    /** @var array<int, string[]> */
    public array $catalogBuildsAssuming = [];

    public ?OfferedSkillCatalog $catalogToReturn = null;

    public function buildOfferedSkillCatalog(?AIConversationMessage $anchorMessage = null, array $assumeLoadedSkillNames = [], ?AgentRun $agentRun = null): OfferedSkillCatalog
    {
        $this->catalogBuildsAssuming[] = $assumeLoadedSkillNames;
        return $this->catalogToReturn ?? throw new \LogicException('no catalog prepared');
    }
}

/** The preload service with the request input recorded instead of built (the question answers over every candidate). */
class CandidateQuestionRecordingPreloadService extends AgentSkillPreloadDecisionsService
{
    /** @var array<int, array{0: string[], 1: ?string, 2: int, 3: ?string}> */
    public array $requests = [];

    public function __construct()
    {
    }

    /** @param string[] $assumeLoadedSkillNames */
    public function askCandidateQuestion(AIConversation $conversation, string $rootSkillName, ?OfferedSkillCatalog $offeredSkillCatalog, array $assumeLoadedSkillNames, int $pass, ?string $subSkillPassSubject): ?AgentSkillPreloadDecisionQuestion
    {
        return $this->buildSubSkillCandidateQuestion($conversation, AgentDecisionModelSettings::current(), $rootSkillName, $offeredSkillCatalog, $assumeLoadedSkillNames, $pass, $subSkillPassSubject, null);
    }

    public function buildSkillPreloadRequestInput(AIConversation $conversation, AgentDecisionModelSettings $decisionModelSettings, array $assumeLoadedSkillNames = [], ?string $unlockedByRootSkillName = null, int $pass = 1, ?string $subSkillPassSubject = null, ?AgentRun $agentRun = null, mixed $skillPreloadTurnInputs = null): ?AgentSkillPreloadDecisionQuestion
    {
        $this->requests[] = [$assumeLoadedSkillNames, $unlockedByRootSkillName, $pass, $subSkillPassSubject];
        $question = new AgentSkillPreloadDecisionQuestion();
        $question->catalogTokens = ['agent.connections.documents' => 'Agent.Connections.Documents', 'agent.connections.files' => 'Agent.Connections.Files'];
        return $question;
    }
}
