# Knowledge check 0.15.4

Version: 0.15.4
Since: v0.15.3

## Changelog entries

Paths: `skills-and-purposes` = `.claude/skills/ddd-module-agents-skills-and-purposes-specialist/`.

- **Changed: `Agent.Widgets` decision criteria** are one line of at most 200 characters (same meaning: a widget the agent writes itself, unless a loaded skill shows one of its own). A test holds the criteria of every root skill the package ships to that limit (`RootSkillDecisionCriteriaLengthTest`). — the skill file `config/app/AI/Skills/Agent/Widgets.md` itself; skills-and-purposes references/writing-good-agent-skills.md (the 200-character rule for `decisionCriteria`, now with the root-skill limit and `RootSkillDecisionCriteriaLengthTest`) and skill-file-format.md (row `decisionCriteria`). No other knowledge quotes the old wording.

## New symbols

None: no public symbol is new since v0.15.3 (the new test class `RootSkillDecisionCriteriaLengthTest` is named in
writing-good-agent-skills.md).

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change: `git diff v0.15.3..HEAD` read against the skills-and-purposes
skill (writing-good-agent-skills.md, skill-file-format.md), the widgets skill and README.md.

- Skills new or updated, their `description` triggers: no description changed; the skills-and-purposes description
  already routes writing a skill file and its `decisionCriteria`.
- References and READMEs updated: writing-good-agent-skills.md (one sentence: root criteria shipped by the package are
  one line of at most 200 characters, held by `RootSkillDecisionCriteriaLengthTest`). The widgets skill and README.md
  need no change (neither quotes the `Agent.Widgets` criteria).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no knowledge quoted
  the old `Agent.Widgets` criteria; no renamed or removed symbol; no other package links here.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "A new root skill's decisionCriteria fail a package test; what is the limit and which test holds it?" ->
    ddd-module-agents-skills-and-purposes-specialist -> writing-good-agent-skills.md (`decisionCriteria`,
    `RootSkillDecisionCriteriaLengthTest`).
- Findings and fixes:
  - writing-good-agent-skills.md said "at most 200 characters" without "one line" or the test: added.
- Open points: none.
