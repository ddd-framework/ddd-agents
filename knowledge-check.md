# Knowledge check 0.15.0

Version: 0.15.0
Since: v0.14.8

## Changelog entries

Paths: `autonomy`, `decisions`, `tools`, `widgets`, `observability`, `entry` = `.claude/skills/ddd-module-agents-<…>-specialist/`
(`entry` = `ddd-module-agents-specialist`).

- **Added: the agent finds places by name.** — tools references/agent-files-and-connected-drives.md ("Places of
  `in`", "Words and filters"); the agent's skill config/app/AI/Skills/Agent/Files.md
- **Added: copying a folder keeps its empty folders.** — agent-files-and-connected-drives.md (copy plan, empty folders,
  folder parts of `STEP_COPY_BATCH`)
- **Added:** `AgentConnectionDriveItem::$isOwnedByConnectedAccount`, `isMyDriveRoot()`,
  `isFolderSharedWithConnectedAccount()` — agent-files-and-connected-drives.md ("Drive names", ownership sentence)
- **Fixed: an eval workspace stayed behind when its child process was ended.** — observability
  references/evaluation-fixtures.md ("The case's own workspace"); references/console-commands.md (`app:agent:eval-tools`
  options `--keepWorkspace`, `--repetition`, `--workspace-token`; child processes)
- **Changed:** the agent's skill `Agent.Tasks` — config/app/AI/Skills/Agent/Tasks.md ("The owner approves every new
  task", `PENDING_APPROVAL` in the status line)
- **Fixed: a managed run ran writes without a gate unchecked.** — tools references/tool-attributes.md
  (`MCPToolAllowedInManagedRun` row of the gates table); autonomy references/mandates.md ("Writes without a gate in a
  run under an order", traps); autonomy SKILL.md rules 5 and 10; entry references/host-duties.md section 11
- **Fixed: a revoke changes only the order in force.** — mandates.md (lifecycle bullet "Revoke")
- **Fixed: a closed schedule ends its order.** — mandates.md (lifecycle bullet "Close")
- **Changed: a mandate is written only by the package's services.** — mandates.md ("Only the package's services
  write a mandate", traps); entry references/tables-and-persisted-names.md (rights paragraph); host-duties.md section 11
- **Fixed:** the approval note of the task tools — Agent.Tasks skill text (a task waits for the approval; the note
  itself is tool output, no reference names it)
- **Fixed: the owner's click on a stored step.** — decisions references/owner-consent.md ("Confirmation by the owner's
  click": `targetKey`, `linesHash`, `FAILURE_STEP_CHANGED_SINCE_SHOWN`, `RUNNING_TIMEOUT_MINUTES`, `sweepSteps()`,
  `INTERNAL_FAILURE_TEXT`); host-duties.md section 4 (the reaper's step pass)
- **Added:** `ScheduleOrderPermissionProposal::$scopeRecordIds` — mandates.md ("Permissions of the host's own action
  classes")
- **Added: the lines of a step as text keys.** — owner-consent.md ("The lines of a step as text keys"); host-duties.md
  section 11 (texts to translate); README.md ("Approved orders and the owner's click on a step")
- **Fixed: the agent asked "Shall I …?" beside the step's button.** — owner-consent.md
  (`OwnerConsentReservation::isAwaitingOwnerClick()`)
- **Fixed: a stored step showed a second approval card in the chat.** — owner-consent.md (trace marks); web/README.md
  (TurnTrace, "A step that waits for the owner's click")
- **Added: approved orders — the owner's click on one step.** — owner-consent.md; widgets
  references/widget-classes-and-wire-names.md (`OwnerStepConfirmation`, `IS_WRITTEN_BY_TOOLS_ONLY`) and
  references/signal-sources.md (`STEP_CONFIRMATION`); entry references/admin-views.md; host-duties.md section 11;
  tables-and-persisted-names.md (`AgentStepConfirmations`); config/app/AI/ownerConsent.php
- **Added: approved orders — permissions of an application's own action classes.** — mandates.md ("Permissions of the
  host's own action classes"); owner-consent.md ("Steps of a scheduled run under an approved order")
- **Added: approving a legacy schedule.** — mandates.md; admin-views.md ("The approval"); schedules-and-unattended-runs.md
- **Fixed:** `AgentsModule` owns `DDD\Presentation\Api\Admin\Mandates\` — an owned namespace of the module (checked by
  the framework's module namespace test); `PENDING_APPROVAL` in the transition tools: schedules-and-unattended-runs.md
- **Added: approved orders — the admin surface.** — admin-views.md (traits table, "Creating and changing a schedule by
  hand", "The approval", "Mandates"); mandates.md (what a host provides); host-duties.md section 11
- **Fixed: a skipped occurrence no longer counts as a fire.** — autonomy references/schedules-and-unattended-runs.md
  (refund puts `lastFiredAt` back)
- **Fixed: an eval fire is never skipped for lack of work.** — schedules-and-unattended-runs.md
- **Added: approved orders of schedules.** — mandates.md ("Approved orders of schedules"); schedules-and-unattended-runs.md
  ("Approved orders"); autonomy SKILL.md (scope row, rule 10, routing row); widget-classes-and-wire-names.md
  (`ScheduleOrderApproval`); config/app/AI/Purposes/Schedule/Run.md; README.md
- **Added: the provider's HTTP status on the connection exceptions.** — agent-files-and-connected-drives.md ("Provider
  status")
- **Fixed: a provider's failure through the gate is an `AgentConnectionProviderException` again.** —
  agent-files-and-connected-drives.md ("Provider status", `previous:` by name)
- **What an application changes** (Schema, Schedules, Writes in scheduled runs, Mandates, Step confirmation) —
  host-duties.md section 11 and the table row; tables-and-persisted-names.md; README.md

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationStepConfirmationExecutePostRequestDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationStepConfirmationExecutePostRequestDto.php | left out: *RequestDto |
| `AIConversationStepConfirmationGetRequestDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationStepConfirmationGetRequestDto.php | left out: *RequestDto |
| `AIConversationStepConfirmationGetResponseDto` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationStepConfirmationGetResponseDto.php | left out: *ResponseDto |
| `AdminAgentMandateActionPostResponseDto` | src/Presentation/Api/Admin/Mandates/Dtos/AdminAgentMandateActionPostResponseDto.php | left out: *ResponseDto |
| `AdminAgentMandateIdRequestDto` | src/Presentation/Api/Admin/Mandates/Dtos/AdminAgentMandateIdRequestDto.php | left out: *RequestDto |
| `AdminAgentMandatesGetRequestDto` | src/Presentation/Api/Admin/Mandates/Dtos/AdminAgentMandatesGetRequestDto.php | left out: *RequestDto |
| `AdminAgentMandatesGetResponseDto` | src/Presentation/Api/Admin/Mandates/Dtos/AdminAgentMandatesGetResponseDto.php | left out: *ResponseDto |
| `AdminAgentMandatesTrait` | src/Presentation/Api/Admin/Mandates/AdminAgentMandatesTrait.php | .claude/skills/ddd-module-agents-autonomy-specialist/SKILL.md |
| `AdminAgentScheduleApprovePostRequestDto` | src/Presentation/Api/Admin/Schedules/Dtos/AdminAgentScheduleApprovePostRequestDto.php | left out: *RequestDto |
| `AdminAgentScheduleApprovePostResponseDto` | src/Presentation/Api/Admin/Schedules/Dtos/AdminAgentScheduleApprovePostResponseDto.php | left out: *ResponseDto |
| `AdminAgentScheduleCreatePostRequestDto` | src/Presentation/Api/Admin/Schedules/Dtos/AdminAgentScheduleCreatePostRequestDto.php | left out: *RequestDto |
| `AdminAgentScheduleDraftGetResponseDto` | src/Presentation/Api/Admin/Schedules/Dtos/AdminAgentScheduleDraftGetResponseDto.php | left out: *ResponseDto |
| `AgentConnectionProviderStatusTrait` | src/Domain/AI/Exceptions/Connections/AgentConnectionProviderStatusTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentConversationStepConfirmationsTrait` | src/Presentation/Api/Agents/Conversations/Controller/AgentConversationStepConfirmationsTrait.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentDriveFolderTarget` | src/Domain/AI/Services/Drives/AgentDriveFolderTarget.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentMandateAdministrationService` | src/Domain/AI/Services/Mandates/AgentMandateAdministrationService.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AgentMandateConstraints` | src/Domain/AI/Entities/Mandates/Constraints/AgentMandateConstraints.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/mandates.md |
| `AgentMandateListItem` | src/Domain/AI/Entities/Mandates/AgentMandateListItem.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AgentMandateListItems` | src/Domain/AI/Entities/Mandates/AgentMandateListItems.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `AgentMandateStep` | src/Domain/AI/Entities/Mandates/AgentMandateStep.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/mandates.md |
| `AgentMandateStepDecision` | src/Domain/AI/Entities/Mandates/AgentMandateStepDecision.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/mandates.md |
| `AgentScheduleApprovalsService` | src/Domain/AI/Services/Mandates/AgentScheduleApprovalsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/SKILL.md |
| `AgentStepConfirmation` | src/Domain/AI/Entities/Conversations/StepConfirmations/AgentStepConfirmation.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmations` | src/Domain/AI/Entities/Conversations/StepConfirmations/AgentStepConfirmations.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `AgentStepConfirmationsService` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md |
| `ConnectionChatPostMandateConstraints` | src/Domain/AI/Entities/Mandates/Constraints/ConnectionChatPostMandateConstraints.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/mandates.md |
| `ConnectionFileWriteMandateConstraints` | src/Domain/AI/Entities/Mandates/Constraints/ConnectionFileWriteMandateConstraints.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/mandates.md |
| `ConnectionMailSendMandateConstraints` | src/Domain/AI/Entities/Mandates/Constraints/ConnectionMailSendMandateConstraints.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/mandates.md |
| `DBAgentStepConfirmation` | src/Domain/AI/Repo/DB/Conversations/StepConfirmations/DBAgentStepConfirmation.php | left out: DB* |
| `DBAgentStepConfirmationModel` | src/Domain/AI/Repo/DB/Conversations/StepConfirmations/DBAgentStepConfirmationModel.php | left out: DB*Model |
| `DBAgentStepConfirmations` | src/Domain/AI/Repo/DB/Conversations/StepConfirmations/DBAgentStepConfirmations.php | left out: DB* |
| `MCPToolAllowedInManagedRun` | src/Domain/AI/Entities/MCPPackages/MCPToolAllowedInManagedRun.php | .claude/skills/ddd-module-agents-autonomy-specialist/SKILL.md |
| `OwnerConsentLine` | src/Domain/AI/Entities/Conversations/Agent/Decisions/OwnerConsent/OwnerConsentLine.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/SKILL.md |
| `OwnerConsentStepTexts` | src/Domain/AI/Entities/Conversations/Agent/Decisions/OwnerConsent/StepTexts/OwnerConsentStepTexts.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/SKILL.md |
| `OwnerStepConfirmationConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/OwnerStepConfirmationConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ScheduleOrderApprovalConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/ScheduleOrderApprovalConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ScheduleOrderApprovalOutcome` | src/Domain/AI/Entities/Mandates/ScheduleOrders/ScheduleOrderApprovalOutcome.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/mandates.md |
| `ScheduleOrderDraft` | src/Domain/AI/Entities/Mandates/ScheduleOrders/ScheduleOrderDraft.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `ScheduleOrderDraftPermission` | src/Domain/AI/Entities/Mandates/ScheduleOrders/ScheduleOrderDraftPermission.php | .claude/skills/ddd-module-agents-specialist/references/admin-views.md |
| `ScheduleOrderPermissionProposal` | src/Domain/AI/Entities/Mandates/ScheduleOrders/ScheduleOrderPermissionProposal.php | .claude/skills/ddd-module-agents-autonomy-specialist/SKILL.md |
| `ToolOnlyWidgetBlockRemoval` | src/Domain/AI/Entities/Conversations/Widgets/ToolOnlyWidgetBlockRemoval.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |


`AgentMandateListItems` and `ScheduleOrderDraftPermission` are named in admin-views.md; `MCPToolAllowedInManagedRun`
in tool-attributes.md and mandates.md; `OwnerConsentLine` and `OwnerConsentStepTexts` in owner-consent.md;
`OwnerStepConfirmationConversationWidget`, `ScheduleOrderApprovalConversationWidget` and `ToolOnlyWidgetBlockRemoval`
in widget-classes-and-wire-names.md. Public members named by the knowledge besides: `AgentEvalRunnerService::cleanUpWorkspaceOfEndedChild()`,
`buildWorkspaceRunToken()`, `AgentEvalRunOptions::$workspaceRunToken` (evaluation-fixtures.md, console-commands.md),
`AgentConnectionDriveItem::isMyDriveRoot()`, `isFolderSharedWithConnectedAccount()`, `$isOwnedByConnectedAccount`
(agent-files-and-connected-drives.md), `MCPToolExecutorService::isUngatedWriteForManagedRun()` (tool-attributes.md,
mandates.md, host-duties.md).

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change: commit c4302ce read against the ten developer skills
(autonomy, decisions-and-guards, tools, widgets, observability and the entry skill's host-duties, admin-views,
tables-and-persisted-names, source-ownership.tsv), README.md, web/README.md and the agent's skill and purpose texts in
config/app/AI; the code read where the documentation names it (`refuseUngatedWriteInManagedRun()`,
`isUngatedWriteForManagedRun()`, `AgentStepConfirmationsService`, `OwnerConsentLine`, `OwnerConsentStepTexts`, the two
widgets, `ToolOnlyWidgetBlockRemoval`, `DBAgentStepConfirmation`, `AgentTasksMCPPackage`, the eval commands, the
reaper). `ddd-knowledge-check check` after the pass: 0 findings; `tests/Contract` (skill files, source ownership) and
the skill-file lint pass.

- Skills new or updated, their `description` triggers: ddd-module-agents-autonomy-specialist (approved orders,
  `PENDING_APPROVAL`, `MCPToolAllowedInManagedRun`, NOT_COVERED; 1,024 characters), ddd-module-agents-decisions-and-guards-specialist
  (the click on a stored step, "waits for a click"; 1,019), ddd-module-agents-specialist (approvals, mandates screens;
  1,021). No `#` in any description. Routing rows added to the autonomy, decisions-and-guards and entry skills.
- References and READMEs updated: autonomy mandates.md (revoke only ACTIVE, close ends the order, `scopeRecordIds`,
  writes without a gate, mandate writes only through the services, unattended runs, traps); decisions owner-consent.md
  (same target supersedes, `isAwaitingOwnerClick()`, trace marks, lines hash, timeout and reaper, text keys);
  tools tool-attributes.md (`MCPToolAllowedInManagedRun`) and agent-files-and-connected-drives.md (ownership of drive
  items); widgets widget-classes-and-wire-names.md (`IS_WRITTEN_BY_TOOLS_ONLY`, the two widgets, the frontend half) and
  signal-sources.md (`STEP_CONFIRMATION`); observability evaluation-fixtures.md and console-commands.md (workspace
  token, ended children); entry host-duties.md (section 11 with the DDL, routes, widgets, texts, internal writes;
  section 4 reaper pass; table rows), tables-and-persisted-names.md (37 entities, `AgentStepConfirmations`, mandate
  rights), admin-views.md (`ScheduleOrderDraftPermission`, `AgentMandateListItems`); README.md (section "Approved
  orders and the owner's click on a step"); web/README.md (a step that waits for the owner's click; no component for
  the two widgets); config/app/AI/Skills/Agent/Tasks.md (approval, `PENDING_APPROVAL`, `permissions`); CHANGELOG.md
  (entries for the finder paths, empty folders, drive item ownership, eval workspace clean-up, Agent.Tasks; section
  "What an application changes" with the schema-diff step).
- Stale knowledge removed: owner-consent.md said an older open step of the same tool is superseded (now: same target
  only); mandates.md said a revoke of any order row leaves a draft (now: ACTIVE rows only, and only when no other order
  is in force) and that nothing but mandates gates a scheduled run; autonomy SKILL.md rule 5 (the managed-run
  exception); Agent.Tasks listed no `PENDING_APPROVAL` and promised a background task starts at once;
  host-duties.md said no schedule tools ship and the web part is a placeholder; widget-classes-and-wire-names.md said
  the web half is not released; tables-and-persisted-names.md counted 36 entities.
- Trigger questions:
  - "A task the agent created never fires and shows PENDING_APPROVAL — what does the host have to do?" →
    ddd-module-agents-autonomy-specialist (routing row) → mandates.md "Approved orders of schedules"; the host side in
    ddd-module-agents-specialist → host-duties.md section 11.
  - "In a scheduled run our `updateTicketNote` tool is refused although no mandate is involved" →
    ddd-module-agents-autonomy-specialist (rule 5, rule 10) → mandates.md "Writes without a gate in a run under an
    order"; ddd-module-agents-tools-specialist → tool-attributes.md (`MCPToolAllowedInManagedRun`).
  - "The owner clicked Run on a step and nothing happened, the agent shows the step again" →
    ddd-module-agents-decisions-and-guards-specialist (routing row) → owner-consent.md "Confirmation by the owner's
    click" (`linesHash`, SUPERSEDED).
- Findings and fixes:
  - Eight new symbols were named by no knowledge (`AgentMandateListItems`, `MCPToolAllowedInManagedRun`,
    `OwnerConsentLine`, `OwnerConsentStepTexts`, `OwnerStepConfirmationConversationWidget`,
    `ScheduleOrderApprovalConversationWidget`, `ScheduleOrderDraftPermission`, `ToolOnlyWidgetBlockRemoval`): named in
    their references.
  - The host duties named neither the DDL nor the routes, widgets and texts of the approved orders: section 11 and an
    upgrade section in CHANGELOG.md added.
  - The CHANGELOG had no entries for the agent finder paths, the empty folders of a copy, the drive item ownership and
    the eval workspace clean-up: added.
  - Public-repository rule: doc comments and test comments named an internal plan document and owner decision ids,
    a test comment a person's name, the CHANGELOG internal review labels: neutralised (doc and test comments only, no
    code changed).
- Open points: test fixtures written before this release still carry a person's name in sample strings
  (web/src/chat/controller/_derive-agent-activity.spec.ts, tests/…/AIConversationTraceEventPayloadTest.php) and an
  environment name in tests/…/AgentRecordedRunComparisonTest.php — outside this release's diff, left for a separate
  clean-up.
