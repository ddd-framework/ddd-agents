# Knowledge check 0.31.2

Version: 0.31.2
Since: v0.31.1

A patch release, two commits (`fix(consent): …`, `chore(deps): require mgamadeus/ddd ^3.63.0 …`): names of connected
drives with control, text-direction or invisible characters are shown escaped on every card line and refusal that
names them, and a new name with such a character is refused before any card. Built on Core's `UnsafeNameCharacters`
(`mgamadeus/ddd` 3.63.0; `composer.json` requires `^3.63.0`).

## Changelog entries

- **Changed (Composer): requires `mgamadeus/ddd` `^3.63.0`** — the changelog; `composer.json`.
- **Fixed: names with unsafe characters on the owner's card** — tools `references/agent-files-and-connected-drives.md`
  › "Names with unsafe characters" (shown escaped), `references/agent-connections.md` (the preview), decisions
  `references/owner-consent.md` (the consent lines); class documentation of `buildFileTargetLine()`,
  `applyFileConsentLines()`. The changelog names the re-shown steps on names with joiners (lines hash).
- **Fixed: a new name with such a character is refused before any card** — tools
  `references/agent-files-and-connected-drives.md` › "Names with unsafe characters" (new names refused); the tools
  skill's task table names `NAME_UNSAFE_CHARACTERS` and `AgentConnectionUnsafeNameException`.

## New symbols

- `AgentConnectionUnsafeNameException` (class, `$reasonCode`, `findForNewName()`, `findForNewPath()`) — tools skill
  task table and the reference section.
- `AgentConnectionOperationsService::requireNewNamesWithoutUnsafeCharacters()`,
  `AgentConnectionOperationsService::STEPS_CREATING_A_NAME` — the reference section.

Removed symbols: none.

## Knowledge pass (a fresh session, not the one that built the change)

Read the net diff `v0.31.1..HEAD` (16 files), the changelog entries, the reference section "Names with unsafe
characters", Core's `UnsafeNameCharacters` (vendor 3.63.0) and the new test against the code. Nothing blocks.

- **Escaping.** `buildFileTargetLine()` escapes the whole single-line target (account, label, drive, path);
  `applyFileConsentLines()` escapes item, folder description and new name, not the file's text; the consent action
  line escapes the label; `runDriveWrite()` and `createFile` escape their approval summary (the target line is
  appended after, escaped on its own, with its `\n` outside the escape); `buildStepPreview()` escapes
  `connectionName`, `driveName`, `folderPath` / `toFolderPath`, `newName`, the item's `name` and the batch names; the
  drive scope, release and step refusals that name an item, folder or the label are escaped. Every wrapped text is a
  single line, so the escape of C0 controls touches no intended line break. A clean line is returned byte-identical
  by `escapeUnsafeNameCharacters()` (a regex replace with no match).
- **New names.** The tools `createFile`, `renameFile`, `createGoogleDocument` check before resolving anything;
  `runOutwardStep()` calls `requireNewNamesWithoutUnsafeCharacters()` right after `requireUsableConnection()`, before
  the level, the stage guard, the card and any provider call. It checks the untrimmed `fileName` of `createFile`
  (no `stepKind`, CREATE) and of `STEPS_CREATING_A_NAME`, and every segment of `folderPath/name` of each
  `STEP_COPY_BATCH` part — stricter than execution, which trims. An approved request runs through `runOutwardStep()`
  again (`executeApproved()`), so the gate covers it. Execution checks again in `requireItemName()` (create folder,
  rename, upload, create document) and per copy part (`findForNewPath`, a refused line). `STEP_MOVE` takes no name
  (move or rename, never both); no mail-attachment-to-drive path exists in the package; a host's or drive module's
  step creating a name goes through `runOutwardStep()` and is covered as long as it uses the package's step kinds.
  `FILES:CREATE` (`createTextFile`) has no second check at execution, but is only reached through `runOutwardStep()`.
- **Exception.** `AgentConnectionUnsafeNameException` extends `AgentConnectionRefusedException`, `reasonCode`
  `NAME_UNSAFE_CHARACTERS` (Core's `REASON_CODE`); its message is Core's reason, which writes the name escaped and the
  characters as `U+202E` — no raw character. No `private`, `declare(strict_types=1)`.
- **Hash change.** The step hash (`getContentHash()`, the stored arguments) is unchanged. The lines hash of a step
  confirmation (`computeLinesHash()`: target key, target and consequence line) changes for a line naming a joiner or
  an unsafe character: a stored step on such a name is not run on the click but shown anew
  (`OwnerConsentsService::isClickedStepChanged()`). Was in the open points only as a display change; now in the
  changelog.
- **Public surface.** No application or persona names in code, docs, tests or commit messages.

Findings (not blocking):

- **Connection label still raw in places.** `AgentConnectionApprovalRequestsService::openRequest()` prefixes the
  stored approval summary with the raw `getLabel()` (the escaped target line below it names the label again), and the
  refusals of the mail, calendar, contacts and chat tools, the base package's boundary refusal, the connect flow and
  some drive refusals (`AgentConnectionDriveStepsService` "cannot do" / "no longer released",
  `AgentConnectionDriveReleasesService` "has no drive access" / "is no drive") write it raw. The label is
  `displayName` (owner input, max 100) or, on connect, the provider's account: Google's lower-cased e-mail address
  (Google's display name only without an address), Slack `"Slack " . teamName`, IMAP the owner-typed address. The
  owner's own account or owner input: lower risk than item names, which anyone who shares a file chooses.
- **File text and approval content.** The file's text on the create card stays raw on purpose; a text-direction
  character in it can reorder the rest of that rendered line (the folder named after it) unless the screen isolates
  the quote. `approvalContent` (the consequence line of steps without own consent lines, the approval request's
  content) keeps model-given references raw (`Move the item <reference> into the folder <reference>`, trash); a
  reference that is a path of a stored unsafe name would show raw there, while the step line and the preview show it
  escaped. Summaries and contents of steps built by drive modules (upload, copy batch, create folder) are theirs.
- **Tests.** The new test covers the target line, consent lines, preview, the gate order and the tool checks; no test
  pins a clean line byte-identical to its 0.31.1 output (it follows from the escape function).

## Runs

- phpunit: 9785 tests, 59268 assertions, 364 skipped, no failure (`AgentConnectionUnsafeNamesTest` 7 tests, 39
  assertions).
- `ddd-knowledge-check release --since v0.31.1 --dir .`: 3 new symbols (2 members of classes the tag had), 3 named,
  0 left out, 0 not named; consistency 6060 symbols and 243 links, 0 findings; the only complaint is the version
  (`composer.json` still 0.31.1 until the release bump).

## Open points

- Refusals and the approval request head that name the connection label raw (see findings): escape them in a later
  version, together with the mail, calendar and contacts summaries that name provider titles (event titles, contact
  names, mail subjects).
- `AgentConnectionFileTargetPlace::getPlaceNames()` (the evidence match against the agent's own text) stays raw on
  purpose: the agent's text carries the raw name.
- The joiners U+200C / U+200D are escaped on display (as in the drive packages): a card line of a name with an emoji
  sequence or a Persian joiner reads `<U+200D>` where it showed the joiner before.
