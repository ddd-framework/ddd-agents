# Knowledge check 0.16.1

Version: 0.16.1
Since: v0.16.0

## Changelog entries

- **Changed: `Agent.Widgets` decision criteria** are one line of at most 200 characters (same meaning: a widget the agent writes itself, unless a loaded skill shows one of its own). A test holds the criteria of every root skill the package ships to that limit (`RootSkillDecisionCriteriaLengthTest`). Also released as 0.15.4 on the 0.15 line. — config/app/AI/Skills/Agent/Widgets.md (the criteria themselves); `ddd-module-agents-skills-and-purposes-specialist` references/writing-good-agent-skills.md (shipped root criteria: one line, at most 200 characters, `RootSkillDecisionCriteriaLengthTest`); skill-file-format.md (`decisionCriteria` row) needs no change.

## New symbols

None: no public symbol is new since v0.16.0.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: none; `ddd-module-agents-skills-and-purposes-specialist`
  already triggers on "writing an agent skill" and "overriding or gating a package skill".
- References and READMEs updated: skills-and-purposes references/writing-good-agent-skills.md (one sentence: the
  200-character limit holds for shipped root skills, enforced by the test). README.md and AGENTS.md need no change.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no doc, test or web
  file quotes the old `Agent.Widgets` criteria (searched for its phrases outside CHANGELOG.md); decision-sites.md and
  skill-file-format.md state the same 200-character rule. No renamed or removed symbol.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "How long may the decisionCriteria of a skill my package ships be, and what fails when it is longer?" ->
    ddd-module-agents-skills-and-purposes-specialist -> references/writing-good-agent-skills.md
    (`RootSkillDecisionCriteriaLengthTest`), skill-file-format.md (`decisionCriteria` row).
- Findings and fixes: none; no documentation gap.
