---
name: OwnerStepConfirmation
emitter: tool
summary: One stored step that waits for the owner's click — what it does, what follows, its state — with "Run" and "Discard".
description: Written by the consent step of a tool (never by the model) when `AI.ownerConsent.stepConfirmation.byButtonInChat` is on. The block names the stored step and the hash it was written for; the widget reads the step through the conversation client (`getStepConfirmation`) and shows its two lines (translated from their text keys), its state as a chip with a word, and once it ran the start of its result. "Run" runs exactly the step shown, with the hash of what was read; "Discard" says no. No chat message is sent: the server signals the conversation and the agent continues. A step that changed since is shown again with a notice and confirmed anew. Several steps of one turn the server bundled under this step show as one list with one Run and one Discard for all of them. A step the owner confirmed by a typed message in the chat (`confirmationChannel` `TYPED`, `AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms`) shows the line "Confirmed by your message in the chat" once it runs. Without the client functions the widget is one line that the step cannot be confirmed here.
---

# OwnerStepConfirmationConversationWidget

## Description
A compact surface: the step's target line (what it does) and its consequence line (what follows) beside a state chip,
the start of the result once it ran, and two buttons while it waits.

The lines come as text keys (`targetText`, `consequenceText`: an English template and its values); the widget
translates the template through the app's texts (`AgentsEnvironment.texts.translate(template, replacements)`) and shows
the English line the tool wrote (`targetLine`, `consequenceLine`) for a free line. The values and the result excerpt
are data, shown as written.

| State | Chip | Shown |
|---|---|---|
| `OPEN` | "Waiting for you" | "Run" (or the verb a preview names) and "Discard", in any reply of an open chat (also an older one after a reload) |
| `RUNNING` | "Running" | read again every 3 s until it ran |
| `EXECUTED` | "Done" | the start of the result |
| `FAILED` | "Failed" | the start of the failure |
| `DISCARDED` | "Discarded" | — |
| `EXPIRED` (or `OPEN` past `expiresAt`) | "Expired" | — |
| `SUPERSEDED` | "Replaced" | "A newer request replaced this step." |

"Run" sends the `contentHash` of the step as READ from the server (`executeStepConfirmation`); the block's own hash is
only compared. A stored hash that differs from the block's, or a run the server refuses with HTTP 400 (the step
changed), shows "This step changed meanwhile. Check it again before you run it." over the step as it stands now. A run
refused with 403 (no longer open) and every other failure reads the step again, so the chip tells why; a failed action
adds a line ("The step could not be run." / "The step could not be discarded."). A second click while an action runs
does nothing; after each action the step is read again. Not in an e-mail capture: there the buttons are left out.

The buttons follow the step as read from the SERVER, not the age of the message (`mayUseServerGuardedControls`): in the
chat of a conversation that is not closed (`inOpenChat`) they show while the step is `OPEN` and not past `expiresAt`,
also in an older reply the owner wrote past and after a reload — a step waits `openHours`. The click is checked by the
server (owner, OPEN, expiry, hash, compare-and-set). A read-only transcript, a closed conversation and voice captions
show no buttons. The agent may show the same waiting step again in a later reply (same id and hash): both cards act on
the one stored step, which runs once.

The widget reports `failed` (`INVALID_PROP`) and shows "This step cannot be confirmed here." when the block names no
step or hash, the chat names no conversation (`conversationId` of the widget callbacks), or the conversation client
has no `getStepConfirmation`. With `getStepConfirmation` but without `executeStepConfirmation` and
`discardStepConfirmation` it shows the step and, while it waits, the same line instead of the buttons.

## A bundle of steps
The server may bundle several steps of one turn under one widget (the same bundle key, e.g. drive writes into one
space; at most 25 steps per bundle): the block names the first step (the head), the later steps join it and write no
widget of their own. The read answers the head with `bundleSteps` (the steps in order, head first, each with its own
lines, state and result) and `bundleHash` (the hash of that list). With more than one step the widget shows:

- a header "%count% steps, run together with one click" in place of the target line (test id `-bundle-header`);
- the list of steps (`-bundle`, one `-bundle-step` each): the target line and the consequence line, translated like a
  single step's; once a step is no longer waiting, its own state chip (`-bundle-step-status`) and the start of its
  result or failure. Each step keeps its own outcome: one that failed does not stop the others;
- "Run all" (runs every step of the list as read) and "Discard" (discards every step). A step's preview kind does not
  rename the button of a bundle.

"Run" sends `bundleHash` beside the head's `contentHash` (`executeStepConfirmation(…, bundleHash)`). The server refuses
with HTTP 409 when the list changed since it was read (a step joined after the owner loaded it) and when a bundle of
several steps is clicked without the hash (a client that does not know bundles): nothing runs. The widget then reads the
step again and shows "The list changed meanwhile. Review it again before you run it." (`-bundle-changed`) over the list
as it stands now; the owner clicks again. It never runs on its own.

A server before bundles sends neither field: the mapping reads the step as a bundle of one (`bundleSteps` = the step,
`bundleHash` null) and the widget shows the single step as before. A binding of its own written before bundles keeps
compiling: the fields are optional, and an `executeStepConfirmation` that ignores the fourth argument still runs a
single step (a bundle of several steps then answers 409).

The phone line keeps one yes per step; bundles exist only in the chat with the run button.

## Preview of the step
A step may carry a typed picture of what it changes (`preview`: `AgentStepPreview`, a `kind` and its `data`), drawn
under the step's head by the body of its kind (`findStepPreviewBody(kind)`; a host adds kinds with
`registerStepPreviewBody`). A kind may also name the step's head (`findStepPreviewHeader(preview)`, a host adds one with
`registerStepPreviewHeader`, `StepPreviewHeader` / `StepPreviewHeaderReader`): its mark (the danger tone for a removal),
the account with the product mark (`CapabilityMark`) and what the step does ("Rename a file", "Copy 4 files"), in place
of the target line; the consequence line then stands under the body. A kind without a body, or data the body does not
read, leaves the two lines alone. Test ids of the head: `-head`, `-head-account`, `-head-title`.

The package draws `DRIVE_ITEM_CHANGE` (`DriveItemChangePreviewBody`), built by
`AgentConnectionDriveStepsService::buildStepPreview()` for every write on a connected drive from the step's arguments
and the item as read for the step (no read of its own):

| `data` field | Shown |
|---|---|
| `connectionName`, `provider` | the head's account line with the product mark ("Anna (Google)" · Drive) |
| `change` | the head: the change's title and icon ("Rename a file", "Move a folder", "Copy 4 files"): `CREATE_FILE`, `CREATE_FOLDER`, `UPLOAD`, `CREATE_DOCUMENT`, `REPLACE_CONTENT`, `RENAME`, `MOVE`, `TRASH` (marked destructive), `EDIT_DOC`, `EDIT_SLIDES`, `UPDATE_SHEET`, `APPEND_SHEET`, `COMMENT`, `REPLY`, `RESOLVE`, `COPY_BATCH` |
| `item` (`name`, `kind`, `mimeType`, `sizeBytes`, `modifiedAt`, `modifiedByName`, `webViewLink`) | the item tile: the kind's icon, the name, type · size · "Changed … by …" |
| `newName` | a rename: the old name struck, the new one under it |
| `driveName`, `folderPath`, `toFolderPath` | the folder line: from → to (a move), from (a trash), to (a new item, a copy), else where the item stays |
| `textExcerpt`, `commentExcerpt` | the start of a new text or of a comment (at most 600 / 300 characters), as plain text |
| `range`, `rows`, `rowCount` | a sheet write: the range and at most 20 × 10 cells, "and N more rows" |
| `itemCount`, `itemNames` | a batch copy: the first five names, "and N more items" |

The Run button takes the verb of the change (`findStepPreviewRunAction()`; a host names its own kinds with
`registerStepPreviewRunAction`): "Create" (a new file, folder or document), "Upload", "Rename", "Move", "Copy", and
"Move to the trash" in the danger tone with the warning icon, "Replace", "Save the change" (a document or presentation
edit), "Overwrite" and "Add the rows" (a sheet), "Comment", "Reply", "Resolve"; an unknown change keeps "Run".

Every value is data: shown as plain text, never as markdown or HTML, never loaded by the browser. Once the step ran
(`EXECUTED`, not a trash) the item's `webViewLink` (https only) is offered as "Open at the provider", a plain link in a
new tab.

The package draws `CHAT_POST` (`ChatPostPreviewBody`), built by `AgentConnectionChatPost::buildStepPreviewData()`: the
title names the channel ("Post into #support", or a reply in its thread), the body shows the whole text as plain text
(`-preview-text`; `-preview-text-cut` when the server had to cut a very long one) and the file names (`-preview-files`),
the button reads "Post". Its head sets `includesConsequence`, so the consequence line is left out.

Test ids of the body (`owner-step-confirmation-widget-preview…`): the root `-preview`,
`-preview-item` (the tile, or the list of a copy with `-preview-item-<index>` and `-preview-more`),
`-preview-item-name`, `-preview-item-facts`, `-preview-from` / `-preview-to` (old and new name of a rename; the
folders of a move, a trash, a new item), `-preview-place`, `-preview-excerpt`, `-preview-rows` (with `-rows-range`,
`-rows-row-<index>`, `-rows-more`), `-preview-open`.

## Data structure
```ts
interface OwnerStepConfirmationPayload {
  stepConfirmationId: number; // the stored step (`AgentStepConfirmation`), above 0
  contentHash: string;        // the hash of the stored call the tool wrote the block for
}
```

## App duty
Mount `AgentConversationStepConfirmationsTrait` in the controller of the chat (beside the reads and writes) when the
setting is on. `createAgentsHttpConversationClient` binds the three port functions to its routes
(`GET /{id}/stepConfirmations/{stepId}`, `POST …/execute` with `{ contentHash, bundleHash }`, `POST …/discard`); a
binding of its own implements `getStepConfirmation`, `executeStepConfirmation` (passing `bundleHash` on) and
`discardStepConfirmation` (`mapWireStepConfirmation` maps the answer, the bundle's steps and hash included). The server refuses a click of anyone but the conversation's owner.
