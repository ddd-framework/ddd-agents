<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsAccountRights;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\AIConversationEntitlement;
use DDD\Domain\AI\Entities\Conversations\Agent\OfferedSkillCatalog;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinitions;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Entities\Skills\AISkillOfferRestrictions;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsDocumentsMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsMailMCPPackage;
use DDD\Tests\Agents\Domain\AI\Entities\Conversations\AgentEntitlementTestAccountRights;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionProperty;

/**
 * A connection tool whose needed level is above the application-wide ceiling of its capability
 * (`AI.agentConnections` `capabilityLevelCeilings`) is not offered: not in the tool catalog, not in the skill's tool
 * line, not named as restricted; a skill left without tools is neither offered nor named. A tool at or below the
 * ceiling stays, no ceiling changes nothing, and a ceiling of one adapter (per provider, so per connection) keeps
 * every tool offered for the runtime refusal.
 */
class AgentConnectionToolsAboveCapabilityCeilingTest extends UnitTestCase
{
    protected const array FILES_TOOL_NAMES = ['createFile', 'trashDriveItem', 'renameFile', 'moveItem'];

    protected const array DOCUMENTS_READ_TOOL_NAMES = ['readGoogleDoc', 'describeSpreadsheet', 'readSheetRange', 'readSlides', 'listGoogleComments'];

    /** @var array<string, mixed> */
    protected array $configValuesBefore = [];

    /** @var array<string, string[]>|null */
    protected ?array $packageClassesBySkillNameBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        // the connection packages hide themselves while AgentConnections is switched off: bind them as a host that runs it
        $packageClassesBySkillName = new ReflectionProperty(AISkill::class, 'packageClassesBySkillName');
        $this->packageClassesBySkillNameBefore = $packageClassesBySkillName->getValue();
        $packageClassesBySkillName->setValue(null, [
            AISkill::AGENT_CONNECTIONS_FILES => [AgentConnectionsFilesMCPPackage::class],
            AISkill::AGENT_CONNECTIONS_DOCUMENTS => [AgentConnectionsDocumentsMCPPackage::class],
        ]);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $this->configValuesBefore);
        (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->setValue(null, $this->packageClassesBySkillNameBefore);
        parent::tearDown();
    }

    public function testWithoutACeilingEveryToolIsOffered(): void
    {
        $this->declareAgentConnectionsConfiguration([]);

        self::assertSame(self::FILES_TOOL_NAMES, $this->findOfferedToolNames(AgentConnectionsFilesMCPPackage::class));
        self::assertSame(
            ToolDefinitions::forPackages([AgentConnectionsDocumentsMCPPackage::class], applyCapabilityLevelCeilings: false)->count(),
            ToolDefinitions::forPackages([AgentConnectionsDocumentsMCPPackage::class])->count()
        );
        self::assertFalse($this->buildSkill(AISkill::AGENT_CONNECTIONS_FILES)->isEmptiedByCapabilityLevelCeilings());
    }

    public function testAReadCeilingLeavesOnlyTheReadToolsOfTheCapability(): void
    {
        $this->declareAgentConnectionsConfiguration(['capabilityLevelCeilings' => [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]]);

        self::assertSame([], $this->findOfferedToolNames(AgentConnectionsFilesMCPPackage::class));
        self::assertSame(self::DOCUMENTS_READ_TOOL_NAMES, $this->findOfferedToolNames(AgentConnectionsDocumentsMCPPackage::class));
        self::assertSame(['searchMail', 'readMailThread', 'draftMail', 'sendMail', 'deriveMailSignature', 'proposeMailSignatureDesign', 'setMailSignature'], $this->findOfferedToolNames(AgentConnectionsMailMCPPackage::class), 'another capability keeps its tools');
        self::assertSame(self::DOCUMENTS_READ_TOOL_NAMES, $this->buildSkill(AISkill::AGENT_CONNECTIONS_DOCUMENTS)->getToolNames(), 'the skill\'s tool line names only what is offered');
    }

    public function testToolsAtOrBelowTheCeilingStay(): void
    {
        $this->declareAgentConnectionsConfiguration(['capabilityLevelCeilings' => [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL]]);

        self::assertSame(['createFile', 'renameFile', 'moveItem'], $this->findOfferedToolNames(AgentConnectionsFilesMCPPackage::class), 'the trash needs the delete level');
        self::assertCount(13, $this->findOfferedToolNames(AgentConnectionsDocumentsMCPPackage::class), 'no document tool needs more than the write level');
    }

    public function testAnOffCeilingDropsTheReadToolsToo(): void
    {
        $this->declareAgentConnectionsConfiguration(['capabilityLevelCeilings' => [AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_OFF]]);

        self::assertSame([], $this->findOfferedToolNames(AgentConnectionsMailMCPPackage::class));
    }

    public function testACeilingOfOneAdapterKeepsEveryToolOffered(): void
    {
        $this->declareAgentConnectionsConfiguration(['adapters' => ['GOOGLE' => ['capabilityLevelCeilings' => [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]]]]);

        self::assertSame(self::FILES_TOOL_NAMES, $this->findOfferedToolNames(AgentConnectionsFilesMCPPackage::class), 'refused at run time per connection, as before');
        self::assertFalse($this->buildSkill(AISkill::AGENT_CONNECTIONS_FILES)->isEmptiedByCapabilityLevelCeilings());
        self::assertSame(AgentConnectionPermission::LEVEL_READ, AgentConnectionsConfiguration::current()->getCapabilityLevelCeiling(AgentConnectionPermission::CAPABILITY_FILES, 'GOOGLE'), 'the runtime still applies it');
    }

    public function testToolsAboveTheCeilingAreNotListedAsRestricted(): void
    {
        $filesSkill = $this->buildSkill(AISkill::AGENT_CONNECTIONS_FILES);
        $documentsSkill = $this->buildSkill(AISkill::AGENT_CONNECTIONS_DOCUMENTS);
        $aiSkills = new AISkills();
        $aiSkills->add($filesSkill, $documentsSkill);
        $accountRightsWithoutConnections = new AgentEntitlementTestAccountRights([]);

        $this->declareAgentConnectionsConfiguration([]);
        $restrictedWithoutCeiling = $aiSkills->buildRestrictedCapabilitiesMarkdown($accountRightsWithoutConnections);
        self::assertStringContainsString('- createFile in ' . AISkill::AGENT_CONNECTIONS_FILES . ' (right: ' . AgentConnectionsAccountRights::USE_AGENT_CONNECTIONS . ')', $restrictedWithoutCeiling, 'no ceiling: a missing right is named as before');
        self::assertStringContainsString('- editGoogleDoc in ', $restrictedWithoutCeiling);

        $this->declareAgentConnectionsConfiguration(['capabilityLevelCeilings' => [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]]);
        $restrictedUnderCeiling = $aiSkills->buildRestrictedCapabilitiesMarkdown($accountRightsWithoutConnections);
        foreach (['createFile', 'trashDriveItem', 'renameFile', 'moveItem', 'editGoogleDoc', 'updateSheetRange', 'commentOnGoogleFile'] as $toolAboveCeiling) {
            self::assertStringNotContainsString('- ' . $toolAboveCeiling . ' in ', $restrictedUnderCeiling);
        }
        self::assertStringNotContainsString(AISkill::AGENT_CONNECTIONS_FILES, $restrictedUnderCeiling, 'a skill left without tools is not named either');
        self::assertStringContainsString('- readGoogleDoc in ' . AISkill::AGENT_CONNECTIONS_DOCUMENTS, $restrictedUnderCeiling, 'a tool within the ceiling still names its missing right');

        self::assertSame('', $aiSkills->buildRestrictedCapabilitiesMarkdown(new AgentEntitlementTestAccountRights([AgentConnectionsAccountRights::USE_AGENT_CONNECTIONS])));
    }

    public function testASkillLeftWithoutToolsIsNotOffered(): void
    {
        $aiSkills = new AISkills();
        $filesSkill = $this->buildSkill(AISkill::AGENT_CONNECTIONS_FILES);
        $documentsSkill = $this->buildSkill(AISkill::AGENT_CONNECTIONS_DOCUMENTS);
        $aiSkills->add($filesSkill, $documentsSkill);

        $this->declareAgentConnectionsConfiguration(['capabilityLevelCeilings' => [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ]]);
        self::assertTrue($filesSkill->isEmptiedByCapabilityLevelCeilings());
        self::assertSame([AISkill::AGENT_CONNECTIONS_DOCUMENTS], $this->findSkillNames($aiSkills->filterByCapabilityLevelCeilings()));
        self::assertSame([AISkill::AGENT_CONNECTIONS_DOCUMENTS], $this->findSkillNames((new AIConversationEntitlement())->filterSkills($aiSkills)));
        $offeredSkillCatalog = OfferedSkillCatalog::buildFor($aiSkills, new AISkillOfferRestrictions(), null);
        self::assertSame([AISkill::AGENT_CONNECTIONS_DOCUMENTS], $offeredSkillCatalog->getSkillNames());
        self::assertSame([AISkill::AGENT_CONNECTIONS_FILES], $offeredSkillCatalog->rejectedSkillNamesByStep['capabilityLevelCeilings'] ?? []);

        $this->declareAgentConnectionsConfiguration([]);
        self::assertSame([AISkill::AGENT_CONNECTIONS_FILES, AISkill::AGENT_CONNECTIONS_DOCUMENTS], OfferedSkillCatalog::buildFor($aiSkills, new AISkillOfferRestrictions(), null)->getSkillNames());
    }

    /** @param array<string, mixed> $agentConnectionsConfiguration the whole `AI.agentConnections` array of the test */
    protected function declareAgentConnectionsConfiguration(array $agentConnectionsConfiguration): void
    {
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $configValues = $configTree->isInitialized() ? (array)$configTree->getValue() : [];
        if ($this->configValuesBefore === []) {
            $this->configValuesBefore = $configValues;
        }
        // a non-empty array: an empty one reads as "not loaded yet" and the committed file would answer
        $configValues['AI']['agentConnections'] = $agentConnectionsConfiguration + ['enabled' => false];
        $configTree->setValue(null, $configValues);
    }

    /** @return string[] */
    protected function findOfferedToolNames(string $packageClass): array
    {
        $toolNames = [];
        foreach (ToolDefinitions::forPackages([$packageClass])->getElements() as $toolDefinition) {
            $toolNames[] = $toolDefinition->name;
        }
        return $toolNames;
    }

    protected function buildSkill(string $skillName): AISkill
    {
        $aiSkill = AISkill::newInstance();
        $aiSkill->name = $skillName;
        return $aiSkill;
    }

    /** @return string[] */
    protected function findSkillNames(AISkills $aiSkills): array
    {
        $skillNames = [];
        foreach ($aiSkills->getElements() as $aiSkill) {
            $skillNames[] = (string)$aiSkill->name;
        }
        return $skillNames;
    }
}
