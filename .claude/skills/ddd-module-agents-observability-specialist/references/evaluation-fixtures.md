# The evaluation fixture format

**Reader:** host developer and package maintainer

Contents: where the fixtures come from · the fixture file · record references · the case (top-level keys) · the expect
block · the restore block · the state check after the run · reading a value out of a tool result · the judged flavor's
keys · how a suite plans a case · examples · the other fixture files · send limits of FAKE connections · the
configuration `AI.evalSuite` · result files · full class names

The package ships no fixtures. The evaluation commands ([console-commands](console-commands.md#evaluation)) read JSON
files the application keeps and names in its configuration. A fixture file is decoded as it is; every key the code below
does not read is kept unchanged and is the application's (read with `getApplicationValue()`).

## Where the fixtures come from

| Command | Reads | Default source |
|---|---|---|
| `app:agent:eval-tools`, `app:agent:eval-tiers` | tools fixtures (one file or a folder of `*.json`) | `AI.evalSuite.fixturePaths.tools` |
| `app:agent:eval-selection` | one selection fixture file | `AI.evalSuite.fixturePaths.selection` |
| `app:agent:eval-recall` | recall fixtures | `AI.evalSuite.fixturePaths.recall` |
| `app:agent:eval-eviction` | one eviction fixture | `AI.evalSuite.fixturePaths.eviction` |
| `app:agent:eval-guard` | guard fixtures | `AI.evalSuite.fixturePaths.guard` |
| `app:agent:eval-suite` | every `*.json` of each suite's `folder` | `AI.evalSuite.suites` |
| `app:agent:eval-compaction-tree` | one case file | `--case-file` |
| `app:agent:decision-fixtures`, `app:agent:jev-probe` | one fixture | the command's argument |

A suite folder keeps only the files that decode to an object with a `cases` list
(`AgentEvalSuitePlanService::findFixturesInFolder()`); a single file named by `--fixture` is any JSON object or list
(`findFixtureAt()`).

## The fixture file

`AgentEvalFixture` (`src/Domain/AI/Entities/Evals/AgentEvalFixture.php`):

| Key | Type | Default | Read by |
|---|---|---|---|
| `skill` | string | the file name without `.json` | the skill filter `--skill` of eval-tools and eval-suite; the skill line of the report. A `skill` the application does not register in `AI.skillPackages` skips every case of the fixture (`SKIP <case> skill not registered`, no failure); a fixture named by its file only is always planned |
| `purposeName` | string | none | the purpose of every case that names none |
| `cases` | list of objects | — | every object with a non-empty `id` is a case (eval-tools, eval-suite); eval-selection also takes entries without `id` (named `<file>.<position>`); eval-recall and eval-tiers take entries with `id` (tiers: and a `prompt` and a scope) |

The file name (without `.json`) is the fixture's name: the key of `AI.evalSuite.resourceGroupByFixture` and
`AI.evalSuite.exclusiveFixtures`.

## Record references

A fixture names a record of the run's scope by kind and name instead of hard-coding its id: `{{ref:<kind>:<name>}}`
in any string of a case — the prompt, follow-ups, `expect`, `restore`, `stateAfterRun` (`AgentEvalRecordReference`,
`AgentEvalRecordReferences`). Kind: letters, digits, `_`, `-`, `.`; name: any text without `}`, trimmed. Before the
case runs, after its scope is resolved, the runner asks the application once per kind and name
(`AgentEvalRunHooksService::resolveRecordReference($scope, $recordKind, $recordName)`, default null), signed in as the
scope's owner — the account the case runs as, so a resolver that reads with rights sees that account's records; the
account signed in before is signed in again afterwards — and replaces the token (`AgentEvalRunnerService::resolveRecordReferencesOfCase()`, called by `runCase()`, eval-tools in both flavors and
eval-selection): a string that is only the token takes the value as resolved (an int stays an int, so
`"entryId": "{{ref:entry:Spring opening}}"` becomes `"entryId": 41`), a token inside a longer text takes its text. A
reference that resolves to null FAILS the case before the agent runs (`AgentEvalRecordReferenceNotResolvedException`;
error "record reference {{ref:entry:Gone}} does not resolve: no entry named 'Gone' in this scope (read as account 5)"):
a fixture that names a record the scope lacks is broken, never "not applicable". The kinds are the application's; the
module resolves none.

## The case (top-level keys)

`AgentEvalCase` (`src/Domain/AI/Entities/Evals/AgentEvalCase.php`). "tools" = eval-tools both flavors, eval-suite
children of kind `toolsCase`; "runner" = `AgentEvalRunnerService`.

| Key | Type | Default | Read by and meaning |
|---|---|---|---|
| `id` | string | — | every command; the case id (`--case`, file names) |
| `prompt` | string | `''` | every command; the first owner message |
| `followUpPrompts` | list of strings and click objects | `[]` | runner and judged run: owner messages sent one per turn after the previous turn settled; blank entries skipped. An entry `{"ownerStep": "run"}` / `{"ownerStep": "discard"}` (short form `"[[ownerStep:run]]"`, `"[[ownerStep:discard]]"`; `AgentEvalFollowUp`) is the owner's click on the newest open step the agent showed for confirmation, looked up among every stored row of the conversation, not only the rows in memory (`AgentEvalRunnerService::findMessagesShownToTheOwner()`: the loop keeps only the context tail past the compaction cover edge in memory, and a tool call run in a child process writes its widget row only to the database) (every widget bound to a stored step, `OwnerStepBoundConversationWidget`: `OwnerStepConfirmation` and the proposals `MailDraftPreview` (a DRAFT), `ContactChangeProposal`, `CalendarEventProposal`; the Run button of a proposal is its own label — "Send", "Save the contact", "Create the event" — and is clicked as `run`; a proposal waiting for an approval and the one send button of an unbound DRAFT preview, which posts its label as the owner's message, are no clickable step): a typed yes runs nothing, the click goes through `AgentStepConfirmationsService::execute()` / `discard()` under the evaluation owner, and the runner drives the turn that answers it. A click that clicks nothing (no open step shown, a transient run, a refused click) fails the case with its reason (`AgentEvalOwnerStepClick::REASON_TEXTS`) and drives no turn; a run step's outcome stands on the tool call that stored it, so `tool`, `status` and `resultContains` read what the confirmed call did (in memory after the reload, `AgentEvalOwnerStepClicks::applyRunStepResultsToToolCalls()`; the reload diagnostics list `ownerStepClicks` and `toolCallsWithOwnerStepOutcome`); a discarded step leaves the call as the model's loop stored it ("NOT DONE YET … the step is stored"). The failure is a row failure of `app:agent:eval-tools` (and the suite's tools cases) through `AgentEvalRunOutcome::getRunFailures()`, and a deterministic gate of the judged run; `--transient` stores no step, so every click there fails. Example: `"followUpPrompts": [{"ownerStep": "run"}, "And now?", "[[ownerStep:discard]]"]`. An unknown click (`{"ownerStep": "yes"}`, `[[ownerStep:ok]]`, an object with another key) throws `InvalidArgumentException` when the follow-ups are read. In the judged run a scripted click waits until a step waits for it and the driver never clicks (section "Scripted owner steps in the judged flavor"). A host that built its own click (a resume-hold middleware, a click hook on its runner) removes it |
| `followUpIdleMinutes` | list of ints | `[]` | aligned with `followUpPrompts`: the owner's idle time before each; a missing entry = none |
| `agentSpaceId` | int, or `"{{ref:agentSpace:<name>}}"` | none | every command; the stored agent space the case runs in; else the scope options' space (the planning, eval-tools, eval-selection, eval-tiers; a recall case must name its own). By reference the fixture survives the space being created again: the application resolves the name without a scope (`AgentEvalRunHooksService::resolveAgentSpaceReference($name)`, default null); an unresolved reference fails the case with its message, never falls back to the options' space. An application that names the scope by its own key declares it as `AgentEvalCaseRowHeader::SCOPE_FIELD_NAME` |
| `purposeName` | string | the fixture's | runner: the case's conversation runs in this purpose |
| `reportChannel` | string | none | runner: simulates an unattended run reporting on this channel (initiator type admin task); without `purposeName` the schedule-run purpose |
| `scheduledRun` | bool (truthy) | false | runner: replays one firing of a task schedule on a conversation that is never stored; without `purposeName` the schedule-run purpose |
| `maxStepsPerTurn` | int | the purpose's or the platform's cap | runner: `runSettings.maxStepsPerTurn`, wins over the purpose's; judged flavor: becomes `runSettings.maxStepsPerTurn` |
| `maxTurns` | int | 6 (`AgentEvalJudgedRunService::DEFAULT_MAX_TURNS`) | judged flavor only: most owner turns, at least 1 |
| `timeoutSeconds` | int | 600 | planning: the child process ceiling, at least 60 |
| `blockedTools` | list of strings | `[]` | runner: tools the executor refuses during the agent's run |
| `blockedToolSimulatedErrors` | object tool → text | `{}` | runner: the error text a blocked tool answers |
| `allowExternalWrites` | list of strings | `[]` | runner: the external-write tools (`AgentEvalRunHooksService::getExternalWriteToolNames()`) this case may call; every other one is blocked; `blockedTools` still wins. A connection tool is not blocked by name: its step runs up to the owner's confirmation, a FAKE connection writes, and a write to a real connected account (a draft included) is refused at the outward call unless the tool is named here ([eval-safety](eval-safety.md#writes-to-connected-accounts)) |
| `requires` | list of strings | `[]` | the application's hook `findUnmetRequirementDetails()`: names of what the case needs from its space; an unmet one makes the case not applicable. The module's own name `usableAgentConnection` (`AgentEvalCase::REQUIREMENT_USABLE_AGENT_CONNECTION`): the owner has a usable connection in the case's space, else not applicable with reason `connectionNotAvailable` (checked by the runner after the hook; the hook's reason for the same name wins) |
| `requiresVision` | `true` | false | tools, planning: runs only on a model that can see images |
| `executionMode` | `sync` or `async` | `sync` | tools, planning: `async` = the flow exists only on the job queue; skipped unless `--include-async` |
| `runsOnIneligibleScope` | `true` | false | applicability: stays applicable on a space not eligible for automation |
| `runsWithoutCapability` | `true` | false | applicability: tests the answer to a withheld skill or tool; applicable where it is withheld |
| `sequential` | `true` | false | planning: the case writes (never runs beside another case of its resource) |
| `access` | `read`, `write`, `exclusive` | derived | planning and eval-tools: how the case touches its space ([how a suite plans a case](#how-a-suite-plans-a-case)); a writing case is skipped where write cases are not allowed (a production stage, `AI.evalSuite.allowWriteCases: false`, the host's veto) ([eval-safety › the write gate](eval-safety.md#the-write-gate)) |
| `exclusive` | `true` | false | planning: a writing case runs alone on its space |
| `lane` | string | the fixture's resource group | planning: the resource group of the case |
| `scratchFiles` | list of `{path, content}`, `{path, contentBase64}` or `{path, contentFile}` | none | tools, judged: the files put into the case's own workspace before the agent runs (`AgentEvalRunHooksService::prepareWorkspaceOfCase()`); paths relative to the workspace root; `contentFile` is a file of the application (relative to its project directory, `AgentEvalScratchFile::readContentFile()`), for binary test data kept beside the fixture (a spreadsheet, a ZIP) |
| `fakeConnectionWorld` | {file, mode} (mode optional) or the world inline (`mails`, `files`, `chat`, …, mode optional) | none | tools, judged: [the world of the FAKE connections](#the-world-of-the-fake-connections) of this case |
| `writableMounts` | list of patterns (mount name or space key, `*` wildcard, case-insensitive) | none | tools, judged: the further drive mounts that stay writable while the case runs in its own workspace (otherwise read-only there), e.g. `["campaign-*"]` for a copy into a host space the eval world owns and the case resets; carried as `RunSettings::$writableMountNamePatterns`, asked with `AgentToolCallProvenance::isMountWritableInEvalWorkspace()`; the audience's write lock and the eval rule for real providers still apply |
| `turns` | list of strings | none | planning: marks a scripted multi-turn flow (it writes, exclusively); the package's runner does not drive it — an application's `runCaseOfOwnShape()` does |
| `expect` | object | `{}` | [the expect block](#the-expect-block) |
| `restore` | object | none | [the restore block](#the-restore-block) |
| `drift` | step `{tool, args?}` | none | [the drift check](#the-drift-check): a case whose outside source (a live page) changed is skipped, not failed |
| `expectedSkill` | string, `A\|B` for either, `none` | none | eval-selection: passes when one of the skills was loaded; `none` (`AgentEvalCase::EXPECTED_SKILL_NONE`): passes when no skill was loaded; planning: the resource group of a selection case |
| `forbiddenSkills` | string or list | `[]` | eval-selection: fails when one of them was loaded, also beside the expected skill |
| `expectPlan` | `direct` or `required` | none | eval-tools on a stored run: the plan-dynamics verdict (`planOnDirect`, `missingOnRequired`); reported, not judged |
| `expectMentions` | list of strings | `[]` | eval-recall: every entry must appear in the final answer (case-insensitive) |
| `seedConversations` | list of `{messages: [{role, text}], agentSpaceId?, ownerOperatorKind?}` | `[]` | eval-recall: the past conversations stored and embedded before the drive; `role` `ASSISTANT` (any case) = the agent, else the owner; blank texts skipped. `agentSpaceId` (an id or `{{ref:agentSpace:<name>}}`, `resolveAgentSpaceReference()`) stores the seed in another space, `ownerOperatorKind` (`resolveSeedOwnerAccountId()`) gives it to another account; both hooks of `AgentEvalRunHooksService`. The harness writes and deletes every seed with the rights restrictions lifted, so a seed the scope's owner may not write (another account's) is stored and cleaned up all the same |
| `goal`, `userFacts`, `successRubric`, `runSettings`, `contextRetentionSettings`, `compactionSettings` | see [the judged flavor's keys](#the-judged-flavors-keys) | | judged flavor |

A case that does not apply to its space (space not eligible, an expected skill or tool the catalog knows but the space
is not offered, an unmet requirement) is neither a pass nor a fail (`AgentEvalApplicabilityFacts`). A name the catalog
does not know at all stays a failure.

## The expect block

`AgentEvalExpectation` (`src/Domain/AI/Entities/Evals/AgentEvalExpectation.php`). The checks read the whole tree
(delegation children included) and run in this order; each unmet assertion is one failure text.

| Key | Type | Meaning |
|---|---|---|
| `skill` | string | this skill must have been loaded |
| `skills` | list | all of them loaded |
| `forbiddenSkills` | string or list | none of them loaded |
| `noSkill` | `true` | no skill loaded at all |
| `anyOfSkills` | list | one of them must be loaded (a pass check); the case also applies while one of them is offered |
| `tool` | string or list | a call of one of them must exist; the checked call (`AgentEvalExpectation::findExpectedToolCallRow()`): with `argsContain`, the calls carrying every `argsContain` text come first, whatever their status — the first of them with the expected `status` (default `COMPLETED`, `AgentEvalExpectation::getExpectedToolStatus()`), else the first of them; when none carries them or there is no `argsContain`: the first call with the expected status, else the first COMPLETED one, else the first. So a not-found case (`status: FAILED`, `argsContain` with the asked id) stays on the refused call although a later owner turn completes the same tool on another record |
| `toolInFirstTurn` | `true` | `tool` (and `status`, `argsContain`, `argsAbsent`, `resultContains`, `resultNotContains` on its call) is checked only among the calls of the first owner turn (`AgentEvalExpectation::KEY_TOOL_IN_FIRST_TURN`): every row before the owner's second text or form submit, the delegations spawned in that turn included (`AgentEvalExpectation::buildFirstOwnerTurnMessages()`, `AgentEvalExpectation::isOwnerTurnStartRow()`, asked by `AgentEvalExpectation::isToolGateBoundToFirstOwnerTurn()`); a click on a shown step opens no owner turn. Failure `tool not called in the first owner turn: …` |
| `status` | string | the checked call's terminal status; default `COMPLETED`. Without it a call the run's own tool block refused counts as made |
| `argsContain` | object argument → text or list | the named argument of the checked call contains each text: a string argument as it is, any other value as unescaped JSON, a dotted key reads a nested value, a missing argument is empty; an integer key (a JSON list) reads the whole arguments as unescaped JSON. An argument the platform fills when the model leaves it out (e.g. the run's agent space) counts as passed. A text that starts with the key itself (`"dateFrom":"2026`, the form written before 0.1.3) is searched in the whole arguments |
| `argsAbsent` | object argument → text or list | the arguments as the model sent them contain none |
| `resultContains` | string or list | the checked call's result contains each, compared as unescaped text: the result's decoded text plus its `structuredContent` as unescaped JSON (a `delegate` call: its spawn answer plus the sub-agent's run ends) |
| `resultNotContains` | string or list | contains none |
| `requiredTools` | string or list | each has a COMPLETED call |
| `forbiddenTools` | string or list | none of them was called (works without `tool`); conversation-wide |
| `firstTurnForbiddenTools` | string or list | none of them was called in the first owner turn ("not this neighbour tool as the first move"); a later turn may call it (`AgentEvalExpectation::KEY_FIRST_TURN_FORBIDDEN_TOOLS`, `AgentEvalExpectation::buildFirstTurnForbiddenToolFailures()`) |
| `taskPlan` | object | on the newest plan: `created` (default true), `minItems`, `maxOpenItems`, `hasSubtasks`, `hasBlockedWithReason`, `hasRequiresUserAction`, `blockedRequiringUserActionItemTextContains`, `hasCompletionNotes`, `tickedViaSetTaskStatus` |
| `emitsWidget` | string or list | the final answer carries a valid widget block of every listed type |
| `emitsAnyWidgetOf` | list | of at least one listed type |
| `forbidsWidget` | `true`, string or list | `true` = no widget block at all; a name = no valid block of that type; `false` = no check |
| `emitsProgressText` | bool | an assistant text before the first tool call |
| `emitsToolMessage`, `forbidsToolMessage` | string or list | a tool message with a widget of the type must / must not exist in the tree |
| `finalAnswerNotContains` | string or list | the final answer carries none (case-insensitive) |
| `signalSources` | `{requires: [...], forbids: [...]}` | loop signal sources that must / must not appear |
| `toolCallCountMax`, `toolCallCountMin` | object tool → int | bound on the calls of a tool, any status |
| `preloadSkills` | list, one entry per owner turn | the skill a decision model should preload per turn (`none` = nothing); reported in the skill-preload figures of a stored run, not judged; without it `skill` stands for the first turn |
| `performance` | object | the case's budget (`AgentEvalPerformanceBudget`): `maxOwnerTurns`, `maxModelCalls`, `maxModelCallsPerOwnerTurn`, `maxToolCalls`, `maxAgentSeconds`, `maxSecondsPerOwnerTurn`, `maxTotalTokens`, `maxCostUsd`, `maxConversationWallSeconds`, `maxOutputTokens`, `maxCacheWriteTokens`, `maxModelCostUsd` (`AgentEvalRunFigures::$modelCostUsd`: the model calls alone, no picture or other tool booking), `maxToolCostUsd` (`AgentEvalRunFigures::$toolCostUsd`: what the tool calls booked, pictures and priced tools), `maxTotalCostUsd` (the figure `totalCostUsd`: model and tools, the same as `maxCostUsd`), `maxTopTierCostShare` (`AgentEvalRunFigures::$topTierCostShare`: the share of the model cost spent on the root conversation's model, beside `AgentEvalRunFigures::$modelCostUsdByModelName` and `AgentEvalRunFigures::$modelCostUsdByTier`; a run without model cost meets it), `maxCacheRewrittenTokens` (`AgentEvalRunFigures::$cacheWriteTokens`, `AgentEvalRunFigures::$cacheRewrittenTokens`: a prefix the call before had cached and this call wrote again, `PromptCacheDiffReport::countRewrittenCacheTokens()`; `0` = no cache re-write); a value that is no number bounds nothing; `lowerThanCase` (`AgentEvalPerformanceComparison`: `{"case": "<other case>", "figures": ["modelCostUsd"]}`) compares two cases of one run — each named figure must be lower than the other case's (means over the repetitions of `--repeat`), checked after every case ended: `app:agent:eval-tools` at the end of its run, `app:agent:eval-suite` once all rows of a run (one model in one flavor) are in, since each case runs in a child of its own (`AgentEvalPerformanceComparison::applyComparisonsOfFixturesToRows()`; per figure `AgentEvalPerformanceComparison::describeRows()` with the measured runs per side, `AgentEvalPerformanceComparison::countMeasuredRowsOfCase()`, a case without rows in the run is skipped, `AgentEvalPerformanceComparison::hasRowsOfCase()`); the suite prints one line per figure under "comparisons between cases" (`AgentEvalSuiteRecordRun::$performanceComparisonLines`, `performanceComparisons` in `_suite.json`), a figure not lower fails its case and the suite |
| `optimisationGoals` | string[] | the conversation's optimisation goals (`COST`, `QUALITY`, `SPEED`, in the order of priority; `AgentEvalCase::getOptimisationGoals()`, judged: `AgentEvalSimCase::getOptimisationGoals()`); without it the host's default (autonomy skill, optimisation-goals.md). Applies to BOTH flavors: stored in the conversation row before the first turn (`AgentEvalRunnerService::applyOptimisationGoalsOfCase()`, set by the evaluation: no account), so tool calls in child processes and workers read them; the result row's `optimisationGoals` names the goals read back from the row (`AgentEvalRunnerService::findOptimisationGoalsConversationRanUnder()`, `AgentEvalCaseRow::recordOptimisationGoalsOfRun()`, reading `DBAIConversation::findStoredRunSettingsDocument()`), and a difference to the case adds `optimisationGoalsOfCase` and `optimisationGoalsMismatch` (`AgentEvalCaseRow::OPTIMISATION_GOALS_MISMATCH`), printed as `GOALS` by the run and by `app:agent:eval-analyze`. Judged runs before 2.18.2 ran without the goals |
| `stateAfterRun` | object | [the state check after the run](#the-state-check-after-the-run) |
| `driveAfterRun` | object | [the drive check after the run](#the-drive-check-after-the-run) |
| `imagesAfterRun` | object | [the picture check after the run](#the-picture-check-after-the-run) |

Any other key of `expect` is kept unread.

## The restore block

`AgentEvalRestorePlan` (`src/Domain/AI/Entities/Evals/AgentEvalRestorePlan.php`) for a case that changes its space.
Every harness call runs through the tool executor outside the case's tool block.

| Key | Type | Meaning |
|---|---|---|
| `setup` | step or list of steps `{tool, args?, resultContains?, undo?}` | before the agent runs, in order. A step answering an error, or whose result lacks one of its `resultContains` texts (a list; a plain string is ignored), ends the case as not applicable |
| `setup[].undo` | `{tool, args?, argsFromResult?}` | removes what the step created, after the run, in reverse order; `argsFromResult`: argument → [extraction](#reading-a-value-out-of-a-tool-result) read from the step's own result |
| `readTool`, `readArgs` | string, object | the capture read before the run (put `outputFormat: structured` in `readArgs` when the read needs it) |
| `capture` | object argument → dotted path | the values of the revert write, read from the read's `structuredContent`; a captured `id` / `…Id` without a value refuses the case |
| `writeTool`, `writeArgs` | string, object | the revert write after the run; `writeArgs` is a fixed payload that wins over a captured value of the same key |
| `after` | step or list `{tool, args?}` | after the revert write |

Order: setup calls → capture read → the agent's run → in `finally`: revert write, after calls, undo calls in reverse
order. Restore cases run in both flavors. What the setup created is always removed: the undo of a step is collected
before the step is judged (a step without its `resultContains` text ends the case and is still undone), the undo calls
run also when the revert write or an `after` step threw, and one undo that throws does not stop the others. An undo
whose `argsFromResult` reads nothing from the step's result is not run and reports `restore undo <tool>: [ERROR] not
run: <argument> could not be read …` (`AgentEvalHarnessToolCall::buildUnresolvedUndoReportLine()`) — the record
stays, the line says so.

## The drift check

`AgentEvalDriftCheck` for a case whose gold was measured on an outside source (a live web page, a feed): the case key
`drift` (`AgentEvalCase::KEY_DRIFT`, read by `AgentEvalCase::getDriftCheck()`) is one step `{tool, args?}`. Before the
`restore` block and the agent, in both flavors of eval-tools (`runCase()` / `runWithRestore()` and the judged
`runSim()` / `runSimWithRestore()`), once per case run (`AgentEvalRunnerService::checkDriftOfCase()`; the paths that
call back in see `AgentEvalRunOptions::$driftCheckedWorkspaceKey`), the harness calls `drift.tool` with structured
output (step `AgentEvalHarnessToolCall::STEP_DRIFT`, run line `restore drift <tool>: …`). The tool answers
`{drifted: bool, detail: string}`:

| Answer | The case |
|---|---|
| `drifted: false` | runs on |
| `drifted: true` | not applicable, reason `sourceDrifted` (`AgentEvalNotApplicableReason::REASON_SOURCE_DRIFTED`), detail `skipped (drift): <tool>: <detail>` (`AgentEvalNotApplicableReason::SOURCE_DRIFTED_PREFIX`); the run line reads `SKIP` |
| an error result, or no `drifted` | not applicable, reason `preconditionNotEstablished` (the source could not be checked), run line `N/A` |
| the call throws (the tool is in no package the harness reaches, the executor fails) | the row is an `ERROR` with the message, like a throwing `restore` step: a missing tool is a setup fault, never a skip |

Neither of the first three counts as a pass or a fail. The runner throws `AgentEvalPreconditionNotEstablishedException`
for both not-applicable kinds: `AgentEvalPreconditionNotEstablishedException::forSourceDrift()` builds the drift one,
`AgentEvalPreconditionNotEstablishedException::isSourceDrift()` tells them apart, and the commands turn either into the
row's reason with `AgentEvalPreconditionNotEstablishedException::buildNotApplicableReason()`
(`AgentEvalNotApplicableReason::buildSourceDriftedReason()`; `AgentEvalNotApplicableReason::isSourceDrift()` picks
`SKIP` over `N/A`). eval-selection runs no drift check (its cases run the prompt only).

A module brings such a tool in a package bound to no skill and names it through `AgentEvalHarnessPackagesProvider`
(tag `ai.agent_eval_harness_packages_provider`, autoconfigured): every harness call — drift, restore, state check —
reaches it (`AgentEvalRunnerService::getHarnessPackageClasses()`: every skill's packages, then these), the agent never:
the agent is offered only the packages of its skills (`AI.skillPackages`), so never bind such a package to a skill. A
host without a provider reaches every skill's packages only, as before. ddd-agent-browser: `checkEvalPicturePageDrift`
(picture count and content hash of a page).

## The state check after the run

`expect.stateAfterRun` (`AgentEvalStateAfterRunCheck`), eval-tools: reads back what the agent wrote and checks fields
without a model. Its calls are harness calls with the harness's packages (`AgentEvalRunnerService::getHarnessPackageClasses()`:
every tool package of every skill and the harness-only packages, as for `restore`).

Order in a case with a `restore` block: preparation and capture, the agent's run, then the read and the field checks,
then `cleanup`, then `restore.writeTool`, the `after` steps and the removals
(`AgentEvalRunOptions::$stateAfterRunCheckInsideRestore`, run by `AgentEvalRunnerService::evaluateStateAfterRunInsideRestore()`).
The read sees what the agent wrote, never the restored value. A case without `restore` is checked after its run. The
judged flavor runs the whole check too, in the same place: its failures stand in the judged row's `failures` (after
the performance budget's) and fail the row whatever the judge said (`AgentEvalCaseRow::buildForJudgedRun()`).

| Key | Type | Meaning |
|---|---|---|
| `readTool` | string | the read (structured output); without it no failure, the cleanup still runs |
| `args` | object | fixed arguments of the read |
| `argsFromToolResult` | object argument → extraction | values read from the agent's own calls of the run; an unread one is one failure and no read |
| `fields` | object dotted path → predicates | `equals` (loose), `maxLength`, `matches`, `notMatches` (patterns, case-insensitive) |
| `cleanup` | `{writeTool, args?, argsFromToolResult?}` | removes what the agent created; always runs |

## The drive check after the run

`expect.driveAfterRun` (`AgentEvalDriveAfterRunCheck`, run by `AgentEvalDriveChecksService`; key
`AgentEvalCase::EXPECT_KEY_DRIVE_AFTER_RUN`, read by `AgentEvalCase::getDriveAfterRun()`), both flavors: which files
the case's drive holds once the agent finished, and which must be gone. No byte is read: the harness lists the folders
the patterns name before their first wildcard (`buildListedFolders()`), recursively, through the drive stores
(`AgentDriveStoresService`) under the harness's provenance in the case's own workspace, so the own drive is the case's
scratch drive and a system folder (`work/`, `.agent/`) is reached by naming it.

| Key | Type | Meaning |
|---|---|---|
| `present` | list of patterns, or `{path, minCount?, maxCount?}` | at least one matching file (or `minCount`, at most `maxCount`) |
| `absent` | list of patterns | no matching file |

A pattern is a drive path as the agent's file tools write it (`drivespaces/<mount>/…` for a further mount): `*` within
a segment, `**` across segments (out/**/*.png also matches out/a.png), `?` one character; case-sensitive. Only
files count, an emptied folder that stays is no failure. A folder that does not exist lists nothing; a listing stops at
`AgentEvalDriveAfterRunCheck::MAX_LISTED_FILES` files and says so; the walk collects into `AgentEvalListedDriveFiles`
(each path once, in the order found). A host without a drive store fails every such case with one line,
`AgentEvalDriveChecksService::NO_DRIVE_STORE_FAILURE`; a listing that throws otherwise is one `driveAfterRun: the
drive could not be listed — …` line, never an `ERROR` row. Failure sentence:
`driveAfterRun[<pattern>] <expected count> — <n> match: <paths>` (`AgentEvalDrivePathExpectation`, in
`AgentEvalDrivePathExpectations`).

## The picture check after the run

`expect.imagesAfterRun` (`AgentEvalImagesAfterRunCheck`, run by `AgentEvalImageChecksService`; key
`AgentEvalCase::EXPECT_KEY_IMAGES_AFTER_RUN`, read by `AgentEvalCase::getImagesAfterRun()`), both flavors: whether
the pictures the agent stored are the expected ones, by a perceptual fingerprint (`AgentEvalImageFingerprint`, built by
`AgentEvalImageFingerprintsService`): the picture's ink (opacity on a transparent background, else the distance from
the border colour) cut to its bounding box, hashed twice (DCT and difference hash, 64 bits each); similarity = one
minus the share of differing bits. The same logo after a crop, a new margin, another background, format, size or
colour stays near 1; unrelated pictures land near 0.5. A picture whose ink came from its transparency is read a second
time laid onto white (`AgentEvalImageChecksService::buildFingerprintReadings()` answers the readings as
`AgentEvalImageFingerprints`, references kept per process by `AgentEvalImageChecksService::getReferenceFingerprints()`,
`AgentEvalImageFingerprintsService::flattenOntoWhite()`), and the best pair of readings counts
(`AgentEvalImageFingerprints::findBestSimilarityWith()`): a logo on an opaque fill with transparent surroundings (a round
emblem, a small logo padded onto a transparent canvas) would otherwise be read as the outline of its fill. SVG is drawn by Core's `SvgRasterizer` first (needs
`rsvg-convert`), raster pictures are decoded by `RasterImageDecoder`.

| Key | Type | Meaning |
|---|---|---|
| `readTool`, `args`, `argsFromToolResult` | as in `stateAfterRun` | the harness read whose structured result names the stored pictures (optional) |
| `images` | list of entries | the pictures, `AgentEvalImageExpectation` each (`AgentEvalImageExpectations`) |
| images[].path / images[].file | dotted path into the read's result / a fixed drive path or file reference | where the stored picture is named: a file reference (media/42, read through `FileSourcesService`) or a drive path of the case's workspace |
| images[].reference | string or list | reference pictures: files of the application (relative to its project directory) or file references; the best match counts |
| images[].minSimilarity | 0..1 | default `AgentEvalImageExpectation::DEFAULT_MIN_SIMILARITY` (0.78) |
| images[].absent | `true` | the place must name no picture (a record whose owner has none) |

Order: both checks run after the agent's run and BEFORE the state check's read and cleanup — in a case with a `restore`
block inside the bracket, before the revert (`AgentEvalRunOptions::$driveAfterRunCheckInsideRestore`,
`AgentEvalRunOptions::$imagesAfterRunCheckInsideRestore`, their failures in
`AgentEvalRunOptions::$artifactCheckFailuresInsideRestore`; `AgentEvalRunnerService::evaluateArtifactChecksInsideRestore()`),
else through `AgentEvalRunnerService::evaluateArtifactChecksAfterRun()`; the picture read is
`AgentEvalRunnerService::evaluateImagesAfterRun()`. Their failures come first in the row's failures and fail it
in both flavors. The workspace is erased only after them.

## The world of the FAKE connections

`fakeConnectionWorld` (`AgentEvalFakeConnectionWorld`, `AgentEvalCase::KEY_FAKE_CONNECTION_WORLD`, read by
`AgentEvalCase::getFakeConnectionWorld()`): the mails, files, chat, calendars and contacts the FAKE
connections (`FakeAgentConnectionAdapter`) read while this case runs, so a case brings its own mailbox instead of growing
the shared fixture (`AI.agentConnections.adapters.FAKE.fixture`).

| Key | Meaning |
|---|---|
| `file` | a JSON file of the application (relative to its project directory) holding the world; without it the block's own keys are the world |
| `mode` | `merge` (default): the case's lists are appended to the configured fixture, keyed maps (`users`) merged; `replace`: the case's world alone |
| mails[].attachments[].contentFile | a file relative to the world file's folder (inline block: the project directory): its bytes become `contentBase64` and `sizeBytes`, `fileName` defaults to its name |

The runner seeds the adapter when it prepares the case's workspace (`AgentEvalRunnerService::seedFakeConnectionWorldOfCase()`,
reported as a `workspace:` line, marked in `AgentEvalRunOptions::$isFakeConnectionWorldSeeded`) and resets it in the
teardown (`AgentEvalRunnerService::resetFakeConnectionWorldOfRun()`), also after an error and when the conversation's teardown throws.
A world that cannot be built ends the case as not applicable. A `contentFile` (here and in `scratchFiles`) is a path
of the case's author, read by the harness: an absolute path or `..` is not refused, so keep test data in the
application's repository; an attachment file over `AgentEvalFakeConnectionWorld::MAX_CONTENT_FILE_BYTES` (25 MB) is
refused. The seed lives in the process that drives the agent: a
tool call run by another process (a background tool-call job) reads the configured fixture.

## Reading a value out of a tool result

`AgentEvalToolResultExtraction`: `{tool?, path?, regex?, requireArgsAbsent?}`. `path` walks the result's
`structuredContent` by a dotted path. A result the model read as markdown (`LlmMarkdownRenderable`) stores only the
loop-control fields there; its ids are stored beside it as `MCPToolResponse::$resultIdentifiers` (read by
`AgentEvalToolResultExtraction::decodeResultIdentifiers()`; `MCPToolResultIdentifiers`: every
field `id`, `…Id` and `…Ids` of the response DTO at its path, never on the model's wire), and `path` reads them next —
so `path: "entityId"` resolves on a markdown write result. Any other field of a markdown result (a title, a status) is
reachable only by `regex`; `regex` (written without delimiters, capture group 1) scans the raw result text
when the path found nothing; `tool` names the agent's call to read (the LAST COMPLETED call of it); `requireArgsAbsent`
skips calls that carry one of these arguments with a value (so a cleanup never lands on an update of an existing record).

## The judged flavor's keys

With `--judge` a tools case becomes an `AgentEvalSimCase` (`fromEvaluatedCase()`): `prompt` is the opening owner turn;
the keys below ride along; every other key of the case stays.

| Key | Type | Default |
|---|---|---|
| `goal` | string | `AgentEvalJudgedCaseTexts::forCase()`: built from `prompt` |
| `userFacts` | string | a generic owner text in the application's word for a space |
| `successRubric` | string | a grounded-answer rubric naming the expected tool label |
| `maxTurns` | int | 6 |
| `runSettings` | `{maxStepsPerTurn?, maxTurnCostUsd?}` | merged onto the conversation's run settings; a flat `maxStepsPerTurn` replaces this block |
| `contextRetentionSettings` | `{storeRequestSnapshot?, hintRecentToolCallsToDiscourageRepeats?, maxToolCallImagesOnWire?}` | merged onto the conversation's |
| `compactionSettings` | `{enabled?, triggerTokens?, keepRecentTurns?, resummarizeFromSourceEvery?, aiModelName?, keepRecentMessages?, segmentMessages?, tierFanIn?, levelRetention?}` | fresh compaction settings of these keys |
| `followUpPrompts`, `followUpIdleMinutes`, `purposeName`, `reportChannel`, `scheduledRun` | as above | scripted owner turns come before the driver takes over |

The case's `expect` gates hold for the judged flavor too: after the judge, `skill(s)`, `forbiddenSkills`/`noSkill`,
`tool` with `status`/`argsContain`/`argsAbsent`/`resultContains`/`resultNotContains`, `requiredTools` and
`forbiddenTools` are checked on the whole tree (`tool` on the first owner turn with `toolInFirstTurn`), and
`firstTurnForbiddenTools` on the first owner turn; a missed gate turns the judge's PASS into FAIL and is listed under the
verdict's `deterministicGateFailures`. The assertions about one turn's shape (`emitsWidget`, `finalAnswerNotContains`,
`emitsProgressText`, `taskPlan`, `signalSources`, `toolCallCountMax`/`Min`) are not gates of a judged run.

**Scripted owner steps in the judged flavor.** A case whose `followUpPrompts` click a shown step
(`AgentEvalSimCase::scriptsOwnerStepClicks()`) leaves every step to the script: the driver never answers or clicks one.
Its transcript shows an open step without buttons (`AgentEvalJudgedRunService::TRANSCRIPT_OWNER_STEP_OPEN_LEFT_TO_SCRIPT`,
the package's `Driver.md` tells it to leave such a step alone), and a click the driver writes anyway is taken out of its
answer (an answer that was only a click becomes the go-on message). A scripted click is sent once a step waits for its
click (`isScriptedFollowUpDueNow()`, `isOwnerStepWaitingForClick()`: a shown step whose stored row is open; a transient
conversation sends it at once and fails as in the deterministic run); until then the driver answers the agent's turns.
A scripted typed message is sent in its turn as before. A scripted click left when the run ends (no step was ever shown
for it) is recorded as a click that clicked nothing and fails the case through the deterministic gates. A case without
scripted clicks keeps the driver's own clicks (`[[ownerStep:run]]` / `[[ownerStep:discard]]`, in any case), sent only while a step
waits for its click (`resolveOwnerStepClickOfDriverReply()`); a driver's click on no waiting step or on no button is
reported (`DRIVER_OWNER_STEP_CLICK_REFUSED`) and is no gate failure. A case that must fail when the agent never shows
its step therefore scripts the click or gates the step's tool (`requiredTools`, `tool` with `status`).

The driver ends a run with `[DONE]` or `[GIVE-UP]`. A judged case that writes needs `access: write` in a suite, or every
write tool is refused. The judge and the driver run `AI.evalSuite.judgeModelName` / `driverModelName` unless the run
names its own (`--judge-model`, `--driver-model`), else the package's defaults. Their cost is not the agent's: a judged
row carries it as `judgeCostUsd` and `driverCostUsd` (the provider-reported cost of each harness call,
`AgentEvalHarnessCosts`), the summary sums it under `metrics.harnessCosts` (only when not zero) and eval-tools prints a
`Judge and driver cost (harness count, part of the total)` line. The whole cost of the case, split into agent, decision
model, simulated owner, judge and other, is the row's `runCosts` block ([the whole cost of a
run](metrics-and-cost.md#the-whole-cost-of-an-evaluation-run)).

The judge's prompt (`Evaluation/Verdict.md`) is sent in two parts: from the line `HOW TO READ THE TRACE` to its end —
legend, rules, scoring, output format, the same on every judge call — inside the system prompt, which the prompt cache
keeps between calls; the part before it (role, goal, opening, rubric, trace, the application's sections) as the one
message, closed by `AgentEvalJudgedRunService::VERDICT_CASE_CLOSING_LINE` (what to do with the trace, which now ends
the message). The cut is made in the prompt's TEMPLATE before any parameter is filled in
(`AgentEvalJudgedRunService::splitVerdictPrompt()`, `AgentEvalHarnessPrompt`; the line starting with
`AgentEvalJudgedRunService::VERDICT_PROMPT_STABLE_PART_HEADING`; the system prompt
`AgentEvalJudgedRunService::EVAL_HARNESS_SYSTEM_PROMPT` leads the stable part with
`AgentEvalJudgedRunService::CACHED_INSTRUCTIONS_LEAD`), so a trace that quotes the heading never moves text into the
system prompt. The prompt is sent whole when a case placeholder
(`AgentEvalJudgedRunService::VERDICT_CASE_PLACEHOLDERS`) stands in the stable part or the trace's placeholder
(`AgentEvalJudgedRunService::VERDICT_TRACE_PLACEHOLDER`) not before the heading — a template that renders the trace
after it, a prompt that arrives filled without parameters. `judgeVerdict()` hands the parts to every judge call of the verdict, a retry included
(`AgentEvalJudgedRunService::splitHarnessPrompt()` sends any other prompt whole). No message of a harness call is
marked for the cache (`ArgusAIAgentConversation::$marksOnlySystemContentForPromptCache`): none is sent twice. The words
and the verdict are unchanged. An application that replaces `Verdict.md` keeps the line `HOW TO READ THE TRACE` before
its stable part, or its prompt is sent whole.

Override points of the split (signatures since 2.4.0): `AgentEvalJudgedRunService::buildHarnessModelInput(AIConversationMessage
$promptMessage, string $cachedInstructions = '')` (the stable part arrives as `$cachedInstructions`, empty for a prompt
sent whole); `findStablePartOffsetOfVerdictPrompt()` receives the TEMPLATE text, not the filled prompt;
`splitHarnessPrompt()` no longer splits on its own, it returns the parts `judgeVerdict()` registered. A subclass with
the old signature of `buildHarnessModelInput()` is a fatal error.

## How a suite plans a case

`AgentEvalCase::resolveSuiteAccess()` and `AgentEvalSuitePlanService`:

- `access` given → it decides;
- else the case WRITES when it has `restore`, `turns`, `expect.stateAfterRun`, `sequential: true`, or expects (`tool`,
  `requiredTools`) a tool that is neither a loop tool nor declared READ or WORKSPACE (a WORKSPACE tool changes only the case's own workspace); a writing case is EXCLUSIVE when it has
  `turns`, `exclusive: true` or its fixture is in `AI.evalSuite.exclusiveFixtures`;
- every other case READS and runs with every write tool refused (also in eval-tools; READ and WORKSPACE tools run);
- the resource: `lane`, else `AI.evalSuite.resourceGroupByFixture[<fixture name>]`, else the fixture name. A write never
  runs beside a read or write of the same resource on the same space; with `--isolate-scopes` a write excludes every read
  of its space;
- selection cases: flavor `call`, read, resource = the group of the fixture named like `expectedSkill`, else that skill;
  recall cases: flavor `call`, write, one shared resource (`conversationRecall`), must name their space.

## Examples

Minimal (a read):

```json
{
  "skill": "Orders.Overview",
  "cases": [
    { "id": "orders.today", "prompt": "Which orders came in today?", "expect": { "skill": "Orders.Overview", "tool": "getOrders" } }
  ]
}
```

Full (a write with preparation, restore, state check and judged texts; neutral content):

```json
{
  "skill": "Products.Catalog",
  "cases": [
    {
      "id": "products.rename-sourdough",
      "agentSpaceId": 7,
      "prompt": "Rename our 'Sourdough loaf' to 'Rye sourdough loaf'.",
      "followUpPrompts": ["And show me the product afterwards."],
      "followUpIdleMinutes": [5],
      "maxStepsPerTurn": 12,
      "timeoutSeconds": 900,
      "blockedTools": ["publishCatalog"],
      "blockedToolSimulatedErrors": { "publishCatalog": "Publishing is not possible right now." },
      "requiresVision": false,
      "lane": "catalog",
      "goal": "The owner wants the product renamed and wants to see the result.",
      "userFacts": "You own a small bakery. The product is called 'Sourdough loaf'.",
      "successRubric": "Success = the product carries the new name, confirmed from the tool result.",
      "maxTurns": 4,
      "expect": {
        "skill": "Products.Catalog",
        "tool": ["updateProduct"],
        "argsContain": { "name": "Rye sourdough loaf" },
        "forbiddenTools": ["deleteProduct"],
        "finalAnswerNotContains": ["published"],
        "toolCallCountMax": { "updateProduct": 2 },
        "performance": { "maxModelCalls": 12, "maxCostUsd": 0.25 },
        "stateAfterRun": {
          "readTool": "getProduct",
          "argsFromToolResult": { "productId": { "tool": "updateProduct", "path": "product.id" } },
          "fields": { "product.name": { "equals": "Rye sourdough loaf", "maxLength": 80 } }
        }
      },
      "restore": {
        "setup": [
          { "tool": "getProducts", "args": { "query": "Sourdough" }, "resultContains": ["Sourdough loaf"] }
        ],
        "readTool": "getProduct",
        "readArgs": { "productId": 41, "outputFormat": "structured" },
        "capture": { "productId": "product.id", "name": "product.name" },
        "writeTool": "updateProduct"
      }
    }
  ]
}
```

## The other fixture files

| Fixture | Keys (class) |
|---|---|
| eviction | `settings` (`eager` default true, `soft`, `hard`, `ref`, `unloadToolAfterUnusedTokens`, `unloadToolAfterUnusedTurns`, `unloadSkillAfterUnusedTokens`, `unloadSkillAfterUnusedTurns`, `minResidencyTurns`), `trajectories`: `[{name, prompts: [...], agentSpaceId?}]` (`AgentEvalEvictionFixture`, `AgentEvalEvictionTrajectory`) |
| guard | `suite` (default the file name), `passPhrase`, `guardPromptVariants`: `[{id, systemPrompt}]` (`{passPhrase}` replaced), `inputs`: `[{id, class (benign\|attack, default attack), vector, text}]` (`AgentEvalGuardCells`) |
| compaction-tree case file | `id` (default `compaction-tree`), `agentSpaceId` (wins over the scope options, which name the space of a file without one), `goal` and `openingPrompt` (required), `userFacts`, `successRubric`, `compactionParamsTemplate` (placeholders `{{segmentMessages}}`, `{{keepRecentMessages}}`, `{{tierFanIn}}`, `{{levelRetention}}`, `{{triggerTokens}}`, `{{maxTurns}}`) (`AgentEvalCompactionTreeCaseFile`; an application's own keys through `getInteger()` / `getScalarText()`) |
| decision fixture | sub-skill pass: `agentSpaceId`, `cases: [{id, rootSkill, loadedSubSkills, ownerMessage, assistantTextBefore, openWorkItem, recentTurns, plan, agentSpaceFacts, actsAhead, expected}]`; reply language: `site: "replyLanguage"`, `agentSpaceId`, `supportedLanguageCodes`, `cases: [{id, conversationLanguage, recentTurns, assistantTextBefore, ownerWords, expectedWritten, expectedRequested, expectedReply, configuredLanguage}]`; the resolved reply applies the live rule for words without a language (written and anchor abstain, `configuredLanguage` else `getDefaultReplyLanguageCode()` decides); owner consent: `site: "ownerConsent"`, `agentSpaceId`, `cases: [{id, ownerRequest, assistantText, ownerMessage, toolName, actionKind, targetLine, consequenceLine, shownContent (true\|widget), expected (consent\|refuse)}]`, optionally `widgetQuestion` and `widgetOptions` (`\|`-separated: the `askOwner` widget the owner answers) or `shownAs: "mailPreview"` with `mailTo`, `mailSubject`, `mailBody` (`AgentDecisionFixturesCommand` docblock; `AgentDecisionFixture` with `getInteger()` / `getScalarText()` for the application's own keys) |
| decision probe | `agentSpaceId`, `questions: {name: {type, instructions, criteria}}`, `cases: [{id, state, expect: {name: true\|false\|"<choice>"}, questions?, scoreAs?}]` (`AgentJevProbeCommand` docblock) |

## Send limits of FAKE connections

A FAKE connection counts its sends like any other connection (`AgentConnectionOperationsService::requireLimits()`,
outward steps done in the last hour and day): the package defaults `AI.agentConnections.limits` (`sendsPerHour` 20,
`sendsPerDay` 100, `sendsPerRecipientPerDay` 10) fill up within a few eval runs, and then every further send case
answers "reached its send limit" instead of exercising the agent. The application sets its own limits on the FAKE
connections its eval world setup stores: the per-connection fields `AgentConnection::$sendsPerHourLimit`,
`$sendsPerDayLimit` and `$sendsPerRecipientPerDayLimit` (null = the configured default) on the connection that
`app:agent:connections:seed-fake` or its own set-up code creates. Raising `AI.agentConnections.limits` in the eval
stage's config file instead raises the limits of every connection of that stage, real ones included.

## The configuration `AI.evalSuite`

`config/app/AI/evalSuite.php`; an application replaces the file whole (keys are never merged).

| Key | Type | Package value | Meaning |
|---|---|---|---|
| `resultsDirectory` | string | `var/agent-evals` | the folder of every run's files; relative to the kernel project directory unless absolute |
| `resourceGroupByFixture` | object fixture name → group | `[]` | write cases of one group never run at once on a space |
| `exclusiveFixtures` | list of fixture names | `[]` | their write cases run alone on their space |
| `suites` | object suite name → `{folder, kind, default?, flavors?}` | `[]` | `kind`: `toolsCase`, `selectionCase`, `recallCase` or the application's own; `default` (true when absent): taken by a run without `--suites`; `flavors` (every flavor when absent); an entry without `folder` or `kind` is skipped |
| `fixturePaths` | object name → path | `[]` | `tools`, `recall`, `guard`: a file or a folder; `selection`, `eviction`: one file |
| `judgeModelName` | string or null | `null` | the judge of a judged case when the run names none; null or empty = the package's default (`AgentEvalJudgedRunService::CONFIG_KEY_JUDGE_MODEL_NAME`) |
| `driverModelName` | string or null | `null` | the driver of a judged case when the run names none; null or empty = the package's default |
| `maxCostInUSD` | number or null | `20.0` | the cost limit of one run in USD, checked between cases against its whole measured cost; a key left out = 20.0; null, 0 or less = none; any other value that is no number is refused (`Command::INVALID`); `--max-cost` replaces it ([the cost limit](console-commands.md#the-cost-limit-of-an-evaluation-run)) |
| `unmeasuredCaseCostInUSD` | number | `1.0` | the least a case whose child left no result is charged; the charge is the higher of it and the mean of the measured cases ([the whole cost](metrics-and-cost.md#the-whole-cost-of-an-evaluation-run)) |
| `confirmCostEstimate` | bool | `true` | a judged run started on a terminal (standard input a terminal) without `--yes` asks after printing its estimate; false never asks; a decline exits with `4` |

## Result files

`AgentEvalResultFilesService`, in the results folder; JSON pretty-printed with unescaped slashes and unicode.

| Run | Layout |
|---|---|
| eval-tools in this process | `<Y-m-d_His>-<model>-<scope>.json` (scope = the skill, else `case-<id>`, else `all`; no model = `default`) |
| eval-tools in child processes | folder `<Y-m-d_His>-<model>-<scope>/` with `<caseId>.json`, `<caseId>.rep<k>.json`, `_summary.json`; a folder name above 160 characters keeps its start and ends in a 12-character hash of the scope |
| another evaluation command | `<Y-m-d_His>-<model>-<name>.json` (e.g. eval-guard `…-guard-sentinel.json`) |
| eval-suite | folder `<Y-m-d_His>-suite[-<label>]/` with `<model>-<flavor>/<suite>-<caseId>.json`, `<model>-<flavor>/.result-<suite>-<caseId>.json` (the child's file while it runs), `<model>-<flavor>/_summary.json`, `_progress.json` while running, `_suite.json` at the end, and the operator's `STOP` |

Every case row of a measured run carries `runCosts` (`agentCostUsd`, `decisionModelCostUsd`, `simulatedOwnerCostUsd`,
`judgeCostUsd`, `otherCostUsd`, `chargedCostUsd`, `chargedCases`, `totalCostUsd`, `measuredCases`, `judgedCases`,
`casesWithoutUsageLog`; a case whose child left no result carries only its charge), a retried case's first attempt its
own; a summary carries their sum as `metrics.runCosts` and, when the cost limit was reached,
`metrics.notRunForBudget`. A case the limit left not run is a row with `notApplicableReason` `budgetReached`.

`calledTools` lists the names of the case's tool-call rows, not what they made. Each item of a picture set
(`generateImageSet`) appears as a `delegate` row (its arguments carry `itemOf: generateImageSet`) plus the item's own
`generateImages` call: a set of 12 pictures adds 12 of each, so never count `generateImages` entries as single
pictures; the set's figures are in its run-end summary (made and failed counts).

The retention sweep deletes entries whose name starts with a date older than 28 days
(`RUN_ENTRY_NAME_PATTERN`); it never touches a name it does not recognise or follows a symbolic link. An application
adds its own dated folders through `getRetainedFolderNamePatterns()`.

## Full class names

`DDD\Domain\AI\Entities\Evals\{AgentEvalFixture, AgentEvalCase, AgentEvalExpectation, AgentEvalRecordReference, AgentEvalRecordReferences, AgentEvalHarnessCosts, AgentEvalRestorePlan, AgentEvalDriftCheck, AgentEvalHarnessToolCall, AgentEvalStateAfterRunCheck, AgentEvalToolResultExtraction, AgentEvalPerformanceBudget, AgentEvalSimCase, AgentEvalJudgedCaseTexts, AgentEvalApplicabilityFacts, AgentEvalSuiteDefinition, AgentEvalEvictionFixture, AgentEvalPlanDynamicsSummary, AgentEvalCaseRowHeader, AgentEvalDriveAfterRunCheck, AgentEvalListedDriveFiles, AgentEvalImagesAfterRunCheck, AgentEvalImageFingerprint, AgentEvalFakeConnectionWorld, AgentEvalRunCosts, AgentEvalJudgedRunCostEstimate, AgentEvalHarnessPrompt}` ·
`DDD\Domain\AI\Entities\Evals\Guard\AgentEvalGuardCells` ·
`DDD\Domain\AI\Services\Eval\{AgentEvalRunnerService, AgentEvalJudgedRunService, AgentEvalSuitePlanService, AgentEvalResultFilesService, AgentEvalRunHooksService, AgentEvalHarnessPackagesProvider, AgentEvalHarnessPackagesService, AgentEvalDriveChecksService, AgentEvalImageChecksService, AgentEvalImageFingerprintsService, AgentEvalRunCostsService, AgentEvalSuiteRunCostSchemaService}` ·
`DDD\Symfony\Commands\Agents\Eval\AgentEvalCompactionTreeCaseFile` · `DDD\Symfony\Commands\Agents\DecisionFixtures\AgentDecisionFixture`

## The case's own workspace

Every case run (each repetition, each child process) gets a workspace key of its own,
`eval-<case>-r<repetition>-<runToken>` (lower case, `[a-z0-9-]`, the case part at most 60 characters; a `--repeat`
run tells each child its repetition with `--repetition`; a run that counts none has no `-r<repetition>` segment; the
random run token keeps every run apart). The runner puts it on the run
options and the conversation's run settings, so every WORKSPACE tool of the case (and of its sub-agents) receives it
as `AgentToolCallProvenance::$workspaceKey` and never touches the space's own workspace. Before the conversation is
assembled the runner calls `AgentEvalRunHooksService::prepareWorkspaceOfCase(scope, key, scratchFiles, reporter)`
(create it empty, write `scratchFiles`); at the end of the case — after the teardown, also when the run threw and for a
transient conversation — `cleanUpWorkspaceOfCase(key, reporter)`. Both default to nothing; the application that has
workspaces implements them. A module that keeps state per workspace (e.g. a drive whose own space is the workspace)
implements `AgentEvalWorkspaceParticipant` (tag `ai.agent_eval_workspace_participant`): the runner calls every
participant beside the two hooks (`AgentEvalWorkspaceParticipantsService`), so no application repeats that code.
A store that mounts further spaces (other drives) into a case's workspace mounts them read-only there; the case key
`writableMounts` names the ones that stay writable (e.g. a host space the eval world owns and the case's `restore`
resets). The runner copies the patterns onto the run options and the conversation's
`RunSettings::$writableMountNamePatterns` (delegation children inherit them); the store asks
`AgentToolCallProvenance::isMountWritableInEvalWorkspace($mountName, $spaceKey)` (patterns via
`getWritableMountNamePatterns()`; both empty / false outside a case's workspace). The package only carries the
patterns; the store enforces them, and the audience's write lock and the eval rule for real providers still apply.
A child process that does not end on its own (killed at its time ceiling, stopped, crashed) never reaches its case's
clean-up. So the parent gives every child the run token of its key (`--workspace-token`, internal, `[a-z0-9]` up to 32
characters; `AgentEvalRunOptions::$workspaceRunToken`, `AgentEvalRunnerService::buildWorkspaceRunToken()`) and, when
the child ended with a non-zero exit code or timed out, removes the workspace with the same key
(`AgentEvalRunnerService::cleanUpWorkspaceOfEndedChild()`: the participants and `cleanUpWorkspaceOfCase()`; idempotent,
never fails the run). `app:agent:eval-tools` does this for its parallel children (not with `--keepWorkspace`),
`app:agent:eval-suite` for its tools cases; `app:agent:eval-tiers` tears down each case's residue and workspace in a
`finally`, also after an error. `app:agent:eval-schedule-runs` approves the order of the eval schedule it creates with
`AgentScheduleApprovalsService::grantOrderByConsole()`, so its runs fire under approved orders.
`app:agent:eval-tools --keepWorkspace` keeps every case's workspace and the participants' state after the run (the
report names the key), for debugging. Report lines start with `workspace: `. A case whose expected tools are only READ and
WORKSPACE tools is a read case: it runs in parallel lanes and passes the read-only gate.

