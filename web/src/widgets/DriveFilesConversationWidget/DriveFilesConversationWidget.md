---
name: DriveFiles
emitter: tool
summary: Files of a drive store as cards in the chat — name, type, size, date, a thumbnail; open, download and a link to the file's place in the drive screen for people with the right.
description: The file cards the tool showFiles writes. The block names a drive store and file references only (drive/812, at most 20) and an optional headline; the component reads the cards through the host's DriveFileCardsSource under the viewer's rights, so a block never carries a URL and a viewer without the right sees no file. Per file one row with a thumbnail or a type tile, the name, type · size · date (a folder shows its entries), a state chip when the store reports one, and the actions — open in a new tab (an office file opens its PDF twin of the same name, without one it only downloads; a click on the thumbnail, name or facts opens the same), download, and "show in the drive" through the card's openLink or the host's href builder. Expired card URLs are read again. Without a registered source the card says the drive is not connected.
---

# DriveFilesConversationWidget

## Description
Files the agent made or found, as cards the owner opens and downloads. The block is written by the tool
`showFiles` (backend `DriveFilesConversationWidget`); the component reads the cards through the
`DriveFileCardsSource` the host registers (`registerDriveFileCardsSource()`), under the viewer's rights. A reference the
viewer may not read is left out by the store; none readable shows "No file to show" (render report `empty`). Some of them not readable (removed since the card was shown, or not open to the viewer): the readable cards and a
line that counts the others (`drive-files-widget-removed`). A failed open or download reads the card again.

Per row: a thumbnail (images; the card's `thumbnailUrl`, else its `tileUrl`, so a HEIC or SVG picture with the store's pictures shows one; a failed thumbnail shows the type tile and is tried again after 2, 5 and 10 s — a busy drive answers 503 for a while —, `DRIVE_FILE_THUMBNAIL_RETRY_DELAYS_MS`; then the tile stays; a PDF or Office document shows its first page through `tileUrl`), without a picture the first lines of a text, code, CSV or Markdown file (`previewExcerpt`: plain text, at most 8 lines / 600 characters, `driveFileExcerptOf()`, `DRIVE_FILE_EXCERPT_MAX_LINES`, `DRIVE_FILE_EXCERPT_MAX_CHARACTERS`) as a text node in a small monospace block (test id `drive-files-widget-excerpt`; never markup, never Markdown), or a tile with the file type, a folder tile for folders,
the name, type · size · date (a folder: its number of entries), the store's state as a chip (still being checked,
blocked …) and the actions:
- **Open** in a new tab — files a browser shows itself (PDF, images, video, text). An office file (pptx, docx, xlsx …)
  opens its PDF twin from the same block (same folder, same name, `.pdf`); without one it only downloads.
- **Download** — the store's attachment URL.
- **Show in the drive** — the card's `openLink` when it is a path of this app (one that resolves to this origin) or a
  same-origin URL, else the source's `buildDriveScreenHref(card)`; hidden when neither gives a link. A link with a
  control character (tab, line feed, carriage return) is refused: the browser drops it and could leave the app.
  Opened through the host's `onNavigate`.
- **Open in the provider's drive** (a connected drive's file, `external/412`) — the card's `providerOpenLink`, only a
  plain https URL (`safeProviderOpenLink()`), opened in a new tab without opener (`noopener,noreferrer`), labelled
  "Open %name% in %provider%" with `providerName` (Google Drive), test id `drive-files-widget-open-at-provider`. The
  card's `placeLabel` (where it lies: connection and folder) is shown beside the facts as text
  (`drive-files-widget-place`).

**The tile, name and facts line are the preview.** A click on them (or Enter / Space: they are ONE button, named
"Preview <name>", test id `drive-files-widget-preview`) does exactly what the row's open button does — the store's
canvas when it registered an opener, the file viewer for a picture without one, else the new tab. A row that opens
nothing (a folder without a canvas, an office file without its PDF twin) has no preview button. Download and "show in
the drive" stay their own buttons beside it, never inside. Accessibility: its accessible name is a hidden "Preview" plus the visible name, its description the facts and state (`aria-labelledby` / `aria-describedby`, no `aria-label`); a failed open or download is an alert under the text, outside the button; the open button (eye or new tab) stays clickable but leaves the tab order (`tabIndex={-1}`), so a keyboard has one stop per row for the preview. Any `WidgetListRow` can do the same with
`primaryAction` (`{ onActivate, actionLabel, testId }`; an alert goes into its `note`, outside the button).

Card URLs are short-lived: the widget asks the source for a URL at every click and reads the block's cards again when
they had expired (`urlsExpireAt`), so thumbnails renew too.

States: loading (skeleton with the headline), failed (retry), not connected (no source registered), empty, the list.
A read that has not settled after `DRIVE_FILE_CARDS_READ_TIMEOUT_MS` (20 s) fails (`DRIVE_FILE_CARDS_READ_TIMED_OUT`):
the card shows the failed state with its retry, never the skeleton for ever.

**Source binding.** A source that needs something of the page to read (a host's store dispatch) implements
`useSourceBinding`, a hook the widget calls while it is mounted (`DriveFileCardsSourceBinding`, rendered before the
read). The card therefore reads wherever it renders — the chat, a canvas, the read-only view of a conversation (agent
inspect) — not only where the agent window is mounted. A host view of its own that reads through the source renders
`<DriveFileCardsSourceBinding source={readDriveFileCardsSource()} />`.

## Data structure — SELF-HYDRATING (store + references only)
```ts
interface DriveFilesPayload {
  store: string;          // the drive store's name — "drive"
  references: string[];   // file references, e.g. "drive/812", at most 20, in the order to show
  title?: string;         // a headline in the owner's language, at most 160 characters; OMIT → "N files from the drive"
  agentSpaceId?: number;  // the space the card was written in (the host's self-hydration key field)
}
```

```widget
{ "type": "DriveFiles", "store": "drive", "references": ["drive/812", "drive/813"], "title": "Kampagnen-Performance 2026" }
```

## When to use
- Written by the tool `showFiles` — the owner should open or download files you made or found. Call the tool with
  their paths; never paste a link or the file's content instead.
- Hand a deck over as pptx and pdf in one card: the pptx then opens as the PDF.

## Host setup
```ts
import { registerDriveFileCardsSource } from "@mgamadeus/ddd-agents";

registerDriveFileCardsSource({
  readFileCards: (request, signal) => …,          // the store's cards for the block (viewer's rights)
  readFileContent: (card, disposition) => …,      // { url, fileName? } — inline to open, attachment to download
  buildDriveScreenHref: (card) => …,              // optional: the drive screen link when the card has no openLink
});
```
A cloud drive host registers the source of `@mgamadeus/ddd-clouddrive/agents`.

A store that registered a canvas opener (`registerDriveFileCanvasOpener(store, opener)` with a canvas kind of
`registerCanvasKind`) opens its entries in the canvas beside the chat; without one a file opens in a new tab. A row
finds the opener by the block's `store` only; a file of the owner's message (`AttachedFiles`) finds it by its
reference (`driveFileStoreOfReference`: the source's own opener, else `registerDriveFileReferenceSource`, else a store's
declared `referenceSources`).
