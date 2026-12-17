<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Turns;

use DDD\Domain\AI\Entities\MCPPackages\ToolArgumentDescriptionSuffixes;
use DDD\Domain\AI\Entities\Conversations\Agent\LoadableSubSkillTools;
use DDD\Domain\AI\Entities\MCPPackages\ToolDefinitions;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * What decides the tools one model call is offered beside the skill catalog: the facts
 * {@see \DDD\Domain\AI\Entities\Conversations\AIConversation::buildOfferedTools()} reads from the conversation, its
 * anchor message and the world, handed to the pure {@see AgentOfferedTools::buildFor()}. Read once, never re-read.
 */
class AgentOfferedToolsInputs extends ValueObject
{
    /** Sub-threads are allowed (an orchestrator, not a delegation child): `delegate` is offered. */
    public bool $allowThreads = true;

    /**
     * The conversation unlocked the delegation follow-ups ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Tools\AgentMetaToolFollowUps::GROUP_DELEGATION}:
     * it has delegated — a `delegate` row, loaded or stored — or the host offers them from the start): `check_delegations`,
     * `message_sub_agent` and `wait_for_sub_agents` are offered from then on (only with sub-threads). The name stays
     * because applications set the property.
     */
    public bool $hasDelegateCall = false;

    /**
     * The conversation unlocked the task-plan follow-ups ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Tools\AgentMetaToolFollowUps::GROUP_TASK_PLAN}:
     * it holds or held a task plan, its purpose seeds one, or the host offers them from the start): `set_task_status` is
     * offered from then on, `get_task_plans` under its own condition as well.
     */
    public bool $hasTaskPlan = false;

    /**
     * The conversation unlocked the background-work follow-ups ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Tools\AgentMetaToolFollowUps::GROUP_BACKGROUND_WORK}:
     * the root has or had a background job, or the host offers the follow-ups from the start; never a delegation child):
     * `check_delegations` and `stop_background_job` are offered from then on (with {@see $offersBackgroundWorkTools}),
     * also without a `delegate` row and without the delegation tools.
     */
    public bool $hasBackgroundJobHistory = false;

    /**
     * The conversation unlocked the owner-steps follow-up ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Tools\AgentMetaToolFollowUps::GROUP_OWNER_STEPS}:
     * it has stored a step for the owner's click, or the host offers the follow-ups from the start; never a delegation
     * child): `show_owner_step` is offered from then on.
     */
    public bool $hasOwnerStepHistory = false;

    /** The background-work tools may be offered (`AgentModelInputOptions::$offersBackgroundWorkTools`); false = no `wake_me`, no `stop_background_job`, no status report for jobs alone. */
    public bool $offersBackgroundWorkTools = true;

    /**
     * `wake_me` is offered: a root conversation (never a sub-agent), a scheduled run included, with
     * {@see $offersBackgroundWorkTools} — from the first call on, at a fixed place after `wait_for_sub_agents`.
     */
    public bool $offersWakeMe = false;

    /**
     * `wait_for_sub_agents` is offered although the conversation offers the delegation follow-ups only on such turns: a root
     * conversation, a turn opened by the ends of background work only (sub-agent runs, background jobs), and work whose
     * end wakes the conversation unfinished at the loop's start or after a step that started such work. With
     * {@see $hasDelegateCall} (or {@see $hasBackgroundJobHistory}) and the follow-ups offered from the start it is offered
     * anyway. Offered with the delegation tools, or with the background-work tools once the root has a background job
     * (also without a `delegate` row).
     */
    public bool $offersWaitForSubAgents = false;

    /** The owner is on the phone line: `askOwner` and the tool descriptions render their phone sections. */
    public bool $ownerIsOnThePhoneLine = false;

    /**
     * `findWidgets` is offered: a root conversation whose owner reads the chat or talks in the app with the
     * chat open — a screen surface. Never on the phone line, in a sub-agent, a scheduled, platform or external-agent run.
     */
    public bool $offersFindWidgets = false;

    /** The delegation tools may be offered (`AgentModelInputOptions::$offersDelegationTools`); false = none of the four. */
    public bool $offersDelegationTools = true;

    /** @var string[] the model tiers `delegate` offers as its `tier` argument (the host's mapped tiers); empty = no `tier` */
    public array $delegationModelTierNames = [];

    /** The facts about the tiers in `delegate`'s description; null = none. */
    public ?string $delegationModelTierFacts = null;

    /** The task-plan tools may be offered (`AgentModelInputOptions::$offersTaskPlanTools`); false = none of the three. */
    public bool $offersTaskPlanTools = true;

    /** `askOwner` is offered (`AgentModelInputOptions::$offersAskOwner`). */
    public bool $offersAskOwner = true;

    /**
     * `update_task_plan` is offered — not while the conversation's purpose seeded the plan it holds: a seeded plan is
     * worked, never rewritten, and the call would only be refused ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Tools\UpdateTaskPlanTool::findSeededPlanRefusal()}).
     */
    public bool $offersUpdateTaskPlan = true;

    /** How many finished task plans the working state keeps. */
    public int $finishedTaskPlanCount = 0;

    /** The plan-dynamics site guides the conversation — asked only while finished plans exist (false otherwise). */
    public bool $isGuidedByPlanDynamics = false;

    /** The run's report channel (`EMAIL` on an unattended e-mail run). */
    public ?string $reportChannel = null;

    /** The run's initiator type (null for an owner's chat). */
    public ?string $initiatorType = null;

    /** The run's report is already delivered. */
    public bool $reportIsDelivered = false;

    /** The tool definitions of the anchor's loaded skills, gated by the entitlement (skills and tools). */
    public ToolDefinitions $loadedSkillToolDefinitions;

    /** @var string[] The tools resident on the anchor message (their full schema is offered). */
    public array $residentToolNames = [];

    /**
     * @var string[] Every tool this conversation is never offered
     *      ({@see \DDD\Domain\AI\Entities\Conversations\AIConversation::findBlockedToolNamesOfConversationTree()}): the
     *      tree purpose's `blockedToolNames` and, in a delegated run, the tools that need the owner's own words. Despite
     *      its name it holds both lists; the name stays because applications set the property. Off the wire: resident
     *      schema, `load_tool` catalog and sub-skill tools alike.
     */
    public array $purposeBlockedToolNames = [];

    /**
     * @var string[] What the model reads in front of each tool argument the executor fills from the conversation's
     * space, by argument name; empty for a conversation without a space
     * ({@see \DDD\Domain\AI\Entities\Conversations\AIConversation::getDescriptionPrefixesOfToolArgumentsFilledFromAgentSpace()}).
     */
    public array $descriptionPrefixesOfToolArgumentsFilledFromAgentSpace = [];

    /**
     * @var ToolArgumentDescriptionSuffixes|null What the model reads after the description of a tool argument, per tool
     * and argument: facts of this conversation's account the static schema cannot know (the run purposes a schedule
     * tool may pick, {@see \DDD\Domain\AI\Entities\Conversations\AIConversation::getToolArgumentDescriptionSuffixes()});
     * null = none
     */
    public ?ToolArgumentDescriptionSuffixes $toolArgumentDescriptionSuffixes = null;

    /** The tools of the loaded roots' not yet loaded sub-skills, each with its sub-skill and one-line summary. */
    public LoadableSubSkillTools $loadableSubSkillTools;

    /** The `load_tool` catalog names the sub-skill tools without their summary. */
    public bool $listsSubSkillToolsByNameOnly = false;

    /**
     * The conversation loads skills append-only — the `load_skills` enum is the whole reachable catalog
     * (loaded skills and sub-skills included; a repeat answers "already loaded"), so it stays the same for the epoch,
     * and `load_tool` is not offered (a loaded skill brings all its tools).
     */
    public bool $loadsSkillsAppendOnly = false;

    /**
     * The append-only epoch carries the purpose's whole reachable domain tool set top-level — these
     * definitions are offered in full instead of the loaded skills' resident tools (the order never changes inside the
     * epoch); null = the resident tools of the loaded skills, as before.
     */
    public ?ToolDefinitions $appendOnlyReachableToolDefinitions = null;

    /**
     * The conditional meta tools whose condition is no follow-up group (`get_task_plans` beside the finished plans, an
     * e-mail run's `send_owner_report` after its delivery) are offered from the start, so the top-level `tools` never
     * change for them; a call outside the condition gets its existing answer with a next move. The follow-ups of an
     * opening meta tool ({@see \DDD\Domain\AI\Entities\Conversations\Agent\Tools\AgentMetaToolFollowUps}) wait for
     * their group ({@see $hasDelegateCall}, {@see $hasTaskPlan}) also then: they join through the history.
     */
    public bool $offersConditionalMetaToolsFromTheStart = false;

    /** Whether the loaded skills' tools are listed as text and called through `call_tool` (the descriptions of the meta tools say so). */
    public bool $toolsAreCalledThroughCallTool = false;

    public function __construct()
    {
        parent::__construct();
        $this->loadableSubSkillTools = new LoadableSubSkillTools();
    }
}
