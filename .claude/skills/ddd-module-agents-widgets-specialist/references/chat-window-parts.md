# Chat-window parts a host binds (`@mgamadeus/ddd-agents/chat`)

**Reader:** host developer

Contents: placement standard · the debug gate · model picker · space chip · context fill · side pane · admin settings · resizable split · panel at the start of the window · compact trace view menu · composer attachments · composer suggestions · the files of the own message and the file viewer · the chat on a phone

The parts around the chat that every host with an agent window needs and would otherwise build itself: the model
picker, the context fill of the composer with its breakdown dialog, the side pane beside the chat, the panel at the
start of the window, the compact trace view menu and the composer's attach button with drop and paste. They draw with
the package's own components and `--agents-*` roles (no `@mgamadeus/ddd-admin-ui` in `./chat`, enforced by a spec
that walks the entry's imports). The context breakdown comes twice: `AgentChatContextDialog` / `AgentChatContextPanel`
in `./chat` (the chat's look, for a host that embeds the chat in its own app) and `AgentContextDialog` /
`AgentContextPanels` in `./admin` (the admin UI's look, for an admin SPA); both stand on the same logic
(`src/context-composition/`). Texts are package text keys (`src/i18n-keys.json`) and go through the host's
`AgentsEnvironment.texts.translate`; texts a host hands in (a panel title, a menu entry, a tab of its own, a label in
`labels`) are shown as they come. Every icon has a prop or a slot; the defaults are package icon names. A trigger's
tooltip is the native `title` unless the host passes `renderTooltip` (`AgentChatPartTooltipRenderer`: the trigger and
its label in, the trigger wrapped in the host's tooltip out; the trigger then has no `title`).

The chat's own props (the opening request, `onNewConversation`, `onMessageSent`, the slots) are in the web README ›
"AgentChat in a host window". A start on its way survives a remount of `AgentChat` (React StrictMode's extra unmount
and mount): the host may set the opening request before the chat mounts; a chat really closed while its start runs
drops the answer (`AgentsChatState.mountedChatCount` 0, `startAbandoned`). A new opening request handed to a chat
mounted again while that start still runs does not wait for it: the start is abandoned (its late answer opens
nothing, its late failure leaves no error card) and the new request goes out at once.

## Placement standard

Where the parts sit in every host's window (web README › "Chat controls: placement"): the composer holds what goes
with the next message — no top row of controls (above the text field only the attached files and the switch note,
`AgentSpaceSwitchNote`), bottom row left attach, the space chip (`AgentSpaceChip`, icon only in a narrow row) and the
record chip, right the context ring (Verbose only), the model picker (`listSide="above"`) and voice / send; the header
holds how the window shows the
conversation — the agent's name, the trace view (`TraceViewModeSwitch`, narrow: `TraceViewModeMenu`), Details, the
settings gear. No gear and no trace switch in the composer. On a phone the trace view goes into the bar's icon menu or
the gear's menu.

## The debug gate

The context ring, the context breakdown (both dialogs and `AgentChatContextPanel`) and the context tab of the side pane
are debug parts. Their gate is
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
| `renderTooltip` | the host's tooltip around the trigger (label "Model: …"); default the native `title` |
| `listSide` | `below` (default, a window bar) or `above` (the composer's bottom row, the placement standard) |
| `isShownWithSingleModel` | show the picker with one selectable model too; default false: one model is no choice, nothing is drawn below two models |
| `formatPrice` | `(priceInUsd, locale) => string` for the list prices; default `formatAgentModelListPrice` (`Intl.NumberFormat`, the owner's locale, currency USD — the entries carry US dollars); a host that shows another currency converts here |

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
that may pick. Then 404 for a conversation the caller may not write (`findWritableByCustomer()`: also a colleague's shared conversation the caller reads), 400 for a model off the
picker list, and the pick is stored in `aiModelNameOverride` (`AIConversationsService::persistAiModelNameOverride()`;
the same name writes nothing). The list is the controller's `findSelectableAgentModels()`, so a host that narrows it
narrows the change too. A model call already running finishes on its model; the next turn, and a run that resumes
after a park, read the stored pick. A host with a route of its own at the same path keeps its controller method, which
wins over the trait's: a method of the same name declared in the controller replaces the trait's, one of another name
is registered first. A same-named method inherited from a parent controller does not win: the trait's replaces it
(PHP), so declare it in the controller itself.

## Space chip — `AgentSpaceChip`

```tsx
const spaces: AgentSpaceChoice[] = [
  { key: "shared", label: t("Admin team"), description: t("Every internal admin sees the conversation"), icon: <UsersIcon /> },
  { key: "personal", label: t("Personal"), description: t("Only you"), icon: <UserIcon /> },
];
<AgentChat
  inputTopSlot={<AgentSpaceSwitchNote note={switchNote} />}
  inputActionsSlotStart={<><ComposerAttachButton onFiles={upload} />
    <AgentSpaceChip spaces={spaces} chosenSpaceKey={spaceKey} onChoose={choose} ofConversation={conversationId !== null} /></>}
  … />
```

| Prop | What |
|---|---|
| `spaces` | the host's spaces in the list's order (`AgentSpaceChoice`: `key`, `label` and `description` shown as they come, `icon`) |
| `chosenSpaceKey` | the space of the shown conversation or of the next start; null (still loading) or an unknown key draws nothing |
| `onChoose` | the pick (a key); picking the chosen space again only closes the list. Absent, or fewer than two spaces: a plain chip, no list (tooltip "The agent works in this space for the whole conversation."; icon only: "Space: …") |
| `ofConversation` | the chip of a conversation that exists: heading "Space of this conversation" instead of "Space of the new conversation"; what a pick does (move, or start a new conversation) is the host's |
| `hint` | a host line under the list's heading (e.g. what a pick does to a running conversation) |
| `isIconOnly`, `iconOnlyBelowRowWidth` | the icon without the name: `true` always, `false` never, absent automatic while the composer row around the chip (measured with a `ResizeObserver`: the closest ancestor with `AGENTS_COMPOSER_ROW_ATTRIBUTE` `data-agents-composer-row`, which `ConversationMessageInput` sets on its bottom action row and its root; else the chip's parent — a host with a composer of its own sets it on its toolbar, never on a start group of chips) is narrower than `iconOnlyBelowRowWidth` (default `AGENT_SPACE_CHIP_ICON_ONLY_BELOW_ROW_WIDTH`, 480 px); the name stays the accessible name, the tooltip and the list; a space without an icon always shows its name; the trigger then carries `data-icon-only` |
| `truncatesLabelWhenNarrow` | default false; in the automatic mode a narrow row shows the icon AND the name cut with "…" (`--agents-space-chip-narrow-label-max-width`, 96 px; the name carries `data-label-truncated`) instead of the icon alone; `isIconOnly` wins |
| `listSide`, `renderTooltip`, `className`, `triggerClassName`, `testId` | the list `above` (default, the bottom row) or `below`; the host's tooltip (label "Space: …"); test ids `<testId>-trigger`, `-list`, `-option-<key>`, default `agent-space-chip` |

The note after a switch is the host's text in `AgentSpaceSwitchNote` (`note`, null draws nothing; test id
`agent-space-switch-note`, its region `agent-space-switch-note-region`), placed in `inputTopSlot` above the text field: a note under the chip would break the
bottom row.

Keyboard: the chip is a disclosure button (`aria-expanded`, `aria-controls` on the list, a group labelled by its
heading); the open list takes the focus at the chosen space, a pick or Escape gives it back to the chip; the switch
note sits in a `status` region that stays mounted, so a note that arrives later is announced.

Roles `--agents-space-chip-fill` / `--agents-space-chip-fill-hover` (default `--agents-bg-var`,
`--agents-bg-hover-primary`). The package knows no space kind and no start parameter: the host maps a key to its start
request (e.g. a query parameter of its start route) and to its switch of a running conversation. Text keys: "Space:
%space%", "Space of the new conversation", "Space of this conversation", "The agent works in this space for the whole
conversation." (`usedIn` `src/chat/parts/AgentSpaceChip.tsx`).

Groups and search: an `AgentSpaceChoice` with `groupLabel` stands under that heading (groups in the order of their first
space, `groupAgentSpaceChoices()`, type `AgentSpaceChoiceGroup`); `isSearchable` puts a search field atop the list
(absent: from `AGENT_SPACE_CHIP_SEARCH_FROM_SPACE_COUNT` spaces on, or with `onSearchTextChange`). Without
`onSearchTextChange` the chip filters by name and line itself (`filterAgentSpaceChoices()`); with it the server searches
and the chip shows `spaces` as they come. Test ids `-search`, `-group`, `-empty`; texts "Search spaces", "No space
matches.".

The package's anchored spaces (backend `AgentConversationAgentSpacesTrait`, `ddd-module-agents-specialist` ›
agent-space-anchors.md) feed the chip through `useAgentSpaces()` (`UseAgentSpacesOptions`: `client`, `top`,
`renderIcon`; `UseAgentSpacesResult`: `page`, `spaces`, `defaultSpaceKey`, `isAvailable`, `isLoading`, `hasFailed`,
`search`, `reload`, `moveConversation`, `moveConversationToApplicationSpace`, `previewMove`). It reads the client's `listAgentSpaces` (contract `ListedAgentSpacesPage` of
`ListedAgentSpace`, `AgentSpaceKind`, query `AgentSpacesQuery`) and moves with `moveConversationToAgentSpace`
(`ConversationAgentSpaceMove`; a personal → shared move needs `confirmSharing`, ask the owner first), moves into an
application space with `moveConversationToApplicationAgentSpace` (always confirmed) and shows what stays behind with
`previewConversationAgentSpaceMove` (`ConversationAgentSpaceMovePreview`, read-only). The HTTP binding offers them with `hasAgentSpacesRoutes: true` (wire `WireAgentSpacesResponse`, `WireAgentSpaceChoice`,
`WireConversationAgentSpaceMoveResponse`, mapper `mapWireAgentSpaceChoice`). `mapListedAgentSpacesToChoices()` maps a
page for the chip and leaves the reserved record spaces out; `renderListedAgentSpaceIcon()` draws the space's package
icon (else `business` shared, `user` personal).

```tsx
const agentSpaces = useAgentSpaces();
{agentSpaces.isAvailable ? (
  <AgentSpaceChip spaces={agentSpaces.spaces} chosenSpaceKey={spaceKey ?? agentSpaces.defaultSpaceKey}
    onChoose={choose} onSearchTextChange={agentSpaces.search} ofConversation={conversationId !== null} />
) : null}
```

## Context fill — `useLatestContextFill`, `AgentContextFillRing`, `AgentChatContextDialog`, `AgentContextDialog`

A host that embeds the chat in its own app (no admin UI) binds the ring to the chat's dialog; it reads through the
conversation client the ring already uses, so it needs no further wiring:

```tsx
const [contextMessageId, setContextMessageId] = useState<number | null>(null);
<AgentContextFillRing conversationId={id} messageId={newestAssistantMessageId}
  traceViewPolicy={conversation.traceViewPolicy} onOpenContext={setContextMessageId} />
<AgentChatContextDialog conversationId={id} messageId={contextMessageId} onClose={() => setContextMessageId(null)}
  traceViewPolicy={conversation.traceViewPolicy} />
```

An admin SPA keeps the admin dialog (the admin UI's Tailwind styles):

```tsx
<AgentContextDialog api={contextApi} conversationId={id} messageId={contextMessageId} onClose={() => setContextMessageId(null)} />
```

- `useLatestContextFill(client, conversationId, messageId, isEnabled)` reads `getMessageContextComposition` once per
  message while enabled and answers `LatestContextFill` (`percent` of the compaction threshold, `usedTokens`,
  `contextWindowTokens`); the figure of the call before stays until the new one is in, a failed read leaves none.
  Pass a stable client (a new object per render reads again). `contextFillOfComposition()` maps one composition.
- `AgentContextFillRing` is the hook plus the gate plus `ContextRing`; `onOpenContext(messageId)` makes it a button.
- `AgentChatContextDialog` (`./chat`): "What the model saw" over the page in the chat's look (`--agents-*` roles,
  `chat-context-parts.module.scss`; a fixed layer rendered in place, so the roles of the chat around apply). Props:
  `conversationId`, `messageId` (null closes it), `onClose` (Escape, the scrim and the close button), `api`,
  `client`, `defaultView`, `showCompactionThreshold` (default true), `canSeeAgentDebugParts`, `traceViewPolicy`,
  `className`. Without the gate it does not open. The sent payload tab shows only when the reads offer it.
- `AgentChatContextPanel` (`./chat`): the body alone — the compaction threshold card (`showCompactionThreshold`: its
  size, a state chip "Under the threshold" / "Compaction due", a fill bar of the context against it (`role="meter"`,
  capped at 100 %), the context now with its share of the threshold, the compaction nodes and the source, as the
  admin `CompactionThresholdBanner` shows them), the bar by tokens, a legend chip per part (the wire messages grouped
  by role, `×n`, the tokens and the part's share of the whole context in the owner's locale, e.g. `≈ 9.4K · 35%`;
  `<0.1%` for a share that rounds to zero; the bar's parts carry the same in their name), the summary with "As sent" /
  "Reconstructed", the texts of a part on a click and "View whole context" (plain text, 25 at a time); or the sent
  payload as indented JSON (`view`: `AgentChatContextView`, `composition` or `payload`). Props: `conversationId`,
  `messageId`, `api`, `client`, `view`, `showCompactionThreshold`, `canSeeAgentDebugParts`, `traceViewPolicy`,
  `className`.
- The reads (`AgentContextReads`: `useContextCompositionQuery`, optional `useSentPayloadQuery`, each an
  `AgentContextQueryHook` answering an `AgentContextQueryState`): default `agentChatContextReadsOfClient(client)` —
  the conversation client of the chat around (or `client`, an `AgentChatContextClient`: a client with
  `getMessageContextComposition`), no sent payload. The HTTP binding carries the whole answer in
  `ConversationContextComposition.breakdown` (types, texts, provenance, reconstruction mark, threshold); a binding
  without it gets the bar from the flat segments, without texts (`agentContextCompositionResponseOfClient`). The
  admin entry's `AgentInspectContextApi` is an `AgentContextReads` too: pass it as `api` for the sent payload.
- Colours: one hue per segment family, three steps within it, from `--agents-context-<family>` (`system`, `skills`,
  `tool-schemas`, `compaction`, `fetched-reads`, `user`, `assistant`, `tool-calls`, `tool-results`, `signals`) with
  the chat's roles as fallbacks (`--agents-warning-500`, `--agents-info-500`, `--agents-neutral-500`, …). The fill
  rule keys on `[data-family]`, so it outranks the button reset of the bar's parts (a host overriding the bar's look
  keeps that rank in mind).
- Names: the segment names and role groups are the admin's text keys (contexts `agent-context-segment`,
  `agent-context`); the counted ones are ICU plural messages, which the chat fills itself after the host's translate
  (`formatAgentContextPluralText`), so a translation keeps the `{count, plural, …}` form.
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
  renderContext={(id, messageId) => <AgentChatContextPanel conversationId={id} messageId={messageId} traceViewPolicy={policy} showCompactionThreshold />} />
```

An admin SPA passes `<AgentContextPanels api={contextApi} … view="composition" showCompactionThreshold />` to
`renderContext` instead.

Host tabs and labels:

```tsx
const extraTabs = [{ id: "view", label: t("View"), icon: <EyeIcon />, position: 0 }];
const tabIds = agentSidePaneTabIdsOf(agentSidePaneTabsOf(content, canSeeDebug), extraTabs);
const shownTab = tabIds.includes(tab) ? tab : tabIds[0];
<AgentSidePaneTabs tabs={agentSidePaneTabsOf(content, canSeeDebug)} tab={shownTab} onTabChange={setTab}
  extraTabs={extraTabs} labels={{ tasks: t("Tasks") }} />
<AgentSidePaneBody … tab={shownTab} renderTab={(tabId) => (tabId === "view" ? <CanvasView /> : null)} />
```

- `extraTabs` (`AgentSidePaneHostTab`: `id`, `label`, `icon`, `count`, `position` — 0 = first, default at the end):
  drawn and selected like the built-in tabs; `tab` and `onTabChange` carry their ids (`AgentSidePaneTabs` is generic
  over them). `agentSidePaneTabIdsOf(tabs, extraTabs)` is the order on offer, for the host's selection fallback.
  `AgentSidePaneBody` draws a tab that is no built-in one with `renderTab(tabId)`.
- `labels` (`AgentSidePaneTabLabels`): the host's label per built-in tab, shown as it comes; a tab without one keeps
  its text key (`Background`, `Work plan`, `Changes`, `Context`, `Settings`) through the host's texts.
  `agentSidePaneTabLabelOf(tab, labels)` answers the label a tab shows.

`useAgentSidePaneContent` reads through the conversation's shared trace loader at the level the chat's turn traces
read (`STEPS` or `DEBUG`), so it costs no read of its own; it answers `AgentSidePaneContent`. The tabs (`AgentSidePaneTab`) are `tasks` (sub-agents and background commands),
`plan` (the work plan with "Last updated in turn N"; a plan item scrolls to its step, or `onSelectPlanItem`), `changes`
(the records the tool calls changed, before → after, and the files of each turn with their diff; the whole diff through
`host.loadFullDiff` or the client's `getFileChangeDiff`) and `context` (debug only: the fill and the host's
`renderContext`), and `admin` (the admin settings below, only with `canSeeAdminSettings`). Host bindings: `host` (`TraceHostBindings`: links, entity chips, mounts, sandbox route, viewer),
`describeRecord`, `buildStepHref`, `onOpenTask`, `onOpenFileInViewer(fileChange, turnMessageId)`.

## Admin settings — the side pane's `admin` tab, `AgentAdminSettingsPane`

The conversation admin settings an operator needs beside the chat, as a built-in tab `admin` (label "Settings") of the
side pane. Hidden by default: the host says who may see it.

```tsx
const canSeeAdmin = viewerIsOperatingAdmin; // the host's answer, e.g. an admin or an admin acting as the customer
const tabs = agentSidePaneTabsOf(content, canSeeDebug, canSeeAdmin); // `admin` last
<AgentSidePaneTabs tabs={tabs} tab={tab} onTabChange={setTab} counts={agentSidePaneCountsOf(content)} />
<AgentSidePaneBody conversationId={id} content={content} tab={tab} canSeeAdminSettings={canSeeAdmin}
  adminSettings={{ models: adminModels, hiddenSettings: ["budgetBypass"], extraSections: [{ id: "console", title: t("Console"), content: <ConsoleLink />, position: 0 }] }} />
// the host's "Admin" pill opens the pane on the tab: the tab is the host's state
<button onClick={() => { openSidePane(); setTab("admin"); }}>Admin {countAgentAdminActiveOverrides(useAgentAdminSettings()) || ""}</button>
```

- **What it holds.** "Show in the trace": `showToolCalls`, `showDelegations` (sub-agents), `showTokens`, `showCost`,
  `showRequestSnapshot` ("What the model saw"), all on by default; `ConversationTurnTrace` reads them (rendering only)
  in every chat of the browser, whether the tab is offered or not — on by default so a reader without the tab sees the
  trace as before; the "What the model saw" link itself shows only where the host or the chat binds
  `openModelCallContext` / `onOpenContext`.
  "Overrides": `modelName` ("Agent default" + the models), `budgetBypass`, the decision rows
  `decisionModelReplyLanguage`, `decisionModelSkillPreload`, `decisionModelTurnClosing` (`deterministicCounter`,
  `decisionModel`, `counterThenDecisionModel`, `off`), `decisionModelReasoningEffort` (`off`, `low`, `medium`, `high`),
  `decisionModelStallRecovery`, `planDynamicsAskDecisionModel`, `planDynamicsModelReceivesVerdict` (`yes`, `no`), all
  `inherit` by default, and the kill switch `decisionModelOff`; "Reset the overrides". "Decision layer": the mode, the
  kill switch and the effort baseline of the shown conversation; under each row its resolved line, a row the
  environment switched off is disabled ("Switched off in the environment; this row cannot lift it."), the verdict row
  while the decision model is not asked.
- **Where the overrides go.** `AgentChatController` reads the settings at every send and passes
  `agentAdminDriveOverridesOf(getAgentAdminSettings())` as `adminDriveOverrides` of `startConversation` /
  `postMessage` (`ConversationAdminDriveOverrides`); `inherit` sends nothing, `budgetBypass` and `decisionModelOff`
  only their ON (switching them off again is an admin-console action), an override model wins over the picker's. The
  HTTP binding sends them as the query parameters of `AIConversationStartWithMessagePostRequestDto` /
  `AIConversationPostMessagePostRequestDto`. The server is the lock: `AIConversationAgentService::driveConversation()`
  applies the rows (`AIConversationsService::applyAdminRunSettingsOverride()`), the budget lift
  (`AIConversationDriveRequest::decideBudgetBypass()`) and a model off the customer's picker list only while an admin
  operates the session (or when it is the preferred model of the conversation's purpose) (`AuthService::isCurrentSessionAdmin()`); a customer's values are dropped. Each parameter goes
  once: a host's `extraRequestParameters` of the same name replaces the package's value, so a host that sent the
  overrides itself stops doing so.
- **The store.** One per page, kept in `localStorage` under `AGENT_ADMIN_SETTINGS_STORAGE_KEY`; every access in
  try/catch, without storage (private window, blocked site data, server render) it lives in memory. A stored value
  that is no value of its row reads as the row's default (`normalizeAgentAdminSettings`), so old and foreign data never
  break the chat. Read reactively with `useAgentAdminSettings()`, at action time with `getAgentAdminSettings()`; write
  with `updateAgentAdminSettings(changes)`, `resetAgentAdminSettings(names?)`. Another tab of the same origin updates
  through the `storage` event. Types: `AgentAdminSettings` (the record), `AgentAdminSettingName` (its keys), the row
  values `AgentAdminOnOffSetting`, `AgentAdminYesNoSetting`, `AgentAdminTurnClosingSetting`,
  `AgentAdminReasoningEffortSetting`. `countAgentAdminActiveOverrides()` is the number beside the tab (the host's `counts.admin`
  wins) and on a host's pill.
- **The decision layer.** `AgentAdminSettingsPane` reads `getConversationMetadata(conversationId)` once per
  conversation and `refreshKey` ("Read again" reads it now); the read of an operating admin carries
  `AgentsConversation.decisionLayer` (`ConversationDecisionLayerStatus`, the server's `AgentDecisionLayerStatus`).
  A host that has it passes `decisionLayer` and no read is made; null: "The server sent no decision layer".
- **Host override points** (`adminSettings` of `AgentSidePaneBody`, or the props of `AgentAdminSettingsPane` used on
  its own, `AgentAdminSettingsPaneProps`): `models` (`AgentAdminSettingsModel`: `name`, `label`, `description` shown under the
  picked model, e.g. tier · score · price · speed) — default the client's `getSelectableModels` (the customer list;
  the package has no admin list of eligible models, so a host that offers any eligible model passes its own);
  `hiddenSettings` (`AgentAdminSettingsHiddenName`: a setting name or `decisionLayer`; a hidden setting is set back to
  its default, so what the tab does not show is not sent); `extraSections` (`AgentAdminSettingsSection`: `id`,
  `title`, `content`, `position` among `display`, `overrides`, `decisionLayer` — `AgentAdminSettingsSectionId`);
  `client` (`AgentAdminSettingsClient`), `decisionLayer`, `refreshKey`, `className`. Labels: the tab's through
  `labels.admin`, every text of the tab a package text key (`Settings`, `Show in the trace`, `Overrides`, `Reply
  language`, …) through the host's `AgentsEnvironment.texts`.
- **Translating the tab.** Every key, with its English default and placeholders, is in the published manifest
  `@mgamadeus/ddd-agents/i18n-keys.json`: the entries whose `usedIn` names `src/chat/parts/AgentAdminSettingsPane.tsx`
  (the tab's body, the row values among them) or `src/chat/parts/AgentSidePane.tsx` (the tab label `Settings`), and
  `src/chat/ResizableSplit/ResizableSplitHandle.tsx` for the split handle's default name `Resize`. The package ships
  English only (no translations of other languages); a host adds its own to its dictionary.
- **Look.** The controls are the package's components (`Checkbox`, `Tabs` as the segments, `Select`), so a host's
  component set applies; the tab passes them `size: "compact"` (`AgentsControlSize`; fields 32 px, segments 28 px, text
  13 px), which a host binding maps to its library's small size (the form controls also take `className`; a binding
  that ignores both keeps its usual size, nothing breaks); below `data-agents-design-language` the fields are flat on `--agents-control-tint` without an
  edge (`--agents-control-edge`), the segments' selected value takes `--agents-selected`, the reset pill
  `--agents-control-fill` / `-edge` / `-shadow` / `-blur` (`agent-admin-settings.module.scss`).
- **Opening it.** The side pane's tab is the host's state (`tab`, `onTabChange`): a host's "Admin" pill sets `admin`.

## Resizable split — `useResizableSplit`, `ResizableSplitHandle`

A separator that drives any width the host passes in, with or without a canvas (a history column, the side pane).
The package's canvas edge (`CanvasResizeHandle`) uses the same hook for its keys, ARIA values and reset; its drag stays
its own (the edge follows a CSS variable, a pull past the narrowest closes the canvas).

```tsx
const split = useResizableSplit({ minWidth: 280, maxWidth: () => window.innerWidth / 2, defaultWidth: 360, storageKey: "app.sidePane.width", edge: "start" });
<ResizableSplitHandle split={split} label={t("Resize the side pane")} />
<aside style={{ width: split.shownWidth ?? 360 }}>…</aside>
```

- `UseResizableSplitOptions`: `width` + `onWidthChange` (the host keeps the width; leave `width` out and the hook keeps
  it), `defaultWidth` (what a reset returns to and the separator reports while no width is set), `minWidth`,
  `maxWidth` (`ResizableSplitLimit`: a number or a function read when needed; a maximum below the minimum counts as
  the minimum), `edge` (`end` default: the handle on the part's right edge; `start`: on its left edge, the part grows to
  the left), `keyStepPx` (default `RESIZABLE_SPLIT_KEY_STEP_PX`, 24), `measureWidth` (the shown width when neither width
  is known), `storageKey` (remembered in localStorage per key while the hook keeps the width; every access in
  try/catch, a stored value that is no positive number is ignored, the reset removes it), `disabled`.
- **One width per layout state:** the `storageKey` may change. A new key shows the width kept under it (none: the
  default — pass the `defaultWidth` of that state) and every later change writes under it; switching back shows the
  old key's width. Each key keeps its own width, also for this page when the storage is missing or throws. A drag that
  runs while the key changes ends there (its moves would carry the old state's width into the new key). A key per
  state, not a map of keys:

```tsx
const split = useResizableSplit({
  minWidth: 320, maxWidth: () => window.innerWidth * 0.6, edge: "start",
  storageKey: hasCanvas ? "app.rightPane.width.canvas" : "app.rightPane.width.card",
  defaultWidth: hasCanvas ? 640 : 380,
});
```
- **Clamped on every read:** `shownWidth`, `aria-valuenow`, the start of a drag and of a key move are clamped to the
  limits of that moment (`clampResizableSplitWidth`). A width remembered on a wider window shows at the widest the
  window allows now, and the first pixels of a drag move the edge; the stored value stays as it was until the reader
  changes the width, so it returns when the window grows again (`width` reports the kept value, `shownWidth` the shown
  one).
- `ResizableSplit`: `width` (null = default), `shownWidth`, `setWidth` (clamped, rounded:
  `clampResizableSplitWidth(width, min, max)`), `resetWidth`, `readLimits`, `isDragging`, `separatorProps`
  (`ResizableSplitSeparatorProps`, spread on a host's own element if it does not use the handle).
- The separator: `role="separator"`, `aria-orientation` vertical, `aria-valuemin` / `-max` / `-now`, focusable;
  arrows move the edge the way they point (on a `start` edge left widens), Home moves it to the start side, End to the
  end side; a double click resets to the default (`onWidthChange(null)`); a pointer drag follows the pointer, committed
  per move.
- `ResizableSplitHandle` (`ResizableSplitHandleProps`: `split`, `label` — default the text key "Resize" —,
  `className`, `style`, `testId` — its `data-testid`, default `resizable-split-handle`, like the `testId` of the
  package's other parts): a strip of `--agents-resizable-split-handle-width` (12 px) with a bar that shows on hover,
  focus and drag. The host places it on the edge (in flow between the two parts, or absolutely).
- The package's canvas handle off: `AgentsEnvironment.canvasLayout.showsResizeHandle: false` (interaction contracts ›
  "A canvas inside a host's frame"); without it the divider toggle shows again where `showsDividerToggle` allows.

## Panel at the start of the window — `AgentWindowSidePanel`

The history of conversations or the search in a conversation: `title`, `search` (`AgentWindowSidePanelSearch`: `query`, `onQueryChange`,
`placeholder`, `focusRequest` — a change focuses the field again), `closeLabel`, `onClose`, `coversChat` (a drawer over
the chat with a scrim that closes it, instead of a column beside it), `closeIcon`, `searchIcon`, `searchAccessory` (the
host's control beside the field, at its end — e.g. the filter button of the history kinds fed by
`useConversationHistory()`; none = the field takes the row), `children` (the results). It stays inside the window's
box (no portal).

## Compact trace view menu — `TraceViewModeMenu`

The Short / Normal / Verbose choice as a round icon button with a menu, for a bar too narrow for
`TraceViewModeSwitch`: `viewMode`, `onViewModeChange`, `viewModes` (`traceViewModesOfPolicy(policy)`; one mode or none
renders nothing), `icon` (default `steps`), `renderTooltip` (the host's tooltip, label "Detail of the steps: …"). A
mode the reader lost shows as the most detailed allowed one.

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

## Composer suggestions — `ConversationMessageInput` `suggestionProvider`, `onDraftChange`, `insertText`

A host whose agent takes commands or mentions (a command-line agent's `/commit`, an `@file`) lists them at the
composer. The package draws the list; the host names when it opens and what it offers:

```tsx
const suggestionProvider: ComposerSuggestionProvider = {
  trigger: /(?:^|\s)\/(\S*)$/,                       // tested against the draft up to the caret
  getSuggestions: (query) => commands.map((command) => ({
    id: command.name, label: `/${command.name}`, detail: command.summary, insertText: `/${command.name} `, group: command.source,
  })),
};
<ConversationMessageInput suggestionProvider={suggestionProvider} onDraftChange={({ text, caret }) => …} apiRef={inputRef} />
inputRef.current?.insertText?.("/", { start: 0, end: 0 });
```

- **Trigger:** a regular expression (anchored at the caret with `$`; its first group is the query, the match without
  leading blanks the token an entry replaces) or a function `(text, caret) => SuggestionQuery | null`.
  `SuggestionQuery`: `text`, `caret`, `trigger` (the token), `query`, `range` (`ComposerTextRange`, character offsets).
- **Entries** (`ComposerSuggestion`): `id`, `label`, `insertText`, optional `detail`, `replaceRange` (default the
  query's range) and `group`. `getSuggestions` answers at once or as a promise; an answer for an older draft is dropped. The
  package narrows the answer by the query (label, insert text or detail contains it; case and accents ignored), so a
  provider may answer its whole catalog (80 entries and more: the list scrolls), and groups it: groups in the order of
  their first entry.
- **Keys:** ↑ ↓ move (wrapping), Enter or Tab take the active entry (no send), Esc closes the list until the draft
  changes; a click takes an entry without taking the focus from the text. An accepted entry that still reads as a query
  (`/commit`) does not reopen the list.
- **Accessibility:** the text is a `combobox` (`aria-autocomplete` list, `aria-expanded`, `aria-controls`,
  `aria-activedescendant`) over a `listbox` named "Suggestions" (text key) whose groups are `group`s labelled by their
  name. Without a `suggestionProvider` the input keeps no role, as before.
- **Look:** above the input, as wide as it, `--agents-bg-surface` with the `--agents-brd-gl` edge, the active entry a
  12 % `--agents-fg-cta` tint, the group names `--agents-fg-light`. `renderSuggestion(suggestion, { isActive, query })`
  (`ComposerSuggestionRenderState`) draws an entry's content inside the package's option.
- **`onDraftChange({ text, caret })`** (`ComposerDraft`): every change of the draft (typing, a caret move by key or click, an insert, the
  send that empties it); a notification, reported once per distinct draft.
- **`insertText(text, range?)`** on the input's handle (`ConversationMessageInputHandle`, the `apiRef`): `text` in
  place of `range`, else at the caret (the draft's end without one); the caret after it, the focus in the text, and
  the suggestions follow (inserting "/" opens the list). `insertTextIntoInput` still replaces the whole draft.

## The files of the own message and the file viewer — `AttachedFilesStrip`, `FileViewer`

A host that drew the own message's files and a picture viewer of its own drops both: the package draws them, and the
host only answers its two actions and maps the new icons and roles.

```ts
setAgentsEnvironment({
  downloadFile: ({ reference, name, agentSpaceKey }) => downloadOriginal(reference, name, agentSpaceKey), // rejects on failure
  showFileInFiles: ({ reference, agentSpaceKey }) => openFilesScreenAt(reference, agentSpaceKey),         // false keeps the viewer open
});
document.body.toggleAttribute("data-agents-design-language", isDesignLanguageOn); // styles AND markup, whole page
// or one surface only: <AgentsDesignLanguageScope isOn={isDesignLanguageOn}>…</AgentsDesignLanguageScope>
```

| Part | What |
|---|---|
| `AttachedFilesStrip` | unchanged API (`files`, `uploads`, `onRemove`, `onDismissUpload`, `inComposer`, `testId`), new optional `onRetryUpload`, `onOpenPicture`, `onOpenFile`, `canOpenFile`, `messageId`. Without the design language the chips as before, except that a chip of the message whose file has a preview (a picture, a file that opens as below) is one preview button on its picture and name (named "Preview <name>" by a hidden verb and the visible name, Enter and Space, test id `<testId>-preview`; the remove button stays beside it; composer chips unchanged); with it the picture block and file tiles in the message (`AttachedFilesGallery`, `AttachedFileTile`) and 64 px tiles in the composer (`AttachedFilesComposerTiles`) |
| Composer tiles, host state | per upload (`AttachedFileUpload`, the host's object): `progress` 0–1 or `sentBytes` / `totalBytes` (a filled line, "Uploading… 42%"; `attachedFileUploadProgressOf`), `canRetry: false`, `testId`, `previewUrl` (the host's preview of a picture upload, e.g. an object URL: the tile's thumbnail instead of the type mark; drawn only as an `<img>` `src`, `blob:` / `data:image/…` / `https:` / `http:` / a same-origin path (`/…`, not `//` or `/\`, no tab or line break inside), else left out — `attachedFileUploadPreviewUrlOf`; a picture that fails falls back to the type mark; the host revokes its object URL), `fileReference` (the file the upload becomes); on the strip: `onCancelUpload` (remove while uploading), `testIdOfFile`, `statusLine` (`AttachedFilesStatusLine`: `text`, `tone`, `isBusy`, `action` `{ label, onSelect, disabled }`; below the composer's files, `AttachedFilesStatusLineView`, test ids `<testId>-status-line`, `-busy`, `-action`). Chips and tiles alike |
| Composer tiles, order | ONE list (`orderAttachedFilesComposerTiles`, `AttachedFilesComposerTile`, `AttachedFilesComposerSlot`, `AttachedFilesComposerOrder`): each tile keeps the place it first appeared at; when an upload is gone, the new file it became takes its place — the file its `fileReference` named, else (only an upload that named no file) a new file of its name; new tiles go to the end (new files before new uploads, so a first render is files, then uploads, as before). Chips keep files, then uploads |
| Composer tiles, host hooks | each tile and chip carries `data-key` (the file's reference or the upload's key), e.g. to move the focus to the neighbour after a removal (`[data-key="drive/812"]`); the list is selected by `[data-slot="attached-files-composer-tiles"]` (`ATTACHED_FILES_COMPOSER_TILES_SLOT`); its room is the roles `--agents-composer-tiles-padding` (default 8 px 8 px 0) and `--agents-composer-tiles-gap` (default 10 px), interaction contracts › design roles |
| Opening | a picture: the package's `FileViewer` at that picture (unless `onOpenPicture`); a file: the canvas of its store's opener (`registerDriveFileCanvasOpener`) anchored on the owner's message, restored after a reload (`DRIVE_FILE_CANVAS_OPENER_WIDGET_NAMES`); a message not stored yet (no `messageId`): the same canvas anchored on the page of the chat's agent space (`chatAgentSpaceKey`, else the active one; `driveFileCanvasTargetOf(store, card, messageId, pageAnchorAgentSpaceKey)`), found by the reference alone and restored like a page-opened canvas; no agent space either, or a folder, or a file of a store without an opener: no button |
| The store of a file | one key, the reference (`driveFileStoreOfReference`): the opener registered under its source (`drive` of `drive/812`); else the store the host mapped the source to (`registerDriveFileReferenceSource("drive", "clouddrive")`); else the store that declared the source with its opener (`registerDriveFileCanvasOpener(store, opener, { referenceSources: ["drive", "external"] })`). A `DriveFiles` row keeps the block's `store`. `onOpenFile` / `canOpenFile` win over all of it |
| `FileViewer` | pictures (`FileViewerPicture`: `reference`, `url` or `readUrl`), `startIndex`, `onClose`; `onDownload` / `onShowInFiles` replace the app's hooks; `agentSpaceKey`; `testId` (default `file-viewer`, parts `-image`, `-previous`, `-next`, `-zoom-in`, `-zoom-out`, `-zoom-fit`, `-zoom-level`, `-full-screen`, `-download`, `-show-in-files`, `-close`, `-thumbnail-<n>`, `-map`, `-loading`, `-failed`, `-retry`, `-phone-download`, `-phone-show-in-files`) |
| Routed to it | `ImageGallery`'s enlarge, the pictures of `DriveFiles` without a canvas of their store, `openImageGallery` without the app's own lightbox |
| Markup switch | `useAgentsDesignLanguage()` / `isAgentsDesignLanguageOn()`: `data-agents-design-language` on `body` or the root element, or inside an `AgentsDesignLanguageScope` (`isOn`; a box-less wrapper with the attribute, read through context). Scoped to a host's own element: `useScopedAgentsDesignLanguage()` (`{ isOn, ref }`; the nearest ancestor with the attribute, read when the element mounts and when the attribute changes, never per render) and `isAgentsDesignLanguageOn(element)`; `AttachedFilesStrip` reads its own place. A scope only turns it on: what the page switched on stays on, as for the stylesheet |
| Message id | every widget of the owner's message receives `messageId` (`ConversationMessageUser`'s `messageId`, passed by the message list) |

Viewer behaviour: zoom fit / 100 / 200 / 400 % by + and −, the wheel and a pinch at the pointer, a double tap between
fit and 100 %, a mini map while zoomed; ← → (pan while zoomed), PageUp / PageDown, Home / End, 0 (fit), 1 (100 %),
Esc; a modal dialog named by the file, Tab kept inside, its keys and clicks stopped before the page, the focus back on the
opener; "Loading picture …" and "The picture cannot be loaded right now." with "Try again"; reduced motion fades. In
the phone layout swipes change the picture, a swipe down closes, the actions are two pills at the bottom. The viewer
claims no phone layer: it opens above an open canvas or sheet (`--agents-file-viewer-layer`, default 1100) and leaves
them open beneath it.

Host duties: map the icon names `chevronLeft`, `zoomIn`, `zoomOut` in an `Icon` replacement (`chevronLeft` must point
left); set `--agents-viewer-veil`, `--agents-accent-on-dark` and, above windows of its own, `--agents-file-viewer-layer`
(interaction contracts › design roles); translate the new keys of `i18n-keys.json` (`usedIn`
`src/widgets/FileViewer/…`, `src/widgets/AttachedFilesConversationWidget/…`). The composer writes `size` and
`modifiedAt` into an `AttachedFile` when it knows them; the server passes the block's fields on unread.

## The chat on a phone — `phoneLayout`, `AgentSheet`, `AgentSidePaneSheet`

Off unless the host sets `AgentsEnvironment.phoneLayout` (`AgentsPhoneLayout`: `{}` or `{ maxWidthPx }`, default
`AGENTS_PHONE_MAX_WIDTH_PX` = 767; `resolveAgentsPhoneMaxWidthPx`). The breakpoint is the window's width
(`agentsPhoneMediaQueryOf`, `isAgentsPhoneWidth`), never `isCompact` or the chat's box. `useAgentsPhoneLayout()` answers
whether it applies; the chat root (`ConversationViewBody`) then carries `data-agents-phone-layout`, and while the
on-screen keyboard is up (`useAgentsKeyboardInset`, `agentsKeyboardInsetOf`: the visible window more than
`AGENTS_KEYBOARD_UP_THRESHOLD_PX` shorter) `data-agents-keyboard-up` and `--agents-keyboard-inset`. Every phone rule hangs
on the attribute: wider windows and hosts without the setting keep the chat as it was.

```tsx
setAgentsEnvironment({ ...environment, phoneLayout: {} });
// the host's "…" sheet of its top row, with the package's sheet
<AgentSheet isOpen={teamSheetOpen} onClose={closeTeamSheet} title={t("Team tools")} kind="team" testId="agent-team-sheet">
  <AgentSheetRow label={t("Details")} hasArrow onSelect={() => { closeTeamSheet(); setDetailsOpen(true); }} testId="agent-team-sheet-details" />
</AgentSheet>
// the side-pane tabs as a sheet: the same props as AgentSidePaneTabs + AgentSidePaneBody
<AgentSidePaneSheet isOpen={detailsOpen} onClose={() => setDetailsOpen(false)} conversationId={id} content={content}
  tabs={tabs} tab={tab} onTabChange={setTab} extraTabs={[{ id: "view", label: t("View"), position: 0, onClose: closeView, closeTestId: "agent-right-card-close-view" }]}
  renderTab={(tabId) => (tabId === "view" ? <CanvasView /> : null)} />
// history and search: the window panel becomes a whole-height sheet
<AgentWindowSidePanel kind="search" title={t("Search in this chat")} search={search} closeLabel={t("Close")} onClose={close} coversChat foot={null}>…</AgentWindowSidePanel>
```

- **What the package lays out:** the thread (16 px gutter, 20 px between turns, 12 px inside a turn, the last 24 px
  free, type 15 / 22, the own message at most 84 % wide, radius 20, padding 10 / 14), the agent's name 14 / 20 600, the
  step summary (a single row, text 13 / 20, on a 44 px button over the column), step rows 13 / 18, widgets over the
  whole column (radius 16, padding 12), the composer (at rest the 40 px paperclip beside a 44 px pill, its right slot
  at least 40 px wide with its controls centred, so the voice start button (32 px by default) stands concentric in the
  end cap; open the box with 16 px corners, padding 12 / 10 / 10 / 12, text 16 / 22 for one to five lines, the tools
  row of 40 px controls; 8 px above the keys; "Return" of a touch keyboard adds a line), the attachment rows of
  `ConversationMessageInputAttachmentsPreviewStrip` (44 px, a 32 px tile, the name cut in the middle, the count line,
  remove and try again `onRetryAttachment` 32 px in a 44 px target, three rows then two with the keyboard), back to the
  newest (40 px round, 12 px above the composer), the top fade under a host's floating row (with `showsTopBlurBand`).
- **Sheets:** `AgentSheet` (`isOpen`, `onClose`, `title`, `isTitleHidden`, `kind` → `data-sheet`, `isFullHeight`,
  `header`, `foot`, `initialFocus` `title` | `first` | a ref, `closeLabel`, `container`, `testId`), rows `AgentSheetRow`
  (`label`, `secondLine`, `icon`, `hasArrow`, `end`, `isSelected`, `disabled`, `onSelect`). Motion
  (`AGENT_SHEET_OPEN_MS` 240, `AGENT_SHEET_CLOSE_MS` 180, `AGENT_SHEET_FADE_MS` 120 under reduced motion), the drag
  (`shouldAgentSheetCloseAfterDrag`, `AGENT_SHEET_KEEP_OPEN_SHARE` 0.6), Escape for the top layer only, the focus trap,
  the focus back to the opener, ↑ ↓ through `data-agents-sheet-row`, the foot hidden with the keyboard. One layer at a
  time: `claimAgentPhoneLayer`, `closeAgentPhoneLayers`, `countOpenAgentPhoneLayers`. Roles `--agents-sheet-surface`,
  `--agents-sheet-shadow`, `--agents-sheet-veil`; the X `--agents-bg-cta`.
- **The package's own sheets:** the attach menu of `ComposerAttachButton` (with `items`: kind `attach`, rows
  `agent-attach-sheet-device` and `agent-attach-sheet-<item id>`), `AgentWindowSidePanel` (whole height; `kind`
  `history` focuses the title, `search` the field; `foot`; `isOpen` lets it slide down before the host unmounts it) and
  `AgentSidePaneSheet` (kind `details`; the tab rail scrolls; a host tab's `onClose` / `closeLabel` / `closeTestId` draw
  its own X, on every width).
- **The canvas:** a whole-screen dialog (`data-agents-phone-canvas`) with its own top row: `agent-canvas-back` ("Back to
  the chat", `closeCanvas(true)`), the title from `useCanvasLabel` cut in the middle (`MiddleEllipsisText`,
  `middleEllipsisPartsOf`; the last `MIDDLE_ELLIPSIS_KEPT_END_LENGTH` characters stay), the caption from `useCanvasCaption`, `agent-canvas-more` for the actions past
  `CANVAS_PHONE_SHOWN_ACTION_COUNT` (`useCanvasActions`, `CanvasAction`, `splitCanvasPhoneActions`; the bodies report
  through `CanvasHeadContext`, a `CanvasHeadReport` the pane provides; all from `/renderer`), the actions bar `agent-canvas-actions`.
  One icon button of the body sits beside "…" (between the title and "…", at the row's end without "…"):
  `useCanvasActions(actions, { primaryIconAction })`, a `CanvasPrimaryIconAction` (`icon`, `label`, `onSelect`,
  `testId`, the optional `disabled`; `CanvasActionsOptions`) drawn as the same 40 px round control in a 44 px target, `label` as
  accessible name and tooltip, the icon `aria-hidden`, `data-testid` = `testId`, `data-canvas-primary-icon-action`;
  pass a stable object, null shows none. Wider windows draw nothing new. `CanvasHeadReport.setPrimaryIconAction` is
  optional: a host's own provider without it ignores the button. It closes an open sheet, traps the focus, closes on Escape, and
  carries no composer (question of the design: no agent input inside a canvas on a phone). Its slide in is 240 ms (a
  fade under reduced motion); the close follows the host's `SplitView`.
- **Not the package's:** the host's top row and its "…" sheet (built with `AgentSheet`), the setup step line
  (`progressStepperSlot`).
- Text keys: "Attach", "Close", "Details", "Back to the chat", "More", "Close %label%", "Not uploaded", "%count% file",
  "%count% uploading", "%count% not uploaded", "Remove %fileName%", "Upload %fileName% again", "Try again"
  (`i18n-keys.json`).

## The agent composer bar — `AgentComposerBar`

The agent's input always open at the bottom of every page (web README › "The agent composer bar"). One mount in the
host's shell, outside the page, so a draft survives navigation. Built on `ConversationMessageInput` (`compact`,
`collapsed`, `onCollapsedPillWidthChange`); the voice start button comes in as `voiceStartButton`, so `/chat` keeps
importing nothing from `/voice`. Host steps: web README › "Host adoption of the composer bar".

- **Geometry.** Wide windows: bottom centre of the content area after `--ddd-content-inset-left`, mascot left outside
  the pill. Phone (`phoneMaxWidthPx`, default 767, a media query of its own, not `AgentsEnvironment.phoneLayout`): a band
  over the window that rests as the 48 px pill, ends `20px + --ddd-bottom-bar-menu-width` before the edge while a
  shell's bottom bar is there, and with the focus takes the row above the keyboard (`--ddd-keyboard-inset`, else
  `useAgentsKeyboardInset` as `--agents-composer-bar-keyboard-inset`).
- **Scroll shrink** (`useAgentComposerBarScrollCompact`): compact while a scroller moves down, full on the way up, at a
  scroller's top or end, after `restDelayMs` of rest, under the pointer and with the focus. The default listens to
  `scroll` in the capture phase on `document`, one last position per scroller (pages that scroll an inner container
  need no option); `scrollContainer` narrows it to one element.
- **State for the host's mascot** (`AgentComposerBarState`): `busy` (`isBusy`) > `focused` > `compact` > `idle`, as the
  `mascot` render function's argument and `data-agent-composer-bar-state`; the root also carries `data-layout`,
  `data-form`, `data-focused`, `data-compact`, `data-hidden`.
- **The bottom-bar contract** (`ddd-bottom-bar-contract.ts`): the attribute `data-ddd-bottom-bar` on `body` = `rest | composer | other`,
  `--ddd-bottom-bar-menu-width`, `--ddd-content-inset-left`, `--ddd-keyboard-inset`, `--ddd-bottom-bar-lift`,
  `body.agent-modal-open`, the event `ddd-bottom-bar-composer-focus` (`DDD_BOTTOM_BAR_COMPOSER_FOCUS_EVENT`) and the
  shell's layer `--layer-chrome` (the band at `calc(var(--layer-chrome, 30) + 1)`). The composer dispatches the event on
  every focus change (a shell that derives the attribute from its own state would otherwise write `other` once the
  keyboard is up), then writes only `composer` on focus and `rest` on blur, only while the attribute exists, never over
  `other` (`markDddBottomBarComposerFocus`). The composer also writes `--ddd-composer-band-height`
  (`DDD_COMPOSER_BAND_HEIGHT_PROPERTY`) on `<body>`: the room its band takes at the window's bottom (`0px` hidden,
  frozen while the phone band rides on the keyboard, removed on unmount), which the shell pads its content by. The shell package defines the same literals on its side;
  `_ddd-bottom-bar-contract.spec.ts` pins them and holds `scripts/check-package.mjs`'s `HOST_SHELL_CONTRACT_PROPERTIES`
  (the only non-`--agents-*` properties the stylesheet may read) equal to `DDD_BOTTOM_BAR_CONTRACT_PROPERTIES`. A new
  contract property goes into both lists and both packages.
- **Page bottom bars:** `data-agents-page-bottom-bar` (`face` / no value: face only, `hidden`) found by `body:has(…)`,
  or `useAgentComposerBarPageBottomBar(mode)`; `lift` publishes `--agents-composer-bar-page-lift`.
- **Send:** `onSubmit` (host), else `startConversation` of the client around with `agentSpaceKey`, then
  `onConversationStarted` and `onOpenConversation(id)`. Accepted sends blur the input.
- **Keyboard:** `keyboardShortcut` (⌘J / Ctrl+J, `isAgentComposerBarShortcut`) focuses the bar's input, else
  `onKeyboardShortcutWithoutInput`; `focusAgentsComposerInput(scope)` finds any package composer by
  `data-agents-composer-input` and waits for one to mount.
- **Face button:** exactly the mascot's box, no padding, line height or box shadow (a box shadow showed a second disc
  behind a non-round mascot); a shadow is the `filter` role `--agents-composer-bar-face-shadow`. No title tooltip while
  the first-visit bubble (`firstVisitHint`, `useAgentComposerBarFirstVisitHint`) shows.
- Roles: `--agents-composer-bar-pill`, `-glow`, `-face-size`, `-face-size-phone`, `-face-shadow`, `-hint-surface`,
  `-hint-shadow`, `-layer` (unset: one above `--layer-chrome`). Specs: `src/chat/AgentComposerBar/_AgentComposerBar.spec.tsx`.
