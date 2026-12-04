<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentContextSegmentType;
use DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentModelInputTailEntry;
use DDD\Domain\AI\Entities\Conversations\Agent\OfferedSkillCatalog;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\AgentMetaToolFollowUps;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\CheckDelegationsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\MessageSubAgentTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\StopBackgroundJobTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WaitForSubAgentsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WakeMeTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentOfferedTools;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentOfferedToolsInputs;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentAppendOnlyCall;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentPrefixEpoch;
use DDD\Domain\AI\Entities\Conversations\Messages\ContextRetentionSettings;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinitions;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The offer of the background-work tools and the "Running in the background" tail entry, pure:
 *
 * - `wake_me` is offered top-level to a root that may set one, a scheduled run included (not to a sub-agent, not when
 *   the host switched the tools off); its place never moves, so the cached tools prefix holds;
 * - `check_delegations` and `stop_background_job` join once the root has a background job, also without delegation
 *   tools; under append-only loading they join through the history, never by a change of the top-level tools;
 * - the wait is offered on a notification turn of a root with a job;
 * - the tail entry BACKGROUND_WORK rides right before the clock, and only while a note is given.
 */
class BackgroundWorkOfferAndTailEntryTest extends UnitTestCase
{
    public function testARootThatMaySetAWakeUpIsOfferedItTopLevelBeforeTheJobGroup(): void
    {
        $names = AgentOfferedTools::buildFor($this->catalog(), $this->inputs(offersWakeMe: true))->getToolNames();
        self::assertContains(WakeMeTool::NAME, $names);
        self::assertNotContains(StopBackgroundJobTool::NAME, $names, 'no job yet');
        self::assertNotContains(CheckDelegationsTool::NAME, $names);

        foreach (['a sub-agent' => $this->inputs(offersWakeMe: false), 'the host switched the tools off' => $this->inputs(offersWakeMe: true, offersBackgroundWorkTools: false)] as $case => $agentOfferedToolsInputs) {
            self::assertNotContains(WakeMeTool::NAME, AgentOfferedTools::buildFor($this->catalog(), $agentOfferedToolsInputs)->getToolNames(), $case);
        }
    }

    public function testAJobUnlocksTheStatusReadAndTheStopAlsoWithoutDelegationTools(): void
    {
        $names = AgentOfferedTools::buildFor($this->catalog(), $this->inputs(offersWakeMe: true, hasBackgroundJobHistory: true, offersDelegationTools: false))->getToolNames();
        $checkPosition = (int)array_search(CheckDelegationsTool::NAME, $names, true);
        self::assertSame([CheckDelegationsTool::NAME, WakeMeTool::NAME, StopBackgroundJobTool::NAME], array_slice($names, $checkPosition, 3));
        self::assertNotContains(MessageSubAgentTool::NAME, $names, 'the message to a sub-agent belongs to the delegation group');
        self::assertNotContains('delegate', $names);

        $switchedOff = AgentOfferedTools::buildFor($this->catalog(), $this->inputs(offersWakeMe: true, hasBackgroundJobHistory: true, offersDelegationTools: false, offersBackgroundWorkTools: false))->getToolNames();
        self::assertNotContains(CheckDelegationsTool::NAME, $switchedOff);
        self::assertNotContains(StopBackgroundJobTool::NAME, $switchedOff);
    }

    public function testBothGroupsListTheStatusReadOnceAndTheWaitFollowsOnANotificationTurn(): void
    {
        $agentOfferedToolsInputs = $this->inputs(offersWakeMe: true, hasBackgroundJobHistory: true);
        $agentOfferedToolsInputs->hasDelegateCall = true;
        $agentOfferedToolsInputs->offersWaitForSubAgents = true;
        $names = AgentOfferedTools::buildFor($this->catalog(), $agentOfferedToolsInputs)->getToolNames();

        self::assertSame(1, count(array_keys($names, CheckDelegationsTool::NAME, true)));
        $checkPosition = (int)array_search(CheckDelegationsTool::NAME, $names, true);
        self::assertSame(
            [CheckDelegationsTool::NAME, MessageSubAgentTool::NAME, WaitForSubAgentsTool::NAME, WakeMeTool::NAME, StopBackgroundJobTool::NAME],
            array_slice($names, $checkPosition, 5)
        );

        $jobsOnly = $this->inputs(offersWakeMe: true, hasBackgroundJobHistory: true, offersDelegationTools: false);
        $jobsOnly->offersWaitForSubAgents = true;
        self::assertContains(WaitForSubAgentsTool::NAME, AgentOfferedTools::buildFor($this->catalog(), $jobsOnly)->getToolNames(), 'a job alone is waited for');
    }

    public function testTheGroupKeepsTheStatusReadOnceAmongTheFollowUpNames(): void
    {
        self::assertSame([CheckDelegationsTool::NAME, StopBackgroundJobTool::NAME], AgentMetaToolFollowUps::getFollowUpToolNames([AgentMetaToolFollowUps::GROUP_BACKGROUND_WORK]));
        $allFollowUpNames = AgentMetaToolFollowUps::getFollowUpToolNames();
        self::assertSame(array_values(array_unique($allFollowUpNames)), $allFollowUpNames);
        self::assertContains(StopBackgroundJobTool::NAME, $allFollowUpNames);
        self::assertNotContains(WakeMeTool::NAME, $allFollowUpNames, 'wake_me is top-level from the start');
    }

    public function testUnderAppendOnlyLoadingTheJobGroupJoinsThroughTheHistoryAndTheTopLevelHolds(): void
    {
        $before = $this->appendOnlyCall($this->inputs(offersWakeMe: true, loadsAppendOnly: true));
        $after = $this->appendOnlyCall($this->inputs(offersWakeMe: true, hasBackgroundJobHistory: true, loadsAppendOnly: true));

        self::assertSame($before->topLevelToolSchemas, $after->topLevelToolSchemas, 'the cached tools prefix holds');
        self::assertContains(WakeMeTool::NAME, $this->namesOf($after->topLevelToolSchemas));
        self::assertSame([CheckDelegationsTool::NAME, StopBackgroundJobTool::NAME], $after->appendedToolNamesOfThisCall);
    }

    public function testTheNoteRidesRightBeforeTheClockAndOnlyWhileItIsGiven(): void
    {
        $agentModelInput = new AgentModelInput();
        $agentModelInput->systemPrompt = 'BASE';
        $agentModelInput->timezone = new \DateTimeZone('Europe/Berlin');
        $agentModelInput->clockInstant = DateTime::fromTimestamp(1_789_000_000);
        self::assertNotContains(AgentModelInputTailEntry::KIND_BACKGROUND_WORK, $this->tailKinds($agentModelInput), 'no job: no entry');

        $agentModelInput->runningBackgroundJobsNote = 'Running in the background: background job #12 «npm run build» (95 s). Their results are NOT available yet; each end arrives as a notification. Never report one as finished before its notification.';
        $tailKinds = $this->tailKinds($agentModelInput);
        $backgroundWorkPosition = (int)array_search(AgentModelInputTailEntry::KIND_BACKGROUND_WORK, $tailKinds, true);
        self::assertSame(AgentModelInputTailEntry::KIND_CLOCK, $tailKinds[$backgroundWorkPosition + 1]);

        $backgroundWorkEntry = null;
        foreach ($agentModelInput->buildTailEntries(null, false)->getElements() as $agentModelInputTailEntry) {
            if ($agentModelInputTailEntry->kind === AgentModelInputTailEntry::KIND_BACKGROUND_WORK) {
                $backgroundWorkEntry = $agentModelInputTailEntry;
            }
        }
        self::assertSame(AgentContextSegmentType::SIGNAL, $backgroundWorkEntry?->segmentType);
        self::assertStringStartsWith(AgentModelInput::BACKGROUND_WORK_SIGNAL_PREFIX . 'Running in the background: background job #12', (string)$backgroundWorkEntry?->text);

        $agentModelInput->runningBackgroundJobsNote = '  ';
        self::assertNotContains(AgentModelInputTailEntry::KIND_BACKGROUND_WORK, $this->tailKinds($agentModelInput), 'a blank note is no entry');
    }

    protected function inputs(
        bool $offersWakeMe,
        bool $hasBackgroundJobHistory = false,
        bool $offersDelegationTools = true,
        bool $offersBackgroundWorkTools = true,
        bool $loadsAppendOnly = false
    ): AgentOfferedToolsInputs {
        $agentOfferedToolsInputs = new AgentOfferedToolsInputs();
        $agentOfferedToolsInputs->allowThreads = true;
        $agentOfferedToolsInputs->offersDelegationTools = $offersDelegationTools;
        $agentOfferedToolsInputs->offersWakeMe = $offersWakeMe;
        $agentOfferedToolsInputs->hasBackgroundJobHistory = $hasBackgroundJobHistory;
        $agentOfferedToolsInputs->offersBackgroundWorkTools = $offersBackgroundWorkTools;
        $agentOfferedToolsInputs->loadedSkillToolDefinitions = new ToolDefinitions();
        if ($loadsAppendOnly) {
            $agentOfferedToolsInputs->offersConditionalMetaToolsFromTheStart = true;
            $agentOfferedToolsInputs->loadsSkillsAppendOnly = true;
        }
        return $agentOfferedToolsInputs;
    }

    protected function catalog(): OfferedSkillCatalog
    {
        /** @var OfferedSkillCatalog $offeredSkillCatalog */
        $offeredSkillCatalog = self::instantiateWithoutConstructor(OfferedSkillCatalog::class);
        $offeredSkillCatalog->skills = new AISkills();
        $offeredSkillCatalog->alreadyLoadedSkillNames = [];
        return $offeredSkillCatalog;
    }

    protected function appendOnlyCall(AgentOfferedToolsInputs $agentOfferedToolsInputs): AgentAppendOnlyCall
    {
        $offeredToolSchemas = AgentOfferedTools::buildFor($this->catalog(), $agentOfferedToolsInputs)->toOpenAiToolSchemas();
        $agentPrefixEpoch = new AgentPrefixEpoch();
        $agentPrefixEpoch->toolDelivery = ContextRetentionSettings::TOOL_DELIVERY_CALL_TOOL;
        $agentPrefixEpoch->metaToolFollowUpNamesFromTheStart = [];
        $agentPrefixEpoch->carriedConditionalMetaToolNames = [];
        $agentModelInput = new AgentModelInput();
        $agentModelInput->prefixEpoch = $agentPrefixEpoch;
        $agentModelInput->messages = [];
        $toolSchemasByName = [];
        foreach ($offeredToolSchemas as $offeredToolSchema) {
            $toolSchemasByName[(string)$offeredToolSchema['function']['name']] = $offeredToolSchema;
        }
        return AgentAppendOnlyCall::buildFor($agentModelInput, $offeredToolSchemas, $toolSchemasByName, new AISkills(), true);
    }

    /**
     * @param array<int, array<string, mixed>> $toolSchemas
     * @return string[]
     */
    protected function namesOf(array $toolSchemas): array
    {
        $names = [];
        foreach ($toolSchemas as $toolSchema) {
            $names[] = (string)($toolSchema['function']['name'] ?? '');
        }
        return $names;
    }

    /** @return string[] */
    protected function tailKinds(AgentModelInput $agentModelInput): array
    {
        $tailKinds = [];
        foreach ($agentModelInput->buildTailEntries(null, false)->getElements() as $agentModelInputTailEntry) {
            $tailKinds[] = $agentModelInputTailEntry->kind;
        }
        return $tailKinds;
    }
}
