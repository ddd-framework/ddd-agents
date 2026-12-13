---
name: ddd-module-agents-autonomy-specialist
description: "How the ddd-agents agent works without the owner and what it may do. Covers delegation (delegate, parallelTasks, model tiers, the advisor consultAdvisor, optimisation goals, check_delegations, wait_for_sub_agents, notifications, deadlines, background operations), background jobs (wake_me, stop_background_job, provider port, tool.call), schedules, unattended runs (fire steps, skip reasons, Schedule.Run and run purposes, backoff, done criteria), approved orders (drafts), automation eligibility, mandates (MCPToolRequiresMandate), supervisor, owner reports (send_owner_report, report mail). Use when the agent should delegate (also to cheaper models), ask a stronger model, optimise cost or speed, work in the background or run a task later, a background job stays RUNNING or never notifies, a schedule does not fire, fires twice, waits in PENDING_APPROVAL or hits its daily firings, a run step is NOT_COVERED, a sub-agent result never arrives, a tool lacks a mandate, no report mail is sent, or supervision is wanted."
metadata:
  author: mgamadeus
  version: "0.1.0"
  module: mgamadeus/ddd-agents
---

# Agents Autonomy Specialist

How the agent works when the owner is not in front of it — sub-agents, background jobs, schedules and other unattended
runs — and the gates that decide what it may do then: automation eligibility, mandates, the supervisor and the report it owes the
owner afterwards.

> **Install and wire the package first** with the entry skill `ddd-module-agents-specialist`; its host-duty table
> carries the console commands and cron lines that drive the mechanisms explained here (fire due schedules, sweep
> schedule state, deliver owed reports, reap runs whose worker died).

## Scope

| Area | What this skill explains | Main classes |
|---|---|---|
| Delegation | one child conversation per `delegate` call, its model tier, the advisor (`consultAdvisor`, `AgentAdvisorConsultationsService`: a stronger model asked once), its record, admission, run end, notification, continuation, background operations | `AIConversationDelegationSpawnService`, `AgentDelegationModelTiersService`, `AIConversationDelegationResultsService`, `AIConversationDelegationNotificationsService`, `AIConversationDelegationBatchesService`, `DelegationSubAgentRecord` |
| Optimisation goals | what a conversation is optimised for (cost, quality, speed): the default, the right to set them, the routes, the fact the model reads, the defaults each goal picks | `AgentOptimisationGoalsService`, `AgentOptimisationGoals`, `AgentConversationOptimisationGoalsTrait` |
| Background jobs | work outside the turn with a number and one end: detaching after the window of a step, `wake_me`, the one report, stop paths, the reaper's pass, the shared question "does work still run that wakes me", tool calls as jobs (`tool.call`) | `AgentBackgroundJob`, `AgentBackgroundJobsService`, `AgentBackgroundJobProviderInterface`, `AgentBackgroundJobNotificationsService`, `AgentWakingWorkService`, `AgentToolCallBackgroundJobsService`, `MCPToolRunsAsBackgroundJob` |
| Schedules | the schedule, the fire steps (skip reasons, `hasWorkForRun()` → `NOTHING_TO_DO`), the run of a schedule, the state sweep, the budget pot | `AIConversationSchedule`, `AIConversationSchedulesService`, `ScheduleRunPurpose`, `ScheduleBudgetPotsService` |
| Eligibility | whether automated work may run for an agent space or account | `AgentAutomationEligibilityService`, `AgentAutomationEligibility` |
| Mandates | standing permissions for tools the host declares as gated | `AgentMandate`, `AgentMandatesService`, `MCPToolRequiresMandate`, `AgentMandatesMCPPackage` |
| Approved orders | the owner's approval of a schedule's task and of what its runs may do without asking; the gate of each step of such a run | `AgentScheduleApprovalsService`, `AgentMandatesService::decideScheduleStep()`, `ScheduleOrderPermissionProposal`, `MCPToolAllowedInManagedRun`, `AdminAgentMandatesTrait` |
| Supervisor | a second agent that watches an owner conversation | `SupervisorCheckpointService`, `SupervisorCheckpointRunsService`, `SupervisorTools`, `SupervisorPolicy` |
| Owner reports | what an unattended run owes the owner and how it reaches them | `AIConversationOwnerReportDeliveryService`, `SendOwnerReportTool`, `AgentOwnerReportEmailsService`, `AgentTaskRunReportsMCPPackage` |

Not here: the conversation tree, run claims and the release of a child's run (loop skill
`ddd-module-agents-loop-specialist`); the attribute catalogue and the meta-tool contract (tools skill
`ddd-module-agents-tools-specialist`); owner consent in an attended turn (decisions-and-guards skill
`ddd-module-agents-decisions-and-guards-specialist`); writing the purpose file of a run (skills-and-purposes skill
`ddd-module-agents-skills-and-purposes-specialist`).

## Rules that always hold

1. **Which run gets no mandate from the dialogue is decided by `scheduleId` and the child test, not by the initiator
   type.** The mandate gate refuses a grant for a call whose `AgentToolCallProvenance` carries a `scheduleId` (a
   scheduled run and its sub-agents) and for any call inside a delegation child. A root run of
   `INITIATOR_TYPE_ADMIN_TASK`, or of a host's own owner-absent type without a `scheduleId`, gets the per-request
   grant attempted from its own seed message. A host that starts such runs gives them a `scheduleId` or keeps gated
   tools out of them. The supervisor skips every run that is not owner-present (`AIConversation::canBeSupervised()`).
2. **One `delegate` row is one sub-agent, one level deep.** A call with `parallelTasks` starts one per item, each on
   its own row. Its answer is final at the spawn; the result arrives later as exactly one signal row per run end
   (`SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED`). A child never delegates.
3. **The package ships the fire, sweep, reaper and owed-work commands, not their cron lines.** Without the host's cron
   line for `app:agent:fire-due-schedules` no schedule fires; without the cron lines of the sweep, the
   reaper and the owed-work command no deadline times out, no lost notification is re-sent and no owed report is
   delivered late.
4. **Eligibility is its own gate, never the budget.** Every default says "eligible"; a host with account states
   overrides `AgentAutomationEligibilityService`, including all three refusal methods.
5. **A mandate gates only a tool that carries `MCPToolRequiresMandate`.** The package tags none of its tools, and it
   derives nothing from a tool's effect. Action classes are the host's (`AgentMandate::getActionClasses()`). The one
   exception is a run under an approved order (rule 10): there a WRITE or DELETE without any gate is refused unless it
   carries `MCPToolAllowedInManagedRun`.
6. **A scheduled run never rides a one-instruction mandate**; a deferred order needs a TIME_WINDOW mandate granted while
   the owner is present. Nothing re-checks a mandate when a schedule fires; the live gate on each gated call does.
7. **The supervisor is off** (`enabled` false in the package's `supervisor.php`), has no environment switch, and never
   watches an unattended run.
8. **No report mail leaves without a host override** of `AgentOwnerReportEmailsService`: the default sends nothing.
9. **A scheduled run is a `Schedule.Run` conversation** with one delivery path: the platform delivers the report; the
   run never mails itself and never administers schedules; beyond the report it sends nothing, unless a section of
   its purpose names messages that are its work (a schedule purpose appends its body after `Schedule.Run`'s,
   `directiveInheritance: append`). The run blocks every tool that declares
   `MCPToolSendsMessageToOwner`: the host puts the attribute on its send tools. The package's purpose file names the
   host's schedule tools by fixed names; a host whose tools are named otherwise replaces the file (schedules
   reference).
10. **A schedule created from now on runs only under an order its owner approved.** It waits in `PENDING_APPROVAL`
    (never fires) until the owner approves the draft by its hash (widget `ScheduleOrderApproval`, admin `/approve`) or
    a host installer approves it with `grantOrderByConsole()`; a change of the task, timing or permissions ends the
    order. Each step of a run is decided by the order's permission rows (`decideScheduleStep()`); an uncovered step
    becomes an approval request for a person. Schedules stored before stay legacy and run as before until their owner
    approves a draft (`/draftOrder`). Mandates reference, "Approved orders of schedules".
11. **A background job ends once and is reported once, into the root.** The platform detaches a call after the window
    of its model step (`AI.backgroundJobs.detachWindowSeconds`), never the model; the end is one signal row
    (`BACKGROUND_JOB_ENDED`, or `…_WITHOUT_RESUME`), and a stop (owner, turn, agent, run cancel, delete) stamps the job
    reported in its own transaction, so no row follows. Every place that asks "does work still run that wakes this
    conversation" asks `AgentWakingWorkService` (sub-agent runs and unreported jobs alike). Background-jobs reference.

## Traps

- **Overriding only the find methods of eligibility.** The turn start acts on the find result itself, so turns of a
  SUSPENDED scope are released. But the state sweep, the fire step, the resume, the tool executor, the workers and the
  report mail ask the refusal methods, whose default refuses nothing: the sweep pauses nothing, schedules still fire,
  tools still execute, workers still run, mails still go. Override all three refusal methods.
- **Fire command without the expiry step.** `spawnRunConversationForClaimedSchedule()` does not expire a schedule; the
  command checks `AIConversationScheduleTransition::OPERATION_EXPIRE` before it claims.
- **Schedule tools without the provenance guard.** The package's schedule tools (`AgentTasksMCPPackage`) have
  it; a host's own create, change and delete tools must refuse a call whose `AgentToolCallProvenance` carries a `scheduleId`, or a mission text with "every
  day" re-creates its schedule on every run.
- **No reaper cron line.** A child whose worker died never ends; its parent waits until the owner writes again.
- **Reading the result from the `delegate` row's answer.** It says "started"; the result is a later signal row or
  `check_delegations`. A second overview check without news is answered "Nothing new since your last check_delegations"
  (end the turn with `wait_for_sub_agents`); follow-up-only steps are free of the step budget up to a cap
  (`ddd-module-agents-loop-specialist` › architecture of a turn).
- **A sub-agent refused for a missing mandate.** A child is never granted one; the parent makes the first gated call of
  the request, then delegates.
- **A gated call outside a one-instruction grant's request closes that grant** before it is refused or re-granted —
  also a call of a scheduled run or of a parallel conversation, so the owner's grant in another conversation ends.
- **Supervision switched on for unattended work.** `AIConversation::canBeSupervised()` excludes it by design.
- **Editing `supervisor.php` without restarting the workers**: each process reads the file once and keeps it.
- **`ai_tool_call_jobs` with `max_retries: 0`.** Symfony rejects an AMQP redelivery before any handler; without the one
  retry the redelivery after a dead tool worker is dropped. And no warm consumer (`min: 0`): a cold start eats the 30 s
  window, so even a fast call detaches.
- **Teaching the agent to poll a job.** Its end wakes the agent by itself; a host override of a package skill that
  still says "ask with the jobId" makes it report jobs as finished before their notification.

## Template: eligibility from the host's own states

A same-path subclass under the host's root namespace. The host writes the method that reads the state from its own columns;
everything else is the package's contract.

```php
<?php

declare(strict_types=1);

namespace App\Domain\AI\Services\Conversations\Eligibility;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Conversations\Eligibility\AgentAutomationEligibility;
use DDD\Domain\AI\Entities\Conversations\Eligibility\AgentEligibilityLogContext;
use DDD\Domain\AI\Services\Conversations\Eligibility\AgentAutomationEligibilityService as BaseAgentAutomationEligibilityService;

class AgentAutomationEligibilityService extends BaseAgentAutomationEligibilityService
{
    public function findEligibilityForAgentSpace(AgentSpace $agentSpace, bool $useCache = true): AgentAutomationEligibility
    {
        $eligibility = AgentAutomationEligibility::eligible($agentSpace->accountId);
        $state = $this->findStateOfAgentSpace($agentSpace, $useCache);
        if ($state !== AgentAutomationEligibility::STATE_ELIGIBLE) {
            $eligibility->state = $state;
            $eligibility->reason = 'agentSpace:' . strtolower($state);
            $eligibility->signalSource = AgentAutomationEligibility::SIGNAL_SOURCE_AGENT_SPACE;
            $eligibility->resumesAutomatically = $state === AgentAutomationEligibility::STATE_SUSPENDED;
        }
        return $eligibility;
    }

    public function refusesAutomation(AgentAutomationEligibility $eligibility, string $operation, AgentEligibilityLogContext $logContext): bool
    {
        if ($eligibility->isEligible() || $this->isSupportOverrideActive()) {
            return false;
        }
        // log $operation, $eligibility->buildInspectionFields() and $logContext->buildLogFields() here
        return true;
    }

    public function refusesAutomationForAgentSpace(AgentSpace $agentSpace, string $operation, AgentEligibilityLogContext $logContext): bool
    {
        return $this->refusesAutomation($this->findEligibilityForAgentSpace($agentSpace, false), $operation, $logContext);
    }

    public function refusesAutomationForAccountId(int $accountId, string $operation, AgentEligibilityLogContext $logContext): bool
    {
        return $this->refusesAutomation($this->findEligibilityForAccountId($accountId, false), $operation, $logContext);
    }

    /** One of the AgentAutomationEligibility STATE_* constants, read from the host's own columns; unknown = ENDED. */
    protected function findStateOfAgentSpace(AgentSpace $agentSpace, bool $useCache): string
    {
        return AgentAutomationEligibility::STATE_ELIGIBLE;
    }
}
```

Also override `findEligibilityForAccountId()` when the host has account states, and `buildAutomationStateSweepSqlFilter()`
on a same-path `AIConversationSchedulesService` so the state sweep finds the schedules of scopes that stopped being
eligible. A support override (`activateSupportOverride()` and its siblings) is process state the host holds.

## Task or symptom → reference

**Host developer**

| Task or symptom | Reference |
|---|---|
| Let the agent or a tool start sub-agents; a sub-agent's result never arrives; "queued" sub-agents | [delegation-and-sub-agents.md](references/delegation-and-sub-agents.md) |
| Let a conversation run for cost, quality or speed; the host's default goals; who may set them; the goals control; the picture quality or contact sheet a goal picks; under cost the model adds prices up or estimates a cost itself (`AgentOptimisationGoalsService::COST_FIGURES_RULE`); compare two eval runs | [optimisation-goals.md](references/optimisation-goals.md) |
| Run background operations of the host after a tool | [delegation-and-sub-agents.md](references/delegation-and-sub-agents.md) |
| Let long work of a module run past the turn: write an `AgentBackgroundJobProviderInterface`, detach after the window, start a job; a job stays RUNNING; its notification never arrives; "Still running in the background as job #N" | [background-jobs.md](references/background-jobs.md) |
| Let a tool method run as a job (`MCPToolRunsAsBackgroundJob`, `tool.call`); its result row `bgjob-<job>`; a tool does not run as a job; a dead tool worker, redelivery, PHP fatal | [background-jobs.md](references/background-jobs.md) (Tool calls as jobs), tools skill time-limits-and-parallel-calls.md |
| Wire the transports `ai_background_jobs` and `ai_tool_call_jobs`, the tables, the owner's stop route; caps of jobs (`maxJobsPerOwnerTurn`, per scheduled run) | [background-jobs.md](references/background-jobs.md) (What a host provides, Admission and limits) |
| `wake_me` refused or polling; `stop_background_job`; jobs in `check_delegations` and `wait_for_sub_agents` | [background-jobs.md](references/background-jobs.md) (The agent's tools) |
| Run the fire and sweep commands; a schedule does not fire, fires twice, or never stops | [schedules-and-unattended-runs.md](references/schedules-and-unattended-runs.md) |
| Write tools that create or change schedules; cap the spend of scheduled runs; give a schedule's runs their own purpose (model, plan, replies that are the run's work) | [schedules-and-unattended-runs.md](references/schedules-and-unattended-runs.md) |
| Stop automation for suspended or deleted spaces and accounts | [automation-eligibility.md](references/automation-eligibility.md) |
| Gate a tool behind a standing permission; "requires an active MANDATE" | [mandates.md](references/mandates.md) |
| A schedule waits in `PENDING_APPROVAL`; approve, revoke or draft an order; a run step is NOT_COVERED; a host write refused in a scheduled run; permissions of the host's own action classes; an installer's schedule never fires | [mandates.md](references/mandates.md) (Approved orders of schedules), [schedules-and-unattended-runs.md](references/schedules-and-unattended-runs.md) |
| Switch the supervisor on; give a purpose a supervisor policy | [supervisor.md](references/supervisor.md) |
| Send the report mail; an email run delivered but no mail left; build the owed-reports command | [owner-reports.md](references/owner-reports.md) |

**Package maintainer**

| Task or symptom | Reference |
|---|---|
| Change a writer of the sub-agent record, the notification or the deadline sweep | [delegation-and-sub-agents.md](references/delegation-and-sub-agents.md) |
| Change the admission, the check chain, the end and report of a job, a stop path, the reaper's background pass or the shared question `AgentWakingWorkService` | [background-jobs.md](references/background-jobs.md) |
| Change the fire claim, a skip reason, the backoff or the state-sweep table | [schedules-and-unattended-runs.md](references/schedules-and-unattended-runs.md) |
| Add a point that asks eligibility | [automation-eligibility.md](references/automation-eligibility.md) |
| Change the mandate gate, the one-instruction predicate or the approval check | [mandates.md](references/mandates.md) |
| Change a beat, the briefing or the acceptance of a decision | [supervisor.md](references/supervisor.md) |
| Change the report obligation, the outcome contract or the template report | [owner-reports.md](references/owner-reports.md) |
| Why it is built this way, what was rejected | [design-decisions.md](references/design-decisions.md) |

## Cross-references

- `ddd-module-agents-specialist` — installation, override points, transports, the host-duty table with the package's
  fire command and the command templates for sweeping schedule state, delivering owed reports and reaping dead runs.
- `ddd-module-agents-loop-specialist` — the conversation tree, run claims of a child, the release, recovery.
- `ddd-module-agents-tools-specialist` — `MCPToolRequiresMandate` among the tool attributes, the meta-tool contract,
  the structured-result keys a tool returns.
- `ddd-module-agents-decisions-and-guards-specialist` — owner consent before an outward action in an attended turn.
- `ddd-module-agents-skills-and-purposes-specialist` — purpose files: preloads, blocked tools, variant sections,
  `supervisorCadence`.
- `ddd-module-agents-context-specialist` — the clock and time zone the model sees.
- `ddd-module-agents-observability-specialist` — a turn that never answers, debugging a run.
