# Knowledge check 0.14.6

Version: 0.14.6
Since: v0.14.5

## Changelog entries

- **Fixed: the purpose binding of a skill follows `inheritsFrom`** — .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/skill-file-format.md (`onlyUnderPurposeNames`, `notUnderPurposeNames`); .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/hierarchy-and-loading.md (offer step 6 `purposeBinding`, purpose preload row, delegation children); .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/purposes-seeded-plan-done-criteria.md (`inheritsFrom`, preloads only on a kickoff, `Schedule.Run`); .claude/skills/ddd-module-agents-autonomy-specialist/references/schedules-and-unattended-runs.md (the purpose of a run); .claude/skills/ddd-module-agents-autonomy-specialist/references/owner-reports.md (earlier reports of a task)

## New symbols

- `AIConversationPurposesService::getPurposeNameWithInheritedPurposeName()` — hierarchy-and-loading.md step 6,
  CHANGELOG.
- `AIConversationPurposesService::forgetPurposeNamesWithInheritedPurposeName()` (test reset of the process memo) —
  CHANGELOG.
- `AISkill::getPurposeNamesJudgedForBinding()` (protected) — behaviour documented through
  `AISkill::isOfferedUnderPurposeName()` in purposes-seeded-plan-done-criteria.md.

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the 0.14.6 change: the `## Unreleased` entry and the touched references read
against `git diff v0.14.5..HEAD` (one commit) and the code they name (`AISkill::isOfferedUnderPurposeName()`,
`AIConversationPurposesService::getPurposeNameWithInheritedPurposeName()`, the callers `AISkills::filterByPurposeName()`,
`OfferedSkillCatalog` step `purposeBinding`, `AISkillOfferRestrictions`, `AISkillLoadRefusals`, the structural preloads
of `AgentSkillPreloadDecisionsService`; the purpose preload paths `AIConversationPurposeRunsService::buildPurposeKickoffCapabilities()`,
`AIConversationAgentService::driveConversation()` (start signal), the schedule fire path in
`AIConversationSchedulesService`, and `AgentEvalRunnerService::preloadEntitledPurposeSkills()`);
`ddd-knowledge-check check` run after the pass.

- Skills new or updated, their `description` triggers: no description changed; the skills-and-purposes description
  already routes skill bindings and purposes, the autonomy description schedules.
- References and READMEs updated: skill-file-format.md, hierarchy-and-loading.md,
  purposes-seeded-plan-done-criteria.md, schedules-and-unattended-runs.md, owner-reports.md; CHANGELOG completed.
- Stale knowledge removed:
  - "`Schedule.Run` preloads `Agent.TaskRunReports`" (purposes-seeded-plan-done-criteria.md, schedules reference,
    owner-reports.md): the purpose declares it, but the fire path calls `driveConversation()` without
    `startSignalText`, and purpose preloads ride only on the kickoff signal, so no fired run gets them — not only a
    schedule's own purpose (the commit's "known limit" named that case only). Reworded in all three places.
  - The delegation-children paragraph judged the exclusion on the root's purpose only; now also on the purpose the
    root inherits from.
  - No skill claimed that the binding compares the exact purpose name beyond the two table rows already updated.
- Trigger questions:
  - "My schedule purpose inherits from `Schedule.Run`; why can it (not) load `Agent.TaskRunReports`?" →
    skill-file-format.md rows; purposes-seeded-plan-done-criteria.md (`inheritsFrom`).
  - "Why is the purpose's preload missing in a scheduled run?" → schedules-and-unattended-runs.md (the purpose);
    hierarchy-and-loading.md (purpose preload row).
  - "Is a purpose preload checked against `onlyUnderPurposeNames`?" → hierarchy-and-loading.md (purpose preload row);
    purposes-seeded-plan-done-criteria.md (kickoff paragraph).
- Findings and fixes:
  - Purpose preload vs. binding: the live kickoff filters by flags and rights (`AIConversation::findPermittedSkillNames()`),
    the eval runner by the feature flags only; neither judges the purpose binding. Documented in hierarchy-and-loading.md
    and purposes-seeded-plan-done-criteria.md.
  - CHANGELOG: the fired-run preload limit added, so a host does not expect the 0.14.6 fix to preload the skill.
- Open points (code, not changed in this docs pass):
  - A fired schedule run never applies its purpose's `preloadSkillNames` (`Schedule.Run`'s `Agent.TaskRunReports`
    included): the purpose file and its comment promise a preload that the fire path does not deliver.
  - The eval runner's purpose preload skips the rights filter the live kickoff applies.
  - The docblock of `AISkills::filterByPurposeName()` still says the conversation's purpose name must be one of the
    bound names (no mention of `inheritsFrom`); the admin catalog grouping (`AISkillCatalog`) lists a skill only
    under the purposes it names, not under their children.
