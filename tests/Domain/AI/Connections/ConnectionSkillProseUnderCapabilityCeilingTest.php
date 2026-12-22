<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Entities\Skills\AISkillToolGatedPassages;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsCalendarMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsChatMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsContactsMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsDocumentsMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsMailMCPPackage;
use DDD\Tests\Agents\Domain\AI\Services\Skills\AISkillsServiceWithRawSkillFilesDouble;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionProperty;

/**
 * The prose of the connection skills follows the application-wide capability ceilings: under FILES at READ the
 * effective texts of Agent.Files and Agent.Connections.Documents (what the model reads and what a host's lint reads,
 * {@see \DDD\Domain\AI\Services\Skills\AISkillsService::getAISkillByName()}) name none of the hidden write, comment
 * and create tools and say instead that drive files are only read. Without a ceiling the texts are the files without
 * the markers. Every gated skill file of the package has markers that fit.
 */
class ConnectionSkillProseUnderCapabilityCeilingTest extends UnitTestCase
{
    protected const array FILES_TOOLS_ABOVE_READ = [
        'createFile', 'trashDriveItem', 'renameFile', 'moveItem',
        'editGoogleDoc', 'editSlides', 'updateSheetRange', 'appendSheetRows', 'createGoogleDocument',
        'commentOnGoogleFile', 'replyToGoogleComment', 'resolveGoogleComment',
    ];

    protected const array GATED_SKILL_FILES = [
        'Agent.Files' => 'Files.md',
        AISkill::AGENT_CONNECTIONS_DOCUMENTS => 'Connections/Documents.md',
        AISkill::AGENT_CONNECTIONS_FILES => 'Connections/Files.md',
        AISkill::AGENT_CONNECTIONS_MAIL => 'Connections/Mail.md',
        AISkill::AGENT_CONNECTIONS_CALENDAR => 'Connections/Calendar.md',
        AISkill::AGENT_CONNECTIONS_CONTACTS => 'Connections/Contacts.md',
        AISkill::AGENT_CONNECTIONS_CHAT => 'Connections/Chat.md',
        AISkill::AGENT_CONNECTIONS_OVERVIEW => 'Connections/Overview.md',
    ];

    /** @var array<string, mixed> */
    protected array $configValuesBefore = [];

    /** @var array<string, string[]>|null */
    protected ?array $packageClassesBySkillNameBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $this->configValuesBefore = $configTree->isInitialized() ? (array)$configTree->getValue() : [];
        // the connection packages hide themselves while AgentConnections is switched off: bind them as a host that runs it
        $packageClassesBySkillName = new ReflectionProperty(AISkill::class, 'packageClassesBySkillName');
        $this->packageClassesBySkillNameBefore = $packageClassesBySkillName->getValue();
        $packageClassesBySkillName->setValue(null, [
            'Agent.Files' => [AgentFilesMCPPackage::class],
            AISkill::AGENT_CONNECTIONS_OVERVIEW => [],
            AISkill::AGENT_CONNECTIONS_MAIL => [AgentConnectionsMailMCPPackage::class],
            AISkill::AGENT_CONNECTIONS_CALENDAR => [AgentConnectionsCalendarMCPPackage::class],
            AISkill::AGENT_CONNECTIONS_CONTACTS => [AgentConnectionsContactsMCPPackage::class],
            AISkill::AGENT_CONNECTIONS_DOCUMENTS => [AgentConnectionsDocumentsMCPPackage::class],
            AISkill::AGENT_CONNECTIONS_CHAT => [AgentConnectionsChatMCPPackage::class],
            AISkill::AGENT_CONNECTIONS_FILES => [AgentConnectionsFilesMCPPackage::class],
        ]);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $this->configValuesBefore);
        (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->setValue(null, $this->packageClassesBySkillNameBefore);
        parent::tearDown();
    }

    public function testUnderAReadCeilingOnFilesTheTextsNameNoHiddenTool(): void
    {
        $this->declareCapabilityLevelCeilings([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        $aISkillsService = $this->buildSkillsService();

        foreach (['Agent.Files', AISkill::AGENT_CONNECTIONS_DOCUMENTS] as $skillName) {
            $aISkill = $aISkillsService->getAISkillByName($skillName);
            $effectiveText = $aISkill->description . "\n" . $aISkill->getInstructionBlock();
            foreach (self::FILES_TOOLS_ABOVE_READ as $hiddenToolName) {
                self::assertStringNotContainsString($hiddenToolName, $effectiveText, "$skillName names the hidden tool $hiddenToolName");
            }
            self::assertStringNotContainsString('<!--', $effectiveText, 'no marker reaches the model');
        }
        $documentsInstruction = $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_DOCUMENTS)->instruction;
        self::assertStringContainsString('Files in a connected drive are read, never changed or commented.', $documentsInstruction);
        self::assertStringContainsString('`readGoogleDoc`', $documentsInstruction, 'the read tools stay');
        self::assertStringNotContainsString('a write waits', $documentsInstruction);
        self::assertStringNotContainsString('as a new Google Sheet', $aISkillsService->getAISkillByName('Agent.Files')->instruction);
    }

    public function testWithoutACeilingTheTextsAreTheFilesWithoutMarkers(): void
    {
        $this->declareCapabilityLevelCeilings([]);
        $aISkillsService = $this->buildSkillsService();

        $documentsInstruction = $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_DOCUMENTS)->instruction;
        foreach (['editGoogleDoc', 'createGoogleDocument', 'commentOnGoogleFile', 'In a run without the owner a write waits'] as $expectedPhrase) {
            self::assertStringContainsString($expectedPhrase, $documentsInstruction);
        }
        self::assertStringNotContainsString('never changed or commented', $documentsInstruction);
        self::assertStringContainsString('a result "as a new Google Sheet / Doc" → Agent.Connections.Documents', $aISkillsService->getAISkillByName('Agent.Files')->instruction);
        foreach (array_keys(self::GATED_SKILL_FILES) as $skillName) {
            self::assertStringNotContainsString('<!--', $aISkillsService->getAISkillByName($skillName)->instruction, $skillName);
        }
    }

    public function testReadCeilingsOnMailCalendarContactsAndChatLeaveOnlyTheReadProse(): void
    {
        $this->declareCapabilityLevelCeilings([
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_READ,
            AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_READ,
            AgentConnectionPermission::CAPABILITY_CONTACTS => AgentConnectionPermission::LEVEL_READ,
            AgentConnectionPermission::CAPABILITY_CHAT => AgentConnectionPermission::LEVEL_READ,
        ]);
        $aISkillsService = $this->buildSkillsService();

        $hiddenToolNamesBySkillName = [
            AISkill::AGENT_CONNECTIONS_MAIL => ['draftMail', 'sendMail'],
            AISkill::AGENT_CONNECTIONS_CALENDAR => ['createCalendarEvent', 'updateCalendarEvent', 'cancelCalendarEvent', 'answerCalendarInvitation'],
            AISkill::AGENT_CONNECTIONS_CONTACTS => ['createContact', 'updateContact', 'changeContactGroupMembers', 'mergeContacts', 'deleteContact'],
            AISkill::AGENT_CONNECTIONS_CHAT => ['postChatMessage'],
            AISkill::AGENT_CONNECTIONS_OVERVIEW => ['sendMail'],
        ];
        foreach ($hiddenToolNamesBySkillName as $skillName => $hiddenToolNames) {
            $instruction = $aISkillsService->getAISkillByName($skillName)->instruction;
            foreach ($hiddenToolNames as $hiddenToolName) {
                self::assertStringNotContainsString('`' . $hiddenToolName . '`', $instruction, "$skillName names the hidden tool $hiddenToolName");
            }
        }
        self::assertStringContainsString('Mailboxes are read here, never written', $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_MAIL)->instruction);

        $this->declareCapabilityLevelCeilings([AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_DRAFT]);
        $draftOnlyMailInstruction = $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_MAIL)->instruction;
        self::assertStringContainsString('`draftMail` saves a draft that reaches nobody', $draftOnlyMailInstruction);
        self::assertStringNotContainsString('`sendMail`', $draftOnlyMailInstruction);
    }

    public function testUnderAReadCeilingOnFilesTheDocumentsRoutingTextsAreTheReadOnlyVariant(): void
    {
        $this->declareCapabilityLevelCeilings([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]);
        $documentsSkill = $this->buildSkillsService()->getAISkillByName(AISkill::AGENT_CONNECTIONS_DOCUMENTS);

        self::assertSame('connected drives: read Docs, Sheets and Slides structured, and their comments', $documentsSkill->shortDescription);
        self::assertStringStartsWith('Read a Google Doc, Sheet or Slides deck or its comments: a named document', $documentsSkill->decisionCriteria);
        self::assertSame($documentsSkill->decisionCriteria, $documentsSkill->getDecisionCriteria());
        self::assertLessThanOrEqual(AISkill::MAX_DECISION_CRITERIA_CHARS, mb_strlen($documentsSkill->decisionCriteria));
        foreach (['edit', 'comment on', 'create', 'change', 'a new'] as $writeWord) {
            self::assertStringNotContainsStringIgnoringCase($writeWord, $documentsSkill->shortDescription . ' ' . $documentsSkill->decisionCriteria . ' ' . $documentsSkill->description, "names '$writeWord'");
        }
        self::assertStringContainsString('read Docs, Sheets and Slides structured', $documentsSkill->description);
        self::assertStringNotContainsString('Agent.Connections.Files', $documentsSkill->description, 'that skill has no tool left under READ');
        self::assertStringNotContainsString('edited', $this->buildSkillsService()->getAISkillByName('Agent.Files')->description);
    }

    public function testWithoutACeilingTheRoutingTextsAreTheFilesOwn(): void
    {
        $this->declareCapabilityLevelCeilings([]);
        $aISkillsService = $this->buildSkillsService();

        $documentsSkill = $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_DOCUMENTS);
        self::assertSame('connected drives: read Docs/Sheets/Slides structured, create, edit and comment with approval', $documentsSkill->shortDescription);
        self::assertStringStartsWith('Read, create or change Google Docs, Sheets or Slides, or comment on them.', $documentsSkill->decisionCriteria);
        self::assertStringContainsString('edit them through their own APIs or comment on them', $documentsSkill->description);
        self::assertStringContainsString('read structured or edited', $aISkillsService->getAISkillByName('Agent.Files')->description);
        self::assertSame("Read, search, draft or send e-mail in a connected mailbox.", $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_MAIL)->decisionCriteria);
        self::assertStringContainsString('merge, delete', $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_CONTACTS)->shortDescription);
    }

    public function testEachCeilingPicksTheFirstVariantWhoseToolsAreAllHidden(): void
    {
        $this->declareCapabilityLevelCeilings([
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_READ,
            AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_READ,
            AgentConnectionPermission::CAPABILITY_CONTACTS => AgentConnectionPermission::LEVEL_READ,
            AgentConnectionPermission::CAPABILITY_CHAT => AgentConnectionPermission::LEVEL_READ,
        ]);
        $aISkillsService = $this->buildSkillsService();
        self::assertSame('Read or search e-mail in a connected mailbox.', $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_MAIL)->decisionCriteria);
        self::assertSame('connected calendars: free/busy, events', $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_CALENDAR)->shortDescription);
        self::assertSame('contacts of the connected Google/Microsoft account: who a person is, e-mail address and phone, labels', $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_CONTACTS)->shortDescription);
        self::assertSame('team chat (Slack): read a thread or channel', $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_CHAT)->shortDescription);

        $this->declareCapabilityLevelCeilings([
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_DRAFT,
            AgentConnectionPermission::CAPABILITY_CONTACTS => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
        ]);
        self::assertSame('connected calendars: free/busy, free slots, events, agenda, invitations; create and change events and answer invitations with approval', $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_CALENDAR)->shortDescription);
        self::assertStringNotContainsString('`cancelCalendarEvent`', $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_CALENDAR)->instruction);
        self::assertStringContainsString('`updateCalendarEvent`', $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_CALENDAR)->instruction);
        self::assertSame('Read, search or draft e-mail in a connected mailbox.', $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_MAIL)->decisionCriteria);
        self::assertSame('contacts of the connected Google/Microsoft account: who a person is, e-mail address and phone, labels; create and change with approval', $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_CONTACTS)->shortDescription);
        self::assertSame('connected drives: create a text file, rename or move an item, with approval', $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_FILES)->shortDescription);
        self::assertSame(
            'connected drives: read Docs/Sheets/Slides structured, create, edit and comment with approval',
            $aISkillsService->getAISkillByName(AISkill::AGENT_CONNECTIONS_DOCUMENTS)->shortDescription,
            'at the write level every Documents tool is offered'
        );
    }

    public function testEveryGatedSkillFileHasMarkersThatFit(): void
    {
        foreach (self::GATED_SKILL_FILES as $skillFile) {
            $rawText = $this->readSkillFile($skillFile);
            self::assertTrue(AISkillToolGatedPassages::hasMarkers($rawText), "$skillFile carries a gate");
            self::assertSame([], AISkillToolGatedPassages::findMarkerProblems($rawText), $skillFile);
        }
    }

    protected function buildSkillsService(): AISkillsServiceWithRawSkillFilesDouble
    {
        $rawSkillFilesBySkillName = [];
        foreach (self::GATED_SKILL_FILES as $skillName => $skillFile) {
            $rawSkillFilesBySkillName[$skillName] = $this->readSkillFile($skillFile);
        }
        return new AISkillsServiceWithRawSkillFilesDouble($rawSkillFilesBySkillName);
    }

    protected function readSkillFile(string $skillFile): string
    {
        return (string)file_get_contents(dirname(__DIR__, 4) . '/config/app/AI/Skills/Agent/' . $skillFile);
    }

    /** @param array<string, string> $capabilityLevelCeilings */
    protected function declareCapabilityLevelCeilings(array $capabilityLevelCeilings): void
    {
        $configValues = $this->configValuesBefore;
        // a non-empty array: an empty one reads as "not loaded yet" and the committed file would answer
        $configValues['AI']['agentConnections'] = ['capabilityLevelCeilings' => $capabilityLevelCeilings, 'enabled' => false];
        $configValues['AI']['baseSkills'] = [];
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $configValues);
    }
}
