# Skill file format — every key the loader reads

**Reader:** host developer

Contents: where the file lives · the shape of the file · the frontmatter keys · persona placeholders · passages gated
on an offered tool · routing texts when tools are not offered · what the model sees once the skill is loaded · YAML traps · checking a file

## Where the file lives

One agent skill is one markdown file below `config/app/AI/Skills/` of a config root. Its dotted name is its path:
`Agent/Mandates.md` is the skill `Agent.Mandates`. There is no id besides the name. The name is `<Topic>.<Feature>`
(a functional subject, then what is done or read in it, three parts at most, no file beside a folder of the same name):
[catalog-binding-overrides-and-lint.md](catalog-binding-overrides-and-lint.md), section "Names". The name is the key of
`AISkillsService::getAISkillByName()`, which reads it as the config value `AI.Skills.<name>` from the FIRST config
root that holds the file (the application's roots before a module's). A file alone is not offered: the skill also
needs its entry in the binding `AI.skillPackages` (reference [catalog-binding-overrides-and-lint.md](catalog-binding-overrides-and-lint.md)).

The package ships three skill files, `Agent.Mandates`, `Agent.Tasks` and `Agent.TaskRunReports`; the reference kernel ships
`Demo.Notes`. Read `Demo.Notes` first: it is the smallest complete skill.

## The shape of the file

```markdown
---
decisionCriteria: "The owner asks to keep a note, or asks what the notes say."
shortDescription: "keeps the owner's notes and reads them back"
description: >-
  Keep a note for the owner with addDemoNote, read the notes back with getDemoNotes.
---
# The owner's notes

- When the owner asks you to note something, call `addDemoNote` with the owner's words.
```

`AISkillsService::splitFrontmatter()` splits a leading `---` … `---` YAML block from the body; a file without that
block is all body and has no description (the lint reports it). The body, trimmed, becomes `AISkill::$instruction`.

## The frontmatter keys

`AISkillsService::SKILL_FRONTMATTER_KEYS` lists exactly the keys the loader reads; the lint rejects any other key,
because a misspelt gate is silently no gate. Lists are read with `(array)` and cast to strings; the lint demands a
real list of strings (`AISkillFilesLintService::SKILL_FRONTMATTER_LIST_KEYS`).

| Key | Type | What it does | Read by |
|---|---|---|---|
| `description` | string, required | The routing signal of the chat model: the skill's catalog line `- <name> — <description>`, and for a sub-skill its line in the parent's block. Also the decision model's catalog entry (`AISkill::getDecisionCatalogEntry()`, capped at `AISkill::MAX_DECISION_CATALOG_ENTRY_CHARS`) | catalog, decision layer |
| `decisionCriteria` | string | The situations in which this skill is the one to load, as the decision model reads them in its PARENT's catalog entry: a root with sub-skills lists each offered sub-skill as `<name> (<criteria>)`. Not part of the skill's own entry, which is its `description` (the criteria stand in only for an empty `description`). Empty = the first sentence of `description`, cut to 200 characters (`AISkill::getDecisionCriteria()`). A change moves `AISkillsService::getDecisionCriteriaVersion()` (an edit of `description` alone does not) | decision layer |
| `shortDescription` | string | A one-line, customer-facing summary. The package only parses it; the host's product awareness renders it, and `AISkills::buildRestrictedCapabilitiesMarkdown()` names a right-locked skill by it | host |
| `salesTriggers` | string | The observable moments at which a locked capability is worth offering. Parsed only; a host's product awareness renders it | host |
| `turnMinimumSteps` | positive int | The step floor of every owner turn while the skill is loaded: a skill whose work runs long (build a document, render it, check it, hand it over) needs more than the plain turn's `MAX_STEPS` (12). The highest floor of the loaded skills counts, capped by `PLANNED_TURN_MAX_STEPS_CEILING` (60); a raised turn carries the planned turn's default cost cap; explicit `runSettings.maxStepsPerTurn` wins. Set it to the steps the skill's full flow needs, not higher | loop |
| `minReasoningEffort` | `low`, `medium` or `high` | The reasoning-effort floor of every model call while the skill is loaded (`AISkill::$minReasoningEffort`, read by `AISkill::readMinReasoningEffortOfFrontmatter()`; the values are `AISkill::MIN_REASONING_EFFORTS`): a skill whose work needs careful thought (judging several pictures, a plan of many steps) sends at least this effort. The highest floor of the skills loaded now counts (`AISkills::findHighestMinReasoningEffort()`); it raises the effort the other layers resolve (`AgentReasoningEffortLimits::raiseEffortToSendToSkillMinimum()`: the decided or pinned effort, a purpose's, else the catalog's) and never lowers it, is clamped to the model's ceiling, leaves a fixed effort of a measurement alone and also applies with the decision site `reasoningEffort` off. Sent only where the model and its wire API take an effort (the egress's check); elsewhere ignored. Read per model call, so the effort rises on the first call after the load and falls back after the skill is evicted; on the Messages wire (`output_config.effort`) each such change invalidates the cached messages once (tools and system stay cached), so put the floor on a skill loaded at the start of its work, not on one loaded and unloaded often. Trace `turn.reasoningEffort.skillMinimum`. Any other value: the lint reports it, the loader ignores it | effort (`AgentReasoningEffortDecisionsService::resolveMinReasoningEffortOfLoadedSkills()`) |
| `nonEvictable` | bool | Pins the loaded body: the eviction sweep never unloads it. Keep pins few and small; the mechanism belongs to the context skill | context |
| `preloadedOnImagePlaceholder` | bool | A placeholder skill (`AISkill::$isPreloadedOnImagePlaceholder`, root only): no catalog line, never a pick of the decision model; the platform loads it, with the base skills, in a turn whose messages hold the placeholder of an earlier tool picture (`ToolCallImageReference::PLACEHOLDER_MARKER`). The package's `Agent.Images` carries it | hierarchy-and-loading |
| `requiredFeatureFlags` | list | The agent space must have ALL of these flags | offer, load, awareness |
| `anyOfRequiredFeatureFlags` | list | On top of the required ones, AT LEAST ONE of these. The first entry is the one an upgrade offer names (`AISkill::getFeatureFlagNamesAnUpgradeUnlocks()`): list the cheapest first | offer, load, awareness |
| `requiredAccountRights` | list | The acting account must hold every right. An offer filter only: the same rights must also sit on the skill's packages as `MCPRequiresAccountRights` | offer, load |
| `requiresAccountBillingAccess` | bool | Offered only where the host answers that the account has billing access | offer |
| `requiresVisionCapabilities` | bool | `load_skills` refuses it on a model without `AIModel::$hasVisionCapabilities` | load, preload |
| `isSubSkill` | bool | Not in the general catalog; offered only while a root that lists it is loaded | offer, load |
| `subSkillNames` | list | The root's edges: the sub-skills its loaded block lists. Only names registered in the binding stay (`AISkillsService::findRegisteredSkillNames()`): a sub-skill left out of `AI.skillPackages`, or whose packages are all unavailable, is not listed. The lint checks that each name resolves to a file | offer, loaded block |
| `subSkillOf` | string or list | The sub-skill names its root itself (`subSkillOf: 'Agent.Web.Search'`): it is a sub-skill (no `isSubSkill` needed), and each named root lists it beside its own `subSkillNames` when both are registered in `AI.skillPackages` — no copy of the root's file. The lint reports a name of the skill itself, a root without a file and `isSubSkill: false` beside it | offer, loaded block |
| `baseSubSkillCandidateNames` | list | Read on every root (a base skill included): the sub-skills of other roots its candidate pass asks over once the root is loaded — after the roots pass picked it, at a later turn start, after the chat model loaded it (the preload picks one root per turn). No hierarchy edge: each candidate keeps its root as only parent, catalog and `load_skills` are unchanged; a pick is loaded together with its root. The lint reports the key on a sub-skill and an entry that is no file, a root or a base skill; with the binding it reports a bound candidate of any bound root that is no sub-skill | preload |
| `companionOf` | list | Only on a root: the skills (any level, of any package) whose pick by the preload asks whether the request ALSO needs this skill. One pass picks ONE skill, so an order in two domains got only the first (a document with drawn pictures: `Agent.ImageGeneration` names `Agent.Sandbox.Documents`, `Agent.Sandbox.Pptx`, `Agent.Sandbox.Pdf`). At the end of a turn's preload chain the deepest pick that has an offered companion that is not loaded gets one companion pass (`AgentSkillPreloadDecisionsService::decideCompanionSkillPreload()`); a pick loads the companion beside it. No hierarchy edge. A named skill that is not registered is ignored. Read into `AISkill::$companionOf` (`AISkill::readCompanionOfFrontmatter()`); the lint (`AISkillFilesLintService::findCompanionOfProblems()`) reports the key on a sub-skill, an empty list and the skill's own name | preload |
| `onlyUnderPurposeNames` | list | Offered, loadable and preloaded only inside a conversation of one of these purposes; a purpose that inherits from one of them (`inheritsFrom`) counts as it | offer, load, preload |
| `notUnderPurposeNames` | list | Never offered, loaded or preloaded under these purposes or a purpose that inherits from one of them, also not in a delegation child whose tree root has one | offer, load, preload |
| `onlyOnInitiatorTypes` | list | Offered only in a conversation of this initiator type, e.g. `PHONE_CALL`, and preloaded there from the first turn | offer, load, preload |
| `preloadOnWidgetTypes` | list | A customer message that carries a widget fence of one of these types loads the skill for that turn, no `load_skills` call needed | preload |
| `whenToolsNotOffered` | list of maps | Replacement `shortDescription` / `decisionCriteria` / `description` while none of the entry's `tools` is offered; first match wins. Section "Routing texts when tools are not offered" | catalog, decision layer, host |
| `providesWidgetTypes` | list | Metadata: the widget types this skill teaches; `findWidgets` loads the skill for such a widget. It offers nothing by itself (widgets skill) | widgets |

Every gate key is also settable without editing the file, through the overlay `AI.skillRequirements` (reference
`gating-by-entitlements-and-rights.md`). How the offer and load paths apply the binding keys is in reference
`hierarchy-and-loading.md`.

## Persona placeholders

`AISkillsService::substitutePersonaPlaceholders()` replaces `{%AGENT_NAME%}` and `{%PRODUCT_NAME%}` in the WHOLE raw
file before the frontmatter is parsed, from the config `AI.agentPersona` (`agentName`, `productName`; defaults
`AISkillsService::DEFAULT_AGENT_NAME` and `AISkillsService::DEFAULT_PRODUCT_NAME`). A skill of a module therefore
never names an agent or a product: `Agent.Mandates` writes `{%AGENT_NAME%}` in its description. Purpose files go
through the same step.

## Passages gated on an offered tool

A passage that names a tool the application may not offer (a connection write above the application's capability
ceiling, a tool of a package the host does not run) is wrapped in HTML-comment markers:

```markdown
- **Read structured:** `readGoogleDoc` …
<!-- ifToolOffered: editGoogleDoc, editSlides, updateSheetRange, appendSheetRows -->
- **Edit only with a yes, on your read:** `editGoogleDoc` / `editSlides` …
<!-- else -->
- Files in a connected drive are read, never changed or commented.
<!-- endif -->
```

- The condition holds when EVERY named tool (comma-separated) is offered by the application: a tool of a package
  bound to a registered skill, not hidden by `AI.agentConnections` `capabilityLevelCeilings`
  (`AISkillsService::findOfferedToolNamesAmong()`). Plan flags and account rights are NOT applied (they differ per
  conversation; the tools line has its own sentences for them).
- `<!-- else -->` is optional; blocks nest. An `else` that holds another `ifToolOffered` is an else-if (Mail: send,
  else drafts only, else read only).
- A marker alone on its line is removed with its line; a marker inside a line is removed alone, so a clause can be
  gated (`a row of a Sheet<!-- ifToolOffered: createGoogleDocument -->, or a new Sheet<!-- endif --> → …`).
- `AISkillsService::renderToolGatedPassages()` (`AISkillToolGatedPassages`) runs after the persona step in
  `AISkillsService::getAISkillByName()`, on the whole raw file. Every reader of the skill gets the decided text:
  `AISkill::$instruction`, `getInstructionBlock()`, the token counts, the catalog documents, and a host's lint that
  checks the effective text against its offered tools. A host lint reads `getAISkillByName()`, never the raw file.
- With every named tool offered the text is the file without markers and without alternatives: write the file so
  that this render is the text without a ceiling. Keep each alternative short, one sentence that says what is not
  done here (no tool name in it).
- The frontmatter's routing texts are replaced whole through `whenToolsNotOffered` (next section), not with markers
  inside a value.
- The lint (`AISkillFilesLintService::findSkillFileProblems()`, `AISkillToolGatedPassages::findMarkerProblems()`)
  reports an `else` / `endif` without its block, a second `else`, an unclosed block and a comment that starts like a
  marker but does not parse. A marker that does not fit stays text at run time. Names are not checked against the
  catalog (a package may be unavailable where the lint runs).
- Not for purpose files and not for tool descriptions (those use `[surface=…]` sections, `variants.md`).

## Routing texts when tools are not offered

The body gates passages; the frontmatter key `whenToolsNotOffered` replaces the routing texts, so a sub-skill line, the
catalog and the decision model do not promise steps the application hides:

```yaml
whenToolsNotOffered:
  - tools: [draftMail, sendMail]            # READ: neither offered
    decisionCriteria: "Read or search e-mail in a connected mailbox."
    shortDescription: 'mail of connected mailboxes: search, read threads'
  - tools: [sendMail]                       # DRAFT: drafts, no send
    decisionCriteria: "Read, search or draft e-mail in a connected mailbox."
    shortDescription: 'mail of connected mailboxes: search, read threads, save drafts'
```

- A list of entries (`AISkillToolsNotOfferedVariants` of `AISkillToolsNotOfferedVariant`). An entry applies while NONE of its `tools` is offered
  (`AISkillsService::findOfferedToolNamesAmong()`: bound packages, the application-wide `capabilityLevelCeilings`;
  flags and rights not). The FIRST applying entry wins; without one the file's values stay. Order the entries from the
  narrowest offer to the widest.
- "None offered", not "any not offered": an entry says what the skill still does, which holds only when every tool its
  texts leave out is absent. The ceiling hides tools by level, so the tools of one level fall together (Documents: all
  its writes at READ; Mail: send at DRAFT, draft and send at READ; Contacts: merge and delete at WRITE). One entry per
  level a host may set.
- Replaceable: `shortDescription`, `decisionCriteria`, `description`. A key the entry does not carry keeps the file's.
  `AISkillsService::applyToolsNotOfferedVariant()` runs in `getAISkillByName()` before the requirement overlay, so
  every reader of the skill (catalog, sub-skill lines, `getDecisionCriteria()`, `getDecisionCriteriaVersion()`, a
  host's lint of the effective skill) reads the replaced values. Persona placeholders work inside the values.
- Without a ceiling (every named tool offered) nothing is replaced. An unbound package offers nothing: its skill's
  entry applies, as its body's `else` branches do.
- Lint (`AISkillToolsNotOfferedVariants::findShapeProblems()`): a list of maps; `tools` a non-empty list of names;
  only the replaceable keys; at least one replaced; each a non-empty string; `shortDescription` and `decisionCriteria`
  one line; `decisionCriteria` at most `AISkill::MAX_DECISION_CRITERIA_CHARS` (200) characters. Tool names are not
  checked against the catalog.

## What the model sees once the skill is loaded

`AISkill::getInstructionBlock()` renders:

```
## Agent.Mandates
Tools from this skill (already available): grantMandate, listMandates, revokeMandate
<one sentence per entitlement exclusion, if any>
<the SUB_SKILLS_HEADER line and one line per offered sub-skill, if the skill lists sub-skills>
<the body: the core, plus the conditional sections that match the conversation's variants>
```

- The tools line names the tools the plan includes and the user may call. A tool gated tighter than the skill that
  the space lacks is dropped from the line and one sentence says that other tools the body mentions are not in the
  plan; a tool the user lacks the right for gets its own sentence (ask the administrator, never an upgrade).
- The sub-skill lines carry each sub-skill's `description`; they do not change when a sub-skill is loaded.
- A body with marked headings renders by variant (reference [variants.md](variants.md)); a body without them renders whole.
- How and where the block travels on the wire, and when it is evicted, belongs to the context skill
  (`ddd-module-agents-context-specialist`). The skill's resident cost the eviction weighs is
  `AISkill::getResidentBodyTokens()`, the block's characters divided by four.

## YAML traps

The first trap is the blast radius: a bound skill whose frontmatter does not parse breaks the offer of EVERY turn of
every conversation. `AISkillsService::getCatalog()` parses every file bound in `AI.skillPackages` for each turn's offer,
and the YAML parse error is not caught (`AISkillsService::$throwErrors` does not change that). An unbound file breaks
only the load or preload that names it. Before every deploy, run `AISkillFilesLintService::findSkillFileProblems()`,
`findPurposeFileProblems()` and `findBindingProblems()` in the host's test suite (the test is in
[catalog-binding-overrides-and-lint.md](catalog-binding-overrides-and-lint.md)); the package ships the service, no
console command.

Each of these is silent until the lint runs or a turn fails:

| Written | What happens | Write instead |
|---|---|---|
| `description: "say "yes" first"` | the frontmatter does not parse; every turn fails while the skill is bound | single quotes, a folded block (`>-`), or `\"` |
| `description: Load it when: the owner asks` | a colon followed by a space in a plain value does not parse | quote the value or use `>-` |
| `description: notes #2 and more` | everything after ` #` is a YAML comment; the description is cut | quote the value |
| `requiredFeatureFlags: X` | loads as `['X']`, but the lint reports "not a list of strings" | `requiredFeatureFlags: [X]` |
| `nonEvictable: "false"` | a non-empty string casts to true: the skill is pinned | `nonEvictable: false` |
| `requiredFeatureFlag: [X]` (typo) | ignored, the skill is ungated | the exact key; the lint names unknown keys |
| an agent name with a quote character in `AI.agentPersona` | the placeholder is substituted before parsing and can break a double-quoted value | keep `{%AGENT_NAME%}` out of double-quoted values, or use `>-` |

Two files whose names differ only in case are one name for the config reader; which one loads depends on the
directory order. `AISkillSourcesService::findCollidingNames()` finds them; the lint reports them.

## Checking a file

`AISkillFilesLintService::findSkillFileProblems()` over the skill folders returns one line per problem (file and
cause); an empty list is clean. Run it in the host's test suite over every registered root (reference
`catalog-binding-overrides-and-lint.md` has the test). The lint does not check that a gate's flag or right exists in
the host, that a sub-skill graph has no cycle, or that the description covers the intents of the skill's tools.
