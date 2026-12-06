# Knowledge check 0.22.1

Version: 0.22.1
Since: v0.22.0

## Changelog entries

- **Fixed: no `askOwner` before a tool that shows its own confirmation step.** — CHANGELOG.md (`## Unreleased`, the
  sentence a host with its own `Agentic.md` copies, quoted); config/app/AI/Prompts/AI/Agent/Agentic.md (rule 7);
  `AgentFilesMCPPackage::copyFiles()` description; `ddd-module-agents-tools-specialist`
  references/asking-the-owner-a-closed-question.md ("What askOwner is": not before such a tool, why, the host copy),
  references/agent-files-and-connected-drives.md (section "copyFiles": the consent step is the call's own)
- **Added: routing texts when tools are not offered.** — `ddd-module-agents-skills-and-purposes-specialist` SKILL.md
  (description: "whenToolsNotOffered"; task row "Write a skill file"), references/skill-file-format.md (key row
  `whenToolsNotOffered`; section "Routing texts when tools are not offered": entries `AISkillToolsNotOfferedVariants`
  of `AISkillToolsNotOfferedVariant`, none-offered condition, first entry wins, order narrowest first, replaceable keys,
  `AISkillsService::applyToolsNotOfferedVariant()` in `getAISkillByName()` before the requirement overlay, unbound
  package, lint `findShapeProblems()`, `AISkill::MAX_DECISION_CRITERIA_CHARS`); `ddd-module-agents-tools-specialist`
  references/agent-connections.md ("The skill prose follows": which connection skill replaces its routing texts under
  which ceiling level, the host copy); CHANGELOG.md (the levels per skill; the files a host with a ceiling and its own
  copy updates)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AISkillToolsNotOfferedVariant` | src/Domain/AI/Entities/Skills/AISkillToolsNotOfferedVariant.php | skill-file-format.md |
| `AISkillToolsNotOfferedVariants` | src/Domain/AI/Entities/Skills/AISkillToolsNotOfferedVariants.php | skill-file-format.md, CHANGELOG.md |

New PHP members (no further class): `AISkill::MAX_DECISION_CRITERIA_CHARS`,
`AISkillsService::applyToolsNotOfferedVariant()`, `AISkillToolsNotOfferedVariants::findShapeProblems()`,
`FRONTMATTER_KEY`, `KEY_TOOLS`, `REPLACEABLE_KEYS`, `findFirstApplyingVariant()`, `getAllToolNames()`; named in
skill-file-format.md or the changelog. New frontmatter key `whenToolsNotOffered`
(`AISkillsService` known keys). No config key, wire field, route or web export changed (`web/` untouched).

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: `ddd-module-agents-skills-and-purposes-specialist` names
  "whenToolsNotOffered" (1021 characters); `ddd-module-agents-tools-specialist` already routes `askOwner` and
  `copyFiles` (no description change).
- References and READMEs updated in this pass: CHANGELOG.md (the quoted `Agentic.md` sentence; the exact ceiling
  levels per connection skill; the files and the block a host copies); asking-the-owner-a-closed-question.md (not
  before a tool with its own confirmation step); agent-files-and-connected-drives.md (copyFiles: no askOwner before
  it); agent-connections.md (exact level names per skill, the host copy). README.md and web/README.md need no change
  (no wire, config or web change).
- Stale knowledge removed: skill-file-format.md no longer says the `decisionCriteria` of a connection skill stays
  ungated (replaced in the change itself); none further found.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The agent asks 'Shall I copy the files into the team space?' with a widget, the owner says yes, and nothing is
    copied." -> ddd-module-agents-tools-specialist -> references/asking-the-owner-a-closed-question.md (not before a
    tool with its own confirmation step; rule 7 of `Agentic.md`).
  - "We have our own `Agentic.md`; what do we take over from 0.22.1?" -> CHANGELOG.md (the quoted sentence) and
    ddd-module-agents-tools-specialist -> references/asking-the-owner-a-closed-question.md.
  - "Under a READ ceiling the catalog line of the Mail skill still says 'send with approval' — how do I change the
    one-liner?" -> ddd-module-agents-skills-and-purposes-specialist -> references/skill-file-format.md ("Routing texts
    when tools are not offered").
  - "Our lint reports 'decisionCriteria has 230 characters' in a whenToolsNotOffered entry." ->
    ddd-module-agents-skills-and-purposes-specialist -> references/skill-file-format.md (lint,
    `AISkill::MAX_DECISION_CRITERIA_CHARS`).
- Findings and fixes: the changelog did not quote the `Agentic.md` sentence a host copies (added) nor name the files
  and the block a host with its own copies takes over (added); it named the ceilings loosely ("Chat under READ" while
  the variant applies below SEND_WITH_APPROVAL, "Mail under DRAFT" while it applies up to DELETE_WITH_APPROVAL; made
  exact there and in agent-connections.md); no reference explained the `askOwner` exception (added in the askOwner
  and copyFiles references). The frontmatter variants were read under READ, DRAFT and WRITE_WITH_APPROVAL: none names
  a hidden action, the English is sound.

## Open points

Not doc fixes, for the maintainer:
- `config/app/AI/Skills/Agent/Files.md:11-17`: the variant names Agent.Connections.Documents for a structured read.
  When the Documents package is not bound at all (not only capped) the entry applies too and still points there; a
  second entry over the read tools would cover it, if a host runs without the package.
- `config/app/AI/Skills/Agent/Connections/Chat.md:14-15`: the READ variant keeps "A thread you were written in is
  answered automatically", as the body's `else` branch does; correct only if the inbound reply is not bound to the
  SEND level of the ceiling. Worth one test of the inbound reply under a READ ceiling.
- Verified: every tool named in a `whenToolsNotOffered` entry is an `#[MCPTool]` method of a bound connection package;
  each entry's tools are exactly those the matching level hides (`AgentConnectionPermission::levelNeededFor()`); every
  `decisionCriteria` replacement is one line within 200 characters (lint test).
