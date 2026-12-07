# Knowledge check 0.29.0

Version: 0.29.0
Since: v0.28.1

A minor release: the chat-window parts every host with an agent window built itself move into
`@mgamadeus/ddd-agents/chat` (model picker, context fill ring, side pane with its tabs, window panel, compact trace
view menu, attach button with host menu entries, drop and paste; the context breakdown dialog in `./admin`), and the
model change of a shown conversation gets a route of its own (`AgentConversationModelChangeTrait`).

## Changelog entries

- **The chat-window parts** — widgets skill, new references/chat-window-parts.md (each part: binding, props, gates,
  data, host points; the debug gate `canSeeAgentDebugParts`); the skill's task table and description name it. The
  observability skill's references/web-trace-exports.md lists `TraceViewModeMenu` beside `TraceViewModeSwitch`.
  `web/README.md` has the section "Chat-window parts (`/chat`)" and the port row of `changeConversationModel`.
- **The model change of a shown conversation** — widgets skill, chat-window-parts.md (section "Model picker": the
  route, the access hook that refuses by default, 404 / 400, the stored `aiModelNameOverride`, a host route at the
  same path wins); the entry skill's task table and references/installation.md (step 9, the chat controller) name the
  trait. The application fields of a picker entry (default flag, list prices, factor) are documented there and on
  `SelectableModel`.
- **Host step** — the CHANGELOG entry and chat-window-parts.md; no host duty becomes mandatory.

## New symbols

- PHP: `AgentConversationModelChangeTrait` (`changeAIConversationModel()`, protected
  `buildConversationModelChangedResponse()`, `throwForbiddenUnlessConversationModelChangeAllowed()`),
  `AIConversationModelChangePostRequestDto`, `AIConversationModelChangePostResponseDto` (DTOs: coverage exception).
- `./chat`: `AgentModelPicker`, `AgentContextFillRing`, `useLatestContextFill`, `contextFillOfComposition`,
  `LatestContextFill`, `canSeeAgentDebugPartsOfPolicy`, `resolveCanSeeAgentDebugParts`, `useAgentSidePaneContent`,
  `agentSidePaneTabsOf`, `agentSidePaneCountsOf`, `AgentSidePaneTabs`, `AgentSidePaneBody`, `AgentSidePaneContent`,
  `AgentSidePaneTab`, `AgentWindowSidePanel`, `AgentWindowSidePanelSearch`, `TraceViewModeMenu`,
  `ComposerAttachButton`, `ComposerAttachMenuItem`, `ComposerDropHint`, `useComposerFileDrop`, `useComposerFilePaste`,
  `dropCarriesFolder` (and the `…Props` types).
- `./admin`: `AgentContextDialog`, `AgentContextPanels`, `AgentContextView`.
- `./contract` / `./client`: `ConversationModelChange`, `WireConversationModelChangeResponse`,
  `AgentsConversationClient.changeConversationModel`, `AgentsConversation.modelName`, the optional `SelectableModel`
  fields, the HTTP option `hasModelChangeRoute`, the in-memory option `changesConversationModel`.

`ddd-knowledge-check release --since v0.28.1` on the working tree: coverage 41 new symbols, 29 named, 12 left out with
a reason, 0 not named; consistency 0 findings. Its version check passes once `composer.json` carries 0.29.0 (the
release bumps it).

## Knowledge pass (a fresh session, not the one that built the change)

Pending: to be done by a session that did not build the change, against `git diff v0.28.1..HEAD`, before the tag.
