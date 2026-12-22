# Skill hierarchy, offer and loading

**Reader:** host developer and package maintainer

Contents: the hierarchy · what is visible in which state · the offer of a turn · `load_skills` and its gates ·
`load_tool` and sub-skill tools · loads nobody asked the model for · delegation children · a skill called as a tool ·
the discovery modes · what belongs to other skills

## The hierarchy

A skill is a root (the default) or a sub-skill (`isSubSkill: true`). A root lists its direct sub-skills in
`subSkillNames`; a sub-skill may be listed by several roots. A sub-skill may instead name its root in its own file
(`subSkillOf: 'Agent.Web.Search'`, one name or a list): it is then a sub-skill, and `AISkillsService` adds it to the
`subSkillNames` of every named root while both are registered in `AI.skillPackages`
(`AISkillsService::getSubSkillNamesByRootName()`, memoized per binding). A host or a package adds a sub-skill to a
package root this way without copying the root's file. A root's own `subSkillNames` keep only skills registered in
the binding (`AISkillsService::findRegisteredSkillNames()`): a sub-skill whose packages are all unavailable
(`AISkill::withoutUnavailablePackages()`, e.g. a renderer feature missing) is dropped and no registered root names it,
so the loaded block, the decision catalog and a host's sub-skill tests agree with the registry. The rule is the same
at every depth: a loaded skill lists its own sub-skills. A root may list a general skill too; that skill stays in the catalog and gets no line in
the block.

- The catalog in the system prompt (`LoadSkillsTool::renderCatalogBlock()`, header `LoadSkillsTool::CATALOG_HEADER`)
  holds the TOP level only, one line per offered root: `- <name> — <description>`. The line speaks for the whole
  sub-tree and names no sub-skill and no tool. A skill the same prompt build renders in its loaded-skills block reads
  `- <name> — LOADED, its tools are in your tool list — <description>`, so the catalog stays the same as long as that
  set is the same (under append-only loading: the epoch's base set; a skill appended later is not marked, the appended
  item announces it as loaded and the header names that announcement).
- A LOADED skill lists its offered direct sub-skills in its own block, under `AISkill::SUB_SKILLS_HEADER`, each with
  its `description` (`AISkill::getSubSkillLines()`).
- Tools are visible of loaded skills only.

The cost of a call therefore grows with what is loaded, not with how many skills exist.

## What is visible in which state

| State | Catalog | Block of a loaded skill | `load_skills` enum | Its tools |
|---|---|---|---|---|
| root, not loaded | its line | — | yes | no |
| root, loaded | its line, unchanged | its block: tools line, sub-skill lines, body | no | yes |
| sub-skill, no listing root loaded | — | — | no | no |
| sub-skill, a listing root loaded | — | one line in the root's block | yes | no |
| sub-skill, loaded | — | its own block; the root's line of it stays | no | yes |

`AISkills::filterForLoadedRootSkills()` admits a sub-skill exactly when a loaded skill lists it.

## The offer of a turn

`AIConversation::buildOfferedSkillCatalog()` gathers the inputs (`AIConversation::buildAISkillOfferRestrictions()`:
the entitlement, the purpose, the delegation root's purpose, the initiator type, the purpose rail, the model's
vision) and `OfferedSkillCatalog::buildFor()` applies every offer policy in one place, so the `load_skills` enum, the
`delegate` enum, the structural preloads and the decision model's answer set read the same set. The steps, in order,
each recording what it dropped in `OfferedSkillCatalog::$rejectedSkillNamesByStep`:

1. the general catalog plus the sub-skills of the loaded skills;
2. `featureFlags` — the flag gate (only when the host answers flags);
3. `budgetPolicy` — `Agent.Budget` is dropped when the exact AI budget may not be reported;
4. `accountRights` — the rights gate (only when the host answers rights);
5. `billingAccess` — only when the host answers that the account has NO billing access;
6. `purposeBinding` — `onlyUnderPurposeNames` and `notUnderPurposeNames`, judged against the purpose's own name and the
   purpose it inherits from (`AIConversationPurposesService::getPurposeNameWithInheritedPurposeName()`), the exclusion
   also against the delegation root and its parent;
7. `initiatorBinding` — `onlyOnInitiatorTypes`;
8. `purposeRail` — the purpose's `allowedLoadSkillNames` plus its `preloadSkillNames`, when the rail is set.

Vision is not an offer filter: a vision skill stays offered on a blind model (its name is recorded in
`OfferedSkillCatalog::$visionLockedSkillNames`) and its load is refused. The model judged is the one the run runs on
(`AIConversation::findEffectiveModelHasVisionOfRun()`): the run's override (`AgentRun::$modelNameOverride`), else the
conversation's model, else the agent default; a model the catalog does not know, or none, counts as seeing. A list of
skill names is cut to what that model can use with `AIConversation::findVisionCapableSkillNamesOfRun()` (the offer and the rail check of a delegation); the structural preloads and the seed of a delegation child read `AIConversation::findVisionCapableSkillNames()`, without the run: the conversation's model, else the agent default. A blind agent default makes a conversation without its own model blind. `OfferedSkillCatalog::getRejectionStep()`
answers "why was X not offered?"; `AIConversation::buildReachableSkillCatalog()` answers what the conversation could
reach with every root loaded.

## `load_skills` and its gates

`LoadSkillsTool` (`load_skills`) takes `skill_names`, an enum of the offered names minus the loaded ones; the tool is
left out when nothing is left to load. The call goes through the load path's own gates
(`AISkillLoadRefusals::buildFor()`), because a model can still name a skill the enum did not hold:

| Gate, in order | Refused names land in | What the model is told |
|---|---|---|
| entitlement: flags, then rights | `flagLockedSkillNames`, `missingAccountRightNamesBySkillName` | not in the plan (offer the upgrade) / the account lacks the right (ask the administrator) |
| vision on a blind model | `visionLockedSkillNames` | needs a vision-capable model |
| purpose and initiator binding | `purposeBoundSkillNames`, `initiatorBoundSkillNames` | only inside its own purposed conversation / only in a call; plus the host's `purposeBoundSkillLoadAdvice` wording |
| the purpose rail | `railDroppedSkillNames` | not part of this conversation's skill set |
| sub-skill without a loaded or co-requested listing root | `unrootedSubSkillNames` | load the root first |

A sub-skill may be requested in the SAME call as its root. Billing and the budget policy restrict the offer only.
`AISkillLoadRefusals::renderCorrectiveSentences()` is appended to the result, so the model pivots instead of retrying;
`AgentSkillLoadOutcome` carries the result text and the admitted names. A call without a name is answered with the
loaded skills and their callable tools by name (`LoadSkillsTool::buildResultOfCallNamingNoSkill()`); without a loaded
skill or a callable tool with `RESULT_WITHOUT_SKILL_NAMES`. A call of a loaded skill is answered "Already loaded" with
the tools of the skill and of its loaded sub-skills, and the sub-skills not loaded yet with their tools
(`LoadSkillsSubSkillTools`). A call with a refused name is stamped `ToolCall::$loadSkillsCallRefusedASkill`; from the
third call of a turn that loaded nothing or was refused (any names) the answer lists what is loaded and what can still
be loaded; more than three in a row that loaded nothing, with no completed tool call or productive load between them,
end in a step without tools — a gate refusal followed by a different, valid load keeps its tools (context skill ›
tool-call-efficiency, section 3).

## `load_tool` and sub-skill tools

`LoadToolTool` (`load_tool`) promotes single tools of loaded skills from "available" (summary only) to "loaded" (full
schema). When it is offered (never under append-only loading, the package default) belongs to
`ddd-module-agents-context-specialist`. Only in the discovery modes `loadTool`, `loadToolByName` and `both` does it also offer the tools of offered,
not yet loaded sub-skills of the loaded roots (`OfferedSkillCatalog::buildLoadableSubSkillTools()`,
`LoadableSubSkillTools`), and loading such a tool loads its sub-skill first; under the default `hierarchy` it does not. A tool two sub-skills carry belongs to the first of them.

## Loads nobody asked the model for

Every non-model load passes the same offer (`OfferedSkillCatalog::buildAdmissionFor()`, reasons in
`AdmittedAISkills`: `unknown`, `alreadyLoaded`, `notOffered` or the dropping offer step, `subSkill`, `visionLocked`).
Sources, recorded on the loaded capability (`LoadedCapability::SOURCE_STRUCTURAL`, `SOURCE_PLAN_ITEM`,
`SOURCE_DECISION_MODEL`; a model load has `SOURCE_MODEL` or none):

| Source | Declared by | Note |
|---|---|---|
| purpose preload | the purpose's `preloadSkillNames` | on the kickoff signal only (a start without one, e.g. a fired schedule run, gets none), flag- and right-filtered (`AIConversation::findPermittedSkillNames()`), not judged by the purpose binding, pinned when `pinPreloadedSkills` is true; an eval run preloads on its anchor message, flag-filtered only |
| initiator binding | the skill's `onlyOnInitiatorTypes` | a call conversation gets its call skill from turn one |
| base skill | config `AI.baseSkills` (`config/app/AI/baseSkills.php`, replaced whole, package default `[]`) | every turn of every conversation, delegation children included (`preloadBaseSkills()`): on turn one in the first loaded set, later as one load when missing; pinned body AND tools, no catalog line, never a pick of the decision model; gates and the purpose rail hold, so a rail with `allowedLoadSkillNames` must name the base skills it wants |
| an earlier tool picture in the messages | the skill's `preloadedOnImagePlaceholder` (`Agent.Images`) | loaded with the base skills (`preloadBaseSkills()`) in a turn whose messages hold a picture placeholder; no catalog line, never a pick of the decision model |
| a widget in the owner's message | the skill's `preloadOnWidgetTypes` | for that turn; the fence `type` is the routing signal |
| the next plan item | a seed item's `skillNames` | preloaded when the item is the plan's next; may name sub-skills |
| the decision model | — | root first, then a sub-skill of a loaded root; the decision layer belongs to `ddd-module-agents-decisions-and-guards-specialist` |

Only a plan item and the decision model may preload a sub-skill; a base skill is always a root. The lint reports a
configured base skill that is unbound or a sub-skill, and a package of a base skill that another skill binds too.

Any root may name sub-skills of other roots in `baseSubSkillCandidateNames` (`Agent.Files`:
`Agent.Connections.Documents`, `Agent.Connections.Files`; the name stays from the base skills that introduced it). The
preload picks ONE root per turn, so without the key a named Google Sheet asked while `Agent.Files` is the pick would
need an extra `load_skills` step. Once the root is loaded, one candidate question
(`AgentSkillPreloadDecisionsService::buildSubSkillCandidateQuestion()`, override point) asks over the candidates whose
root is offered and not loaded, built with those roots assumed loaded (the candidates' own gates hold):

- after the roots pass picked the root and it has no sub-skills of its own (`decideSkillPreloadFollowUp()`, the next pass);
- at the turn start for a root loaded in an earlier turn, a base skill included, unless the root has a question of its own (`addBaseSkillSubSkillQuestions()`);
- after the chat model loaded the root itself and it has no sub-skills of its own (`preloadSubSkillsOfSkillsLoadedByTheChatModel()`).

A pick loads root and candidate (`AgentSkillPreloadDecisionQuestion::buildSkillNamesLoadedWithPick()`); a candidate
whose root is loaded already is left to that root's pass. The hierarchy does not change. A root with sub-skills of its
own answers over those first. The lint reports a bound candidate of any bound root that is no sub-skill. The preload decisions are made in
`AgentSkillPreloadDecisionsService`.

**Companions.** A root may name the skills it is a companion of (`companionOf`, any level, any package). Each pass picks
ONE skill, so an order in two domains got only the first: an order for a document with drawn pictures (illustrations, a
picture per card, a cover) loaded the document skill and never `Agent.ImageGeneration`, and every such run drew its
pictures as shapes. When the chain of a turn's preload ends (no deeper pass was decided), the deepest pick of the
chain (the picks before are assumed loaded) that has an offered companion that is not loaded gets ONE companion pass
(`decideCompanionSkillPreload()`, override point): a question shaped like a sub-skill pass under that pick, over its
companions, subject `companion:<pick>` (`AgentSkillPreloadDecisionsService::SKILL_PRELOAD_SUBJECT_COMPANION`); a pick
loads the companion beside it. Never after a companion pass; a pick without a registered companion reads no inputs
(`AISkillsService::getCompanionSkillNamesByHostName()`). `Agent.ImageGeneration` is the companion of
`Agent.Sandbox.Documents`, `Agent.Sandbox.Pptx` and `Agent.Sandbox.Pdf`. The question of every pass and the follow-up
request (a sub-skill pass, a companion pass) are separate override points of `AgentSkillPreloadDecisionsService`:
`buildSkillPreloadQuestionOverSkillNames()` builds a pass's question over a list of skill names,
`askAndApplySkillPreloadFollowUpQuestion()` asks a follow-up question and applies its pick.

**Beside a memory pick.** A roots pass that picks `Agent.Memory` also loads the best other offered root of the same
distribution when it reaches a low floor (`AI.decisionModel.skillPreloadSecondRootBesideMemoryMinimumProbability`,
`AI.decisionModel.skillPreloadSecondRootBesideMemory`,
`AgentSkillPreloadDecisionsService::findSecondRootSkillNameBesideMemoryPick()`): a decision the owner wants noted about
a record another skill manages is recorded with that skill's tool, which the chat model only calls when the skill is
loaded. Details: skill `ddd-module-agents-decisions-and-guards-specialist`, decision site `skillPreload`.

## Delegation children

A child conversation carries no purpose of its own. Its offer keeps the inclusion rule on its own (empty) purpose, so
it never loads a purpose-bound root by itself; it is seeded with the skills its delegation names. The EXCLUSION
(`notUnderPurposeNames`) is judged on the tree root's purpose and the purpose that one inherits from too. Delegation itself belongs to
`ddd-module-agents-autonomy-specialist`.

## A skill called as a tool

A model that calls a skill name as if it were a tool is told the skill's real tools
(`AISkill::getToolNamesForSkillName()`); a call to a tool whose skill is not loaded is told which skills provide it
(`AISkill::getSkillNamesProvidingToolName()`). Both read the static binding, so tool names must be unique across
packages (the lint checks it).

## The discovery modes

`SubSkillToolDiscovery::resolveMode()` reads the setting `AI.agentSkills.subSkillToolDiscovery`
(`config/app/AI/agentSkills.php`; `SubSkillToolDiscovery::SETTING`), any case and surrounding blanks accepted
(`SubSkillToolDiscovery::canonicalMode()`). Unset or unknown = `hierarchy`, the design above.
An evaluation run compares the modes with `--sub-skill-tool-discovery` (`SubSkillToolDiscovery::setModeOfThisProcess()`,
passed on to the run's child processes). The other values (`off`, `catalogIndex`,
`loadTool`, `loadToolByName`, `both`) are measurement arms that list sub-skills or their tools in the catalog or in
`load_tool`; their cost grows with the number of tools. Leave the default.

## What belongs to other skills

How a loaded skill travels on the wire (system content or appended entry), the prompt cache and when a skill or tool
is evicted: `ddd-module-agents-context-specialist`. The tool attributes that gate a tool: `ddd-module-agents-tools-specialist`.
