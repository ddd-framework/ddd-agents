# Knowledge check 0.22.3

Version: 0.22.3
Since: v0.22.2

## Changelog entries

- **Added: `copyFiles` with several targets under one consent step.** — CHANGELOG.md (`## Unreleased`: `copies`, the
  caps, one step over the targets that need a yes, the two new server messages, per-target results, the stored step
  carries only its targets; host step: translate the two keys); `ddd-module-agents-tools-specialist` SKILL.md (routing
  row "A file store module serves the file tools": `copies`, at most 10 targets, one result per target) and
  references/agent-files-and-connected-drives.md ("copyFiles" › "Several targets in one call (`copies`)");
  `ddd-module-agents-decisions-and-guards-specialist` references/owner-consent.md (the package's own step texts:
  `COPY_FILES_SEVERAL_TARGETS_LINE_MESSAGE`)
- **Fixed (evaluation, judged flavor): `expect.stateAfterRun` runs whole.** — CHANGELOG.md (host step: a judged case
  whose state check was not met fails now); `ddd-module-agents-observability-specialist` SKILL.md (routing row "Run a
  judged case") and references/evaluation-fixtures.md (order of the state check: the judged flavor runs the whole
  check, its failures stand in the row's `failures`)
- **Fixed (evaluation, judged flavor): scripted owner steps are left to the script.** — CHANGELOG.md (host steps: copy
  the `Driver.md` rule "A STEP THE TEST SCRIPT CLICKS"; a scripted click waits for a step, the driver's own clicks are
  dropped in such a case); `ddd-module-agents-observability-specialist` SKILL.md (routing row "Run a judged case"),
  references/evaluation-fixtures.md (`followUpPrompts` row and "Scripted owner steps in the judged flavor"),
  references/building-evaluation-in-the-host.md (`runSim()` row; `Driver.md` carries both rules);
  `config/app/AI/Prompts/AI/Agent/Evaluation/Driver.md` (the rule itself)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentDriveCopyOrder` (`$paths`, `$to`, `of()`, `toToolArgument()`) | src/Domain/AI/Entities/Drives/AgentDriveCopyOrder.php | agent-files-and-connected-drives.md "Several targets in one call" |
| `AgentDriveCopyOrders` (`toToolArguments()`) | src/Domain/AI/Entities/Drives/AgentDriveCopyOrders.php | agent-files-and-connected-drives.md; CHANGELOG.md |
| `AgentDriveCopyTargetResult` (`STATUS_*`, `$targetPath`, `$status`, `$copiedCount`, `$files`, `$refusedLines`, `$note`) | src/Domain/AI/Entities/Drives/AgentDriveCopyTargetResult.php | agent-files-and-connected-drives.md (the five statuses); CHANGELOG.md |
| `AgentDriveCopyTargetResults` (`countWithStatus()`, `countCopiedFiles()`) | src/Domain/AI/Entities/Drives/AgentDriveCopyTargetResults.php | agent-files-and-connected-drives.md |
| `AgentFileTransfersService::MAXIMUM_COPY_TARGETS` | src/Domain/AI/Services/Drives/AgentFileTransfersService.php | agent-files-and-connected-drives.md; CHANGELOG.md |
| `AgentFileTransferPlan::countPlannedEntries()`, `needsOwnerConsentOfTheTool()` | src/Domain/AI/Entities/Drives/AgentFileTransferPlan.php | agent-files-and-connected-drives.md (`needsOwnerConsentOfTheTool()`); `countPlannedEntries()` is the cap's count, an internal helper |
| `AgentDriveFileSaveRequestDto::$copies` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFileSaveRequestDto.php | agent-files-and-connected-drives.md; CHANGELOG.md |
| `AgentDriveFilesMcpResponseDto::$targets` | src/Presentation/Mcp/Client/Agents/Dtos/AgentDriveFilesMcpResponseDto.php | agent-files-and-connected-drives.md; CHANGELOG.md |
| `OwnerConsentStepTexts::COPY_FILES_SEVERAL_TARGETS_LINE_MESSAGE`, `COPY_FILES_SEVERAL_TARGETS_CONSEQUENCE_LINE_MESSAGE` | src/Domain/AI/Entities/Conversations/Agent/Decisions/OwnerConsent/StepTexts/OwnerConsentStepTexts.php | owner-consent.md; agent-files-and-connected-drives.md; i18n/server-messages.json |
| `AgentFilesMCPPackage::COPY_FILES_TARGET_LIST_ITEM`, `COPY_FILES_DEFAULT_AUDIENCE`, `buildWaitingTargetsText()` and the protected steps of `copyFilesToSeveralTargets()` | src/Presentation/Mcp/Client/Agents/AgentFilesMCPPackage.php | agent-files-and-connected-drives.md (item format, default audience, `buildWaitingTargetsText()`); the other protected helpers are internal |
| `AgentEvalSimCase::scriptsOwnerStepClicks()` | src/Domain/AI/Entities/Evals/AgentEvalSimCase.php | evaluation-fixtures.md "Scripted owner steps in the judged flavor" |
| `AgentEvalJudgedRunService::TRANSCRIPT_OWNER_STEP_OPEN_LEFT_TO_SCRIPT`, `OWNER_STEP_CLICK_IN_TEXT_PATTERN`, `isScriptedFollowUpDueNow()`, `isOwnerStepWaitingForClick()`, `removeOwnerStepClicksLeftToScript()`, `recordScriptedOwnerStepClicksNeverSent()` | src/Domain/AI/Services/Eval/AgentEvalJudgedRunService.php | evaluation-fixtures.md; building-evaluation-in-the-host.md (`runSim()` row) |
| `AgentEvalCaseRow::buildForJudgedRun()` parameter `$stateAfterRunFailures` | src/Domain/AI/Entities/Evals/AgentEvalCaseRow.php | evaluation-fixtures.md; CHANGELOG.md |

No config key, route or web export changed (`web/` untouched). Prompt file changed:
`config/app/AI/Prompts/AI/Agent/Evaluation/Driver.md` (one rule added). Two server-message keys added to
`i18n/server-messages.json`.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description changed (all ≤ 1024 characters);
  `ddd-module-agents-tools-specialist` routing row of the file tools names copyFiles into several folders with one
  owner step; `ddd-module-agents-observability-specialist` routing row "Run a judged case" names the `stateAfterRun`
  failure and the scripted click that waits for a step.
- References and READMEs updated in this pass: agent-files-and-connected-drives.md (an internal error while copying
  stops no other target; one while planning or in the save precheck still fails the whole call);
  building-evaluation-in-the-host.md (`runSim()` row: steps left to the script, dropped driver clicks, the scripted
  click waits, both `Driver.md` rules); evaluation-fixtures.md (`followUpPrompts` row points to the judged behaviour);
  CHANGELOG.md (host steps for the judged `stateAfterRun` failures and for the changed timing of scripted clicks; the
  "never stops the others" claim narrowed to planning refusals and copy failures). README.md and web/README.md need no
  change (no config, route or web change; the tool list there does not detail copyFiles).
- Stale knowledge removed: none found (the old "the judged flavor runs the cleanup half only" was already replaced).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "The agent should copy the same PDF into three customer spaces with one confirmation; how?" ->
    ddd-module-agents-tools-specialist -> references/agent-files-and-connected-drives.md ("Several targets in one call
    (`copies`)").
  - "After the owner clicks Run on a multi-target copy, are the targets that were already copied copied again?" ->
    ddd-module-agents-tools-specialist -> references/agent-files-and-connected-drives.md (the stored step carries only
    its targets).
  - "Our judged eval passes on the judge's PASS although `stateAfterRun` does not match; and after the update it fails"
    -> ddd-module-agents-observability-specialist -> references/evaluation-fixtures.md and CHANGELOG.md.
  - "In a judged case the simulated owner clicks the step before our scripted `[[ownerStep:run]]`; what do we change?"
    -> ddd-module-agents-observability-specialist -> references/evaluation-fixtures.md ("Scripted owner steps in the
    judged flavor") and building-evaluation-in-the-host.md (copy the `Driver.md` rule).
- Findings and fixes: each changelog entry checked against the code (`AgentFilesMCPPackage::copyFilesToSeveralTargets()`,
  `AgentEvalJudgedRunService::runSim()` loop, `AgentEvalToolsCommand::runJudgedCase()`); the changelog lacked explicit
  host steps for the judged `stateAfterRun` failures and the click timing (added); the reference and changelog
  overstated "a failing target never stops the others" (narrowed); `runSim()` row and the `followUpPrompts` row did not
  name the judged behaviour (added).

## Open points

Not doc fixes, for the maintainer:
- `copyFilesToSeveralTargets()` catches only `BadRequestException|ForbiddenException|NotFoundException` while planning
  and calls `findSaveRefusals()` outside any catch: an internal error of one target there fails the whole call (nothing
  copied yet, so no partial state).
- A consent target whose copy fails with an internal error releases the consent (`$hasSavedFileUnderConsent` counts
  only `copiedCount > 0`), while `markConsentUsed()` documents "or its outcome is unknown" as used.
- A consent refused under a mandate or not covered by a schedule's order is reported per target as `WAITING_FOR_OWNER`
  and, when other targets ran, with "When you call copyFiles again for them, pass exactly these targets".
- The double copy on the owner's click is prevented by narrowing `toolArguments` while the step is reserved; a typed yes
  instead of a click relies on the model re-calling with only the waiting targets (as the note asks). Duplicate
  identical orders in one `copies` are copied twice.
- `vendor/bin/phpunit` passes (1 warning, the known by-reference warning in
  `AdminAgentOversightTraitsRefuseByDefaultTest.php`); no integration run for this pass.
