# Knowledge check 0.50.3

Version: 0.50.3
Since: v0.50.2

## Changelog entries

- fix(evals): the picture check after a run (`expect.imagesAfterRun`) reads a picture with transparency twice: by its transparency and laid onto white (`AgentEvalImageChecksService::buildFingerprintReadings()`, answering the set `AgentEvalImageFingerprints`; `AgentEvalImageFingerprintsService::fingerprintBytes()` with `$isFlattenedOntoWhite`), the best pair of readings against the references counts (`AgentEvalImageFingerprints::findBestSimilarityWith()`; references cached as readings by `AgentEvalImageChecksService::getReferenceFingerprints()`). A logo on an opaque fill with transparent surroundings, e.g. a round emblem padded onto a transparent canvas to reach a slot's minimum size, had the outline of its fill as its ink and missed its opaque reference (0.48 and 0.73 against 0.78 in a host's scenarios; the same case reads 0.96 now). — `ddd-module-agents-observability-specialist` › references/evaluation-fixtures.md, the picture check after a run (`imagesAfterRun`: the second reading laid onto white, `AgentEvalImageFingerprintsService::flattenOntoWhite()`, the best pair of readings).
- fix(task-plan): a finished plan whose item is `blocked` with `requiresUserAction` is not retired while an owner step of the conversation is still open (`AIConversationTaskPlanRecordService::isTaskPlanWaitingForAnOpenOwnerStep()`, `TaskPlanItems::hasBlockedItemsAwaitingTheOwner()`, `AgentStepConfirmationsService::hasOpenStepsOfConversation()`). Before, the plan retired at the accepted final answer, the step click opened a turn by a signal (which reopens no finished plan), and `set_task_status` on the item that waited for the click answered "No task plan exists yet". — `ddd-module-agents-loop-specialist` › references/task-plan-and-long-tasks.md, the retirement of a finished plan (this pass: the hold is bounded by the step expiry `OwnerConsentSettings::$stepConfirmationOpenHours`, any open step counts, a failed lookup lets the plan retire, the two trace events).
- fix(evals): the owner's click of an evaluation run (`[[ownerStep:run]]` / `[[ownerStep:discard]]`) looks for the open step among every stored row of the conversation (`AgentEvalRunnerService::findMessagesShownToTheOwner()`, moved up from the judged run, which read the stored rows already), not only the rows in memory. The loop replaces the set in memory with the context tail past the compaction cover edge, and a tool call run in a child process writes its widget row only to the database, below rows written later; the click then answered `noStepShown` while the step stayed open. — `ddd-module-agents-observability-specialist` › references/evaluation-fixtures.md, `followUpPrompts` (the click looks among every stored row).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationTaskPlanRecordService::isTaskPlanWaitingForAnOpenOwnerStep()` | src/Domain/AI/Services/Conversations/Agent/AIConversationTaskPlanRecordService.php | .claude/skills/ddd-module-agents-loop-specialist/references/task-plan-and-long-tasks.md |
| `AgentEvalImageChecksService::buildFingerprintReadings()` | src/Domain/AI/Services/Eval/AgentEvalImageChecksService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalImageChecksService::getReferenceFingerprints()` | src/Domain/AI/Services/Eval/AgentEvalImageChecksService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalImageFingerprints` | src/Domain/AI/Entities/Evals/AgentEvalImageFingerprints.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalImageFingerprintsService::flattenOntoWhite()` | src/Domain/AI/Services/Eval/AgentEvalImageFingerprintsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentStepConfirmationsService::hasOpenStepsOfConversation()` | src/Domain/AI/Services/Conversations/Agent/AgentStepConfirmationsService.php | .claude/skills/ddd-module-agents-loop-specialist/references/task-plan-and-long-tasks.md |
| `TaskPlanItems::hasBlockedItemsAwaitingTheOwner()` | src/Domain/AI/Entities/Conversations/Agent/TaskPlanItems.php | .claude/skills/ddd-module-agents-loop-specialist/references/task-plan-and-long-tasks.md |

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that did not build the change, over `git diff v0.50.2` and the `## Unreleased` entries.

- Skills new or updated, their `description` triggers: no new skill, no description change. The observability skill
  already routes eval fixtures, picture checks and owner-step clicks ("an eval case is written or run"); the loop skill
  routes the task plan.
- References and READMEs updated: evaluation-fixtures.md and task-plan-and-long-tasks.md (with the change);
  task-plan-and-long-tasks.md (this pass: the bound of the hold, which steps count, fail-open, trace events).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here):
  `AgentEvalJudgedRunService::findMessagesShownToTheOwner()` moved up to `AgentEvalRunnerService` (protected, same
  signature; the judged run inherits it); no knowledge named the judged-run copy. `AgentEvalImageChecksService::getReferenceFingerprint()`
  stays (the first reading). No other package links the changed text.
- `ddd-standards` / untrusted input: no token, link, secret, env variable or setting. The picture decode keeps
  `RasterImageDecoder` / `SvgRasterizer`; `flattenOntoWhite()` composites an already decoded `Imagick`, no new sink.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "An eval's `imagesAfterRun` fails a round transparent logo at 0.5 against its opaque reference; how is a picture
    with transparency read?" → `ddd-module-agents-observability-specialist` (evaluation-fixtures.md, picture check).
  - "After the owner clicked Run, `set_task_status` answered 'No task plan exists yet'; when is a finished plan kept?"
    → `ddd-module-agents-loop-specialist` (task-plan-and-long-tasks.md, retirement).
  - "A scripted `[[ownerStep:run]]` fails with `noStepShown` although the step is open after a compaction" →
    `ddd-module-agents-observability-specialist` (evaluation-fixtures.md, `followUpPrompts`).

## Review findings

- (b) The plan hold cannot keep a plan alive forever: `AgentStepConfirmationsService::hasOpenStepsOfConversation()`
  counts a step only while `AgentStepConfirmation::isOpen()` (OPEN and not expired); every step gets `expiresAt` when
  stored (`stepConfirmationOpenHours`, at least 1 h; a bundle member takes the head's). After the expiry the plan
  retires at the next accepted final answer; until a next turn it stays active but finished (no run is driven by it).
  Note: any open step of the conversation holds the plan, not only the one the blocked item waits for; still bounded.
  Tests: `AIConversationTaskPlanRecordServiceRetirementWaitsForOwnerStepTest` (held, released, no lookup without a
  blocked item); no test drives an expired step through the hold (expiry is `isOpen()`'s).
- (c) The click's lookup is scoped to the conversation (`aiConversationId` in every page of
  `AIConversationMessagesService::findAllMessagesForConversationInOrder()`), keyset-paged by 100 and capped at
  `CONTEXT_MESSAGE_WINDOW` × `MAX_CONTEXT_WINDOWS` (5,000 rows, newest first), once per scripted click, evaluation
  path only (the judged run read the same rows per turn before). Bounded, not free: a full read of up to 5,000 rows per
  click.
- (d) No untrusted-content signal touched.
- (e) No object list on the public surface: the readings are the set `AgentEvalImageFingerprints`; the reference
  cache `AgentEvalImageChecksService::$referenceFingerprints` is a protected per-process map, never returned.
