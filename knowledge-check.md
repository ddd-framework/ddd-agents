# Knowledge check 0.15.1

Version: 0.15.1
Since: v0.15.0

## Changelog entries

Paths: `entry` = `.claude/skills/ddd-module-agents-specialist/`, `autonomy` = `.claude/skills/ddd-module-agents-autonomy-specialist/`,
`tools` = `.claude/skills/ddd-module-agents-tools-specialist/`, `purposes` = `.claude/skills/ddd-module-agents-skills-and-purposes-specialist/`.

- **Added: the owner's schedule form chooses the run purpose.** — entry references/admin-views.md ("Creating and
  changing a schedule by hand": `purposeName`, `GET /runPurposes`, `AgentScheduleRunPurposeOption`,
  `proposedPermissions`); the trait row of the traits table
- **Added: the firing cap of a recurring task is per account.** — autonomy references/schedules-and-unattended-runs.md
  (limits: `findMaxCronFiringsPerDayForAccount()`, `findMinSecondsBetweenFiringsForAccount()`, `findAccountOfScheduleLimits()`,
  count cap 1440); config/app/AI/Skills/Agent/Tasks.md (the cap is named by the tool, not fixed)
- **Added: schedule offers of run purposes.** — purposes references/purposes-seeded-plan-done-criteria.md ("The schedule
  offer": `scheduleOffer` keys, `ScheduleRunOffer`, `singleActiveSchedule`, `countsTowardsSingleActiveSchedule()`,
  `appliesScheduleRunOfferDefaults`, `updateTaskSchedule` rule); autonomy schedules-and-unattended-runs.md (one task at
  a time); tools references/call-context-and-agent-space-defaults.md (`ToolArgumentDescriptionSuffix`,
  `ToolArgumentDescriptionSuffixes`, third parameter of `toOpenAiToolSchema()`)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AdminAgentScheduleRunPurposesGetRequestDto` | src/Presentation/Api/Admin/Schedules/Dtos/AdminAgentScheduleRunPurposesGetRequestDto.php | left out: *RequestDto |
| `AdminAgentScheduleRunPurposesGetResponseDto` | src/Presentation/Api/Admin/Schedules/Dtos/AdminAgentScheduleRunPurposesGetResponseDto.php | left out: *ResponseDto |
| `AgentScheduleRunPurposeOption` | src/Domain/AI/Entities/Conversations/Schedules/AgentScheduleRunPurposeOption.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/schedules-and-unattended-runs.md |
| `ScheduleRunOffer` | src/Domain/AI/Entities/Conversations/Purposes/ScheduleRunOffer.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/purposes-seeded-plan-done-criteria.md |
| `ToolArgumentDescriptionSuffix` | src/Domain/AI/Entities/MCPPackages/ToolArgumentDescriptionSuffix.php | .claude/skills/ddd-module-agents-tools-specialist/references/call-context-and-agent-space-defaults.md |
| `ToolArgumentDescriptionSuffixes` | src/Domain/AI/Entities/MCPPackages/ToolArgumentDescriptionSuffixes.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/purposes-seeded-plan-done-criteria.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change: commit 938233c read against the autonomy, tools, skills-and-purposes
and entry skills with their references (schedules-and-unattended-runs.md, purposes-seeded-plan-done-criteria.md,
call-context-and-agent-space-defaults.md, admin-views.md) and the agent's skill config/app/AI/Skills/Agent/Tasks.md.
`ddd-knowledge-check check` after the pass: 0 findings.

- Skills new or updated, their `description` triggers: ddd-module-agents-autonomy-specialist (run purpose also picked in
  the owner's schedule form, firing cap per account, "refused for its firings a day"; 1,007 characters),
  ddd-module-agents-skills-and-purposes-specialist (the schedule offer of a run purpose, `scheduleOffer`,
  `singleActiveSchedule`, "offer a run purpose when scheduling"; 1,008). No `#` in any description.
- References and READMEs updated: tools call-context-and-agent-space-defaults.md (description suffixes of an argument,
  `ToolArgumentDescriptionSuffix`); the schedule references and admin-views.md already carried the other changes.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the tool text and the
  Agent.Tasks skill no longer state a fixed number of firings a day; `task` and `cronSchedule` are no longer described
  as required by the schema (an offered run purpose may supply them). No renamed or removed symbol; no other package
  links here.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The owner's schedule form should let the owner pick how the runs work, and a pick should prefill the permissions"
    -> ddd-module-agents-specialist (admin screens) -> admin-views.md, `GET /runPurposes`.
  - "A customer's staff need a cron every 5 minutes but the tool refuses more than 4 firings a day" ->
    ddd-module-agents-autonomy-specialist -> schedules-and-unattended-runs.md, `findMaxCronFiringsPerDayForAccount()` and
    `findMinSecondsBetweenFiringsForAccount()`.
  - "The agent should pick a stock-check run purpose by itself with a default task and rhythm, one task only" ->
    ddd-module-agents-skills-and-purposes-specialist -> "The schedule offer" (`scheduleOffer`, `singleActiveSchedule`).
  - "Where is the text after a tool argument's description built per conversation?" ->
    ddd-module-agents-tools-specialist -> call-context-and-agent-space-defaults.md (`ToolArgumentDescriptionSuffixes`).
- Findings and fixes:
  - `ToolArgumentDescriptionSuffix` was named by no knowledge: named in call-context-and-agent-space-defaults.md.
  - Two skill descriptions had no trigger for the new behaviour: added within 1,024 characters.
- Open points: none.
