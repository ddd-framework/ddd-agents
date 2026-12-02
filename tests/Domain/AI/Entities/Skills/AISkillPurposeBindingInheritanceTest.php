<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Skills;

use DDD\Domain\AI\Entities\Skills\AISkill;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Domain\AI\Services\Conversations\Purposes\AIConversationPurposesService;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionProperty;

/**
 * The purpose binding of a skill under a purpose that inherits from another one (`inheritsFrom`): a schedule's own
 * purpose (`Support.Rounds`, inheriting `Schedule.Run`) is offered, loads and preloads the skills bound to
 * `Schedule.Run` (`Agent.TaskRunReports`, whose tool `getPreviousTaskRunReports` was otherwise refused as "not
 * loaded"), and a skill excluded from `Schedule.Run` stays excluded in the child and in a delegation child of it.
 * A purpose without `inheritsFrom` is judged by its own name only.
 */
class AISkillPurposeBindingInheritanceTest extends IntegrationTestCase
{
    public const string SCHEDULE_RUN_PURPOSE_CLASS = 'DDD\\Domain\\AI\\Entities\\Conversations\\Purposes\\ScheduleRunPurpose';

    public const string GENERAL_PURPOSE_CLASS = 'DDD\\Domain\\AI\\Entities\\Conversations\\Purposes\\AIConversationPurpose';

    /** @var array<string, mixed>|null */
    protected ?array $configTreeBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $configTree = new ReflectionProperty(Config::class, 'configTree');
        Config::get('AI.Purposes.Schedule.Run');
        $this->configTreeBefore = $configTree->isInitialized() ? (array)$configTree->getValue() : null;
        AIConversationPurposesService::forgetPurposeNamesWithInheritedPurposeName();
        $this->addPurposeFile('Support', 'Rounds', "---\npurposeClass: " . static::SCHEDULE_RUN_PURPOSE_CLASS . "\ninheritsFrom: Schedule.Run\ndescription: The unattended support run.\nstartableViaApi: false\n---\n## Support run\n\nWork the tickets.\n");
        $this->addPurposeFile('Intake', 'Chat', "---\npurposeClass: " . static::GENERAL_PURPOSE_CLASS . "\ndescription: Takes a new customer in.\n---\n# Intake by chat\n");
        $this->addPurposeFile('Orphan', 'Child', "---\npurposeClass: " . static::GENERAL_PURPOSE_CLASS . "\ninheritsFrom: Missing.Parent\ndescription: Inherits from a purpose without a file.\n---\n# Orphan\n");
    }

    protected function onTearDown(): void
    {
        (new ReflectionProperty(Config::class, 'configTree'))->setValue(null, $this->configTreeBefore ?? []);
        AIConversationPurposesService::forgetPurposeNamesWithInheritedPurposeName();
    }

    public function testASkillBoundToTheRunIsOfferedInAScheduleChildPurpose(): void
    {
        $taskRunReports = $this->buildSkill(AISkill::AGENT_TASK_RUN_REPORTS, ['Schedule.Run'], []);

        static::assertTrue($taskRunReports->isOfferedUnderPurposeName('Schedule.Run'));
        static::assertTrue($taskRunReports->isOfferedUnderPurposeName('Support.Rounds'), 'the child is the run with overrides');
        static::assertFalse($taskRunReports->isOfferedUnderPurposeName('Intake.Chat'));
        static::assertFalse($taskRunReports->isOfferedUnderPurposeName(null), 'an open chat offers general skills only');
        static::assertFalse($taskRunReports->isOfferedUnderPurposeName('Orphan.Child'), 'a parent without a file is no parent');
    }

    public function testASkillExcludedFromTheRunIsExcludedInTheChildAndUnderItsTree(): void
    {
        $excludedFromRuns = $this->buildSkill('Demo.Outreach', [], ['Schedule.Run']);

        static::assertFalse($excludedFromRuns->isOfferedUnderPurposeName('Schedule.Run'));
        static::assertFalse($excludedFromRuns->isOfferedUnderPurposeName('Support.Rounds'));
        static::assertFalse($excludedFromRuns->isOfferedUnderPurposeName(null, 'Support.Rounds'), 'a delegation child of the support run');
        static::assertTrue($excludedFromRuns->isOfferedUnderPurposeName('Intake.Chat'));
        static::assertTrue($excludedFromRuns->isOfferedUnderPurposeName(null));
    }

    public function testAChildsOwnBindingStaysItsOwn(): void
    {
        $supportOnly = $this->buildSkill('Support.Autonomy', ['Support.Rounds'], []);

        static::assertTrue($supportOnly->isOfferedUnderPurposeName('Support.Rounds'));
        static::assertFalse($supportOnly->isOfferedUnderPurposeName('Schedule.Run'), 'a parent does not inherit its child\'s skills');
    }

    public function testTheCatalogFilterOfAScheduleChildKeepsTheRunsSkill(): void
    {
        $catalog = new AISkills();
        $taskRunReports = $this->buildSkill(AISkill::AGENT_TASK_RUN_REPORTS, ['Schedule.Run'], []);
        $generalSkill = $this->buildSkill('Demo.Notes', [], []);
        $excludedFromRuns = $this->buildSkill('Demo.Outreach', [], ['Schedule.Run']);
        $catalog->add($taskRunReports, $generalSkill, $excludedFromRuns);

        $offeredSkillNames = [];
        foreach ($catalog->filterByPurposeName('Support.Rounds')->getElements() as $offeredSkill) {
            $offeredSkillNames[] = $offeredSkill->name;
        }

        static::assertSame([AISkill::AGENT_TASK_RUN_REPORTS, 'Demo.Notes'], $offeredSkillNames);
    }

    public function testTheNamesAPurposeIsJudgedAs(): void
    {
        $aIConversationPurposesService = $this->getPurposesService();

        static::assertSame(['Support.Rounds', 'Schedule.Run'], $aIConversationPurposesService->getPurposeNameWithInheritedPurposeName('Support.Rounds'));
        static::assertSame(['Schedule.Run'], $aIConversationPurposesService->getPurposeNameWithInheritedPurposeName('Schedule.Run'));
        static::assertSame(['Orphan.Child'], $aIConversationPurposesService->getPurposeNameWithInheritedPurposeName('Orphan.Child'));
        static::assertSame(['Unknown.Purpose'], $aIConversationPurposesService->getPurposeNameWithInheritedPurposeName('Unknown.Purpose'));
    }

    /**
     * @param string[] $onlyUnderPurposeNames
     * @param string[] $notUnderPurposeNames
     */
    protected function buildSkill(string $skillName, array $onlyUnderPurposeNames, array $notUnderPurposeNames): AISkill
    {
        $aiSkill = new AISkill();
        $aiSkill->name = $skillName;
        $aiSkill->onlyUnderPurposeNames = $onlyUnderPurposeNames;
        $aiSkill->notUnderPurposeNames = $notUnderPurposeNames;
        return $aiSkill;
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
