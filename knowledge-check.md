# Knowledge check 2.13.0

Version: 2.13.0
Since: v2.12.0

## Changelog entries

- **Floors unchanged:** `mgamadeus/ddd` `^4.4`, `mgamadeus/ddd-ai` `^4.4`. Core's document text extraction is used once the installed Core has it (mgamadeus/ddd 4.5 on); no floor raise for it in this release. — CHANGELOG › Unreleased › "Host / operator"; `composer.json` require
- **No schema step, no new setting, right, route, cron or command.** The match fields of `AgentDriveFile` are no columns; the goals keep riding the `runSettings` JSON column. — CHANGELOG › Unreleased › "Host / operator"; `ddd-module-agents-tools-specialist` › `references/agent-files-and-connected-drives.md` (match fields are value-object fields, no columns)
- **No breaking change.** No public or protected signature changed; the additions are new methods, properties and constants, and one new basic question on `ConversationSignalSource` with its default in `ConversationSignalSourceDefaultAnswers` (every signal source enum uses that trait; the registry refuses one without it). Behaviour a host may notice: - a host that overrides the own readers of `AgentDocumentTextExtractionService` (`extractWordText()`, `readSheetText()`, `extractPdfText()`, …) returns false from `isCoreDocumentTextExtractionUsed()` before it installs mgamadeus/ddd 4.5, or its overrides stop being called for every document but a mail; - `generateImageSet` with a `folder` that already holds a file of one of its names (case ignored) is refused before anything is painted; `generateImages` / `generateImageSet` into a named folder without an output format store png; - every write of an `AIConversation` that includes `runSettings` reads the stored column once first (keeps newer goals); `optimisationGoalsSetAt` now carries microseconds (older values compare correctly); - a store with a content index (mgamadeus/ddd-clouddrive with the drive service's content search) shows the matched passage on `findFiles` hits; nothing to configure here. — CHANGELOG › Unreleased › "Host / operator"; `ddd-module-agents-tools-specialist` › SKILL.md (`isCoreDocumentTextExtractionUsed()`), `references/image-generation.md` (taken names, png); `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (read before write, microseconds); `ddd-module-agents-widgets-specialist` › `references/signal-sources.md` (the new basic question)
- **Web:** no API change; `useConversationOptimisationGoals` and `useConversationHistory` drop late answers of a view no longer shown, and `isLoading` of the goals hook no longer stays true after a switch away during a change. — CHANGELOG › Unreleased › "Host / operator"; `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (the hook); `ddd-module-agents-specialist` › `references/agent-space-anchors.md` (`useConversationHistory()`)
- **feat: a signal source may keep each text while it waits.** New basic question `ConversationSignalSource::keepsEachTextWhileWaiting()` (default false in `ConversationSignalSourceDefaultAnswers`): while a turn runs, a waiting row of such a source takes a new signal only when its text is the same (`AIConversationMessagesService::mergesOnlyIdenticalTextOfSignal()`); each different text stays its own row. Before, every source a running turn picks up kept only the newest text, so a second fact of the same source replaced the first before the model read it (two locked file versions of mgamadeus/ddd-clouddrive: the first note was lost and noted again on the next feed page). An enum that uses the trait gets the default; nothing changes for existing sources. — `ddd-module-agents-widgets-specialist` › `references/signal-sources.md` (the basic questions table and the paragraph after it)
- **feat: findFiles shows how a content search found a file.** A hit carries `AgentDriveFile::$matchedBy`, `$matchedPassage` and `$matchedPage` (set by a store with a content index, ddd-clouddrive with the drive service's content search); its line ends `matched by meaning, p. 3: "…"` / `words found: "…"` (`AgentDriveFile::buildMatchLine()`, shortened, quoted as data). The tool's description says words also search the text by meaning. Nothing for hosts to do. — `ddd-module-agents-tools-specialist` › `references/agent-files-and-connected-drives.md` › "How a content search found a file" (and the `AgentDriveFindRequest` row)
- **refactor: document text is read by Core where Core has it.** `AgentDocumentTextExtractionService` hands every document but a mail to Core's `DocumentTextExtractionService` (mgamadeus/ddd 4.5 on) with the limits of `AI.documents`; same result, same cache key, public and protected signatures unchanged. With an older Core, or a host whose `isCoreDocumentTextExtractionUsed()` returns false (a host that overrides the own readers such as `extractWordText()`), the own readers run as before. The Core floor is raised at a later release. — `ddd-module-agents-tools-specialist` › SKILL.md (Agent.Files, document text; links `ddd-untrusted-input-specialist` › Document text); CHANGELOG › Unreleased › "Host / operator" (hosts overriding the readers)
- **fix: a picture set's contact sheet is bound to the turn its end opens.** The tiles stayed in the worker when the resume of the set's end opened no turn there and could open a much later turn of the parent. Whatever the turn the set's end opens does not take is dropped right after the resume, and a set run that breaks off keeps no tiles (`AgentToolRunSetsService::dropContactSheetOfSet()`). — `ddd-module-agents-tools-specialist` › `references/image-generation.md` (the sheet bound to one turn)
- **fix: the release path marks a replayed signal only while its text is the one it replayed.** `AIConversationMessagesService::markSignalHandedOverByAReplayRowUnlessItsTextChanged()` (compare and set on the loaded text and on the row still waiting) replaces the unconditional mark in `AIConversationTurnSignalsService::replaySignalsThatArrivedAfterTheLastModelCall()`: a text an injection merged in after the load is no longer lost; the row stays waiting and the turn re-fires for it. — `ddd-module-agents-context-specialist` › `references/prompt-cache-and-stable-prefix.md` (the signal-replay row of the cache table)
- **fix: the paths a picture set announces at its start hold.** A named folder's pictures are asked for as `AgentImageGenerationService::PICTURE_EXTENSION_IN_NAMED_FOLDER` (png) when the call names no format, and a set whose folder already holds one of its names is refused before anything is painted, naming those files (`AgentImageGenerationMCPPackage::findTakenPictureNamesOfSet()`); no picture gets ` (2)` silently any more. — `ddd-module-agents-tools-specialist` › `references/image-generation.md` › "A set's folder"; the skill text `config/app/AI/Skills/Agent/ImageGeneration.md`
- **fix: a goals change during a running turn is no longer written back.** The goals are written alone (the three goal keys of the stored run settings, one atomic JSON update on MariaDB and PostgreSQL), and every write of the whole run settings (a turn start) keeps goals stored after its copy was loaded (`RunSettings::takeNewerOptimisationGoalsFrom()`, `DBAIConversation::keepNewerStoredOptimisationGoals()`; the newer `optimisationGoalsSetAt` wins, now with microseconds). — `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (where the goals live)
- **fix(web): `useConversationOptimisationGoals` drops a change's answer that arrives after another conversation is shown** (it stored the old conversation's goals as the shown one's); its `isLoading` no longer stays true when the view switches to no conversation while a change runs. — `ddd-module-agents-autonomy-specialist` › `references/optimisation-goals.md` (the hook `useConversationOptimisationGoals`; no API change)
- **fix(web): `useConversationHistory` no longer flashes an empty history on a filter switch A → B → A before B answered**: the rows of the filter that answered last stay (shown only while it is the current filter), B's late answer is dropped. — `ddd-module-agents-specialist` › `references/agent-space-anchors.md` (`useConversationHistory()`; no API change)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationMessagesService::markSignalHandedOverByAReplayRowUnlessItsTextChanged()` | src/Domain/AI/Services/Conversations/AIConversationMessagesService.php | .claude/skills/ddd-module-agents-context-specialist/references/prompt-cache-and-stable-prefix.md |
| `AIConversationMessagesService::mergesOnlyIdenticalTextOfSignal()` | src/Domain/AI/Services/Conversations/AIConversationMessagesService.php | .claude/skills/ddd-module-agents-widgets-specialist/references/signal-sources.md |
| `AgentDriveFile::$matchedBy` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::$matchedPage` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::$matchedPassage` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::MATCHED_BY_MEANING` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::MATCHED_BY_NAME` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::MATCHED_BY_WORDS` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::MAX_MATCHED_PASSAGE_LINE_CHARACTERS` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentDriveFile::buildMatchLine()` | src/Domain/AI/Entities/Drives/AgentDriveFile.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md |
| `AgentImageGenerationMCPPackage::TAKEN_NAMES_MAX_PAGES` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationMCPPackage::buildTakenPictureNamesRefusal()` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationMCPPackage::findPlannedPictureNamesAmongFiles()` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationMCPPackage::findTakenPictureNamesOfSet()` | src/Presentation/Mcp/Client/Agents/AgentImageGenerationMCPPackage.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `AgentImageGenerationService::PICTURE_EXTENSION_IN_NAMED_FOLDER` | src/Domain/AI/Services/Files/AgentImageGenerationService.php | .claude/skills/ddd-module-agents-tools-specialist/references/image-generation.md |
| `ConversationSignalSource::keepsEachTextWhileWaiting()` | src/Domain/AI/Entities/Conversations/SignalSources/ConversationSignalSource.php | .claude/skills/ddd-module-agents-widgets-specialist/references/signal-sources.md |
| `ConversationSignalSourceDefaultAnswers::keepsEachTextWhileWaiting()` | src/Domain/AI/Entities/Conversations/SignalSources/ConversationSignalSourceDefaultAnswers.php | .claude/skills/ddd-module-agents-widgets-specialist/references/signal-sources.md |
| `RunSettings::takeNewerOptimisationGoalsFrom()` | src/Domain/AI/Entities/Conversations/Messages/RunSettings.php | .claude/skills/ddd-module-agents-autonomy-specialist/references/optimisation-goals.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v2.12.0..HEAD` (through 04adc25a and this pass's
commit), `## Unreleased`, the ten skills, their references, README.md and web/README.md.

- **Version:** 2.13.0, not 2.12.1: 04adc25a is a feature (new public `AgentDriveFile::$matchedBy`, `$matchedPassage`,
  `$matchedPage`, `buildMatchLine()`, the `MATCHED_BY_*` constants; `findFiles` shows the passage), and a picture set
  gains a refusal. The rest are fixes and one refactor.
- **Code against docs (checked):** each changelog entry maps to the reference named above; `ddd-knowledge-check`: 18
  new symbols, 18 named, none left out.
- **Signatures:** no public or protected method of a class the tag had changed its signature or was removed (no removed
  `function` / `const` / property line in `git diff v2.12.0..HEAD -- src`); `markSignalsHandedOverByAReplayRow()` stays
  (still used by the hand-over). Additions only.
- **Code finding, fixed in this pass (blocking for ddd-clouddrive's `DRIVE_VERSION_LOCKED`):** a source a running
  turn picks up kept only the newest text in its waiting row, so a second locked version of one conversation replaced
  the first one's note before the model read it (first version never told; its marker gone, so the next feed page
  noted it again and replaced the second). Proven against MariaDB and PostgreSQL with ddd-clouddrive's
  `DriveAgentVersionLocksService` and a live run claim. New basic question
  `ConversationSignalSource::keepsEachTextWhileWaiting()` (default false), read by
  `AIConversationMessagesService::mergesOnlyIdenticalTextOfSignal()`; ddd-clouddrive answers true for
  `DRIVE_VERSION_LOCKED` (`SignalSourceKeepsEachTextWhileWaitingTest`).
- **Code findings, fixed in this pass:** the doc comment of `AgentDriveFile::ABOVE_SCAN_LIMIT_STATE_TEXT` had slid
  above the new `MATCHED_BY_MEANING` (two docblocks on one constant, none on the other); `useConversationOptimisationGoals`
  kept `isLoading` true when the view switched to no conversation while a change ran (the change's answer no longer
  resets it after a switch): the effect now resets it on every switch (new vitest case, red before the fix).
- **Code reviewed, no finding:** the compare-and-set replay mark (same null and text handling as
  `markSignalReadUnlessItsTextChanged()`; an unmarked row stays WAITING in memory, `markLoadedWaitingSignalsRead()` then
  reports it and the turn re-fires); the goals' atomic JSON write and the read before every write of the column (run on
  MariaDB and PostgreSQL by `AgentOptimisationGoalsDatabaseTest`); the taken-names refusal (files only, case ignored,
  an unreadable folder is not checked); the png default only for a named folder without format (the set DTO has no
  format); `buildMatchLine()` escapes the foreign passage with `UnsafeNameCharacters` and quotes it as data. Core's
  `DocumentTextExtractionSettings` / `DocumentText` fields match the copy in `buildCoreDocumentTextExtractionSettings()`
  and `buildAgentDocumentTextFromCore()` (Core main; with the `^4.4` floor the delegation stays dormant until Core 4.5).
- **ddd-standards / untrusted input:** no token, HMAC, secret, env variable or setting added; the passage is foreign
  text escaped for the model line; document bytes go to Core's extraction service or the own isolated readers.
- **Code rules:** no `private` / `final`; `declare(strict_types=1)` in the new test files.
- Skills new or updated, their `description` triggers: no description changed (widgets already routes "declaring a
  signal source") (all ten at 1,011–1,024 characters,
  quoted, no space-hash). The entries route through existing triggers: tools (`findFiles`, `generateImageSet`, "where
  generated images land", "wiring a file store"), autonomy ("optimise cost or speed"), context ("cached tokens drop to
  zero"), the main skill (agent spaces, history filter). No new skill.
- References and READMEs updated: signal-sources.md (this pass: `keepsEachTextWhileWaiting()`), agent-files-and-connected-drives.md, image-generation.md, the tools SKILL.md body
  (document text via Core), optimisation-goals.md, prompt-cache-and-stable-prefix.md, the skill text
  `Agent/ImageGeneration.md`; CHANGELOG.md (Host / operator part added in this pass).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): image-generation.md no
  longer says a taken name gets ` (2)` from the sink as the rule; the version mark of the microseconds of
  `optimisationGoalsSetAt` set to 2.13.0 (was 2.12.1) in `RunSettings` and optimisation-goals.md.
  mgamadeus/ddd-clouddrive sets the match fields (its own pass; its floor on this package moves to `^2.13`).
- Version fields of the release: `composer.json` `version`, `web/package.json` `version`, the SKILL.md
  `metadata.version` of the changed skills.

## Trigger questions

| Question | Skill picked |
|---|---|
| "findFiles found a contract by meaning: how does the agent see which passage and page matched?" | `ddd-module-agents-tools-specialist` (`findFiles` → agent-files-and-connected-drives.md › How a content search found a file) |
| "Our file store has a content index: which fields of a hit carry the passage?" | `ddd-module-agents-tools-specialist` ("wiring a file store" → agent-files-and-connected-drives.md: `AgentDriveFile::$matchedBy`, `$matchedPassage`, `$matchedPage`) |
| "We override extractWordText() in our app; will Core 4.5 bypass it?" | `ddd-module-agents-tools-specialist` (Agent.Files documents → SKILL.md: `isCoreDocumentTextExtractionUsed()`) |
| "A picture set's images got ' (2)' and the document points at the wrong files." | `ddd-module-agents-tools-specialist` ("where generated images land" → image-generation.md › A set's folder: taken names refused) |
| "An old contact sheet opened a later turn of the parent conversation." | `ddd-module-agents-tools-specialist` (`generateImageSet` → image-generation.md: `dropContactSheetOfSet()`) |
| "A goals change made during a running turn was reverted when the turn ended." | `ddd-module-agents-autonomy-specialist` ("optimise cost or speed" → optimisation-goals.md: atomic write, `takeNewerOptimisationGoalsFrom()`) |
| "A sub-agent's end merged into a waiting signal never reached the model." | `ddd-module-agents-context-specialist` (signals, "cached tokens drop to zero" → prompt-cache-and-stable-prefix.md: `markSignalHandedOverByAReplayRowUnlessItsTextChanged()`) |
| "Two signals of my host's source arrive while a turn runs and the model only sees the second one." | `ddd-module-agents-widgets-specialist` ("declaring a signal source" → signal-sources.md: `keepsEachTextWhileWaiting()`) |
| "The conversation list flashes empty when I switch the space filter back and forth." | `ddd-module-agents-specialist` (agent spaces, history filter → agent-space-anchors.md: `useConversationHistory()`) |
