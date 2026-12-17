---
name: FileSearchResults
emitter: tool
registeredBy: registerFileSearchResultsWidget
summary: The hits of a findFiles search with why each matched and where it lies, read with the viewer's rights; open, choose for the next message, search again.
description: Opt-in widget of `@mgamadeus/ddd-agents/admin/chat-widgets`: it renders only in a host that calls `registerFileSearchResultsWidget()`. The `findFiles` answer carries the ready block (with `hitsFromToolCallId`), which the model copies as it stands (never retyped from memory) after one short line. The widget reads the stored search of that call through the conversation client (`getConversationFileSearch`) with the viewer's rights, never from the block. One set per place (our drive, each connected root); nothing found, one hit, two to five hits with passage, more hits as the best three with "All n in the view" (the canvas `fileSearchResults`), mostly pictures as tiles. The head shows the query and "as of HH:MM"; "Search again" (`searchConversationFilesAgain`) refreshes it without a new message. Hits the viewer may not open are counted, never shown. A block without `hitsFromToolCallId` renders nothing.
---

# FileSearchResultsConversationWidget

## Description
The hits of one `findFiles` call, bound to the call: the block names the call, the widget reads its stored result.
A read that answers nothing within 15 s shows a failure with "Try again". The searched and skipped places are listed
under the hits; hits can be chosen and attached to the owner's next message. The canvas `fileSearchResults` (a canvas
kind registered by the same call, opened by this widget) shows the whole list with choosing. Backend side: skill
`ddd-module-agents-widgets-specialist` › `references/file-search-results.md`.

## Data structure
```ts
interface FileSearchResultsPayload {
  query: string;                       // the words searched, shown in the head
  title?: string;                      // an own headline
  display?: "inline" | "canvas";      // normally left out: the widget picks by the number of hits
  hitsFromToolCallId: string;          // the findFiles call whose stored result is shown
}
```

## Test ids
`file-search-results-widget` (root), `-title`, `-snapshot`, `-search-again`, `-live`, `-retry`, `-hidden`,
`-searched-places`, `-skipped-places`, `-next-steps`, `-all`, `-more`, `-attach`, `-option`.
