# Chat-window parts a host binds (`@mgamadeus/ddd-agents/chat`)

**Reader:** host developer

Contents: the debug gate · model picker · context fill · side pane · panel at the start of the window · compact trace view menu · composer attachments

The parts around the chat that every host with an agent window needs and would otherwise build itself: the model
picker, the context fill of the composer with its breakdown dialog, the side pane beside the chat, the panel at the
start of the window, the compact trace view menu and the composer's attach button with drop and paste. They draw with
the package's own components and `--agents-*` roles (no `@mgamadeus/ddd-admin-ui` in `./chat`); only the context
breakdown, which stands on the admin panels, is in `./admin`. Texts are package text keys (`src/i18n-keys.json`) and go
through the host's `AgentsEnvironment.texts.translate`; texts a host hands in (a panel title, a menu entry of its own)
are shown as they come. Every icon has a prop or a slot; the defaults are package icon names.

## The debug gate

The context ring, the context breakdown and the context tab of the side pane are debug parts. Their gate is
`canSeeAgentDebugParts` (a prop of each part), and its default is the rule of the Verbose trace view: the
conversation's `traceViewPolicy` (`AgentsConversation.traceViewPolicy`, from the host's `AgentTraceViewPolicyService`)
allows DEBUG. `canSeeAgentDebugPartsOfPolicy(policy)` is that rule, `resolveCanSeeAgentDebugParts(answer, policy)`
lets the host's answer win; no answer and no policy refuses. The server holds the lock in any case: the composition
read (`GET …/{id}/messages/{messageId}/contextComposition`, `AgentConversationTraceTrait`) is a DEBUG read.

## Model picker — `AgentModelPicker`

```tsx
const client = createAgentsHttpConversationClient({ baseUrl, hasSelectableModelsRoute: true, hasModelChangeRoute: true });
<AgentModelPicker conversationId={conversationId} newConversationModelName={pick} onNewConversationModelChange={setPick}
  isPickAllowed={writesAllowed} onConversationModelChanged={refetchConversation} />
```

| Prop | What |
|---|---|
| `conversationId` | the shown conversation; null for a new one, whose pick the host keeps and sends with the start (`model` of `startConversation`) |
| `newConversationModelName`, `onNewConversationModelChange` | the pick of a new conversation; picking the default model answers null |
| `conversationModelName` | the model stored on the shown conversation (`AgentsConversation.modelName`); undefined: the picker reads it with `getConversationMetadata` |
| `client` | default the conversation client of the chat around |
| `isPickAllowed` | false disables every option (a read-only environment); default true |
| `onConversationModelChanged` | a change of the shown conversation was stored (`ConversationModelChange`) |
| `icon`, `isCompact`, `className`, `triggerClassName` | the trigger's icon (default `model`), the icon alone for a narrow bar |

Data: the list is `getSelectableModels` (`AgentSelectableModelsTrait`, `GET …/selectable-models`); a change of a shown
conversation is `changeConversationModel` (`AgentConversationModelChangeTrait`, `POST …/{id}/model`; the HTTP
binding maps its `WireConversationModelChangeResponse` onto `ConversationModelChange`). Visibility is the
server's: no list function or an empty list draws nothing, so a host restricts the picker by answering an empty list
for an account that may not pick (override `findSelectableAgentModels()`); without `changeConversationModel` the
model of a shown conversation is shown and not changed. Names are the entries' `displayName` as the catalog states it
(`Claude Opus 5.5`, `GPT-6.2 Sol`), never shortened.

The list prices and the factor against the default are application fields of a picker entry, because the package's
`AgentCustomerSelectableModel` is a customer projection without dollar figures: `isAgentDefault`, `inputCostPer1MUsd`,
`outputCostPer1MUsd`, `cachedInputCostPer1MUsd`, `cacheWriteCostPer1MUsd`, `longContextThresholdTokens`,
`longContextInputCostPer1MUsd`, `longContextOutputCostPer1MUsd`, `costRelativeToAgentDefault` (all optional on
`SelectableModel`). A host adds them in a same-path subclass of the entry and fills them in its subclass of
`AgentCustomerSelectableModels::fromAgentEligibleModels()`; the picker shows the prices when input and output are
present, and "≈ 6× <default>" beside every other model when an entry is the default and the factor is present.

The route: `AgentConversationModelChangeTrait` brings `AgentSelectableModelsTrait` along. Its access hook
`throwForbiddenUnlessConversationModelChangeAllowed()` refuses by default (403); the host overrides it for the accounts
that may pick. Then 404 for a conversation the caller does not see (`findVisibleToCustomer()`), 400 for a model off the
picker list, and the pick is stored in `aiModelNameOverride` (`AIConversationsService::persistAiModelNameOverride()`;
the same name writes nothing). The list is the controller's `findSelectableAgentModels()`, so a host that narrows it
narrows the change too. A model call already running finishes on its model; the next turn, and a run that resumes
after a park, read the stored pick. A host with a route of its own at the same path keeps its controller method, which
wins over the trait's: a method of the same name declared in the controller replaces the trait's, one of another name
is registered first. A same-named method inherited from a parent controller does not win: the trait's replaces it
(PHP), so declare it in the controller itself.

## Context fill — `useLatestContextFill`, `AgentContextFillRing`, `AgentContextDialog`

```tsx
<AgentContextFillRing conversationId={id} messageId={newestAssistantMessageId}
  traceViewPolicy={conversation.traceViewPolicy} onOpenContext={setContextMessageId} />
<AgentContextDialog api={contextApi} conversationId={id} messageId={contextMessageId} onClose={() => setContextMessageId(null)} />
```

- `useLatestContextFill(client, conversationId, messageId, isEnabled)` reads `getMessageContextComposition` once per
  message while enabled and answers `LatestContextFill` (`percent` of the compaction threshold, `usedTokens`,
  `contextWindowTokens`); the figure of the call before stays until the new one is in, a failed read leaves none.
  Pass a stable client (a new object per render reads again). `contextFillOfComposition()` maps one composition.
- `AgentContextFillRing` is the hook plus the gate plus `ContextRing`; `onOpenContext(messageId)` makes it a button.
- `AgentContextDialog` (`./admin`): "What the model saw" with the tabs composition and sent payload; the composition
  shows the compaction threshold, the stacked bar by tokens, the segment chips and "View whole context"
  (`ContextCompositionPanel`). `api` is an `AgentInspectContextApi` over the host's chat routes. `AgentContextPanels`
  is the body alone (`view`: `AgentContextView`, `composition` or `payload`; `showCompactionThreshold`). Bind it also as `TraceHostBindings.openModelCallContext`.

## Side pane — `useAgentSidePaneContent`, `AgentSidePaneTabs`, `AgentSidePaneBody`

```tsx
const content = useAgentSidePaneContent(client, conversationId, traceLevel);
const tabs = agentSidePaneTabsOf(content, canSeeAgentDebugPartsOfPolicy(policy));
<AgentSidePaneTabs tabs={tabs} tab={tab} onTabChange={setTab} counts={agentSidePaneCountsOf(content)} />
<AgentSidePaneBody conversationId={conversationId} content={content} tab={tab} host={traceHost} traceViewPolicy={policy}
  contextMessageId={newestAssistantMessageId} contextFill={fill}
  renderContext={(id, messageId) => <AgentContextPanels api={contextApi} conversationId={id} messageId={messageId} view="composition" showCompactionThreshold />} />
```

`useAgentSidePaneContent` reads through the conversation's shared trace loader at the level the chat's turn traces
read (`STEPS` or `DEBUG`), so it costs no read of its own; it answers `AgentSidePaneContent`. The tabs (`AgentSidePaneTab`) are `tasks` (sub-agents and background commands),
`plan` (the work plan with "Last updated in turn N"; a plan item scrolls to its step, or `onSelectPlanItem`), `changes`
(the records the tool calls changed, before → after, and the files of each turn with their diff; the whole diff through
`host.loadFullDiff` or the client's `getFileChangeDiff`) and `context` (debug only: the fill and the host's
`renderContext`). Host bindings: `host` (`TraceHostBindings`: links, entity chips, mounts, sandbox route, viewer),
`describeRecord`, `buildStepHref`, `onOpenTask`, `onOpenFileInViewer(fileChange, turnMessageId)`.

## Panel at the start of the window — `AgentWindowSidePanel`

The history of conversations or the search in a conversation: `title`, `search` (`AgentWindowSidePanelSearch`: `query`, `onQueryChange`,
`placeholder`, `focusRequest` — a change focuses the field again), `closeLabel`, `onClose`, `coversChat` (a drawer over
the chat with a scrim that closes it, instead of a column beside it), `closeIcon`, `searchIcon`, `children` (the
results). It stays inside the window's box (no portal).

## Compact trace view menu — `TraceViewModeMenu`

The Short / Normal / Verbose choice as a round icon button with a menu, for a bar too narrow for
`TraceViewModeSwitch`: `viewMode`, `onViewModeChange`, `viewModes` (`traceViewModesOfPolicy(policy)`; one mode or none
renders nothing), `icon` (default `steps`). A mode the reader lost shows as the most detailed allowed one.

## Composer attachments — `ComposerAttachButton`, `ComposerDropHint`, `useComposerFileDrop`, `useComposerFilePaste`

```tsx
<ComposerAttachButton onFiles={uploadFiles} disabled={!writesAllowed}
  items={[{ id: "drive", label: t("Choose from files"), icon: <FolderIcon />, onSelect: openDrivePicker }]} />
const { isDragging, chatAreaProps } = useComposerFileDrop(uploadFiles, writesAllowed, readDroppedFolder);
const onInputFilesPasted = useComposerFilePaste(uploadFiles, writesAllowed, (names) => notify(names));
<AgentChat chatAreaProps={chatAreaProps} onInputFilesPasted={onInputFilesPasted} fileDropHintSlot={isDragging ? <ComposerDropHint agentName={name} /> : null} />
```

- `ComposerAttachButton`: without `items` the paperclip opens the device's file picker (`onFiles`, `accept`). With
  `items` (`ComposerAttachMenuItem`: `id`, `label`, `icon`, `onSelect`, `disabled`) it opens a menu: "Upload from
  device" (the package's file input, a text key) first, then the host's entries with their own labels. `onClick`
  replaces both (the host opens its own picker). `icon` replaces the default icon.
- `useComposerFileDrop(onFiles, isEnabled, onDroppedFolder?)`: spread `chatAreaProps` on the chat area; `isDragging`
  shows `ComposerDropHint` ("Drop files to give them to %agentName%" with `agentName`, else "Drop files here"). A drop
  that carries a folder (`dropCarriesFolder()`) goes to `onDroppedFolder(dataTransfer)` — read it inside the call, the
  items are gone after the handler — and without that callback its files go to `onFiles`.
- `useComposerFilePaste(onFiles, isEnabled, onFolderPasted?)`: pasted files go to `onFiles`; a pasted folder arrives by
  its name only and goes to `onFolderPasted(names)`.
