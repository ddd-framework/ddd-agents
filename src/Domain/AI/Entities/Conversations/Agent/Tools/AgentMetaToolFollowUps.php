<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Tools;

/**
 * The follow-up tools of an opening meta tool: tools that only make sense once the conversation has used the opening
 * tool. `delegate` opens the delegation group (`check_delegations`, `message_sub_agent`, `wait_for_sub_agents`),
 * `update_task_plan` (or a plan the purpose seeded) opens the task-plan group (`set_task_status`, `get_task_plans`).
 * The opening tool is always offered; a group's follow-ups join the offer once the conversation unlocked the group
 * ({@see \DDD\Domain\AI\Entities\Conversations\AIConversation::unlocksMetaToolFollowUps()}) and stay for the rest of the
 * conversation, also after a compaction or a cold start. Under append-only loading they join through the history
 * (an `additional_tools` item, or the "Tools added now" text block under the `call_tool` delivery,
 * {@see \DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentAppendOnlyCall}), so the top-level `tools` never change for
 * them. A group a host offers from the start
 * ({@see \DDD\Domain\AI\Entities\Conversations\Agent\AgentModelInputOptions::$offersMetaToolFollowUpsFromTheStart})
 * stays top-level as before. Pure.
 */
class AgentMetaToolFollowUps
{
    /** The group `delegate` opens. */
    public const string GROUP_DELEGATION = 'delegation';

    /** The group `update_task_plan` (or a seeded plan) opens. */
    public const string GROUP_TASK_PLAN = 'taskPlan';

    /** @var array<string, string> The opening meta tool of each group. */
    public const array OPENING_TOOL_NAME_BY_GROUP = [
        self::GROUP_DELEGATION => DelegateTool::NAME,
        self::GROUP_TASK_PLAN => UpdateTaskPlanTool::NAME,
    ];

    /** @var array<string, string[]> The follow-up tools of each group, in their offer order. */
    public const array FOLLOW_UP_TOOL_NAMES_BY_GROUP = [
        self::GROUP_DELEGATION => [CheckDelegationsTool::NAME, MessageSubAgentTool::NAME, WaitForSubAgentsTool::NAME],
        self::GROUP_TASK_PLAN => [SetTaskStatusTool::NAME, GetTaskPlansTool::NAME],
    ];

    /** @return string[] The groups, in a fixed order. */
    public static function getGroups(): array
    {
        return array_keys(self::FOLLOW_UP_TOOL_NAMES_BY_GROUP);
    }

    /**
     * Every follow-up tool of the named groups (all groups when null).
     *
     * @param string[]|null $groups
     * @return string[]
     */
    public static function getFollowUpToolNames(?array $groups = null): array
    {
        $followUpToolNames = [];
        foreach (self::FOLLOW_UP_TOOL_NAMES_BY_GROUP as $group => $groupToolNames) {
            if ($groups === null || in_array($group, $groups, true)) {
                array_push($followUpToolNames, ...$groupToolNames);
            }
        }
        return $followUpToolNames;
    }

    /** Whether `$toolName` is the follow-up tool of a group. */
    public static function isFollowUpToolName(string $toolName): bool
    {
        return in_array($toolName, self::getFollowUpToolNames(), true);
    }

    /** @return string[] The opening meta tools of all groups. */
    public static function getOpeningToolNames(): array
    {
        return array_values(self::OPENING_TOOL_NAME_BY_GROUP);
    }
}
