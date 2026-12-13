# Knowledge check 2.15.1

Version: 2.15.1
Since: v2.15.0

## Changelog entries

- **fix: the advisor is judged by the model the turn runs on.** A run on a named model (a per-turn pick, `app:agent:chat --model`, the eval suite's `--models`) was judged by the conversation's stored model or the agent default, so the advisor's own model (or a stronger one) was offered Agent.Advisor and consulted itself, at about double the cost and time. The run carries its model (`AgentRun::$modelNameOverride`); the offer (`AgentAdvisorConsultationsService::isAdvisorOfferedToConversationOnModel()`) and the tier facts in `delegate`'s description read it. — `ddd-module-agents-autonomy-specialist` › `references/delegation-and-sub-agents.md` › "The advisor" ("Who is offered it": the run's override, else the conversation's model, else the agent default; this pass: the tier facts read the run's model through `AIConversation::putDelegationModelTiersOfRunIntoOfferedToolsInputs()`, in "What the model reads")
- **fix: whether the model can see is judged by the model the turn runs on.** `AIConversation::findEffectiveModelHasVision()` read only the conversation's stored model and treated a conversation without one as seeing; it now follows the advisor's order: the run's model (`AIConversation::findEffectiveModelHasVisionOfRun()`, `AgentRun::$modelNameOverride`), else the conversation's, else the agent default. The skill offer and the rail check of a delegation read the run's model (`AIConversation::findVisionCapableSkillNamesOfRun()`); an unknown or unresolvable model still counts as seeing. — `ddd-module-agents-skills-and-purposes-specialist` › `references/hierarchy-and-loading.md` (vision paragraph; this pass: which paths still read without the run, and that a blind agent default makes a conversation without its own model blind); CHANGELOG › Host / operator
- **fix: `consultAdvisor` refuses the strongest model.** A call made by the advisor's model or a stronger one (the model stamped on the calling row) is refused first with `AgentAdvisorConsultationsService::STRONGEST_MODEL_REFUSAL` (`AgentAdvisorConsultationsService::refuseConsultationOutsideLimitsOfCallingModel()`): nothing is called and it does not count against the turn's cap. — `ddd-module-agents-autonomy-specialist` › `references/delegation-and-sub-agents.md` › "The advisor" ("The call checks the caller"; this pass: the stamp is `AIConversationMessage::$aiModelName` of the tool-call row, a direct call falls back to the conversation's model, and the refusal comes after the advisor-model check, not before everything)
- **fix(web): the goals chip keeps the chosen goals through a start.** `useStartOptimisationGoals` no longer clears the choice when the start reads it: `chosenGoals` stays shown while the start runs and resets when the start's conversation id arrives; a failed start gives the choice back (`AgentChatStartOptimisationGoalsSource.reportStartFailed`, called by the chat), so the next send does not run on the default unseen. — web/README.md › "Goals before the conversation exists"; `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (this pass: the web list had "reset when the shown conversation changes" only; now keeps-through-start, `reportStartFailed`, `resetGoals()` on null → null)
- **fix(web): a started conversation shows its goals at once.** `useConversationOptimisationGoals` is seeded from the start's answer instead of showing nothing until `GET …/optimisationGoals` answers: the chat store keeps the answer's goals (`AgentsChatState.startedOptimisationGoals`, `AgentsChatStartedOptimisationGoals`) for a hook inside its provider, and the option `initialGoals` takes them for a chip outside it; `onNewConversation` now also hands over the start's answer (`onNewConversation(conversationId, started)`). A "new conversation" from an empty chat (the id stays null) resets nothing by itself: the host calls `resetGoals()` there. — web/README.md › "Goals before the conversation exists" (this pass: the example keys `initialGoals` by conversation id); `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (this pass: new bullet on seeding, `AgentsChatState.startedOptimisationGoals`, `initialGoals`, `onNewConversation(conversationId, started)`); CHANGELOG › Host / operator
- **docs: `calledTools` of an eval row.** An item of a picture set appears as `delegate` (`itemOf: generateImageSet`) plus `generateImages`; they are not single pictures. — `ddd-module-agents-observability-specialist` › `references/evaluation-fixtures.md` (the `calledTools` paragraph beside `runCosts`)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversation::findEffectiveModelHasVisionOfRun()` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/hierarchy-and-loading.md |
| `AIConversation::findVisionCapableSkillNamesOfRun()` | src/Domain/AI/Entities/Conversations/AIConversation.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/hierarchy-and-loading.md |
| `AgentAdvisorConsultationsService::STRONGEST_MODEL_REFUSAL` | src/Domain/AI/Services/Conversations/Agent/AgentAdvisorConsultationsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentAdvisorConsultationsService::isAdvisorOfferedToConversationOnModel()` | src/Domain/AI/Services/Conversations/Agent/AgentAdvisorConsultationsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentAdvisorConsultationsService::refuseConsultationOutsideLimitsOfCallingModel()` | src/Domain/AI/Services/Conversations/Agent/AgentAdvisorConsultationsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentRun::$modelNameOverride` | src/Domain/AI/Entities/Conversations/Agent/AgentRun.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentsChatStartedOptimisationGoals` | web/public-api.json | web/README.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.15.0..HEAD` (4c1b210e, a2be8648, 2da31864),
`## Unreleased`, the skills, their references, README.md and web/README.md, against the code of `AIConversation`
(offer restrictions, vision, tier facts), `AgentRun`, `AIConversationAgentService::runConversationLoop()`,
`AgentAdvisorConsultationsService`, `AgentAdvisorMCPPackage`, `AIConversationDelegationSpawnService`,
`AgentSkillPreloadDecisionsService`, `AIConversationDelegationChildSeedService`, and in web/ `AgentChat`,
`AgentChatController`, `use-start-optimisation-goals.tsx`, `use-conversation-optimisation-goals.tsx` and the chat store.

- **Version:** 2.15.1, a patch: fixes, one new public property, new public methods beside the old ones, one constant,
  one web type export and docs.
- **No breaking change** (CHANGELOG › Host / operator): no public or protected signature removed or changed. The old
  methods delegate to the new `…OfRun()` / `…OnModel()` / `…OfCallingModel()` variants and the package's callers use
  the new ones, so a subclass override of an old method is bypassed on those paths (named in the changelog). Web:
  `onNewConversation`'s second argument and `reportStartFailed` are optional; `AgentsChatState` gained a required
  field (only a host that builds a whole state by hand is touched).
- **Behaviour change named for hosts:** the vision check falls back to the agent default; a blind default makes a
  conversation without its own model blind.
- **Code against docs (checked):** the run's override is assigned at every loop start (null when absent), so no stale
  override carries over to a later run; the calling model of `consultAdvisor` is the `aiModelName` stamped on the
  tool-call row of that step (the config model name of the response, `ModelResponse::$modelName`), so a later turn's
  call carries its own stamp; a stamp the tier catalog does not know is offered (never wrongly refused); without a
  stamp the conversation's model decides, not the run's override. `ddd-knowledge-check`: 7 new symbols, 7 named.
- **Standards:** no own token, secret or setting format in the diff.
- Skills new or updated, their `description` triggers: no description changed; the entries route through the
  autonomy skill ("advisor consultAdvisor", "optimisation goals"), the skills-and-purposes skill ("vision") and the
  observability skill ("eval fixtures"). No new skill.
- References and READMEs updated: before this pass delegation-and-sub-agents.md, hierarchy-and-loading.md,
  evaluation-fixtures.md and web/README.md. Fixed in this pass:
  - delegation-and-sub-agents.md: the tier facts named `AIConversation::putDelegationModelTiersIntoOfferedToolsInputs()`,
    which the loop no longer calls (now the run variant and its order); "refused before anything else" was wrong (the
    missing advisor model comes first); the stamp and the direct-call fallback named;
  - hierarchy-and-loading.md: the structural preloads and the child seed still read
    `AIConversation::findVisionCapableSkillNames()` without the run; said so, with the blind-default consequence;
  - optimisation-goals.md: the web bullet said only "reset when the shown conversation changes"; now the 2.15.1
    behaviour and the seeding;
  - web/README.md: the example passed `initialGoals` unkeyed, which shows a started conversation's goals (and its
    `mayChange`) on a switch to another conversation until the read answers; keyed by conversation id now;
  - CHANGELOG.md: Host / operator part added.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no doc still says the
  advisor offer, the tier facts or the vision check read the conversation's stored model only (searched skills,
  references, README.md, web/README.md and the agent skill `Agent/Advisor.md`); no symbol renamed or removed; no other
  package links these symbols.

## Trigger questions

| Question | Skill picked |
|---|---|
| "An eval run on the strong model keeps calling consultAdvisor; why is the advisor offered to the advisor's own model?" | `ddd-module-agents-autonomy-specialist` ("advisor consultAdvisor" → delegation-and-sub-agents.md › The advisor: the run's model, `AgentRun::$modelNameOverride`) |
| "What does the agent get when it calls consultAdvisor while already on the strongest model, and does it count?" | `ddd-module-agents-autonomy-specialist` (`STRONGEST_MODEL_REFUSAL`, not counted) |
| "Since the update our new conversations cannot load the vision skills; the conversation has no model set" | `ddd-module-agents-skills-and-purposes-specialist` ("vision" → hierarchy-and-loading.md: the agent default is blind) |
| "Our goals chip forgets the picked goals when the first message is sent / shows nothing after the start" | `ddd-module-agents-autonomy-specialist` ("optimisation goals" → optimisation-goals.md web list → web/README.md: `initialGoals` from `onNewConversation`, `reportStartFailed`, `resetGoals()`) |
| "The eval report lists 24 generateImages calls for a set of 12 pictures; did it draw twice?" | `ddd-module-agents-observability-specialist` ("eval fixtures" → evaluation-fixtures.md: `calledTools` of a picture set) |
