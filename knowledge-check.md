# Knowledge check 0.14.2

Version: 0.14.2
Since: v0.14.1

## Changelog entries

- **Fixed: a clear explanation and the owner's yes now pass the owner-consent step of a connected-drive write** — .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md (Writes on a connected drive: consent lines, place, shown content); .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/owner-consent.md (Shown content; Step and consequence in the owner's terms)
- **Fixed: a shared drive is named by its own name** — .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md (Drive names)
- **Fixed: `external/<provider id>` is taken as that provider id** — .claude/skills/ddd-module-agents-tools-specialist/references/agent-files-and-connected-drives.md (references, step 1)
- **Added: `listConnections` says why a level is lower here** — .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md; .claude/skills/ddd-module-agents-specialist/references/admin-exports.md (`AgentConnectionSummary`)
- **Added: owner-consent fixtures can carry the `askOwner` widget** — .claude/skills/ddd-module-agents-observability-specialist/references/console-commands.md (`app:agent:decision-fixtures`); .claude/skills/ddd-module-agents-observability-specialist/references/evaluation-fixtures.md (decision fixture keys)

## New symbols

- Class `AgentConnectionFileTargetPlace` (with `describeFolder()`, `getPlaceNames()`) — agent-files-and-connected-drives.md, CHANGELOG.
- Methods `AgentConnectionOperationsService::applyFileConsentLines()`, `resolveFileTargetPlace()`,
  `findShownFileContentMessageIndex()`, `stripQuotationMarks()`; constants `CONSENT_FILE_TEXT_CHARACTERS`,
  `MAXIMUM_SHOWN_FILE_TEXT_CHARACTERS` — agent-files-and-connected-drives.md.
- Properties `AgentConnectionOperation::$consentStepLine`, `$consentConsequenceLine`, `$fileTargetPlace` —
  agent-files-and-connected-drives.md, owner-consent.md.
- `OwnerConsentDialogue::sortByMessageIndex()` (and its comparator `compareLinesByMessageIndex()`), the protected
  `OwnerConsentsService::addShownOwnerQuestionLine()` — owner-consent.md.
- `AgentConnectionDriveItem::isSharedDriveRoot()`, `AgentConnectionDriveRoot::hasGenericSharedDriveName()` and
  `GENERIC_SHARED_DRIVE_NAME`, `GoogleDriveWorkspaceClient::SHARED_DRIVE_ROOT_FILES_NAME` — agent-files-and-connected-drives.md.
- `AgentDriveStoresService::findProviderItemIdBehindReferencePrefix()` — agent-files-and-connected-drives.md, CHANGELOG.
- `AgentConnectionsService::explainLowerLevel()`, `AgentConnectionSummaryDto::$lowerLevelNote`, web type field
  `AgentConnectionSummary.lowerLevelNote` — agent-connections.md, admin-exports.md, CHANGELOG.
- Fixture keys `widgetQuestion`, `widgetOptions`, `shownContent: "widget"` of `app:agent:decision-fixtures` —
  console-commands.md, evaluation-fixtures.md, owner-consent.md.

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the 0.14.2 change: the `## Unreleased` entries and the four touched references
read against `git diff v0.14.1..HEAD` (one commit) and the code they name (`AgentConnectionOperationsService`,
`OwnerConsentsService`, `AgentConnectionsFilesMCPPackage`, `AgentConnectionsDriveToolsTrait`,
`AgentConnectionDriveReleasesService`, `GoogleDriveWorkspaceClient`, `AgentDecisionFixturesCommand`);
`ddd-knowledge-check check` and `release --since v0.14.1` run after the pass.

- Skills new or updated, their `description` triggers: no description changed. The descriptions of the tools,
  decisions-and-guards and observability skills already name connected drives, owner consent ("a write answers NOT
  DONE") and decision commands, and sit at the 1024-character limit; the new symptoms went into the routing tables
  of `ddd-module-agents-tools-specialist` (a drive write refused after a clear yes, a shared drive named `Drive`,
  `external/<provider id>`, `lowerLevelNote`) and `ddd-module-agents-decisions-and-guards-specialist` (NOT DONE after
  a clear explanation and a yes).
- References and READMEs updated: agent-files-and-connected-drives.md, owner-consent.md, console-commands.md,
  evaluation-fixtures.md, admin-exports.md.
- Stale knowledge removed: agent-files-and-connected-drives.md said every connected-drive write (createFile included)
  runs through `runDriveWrite()`; `createFile` checks its folder against the released folders itself and calls
  `runOutwardStep()` directly — corrected.
- Trigger questions:
  - "The owner explained and said yes, but createFile still answers NOT DONE" → tools › agent-files-and-connected-drives.md
    (consent lines, shown content); decisions › owner-consent.md.
  - "Our shared drive shows up as `Drive` in the connection screen" → tools › agent-files-and-connected-drives.md
    (Drive names: `drives.get`, the root check, the management view).
  - "The agent says someone must switch file access on, but it is set in the connection" → tools › agent-connections.md
    (`lowerLevelNote`, `explainLowerLevel()`).
  - "How do I write an owner-consent fixture where the owner picks an option of askOwner?" → observability ›
    console-commands.md / evaluation-fixtures.md.
- Findings and fixes:
  - agent-files-and-connected-drives.md: the consent lines of trash, rename and move spelled out; the properties the
    lines land on, the once-per-operation place, the 300 / 600 character constants and the matching rules of the shown
    content (lower case, whitespace, markdown and quotation marks ignored, newest row wins) named; `isSharedDriveRoot()`,
    the two `Drive` constants and the failure split of `drives.get` (a refusal keeps `Drive`, a transport failure fails
    the item read) named; the management view named as `resolveUnknownRootKinds()`; the `runDriveWrite()` statement
    corrected (above).
  - owner-consent.md: `addShownOwnerQuestionLine()`, `sortByMessageIndex()`, the consent-line properties and the widget
    fixture keys named.
  - console-commands.md: what `ownerMessage` is in a widget case and where the widget row lands.
  - evaluation-fixtures.md: the owner-consent decision fixture keys (missing before this change, now with the widget keys).
  - admin-exports.md: `AgentConnectionSummary.lowerLevelNote`.
- Open points:
  - A transport failure of the new `drives.get` read now fails `getDriveItem()` for a shared drive's top folder, where
    before only `files.get` was asked (code behaviour, documented; no change made).
  - `explainLowerLevel()` builds its text in English with the host's names of the visibility options only; the rest
    of the note is not translated (it is model-facing, as the other `listConnections` fields).
