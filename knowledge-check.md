# Knowledge check 0.50.0

Version: 0.50.0
Since: v0.49.0

## Changelog entries

- feat(eval): the drive check after a run (`expect.driveAfterRun`, `AgentEvalDriveAfterRunCheck`,
  `AgentEvalDrivePathExpectation(s)`, `AgentEvalDriveChecksService`). — `ddd-module-agents-observability-specialist` ›
  references/evaluation-fixtures.md: expect table (row `driveAfterRun`), section "The drive check after the run"
  (patterns, listed folders, `MAX_LISTED_FILES`, `AgentEvalListedDriveFiles`, the no-drive-store line, the failure
  sentence).
- feat(eval): the picture check after a run (`expect.imagesAfterRun`, `AgentEvalImagesAfterRunCheck`,
  `AgentEvalImageExpectation(s)`, `AgentEvalImageChecksService`, `AgentEvalImageFingerprint`,
  `AgentEvalImageFingerprintsService`). — evaluation-fixtures.md: expect table (row `imagesAfterRun`), section "The
  picture check after the run" (fingerprint, keys table, `DEFAULT_MIN_SIMILARITY`, SVG via `SvgRasterizer`, raster via
  `RasterImageDecoder`).
- Both checks before the state check's cleanup and a restore's revert, both flavors. — evaluation-fixtures.md, the
  "Order:" paragraph after the picture check (the three run options, the three runner methods).
- feat(eval): the FAKE connection world per case (`fakeConnectionWorld`, `AgentEvalFakeConnectionWorld`, attachments
  from `contentFile`, seed and reset). — evaluation-fixtures.md: case key table (row `fakeConnectionWorld`), section
  "The world of the FAKE connections" (keys, modes, seed and reset, the not-applicable case, the per-process seed, the
  path and size note).
- feat(eval): `scratchFiles[].contentFile` (`AgentEvalScratchFile::readContentFile()`). — evaluation-fixtures.md: case
  key table (row `scratchFiles`).
- `AgentEvalCase::getFakeConnectionWorld()`, `getDriveAfterRun()`, `getImagesAfterRun()`, `hasHarnessToolCalls()`. —
  evaluation-fixtures.md, the two check sections and the FAKE world section.
- feat(skills): `Agent.Storage` cleanup on the owner's request. — the agent skill itself,
  config/app/AI/Skills/Agent/Storage.md (its `decisionCriteria` now names "to clean up your files"); no developer skill
  teaches the agent's own storage rules, none needs a change.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentEvalCase::EXPECT_KEY_DRIVE_AFTER_RUN` | src/Domain/AI/Entities/Evals/AgentEvalCase.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalCase::EXPECT_KEY_IMAGES_AFTER_RUN` | src/Domain/AI/Entities/Evals/AgentEvalCase.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalCase::KEY_FAKE_CONNECTION_WORLD` | src/Domain/AI/Entities/Evals/AgentEvalCase.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalCase::getDriveAfterRun()` | src/Domain/AI/Entities/Evals/AgentEvalCase.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalCase::getFakeConnectionWorld()` | src/Domain/AI/Entities/Evals/AgentEvalCase.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalCase::getImagesAfterRun()` | src/Domain/AI/Entities/Evals/AgentEvalCase.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalDriveAfterRunCheck` | src/Domain/AI/Entities/Evals/AgentEvalDriveAfterRunCheck.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalDriveChecksService` | src/Domain/AI/Services/Eval/AgentEvalDriveChecksService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalDrivePathExpectation` | src/Domain/AI/Entities/Evals/AgentEvalDrivePathExpectation.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalDrivePathExpectations` | src/Domain/AI/Entities/Evals/AgentEvalDrivePathExpectations.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalFakeConnectionWorld` | src/Domain/AI/Entities/Evals/AgentEvalFakeConnectionWorld.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalImageChecksService` | src/Domain/AI/Services/Eval/AgentEvalImageChecksService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalImageExpectation` | src/Domain/AI/Entities/Evals/AgentEvalImageExpectation.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalImageExpectations` | src/Domain/AI/Entities/Evals/AgentEvalImageExpectations.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalImageFingerprint` | src/Domain/AI/Entities/Evals/AgentEvalImageFingerprint.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalImageFingerprintsService` | src/Domain/AI/Services/Eval/AgentEvalImageFingerprintsService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalImagesAfterRunCheck` | src/Domain/AI/Entities/Evals/AgentEvalImagesAfterRunCheck.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalListedDriveFiles` | src/Domain/AI/Entities/Evals/AgentEvalListedDriveFiles.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalRunOptions::$artifactCheckFailuresInsideRestore` | src/Domain/AI/Entities/Evals/AgentEvalRunOptions.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalRunOptions::$driveAfterRunCheckInsideRestore` | src/Domain/AI/Entities/Evals/AgentEvalRunOptions.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalRunOptions::$imagesAfterRunCheckInsideRestore` | src/Domain/AI/Entities/Evals/AgentEvalRunOptions.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalRunOptions::$isFakeConnectionWorldSeeded` | src/Domain/AI/Entities/Evals/AgentEvalRunOptions.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalRunnerService::evaluateArtifactChecksAfterRun()` | src/Domain/AI/Services/Eval/AgentEvalRunnerService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalRunnerService::evaluateArtifactChecksInsideRestore()` | src/Domain/AI/Services/Eval/AgentEvalRunnerService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalRunnerService::evaluateImagesAfterRun()` | src/Domain/AI/Services/Eval/AgentEvalRunnerService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalRunnerService::resetFakeConnectionWorldOfRun()` | src/Domain/AI/Services/Eval/AgentEvalRunnerService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalRunnerService::seedFakeConnectionWorldOfCase()` | src/Domain/AI/Services/Eval/AgentEvalRunnerService.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |
| `AgentEvalScratchFile::readContentFile()` | src/Domain/AI/Entities/Evals/AgentEvalScratchFile.php | .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description change;
  `ddd-module-agents-observability-specialist` already routes "eval fixtures (case keys, expect)" and "an eval case is
  written or run". The agent skill `Agent.Storage` widens its `decisionCriteria` to a cleanup request.
- References updated in this pass (evaluation-fixtures.md): `AgentEvalListedDriveFiles` named (the gate's only unnamed
  symbol); the no-drive-store line (`AgentEvalDriveChecksService::NO_DRIVE_STORE_FAILURE`) and a throwing listing as a
  failure line, not an `ERROR` row; the FAKE world reset also when the conversation's teardown throws; a note that a
  `contentFile` is an author path (absolute and `..` not refused) and the 25 MB attachment cap
  (`AgentEvalFakeConnectionWorld::MAX_CONTENT_FILE_BYTES`); "Full class names" lists the eight new classes.
- Stale knowledge removed: none found; the new keys extend tables, no sentence they replace. No package links here.
- `ddd-standards` / untrusted input: no token, link, secret, env variable or setting (the FAKE fixture is read through
  the existing `AI.agentConnections.adapters.FAKE.fixture` config key). Picture bytes go through Core's
  `RasterImageDecoder` / `SvgRasterizer`; reference files from the project directory are contained by `realpath`.
- Trigger questions:
  - "My eval case has the agent download partner logos into the drive; how do I assert afterwards that `out/*.png`
    exists, that the stored logo is really the partner's, and that nothing stays in `.agent/`?" →
    `ddd-module-agents-observability-specialist` (evaluation-fixtures.md, the drive and the picture check).
  - "An eval case needs its own inbox (a partner mail with a ZIP and a spreadsheet attached) without growing the shared
    FAKE fixture; where do I put it?" → `ddd-module-agents-observability-specialist` (evaluation-fixtures.md, "The world
    of the FAKE connections").

## Review findings

- (a) holds for a harness: `AgentEvalFakeConnectionWorld::resolveAttachmentContentFiles()`
  (src/Domain/AI/Entities/Evals/AgentEvalFakeConnectionWorld.php:144-168) and `AgentEvalScratchFile::readContentFile()`
  (src/Domain/AI/Entities/Evals/AgentEvalScratchFile.php:61-69) accept absolute paths and `..`; only the case author
  (fixture files read by console commands, no HTTP path builds a case) controls them, so it is no privilege boundary.
  Attachments are capped at 25 MB each (checked with `filesize()` before the read); the world file and a scratch
  `contentFile` have no cap. The picture check's project references are contained by `realpath`
  (AgentEvalImageChecksService.php:122-123). Documented, not changed.
- (b) holds: deterministic — `runWithRestore()` (via `runCase()`) runs the artifact checks, then the state check, inside the bracket
  before the revert (AgentEvalRunnerService.php:659-660); without `restore` the command runs them first in
  `evaluateStateAfterRunOfCase()` (src/Symfony/Commands/Agents/AgentEvalToolsCommand.php:684-688), before the state
  check's cleanup, the workspace erase in the `finally` comes later. Judged — `runSimWithRestore()` the same
  (AgentEvalJudgedRunService.php:278-279); `runSim()` through the command's `evaluateStateAfterRunOfCase()` (:740).
  `$cleanupOnly` skips them (no caller passes it in the package). No test asserts the order.
- (c) fixed in this pass: `tearDownResidueOfRun()` reset the FAKE world after `tearDownResidueOfConversation()`, so a
  throwing conversation teardown (DB, host hook) left the case's world for the next case in the process; the reset now
  sits in a `finally` (AgentEvalRunnerService.php `tearDownResidueOfRun()`). Both flavors and `app:agent:eval-tiers`
  call the teardown in a `finally`; a world that fails to build is never seeded (`seed()` after `buildWorld()`).
  `app:agent:eval-selection` calls `run()` without the teardown but its prompt-only case carries no world.
- (e) holds: a host without a drive store gets `driveAfterRun: no drive store is installed, nothing can be listed`
  (AgentEvalDriveChecksService.php:48-50); any other listing throw is caught into one failure line
  (AgentEvalRunnerService.php `evaluateArtifactChecksAfterRun()`); a picture that cannot be read (no drive store, no
  file source) is one line per picture (AgentEvalImageChecksService.php, `evaluateImage()`).
- (d) BLOCKING: the commit title names "signal turns keep the reply language", but the diff since v0.49.0 holds no
  reply-language code, no test and no changelog entry. Current behaviour: an injected signal row is `AUTHOR_AGENT`, so
  `AIConversation::getAppliedReplyLanguageDecision()` (src/Domain/AI/Entities/Conversations/AIConversation.php:3562-3574)
  still matches the previous owner row and the language is kept de facto; a real owner text re-runs the decision
  (`AgentReplyLanguageDecisionsService::buildRequestInput()`, src/Domain/AI/Services/Conversations/Agent/AgentReplyLanguageDecisionsService.php:47-80).
  An owner-authored row without words (a click, a form submit: `AUTHOR_USER`, not `MESSAGE_TEXT`) gets no decision
  and does not match the stored one, so it falls to the configured chain (`resolveUserLanguageCode()`) — the case the
  title probably meant. Either the change was lost in the ingest, or the title over-claims; resolve before the tag.
