# Knowledge check 2.14.0

Version: 2.14.0
Since: v2.13.0

## Changelog entries

- **fix: a document with drawn pictures preloads Agent.ImageGeneration beside the document skill.** Each preload pass picks one skill, so an order for illustrations, a picture per card or a cover got the document skill only, and every such run drew its pictures in SVG and failed (every run that had the picture skill made pictures). A root names the skills it is a companion of (frontmatter `companionOf`, `AISkill::$companionOf`); at the end of a turn's preload chain the deepest pick with an offered companion that is not loaded gets one companion pass (`AgentSkillPreloadDecisionsService::decideCompanionSkillPreload()`, subject `companion:<pick>`), and a pick loads it beside. Agent.ImageGeneration is the companion of `Agent.Sandbox.Documents`, `Agent.Sandbox.Pptx` and `Agent.Sandbox.Pdf`. The question builder and the follow-up request are separate override points now (`buildSkillPreloadQuestionOverSkillNames()`, `askAndApplySkillPreloadFollowUpQuestion()`). — `ddd-module-agents-skills-and-purposes-specialist` › `references/hierarchy-and-loading.md` › "Companions" (this pass: the two override points), `references/skill-file-format.md` (`companionOf` row); the skill text `config/app/AI/Skills/Agent/ImageGeneration.md` (`companionOf`)
- **fix: `app:agent:eval-suite` checks `expect.performance.lowerThanCase`.** Each case runs in a child process of its own, so the comparison between two cases never ran in the suite. The suite now applies the comparisons once all rows of a run (one model in one flavor) are in, on the means over the repetitions of `--repeat` (`AgentEvalPerformanceComparison::applyComparisonsOfFixturesToRows()`), prints one line per figure under "comparisons between cases" (`AgentEvalSuiteRecordRun::$performanceComparisonLines`, `performanceComparisons` in `_suite.json`) and fails the case, and with it the suite, when a figure is not lower. — `ddd-module-agents-observability-specialist` › `references/evaluation-fixtures.md` (the `performance` row, `lowerThanCase`); `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (the eval pair)
- **fix: the advisor is offered only to a model below it.** On the advisor's own model (or a tier at or above the advisor's) Agent.Advisor is left out of the offer (offer step `modelWithheld`, `AISkillOfferRestrictions::$modelWithheldSkillNames`, `AgentAdvisorConsultationsService::isAdvisorOfferedToModel()`), `FINAL_CHECK_FACT` is not shown and a direct `consultAdvisor` call is refused: a run on the advisor's model asked itself two or three times per run, about a minute each. — `ddd-module-agents-autonomy-specialist` › `references/delegation-and-sub-agents.md` › "The advisor" ("Who is offered it")
- **fix: `consultAdvisor` reads fresh check renders of the workspace.** A path such as `work/<conversation>/chk-1.png` (written by a shell step, not saved to the drive yet) is read in the live workspace through the new port `AgentWorkspacePictureReader` (`AgentWorkspacePicturesService`; mgamadeus/ddd-agent-sandbox ships the reader): first for `work/…`, `/workspace/…`, `drive/work/…`, else when the drive does not hold the path. It answered "not found" for files `showFiles` listed a step later. — `ddd-module-agents-autonomy-specialist` › `references/delegation-and-sub-agents.md` › "The advisor" ("Workspace pictures"); the skill text `config/app/AI/Skills/Agent/Advisor.md`
- **fix: only answered consultations count against the 3 per turn** (`AgentAdvisorConsultationsService::ANSWERED_CONSULTATION_MARK`); a refused or failed call ("Nothing was asked", unreadable pictures) no longer uses one up. — `ddd-module-agents-autonomy-specialist` › `references/delegation-and-sub-agents.md` › "The advisor" (Limits); the skill text `config/app/AI/Skills/Agent/Advisor.md`
- **fix: the repeat guard no longer refuses a look at a rewritten check picture.** A read counts its identical calls only since the last change between them (`AIConversationToolCallHistory::countCallsWithSignatureSinceLastChange()`): a shell step, a file write or a generation between two identical looks starts the count again, so render → look → fix → render → look on fixed names is never refused (a run was refused at the third look and delivered unchecked). Identical looks with nothing between them are refused as before. — `ddd-module-agents-loop-specialist` › `references/stall-and-final-text.md` (the repeat guard list)
- **fix: fewer steps around a picture set.** A set in a folder the model named ends with `DelegationRunEndNotification::NAMED_FOLDER_PATHS_LINE` (the pictures are at the paths its start named, no copy) instead of the `copyFiles` line that contradicted the start text and cost a copy and a read step; `AgentImageGenerationMCPPackage::IMAGE_SET_WAVE_DIRECTION` asks to write the build script in the same step and never to run the build or poll before the set ended. — `ddd-module-agents-autonomy-specialist` › `references/delegation-and-sub-agents.md` (the set summary, `NAMED_FOLDER_PATHS_LINE`); `ddd-module-agents-tools-specialist` › `references/image-generation.md` (this pass: the wave direction and the named-folder end line)
- **fix: pictures the order asks for are generated pictures.** Agent.ImageGeneration's decision criteria name a document, cards or slides with pictures or illustrations (`generateImageSet`); `GOALS_RULE` and `FINAL_CHECK_FACT` say that drawn shapes are no pictures and a document without the generated pictures it was asked for is not done (a run on the FAST tier drew shapes with reportlab and reported done). — `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` › the final check list (this pass: generated pictures, `GOALS_RULE`, `FINAL_CHECK_FACT`); the skill texts `Agent/ImageGeneration.md` (decision criteria), `Agent/Advisor.md`
- **fix(web): the DriveFiles card marks shown files that were removed.** Files the store no longer answers are counted under the cards ("1 file shown here was removed, or you may not open it.", test id `drive-files-widget-removed`), and a failed open or download reads the card again, so a deleted file no longer dangles as a live row. — web/README.md › "Drive file cards (`DriveFiles`)" (this pass); the widget doc `DriveFilesConversationWidget.md`
- **fix: the pictures of a set count in the run's cost.** A tool run (an item of a picture set, a background tool call) has no model call, and the cost its call booked was kept on an in-memory call only: the ledger had it, the run's `toolCostUsd` / `totalCostUsd`, the sub-agent run's cost and the turn cost cap did not (runs with 8 and 9 pictures reported 0). The executed call is now written as a completed tool-call row of the child before its verdict, with its `executionCosts` (both tries of a retried call), so each picture counts once everywhere the child's cost is read. The child shows one tool-call row more; its verdict is unchanged. — `ddd-module-agents-observability-specialist` › `references/metrics-and-cost.md` (the tool-run paragraph)
- **feat: goals at conversation start.** The start route takes `optimisationGoals` (`AIConversationStartWithMessagePostRequestDto::$optimisationGoals`): the new conversation is created with them, so its first answer already runs under them. A start never fails because of goals: for an account without the right `setOptimisationGoals` (the access hook throws) they are ignored, the conversation runs on the host's default and nothing of them is stored; a value that is no goal is dropped. The response names the goals that apply (`AIConversationStartWithMessagePostResponseDto::$optimisationGoals`). The goals route itself keeps its 403. The access hook `throwForbiddenUnlessOptimisationGoalsChangeAllowed()` moved into `AgentConversationControllerHooksTrait` (same signature; an application's override keeps working), so the start and the goals route share it. — `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (the start-route row, the access hook); README.md › "Optimisation goals at a conversation's start"
- **feat(web): goals control primitives that fit a host.** `useConversationOptimisationGoals`: `changeGoals` shows the chosen goals at once, serialises changes in a row, rolls back and rejects on failure. `AgentOptimisationGoalsPicker`: `buttonProps` and `isSheetRow` (`data-agents-sheet-row`, AgentSheet's arrow keys). `useIsAgentComposerRowNarrow` and `AGENT_OPTIMISATION_GOALS_CHIP_COMPACT_BELOW_ROW_WIDTH` (640) for a goals chip beside the model chip. The start sends `optimisationGoals` (`startConversation` request; `AgentChat`'s `startOptimisationGoalsSource`). The README shows a host client of its own with `mapWireConversationOptimisationGoals`. Translator hints for the goal texts and the DriveFiles removed line (`src/provider/i18n-hints.json`, manifest field `hint`). — `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (the web list); web/README.md › "Goals with a client of your own", translator hints (`hint`)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AGENT_OPTIMISATION_GOALS_CHIP_COMPACT_BELOW_ROW_WIDTH` | web/public-api.json | .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md |
| `AIConversationStartWithMessagePostRequestDto::$optimisationGoals` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationStartWithMessagePostRequestDto.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md |
| `AIConversationStartWithMessagePostResponseDto::$optimisationGoals` | src/Presentation/Api/Agents/Conversations/Dtos/AIConversationStartWithMessagePostResponseDto.php | left out: *ResponseDto |
| `AIConversationToolCallHistory::countCallsWithSignatureSinceLastChange()` | src/Domain/AI/Entities/Conversations/Messages/AIConversationToolCallHistory.php | .claude/skills/ddd-module-agents-loop-specialist/references/stall-and-final-text.md |
| `AISkill::$companionOf` | src/Domain/AI/Entities/Skills/AISkill.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/skill-file-format.md |
| `AISkill::readCompanionOfFrontmatter()` | src/Domain/AI/Entities/Skills/AISkill.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/skill-file-format.md |
| `AISkillFilesLintService::findCompanionOfProblems()` | src/Domain/AI/Services/Skills/AISkillFilesLintService.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/skill-file-format.md |
| `AISkillOfferRestrictions::$modelWithheldSkillNames` | src/Domain/AI/Entities/Skills/AISkillOfferRestrictions.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AISkillsService::getCompanionSkillNamesByHostName()` | src/Domain/AI/Services/Skills/AISkillsService.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/hierarchy-and-loading.md |
| `AgentAdvisorConsultationsService::ANSWERED_CONSULTATION_MARK` | src/Domain/AI/Services/Conversations/Agent/AgentAdvisorConsultationsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentAdvisorConsultationsService::isAdvisorOfferedToConversation()` | src/Domain/AI/Services/Conversations/Agent/AgentAdvisorConsultationsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentAdvisorConsultationsService::isAdvisorOfferedToModel()` | src/Domain/AI/Services/Conversations/Agent/AgentAdvisorConsultationsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentChatStartOptimisationGoalsSource` | web/public-api.json | web/README.md |
| `AgentEvalPerformanceComparison::applyComparisonsOfFixturesToRows()` | src/Domain/AI/Entities/Evals/AgentEvalPerformanceComparison.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalPerformanceComparison::countMeasuredRowsOfCase()` | src/Domain/AI/Entities/Evals/AgentEvalPerformanceComparison.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalPerformanceComparison::describeRows()` | src/Domain/AI/Entities/Evals/AgentEvalPerformanceComparison.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalPerformanceComparison::hasRowsOfCase()` | src/Domain/AI/Entities/Evals/AgentEvalPerformanceComparison.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalSuiteRecordRun::$performanceComparisonLines` | src/Domain/AI/Entities/Evals/AgentEvalSuiteRecordRun.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentOptimisationGoalsService::applyGoalsToRunSettings()` | src/Domain/AI/Services/Conversations/Agent/AgentOptimisationGoalsService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md |
| `AgentSkillPreloadDecisionsService::SKILL_PRELOAD_SUBJECT_COMPANION` | src/Domain/AI/Services/Conversations/Agent/AgentSkillPreloadDecisionsService.php | .claude/skills/ddd-module-agents-skills-and-purposes-specialist/references/hierarchy-and-loading.md |
| `AgentWorkspacePictureReader` | src/Domain/AI/Services/Drives/AgentWorkspacePictureReader.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `AgentWorkspacePicturesService` | src/Domain/AI/Services/Drives/AgentWorkspacePicturesService.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `DelegationRunEndNotification::NAMED_FOLDER_PATHS_LINE` | src/Domain/AI/Entities/Conversations/Messages/Delegation/DelegationRunEndNotification.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/delegation-and-sub-agents.md |
| `useIsAgentComposerRowNarrow` | web/public-api.json | .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.13.0..HEAD` (through dd2be44c and this pass's
commit), `## Unreleased`, the skills, their references, README.md and web/README.md.

- **Version:** 2.14.0, a minor: two features (goals at conversation start, with new public
  `AIConversationStartWithMessagePostRequestDto::$optimisationGoals` and `AgentOptimisationGoalsService::applyGoalsToRunSettings()`;
  the web goals primitives `useIsAgentComposerRowNarrow`, `AGENT_OPTIMISATION_GOALS_CHIP_COMPACT_BELOW_ROW_WIDTH`,
  `AgentChatStartOptimisationGoalsSource`) and the companion preload (frontmatter `companionOf`); the rest are fixes.
- **No breaking change:** no public or protected signature removed or changed; the one removed line is
  `throwForbiddenUnlessOptimisationGoalsChangeAllowed()`, moved with the same signature into
  `AgentConversationControllerHooksTrait`, which `AgentConversationOptimisationGoalsTrait` uses (an override keeps working).
- **Code against docs (checked):** each changelog entry maps to the doc named above; `ddd-knowledge-check`: 24 new
  symbols, 23 named, 1 left out by its `*ResponseDto` exception.
- Skills new or updated, their `description` triggers: no description changed; the entries route through existing
  triggers (skills-and-purposes: preload, skill file format; autonomy: advisor, "optimise cost or speed"; loop: repeat
  guard; observability: eval suite, cost; tools: `generateImageSet`). No new skill.
- References and READMEs updated: before this pass delegation-and-sub-agents.md, optimisation-goals.md,
  stall-and-final-text.md, evaluation-fixtures.md, metrics-and-cost.md, hierarchy-and-loading.md, skill-file-format.md,
  README.md, web/README.md, the skill texts `Agent/Advisor.md` and `Agent/ImageGeneration.md`. Fixed in this pass:
  - hierarchy-and-loading.md: the override points `buildSkillPreloadQuestionOverSkillNames()` and
    `askAndApplySkillPreloadFollowUpQuestion()` the changelog names were nowhere in the knowledge;
  - image-generation.md: the wave direction now says what `IMAGE_SET_WAVE_DIRECTION` asks (build script in the same
    step, no build, view or poll before the set ended), and a named folder's set ends with `NAMED_FOLDER_PATHS_LINE`
    (was only in the autonomy reference);
  - optimisation-goals.md: the generated-pictures rule of `GOALS_RULE` / `FINAL_CHECK_FACT` (drawn shapes are no
    pictures) was missing from the final check list;
  - web/README.md › Drive file cards: the removed-files line (`drive-files-widget-removed`) and the re-read after a
    failed open or download were documented only in the widget's own doc;
  - signal-sources.md: the clouddrive source name is no longer backticked (declared in mgamadeus/ddd-clouddrive, not
    here; `DeveloperSkillNamesExistTest` failed on it since 2.13.0).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the advisor limit now
  counts answered calls only (reference and `Agent/Advisor.md` agree); evaluation-fixtures.md and optimisation-goals.md
  both say `lowerThanCase` runs in the suite; no symbol was renamed or removed. mgamadeus/ddd-agent-sandbox ships the
  `AgentWorkspacePictureReader` (its own pass).

## Trigger questions

| Question | Skill picked |
|---|---|
| "The agent built the cards PDF but drew the illustrations as shapes instead of generating pictures." | `ddd-module-agents-skills-and-purposes-specialist` (preload → hierarchy-and-loading.md › Companions: `companionOf`, `decideCompanionSkillPreload()`) |
| "How do I make my skill load beside another skill when both are needed?" | `ddd-module-agents-skills-and-purposes-specialist` (skill file format → skill-file-format.md: `companionOf`) |
| "lowerThanCase never fails in app:agent:eval-suite." | `ddd-module-agents-observability-specialist` (eval suite → evaluation-fixtures.md: `applyComparisonsOfFixturesToRows()`) |
| "The run on the advisor's own model keeps consulting the advisor." | `ddd-module-agents-autonomy-specialist` (advisor → delegation-and-sub-agents.md: `isAdvisorOfferedToModel()`, `modelWithheld`) |
| "consultAdvisor says a fresh render in work/ is not found." | `ddd-module-agents-autonomy-specialist` (advisor → delegation-and-sub-agents.md: `AgentWorkspacePictureReader`) |
| "The third look at a re-rendered check picture was refused as a repeat." | `ddd-module-agents-loop-specialist` (repeat guard → stall-and-final-text.md: `countCallsWithSignatureSinceLastChange()`) |
| "A run with 9 generated pictures reports a tool cost of 0." | `ddd-module-agents-observability-specialist` (cost → metrics-and-cost.md: tool-run rows with `executionCosts`) |
| "Can a new conversation start under COST goals from its first answer?" | `ddd-module-agents-autonomy-specialist` ("optimise cost or speed" → optimisation-goals.md: the start route's `optimisationGoals`) |
| "We have our own conversation client; how do we wire the goals picker?" | `ddd-module-agents-autonomy-specialist` (optimisation-goals.md → web/README.md › Goals with a client of your own) |
| "A deleted file still shows as a live card in the chat." | web/README.md › Drive file cards (`drive-files-widget-removed`) |
