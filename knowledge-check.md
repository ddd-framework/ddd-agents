# Knowledge check 0.22.5

Version: 0.22.5
Since: v0.22.4

## Changelog entries

- **Added: files pasted into the chat input** (`./chat`). — CHANGELOG.md (`## Unreleased`: optional
  `ConversationMessageInput.onFilesPasted`, forwarded as `onInputFilesPasted` by `ConversationView` and
  `AgentChatController`, hence `AgentChat`; type `PastedFiles`; office copies stay text; a pasted folder as a name in
  `unreadableNames`; without the prop a paste stays text only); web/README.md (`onInputFilesPasted` row of the
  `AgentChat` props); `ddd-module-agents-widgets-specialist` references/interaction-contracts.md ("Files pasted into the
  chat input"), its routing row and description trigger; web/public-api.json (`PastedFiles`).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `PastedFiles` (type, `./chat`) | web/src/chat/ConversationMessageInput/pasted-files.ts | web/README.md (`onInputFilesPasted`); interaction-contracts.md ("Files pasted into the chat input"); CHANGELOG.md |

New optional props of existing exports: `ConversationMessageInputProps.onFilesPasted`,
`ConversationViewProps.onInputFilesPasted`, `AgentChatControllerProps.onInputFilesPasted` (and through it
`AgentChatProps`). `readPastedFiles`, `isPasteOfFiles` and `PastedFilesClipboard` of `pasted-files.ts` are not exported
from an entry. No PHP class, config key, route, prompt or server message changed (`src/` untouched).

## Knowledge pass (a fresh session, not the one that built the change)

- Checked the diff `v0.22.4..HEAD` (pasted-files.ts and its spec, ConversationMessageInput.tsx and the paste spec, the
  forwarding in ConversationView, ConversationViewBody, AgentChatController, the chat entry, web/README.md,
  public-api.json) against the paste half of `@mgamadeus/ddd-admin-ui/files` (`fileIntake.ts`): the rule for a paste of
  files (`Files` among the types; `text/html` or `text/rtf` with non-blank plain text stays text), the ignored system
  names (`.DS_Store`, `Thumbs.db`, `desktop.ini`, `.localized`, `._*`) and the unreadable-folder probe are the same.
  The paste listener sits on the input element and calls `preventDefault()` first, so an admin UI file manager on the
  same page never takes a paste meant for the chat.
- Skills new or updated, their `description` triggers: `ddd-module-agents-widgets-specialist` (the chat's front-end
  skill) gains the trigger "the chat … takes pasted files (onInputFilesPasted)" (description 1021 characters, no
  unquoted space-hash; to fit, the opening sentence and two lists were shortened, no trigger dropped) and its
  interaction-contracts routing row names `onInputFilesPasted`, `PastedFiles`.
- References and READMEs updated in this pass: references/interaction-contracts.md, new section "Files pasted into the
  chat input" (the prop chain, `PastedFiles`, office copies, pasted folders, system files, the copy of the admin UI's
  rules, and that it reads `clipboardData.files` only: no folders, no limit). web/README.md and CHANGELOG.md agree with
  the code.
- Stale knowledge removed: none found (no doc said a paste of files is ignored or inserts a file name).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "A user pastes a screenshot with Cmd+V into the agent chat and nothing happens — how does our host get the
    picture as an attachment?" -> ddd-module-agents-widgets-specialist -> references/interaction-contracts.md ("Files
    pasted into the chat input") and web/README.md (`onInputFilesPasted`).
  - "Copying a range out of Excel into the chat now attaches a picture instead of the numbers — is that the package?"
    -> ddd-module-agents-widgets-specialist -> references/interaction-contracts.md (an office copy stays text;
    `isPasteOfFiles` shared with the admin UI).
- Findings and fixes: no skill routed the new prop (added to the widgets skill and its reference); the reader's scope
  (files only, no folders, no limit) was not written down (added).

## Open points

Not doc fixes, for the maintainer:
- `web/src/chat/ConversationMessageInput/pasted-files.ts:38` (same as admin-ui `src/files/fileIntake.ts:95`): the probe
  for a pasted folder only runs for a typeless file of size 0 or a multiple of 4096. A folder on APFS reports small
  sizes (multiples of 32), so a folder pasted on macOS may pass as a readable file and reach the host; not verified in
  a browser. Probing every typeless file (one byte) would cover it.
- `web/src/chat/ConversationMessageInput/pasted-files.ts:49`: reads `clipboardData.files` only, where the admin UI reads
  the items (`webkitGetAsEntry` first) and caps one intake at 1000 files. Where a browser hands over a folder entry
  on a paste, the admin UI reads the folder and the chat reports a name; documented, not aligned.
- Typecheck and `vitest run` in `web/` pass (278 files, 2523 tests); `ddd-knowledge-check release --since v0.22.4`
  passes.
