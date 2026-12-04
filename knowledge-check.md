# Knowledge check 0.15.3

Version: 0.15.3
Since: v0.15.2

## Changelog entries

Paths: `skills-and-purposes` = `.claude/skills/ddd-module-agents-skills-and-purposes-specialist/`.

- **Fixed: a root skill named a sub-skill that is not registered.** A root's own `subSkillNames` now keep only skills registered in the binding (`AISkillsService::findRegisteredSkillNames()`). A sub-skill whose packages are all unavailable — dropped by `AISkill::withoutUnavailablePackages()`, e.g. `Agent.Web.Downloads` while the browser renderer is unreachable or lacks the feature it needs — is no longer listed by its root, so the loaded block, the decision catalog and a host's sub-skill tests agree with the registry. — skills-and-purposes references/hierarchy-and-loading.md ("The hierarchy": `findRegisteredSkillNames()`, `withoutUnavailablePackages()`, block, catalog and tests agree), references/skill-file-format.md (row `subSkillNames`: only registered names stay), references/catalog-binding-overrides-and-lint.md (`AI.skillPackages` row: an unavailable package's skill also leaves its roots' `subSkillNames`).
- **Changed: `Agent.Files` decision criteria** are one line of at most 200 characters (same meaning: a sum over the files of a connected drive goes to `readDocuments`, not the sandbox). — the skill file `config/app/AI/Skills/Agent/Files.md` itself; the 200-character rule for `decisionCriteria` is taught in skills-and-purposes references/writing-good-agent-skills.md and skill-file-format.md (row `decisionCriteria`). No other knowledge quotes the old wording.

## New symbols

None: no public symbol is new since v0.15.2 (the new public method `AISkillsService::findRegisteredSkillNames()` is
named in hierarchy-and-loading.md and skill-file-format.md).

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change: `git diff v0.15.2..HEAD` read against the skills-and-purposes
skill (SKILL.md, hierarchy-and-loading.md, skill-file-format.md, catalog-binding-overrides-and-lint.md,
writing-good-agent-skills.md), the other skills of this repository and README.md.

- Skills new or updated, their `description` triggers: no description changed; the skills-and-purposes description
  already routes "sub-skills and the hierarchy" and "a skill never offered or never loaded".
- References and READMEs updated: hierarchy-and-loading.md (paragraph reflowed, the agreement of block, catalog and
  tests added), skill-file-format.md (row `subSkillNames`), catalog-binding-overrides-and-lint.md (`AI.skillPackages`
  row). README.md needs no change (it does not describe `subSkillNames`).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the row
  `subSkillNames` read as if every listed name were kept; now says only registered names stay. No statement elsewhere
  said a root still names a dropped sub-skill. No renamed or removed symbol; no other package links here.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The browser renderer is down and Agent.Web still lists Agent.Web.Downloads in its loaded block; why, and what
    decides it?" -> ddd-module-agents-skills-and-purposes-specialist -> hierarchy-and-loading.md ("The hierarchy",
    `findRegisteredSkillNames()`).
  - "How long may a skill's decisionCriteria be?" -> ddd-module-agents-skills-and-purposes-specialist ->
    writing-good-agent-skills.md / skill-file-format.md (row `decisionCriteria`).
- Findings and fixes:
  - skill-file-format.md row `subSkillNames` did not say unregistered names are dropped: added.
  - catalog-binding-overrides-and-lint.md said a skill of an unavailable package disappears, without the roots'
    `subSkillNames`: added.
  - hierarchy-and-loading.md had an over-long line from the change: reflowed.
- Open points: none.
