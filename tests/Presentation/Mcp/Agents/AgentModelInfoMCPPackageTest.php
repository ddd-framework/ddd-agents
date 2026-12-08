<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\Agents;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinitions;
use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentModelInfoMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\AgentModelMCPPackage;
use DDD\Tests\Agents\Domain\AI\Services\Skills\AISkillsServiceWithRawSkillFilesDouble;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;
use ReflectionProperty;

/**
 * The agent tells which model answers instead of inventing one: `getConversationModel` names the model of the message
 * that called it and the model of a pending switch, and says it cannot tell when none is recorded. The tool is offered
 * where nobody may switch the model (the package default): Agent.Model then keeps the info package only, and its texts
 * promise no switch.
 */
class AgentModelInfoMCPPackageTest extends UnitTestCase
{
    protected const string MODEL_SKILL_FILE = '/config/app/AI/Skills/Agent/Model.md';

    /** @var array<string, mixed> */
    protected array $configValuesBefore = [];

    /** @var array<string, string[]>|null */
    protected ?array $packageClassesBySkillNameBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $this->configValuesBefore = $configTree->isInitialized() ? (array)$configTree->getValue() : [];
        $this->packageClassesBySkillNameBefore = (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->getValue();
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $this->configValuesBefore);
        (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->setValue(null, $this->packageClassesBySkillNameBefore);
        parent::tearDown();
    }

    public function testTheToolTellsTheModelOfThisAnswerAndOfAPendingSwitch(): void
    {
        $agentModelInfoMCPPackage = $this->buildPackageWithDisplayNames();
        $callMessage = new AIConversationMessage();
        $callMessage->aiModelName = 'vendor/model-a';
        $conversation = new AIConversation();
        $conversation->id = 9001;

        $answerText = $this->readAnswerText($agentModelInfoMCPPackage, $callMessage, $conversation);
        self::assertStringContainsString('This conversation runs on Model A.', $answerText);

        $conversation->aiModelNameOverride = 'vendor/model-b';
        $answerText = $this->readAnswerText($agentModelInfoMCPPackage, $callMessage, $conversation);
        self::assertStringContainsString('This answer comes from Model A.', $answerText);
        self::assertStringContainsString('From the next message on, Model B answers', $answerText);

        $conversation->aiModelNameOverride = 'vendor/model-a';
        self::assertStringContainsString('runs on Model A', $this->readAnswerText($agentModelInfoMCPPackage, $callMessage, $conversation), 'a switch to the running model is no pending switch');

        unset($conversation->aiModelNameOverride);
        $callMessage->aiModelName = 'vendor/unlisted-model';
        self::assertStringContainsString('runs on vendor/unlisted-model', $this->readAnswerText($agentModelInfoMCPPackage, $callMessage, $conversation), 'the catalog name when the picker list does not name it');

        $answerText = $this->readAnswerText($agentModelInfoMCPPackage, new AIConversationMessage(), $conversation);
        self::assertStringContainsString('not recorded', $answerText);
        self::assertStringContainsString('never guess', $answerText);
    }

    public function testTheToolIsAReadOfferedToEveryoneUnderAgentModel(): void
    {
        self::assertSame('agent.model.info', AgentModelInfoMCPPackage::$name);
        self::assertTrue(AgentModelInfoMCPPackage::isAvailable());
        $effectAttributes = (new ReflectionMethod(AgentModelInfoMCPPackage::class, 'getConversationModel'))->getAttributes(MCPToolEffect::class);
        self::assertCount(1, $effectAttributes);
        self::assertSame(MCPToolEffect::READ, $effectAttributes[0]->newInstance()->effect);
        $toolNames = [];
        foreach (ToolDefinitions::forPackages([AgentModelInfoMCPPackage::class])->getElements() as $toolDefinition) {
            $toolNames[] = $toolDefinition->name;
        }
        self::assertSame(['getConversationModel'], $toolNames);

        // the package default lets nobody switch: the skill stays with the info package alone. Decided per account on
        // every read, never by the installation availability that is read once per process
        self::assertTrue(AgentModelMCPPackage::isAvailable());
        self::assertFalse(AgentModelMCPPackage::isAvailableToAuthenticatedAccount());
        self::assertTrue(AgentModelInfoMCPPackage::isAvailableToAuthenticatedAccount());
        self::assertSame(
            [AISkill::AGENT_MODEL => [AgentModelInfoMCPPackage::class]],
            AISkill::withoutPackagesUnavailableToAuthenticatedAccount([AISkill::AGENT_MODEL => [AgentModelMCPPackage::class, AgentModelInfoMCPPackage::class]])
        );
    }

    public function testWithoutTheSwitchToolTheSkillOnlyTellsTheModel(): void
    {
        $modelSkill = $this->readEffectiveModelSkill([AgentModelInfoMCPPackage::class]);

        self::assertStringContainsString('`getConversationModel`', $modelSkill->instruction);
        self::assertStringNotContainsString('switchConversationModel', $modelSkill->instruction);
        self::assertStringContainsString('The model cannot be switched in this conversation', $modelSkill->instruction);
        self::assertStringNotContainsString('<!--', $modelSkill->instruction);
        self::assertSame('tell which language model answers in this conversation', $modelSkill->shortDescription);
        self::assertStringContainsString('cannot be switched', $modelSkill->description);
        self::assertLessThanOrEqual(AISkill::MAX_DECISION_CRITERIA_CHARS, mb_strlen($modelSkill->decisionCriteria));
    }

    public function testWithTheSwitchToolTheSkillTellsAndSwitches(): void
    {
        $modelSkill = $this->readEffectiveModelSkill([AgentModelMCPPackageOfferedToEveryAccount::class, AgentModelInfoMCPPackage::class]);

        self::assertStringContainsString('`getConversationModel`', $modelSkill->instruction);
        self::assertStringContainsString('`switchConversationModel`', $modelSkill->instruction);
        self::assertStringNotContainsString('cannot be switched', $modelSkill->instruction);
        self::assertStringNotContainsString('<!--', $modelSkill->instruction);
        self::assertSame("tell which language model answers, and switch it when the owner asks", $modelSkill->shortDescription);
        self::assertStringStartsWith('Someone asks which language model you are or run on', $modelSkill->decisionCriteria);
        self::assertLessThanOrEqual(AISkill::MAX_DECISION_CRITERIA_CHARS, mb_strlen($modelSkill->decisionCriteria));
    }

    protected function buildPackageWithDisplayNames(): AgentModelInfoMCPPackage
    {
        return new class extends AgentModelInfoMCPPackage {
            protected function describeModelName(string $modelName): string
            {
                return ['vendor/model-a' => 'Model A', 'vendor/model-b' => 'Model B'][$modelName] ?? $modelName;
            }
        };
    }

    protected function readAnswerText(AgentModelInfoMCPPackage $agentModelInfoMCPPackage, AIConversationMessage $callMessage, AIConversation $conversation): string
    {
        $callProvenance = new AgentToolCallProvenance(
            toolCallOriginMessage: $callMessage,
            conversationId: 9001,
            rootConversationId: 9001,
            toolName: 'getConversationModel',
            conversation: $conversation,
        );
        return (string)json_encode($agentModelInfoMCPPackage->getConversationModel($callProvenance)->content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @param string[] $packageClasses the packages Agent.Model binds where the skill is read */
    protected function readEffectiveModelSkill(array $packageClasses): AISkill
    {
        $configValues = $this->configValuesBefore;
        // a non-empty array: an empty one reads as "not loaded yet" and the committed file would answer
        $configValues['AI']['agentConnections'] = ['capabilityLevelCeilings' => [], 'enabled' => false];
        $configValues['AI']['baseSkills'] = [];
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $configValues);
        (new ReflectionProperty(AISkill::class, 'packageClassesBySkillName'))->setValue(null, [AISkill::AGENT_MODEL => $packageClasses]);

        $aISkillsService = new AISkillsServiceWithRawSkillFilesDouble([
            AISkill::AGENT_MODEL => (string)file_get_contents(dirname(__DIR__, 4) . self::MODEL_SKILL_FILE),
        ]);
        $modelSkill = $aISkillsService->getAISkillByName(AISkill::AGENT_MODEL);
        self::assertInstanceOf(AISkill::class, $modelSkill);
        return $modelSkill;
    }
}
