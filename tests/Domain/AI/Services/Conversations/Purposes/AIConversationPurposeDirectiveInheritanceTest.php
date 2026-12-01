<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Purposes;

use DDD\Domain\AI\Entities\Skills\AISkillSections;
use DDD\Domain\AI\Services\Conversations\Purposes\AIConversationPurposesService;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionProperty;

/**
 * What a child purpose's body does with the inherited directive (`directiveInheritance`): `Schedule.Run` declares
 * `append` for its children, so a schedule's own purpose keeps the run's rules (how the report is delivered, that
 * nothing else is sent) and adds the work of its runs after them — also the messages that are that work, which the
 * run's send rule leaves to a section of the purpose. A parent without the key keeps the replacing body; a child may
 * choose for itself; an empty body takes the parent's; a body without a heading of its own never lands inside the
 * parent's last marked section.
 */
class AIConversationPurposeDirectiveInheritanceTest extends IntegrationTestCase
{
    public const string SCHEDULE_RUN_PURPOSE_CLASS = 'DDD\\Domain\\AI\\Entities\\Conversations\\Purposes\\ScheduleRunPurpose';

    public const string SUPPORT_RUN_SECTION = "## Support run: the replies are the work\n\nReplying to a ticket is the work of this run: call `replyToTicket` as the support skill says.";

    /** @var array<string, mixed>|null */
    protected ?array $configTreeBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $this->configTreeBefore = $configTree->isInitialized() ? (array)$configTree->getValue() : null;
        Config::get('AI.Purposes.Schedule.Run');
    }

    protected function onTearDown(): void
    {
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $this->configTreeBefore ?? []);
    }

    public function testAScheduleChildKeepsTheRunsDirectiveAndAddsItsSectionAfterIt(): void
    {
        $this->addPurposeFile('Support', 'Unattended', $this->buildChildFile('Schedule.Run', static::SUPPORT_RUN_SECTION));

        $scheduleRunDirective = $this->getPurposesService()->getPurposeByName('Schedule.Run')->directive;
        $childDirective = $this->getPurposesService()->getPurposeByName('Support.Unattended')->directive;

        static::assertStringStartsWith($scheduleRunDirective, $childDirective, 'the run\'s rules stay, word for word');
        static::assertStringEndsWith(static::SUPPORT_RUN_SECTION, $childDirective);
        static::assertStringContainsString('## [reportChannel=CHAT]', $childDirective, 'the delivery sections are inherited');
    }

    public function testTheAppendedSectionIsCoreAndNotPartOfTheLastDeliverySection(): void
    {
        $this->addPurposeFile('Support', 'Unattended', $this->buildChildFile('Schedule.Run', static::SUPPORT_RUN_SECTION));

        $childDirective = $this->getPurposesService()->getPurposeByName('Support.Unattended')->directive;

        static::assertStringContainsString('Replying to a ticket is the work of this run', AISkillSections::fromMarkdown($childDirective)->getCoreText());
    }

    public function testABodyWithoutAHeadingGetsOneSoItNeverEndsUpInTheChatSection(): void
    {
        $this->addPurposeFile('Support', 'Unattended', $this->buildChildFile('Schedule.Run', 'Replying to a ticket is the work of this run.'));

        $childDirective = $this->getPurposesService()->getPurposeByName('Support.Unattended')->directive;

        static::assertStringEndsWith("## Support.Unattended\n\nReplying to a ticket is the work of this run.", $childDirective);
        static::assertStringContainsString('Replying to a ticket is the work of this run', AISkillSections::fromMarkdown($childDirective)->getCoreText());
    }

    public function testTheRunsSendRuleIsAboutTheReportAndLeavesTheWorkToThePurpose(): void
    {
        $scheduleRunDirective = $this->getPurposesService()->getPurposeByName('Schedule.Run')->directive;

        static::assertStringContainsString('unless a section of this
run\'s purpose names messages that are its work', $scheduleRunDirective);
        static::assertStringContainsString('do not call a tool to send it', $scheduleRunDirective);
        static::assertStringNotContainsString('do not call a send tool', $scheduleRunDirective, 'the earlier wording forbade every send tool');
        static::assertStringNotContainsString('You never send anything yourself', $scheduleRunDirective);
    }

    public function testAChildMayReplaceTheRunsDirective(): void
    {
        $this->addPurposeFile('Support', 'Unattended', $this->buildChildFile('Schedule.Run', '# A run of its own', 'directiveInheritance: replace'));

        static::assertSame('# A run of its own', $this->getPurposesService()->getPurposeByName('Support.Unattended')->directive);
    }

    public function testAChildOfAParentWithoutTheKeyStillReplacesItsBody(): void
    {
        $this->addPurposeFile('Intake', 'Chat', "---\npurposeClass: DDD\\Domain\\AI\\Entities\\Conversations\\Purposes\\AIConversationPurpose\ndescription: Takes a new customer in.\n---\n# Intake by chat\n");
        $this->addPurposeFile('Intake', 'Call', "---\npurposeClass: DDD\\Domain\\AI\\Entities\\Conversations\\Purposes\\AIConversationPurpose\ninheritsFrom: Intake.Chat\n---\n# Intake by phone\n");

        static::assertSame('# Intake by phone', $this->getPurposesService()->getPurposeByName('Intake.Call')->directive);
    }

    public function testAChildWithoutABodyTakesTheRunsDirective(): void
    {
        $this->addPurposeFile('Support', 'Unattended', $this->buildChildFile('Schedule.Run', ''));

        static::assertSame(
            $this->getPurposesService()->getPurposeByName('Schedule.Run')->directive,
            $this->getPurposesService()->getPurposeByName('Support.Unattended')->directive
        );
    }

    public function testTheModesAsTheServiceCombinesThem(): void
    {
        $aIConversationPurposesService = $this->getPurposesService();

        static::assertSame("# Parent\n\n## Child\n\ntext", $aIConversationPurposesService->combineInheritedDirective('A.Child', "# Parent\n", "## Child\n\ntext", 'append'));
        static::assertSame("### Deep\n", $aIConversationPurposesService->combineInheritedDirective('A.Child', '# Parent', "### Deep\n", 'replace'));
        static::assertSame("# Parent\n\n## A.Child\n\n### Deep", $aIConversationPurposesService->combineInheritedDirective('A.Child', '# Parent', "### Deep\n", 'append'), 'a level-3 heading would stay inside the parent\'s section');
        static::assertSame('own', $aIConversationPurposesService->combineInheritedDirective('A.Child', '# Parent', 'own', 'unknown'), 'an unknown mode reads as replace');
        static::assertSame('own', $aIConversationPurposesService->combineInheritedDirective('A.Child', '  ', 'own', 'append'));
    }

    protected function buildChildFile(string $parentPurposeName, string $body, string $extraFrontmatterLine = ''): string
    {
        return "---\npurposeClass: " . static::SCHEDULE_RUN_PURPOSE_CLASS . "\ninheritsFrom: {$parentPurposeName}\ndescription: The unattended support run.\nstartableViaApi: false\n"
            . ($extraFrontmatterLine !== '' ? $extraFrontmatterLine . "\n" : '')
            . "---\n" . $body . "\n";
    }

    protected function addPurposeFile(string $domain, string $feature, string $fileText): void
    {
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        $configValues = (array)$configTree->getValue();
        $configValues['AI']['Purposes'][$domain][$feature] = $fileText;
        $configTree->setValue(null, $configValues);
    }

    protected function getPurposesService(): AIConversationPurposesService
    {
        /** @var AIConversationPurposesService $aIConversationPurposesService */
        $aIConversationPurposesService = DDDService::instance()->getService(AIConversationPurposesService::class);

        return $aIConversationPurposesService;
    }
}
