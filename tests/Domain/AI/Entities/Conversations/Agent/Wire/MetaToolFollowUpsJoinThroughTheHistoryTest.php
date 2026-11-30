<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Wire;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInput;
use DDD\Domain\AI\Entities\Conversations\Agent\OfferedSkillCatalog;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\AgentMetaToolFollowUps;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\CheckDelegationsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\MessageSubAgentTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\SetTaskStatusTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\WaitForSubAgentsTool;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentOfferedTools;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentOfferedToolsInputs;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentAppendOnlyCall;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentCallToolDelivery;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentPrefixEpoch;
use DDD\Domain\AI\Entities\Conversations\Messages\ContextRetentionSettings;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinitions;
use DDD\Domain\AI\Entities\Skills\AISkills;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Under append-only loading the follow-up tools of `delegate` and of the first task plan never change the top-level
 * `tools`: under `call_tool` they join as text under "Tools added now", under the native delivery as an item of their
 * own; a host that offers them from the start keeps them top-level; a later state epoch under `call_tool` lists them
 * as text again instead of carrying them top-level.
 */
class MetaToolFollowUpsJoinThroughTheHistoryTest extends UnitTestCase
{
    public function testUnderCallToolTheFollowUpsJoinAsTextAndTheTopLevelStaysTheOpeningTools(): void
    {
        $agentAppendOnlyCall = $this->buildCall(ContextRetentionSettings::TOOL_DELIVERY_CALL_TOOL, $this->offeredSchemas(true, true));

        $topLevelToolNames = $this->namesOf($agentAppendOnlyCall->topLevelToolSchemas);
        self::assertSame([], array_values(array_intersect($topLevelToolNames, AgentMetaToolFollowUps::getFollowUpToolNames())));
        self::assertContains('delegate', $topLevelToolNames);
        self::assertContains('update_task_plan', $topLevelToolNames);
        self::assertSame(AgentCallToolDelivery::NAME, $topLevelToolNames[count($topLevelToolNames) - 1]);
        self::assertSame(
            [CheckDelegationsTool::NAME, MessageSubAgentTool::NAME, SetTaskStatusTool::NAME, 'get_task_plans'],
            $agentAppendOnlyCall->appendedToolNamesOfThisCall
        );
        $developerText = (string)$agentAppendOnlyCall->appendedHistoryItems->insertionOfThisCall?->developerText;
        self::assertStringStartsWith(AgentCallToolDelivery::HEADER_TOOLS_LISTED, $developerText);
        self::assertStringContainsString('## ' . CheckDelegationsTool::NAME, $developerText);
        self::assertStringContainsString('## ' . SetTaskStatusTool::NAME, $developerText);
    }

    public function testBeforeTheOpeningToolsTheTopLevelToolsAreTheSameBytesAndNothingIsAppended(): void
    {
        $before = $this->buildCall(ContextRetentionSettings::TOOL_DELIVERY_CALL_TOOL, $this->offeredSchemas(false, false));
        $after = $this->buildCall(ContextRetentionSettings::TOOL_DELIVERY_CALL_TOOL, $this->offeredSchemas(true, true));

        self::assertSame($before->topLevelToolSchemas, $after->topLevelToolSchemas, 'the cached tools prefix holds');
        self::assertSame([], $before->appendedToolNamesOfThisCall);
    }

    public function testUnderTheNativeDeliveryTheFollowUpsJoinAsAnItemOfTheirOwn(): void
    {
        $agentAppendOnlyCall = $this->buildCall(ContextRetentionSettings::TOOL_DELIVERY_NATIVE, $this->offeredSchemas(false, true));

        self::assertNotContains(SetTaskStatusTool::NAME, $this->namesOf($agentAppendOnlyCall->topLevelToolSchemas));
        self::assertContains(SetTaskStatusTool::NAME, $this->namesOf($agentAppendOnlyCall->appendedHistoryItems->insertionOfThisCall?->chatCompletionsToolSchemas ?? []));
    }

    public function testAGroupOfferedFromTheStartKeepsItsTopLevelPlace(): void
    {
        $agentAppendOnlyCall = $this->buildCall(
            ContextRetentionSettings::TOOL_DELIVERY_CALL_TOOL,
            $this->offeredSchemas(true, true),
            AgentMetaToolFollowUps::getFollowUpToolNames([AgentMetaToolFollowUps::GROUP_TASK_PLAN])
        );

        $topLevelToolNames = $this->namesOf($agentAppendOnlyCall->topLevelToolSchemas);
        self::assertContains(SetTaskStatusTool::NAME, $topLevelToolNames);
        self::assertNotContains(CheckDelegationsTool::NAME, $topLevelToolNames);
        self::assertSame([CheckDelegationsTool::NAME, MessageSubAgentTool::NAME], $agentAppendOnlyCall->appendedToolNamesOfThisCall);
    }

    public function testTheWaitJoinsOnTheNotificationTurnThatOffersIt(): void
    {
        $offeredSchemas = $this->offeredSchemas(true, false, true);
        $agentAppendOnlyCall = $this->buildCall(ContextRetentionSettings::TOOL_DELIVERY_CALL_TOOL, $offeredSchemas);

        self::assertNotContains(WaitForSubAgentsTool::NAME, $this->namesOf($agentAppendOnlyCall->topLevelToolSchemas));
        self::assertContains(WaitForSubAgentsTool::NAME, $agentAppendOnlyCall->appendedToolNamesOfThisCall);
    }

    public function testALaterStateEpochUnderCallToolListsTheFollowUpsAgainInsteadOfCarryingThem(): void
    {
        $agentAppendOnlyCall = $this->buildCall(ContextRetentionSettings::TOOL_DELIVERY_CALL_TOOL, $this->offeredSchemas(true, false), [], [CheckDelegationsTool::NAME, MessageSubAgentTool::NAME]);

        self::assertNotContains(CheckDelegationsTool::NAME, $this->namesOf($agentAppendOnlyCall->topLevelToolSchemas));
        self::assertContains(CheckDelegationsTool::NAME, $agentAppendOnlyCall->appendedToolNamesOfThisCall);
    }

    /**
     * @param array<int, array<string, mixed>> $offeredToolSchemas
     * @param string[] $followUpNamesFromTheStart
     * @param string[] $carriedConditionalMetaToolNames
     */
    protected function buildCall(string $toolDelivery, array $offeredToolSchemas, array $followUpNamesFromTheStart = [], array $carriedConditionalMetaToolNames = []): AgentAppendOnlyCall
    {
        $agentPrefixEpoch = new AgentPrefixEpoch();
        $agentPrefixEpoch->toolDelivery = $toolDelivery;
        $agentPrefixEpoch->metaToolFollowUpNamesFromTheStart = $followUpNamesFromTheStart;
        $agentPrefixEpoch->carriedConditionalMetaToolNames = $carriedConditionalMetaToolNames;
        $agentModelInput = new AgentModelInput();
        $agentModelInput->prefixEpoch = $agentPrefixEpoch;
        $agentModelInput->messages = [];
        $toolSchemasByName = [];
        foreach ($offeredToolSchemas as $offeredToolSchema) {
            $toolSchemasByName[(string)$offeredToolSchema['function']['name']] = $offeredToolSchema;
        }
        return AgentAppendOnlyCall::buildFor($agentModelInput, $offeredToolSchemas, $toolSchemasByName, new AISkills(), true);
    }

    /** @return array<int, array<string, mixed>> */
    protected function offeredSchemas(bool $hasDelegateCall, bool $hasTaskPlan, bool $offersWaitForSubAgents = false): array
    {
        /** @var OfferedSkillCatalog $offeredSkillCatalog */
        $offeredSkillCatalog = self::instantiateWithoutConstructor(OfferedSkillCatalog::class);
        $offeredSkillCatalog->skills = new AISkills();
        $offeredSkillCatalog->alreadyLoadedSkillNames = [];
        $agentOfferedToolsInputs = new AgentOfferedToolsInputs();
        $agentOfferedToolsInputs->hasDelegateCall = $hasDelegateCall;
        $agentOfferedToolsInputs->hasTaskPlan = $hasTaskPlan;
        $agentOfferedToolsInputs->offersWaitForSubAgents = $offersWaitForSubAgents;
        $agentOfferedToolsInputs->offersConditionalMetaToolsFromTheStart = true;
        $agentOfferedToolsInputs->loadsSkillsAppendOnly = true;
        $agentOfferedToolsInputs->loadedSkillToolDefinitions = new ToolDefinitions();
        return AgentOfferedTools::buildFor($offeredSkillCatalog, $agentOfferedToolsInputs)->toOpenAiToolSchemas();
    }

    /**
     * @param array<int, array<string, mixed>> $toolSchemas
     * @return string[]
     */
    protected function namesOf(array $toolSchemas): array
    {
        return array_values(array_map(static fn (array $toolSchema): string => (string)($toolSchema['function']['name'] ?? ''), $toolSchemas));
    }
}
