# @mgamadeus/ddd-agents

React frontend of [mgamadeus/ddd-agents](https://github.com/ddd-framework/ddd-agents), the agentic loop for backends
built with mgamadeus/ddd: the agent chat, the widget renderer and the composed-view kit. Released together with the
Composer package of the same version.

Pin the exact version, the same as the Composer package's. `latest` on npm is the newest major line; a release of an
older line published after it (a 2.x after 3.0.0) carries the dist-tag `release-<major>` (`release-2`) instead.

```bash
npm install @mgamadeus/ddd-agents@X.Y.Z @types/google.maps@^3.55.0 apexcharts@^3.41.0 dompurify@^3.4.0 \
  highlight.js@^11.12.0 katex@^0.19.0 mermaid@^12.2.0 react-apexcharts@'>=1.4.0 <1.6.0' react-markdown@^10.1.0 \
  remark-directive@^4.0.0 remark-gfm@^4.0.1 remark-parse@^11.0.0 unified@^11.0.5 unist-util-visit@^5.0.0
```

The second part is the peer set (React 19 assumed present). `@mgamadeus/ddd-admin-ui`, `@mgamadeus/ddd-web` and
`lucide-react` are optional peers: only `/voice/admin`, `/admin` and `/admin/chat-widgets` load them; `/admin/connections-api` loads
`@mgamadeus/ddd-admin-ui/logic/pure` alone, `/connections/pure` no package at all.
`react-apexcharts` stays below 1.6.0: from 1.6.0 it needs apexcharts 4, the package draws with apexcharts 3. It loads
behind a dynamic `import()` on the first chart drawn (as KaTeX and Mermaid): no entry imports it at load.
The agent skills come with the Composer package (`vendor/mgamadeus/ddd-agents/.claude/skills`), not with this one.

Entries: `@mgamadeus/ddd-agents` (provider and setup), `/provider` (the provider alone), `/chat`, `/renderer`, `/widgets`, `/kit`, `/contract`,
`/client`, `/client/testing`, `/preview`, `/image-render`, `/ui`, `/voice`, `/voice/admin`, `/admin`, `/admin/connections-api` (the connections api, wire types, values and OAuth helpers
without screens, icons or texts), `/connections/pure` (the request builders, wire types, values and OAuth helpers of
the connections without any package), `/admin/chat-widgets`, `/trace` (the trace blocks alone: no widget, no chart
library; "The trace blocks alone" below), and the stylesheet `@mgamadeus/ddd-agents/styles.css`
(import it once). Non-code files (widget documentation, preview fixtures, contracts, the node schema, the
sandbox frame, SCSS tokens) are exported one subpath per file at their path below `src`. Every widget the package
registers ships its widget doc (`<Name>ConversationWidget.md` with frontmatter `name` = the wire name, `emitter`,
`summary`, optional `canvas`, `status`, `featureFlag`): the widgets of `/widgets` and `/kit` below
`dist/files/widgets/` and `dist/files/kit/`, the opt-in widgets of `/admin/chat-widgets` (`FileSearchResults`,
`ScheduleOrderApproval`; frontmatter `registeredBy` names the registration function) below
`dist/files/admin-chat-widgets/`; `src/_widget-docs.spec.ts` keeps registry, docs and exports in step. Every widget
the package registers has preview fixtures (`<name>.preview-fixtures.json` next to it) or is named with its reason in
`src/preview/_widget-preview-fixture-coverage.spec.ts` (today `AttachedFiles` and `ImageGallery`). React 19 and the
libraries listed under `peerDependencies` come from the application.

The request stand-ins of `/preview` (`installWidgetPreviewRequests`) and `/image-render` (`installFrozenWidgetRequests`,
`installLiveWidgetRequests`) replace `XMLHttpRequest` (the transport of axios's browser adapter) until the returned
function is called; the preview and the live capture answer `fetch` as well. The frozen capture leaves `fetch` alone
unless asked: `installFrozenWidgetRequests(responses, fail, { interceptFetch: true })` for an application that reads
through `fetch`. No request needs to route through axios.

## The conversation client over HTTP

`createAgentsHttpConversationClient` (`/client`) binds the client port to the module's own conversation routes
(`AgentConversationReadsTrait`, `AgentConversationWritesTrait`, the application's start route of
`AgentConversationStartTrait`, optionally `AgentSelectableModelsTrait`):

```tsx
import { createAgentsHttpConversationClient } from "@mgamadeus/ddd-agents/client";

const client = createAgentsHttpConversationClient({
  baseUrl: "/api/agents/conversations", // the #[Route] of the application's conversations controller
  fetchOptions: () => ({ headers: { Authorization: `Bearer ${readAccessToken()}` } }), // read per request
});

<AgentsProvider client={client}><AgentChat /></AgentsProvider>;
```

| Port function | Route below `baseUrl` |
|---|---|
| `listConversations`, `listConversationsPage` | `GET /listAllConversations` (root conversations unless `includeDelegatedConversations`, `agentSpaceId` filter for a key above 0, `agentSpaceKind`, newest first; the page adds `totalCount` and, on request, `countsByAgentSpace` / `countsByAgentSpaceKind`) |
| `getConversationMetadata` | `GET /{id}` |
| `getConversationRunState` | `GET /{id}/runState` |
| `getNewestMessagesPage`, `getOlderMessagesPage`, `getChangedMessages` | `GET /{id}/messages` (query options `filters`, `orderBy`, `top`, `expand`) |
| `getConversationActivity` | `GET /{id}/activity` |
| `searchConversations` | `GET /search` (`agentSpaceKey` above 0 / `agentSpaceKind` of `ConversationSearchOptions`: the history filter of the list) |
| `searchConversationMessages` | `GET /{id}/messages/search` |
| `startConversation` | `POST /start`, or `POST /start/{agentSpaceKey}` for a key above 0 (`buildStartPath` changes it) |
| `postMessage`, `injectSignal`, `retryConversation` | `POST /{id}/postMessage`, `/{id}/injectSignal`, `/{id}/retry` |
| `renameConversation`, `deleteConversation` | `PATCH /{id}/title`, `DELETE /{id}` |
| `stopBackgroundJob` | `POST /{id}/backgroundJobs/{backgroundJobId}/stop` (`AgentConversationBackgroundJobsTrait`, which the application mounts beside the reads and writes) |
| `getStepConfirmation`, `executeStepConfirmation`, `discardStepConfirmation` | `GET /{id}/stepConfirmations/{stepConfirmationId}`, `POST …/execute` (`{ contentHash }`), `POST …/discard` (`AgentConversationStepConfirmationsTrait`, which the application mounts when `AI.ownerConsent.stepConfirmation.byButtonInChat` is on) |
| `getConversationConnections` | `GET /{id}/connections?connectionIds=…` (`AgentConversationConnectionsTrait`, which the application mounts for the `ConnectionStatus` widget and the stored connection lists) |
| `getSelectableModels` | `GET /selectable-models`, only with `hasSelectableModelsRoute: true` |
| `changeConversationModel` | `POST /{id}/model` (`AgentConversationModelChangeTrait`), only with `hasModelChangeRoute: true` |

A host chip of its own beside the model chip measures the composer row with `useIsAgentComposerRowNarrow` and its own
threshold (the space chip's `AGENT_SPACE_CHIP_ICON_ONLY_BELOW_ROW_WIDTH` is 480, per chip `iconOnlyBelowRowWidth`). A host chip that opens a layer (a sheet, a popover) anchors it at the composer row with `findAgentComposerRowElement(chipElement)`: the closest ancestor carrying `AGENTS_COMPOSER_ROW_ATTRIBUTE`, else the chip's parent, the row `useIsAgentComposerRowNarrow` measures.

Further options: `fetch` (default: the global one), `extraRequestParameters` (query parameters per operation),
`polling` (the intervals of the live updates, or `false` for a host with its own push transport), `clientContext`
(below). Attachments travel in
the message text (`composeAttachmentMessageText`). Every failure rejects with `AgentsClientError`: the `errorCode` of the
body first (`AI_BUDGET_REACHED`, `RATE_LIMIT_EXCEEDED`, `CONVERSATION_CLOSED`), then the status (429 with `Retry-After`,
404, 401/403, 5xx), a transport failure as `network`, a cancelled request as `other` / `REQUEST_ABORTED`. The wire types
(`Wire…`) and the mappers (`mapWireConversation`, `mapWireConversationMessage`, …) are exported for a binding of its own
over the same routes.

**Admin drive overrides and the decision layer.** `startConversation` and `postMessage` take
`adminDriveOverrides` (`ConversationAdminDriveOverrides`: `aiModelName`, `budgetBypass`, `decisionModelSkillPreload`,
`decisionModelTurnClosing`, `decisionModelOff`, `decisionModelReasoningEffort`, `decisionModelStallRecovery`,
`decisionModelReplyLanguage`, `planDynamicsAskDecisionModel`, `planDynamicsModelReceivesVerdict`); the HTTP binding
sends each as the query parameter of the same name, an override model over the request's `model`. The chat fills them
from the admin settings of the side pane (`getAgentAdminSettings()`, `agentAdminDriveOverridesOf()`); the server
honours them only while a validated admin operates the session and ignores them for everybody else. The conversation
read of an operating admin carries the decision layer: `AgentsConversation.decisionLayer`
(`ConversationDecisionLayerStatus`, mapped by `mapWireDecisionLayerStatus`).

**Background jobs.** The activity answer carries `ConversationActivity.runningBackgroundJobs`: the jobs of the
conversation whose end is not reported yet, oldest first, whatever the turn (`ConversationBackgroundJob`: id, kind,
label, state, live status and note, start, deadline, due time; states `CONVERSATION_BACKGROUND_JOB_STATES`, live
statuses `CONVERSATION_BACKGROUND_JOB_LIVE_STATUSES`, types `ConversationBackgroundJobState`,
`ConversationBackgroundJobLiveStatus`). The optional port function `stopBackgroundJob(conversationId,
backgroundJobId)` stops one job and answers `ConversationBackgroundJobStop` (`isStopped`, the job's `state`); the agent
reads the stop in its next turn, it is not woken. `withPollingChangeSubscription` and
`createInMemoryAgentsConversationClient` pass it through. Wire shapes and mappers for a binding of its own:
`WireBackgroundJob`, `WireBackgroundJobStopResponse`, `mapWireBackgroundJob`, `mapWireRunningBackgroundJobs`,
`mapWireBackgroundJobStop`.

**Steps that wait for the owner's click.** The widget `OwnerStepConfirmation` (a stored step of a tool's consent
step) reads and acts through three optional port functions: `getStepConfirmation(conversationId, stepConfirmationId)`
answers `ConversationStepConfirmation` (two lines and their text keys `ConversationStepConfirmationLine`, state
`ConversationStepConfirmationStatus` of `CONVERSATION_STEP_CONFIRMATION_STATUSES`, hash, result excerpt);
`executeStepConfirmation(conversationId, stepConfirmationId, contentHash)` runs exactly the step shown (the server
refuses a changed step with HTTP 400 and a closed one with 403) and `discardStepConfirmation(…)` says no; both answer
the step as stored. No chat message is sent: the server signals the conversation. A binding without
`getStepConfirmation` shows the widget as one line that the step cannot be confirmed here; one without the two actions
shows the step without buttons. `withPollingChangeSubscription` passes them through (an action reads at once) and
`createInMemoryAgentsConversationClient` serves them from `RecordedConversation.stepConfirmations`. Wire shapes and
mapper for a binding of its own: `WireStepConfirmationResponse`, `WireStepConfirmation`, `WireOwnerConsentLine`,
`mapWireStepConfirmation`. A step may carry `preview` (`ConversationStepPreview`: `kind` and `data`; wire
`WireStepPreview`, mapper `mapWireStepPreview`): `OwnerStepConfirmation` draws the body registered for the kind
(`registerStepPreviewBody()` / `findStepPreviewBody()`, the head with `registerStepPreviewHeader()`, the Run button's
name with `registerStepPreviewRunAction()`, all from `./widgets`; the package draws `DRIVE_ITEM_CHANGE` and `CHAT_POST`, the whole text of a chat post), an unknown
kind shows the two lines. A tool's typed proposal (`CalendarEventProposal`, `ContactChangeProposal`, `MailDraftPreview`)
is bound to the same stored step and runs and discards through the same three port functions (`StepProposalShell`
frames a host's own proposal).

**Live connection state.** The optional port function `getConversationConnections(conversationId, connectionIds)`
answers `ConversationConnectionStatus[]` (status, levels per capability `ConversationConnectionCapabilityLevel`, the
default flag, the last error, `mayManage`) for the connections the viewer reaches in the conversation's space; one it
does not reach is left out. `ConnectionStatus` reads it, and the stored connection lists (mail, calendar, contacts) read
it once to dim a list whose connection expired (`useSnapshotConnection`). Without it `ConnectionStatus` says the state
cannot be read here and the lists show as stored. `withPollingChangeSubscription` passes it through,
`createInMemoryAgentsConversationClient` serves `RecordedConversation.connections`. Wire shapes and mapper:
`WireConversationConnectionsResponse`, `WireConnectionStatusView`, `WireConnectionCapabilityLevel`,
`mapWireConversationConnections`.

**Client context.** `clientContext(operation)` tells the agent what the owner sees: it is read on every start, posted
message and injected signal and sent as the body field `clientContext` — the route path, the route parameters (a flat
map), the record kind and id, the tab (`AgentsClientContext`). The server stores it on that owner message, and the agent
reads the newest one as one line beside the owner's newest message (never part of the transcript). Caps
(`AGENTS_CLIENT_CONTEXT_LIMITS`): 512 characters for the path and for the parameters as `name=value&…`, at most 20
parameters, 64 for the kind and the tab, 128 for the id. The binding leaves out a field over its cap or with a control
character, never cuts it (`mapClientContextToWire`), so a send never fails on it; the server refuses such a field with
HTTP 400.

```ts
const client = createAgentsHttpConversationClient({
  baseUrl: "/api/agents/conversations",
  clientContext: () => ({ routePath: location.pathname, routeParameters: readRouteParameters(), recordKind: "ticket", recordId: currentTicketId, tab: currentTab }),
});
```

**Live updates.** The client comes with the polling default over `GET /{id}/runState`, which reads at once after a post,
a signal or a retry the server accepted. A binding of its own gets the same from `withPollingChangeSubscription(client)`;
the port's optional `getConversationRunState` is read before `getConversationMetadata` when a binding has it.
`useAgentsConversationClient()` (`/client`, `/chat`, the root and `/provider`) returns the client of the chat around —
the one of `AgentsProvider`, or the `client` an `AgentChat` got as a prop.

### A binding of its own (adapter)

A host may serve the port from its own data layer instead (its API client, its store), with the wire types and the
mappers above. One trap with RTK Query: a binding that reads with forced refetches and holds no subscription (a
`initiate(…, { forceRefetch: true })` per port read, unsubscribed at once) must **not** set `keepUnusedDataFor: 0` on
those endpoints. With 0 the store drops the cache entry the moment the first read ends and aborts a request still in
flight when a second read of the same key arrives — the chat then shows an empty conversation after a page load with a
conversation in the URL. Keep the default (or any value above 0) and let the forced reads refresh the entry.

A binding of its own that serves `Agent.UI` calls the functions the HTTP binding is built from (`/client`):
`buildAgentUIRunStateQuery(uiClient)` (the query `clientId` and `uiStateJson` of `GET /{id}/runState`),
`buildAgentUIWriteBodyFields(uiClient)` (the body fields `clientId` and `uiState` of a start, a posted message and an
injected signal), `acceptAgentUIRunStateDeliveries(conversationId, response, uiClient, postAnswer, onRealtimeMessage)`
(hands the run state's `clientToolRequest` and the client tool requests among its `realtimeMessages` to the UI client,
other types to `onRealtimeMessage`), and for the answer `POST` `buildClientToolRequestAnswerPath(conversationId,
requestId)` with `buildClientToolRequestAnswerBody(uiClient, answer)` (`WireClientToolRequestAnswerBody`; the poster's
shape is `ClientToolRequestAnswerPoster`, the query and body field types `AgentUIRunStateQuery`,
`AgentUIWriteBodyFields`).

## Agent.UI on the client (`/ui`)

The UI tools of the agent (`getCurrentScreen`, `listScreens`, `openScreen`, `highlightOnScreen`, optionally
`setAgentWindowMode` and `actOnScreen`) send requests to the user's open client; `useAgentUIClient(adapters)` runs them and the
conversation client posts the answers (`createAgentsHttpConversationClient({ uiClient })`).

```ts
const uiClient = useAgentUIClient({
  targets: createDomScreenTargetSource(),            // the data-agent-anchor marks of the navigation
  navigator, reader, highlighter,                    // the application's router, DomScreenReader, DomScreenHighlighter
  isVisible: () => document.visibilityState === 'visible',
  picture: createDomScreenPictureCapturer(),          // optional: getCurrentScreen(format: picture)
  pathGuide: createDomScreenPathGuide({ findPathElements, currentRoute }), // optional
  agentWindow: createAgentWindowAdapter({ getMode, applyMode, modes: ['docked', 'aside'] }), // optional
  actions: new DomScreenActor({ registry, currentLocation, describeBlockers, highlighter, describeAction, settle }), // optional: actOnScreen
});
```

**The DOM client in one hook.** `useDomAgentUIClient(options)` builds the same client from the package's blocks, so an
application does not wire them itself: the `data-agent-anchor` marks as targets, a navigator over the application's
router and the URL query (`open` writes the target's route with its filters, `applyFilters` changes only the given
keys, both wait until the route arrived and the root shows no `aria-busy="true"`), `DomScreenReader` with the main
menu, `DomScreenHighlighter`, `DomScreenActor`, the picture capturer, the path guide (default: the menu groups above
the target's entry, then the entry) and the agent-window adapter, all on one reference registry. The application gives
five things; every function is read at the call, so a new object per render is fine and the client stays the same:

```ts
const uiClient = useDomAgentUIClient({
  navigate: href => router.push(href),               // the application's router
  currentRoute: () => pathname,                       // the path, without basePath and query
  findMainMenu: () => document.querySelector('[data-main-menu]'), // entries data-nav-key, groups data-nav-group
  window: { modes: ['full', 'compact', 'closed', 'aside'], getMode, applyMode, stepAsideFor: ['OPEN_TARGET', 'HIGHLIGHT', 'ACT_ON_SCREEN'] },
  texts: {
    announceMark: labels => t('The assistant marked: %labels%', { labels: labels.join(', ') }),
    describeAction: (action, label) => t('The assistant presses %label%', { label }), // optional
    describeAgentWindow: () => describeWindowPlace(),  // optional: "full screen: it covers the page"
  },
  filters: { orders: [{ key: 'status', values: ['OPEN', 'DONE'] }] }, // optional: filter values per target key
  views: { orders: ['table', 'board'] },              // optional: views per target key
});
const client = createAgentsHttpConversationClient({ baseUrl, uiClient });
```

`DomAgentUIClientOptions` also takes, each optional: `screenTargetSource` (targets of the application's own route
table), `navigator` (a navigator of its own, e.g. the one of `@mgamadeus/ddd-admin-ui`'s `useAdminUiAgentScreen`, with
`describeBlockers`, `describeUnsavedChanges`, `describeFilters`, `findRoot`, `settle`, `uiStateSource` and `highlighter`
(`getOccludingRect`, `onHighlight`) from its other parts), `findPathElements`, `isVisible` and `requestHandlers`.
Without them: an open modal dialog outside `data-agent-skip` blocks leaving the screen (`DIALOG_OPEN`), unsaved changes
read `unknown`, the content root is `<main>`, the UI state names the route, the open target's tab and `?view=`.

- **Filter values**: a `ScreenTargetFilter` may say what its value is: `values` (the stored values of an enumeration
  or a sort), `multiple` (a comma list of them), `hint` (`date YYYY-MM-DD`, `id`) and `tabs` (the tabs of a record
  screen whose list the filter belongs to; `screenTargetFiltersOfTab(target, tab)`). `listScreens` names them when the
  search is narrowed to at most `MAX_TARGETS_WITH_FILTER_VALUES` screens, and always for the screen whose key is the
  search text (`formatScreenTargetFilterValues`); a catalogue too long for full lines lists every screen in a short
  line (`formatScreenTargetShortLine`) instead of leaving screens out; an
  opened screen leaves out a value its filter does not take and says so (`details.filtersNotSet`); `setFilters`
  refuses one with `UNKNOWN_FILTER_VALUE`. A navigator that answers `currentTarget()` returns the target with the
  filters of the open tab only, and `describeFilters` names their values in the read.
- **Screen actions** (`actOnScreen`, off on the server unless `AI.agentUI.screenActionRequests`): with the `actions`
  adapter the agent can sort a table, open a row, switch a tab and press a button, and with a navigator that answers
  `currentTarget()` and `applyFilters(target, filters)` set the URL filters the open screen's target declares.
  `DomScreenActor` acts only on an element that declares the action and that a reference of the newest read names; it
  takes no selector, types nothing and submits no form:

  | Declaration | Reference | Action |
  |---|---|---|
  | `data-agent-action="sort"` `data-agent-action-key="created"` on the sort control (the state: `aria-sort` of its cell) | `col.created` | `sort` (`asc`, `desc`, `none`) |
  | `data-agent-action="open"` on the element with `data-row-key` | `row.<key>` | `openRow` |
  | `data-agent-action="tab"` `data-agent-action-key="crashes"`, or `role="tab"` | `t.crashes` | `switchTab` |
  | `data-agent-action="press"` `data-agent-action-key="load-more"` `data-agent-action-effect="view"` | `act.load-more` | `press` |

  A button with any other effect, or without a declaration, is never pressed (`WRITE_ACTION`, `NOT_DECLARED`): declare
  `view` only for a button that changes nothing stored. Before it acts the actor marks the element (the highlighter,
  with the note of `describeAction(action, label)`, which the application translates) and waits `ACTION_MARK_BEAT_MS`;
  unsaved changes block what leaves the screen, an open dialog everything outside it. The reader lists what is
  declared (`Filters`, `Tabs`, `Sort`, `Actions` lines; `describeFilters` names the filters and their URL values), so a
  screen without declarations offers nothing. `@mgamadeus/ddd-admin-ui` declares its tables, tabs and filter buttons
  and brings the navigator and the actor's options.

- A mark: `<a href="/orders" data-agent-anchor="orders" data-agent-group="Sales" data-agent-filters="customerId">`;
  further attributes `data-agent-label`, `data-agent-route` (`/orders/:orderId`), `data-agent-parameters`,
  `data-agent-tabs`, `data-agent-views`, `data-agent-anchor-group` (with `groupKey`).
- In a picture, passwords show as dots, `data-agent-secret` content is blanked and `data-agent-skip` elements are left
  out (mark the agent window `data-agent-skip`); what a picture cannot show is `PICTURE_LIMITATIONS`.
- The agent window steps aside before a screen is opened, marked or pictured, and comes back after a picture. Its
  mode (`getMode`) and the browser size ride with the UI state into the `[SIGNAL:ui]` note.
- `new DomScreenReader({ findRoot, currentLocation, describeUnsavedChanges, registry, findNavigation,
  describeAgentWindow })`: `findNavigation` returns the main menu (entries `data-nav-key`, groups `data-nav-group`,
  read as `nav.<key>`), `describeAgentWindow` says where the agent window is (`full screen: it covers the page`).
- A picture shows the browser window only: elements out of view are not copied.
- A host push transport hands each message to `acceptArrivedRealtimeMessage(conversationId, message, uiClient, sendAnswer)`;
  without one the run-state read delivers. A transport that only pings calls
  `readRunStateAfterClientToolRequestPing(conversationId, client.getConversationRunState, uiClient)`: a read that
  finds no request is repeated once after `CLIENT_TOOL_REQUEST_PING_REREAD_DELAY_MS` (400 ms).
- A client that shows no conversation reads the messages addressed to its account (e.g. a call's ring) with
  `createAccountRealtimePoll({ readAccountRealtime: client.getAccountRealtimeMessages, onMessage, onMessageCleared,
  onListenerCredential, isTransportBound })`: a read at once, then every 5 s while no transport is bound; `onMessage`
  gets each message once, `onMessageCleared` each message a read finds gone, once (the answer holds no message of its
  type and key any more: it was answered or withdrawn on the server, or its time is over; a replacement is an arrival).
  `poll.subscribe({ onMessage, onMessageCleared })` adds a subscriber after the poll was created: it gets the messages
  open now, then every arrival, and the clear only of a message it was handed (a message past its `secondsLeft` when
  the subscriber came is not handed to it, and neither is its clear); the function it returns removes it.
  A transport hands what it carries to `poll.acceptArrivedMessage(message)`; one that only pings calls
  `poll.readAfterPing()` (one re-read after 400 ms when nothing new arrived); while a transport is bound, only such a
  read or `poll.readNow()` tells a clear. The account read always states a client id (query parameter `clientId`, as
  on the run-state read): the server knows a client that only polls by that id. The HTTP binding decides which: the
  `clientId` option of the poll (`createAccountRealtimePoll({ …, clientId })`, for a host that manages its own ids),
  else the id of its `uiClient`, else an id it creates once and keeps while it lives. The conversation reads state a
  client id only with a `uiClient`. `runClientToolRequestForDevelopment(uiClient, 'LIST_TARGETS')` tries the
  adapters without a model.

## Texts and translations

Every interface text of the package goes through `AgentsEnvironment.texts.translate(key, replacements, context)`; the key
is the English text with `%placeholders%`, `context` the plural category (`one` / `other`) where a count decides.
`@mgamadeus/ddd-agents/i18n-keys.json` lists every key: `key`, `defaultText`, `placeholders`, `contexts`, `usedIn` (the
source files). `contexts` names every context the key is asked in (a plural category, or the context an admin screen
gives a word); a key asked only without a context has `contexts: []`, and a key asked with a context in one place and
without one in another lists that use as the empty context `""` (first), so an export that keys a text with a context as
`<text>__<context>` keeps the plain `<text>` too. A counted text of the trace blocks has one key per form, each asked with its category
(`%count% step` with `one`, `%count% steps` with `other`), so the English default reads right as it is. A key written as its
singular and asked in both `one` and `other` (`%count% contact`) lists its English plural as `defaultTextOther`; a key with a translator's note (where it shows,
what it means; `src/provider/i18n-hints.json`) carries it as `hint`. A hint names no audience ("the AI assistant", never "the admin's AI assistant"): a host's users may be admins or customers. Every new key needs that note: the build
(`scripts/i18n-keys.mjs --check`) fails on a key without one, except the older keys listed in
`scripts/i18n-keys-without-hint.json`, a list that only shrinks. A key is also a host's app translation key as it
stands: the build fails on a key longer than 255 characters (the key column of the translations) and on a key holding
markup like `<id>` (a host's import strips it; write `ID` or a `%placeholder%`). The
package default shows the English plural for `other`, and `readEnglishDefaultText(key, context)` (root and `/provider`) gives it to a
host's `translate` that falls back to the key. Set `texts` app-wide (`setAgentsEnvironment`) or per subtree (`<AgentsProvider environment={{ texts }}>`).

```ts
setAgentsEnvironment({
  texts: { translate: (key, replacements) => fillPlaceholders(dictionary[key] ?? key, replacements) },
});
```

Icon-only buttons carry their accessible name through the same function (the composer's send button: `Send message`;
the scroll-to-latest button beside it: `Scroll to the latest message`). In the package, `pnpm i18n-keys` rewrites the manifest from the sources; the build and the specs fail when it is stale. A
key the generator cannot see as a literal is wrapped in `textKey("…")`; a marker that no translate call of its file
reaches (a table of labels another file reads) counts as asked without a context, or in the context of its second
argument (`textKey("Calendar", "some-context")`). A literal key's context is a literal too
(`t("Columns", { context: "agent-conversation-column" })`), never a constant: a host's text export cannot see a
context held in a constant, so the text stays English there; `_i18n-keys.spec.ts` refuses such a call. Before 0.26.1 such a marker counted as no use, so a widget text that an
admin screen also asks with a context lacked its plain key (`""`) in the manifest. The admin screens of `/voice/admin` and `/admin` are the
exception to the first sentence: they ask the text function of `@mgamadeus/ddd-admin-ui` (see there); the manifest lists
their keys with their contexts.

## Links, entities and default components

- `AgentsEnvironment.onNavigate(href, event)` decides where every package link goes — Markdown links, sources, kit links
  and the links opened by code (a video's watch page, an `openUrl` action, a gallery image when neither the app's
  lightbox nor the file viewer can open it). Return `true` when the host navigated (an in-app route), `false` for the
  default new tab. `AgentsLink` and `useAgentsLinkNavigation()` give a host's own widget the same behaviour.
- `AgentsEnvironment.reconnectConnection(target)` (an `AgentsConnectionReconnectTarget`: `connectionId`, `provider`,
  `status`) starts the app's consent flow (or the resume of a paused connection) for the "Reconnect" of
  `ConnectionStatus` and of a dimmed connection list; resolve `true` once the flow completed, return nothing when it
  leaves the page. `AgentsEnvironment.openConnectionSettings(connectionId)` opens the app's settings of one connection.
  Without them the widgets show the state without those buttons (`canReconnectConnection()`,
  `canOpenConnectionSettings()`).
- `AgentsEnvironment.showsProposalEyebrow` (default `true`): a widget in which the agent proposes a step (today
  `ExtendConnectionPermission`, both forms) shows a line above its content, "%agentName% suggests" with
  `AgentsEnvironment.agentDisplayName`, "Suggested by the agent" without one (both text keys in `i18n-keys.json`);
  `false` hides the line. Its colour is the role `--agents-proposal-eyebrow-color` (Stylesheet and theme,
  "Design-language roles").
- `AgentsEnvironment.onOpenEntity(target)` opens the entity of an `openEntity` action on a host route; return `false` to
  open the `entityDetail` canvas as before.
- `AgentsEnvironment.markdownImageHosts` lists the hosts an image in model Markdown may load from (`cdn.example.com`,
  `*.example.com`, https only), beside the page's own origin and inline raster `data:` images. Any other image renders
  as a link: model text is foreign, and an image URL would carry what the model knows to that host.
- `DEFAULT_AGENTS_COMPONENTS` (root, `/provider`) holds the package's default components, so a replacement can wrap one;
  `MarkdownLink` (`/renderer`) is the chat's link component, which a `Markdown` replacement receives as `components.a`.
- An `Icon` replacement receives every name of `AGENTS_ICON_NAMES` (`AgentsIconName`, root and `/provider`). A release
  that adds a name breaks a replacement that maps every name exhaustively (`Record<AgentsIconName, …>`) until it maps
  the new one (0.23.0: `folder`; 0.37.0: `chevronLeft`, `zoomIn`, `zoomOut` of the file viewer — map
  `chevronLeft` to a glyph that points left, never to a host's caret whose direction differs); a fallback for unknown
  names, or `DEFAULT_AGENTS_COMPONENTS.Icon`, needs nothing.
- The form controls (`Checkbox`, `TextInput`, `TextArea`, `RadioGroup`, `Select`, `Tabs`, `DateInput`) take an optional
  `size` (`AgentsControlSize`: `default` | `compact`) and `className`. `compact` is the dense form of a settings pane:
  fields 32 px high, segments (a `Tabs` tab) 28 px, text 13 px; the package's own controls draw it with their
  `--compact` class (`agents-select--compact`, `agents-tabs--compact`, …) and put `className` on their root. The admin
  settings tab (`AgentAdminSettingsPane`) passes `compact` itself. A host binding maps it to its library's small size —
  e.g. `size={props.size === "compact" ? "sm" : "md"}` on its select, its segmented control's small size, `text-[13px]`
  — and passes `className` to its root; a binding that ignores both still works (the control keeps its usual size).

## Drive file cards (`DriveFiles`)

The widget `DriveFiles` (written by the tool `showFiles`) shows files of a drive store as cards: name, type, size,
date, a thumbnail, open (an office file opens its PDF twin of the same name, else it only downloads), download and a
link to the file's place in the host's drive screen. The block names a store and references only; the cards are read
through the source the host registers once, before the first chat:

```ts
import { registerDriveFileCardsSource } from "@mgamadeus/ddd-agents";

registerDriveFileCardsSource({
  readFileCards: (request, signal) => …,     // DriveFileCard[] of the block, under the viewer's rights
  readFileContent: (card, disposition) => …, // { url, fileName? }: "inline" opens, "attachment" downloads
  buildDriveScreenHref: (card) => …,         // optional: the screen link when a card carries no openLink
});
```

Without a source the card says the drive is not connected. Files of the block the store no longer answers (removed
since, or not open to the viewer) are counted in a line under the readable cards ("1 file shown here was removed, or
you may not open it.", test id `drive-files-widget-removed`); none readable shows "No file to show". A failed open or
download reads the block's cards again, so a deleted file does not stay as a live row. A card's `openLink` is followed only as a path of this app
or a same-origin URL, through `onNavigate`. A cloud drive host uses the source of `@mgamadeus/ddd-clouddrive/agents`.

A source that needs the page's store (a store bound only inside the agent window) implements the optional hook
`useSourceBinding`: every place a card renders calls it first (`DriveFileCardsSourceBinding`, also the read-only view
of a conversation). A read that has not settled after `DRIVE_FILE_CARDS_READ_TIMEOUT_MS` (20 s) fails with
`DRIVE_FILE_CARDS_READ_TIMED_OUT` (`readFileCardsWithinTimeout`) and the card shows its error with a retry. A card may
carry `openAtLocation` (`DriveFileLocation`: `page`, `slide`, `sheet` or `line`, 1-based): a store's canvas opener
opens the file there (a hit of the file search does so).

A row's thumbnail (or type tile), name and facts line are ONE button, "Preview <name>" (Enter and Space, test id
`drive-files-widget-preview`), that does what the row's open button does: the store's canvas (below), else the file
viewer for a picture, else the new tab. A row that opens nothing has no such button; download and "show in the drive"
stay their own buttons beside it. The button's accessible name is a hidden "Preview" plus the visible name, its
description the facts and state (`aria-labelledby` / `aria-describedby`); a failed open or download is an alert under
the text, outside the button; the open button stays clickable but leaves the tab order, one keyboard stop per row for
the preview. Any `WidgetListRow` does the same with `primaryAction` (`{ onActivate, actionLabel, testId }`; an alert
goes into its `note`, never into the button); the chips of the owner's message (`AttachedFiles` without the design language) use the same button on a
file with a preview (`attached-files-widget-preview`).

A store can open its files and folders in the canvas beside the chat instead of a new tab. It registers a canvas kind
and an opener for its store name; stores without an opener keep the tab and the download:

```ts
import { registerCanvasKind, registerDriveFileCanvasOpener } from "@mgamadeus/ddd-agents";
import { canvasInstanceIdForReference, referenceOfCanvasInstanceId } from "@mgamadeus/ddd-agents/renderer";

registerCanvasKind({
  canvasId: "exampleDriveFile",
  behaviour: { lifetime: "pinned", layout: "split", narrowViewport: "overlay", fullBleed: false },
  body: ({ canvas }) => <FileViewer reference={referenceOfCanvasInstanceId(canvas.instanceId)} />,
  openedByWidgets: ["DriveFiles"],
});
registerDriveFileCanvasOpener("drive", (card) =>
  card.isFolder ? null : { canvasId: "exampleDriveFile", instanceId: canvasInstanceIdForReference("exampleDriveFile", card.reference) },
);
```

The opener answers per entry (`null` = no canvas for this one); the instance id carries the store's reference only, and
the body reads the file itself under the viewer's rights.

A `DriveFiles` row finds the opener by the block's `store`. A file named only by its reference (the files of the
owner's message, `AttachedFiles`) finds it by the reference: the opener registered under the reference's source
(`drive` of `drive/812`), else the store the host mapped that source to (`registerDriveFileReferenceSource(source,
store)`), else the store that declared the source with its opener (`registerDriveFileCanvasOpener(store, opener, {
referenceSources: ["drive", "external"] })`, `DriveFileCanvasOpenerOptions`). A store whose name differs from the
source of its references (store `clouddrive`, references `drive/…`) declares its sources, or the host maps them:

```ts
registerDriveFileReferenceSource("drive", "clouddrive"); // the files of the owner's message open in that store's canvas
```

`driveFileStoreOfReference(reference)`, `readDriveFileCanvasOpenerOfReference(reference)`, `referenceSourceOf(reference)`
and `unregisterDriveFileReferenceSource(source)` (`/widgets`) answer and undo the same; `driveFileCanvasTargetOf(null,
card, messageId)` resolves by the reference. `@mgamadeus/ddd-clouddrive/agents` brings both for the cloud
drive (`registerCloudDriveFileCanvas`).

The pure helpers of the cards come from `/widgets`: `parseDriveFilesPayload`, `driveFileFamilyOf`,
`driveFileTypeLabelOf`, `formatDriveFileSize`, `driveFileCardToOpen`, `safeDriveFileOpenLink`, `nodeIdOfReference`,
`isDriveFileCardExpired` and `parseDriveDateTimeMs` (the milliseconds of an offsetless UTC `Y-m-d H:i:s` or an ISO
date-time, `null` for anything else: how the card reads `modifiedAt` and `urlsExpireAt`).

## Pictures of files by reference (`ImageGallery`, `AttachedFiles`)

The widgets that show files by reference (`<source>/<id>`) read their pictures through one source the host registers
before the first chat; the block never holds a URL (an `AttachedFile` with `isFolder: true` is a whole folder: its chip
shows the icon `folder` and reads no picture):

```ts
import { registerFilePreviewSource } from "@mgamadeus/ddd-agents";

registerFilePreviewSource({
  // variant: "THUMBNAIL" (a small tile), "TILE" (a wider tile) or "PREVIEW" (the file viewer); context.agentSpaceKey: the conversation's agent space
  readPictureUrl: (reference, variant, signal, context) =>
    fetchPictureAsObjectUrl(`/api/agent-spaces/${context?.agentSpaceKey}/files/${reference}?variant=${variant}`, signal),
});
```

`context` (`FilePreviewReadContext`) carries `agentSpaceKey`, the key of the agent space of the conversation the widget
is shown in (the backend's `agentSpaceId`): the chat's agent space, else the active one
(`AgentsEnvironment.useActiveAgentSpaceKey`); absent when neither is known. The package always passes the object; a
source written for three arguments keeps working. Without a source a tile says the files are not connected. A widget
of the host reads a picture with `useFilePictureUrl(reference, variant, { agentSpaceKey? })` (options
`FilePictureUrlOptions`: a positive `agentSpaceKey` replaces the conversation's) and the conversation's agent space with
`useFilePreviewAgentSpaceKey()` (all `/widgets`). A source whose route needs the agent space rejects when
`context.agentSpaceKey` is absent (the tile shows the read as failed) instead of building a URL without it.

Sizes (`FilePreviewVariant`, the variants of Core's file route): `THUMBNAIL` (≤ 320 px) for a tile up to
`FILE_PREVIEW_THUMBNAIL_MAX_TILE_WIDTH` (200) CSS pixels, `TILE` (≤ 960 px, ddd ≥ 4.6.0) for a wider one
(`filePreviewVariantOfTileWidth()`), `PREVIEW` (≤ 2048 px) for the file viewer. The gallery reads `TILE` in its one- and
two-column grids and grows a small tile to `TILE` once it is measured wider; the attached-files block reads `TILE`
except the two small tiles of three. A source passes the variant to the route as `variant=`; a `TILE` read it rejects
with status 400 (`status` or `response.status` of the rejection: a host on a Core before 4.6.0) or without a status is
read again as `PREVIEW` (`isTileVariantRefusal()`). A `DriveFiles` card shows the store's picture
(`thumbnailUrl`, else `tileUrl`) of any file, a PDF or Office document too (its first page); without a picture the
first lines of a text, code, CSV or Markdown file (`previewExcerpt`, `driveFileExcerptOf()`) as plain text in a
monospace block, else the type tile.

An `ImageGallery` shows at most `IMAGE_GALLERY_MAX_FILES` (12) pictures when the owner picks (`selection` `one` /
`many`, tiles A–L) and at most `IMAGE_GALLERY_MAX_FILES_WITHOUT_SELECTION` (36) when it is only looked at (`selection`
`none`, the tiles after the twelfth numbered 13, 14, …) — the backend's
`ImageGalleryConversationWidget::MAX_FILES_WITHOUT_SELECTION`; a file beyond the maximum is left out (both `/widgets`).

### The files of the own message and the file viewer

Every picture of the package opens in one viewer, `FileViewer` (`/widgets`): over the whole page on a dark veil, never
in the canvas. A picture of an `AttachedFiles` block, the enlarge of an `ImageGallery` tile (test id
`<testId>-lightbox`, as before), a picture of a `DriveFiles` block without a canvas of its store (the row's eye button
`drive-files-widget-open-viewer`, read through the store's `readFileContent`), and `openImageGallery` while the app
sets no `AgentsEnvironment.openImageGallery` (then in a root of its own, `openFileViewerOverPage` /
`closeFileViewerOverPage`, `fileViewerPicturesOfGalleryImages`; an app's own lightbox still wins). The head shows the
name, "2 of 4", the zoom (out, the level or "Fit", in), full screen, "Download", "Show in Files" and close; the stage
the picture with round arrows (`chevronLeft`, `chevronRight`); the row every picture as a thumbnail. Zoom: fit, 100 %,
200 %, 400 % by + and − (`nextFileViewerZoomStepOf`, `previousFileViewerZoomStepOf`, `FILE_VIEWER_ZOOM_STEPS`,
`FILE_VIEWER_MAX_SCALE`), the wheel and a pinch continuously at the pointer (`fileViewerScaleAfterWheel`,
`fileViewerOffsetAfterZoomAt`), a double click or tap between fit and 100 %; a zoomed picture is dragged inside its
edges (`clampFileViewerOffset`, `clampFileViewerScale`, `fileViewerFitScaleOf`, `isFileViewerZoomedIn`,
`fileViewerZoomPercentOf`) and the mini map frames the part (`fileViewerVisibleFrameOf`; `FileViewerSize`,
`FileViewerPoint`, `FileViewerFrame`). Keys (`fileViewerKeyActionOf`, `FILE_VIEWER_KEY_ACTIONS`, `FileViewerKeyAction`):
← → previous / next (while zoomed they move the picture by `FILE_VIEWER_KEY_PAN_STEP_PX`), PageUp / PageDown,
Home / End, + − 0 1, Esc. "Loading picture …", "The picture cannot be loaded right now." with "Try again". It is a modal
dialog named by the file; Tab stays inside, its keys and clicks never reach the page behind, the focus returns to the opener;
reduced motion fades instead of sliding. In the phone layout (`phoneLayout`) the arrows, the zoom buttons and the map
give way to swipes, a pinch and a swipe down that closes, and the two actions sit as pills at the bottom.

A picture (`FileViewerPicture`) is read by its `url` (web, `blob:` and raster `data:` addresses only,
`isFileViewerPictureUrl`), else by `readUrl` (a store's own URL; keep the function stable), else by its `reference`
through the `FilePreviewSource` (`PREVIEW` on the stage, `THUMBNAIL` in the row; `thumbnailUrl` for the row);
`useFileViewerPictureUrl`, `fileViewerPictureKeyOf`. "Download" and "Show in Files" are offered for a picture with a
reference only, and only when the app sets the hooks:

```ts
setAgentsEnvironment({
  // the original under the viewer's rights; reject when it failed (the viewer says so under its head)
  downloadFile: ({ reference, name, agentSpaceKey }) => downloadFromOwnRoute(reference, name, agentSpaceKey),
  // the app's file screen at the file's folder; anything but false closes the viewer
  showFileInFiles: async ({ reference, agentSpaceKey }) => navigateToFolderOf(reference, agentSpaceKey),
});
```

`AgentsFileTarget` carries `reference`, `name` and `agentSpaceKey` (the conversation's, as `FilePreviewReadContext`);
`canDownloadFile()`, `downloadFile()`, `canShowFileInFiles()`, `showFileInFiles()` (root, `/provider`) ask the hooks.
`FileViewer` itself takes `onDownload` / `onShowInFiles` instead, for a caller with its own actions.

**The design language switches the markup.** `useAgentsDesignLanguage()` (`isAgentsDesignLanguageOn()`,
`AGENTS_DESIGN_LANGUAGE_ATTRIBUTE`; root and `/provider`) answers whether `data-agents-design-language` — the same
opt-in the stylesheet's rules hang on — is set on `body` or the root element, and follows it. One surface switches on
its own, the page staying as it is, in either of two ways:

```tsx
// the package's wrapper: the attribute for the stylesheet (a box-less `display: contents` element) and the markup switch by context
<AgentsDesignLanguageScope isOn={isNewLookOn}>
  <AgentChat … />
</AgentsDesignLanguageScope>
// or the attribute on the host's own element: parts read their nearest ancestor that carries it
<section data-agents-design-language="">…</section>
```

`AgentsDesignLanguageScope` (`AgentsDesignLanguageScopeProps`: `isOn`, default true; `className`, `testId`) is read
through context, no DOM read. For the attribute on a host's element a part uses `useScopedAgentsDesignLanguage()`
(`AgentsScopedDesignLanguage`: `isOn` and a callback `ref` for the part's root): the ancestors are read when the element
mounts and again only when the attribute changes somewhere in the document (one shared observer), never per render;
before the element mounts the answer is the scope's or the page's. `isAgentsDesignLanguageOn(element)` answers the same
for one element (the element or an ancestor; without an element the page). The attribute is an opt-in: a scope turns
the design language on below it and cannot turn off what the page or an outer scope switched on (the stylesheet's rules
see every ancestor too). `useAgentsDesignLanguage()` keeps its answer (scope or page) and needs no change. Under it
`AttachedFilesStrip` (`AttachedFilesStripProps`, API unchanged; it reads its own place) draws:

- in the message the picture block `AttachedFilesGallery` above the bubble: one picture 4:3 (a portrait picture 3:4,
  narrower), two side by side, three as one large and two small, four as 2 × 2, "+N" on the fourth from five
  (`attachedFilesGalleryLayoutOf`, `ATTACHED_FILES_GALLERY_SHAPES`, `ATTACHED_FILES_GALLERY_TILES_MAX`,
  `AttachedFilesGalleryLayout`, `AttachedFilesGalleryShape`, `attachedFilesGalleryTileVariantOf`,
  `splitAttachedFilesIntoPicturesAndFiles`, `AttachedFilesSplit`), each tile a button into the viewer; then a 52 px
  `AttachedFileTile` per other file with its type mark (`attachedFileTypeMarkOf`, `AttachedFileTypeMark`,
  `ATTACHED_FILE_TYPE_MARK_TONES`, `AttachedFileTypeMarkTone`) and its facts (kind · size · day, from the optional
  `size` and `modifiedAt` of `AttachedFile`), an upload with its progress line, a refused one with its reason. Test ids
  `<testId>-gallery`, `-image-<n>`, `-more`, `-file`, `-upload`; `rootRef` puts a ref on its root.
- in the composer (`inComposer`) 64 px tiles (`AttachedFilesComposerTiles`): the picture or the type mark, a 20 px remove
  button in a 32 px target, the upload's progress line, a refused upload's red inner line with "Try again"
  (`onRetryUpload`, new and optional), the state as tooltip and hidden text. Test ids `<testId>-file`, `-upload`, each
  with `-remove-button`, `-retry-button`, `-upload-progress`, `-status`.

The host's state of an upload rides on its `AttachedFileUpload` (the host's object, never part of the block):
`progress` (0–1) or `sentBytes` / `totalBytes` fill the progress line to that share and name it ("Uploading… 42%",
`attachedFileUploadProgressOf`; without them the line runs without an end); `canRetry: false` drops the retry of one
refused upload; `testId` names its tile (default `<testId>-upload`). On the strip (and `AttachedFilesComposerTiles`):
`onCancelUpload(key)` puts a remove button on a running upload (the host stops sending it); `testIdOfFile(file)` names
a file's tile (default `<testId>-file`); `statusLine` (`AttachedFilesStatusLine`: `text`, `tone` `neutral` | `warning` |
`danger`, `isBusy`, `action` — `AttachedFilesStatusLineAction`: `label`, `onSelect`, `disabled`) draws one line of the
host's below the composer's files, e.g. a check it runs on them with a button, drawn by `AttachedFilesStatusLineView`
(test ids `<testId>-status-line`, `-status-line-busy`, `-status-line-action`; a polite live region). The chips without
the design language take `onCancelUpload`, `testIdOfFile`, the upload's `testId`, the named progress and the state line
as well.

The composer's tiles are ONE ordered list (`orderAttachedFilesComposerTiles`, `AttachedFilesComposerTile`,
`AttachedFilesComposerSlot`, `AttachedFilesComposerOrder`): a tile keeps the place it first appeared at, and a file
takes the place of the upload it came from, so a tile no longer jumps when its upload finishes. The upload names the
file it becomes with `fileReference` (the reference, once the host knows it); without it, a new file of the gone
upload's name takes the place (an upload that named its file never takes another by the name). New tiles go to the end, new files before new uploads (a first render is files, then
uploads, as before). An upload's `previewUrl` (the host's own URL, e.g. `URL.createObjectURL(file)` of a picked
picture) is the tile's thumbnail instead of the type mark: drawn only as the `src` of an `<img>`, never as markup, and
only for `blob:`, `data:image/…`, `https:`, `http:` or a same-origin path (`/…`, not `//` or `/\`, no tab or line
break inside; `attachedFileUploadPreviewUrlOf`); a picture that fails to load falls back to the type mark; the host revokes its object URL. Every tile and chip carries `data-key`
(the file's reference or the upload's key), so a host can move the focus after a removal
(`list.querySelector('[data-key="u2"] button')`); the list carries `data-slot="attached-files-composer-tiles"`, its
room is the roles `--agents-composer-tiles-padding` and `--agents-composer-tiles-gap` (design-language roles below).

```tsx
<AttachedFilesStrip inComposer files={files} onRemove={removeFile}
  uploads={uploads.map((upload) => ({ key: upload.id, name: upload.name, state: upload.state, sentBytes: upload.sent, totalBytes: upload.size, canRetry: upload.isTransient }))}
  onCancelUpload={abortUpload} onDismissUpload={dropUpload} onRetryUpload={retryUpload}
  statusLine={isChecking ? { text: t("The files are being checked…"), isBusy: true, action: { label: t("Cancel"), onSelect: stopCheck } } : null}
  testIdOfFile={(file) => `composer-file-${file.reference}`} />
```

Without the opt-in the chips stay exactly as before. A picture opens the viewer unless the host passes
`onOpenPicture`; a file opens the canvas of its store's opener (`registerDriveFileCanvasOpener`; the store is found by
the reference, see "Drive file cards": its source, `drive` of `drive/812`, else the store mapped or declared for that
source) anchored on the owner's message (`messageId`, which every widget of the
owner's message now receives: `ConversationMessageUser` takes `messageId`) unless the host passes `onOpenFile` /
`canOpenFile`. A message not stored yet (no `messageId`, e.g. right after sending) opens the same canvas by the
reference alone, anchored on the page of the chat's agent space (`chatAgentSpaceKey`, else the active one; the fourth,
optional argument `pageAnchorAgentSpaceKey` of `driveFileCanvasTargetOf`); such a canvas restores like a page-opened
one. Without an agent space it opens nothing. Such a canvas restores after a reload like one a `DriveFiles` row opened: a canvas kind opened by one of
`DRIVE_FILE_CANVAS_OPENER_WIDGET_NAMES` is opened by both (`withDriveFileCanvasOpenerWidgetNames`), and a turn canvas
anchored on an owner's message lasts until the next owner message.

## Canvas kinds

A canvas is declared by its behaviour (`CanvasBehaviour`: lifetime, layout, narrow viewport) and its body (the component
the pane mounts). An app declares the canvases of its own widgets as before (`AgentsEnvironment.furtherCanvasBehaviours`
+ `registerCanvasBodies`). A further package brings a whole canvas in one call, `registerCanvasKind({ canvasId,
behaviour, body, openedByWidgets?, featureFlag? })`, outside React and before the first render: the app declares
nothing for it. `openedByWidgets` names the widgets in a message the canvas opens from; after a reload its pointer
restores only while the anchor message still carries one of them. An id of the package's own canvases is refused; for
any other id the app's `furtherCanvasBehaviours` entry wins over the kind's behaviour, so a host can tune a kind (its
width, its lifetime). `unregisterCanvasKind(canvasId)` takes a kind off again. The package's own kinds include
`mailThread` (a long `MailThread`) and `calendarAgenda` (a `CalendarAgenda` of more than 12 events, in week columns); a
host that maps canvas ids exhaustively adds them.

## Widgets of a further package inside a `ComposedView`

The reader of a `ComposedView` keeps a `Widget` node only when the node schema knows its type. A further package whose
backend classes declare widget types or nodes commits its part of the schema (`composed-node-schema-part.json`,
`ComposedNodeSchemaPackagePart`, written by its PHP test) and registers it from its own register function, before the
first chat: `registerComposedNodeSchemaPart(part)` of `@mgamadeus/ddd-agents/renderer`. `getComposedNodeSchema()`
merges this package's schema, every registered part and the application's part (last); registering the same part
again changes nothing. Without it a `Widget` node of that package's type is dropped as unknown instead of lifted.
Backend side: `ddd-module-agents-widgets-specialist` › composed-view nodes, "The schema".

## AgentChat in a host window

| Prop | Default | |
|---|---|---|
| `disableSplitView` | `false` | the message column without the canvas split |
| `hostHasCanvasSurface` | `!disableSplitView` | whether a canvas may open (with the split off: in a surface of the host's own, e.g. `CanvasPane`) |
| `backgroundPaintedByHost` | `true` | `false` paints the pane with `--agents-chat-background` |
| `showsTopBlurBand` | `false` | the frosted band under a floating top bar, following the chat pane |
| `composerRef` | — | `setComposerDraft(text)` puts a draft into the mounted composer, never sends |
| `ThinkingIndicator` | `AgentChatActivityIndicator` | the activity at the tail of the thread; `AgentChatActivityStack` is the stacked feed (one sentence per tool call, older lines drifting up under a top mask, a polite status region for the newest), and `(props) => <AgentChatActivityIndicator {...props} dotsVariant="pulse" />` the calm dots |
| `ThinkingIndicator` mounting | — | always mounted, also between turns: the resting avatar under the last message (`active` and `isAgentWorkingOnTask` false); its props carry the `chatStore` and `unansweredWidgetMessageId` (an open widget question) |
| `AssistantAvatar` | — | a face left of each assistant message, at its top (`AgentChatAssistantAvatarProps`: the message) |
| `onNewConversation` | — | `(conversationId, started) => …` once per start that opened a conversation. A start on its way survives a remount of the chat (React StrictMode's extra unmount and mount, a window that mounts the chat again): it is sent once and its answer lands, so the host may set the opening request before the chat has mounted. A chat closed while its start runs (no chat mounted on the store: `AgentsChatState.mountedChatCount` is 0) drops the answer (`startAbandoned`): the window stays closed, the chat store stays cold, the conversation the server opened is only in the history. A new opening request handed to a chat mounted again while that start still runs is sent at once: the closed chat's start is abandoned, its late answer opens nothing and its late failure shows no error |
| `onMessageSent` | — | `(messageText) => …` once for every accepted send (typed, a widget's, the opening request's), e.g. a send animation |
| `onInputFilesPasted` | — | `(pasted: PastedFiles) => …` for a paste of files into the composer (Cmd/Ctrl+V of a screenshot, copied pictures, several files at once): the host attaches `pasted.files` as it attaches dropped or picked ones, and no text goes into the input; a pasted folder comes as a name in `pasted.unreadableNames` (a browser hands over no folder content on a paste; every file without a type is probed by reading its first byte, a failed read marks a folder). A copy out of an office program or a web page stays text. `ConversationMessageInput` takes it as `onFilesPasted`; without it a paste stays text only. The chat entry loads no optional peer, so this reader is its own copy of the paste rules of `@mgamadeus/ddd-admin-ui/files` (`isPasteOfFiles`, the ignored names, the folder probe); a change lands in both |
| `inputActionsSlot` / `inputActionsSlotStart` | — | host controls in the composer's action row; the package fills only its own icons, a host icon keeps its own fill |
| `isReadOnlyForReader` | the conversation read's `isWritableByReader === false` | the signed-in person may only READ the conversation (a colleague's conversation in a space both can see; the server answers every write with 404). The chat then writes nothing: every widget renders as in a closed conversation (`interactive` and `inOpenChat` false) inside `ConversationTranscriptReadOnlyContext` (`useIsReadOnlyTranscript()` true: the stored answer instead of the controls, every widget mounted), no Retry on the error card, no Stop of a turn (`ConversationTurnTrace`) or a background job, no consent card, no send and no signal (widget clicks, the corrective signal, the render report). In place of the composer: the host's `inputReplacementSlot`, else `ConversationReadOnlyBar` ("You can read this conversation, but not write in it."; `text` takes another key). A closed conversation in `AgentChat` keeps `ConversationClosedBar`. `false` forces the writable chat whatever the read says; a server without the field leaves the chat writable. `AgentsConversation.isWritableByReader` comes from `GET /{aiConversationId}` (the package's HTTP client maps it; a host client of its own maps it too) |
| `activityTiming` | `AgentsEnvironment.chatActivityTiming`, else the package | the activity read window (3000 ms), the read floor while a turn runs (4000), the line paces (2200 / 1400 with a backlog) and the success beat (1400); a host with a realtime push that writes `activityUpdatedAt` lowers the read window so a narrated line shows at once |

The canvas split fits by the width of the chat's own container (`ResizeObserver`), not the viewport: below 850 px the
open canvas covers the chat. The default `SplitView` honours `coversBelowWidth` the same way; while its side pane covers the chat it takes the full width of the split, the covered chat is `inert` (focus moves into the canvas and back when it closes), and the toggle (named `Close canvas` / `Re-open canvas`, with an icon) floats over the canvas. A host's own `SplitView` must give the covering pane its own stacking context with a z-index above the
conversation's layers (they go up to 10; the default uses 20) and an opaque background, and must keep it from
overflowing horizontally (`box-sizing: border-box`, the split clipped with `overflow: hidden`). The default chat starts its
thread at the top of the pane (`--agents-chat-top-padding: 24px` on its chat area); a host with a top bar floating over
the thread sets that variable on `[data-agents-chat-scroll]` or through its own `chatAreaClassName`.

**A host that frames the canvas itself** (its own card, tabs and close control around the `SplitView` side pane) turns
the package's canvas chrome off with `AgentsEnvironment.canvasLayout` (`AgentsCanvasLayout`; every member optional, the
defaults are the package's chrome, so a host without the setting sees no change):

| Member | Default | Effect |
|---|---|---|
| `showsCloseButton` | `true` | the canvas pane's own "Close canvas" button; `false` leaves closing to the host (a tab's ×). A canvas with `titleBesideCloseButton` keeps its title row; without a title the row is gone |
| `showsDividerToggle` | `true` | the round canvas toggle on the divider (where the chat enables it) |
| `showsNarrowReopenControl` | `true` | the "Re-open canvas" control over a narrow chat |
| `showsResizeHandle` | `true` | the package's resize handle on the edge of a split canvas; `false` for a host that draws its own (`useResizableSplit`, `ResizableSplitHandle`); the divider toggle shows again where `showsDividerToggle` allows it |
| `chatColumnMinWidthPx` | `CHAT_COLUMN_MIN_WIDTH_PX` (360) | the narrowest chat beside the canvas: caps the default split (`min(<percent>%, calc(100% - <px>))`) and every pull of the resize handle |
| `boxedInsetPx` | `CANVAS_BOXED_INSET_PX` (8) | the inset of the boxed side-split canvas (`--agents-canvas-inset`, the handle sits on that edge) |
| `paneSurface` | `"card"` | `"none"`: the pane paints no surface, radius or padding of its own (the host's card does); its title row keeps a 12 px inset |

**The canvas's name for a host frame.** A canvas body reports a short name with `useCanvasLabel(label)` (from
`/renderer`; `null` while it loads; taken back on unmount); the chat hands it to the `SplitView` as `sideLabel` (only
while the canvas is open; the hook reports through `CanvasLabelContext`, which a host that mounts a canvas body outside
the chat may provide itself). A host tab shows the file's name instead of a generic label; the package's default
`SplitView` ignores it. ddd-clouddrive's file and folder canvases report the node's name.

Trap: the package's class names carry a build hash. Never hide or restyle package chrome through `[class*='agents_…']`
selectors; use `canvasLayout` (a renamed class silently brings the button back).

**Date and time in the message list (`messageTimes`).** `AgentChat` (through the controller props), `ConversationView`
and `ConversationMessageList` take `messageTimes` (`MessageTimesMode`): `null` (default, unchanged), `"turns"` or
`"everyMessage"`. Rules (pure `buildMessageTimeMarks()` in `message-times.ts`, one `MessageTimeMarks` per message:
`moment`, `daySeparator`, `timeHead`, `finishedAt`):
- a day separator (`role="separator"`) before the first row of each calendar day in the owner's zone, with the time
  ("Today · 09:58") unless a voice call marker opens the day;
- a time head before a message that starts a turn (`isTurnInitiatorMessage`) more than 20 min
  (`MESSAGE_TIME_PAUSE_MS`) after the message before it; the agent's steps and run time never cause one, the answer
  stays with its question; a call marker after a pause is its own head;
- "finished HH:MM" under the last answer of a turn whose answer came more than 20 min after its start, never while the
  newest turn runs; `everyMessage` adds a quiet `HH:MM` under each message;
- every timed row carries `<time dateTime>` with the exact moment (tooltip after 300 ms on hover devices, a tap line on
  touch, always read by screen readers);
- a message without `createdAt` (optimistic, or a client that does not send it) gets no marks.
The moment is `AgentsConversationMessage.createdAt` (server date-time, UTC, from `ChangeHistory.createdTime`;
`createdDate` is the calendar date only). The package's HTTP client maps `changeHistory.createdTime`; a host client of
its own maps it too. Formats follow the owner settings (`dateLocale`, else `locale`, and `timeZone`; an empty value falls back
like a missing one, to the runtime's): `createMessageTimeFormat()` / `useMessageTimeFormat()` answer a `MessageTimeFormat` (`time`, `exact`, `day`, `dayKey`, `finished`). The day separator's text sits in one `span` (`daySeparatorLabel`, design role
`--agents-day-pill`). Text keys: `Yesterday` (`chat-day`), `finished %time%` (`chat-turn-end`), `Today`.

## The chat on a phone (`phoneLayout`)

Off by default. A host turns it on with `AgentsEnvironment.phoneLayout` (`{}`, or `{ maxWidthPx }`; default
`AGENTS_PHONE_MAX_WIDTH_PX`, 767): while the window is at most that wide, the chat lays itself out for a phone; wider
windows and hosts without the setting keep the chat exactly as before. The breakpoint is a media query on the window
(`agentsPhoneMediaQueryOf`), not the chat's box: a small chat window on a desktop stays a desktop chat.
`useAgentsPhoneLayout()` answers whether it applies now; the chat root carries `data-agents-phone-layout` (and
`data-agents-keyboard-up` with `--agents-keyboard-inset` while the on-screen keyboard is up: the visible window more
than `AGENTS_KEYBOARD_UP_THRESHOLD_PX`, 120 px, shorter than the layout window, `agentsKeyboardInsetOf`,
`useAgentsKeyboardInset`), and every phone rule of the package hangs on that attribute.

| Part | On a phone (390 px) |
|---|---|
| Thread | 16 px gutter, 20 px between turns, 12 px between the parts of a turn, the last 24 px free above the composer; messages 15 / 22; the own message a bubble of at most 84 % (radius `--agents-own-message-radius`, 20; padding 10 / 14; fill `--agents-own-message-fill`, shadow `--agents-own-message-shadow`, blur `--agents-control-blur`); the agent's name 14 / 20 600 |
| Top fade | with a host's floating top row (`showsTopBlurBand`): the chat's ground (`--agents-chat-background`) 98 % → 0 from the top to 24 px under a 40 px row at `env(safe-area-inset-top) + 8px`; no blur, no line. The row itself is the host's |
| Step summary | one line 13 / 20 on a button over the column's width, 44 px high; step rows 13 / 18 |
| Widget | the whole column, radius 16 (`--agents-card-radius`), padding 12, 12 px between picture and text; the canvas launcher's rows at least 56 px |
| Composer | at rest the 40 px paperclip (`inputActionsSlotStart`) beside a 44 px pill, 8 px apart, 12 px from the sides, the pill's right slot at least 40 px wide with its control centred (the 32 px voice start button concentric in the end cap), bottom `env(safe-area-inset-bottom) + 12px`; open (focus, text, files, a running turn) the box: radius 16, padding 12 / 10 / 10 / 12, text 16 / 22 (never smaller), one to five lines then it scrolls, the tools row of 40 px controls 8 px apart; 8 px above the keys while the keyboard is up; "Return" of a touch keyboard adds a line, the send button sends |
| Attachments (`ConversationMessageInputAttachmentsPreviewStrip`) | a count line ("3 files · 1 uploading", "1 not uploaded"), 44 px rows with a 32 px tile, the name cut in the middle, the size or the state; remove and try again (`onRetryAttachment`) 32 px in a 44 px target, named by the file; three rows (two with the keyboard), then the list scrolls |
| Back to the newest | 40 px round glass button (`--agents-control-fill`, `-shadow`, `-blur`) centred 12 px above the composer |
| Attach menu (`ComposerAttachButton` with `items`) | a sheet "Attach" with 46 px rows: `agent-attach-sheet-device`, then `agent-attach-sheet-<item id>` |
| History and search (`AgentWindowSidePanel`) | a sheet of the whole height (`kind`: `history` puts the focus on the title, `search` on the field), the 48 px field, `foot` for the host's "New chat"; "Return" leaves the field |
| Side pane (`AgentSidePaneSheet`) | the tabs as a sheet of the whole height: the tab rail first (it scrolls sideways), the body, the round X; the host opens it from its own control (e.g. the "Details" row of its "…" sheet). A host tab with `onClose` shows its own X (a view tab) |
| Canvas | the whole screen with its own top row: back (`agent-canvas-back`, "Back to the chat"), the title on one line cut in the middle (`useCanvasLabel`) with the caption under it (`useCanvasCaption`), one icon button of the body beside "…" (`primaryIconAction`, below), "…" (`agent-canvas-more`) for the actions past two; the body in a 16 px gutter; up to two 48 px actions at the thumb (`agent-canvas-actions`, `useCanvasActions`). No composer on the canvas; Escape and back return to the chat at the place it was left |

The sheet is `AgentSheet` (with `AgentSheetRow`), exported for the host's own sheets (a "…" sheet of its top row):
`role="dialog"`, `aria-modal`, named by its title; radius 28 at the top, the 36 × 4 grabber in a 24 px band, 16 px
side padding, rows 46 px (56 with a second line), the title 18 / 24 700, the foot 12 px above the bottom with the
48 px round X ("Close"; `--agents-bg-cta`); `isFullHeight` starts it at `env(safe-area-inset-top) + 10px`. It slides
up in 240 ms and down in 180 ms, the veil fades in 160 ms; with reduced motion it fades in 120 ms. It follows a drag on
its grabber and title and closes when let go below 60 % of its height (`shouldAgentSheetCloseAfterDrag`). Escape closes
the top layer only; Tab stays inside; ↑ ↓ move through its rows (`data-agents-sheet-row`); the focus returns to the
opener. One layer at a time (`claimAgentPhoneLayer`, `closeAgentPhoneLayers`): a sheet that opens closes the open one,
the canvas closes an open sheet. Its foot hides while the keyboard is up. Roles: `--agents-sheet-surface`,
`--agents-sheet-shadow`, `--agents-sheet-veil` (unset: the surface, a soft shadow, a 32 % dark veil). Test ids:
`agent-sheet` (with `data-sheet` = `history`, `search`, `details`, `team`, `attach`, `canvas-more` or the host's word),
`agent-sheet-close`, `agent-sheet-grabber`.

`MiddleEllipsisText` (`middleEllipsisPartsOf`) is the one-line name cut in the middle the rows and the canvas use; whitespace at the cut stays as one non-breaking space ("Events & flyers" never reads "Events& flyers").

The canvas's top row has room for one icon button of the body beside "…" (a magnifier for "Search"):
`useCanvasActions(actions, { primaryIconAction })` with a `CanvasPrimaryIconAction` (`icon`, `label`, `onSelect`,
`testId`, `disabled?`; `CanvasActionsOptions`, both from `/renderer`). It is the same 40 px round control as "…" and
back, in a 44 px target, between the title and "…" (at the row's end when there is no "…"); `label` is its accessible
name and tooltip (pass translated text), the icon is hidden from assistive technology, `testId` is its `data-testid`,
and it carries `data-canvas-primary-icon-action`. It is no action of the thumb's bar and no row of the "…" sheet. Pass
a stable object (`useMemo`); null shows none, and it is taken back when the body unmounts. Wider windows show nothing
new: the side canvas has no head of actions, the body draws its own tools there. `CanvasHeadReport.setPrimaryIconAction`
is optional, so a host's own `CanvasHeadContext` provider (a spec's) keeps compiling and ignores the button.

```tsx
const searchAction = useMemo<CanvasPrimaryIconAction>(
  () => ({ icon: <SearchGlyph />, label: t("Search"), onSelect: openSearch, testId: "my-canvas-search" }),
  [openSearch],
);
useCanvasActions(actions, { primaryIconAction: isSelecting ? null : searchAction });
```

Adoption: set `phoneLayout: {}` in the environment; render the history and the search with `AgentWindowSidePanel`
(`kind`, `foot`), the details with `AgentSidePaneSheet`, and the host's own "…" sheet with `AgentSheet`; a canvas body
reports its caption and actions with `useCanvasCaption` and `useCanvasActions` (its icon button beside "…" through
`primaryIconAction`); pass `onRetryAttachment` to the strip.
A host `Markdown` or `Text` with its own font size keeps it: the phone type applies to the package's defaults.

## The trace of a turn in the chat (`TurnTrace`)

What the agent did between a message and its answer, as calm rows under the message that started the turn. `AgentChat`
mounts the host's `TurnTrace` component after every turn-starting message (`AgentChatTurnTraceProps`: `conversationId`,
`turnMessageId`, `phase` `"live"` | `"done"`, `isCompact`); `showsQueuedMessages` marks a message that waits behind the
running turn. `ConversationTurnTrace` is the ready-made trace for that slot:

```tsx
const TurnTrace = (props: AgentChatTurnTraceProps) => (
  <ConversationTurnTrace {...props} client={client} viewMode={viewMode} host={traceHost} isDebugAllowed={mayDebug}
    onOpenContext={mayDebug ? openContextDialog : undefined} buildAnalysisHref={buildAnalysisHref} />
);
<AgentChat TurnTrace={TurnTrace} showsQueuedMessages … />
```

Pass one stable component (what changes comes through a context of the host), or every render mounts the traces anew.

- **Who may see which mode** comes from the server: the conversation read (`AgentsConversation.traceViewPolicy`) and
  every trace read (`ConversationTurnTraces.traceViewPolicy`) carry the `ConversationTraceViewPolicy` of the app's
  `AgentTraceViewPolicyService` (`maxDetailLevel`, `defaultDetailLevel`, `isSwitchShown`; levels RESULT < STEPS <
  DEBUG ↔ `summary` / `normal` / `verbose`). Pass `TraceViewModeSwitch` `allowedViewModes =
  resolveAllowedTraceViewModes(policy, isVerboseAllowed)`: one mode or none renders no switch; show
  `clampTraceViewMode(choice, allowed)`. `isVerboseAllowed` is deprecated and only the fallback while a read carries no
  policy. The server holds the lock (a read above the maximum is lowered, RESULT answers no steps); a host binding of
  its own reads the field with `mapWireTraceViewPolicy` (`/client`). The pieces behind the two helpers, for a host that
  builds its own switch: `traceViewModesOfPolicy(policy)` (the modes up to the maximum, Short first),
  `defaultTraceViewModeOfPolicy(policy)` (the mode a reader starts in when they chose none: the policy's default level),
  `TRACE_VIEW_MODE_OF_LEVEL` and `traceLevelOfViewMode(mode)` (the two directions of RESULT ↔ `summary`, STEPS ↔
  `normal`, DEBUG ↔ `verbose`; `/chat`), and `CONVERSATION_TRACE_LEVELS` (`/contract`, the levels from the least to the
  most).
- **View modes** (`TraceViewMode`, switched with `TraceViewModeSwitch`; the host stores the choice). `summary`: one
  line "12 steps · 48 s" that opens the steps. `normal`: the steps folded, each with its narrated line; a row opens to
  its terminal, its file edits and its plain facts (tool, effect, state, time). `verbose` (only with `isDebugAllowed`,
  else shown as `normal`; reads the trace at the `DEBUG` level): every step open to its details — tool names,
  arguments and result (those of the real tool for a call through `call_tool`), a model call with its figures and
  "Context of this call", a decision with its kind, status, result and what was sent and answered, a compaction, a
  signal, a widget's payload, the loaded skills with their cause — and the turn's figures (`TurnMetaLine`). Decisions,
  model calls, compactions and signals are verbose-only. The figures tell the context apart from the sum over all model
  calls: "Context 25,949 tokens" (the input of the turn's last model call, `newestModelCallInputTokens`), "10 model
  calls · 250,520 tokens in total" (`modelCallCount`) and "85 % cached" as pills of their own, one pill "Context … ·
  … % cached" for a turn of one call; without the two optional fields of `TraceTurnTotals` the line keeps one pill.
  The debug switch "Tokens + costs" hides them; the running turn's status line reads "… tokens in total".
- **While the turn runs** (`phase="live"`): the group stands open, steps arrive one line each, `RunStatusLine` shows
  the clock and Stop, the task plan stands above (its items when the trace names them). A host that also shows an
  activity ticker keeps one source of live step rows: the trace in `normal` and `verbose`, the ticker in `summary`.
  A spoken sentence a voice call left without an answer (an owner row with a `PHONE_CALL_ENDED` marker above it) is
  no turn in flight: no working line, no live trace, no Stop — only the server's run status shows a turn then.
- **Background jobs beside the turns.** A job runs on after the turn that started it answered (a command past the
  detach window, a wake-up the agent set). `AgentChat` provides `RunningBackgroundJobsContext` from the activity read
  (`useRunningBackgroundJobs()`, `RunningBackgroundJobsContextValue`), and `ConversationTurnTrace` draws
  `RunningBackgroundJobLines` under the newest turn: one line per job with a spinner, its label, its clock (a wake-up:
  "rings in …"), the hint while it waits for the host, and a Stop for that job alone when the client has
  `stopBackgroundJob` (accessible name "Stop the background job %name%"). The line names the job by its label, which
  carries the provider's own reference (a download's `dl-38`), never by the job's number; the number stays in
  `data-background-job-id` and in the step's pills. The chat keeps its running state while a job whose end wakes the agent runs. In the steps, a
  call that started a job shows it as pills (`BackgroundJobFacts`, the state in words `describeBackgroundJobState`,
  block data `TraceBackgroundJob`, contract `ConversationTraceBackgroundJob`, wire `WireTraceBackgroundJob` with
  `mapWireTraceBackgroundJob`); its end is the signal step of its notification.
- **A step that waits for the owner's click.** A write the server stored for the owner's click on its widget (setting
  `AI.ownerConsent.stepConfirmation.byButtonInChat`) arrives as `ConversationTraceStep.isAwaitingOwnerClick` without
  `isHeldForConsent`: it reads as waiting (key `Click on a step`), and no approval card is drawn beside it — the
  widget `OwnerStepConfirmation` is the question. The package renders that widget through the conversation client's
  optional step-confirmation functions ("Steps that wait for the owner's click" above) and ships the widget of
  `ScheduleOrderApproval` (the approval of a scheduled task) in `./admin/chat-widgets`, which a host registers with
  `registerScheduleOrderApprovalWidget` ("Approval of a scheduled task's order" below); the routes are the backend's
  host duties (`ddd-module-agents-specialist` › host-duties, section 11).
- **Reads.** All traces of a conversation share one `ConversationTraceLoader` (`getConversationTraceLoader`): the
  turns on screen are read in windows, a live turn is followed with `afterMessageIndex`, a new message reads again.
  A failed read renders nothing; the chat is never broken by its trace. `useConversationTraces` gives a pane beside
  the chat the same turns (`collectTraceFileChangesByTurn`, `collectTraceBackgroundTasks`); `ConversationChildTrace`
  reads the steps of a sub-agent when its row opens.
- **Port functions** (optional members of `AgentsConversationClient`; the HTTP client has them, an adapter maps its
  answers with `mapWireTurnTraces`, `mapWireFileChangeDiff`, `mapWireContextComposition`, `mapWireTurnStop` of `/client`):
  `getTurnTraces(conversationId, { level, fromTurnNumber, limit, afterMessageIndex })`, `getFileChangeDiff(fileChangeId)`
  (the whole diff of a change whose row carries none or only its start), `stopTurn(conversationId)` (Stop of the
  status line; without it no button), `getMessageContextComposition(conversationId, messageId)` (the context ring).
- **What a host supplies** (`TraceHostBindings`, all optional): `linkComponent`; `describeEntity` /
  `buildEntityHref(argumentName, id)` for the chips of the records a step names; `describeMount(mountKind, mountName,
  driveSpaceId)`; `formatCost`; `openFileInViewer` with `canOpenFileInViewer`; `buildChildConversationHref` or
  `openChildConversation`; `buildSandboxHref(conversationId, { path?, fileChangeId? })` — the screen of the
  conversation's sandbox: linked from the head of a turn that ran a command or changed a file and from every changed
  file (`FileEditBlock`, `ChangedFilesPane`); `openModelCallContext(messageId)` (default: `onOpenContext`) for
  "Context of this call", called with `modelCall.contextMessageId`; `renderStepExtras`. Beside them on
  `ConversationTurnTrace`: the debug gate `isDebugAllowed`, `viewMode`, `onOpenContext(messageId)` ("What the model
  saw" on the turn's figures) and `buildAnalysisHref(conversationId, turnMessageId)` ("Open in analysis").

- **Host renderers of steps** (`TraceStepRenderersProvider`): `renderers` is a list of `{ match: { kind?, toolName? },
  render(step, renderDefault) }`; `ToolStepGroup` asks it before it draws a step. The first renderer whose match names
  the step draws it (`kind` compares `TraceStep.kind`; `toolName` the tool's name, a string exactly or a regular expression; both
  given, both must match); without a match the package's row stays. `renderDefault()` draws that row, so a host wraps
  it (a badge, a frame) or replaces it (its own view of a `Bash` call):

  ```tsx
  <TraceStepRenderersProvider renderers={[
    { match: { toolName: /^(Bash|Shell)$/ }, render: (step) => <MyShellStep step={step} /> },
    { match: { kind: "TOOL_CALL", toolName: "Edit" }, render: (step, renderDefault) => <Reviewed step={step}>{renderDefault()}</Reviewed> },
  ]}>
    <ConversationTurnTrace … />
  </TraceStepRenderersProvider>
  ```
- **Intermediate texts** (`showIntermediateText`, default false): the text the assistant wrote between the steps of a
  turn (`TraceStep.assistantText`, what a model call wrote before its tools ran) stands as a row at its place among
  the steps, in Normal (and Verbose). A prop of `ToolStepGroup` and `ConversationTurnTrace`, or an option of
  `TraceStepRenderersProvider` for every trace below it (the prop wins). Off, nothing changes: the chat shows these
  texts as messages of their own.
- **The write chip's words** (`changedFilesLabel`): the open row's chip of a step whose effect is `WRITE` reads
  "changes data" (text key); a host whose writes are file edits names it ("edits files") with the prop of
  `ConversationTurnTrace`, `ToolStepGroup`, `TraceStepRow` or `StepFactsLine`, or the provider's option.

The step fields follow the server's trace (`contract/conversation-trace.ts`); every field is optional on the wire, so a
server that sends less shows less: a decision known only by its stored event still names its site and status.

### The trace blocks alone (`/trace`)

A host that renders sessions of its own (a command-line agent's run) imports the blocks from `@mgamadeus/ddd-agents/trace`
and maps its steps onto `TraceStep`: `ToolStepRow`, `ToolStepGroup`, `FileEditBlock`, `ChangedFilesPane`,
`ThinkingBlock`, `SubAgentStepGroup`, `TaskPlanPane`, `TerminalBlock`, `RunStatusLine`, `TraceStepRenderersProvider`,
their props and block data types, and the theme (`followHostColorScheme`, `AGENTS_THEME_ATTRIBUTE_NAME`,
`AGENTS_FONT_SIZE_BASE_PROPERTY`). The entry registers no widget and loads no chart library (held by
`src/entries/_trace-entry-purity.spec.ts` and the package check on the built entry); the look is the one stylesheet
(`import "@mgamadeus/ddd-agents/styles.css"`). Without `AgentsProvider` the blocks show the package's English texts.

```tsx
import { ToolStepGroup, TraceStepRenderersProvider } from "@mgamadeus/ddd-agents/trace";
<TraceStepRenderersProvider renderers={renderers} showIntermediateText changedFilesLabel="edits files">
  <ToolStepGroup steps={stepsOfMySession} viewMode="normal" durationMs={turn.durationMs} />
</TraceStepRenderersProvider>
```

## Voice (`/voice`, `/voice/admin`)

The voice chat with the agent in the browser window (WebRTC straight to the voice provider) and the agent ringing the
owner's open clients. The chat shows the call's conversation; the routes are `AgentVoiceSessionsTrait`.

```tsx
import { createAccountRealtimePoll } from "@mgamadeus/ddd-agents/ui";
import {
  AgentVoiceCallProvider,
  AgentVoiceIncomingCall,
  createAgentVoiceApi,
  createAgentVoiceFetchBaseApi,
  createAgentVoiceRingSource,
} from "@mgamadeus/ddd-agents/voice";

const agentVoiceApi = createAgentVoiceApi({
  baseApi: createAgentVoiceFetchBaseApi({ fetchOptions: () => ({ headers: { Authorization: `Bearer ${readAccessToken()}` } }) }),
  apiPrefix: "/api/agents/voiceSession", // the #[Route] of the application's voice session controller
});
const accountRealtimePoll = createAccountRealtimePoll({ readAccountRealtime: client.getAccountRealtimeMessages });
const agentVoiceRingSource = createAgentVoiceRingSource(accountRealtimePoll);

<AgentsProvider client={client}>
  <AgentVoiceCallProvider
    api={agentVoiceApi}
    ringSource={agentVoiceRingSource}
    onConversationOfCallChanged={(conversationId) => showConversation(conversationId)}
  >
    <App />
    <AgentVoiceIncomingCall />
  </AgentVoiceCallProvider>
</AgentsProvider>;
```

What the application passes to `AgentVoiceCallProvider`:

- **`api`** (`AgentVoiceApi`): six functions, one per voice route (`openSession`, `hangUp`, `reportDeviceStatus`,
  `readCallState`, `answerRing`, `declineRing`). `createAgentVoiceApi({ baseApi, apiPrefix })` builds it for an
  application whose routes are the trait's own paths with the agent space in the body of `open`; `baseApi` is the
  application's request layer as one function (`request({ url, method, body })` answering a Promise), for which
  `createAgentVoiceFetchBaseApi()` is the binding over `fetch`. An application whose `open` names its space in the path
  adds `buildOpenPath: (agentSpaceId) => string` (`AgentVoiceOpenPathBuilder`), the whole path of `open` for the space
  the start was given (undefined when it named none); the body still carries `agentSpaceId`, the other five routes stay
  below `apiPrefix`, and without the option `open` is `${apiPrefix}/open`. A refused request rejects with the route's
  error code where `readAgentVoiceErrorCode` finds it (`error`, `data.error`, `code` or the message).
- **`ringSource`** (`AgentVoiceRingSource`): the stream of the `agent.voice.ring` messages.
  `createAgentVoiceRingSource(accountRealtimePoll)` listens to the account realtime poll of `/ui` while the incoming
  call is mounted: a ring message that arrives rings, and one a read finds gone (answered or declined on another
  client, canceled) ends the ring on this client with that read instead of at its deadline. The poll stays the
  application's, which creates and stops it; the ring source never stops it. An application with its own transport
  passes its own source (and reports a cleared ring through `onRingCleared`). Without a ring source nothing rings. The
  backend rings an account only while it knows one of its clients: the account read of the poll states the client's id
  (see `/ui`), with or without a `uiClient`.
- **`onConversationOfCallChanged(conversationId, agentSpaceId)`**: called once per call when the conversation the call
  writes into is known; the application shows that conversation. The provider does it with
  `useFollowAgentVoiceCallConversation(handler)`, which an application may also call itself in a component of its own
  (a window that follows the call without the provider's handler).

The call lives in a store at module level, so it goes on when the chat that shows it closes. `useAgentVoiceCall()`
returns it: `phase` (`idle`, `connecting`, `live`, `ended`, `failed`), `callId`, `conversationId`, `lines` (what was
said), `isMuted`, `endReason`, `elapsedSeconds`; `useAgentVoiceCallValue(selector)` reads one field without rendering
on every transcript delta. Actions: `startAgentVoiceCall({ agentSpaceId?, conversationId?, callId? })` (call it straight
from the click: the microphone prompt needs the user's gesture), `hangUpAgentVoiceCall(reason?)`,
`toggleAgentVoiceCallMute()`, `dismissAgentVoiceCallOutcome()`. The store asks for the microphone, opens the peer
connection and the provider's event channel, reports the device status, and ends the call when the server says it ended.
A start that fails before `open` answers (a refused microphone, a refusal of `open` such as `no_ai_budget`) is the
store's `failed` phase with its `failureTextKey`, so every mounted band of that agent space shows it, inside a chat or
not.

| Component | Where it goes | Props |
|---|---|---|
| `AgentVoiceCallProvider` | once, above every voice component, below the conversation client (`AgentsProvider`) | `api`, `ringSource`, `onConversationOfCallChanged` |
| `AgentVoiceChatStartButton` | the chat input's send spot while nothing is typed | `agentSpaceId?`, `conversationId?`, `disabled?`, `onStart?()`, `testId?` |
| `AgentVoiceCallBand` | over the chat input | `renderAgentSpot?(call)`, `agentSpaceId?`, `isPresented?`, `actions?`, `testId?` |
| `AgentVoiceCallCaptions` | after the chat's message list, inside the chat | `agentSpaceId?`, `ownerMessageTheme?`, `testId?` |
| `AgentVoiceInputGlow` | the chat input's underlay | `agentSpaceId?`, `testId?` |
| `AgentVoiceIncomingCall` | once, outside the chat | `resolveCallerLabel?(ring)`, `renderAgentSpot?()`, `zIndex?`, `testId?` |

- `onStart` of the start button runs in the click, synchronously, before the microphone prompt and `open`: the place
  for what needs the user's gesture (opening a window for the chat). The button's label shows through the
  environment's `Tooltip` when the application replaces it (`AgentsEnvironment.components.Tooltip`, with the text key
  `Talk to %agentName%`); otherwise it is the button's `title`.
- `actions` of the band are the application's own controls, placed before the band's own buttons; they render only
  while the band shows something (a call, a ring, a refused answer, an outcome).
- `zIndex` of the incoming call sets its stacking order over the page; without it the custom property
  `--agents-voice-incoming-call-z-index` does.

- An ended call's title on the band follows the server's end reason: `%agentName% ended the voice chat`
  (`ENDED_BY_AGENT`), `Voice chat limit reached` (`LIMIT_REACHED`), `Connection to %agentName% lost`
  (`PROVIDER_CONNECTION_LOST`), `%agentName% stopped answering` (`PROVIDER_STALLED`), else `Voice chat ended`
  (`useAgentVoiceCall().endReason` carries the stored value; `./voice` exports
  `AGENT_VOICE_CALL_END_REASON_ENDED_BY_AGENT`, `AGENT_VOICE_CALL_END_REASON_LIMIT_REACHED`,
  `AGENT_VOICE_CALL_END_REASON_PROVIDER_CONNECTION_LOST` and `AGENT_VOICE_CALL_END_REASON_PROVIDER_STALLED`).
- The band also shows the agent's ring while a chat is in sight (`isPresented`); the incoming call then keeps its own
  card away. A surface that covers the chats reports it with `useAgentVoiceRingCover(true)`.
- The server-side end of a call is read after the change signal of the call's conversation
  (`subscribeToConversationChanges` of the conversation client in the React context). An application without that
  client calls `useAgentVoiceCallServerEnd(subscribeToConversationChanges)` with its own signal, or
  `checkAgentVoiceCallEndedOnServer()` when it knows the conversation changed.
- Texts go through `AgentsEnvironment.texts` like every other text of the package; `%agentName%` is filled from
  `AgentsEnvironment.agentDisplayName`. `useAgentVoiceTranslateText()` is that text function for an application's own
  caller line (`resolveCallerLabel`).
- The styles are part of `styles.css`. Every colour and size is a custom property starting with `--agents-voice-`,
  read with its default (`--agents-voice-surface`, `--agents-voice-on-surface`, `--agents-voice-end`,
  `--agents-voice-accept`, `--agents-voice-band-max-width`, `--agents-voice-glow-color-1` … `-4`, …; each component's
  SCSS module lists its own at the top). Test ids start with `agent-voice-`; a component given `testId` takes it on its
  root and `${testId}-<part>` on its inner elements (the band's `-mute`, `-end`, `-close`, …, the incoming call's
  `-accept`, `-decline`, `-detail`, `-refusal`, the captions' `-caption-agent`, `-caption-owner`; the glow has no inner
  test id), each component's docblock lists its parts.

### The admin screens of the calls (`/voice/admin`)

The calls an administrator may read, on the blocks of `@mgamadeus/ddd-admin-ui`: the RTK Query client of the admin
call routes (`AdminAgentVoiceCallsTrait`) and two screens. This entry, `/admin` and `/admin/chat-widgets` are the ones that load the optional peers
`@mgamadeus/ddd-admin-ui` (≥ 0.7.0), `@mgamadeus/ddd-web` (≥ 0.13.0) and `lucide-react`; an application that uses the
other entries installs none of them (`boundary.json` names the three for this entry, `scripts/check-package.mjs` fails
the build when another entry loads one). `boundary.json` also names the entries a server render may import
(`serverLoadableSubpaths`: `./widgets`, `./contract`, `./client`, `./provider`, `./ui`, `./voice/admin`, `./admin`,
`./admin/connections-api`, `./connections/pure`);
the build imports each from `dist` in Node without `window` and `document` and fails on a throw.

```tsx
import { AgentVoiceCallDetailScreen, AgentVoiceCallsScreen, createAgentVoiceAdminApi } from "@mgamadeus/ddd-agents/voice/admin";

export const agentVoiceAdminApi = createAgentVoiceAdminApi({ baseApi: adminApi, apiPrefix: "/api/admin/ai/voiceCalls" });

<AgentVoiceCallsScreen
  api={agentVoiceAdminApi}
  onOpenCall={(callId) => router.push(`/voice-calls/${callId}`)}
  buildConversationHref={(conversationId) => `/conversations/${conversationId}`}
/>;
<AgentVoiceCallDetailScreen api={agentVoiceAdminApi} callId={callId} buildConversationHref={(conversationId) => `/conversations/${conversationId}`} />;
```

- `createAgentVoiceAdminApi({ baseApi, apiPrefix })` injects two queries into the host's RTK Query api (one with the
  React hooks module): `useAgentVoiceCallsQuery({ accountId?, conversationId?, createdFrom?, createdTo?,
  bookedSecondsFrom?, bookedSecondsTo?, endReason?, limit?, offset? })` (`GET <prefix>/calls` with `filters`, `top`,
  `skip`; newest first) and `useAgentVoiceCallQuery({ callId })` (`GET <prefix>/calls/{callId}`).
  `createStaticAgentVoiceAdminApi` answers fixed payloads for reviews and tests.
- `AgentVoiceCallsScreen`: one row per call (when it began, the account, who started it, the state with the end
  reason, the duration, the booked seconds, their costs, the task, the conversation); filters for the account, the day
  the call was created, the booked seconds and the end reason (every end reason, also `PROVIDER_CONNECTION_LOST`
  "Connection lost" and `PROVIDER_STALLED` "Provider stalled"); pages of `pageSize` calls (default 50). Props: `api`,
  `title?`, `description?`, `headerActions?`, `belowHeader?`, `onOpenCall?(callId)`, `accountId?`, `conversationId?`,
  `buildConversationHref?(conversationId)`, `linkComponent?`, `pageSize?`.
- `AgentVoiceCallDetailScreen`: the same values in full, the call's times, its provider, and the link that opens the
  call's conversation, whose messages are what was said. Props: `api`, `callId`, `backLink?`, `headerActions?`,
  `buildConversationHref?(conversationId)`, `linkComponent?`.
- Conversation links (`buildConversationHref`) render with the host's router link: `AdminUiProvider.linkComponent`,
  or a screen's own `linkComponent` prop; without either they are a plain `<a>` (full page load). Without
  `buildConversationHref` the conversation shows as its id. `AgentVoiceCallConversationLink` is the same link on its
  own.
- While the voice channel is switched off (`403 feature_not_available`) both screens say so instead of showing an
  error; a call outside what the signed-in account may read (`404 call_not_found`) reads as not found.
- A call's state (ringing, running, ended) is the server's reading at answer time (`callState`): the screens show it
  as it came and derive none from the call's times, so a call a dead session worker left open reads as ended. The
  duration is the difference of the call's two times. Costs are missing while no price is known for the call's model
  or nothing was booked; the screens then show no amount, never zero.
- Date-times: the backend writes them without an offset in the time zone of its PHP processes, and the screens read
  them as UTC, as the admin UI's date cells do; the day filter sends the bounds of the viewer's day in UTC. So the
  application has to run its PHP processes in UTC; in another zone every time on the screens is off by its offset.
- A call's task is written by the agent or the owner: the screens show it as text only.
- Texts: the screens translate through the admin UI's text function (`useTranslate().t`, the marker `m`), not through
  `AgentsEnvironment.texts`, because the blocks they stand on (status maps, filters, badges) do. Their keys are in
  `i18n-keys.json` too (`usedIn` below `src/voice/admin/`), each with the contexts it is asked in (`agent-voice-call`,
  `agent-voice-call-state`, `agent-voice-call-end-reason`, `agent-voice-call-direction`, `agent-voice-call-filter`,
  `agent-voice-pagination`); in the admin UI's translation bundle the key of a text with a context is
  `<text>__<context>`. Every state and every end reason has its own key.
- The screens need `AdminUiProvider` above them and Tailwind scanning
  `node_modules/@mgamadeus/ddd-agents/dist/voice-admin.js`. They use neither the package stylesheet nor
  `AgentVoiceCallProvider`.

## Composer suggestions (`ConversationMessageInput`)

Commands or mentions a host offers while the owner types (a command-line agent's `/commit`). The host names when the
list opens and what it lists; the package draws, narrows, groups and inserts:

```tsx
<ConversationMessageInput
  apiRef={inputRef}
  onDraftChange={({ text, caret }) => setDraft(text)}
  suggestionProvider={{
    trigger: /(?:^|\s)\/(\S*)$/,
    getSuggestions: (query) => commands.map((command) => ({
      id: command.name, label: `/${command.name}`, detail: command.summary, insertText: `/${command.name} `, group: command.source,
    })),
  }}
/>
inputRef.current?.insertText?.("/");
```

- `trigger`: a regular expression tested against the draft up to the caret (its first group is the query, the match without
  leading blanks the replaced token), or `(text, caret) => SuggestionQuery | null`. `SuggestionQuery`: `text`, `caret`,
  `trigger`, `query`, `range`.
- `getSuggestions(query)` answers `ComposerSuggestion[]` (`id`, `label`, `detail?`, `insertText`, `replaceRange?`,
  `group?`) at once or as a promise; an answer for an older draft is dropped. The package narrows it by the query
  (label, insert text or detail contains it, case and accents ignored: a provider may answer its whole catalog) and
  shows the groups in the order of their first entry. A long list scrolls.
- The list stands above the input in the package's look (`--agents-bg-surface`, `--agents-brd-gl`, the active entry in
  a `--agents-fg-cta` tint). ↑ ↓ move, Enter or Tab take the active entry (no send), Esc closes it until the draft
  changes, a click takes an entry. The text is a `combobox` over a `listbox` ("Suggestions", text key) with
  `aria-activedescendant`; without a provider the input is unchanged.
- `renderSuggestion(suggestion, { isActive, query })` draws an entry's content inside the package's option.
- `onDraftChange({ text, caret })`: every change of text or caret (typing, keys, a click, an insert, a send); a
  notification only.
- `insertText(text, range?)` on the input's handle (`ConversationMessageInputHandle`): `text` in place of `range`, else
  at the caret; the caret after it, the focus in the text, the suggestions follow. `insertTextIntoInput` still replaces
  the whole draft.

## Chat-window parts (`/chat`)

The parts around the chat a host binds instead of its own copies; each takes typed props, its texts are package text
keys and its icons a prop. Debug parts (the context ring, the context tab) follow `canSeeAgentDebugParts`, by default
`canSeeAgentDebugPartsOfPolicy(conversation.traceViewPolicy)` (the DEBUG level allowed).

| Part | Exports | Data |
|---|---|---|
| Model picker | `AgentModelPicker` (`listSide`: `above` in the composer) | `getSelectableModels`, `changeConversationModel` (`hasModelChangeRoute`); full `displayName`s; list prices and the factor against the default from the application's entry fields |
| Space chip | `AgentSpaceChip` (`AgentSpaceChipProps`, `AgentSpaceChoice`, `AgentSpaceChipListSide`, `isIconOnly`, `AGENT_SPACE_CHIP_ICON_ONLY_BELOW_ROW_WIDTH` (measured on the composer's row: the closest `AGENTS_COMPOSER_ROW_ATTRIBUTE`, else the parent), `isSearchable`, `onSearchTextChange`, `AGENT_SPACE_CHIP_SEARCH_FROM_SPACE_COUNT`, `groupAgentSpaceChoices`, `AgentSpaceChoiceGroup`, `filterAgentSpaceChoices`), `AgentSpaceSwitchNote` (`AgentSpaceSwitchNoteProps`) | the host's spaces (`key`, `label`, `description`, `icon`, `groupLabel`), the chosen key, `onChoose`, `ofConversation`, `hint`; the host's note after a switch |
| Anchored spaces | `useAgentSpaces` (`UseAgentSpacesOptions`, `UseAgentSpacesResult`), `mapListedAgentSpacesToChoices`, `renderListedAgentSpaceIcon` | the package's shared (team) and personal spaces through `listAgentSpaces` / `moveConversationToAgentSpace` / `moveConversationToApplicationAgentSpace` / `previewConversationAgentSpaceMove` (HTTP: `hasAgentSpacesRoutes`) |
| Context fill | `useLatestContextFill`, `AgentContextFillRing`; `AgentChatContextDialog`, `AgentChatContextPanel` (the chat's look, no admin UI); `AgentContextDialog`, `AgentContextPanels` in `/admin` | `getMessageContextComposition` (DEBUG read; its `breakdown` feeds the chat's dialog), or any `AgentContextReads` as `api` |
| Side pane | `useAgentSidePaneContent`, `agentSidePaneTabsOf`, `agentSidePaneTabIdsOf`, `agentSidePaneCountsOf`, `AgentSidePaneTabs` (`extraTabs`, `labels`), `AgentSidePaneBody` (`renderTab`, `canSeeAdminSettings`, `adminSettings`) | the conversation's trace loader; `renderContext` for the breakdown (`AgentChatContextPanel`) |
| Admin settings (the side pane's `admin` tab) | `AgentAdminSettingsPane` (`models`, `hiddenSettings`, `extraSections`, `decisionLayer`, `refreshKey`); the store `useAgentAdminSettings`, `getAgentAdminSettings`, `updateAgentAdminSettings`, `resetAgentAdminSettings`, `normalizeAgentAdminSettings`, `agentAdminDriveOverridesOf`, `countAgentAdminActiveOverrides`, `DEFAULT_AGENT_ADMIN_SETTINGS`, `AGENT_ADMIN_SETTING_CHOICES`, `AGENT_ADMIN_SETTINGS_STORAGE_KEY` | localStorage of the browser; `getConversationMetadata` (decision layer), `getSelectableModels` or the host's `models` |
| Window panel | `AgentWindowSidePanel` | the host's search and results |
| Resizable split | `useResizableSplit` (`UseResizableSplitOptions`, `ResizableSplit`, `ResizableSplitSeparatorProps`, `ResizableSplitLimit`), `ResizableSplitHandle` (`ResizableSplitHandleProps`), `clampResizableSplitWidth`, `RESIZABLE_SPLIT_KEY_STEP_PX` | any width the host passes in (or the hook keeps, optionally remembered per `storageKey`; the key may change with the layout state, each key keeps its own width; what is shown, reported and dragged is clamped to the limits of the moment, the stored value kept until the reader changes it); the handle's `testId` |
| Compact trace view menu | `TraceViewModeMenu` | `traceViewModesOfPolicy(policy)` |
| Attach button, drop, paste | `ComposerAttachButton` (`items`, `onClick`), `ComposerDropHint`, `useComposerFileDrop`, `useComposerFilePaste`, `dropCarriesFolder` | the host's upload |
| Agent composer bar | `AgentComposerBar` and the bottom-bar contract (section "The agent composer bar") | `onSubmit`, or the client's `startConversation` |
| The chat on a phone | `useAgentsPhoneLayout`, `AGENTS_PHONE_MAX_WIDTH_PX`, `AgentSheet`, `AgentSheetRow`, `AgentSidePaneSheet`, `MiddleEllipsisText` (section "The chat on a phone") | `AgentsEnvironment.phoneLayout` |

```tsx
<ComposerAttachButton onFiles={upload} items={[{ id: "drive", label: t("Choose from files"), onSelect: openDrivePicker }]} />
<AgentModelPicker conversationId={id} newConversationModelName={pick} onNewConversationModelChange={setPick} />
<AgentContextFillRing conversationId={id} messageId={newestAnswerId} traceViewPolicy={policy} onOpenContext={setContextMessageId} />
<AgentChatContextDialog conversationId={id} messageId={contextMessageId} onClose={() => setContextMessageId(null)} traceViewPolicy={policy} />
```

In a customer app the ring opens `AgentChatContextDialog`, which reads through the same conversation client and draws
with the `--agents-*` roles; an admin SPA can keep `AgentContextDialog` from `/admin`. Triggers take the host's
tooltip (`renderTooltip`), the model picker the host's price format (`formatPrice`).

The binding of each part, its props and the server route: skill `ddd-module-agents-widgets-specialist`, reference
`chat-window-parts.md`.

### Chat controls: placement

One standard for every host's agent window. Rule: **the composer holds what goes with the next message; the header
holds how the window shows the conversation.** Each host keeps its own look (colours, pills); only the place and the
order are the standard.

**Composer**
- No top row of controls. Above the text field (`inputTopSlot`) only the attached files, when there are any, and the
  note after a space switch (`AgentSpaceSwitchNote`).
- The text field.
- Bottom row, left (`inputActionsSlotStart`), in this order: attach (`ComposerAttachButton`); the space chip
  `AgentSpaceChip` (with its list only when the account can choose between more than one space); the record chip of
  the conversation where the host has one (it truncates). In a narrow row (a phone, a floating window) the space chip
  shows its icon only; its name stays in the tooltip, the list and its accessible name.
- Bottom row, right (`inputActionsSlot`), in this order: the context ring (`AgentContextFillRing` or `ContextRing`, only
  in Verbose), the model picker `AgentModelPicker` as a compact chip (`listSide="above"`; it draws nothing without
  selectable models), then voice / send (the chat's own).
- No settings gear and no trace view switch in the composer.

Why: the model is picked per send (`sendModelSource`) and is seen where the owner sends; the ring sits beside it
because its fill is measured against that model's context window. The space chip shares the toolbar row instead of
taking a row of its own.

**Header (the window bar)**
- Left: close, minimise or enlarge, history, new conversation.
- Right, in this order: the agent's name with its avatar (and a short subtitle where the host has one); the trace view
  Short / Normal / Verbose (`TraceViewModeSwitch`; in a narrow bar `TraceViewModeMenu`); the Details / side pane
  toggle; the settings gear.

Why: the trace view changes how the whole conversation is drawn, not the next message; in the composer it crowds the
send row.

**Phone:** the composer is the same. The header keeps the avatar, Details and the gear; the trace view sits in the
bar's icon menu (`TraceViewModeMenu`) or in the gear's menu. **A floating compact window:** the composer is the same,
the trace view is the icon menu in the bar.

```tsx
<AgentChat
  inputTopSlot={<><AgentSpaceSwitchNote note={switchNote} />{attachedFiles}</>}
  inputActionsSlotStart={<>
    <ComposerAttachButton onFiles={upload} />
    <AgentSpaceChip spaces={spaces} chosenSpaceKey={spaceKey} onChoose={chooseSpace} ofConversation={conversationId !== null} />
    {recordChip}
  </>}
  inputActionsSlot={<>{isVerbose ? ring : null}<AgentModelPicker conversationId={id} newConversationModelName={pick} onNewConversationModelChange={setPick} listSide="above" /></>}
/>
```

`AgentSpaceChip` knows no space kind: the host passes its spaces (e.g. a shared admin space "Admin team" as the
default and the account's personal space), keeps the start parameter and decides what a pick does to a conversation
that exists (move it, or start a new one in the picked space; never widen a conversation's audience) and says so with
`AgentSpaceSwitchNote` (a `status` region, announced). Its list opens above the chip (`listSide`, default `above`). It
shows the icon only while the row around it is narrower than `iconOnlyBelowRowWidth` (default 480 px, measured with a
`ResizeObserver`); `isIconOnly` `true` / `false` fixes it, a space without an icon always shows its name. With
`truncatesLabelWhenNarrow` (default false) a narrow row shows the icon AND the name cut with "…" instead
(`--agents-space-chip-narrow-label-max-width`, default 96 px; the name carries `data-label-truncated`) — for several
team spaces that look alike by icon; `isIconOnly` still wins. Test ids
`<testId>-trigger` (with `data-icon-only` in that mode), `-list`, `-option-<key>` (default `agent-space-chip`); the
note `agent-space-switch-note` (its region `agent-space-switch-note-region`). A chip without a list (no `onChoose`, one
space) carries the tooltip "The agent works in this space for the whole conversation." (icon only: "Space: …"). Roles: `--agents-space-chip-fill`, `--agents-space-chip-fill-hover` (default
`--agents-bg-var`, `--agents-bg-hover-primary`). Texts: "Space: %space%", "Space of the new conversation", "Space of
this conversation", "The agent works in this space for the whole conversation.", "Search spaces", "No space matches."
(`i18n-keys.json`).

With the package's anchored spaces (the backend's shared space and personal spaces) the chip reads them through
`useAgentSpaces()`: the client's optional `listAgentSpaces(query)` (`AgentSpacesQuery` → `ListedAgentSpacesPage` of
`ListedAgentSpace`, kind `AgentSpaceKind` — `RECORD` is reserved and never offered) and
`moveConversationToAgentSpace(conversationId, key, { confirmSharing })` (`ConversationAgentSpaceMove`). The HTTP
binding offers both with `hasAgentSpacesRoutes: true` (wire `WireAgentSpacesResponse`, `WireAgentSpaceChoice`,
`WireConversationAgentSpaceMoveResponse`, `mapWireAgentSpaceChoice`); the in-memory client with `agentSpaces`. Show the
chip only while `isAvailable`; groups ("Shared", "Personal") come as `groupLabel`, the search goes to the server
(`onSearchTextChange={agentSpaces.search}`); a personal → shared move asks the owner first (`confirmSharing`).

Team spaces and moves in every direction (backend `findSharedAudienceKeysOfAccount()`, `shared.besideApplicationSpaces`):
the list carries one shared choice per team space of the caller. A conversation of the personal or a team space moves
into one of the application's own spaces with `moveConversationToApplicationAgentSpace(conversationId, agentSpaceId,
{ confirmSharing })` (`ConversationApplicationAgentSpaceMove`; `POST …/{id}/moveToApplicationAgentSpace`, always
confirmed). Before any move, `previewConversationAgentSpaceMove(conversationId, { agentSpaceKey } | { agentSpaceId })`
(`AgentSpaceMoveTarget` → `ConversationAgentSpaceMovePreview`: `reasonAgainstMove`, `isSharingConfirmationRequired`,
`isTargetReadByOthers`, `fileReferencesStayingBehindCount`, `isFileCountComplete`, `connectionNamesNotUsableInTarget`,
`sourceSpaceMemoriesStayBehind`; `GET …/{id}/moveToAgentSpacePreview`, read-only) tells the owner what stays behind —
show it in the confirmation. `useAgentSpaces()` hands both out as `moveConversationToApplicationSpace` and `previewMove`.
The HTTP binding offers them with `hasAgentSpacesRoutes: true` (wire `WireConversationApplicationAgentSpaceMoveResponse`,
`WireConversationAgentSpaceMovePreviewResponse`); the in-memory client does not.

After a move the conversation carries a stored line of the move (backend: a `TOOL_MESSAGE` row labelled
`platform:AGENT_SPACE_MOVED`, `AGENT_SPACE_MOVED_ROW_LABEL`; the model never reads it): `ConversationMessageList`
renders it as a centered marker "Moved from %fromSpace% to %toSpace%" (`ConversationSpaceMoveMarker`, names read by
`parseSpaceMoveLine()`, `isSpaceMoveLine()`; "Moved to another space" when the text gives no names), also after a
reload, in the look of the call marker (its design roles `--agents-call-marker…`). Hosts: translate the two texts.
A newer line carries a data block of both spaces after its readable line (`<!-- agentSpaceMove {…} -->`;
`parseSpaceMoveDataBlock()`, `SpaceMoveLineSpace`: `kind`, `agentSpaceId`, `agentSpaceKey`, `name`): the marker then
names each space as the application names it for the reader today: first through
`AgentsEnvironment.readSpaceMoveLineSpaceName(space, signal)`, which receives the whole side (`SpaceMoveLineSpace`,
exported) and so also names a side without a key (a personal or shared space whose key is null); then through
`AgentsEnvironment.readAgentSpaceName(key)` (the hook the header of a widget of another space reads) when the side has
a key. A hook that answers no name (null, undefined, blank) or fails hands on to the next step; the stored name stays
without either hook, for a space no hook names, and on an older line without the block.

With the personal space beside the application's own spaces (backend setting `personal.besideApplicationSpaces`) a
personal conversation may carry a working context, one of the application's spaces the owner is looking at
(`AgentsConversation.workingContextAgentSpaceId`): send it with a personal start
(`startConversation({ …, workingContextAgentSpaceId })`) and change it when the owner switches projects with the
optional `changeConversationWorkingContext(conversationId, id | null)` (`ConversationWorkingContextChange`; HTTP: with
`hasAgentSpacesRoutes`, wire `WireConversationWorkingContextResponse`). A move from an application space into the
personal space answers the context it kept (`ConversationAgentSpaceMove.workingContextAgentSpaceId`). The
`ContinueInPersonalSpace` button passes the block's space to `startConversationInPersonalSpace(ownerText,
{ workingContextAgentSpaceId })` (`AgentsPersonalSpaceStartOptions`).

The history list with kind chips ("All spaces", the shared space, "Personal space", each with its count) reads through
`useConversationHistory({ agentSpaceKind })` (`UseConversationHistoryOptions`, `UseConversationHistoryResult`:
`conversations`, `hasAnswered`, `totalCount`, `countsByAgentSpaceKind`, `countsByAgentSpace`, `hasOlder`, `isLoadingOlder`,
`loadOlder`, `reload`, `updateConversation`, `removeConversations`): one `listConversationsPage(agentSpaceKey, options)` per read (`ConversationListQueryOptions` with `agentSpaceKind` —
`ConversationHistoryKind` `ALL` / `SHARED` / `PERSONAL` —, `includeDelegatedConversations`, `includeCountsByAgentSpace`,
`includeCountsByAgentSpaceKind`; answer `ConversationsListPage` with `ConversationHistoryKindCounts` and
`ConversationAgentSpaceCount`; wire `WireAgentSpaceConversationCount`, `WireAgentSpaceKindConversationCounts`, mapped by
`mapWireAgentSpaceConversationCount` / `mapWireAgentSpaceKindConversationCounts`). The chips' counts are root
conversations under the same filter as the list, so a chip's count is the `totalCount` of its list. "All spaces"
includes the old conversations without a space; without anchored spaces on the server a kind finds nothing (filter by
the space key instead). A host without anchored spaces passes `agentSpaceKey` (the space id; 0 = every space) and
`includeCountsByAgentSpaceKind: false`. "Show older" is `loadOlder()`: the next page of `top` (default 50) appended,
`hasOlder` while the filter's `totalCount` has more rows. The rows belong to the filter that read them: after a
change of `agentSpaceKey` or `agentSpaceKind` `conversations` is empty and `hasAnswered` false until the new filter's
first page answers (an empty list with `hasAnswered` true is an empty history). `updateConversation(id, patch)` changes
a listed row in place (a rename, a run state), `removeConversations(ids)` takes rows out (deleted, moved out of the
filter) with the total and the next page's position following; the chip counts refresh with `reload()`. `includeCountsByAgentSpace` answers the counts per space of
the whole history: the server counts them under the request's filters, so with a space filter the hook reads them in a
second request without it. The search over all conversations takes the same filter (`searchConversations(text, {
agentSpaceKind })`; the hook `useConversationsSearch(enabled, { agentSpaceKey, agentSpaceKind })`,
`UseConversationsSearchOptions`, searches again when the filter changes). Eval-run conversations are left out of the
list, its counts and the filtered search; `includeEvalRunConversations` (hook option, `ConversationListQueryOptions`,
`ConversationSearchOptions`) brings them back. The filter button sits beside the panel's search field: `AgentWindowSidePanel`'s `searchAccessory`.
`AgentModelPicker` draws nothing below two selectable models unless `isShownWithSingleModel`.

## The agent's admin views (`/admin`)

What an administrator reads about the agent, on the blocks of `@mgamadeus/ddd-admin-ui`: the context of one model call
(what the request was made of, in tokens), the request body as it was sent, and the skill catalog (what every skill,
tool package and tool adds to a turn). Like `/voice/admin` the entry loads the optional peers `@mgamadeus/ddd-admin-ui`,
`@mgamadeus/ddd-web` and `lucide-react`, needs `AdminUiProvider` above it and translates through the admin UI's text
function (`useTranslate().t`, the marker `m`); its keys are in `i18n-keys.json` with `usedIn` below `src/admin/` and the
contexts `agent-context`, `detail-view`, `payload-view`, `skill-catalog`, `tool-schema`, `tool-schema-part`. Tailwind
has to scan `node_modules/@mgamadeus/ddd-agents/dist/admin.js`.

```tsx
import {
  AgentSkillCatalogScreen,
  ContextCompositionPanel,
  SentPayloadPanel,
  createAgentInspectContextApi,
  createAgentSkillCatalogApi,
} from "@mgamadeus/ddd-agents/admin";

export const agentInspectContextApi = createAgentInspectContextApi({ baseApi: adminApi, apiPrefix: "/api/admin/ai/conversations" });
export const agentSkillCatalogApi = createAgentSkillCatalogApi({ baseApi: adminApi, apiPrefix: "/api/admin/ai/skillCatalog" });

<ContextCompositionPanel api={agentInspectContextApi} conversationId={conversationId} messageId={messageId} showCompactionThreshold />;
<SentPayloadPanel api={agentInspectContextApi} conversationId={conversationId} messageId={messageId} comparableMessages={otherModelCalls} />;
<AgentSkillCatalogScreen api={agentSkillCatalogApi} selectedToolName={toolName} onSelectTool={setToolName} />;
```

The list screens that draw their own page head (`AgentConversationsScreen`, `AgentVoiceCallsScreen`,
`AgentControlPanelScreen`, `AgentQualityScreen`, `AgentSkillCatalogScreen`) take `belowHeader?` beside `title?`,
`description?` and `headerActions?`: drawn right under the head, before the screen's own content
(`[data-slot="screen-below-header"]`), e.g. the host's route tabs; placed like `PageFrame`'s `belowHeader` (12 px under
the head, 24 px over the screen's first block). The recommended menu of the agent: skill
`ddd-module-agents-specialist` › `references/admin-views.md` › "The page head and the agent's menu".

**Context of a model call**

- `createAgentInspectContextApi({ baseApi, apiPrefix })` injects two queries (once per base api and prefix):
  `useContextCompositionQuery({ conversationId, messageId })` on
  `GET <prefix>/{conversationId}/messages/{messageId}/contextComposition` → `{ contextComposition, compactionThreshold? }`
  and `useSentPayloadQuery({ conversationId, messageId })` on `…/sentPayload` → `{ payload, isStoredPayload }` (the
  routes of `AdminAgentConversationsInspectTrait`). `createStaticAgentInspectContextApi({ contextComposition?,
  sentPayload? })` answers fixed data for reviews and tests.
- `ContextCompositionPanel` (`api`, `conversationId`, `messageId`, `showCompactionThreshold?`, `renderMarkdown?`): a
  segmented bar with one part per structural segment (system parts, tool schema blocks) and one part per role of the
  message tail (user messages, assistant replies, tool calls, tool results, signals; `×N` in the legend), a legend with
  tokens and shares, the line "N segments (M raw messages) · ≈T tokens", the mark "Reconstructed" or "As sent", and
  "View whole context". A click on a part or a legend entry opens its segments in a dialog: formatted (Markdown through
  `renderMarkdown`, else the admin UI's `MarkdownPreview` in its untrusted pipeline; a text that parses as a JSON object
  or array as a tree), raw, and copy. `showCompactionThreshold` adds the conversation's compaction threshold above the
  bar (threshold, where it comes from, how full the context is, whether compaction is due).
- A segment is labelled by the `label` the backend sends; without one the panel builds the label from the segment's
  type and provenance (`AGENT_CONTEXT_SEGMENT_TYPE_LABELS`, one entry per case of the backend's segment type enum). A
  type the package does not know yet shows under its own name in the family of the signals.
- Colours: every segment type belongs to one of ten families (`AGENT_CONTEXT_SEGMENT_TYPE_FAMILIES`); a family has one
  fill slot of `SERIES_FILL_CLASS_NAMES`, neighbours of one family step through its three strengths. The slots read the
  host's categorical chart colours `--series-1` … `--series-8` and fall back to the admin UI's colour roles where a host
  defines none; text never wears a series colour.
- `SentPayloadPanel` (`api`, `conversationId`, `messageId`, `comparableMessages?: { messageId, label }[]`,
  `defaultMode?`, `defaultComparedMessageId?`): the request body as a JSON tree or as text, with copy, and the mark
  "Stored payload" or "Rebuilt payload". With `comparableMessages` it offers a line diff against the payload of another
  model call (lines only in this call are removed lines, lines only in the other one added lines; unchanged runs fold).
  A payload may arrive as an object or as JSON text.

**Skill catalog**

- `createAgentSkillCatalogApi({ baseApi, apiPrefix })` injects three queries: `useSkillCatalogQuery()` on
  `GET <prefix>/skills` → `{ catalog }`, `useSkillToolDocumentationQuery({ toolName })` on
  `GET <prefix>/tools/{toolName}` → `{ documentation }` and `useSkillSharedBlocksQuery()` on `GET <prefix>/sharedBlocks`
  → `{ sharedBlocks }` (the routes of `AdminAgentSkillCatalogTrait`). `createStaticAgentSkillCatalogApi({ skills?,
  tool?, sharedBlocks? })` answers fixed data.
- `AgentSkillCatalogScreen` (`api`, `title?`, `description?`, `headerActions?`, `belowHeader?`, `selectedToolName?`, `onSelectTool?`,
  `renderMarkdown?`): the totals (general, purpose-bound, all), the general skills by namespace group (collapsible, the
  ungrouped ones last), the purpose-bound skills by purpose (with what the purpose preloads and may load), per skill its
  catalog line, total and a two-colour bar (instructions, tool definitions), its packages and tools, sub-skills nested
  under their root, a search over skills, packages and tools, the shared blocks, and a side sheet per tool: token
  breakdown (description, each parameter, envelope, `$defs`), the parameter table and the wire schema as the model
  receives it. With `selectedToolName` and `onSelectTool` the host keeps the open tool (in the URL, for example).
- The keyed maps of the answer (`parameters`, `defs`, `variants`) may arrive as an object or, when empty, as `[]`;
  `parameterTokens: [{ name, tokens }]` is read when present. The pure helpers (`buildSkillNamespaceSections`,
  `buildSkillPurposeSections`, `filterSkillTreeRows`, `buildSkillToolTokenParts`, `buildSkillToolParameterRows`, …) are
  exported for hosts that draw their own view.

**Generic blocks** (no agent in them; candidates for `@mgamadeus/ddd-admin-ui`): `ProportionBar` with
`computeProportionShares`, `JsonTree`, `CodeBlock`, `DetailModal`, `Disclosure`, `TokenFigure`, `LineDiffView` with
`diffLines` (a line diff by longest common subsequence; above `maximumCells` it lists removed then added lines and says
so) and `foldEqualLines`.

**Approval of a scheduled task's order.** A task the agent sets up waits in `PENDING_APPROVAL` until its owner
approves exactly the draft shown. `createAgentSchedulesApi` adds `useAgentScheduleOrderDraftQuery({ scheduleId })` on
`GET <prefix>/{scheduleId}/draft` (`AgentScheduleOrderDraft`) and `useApproveAgentScheduleMutation({ scheduleId,
draftHash })` on `POST <prefix>/{scheduleId}/approve` (`AgentScheduleApproveResponse`: `approved`, or `refusalReason`
`DRAFT_CHANGED` / `NO_DRAFT` / `STATUS`). `AgentScheduleOrderDraftPanel` (`api`, `scheduleId`, `shownDraftHash?`,
`interactive?`, `writesAllowed?`, `viewerAccountId?`, `onApproved?` and the host's words `describeCronSchedule`,
`describeRunPurpose`, `describePermission`, `agentName`) shows what the task does, when it is done, when and in which
zone it runs, how its runs work, where they report and what they may do without asking. A permission
(`AgentScheduleOrderPermission`: `mandateId`, `actionClass`, `description`, `agentConnectionId`,
`containsExternalRecipients`) shows a translated name per package action class (`AGENT_SCHEDULE_ORDER_ACTION_CLASSES`:
`CONNECTION_MAIL_SEND`, `CONNECTION_FILE_WRITE`, `CONNECTION_CHAT_POST`, `SCHEDULED_ORDER`; else "Permission"), below
it its connection and the server's `description` unchanged, "External recipients" as a badge: the limits (recipients,
folder, channels) are shown as the server words them until the draft carries them as fields.
`describePermission(permission)` gets the whole permission and answers `{ label, detail?, connection? }` in the host's
words (a `label` replaces the name, a `detail` the server's description, a `connection` the line "Connection #N"; an
absent or empty part keeps the package's), or null for the package's. A refusal names its reason in the package's
words (`NO_DRAFT`, `STATUS`, else "The task could not be approved."), never the server's English; a task deleted
meanwhile (404) reads "This task no longer exists.", not an error. "Approve" sends the hash of the
draft it shows, a newer draft is announced and shown only after "Show the new draft", a `DRAFT_CHANGED` refusal says so
— nothing is ever approved silently. `AgentSchedulesPanel` opens it as a dialog ("Review and approve") for a schedule
in `PENDING_APPROVAL` and passes the same words (`describeRunPurpose`, `describePermission`, `agentName`,
`viewerAccountId`). The chat widget of the backend's `ScheduleOrderApproval` block needs the host's api, so the host
registers it once, before the first chat. It comes with its own entry, `@mgamadeus/ddd-agents/admin/chat-widgets`,
because it loads the chat's widget registry (and with it the package's widgets and charts, which need `window`):
`./admin` imports nothing of it and stays loadable in a server render, so a host imports `./admin/chat-widgets` only
where it sets up the chat, in the browser:

```ts
import { createAgentSchedulesApi } from "@mgamadeus/ddd-agents/admin";
import { registerScheduleOrderApprovalWidget } from "@mgamadeus/ddd-agents/admin/chat-widgets";

export const agentSchedulesApi = createAgentSchedulesApi({ baseApi: adminApi, apiPrefix: "/api/admin/ai/agentSchedules" });

registerScheduleOrderApprovalWidget({
  api: agentSchedulesApi,
  describeCronSchedule: (expression) => describeRhythm(expression), // the host's words, or null for the expression
  describeRunPurpose: (runPurpose) => runPurposeLabel(runPurpose), // null keeps "Standard run" / the purpose's name
  describePermission: (permission) => permissionWords(permission), // { label, detail?, connection? }, or null for the package's
  // a hook for words a host reads in a component (its list of mandates); called on every render, wins over describePermission
  useDescribePermission: (scheduleId) => useMandatePermissionWords(scheduleId),
  agentName: "Ada",
  useViewerAccountId: () => useSignedInAccountId(), // a hook; a viewer who is not the owner reads who approves
});
```

The widget shows the panel; while the task waits, the owner (any viewer when `useViewerAccountId` answers null) gets
"Change", which puts "Please change the task: " into the composer (not sent), and "Discard", which reads the task
again and deletes it after a confirmation (`useConfirm`) only while it still waits — a task approved meanwhile in
another tab is not deleted. Every write control follows the admin UI's
`WriteAccessProvider` above it (a host that locks writes wraps its area in one) and the panel's `writesAllowed`; the
server checks again. A later call replaces the options (hot reload); a host component registered under the name before
must go (two registrations throw). Tailwind has to scan `dist/` for the widget too (the panel's classes are in a shared
chunk). Inside the chat the panel uses no `ul`/`li`/`p`/`h*` (lists are `role="list"`): the message markdown's rules
would restyle them.

The parts for a host that builds its own approval screen: the host's words are `AgentScheduleOrderTexts`
(`describeCronSchedule`, `describeRunPurpose`, `describePermission`, `agentName`; the panel's props and the widget's
options extend it), one permission's words `AgentScheduleOrderPermissionWords`; the draft route answers
`AgentScheduleOrderDraftResponse` (`draft`), a refusal carries `AgentScheduleApprovalRefusalReason`.
`readAgentScheduleApprovalOutcome(answer)` reads an approve answer as `AgentScheduleApprovalOutcome` (`approved`,
`draftChanged`, or `refused` with the server's `refusalReason` and English `refusalText`, data for a log);
`isShownScheduleDraftStale(shownDraftHash, storedDraftHash)` is true only while a newer draft waits (after the approval
no draft waits, which is no change to show); `formatScheduleMoment(utcDateTime, timeZone, locale)` writes a stored UTC
moment in the task's zone (`""` when unreadable, UTC for an unknown zone); `DEFAULT_SCHEDULE_RUN_PURPOSE`
(`Schedule.Run`) is the purpose that reads as "Standard run". `./admin/chat-widgets` also exports the widget's pieces
for a host that registers it under its own registry call: `SCHEDULE_ORDER_APPROVAL_WIDGET_TYPE` (the wire name
`ScheduleOrderApproval`), `parseScheduleOrderApprovalPayload(payload)` (`ScheduleOrderApprovalPayload`: `scheduleId`,
`draftHash`; null when it does not decode), `createScheduleOrderApprovalConversationWidget(readOptions)` (the component,
reading `ScheduleOrderApprovalWidgetOptions` on every render) and `RegisterScheduleOrderApprovalWidgetOptions` (the
options of `registerScheduleOrderApprovalWidget`, the same type).

**File search results.** `registerFileSearchResultsWidget(options?)` of `./admin/chat-widgets` registers the widget
`FileSearchResults` (the hits of a `findFiles` call, the block names its call with `hitsFromToolCallId`) and its canvas
`fileSearchResults` (`FILE_SEARCH_RESULTS_CANVAS_ID`). Needs `@mgamadeus/ddd-admin-ui` 0.21.0 or later (the rows and
tiles of `./search-hit`). It reads through the conversation client: `getConversationFileSearch` (the viewer's rights:
a hit the viewer may not open is a number, never a row) and `searchConversationFilesAgain` ("Search again": no new
message, the list is replaced). Without `getConversationFileSearch` the widget says the hits cannot be shown here; a
read that does not answer within 15 s (`readTimeoutMs`) fails with "Try again". A host with its own conversation client binding maps
the route answers with `mapWireConversationFileSearch` (wire shape `WireConversationFileSearchResponse`, both from `./client`).

```ts
import { registerFileSearchResultsWidget } from "@mgamadeus/ddd-agents/admin/chat-widgets";

registerFileSearchResultsWidget(); // optional: { hitLabels, readTimeoutMs }
```

A host that shows the drive in the canvas (`registerCloudDriveCanvases` of `@mgamadeus/ddd-clouddrive/canvas`) needs
no call: that registration brings the widget along (a later own call only replaces the options). It is not a package
widget of `./widgets`: its rows are admin-ui's, which only the admin entries may load. A second call is harmless.

The form follows the hits (`fileSearchResultsFormOf`): nothing found → where it searched, what it left out and why,
"Search everywhere" / "Other words"; one file → its row with the reason; 2–5 → rows with reason, place and passage; 6
or more → the best `FILE_SEARCH_TOP_ROWS` (3) without passage and "All n in the view" (delivered live, the canvas
opens by itself); mostly pictures → up to `FILE_SEARCH_PICTURE_TILES` (11) tiles (pictures through the host's
`FilePreviewSource`) and "+N". The header shows "As of HH:MM" (the snapshot). The hits are one listbox with one tab
stop (arrows, Home, End; Enter opens), the count is announced in a live region. In the canvas Space (or the round
mark, ⌘/Ctrl-click) chooses hits and "Use n in my next message" puts them into the composer's `AttachedFiles`. A click
opens the hit in its store's canvas (`registerDriveFileCanvasOpener`) with `DriveFileCard.openAtLocation` (the
passage's page, slide, sheet or line), else its `openLink` in a new tab. In a read-only transcript there is no "Search
again" and no choosing. Also exported: `createFileSearchResultsConversationWidget`, `createFileSearchResultsCanvasBody`,
`parseFileSearchResultsPayload` (`FileSearchResultsPayload`), `fileSearchResultsFormOf` (`FileSearchResultsForm`),
`FILE_SEARCH_RESULTS_WIDGET_TYPE`, `FileSearchResultsWidgetOptions`, `RegisterFileSearchResultsWidgetOptions`. The
read's shape is the contract type `ConversationFileSearch` of `./contract` (`ConversationFileSearchHit`,
`ConversationFileSearchPlace`, `ConversationFileSearchSkippedPlace`, `ConversationFileSearchTextRange`).

**Background jobs of a conversation.** `AgentConversationDetailScreen` has the tab `backgroundJobs`
(`AGENT_CONVERSATION_DETAIL_TABS`). With the runs read of the server (since 0.46.0, `useRunsQuery`, section "The
conversation's workspace, rounds and runs") it lists the runs: every call of a background-job tool, detached into its
job or ended in its step, with the timeline above. Without that read it lists the jobs of the conversation's tree, newest first, with every stored field — state
(`AGENT_BACKGROUND_JOB_STATE`, context `AGENT_BACKGROUND_JOB_STATE_CONTEXT`), delivery, live status, deadline, checks,
how the end was reported (`AGENT_BACKGROUND_JOB_REPORT_KIND_LABELS`, context `AGENT_BACKGROUND_JOB_REPORT_CONTEXT`) and
the outcome (`AgentInspectBackgroundJobOutcome`). It reads `useBackgroundJobsQuery` of `createAgentInspectApi` on
`GET <prefix>/{conversationId}/backgroundJobs` (`AgentInspectBackgroundJobsResponse`, mapped by
`mapAgentInspectBackgroundJobs` to `AgentInspectBackgroundJob`; empty at the trace level RESULT);
`createStaticAgentInspectApi` answers it from `backgroundJobs`.

### Eval runs: start, watch, stop (`/admin`, since 3.19.0)

Three screens on the routes of `AdminAgentEvalsTrait` and `AdminAgentQualityTrait`: the evaluation with the active run
and the latest runs, the start screen (cost first, the cap required) and the page of one run (live while it runs).

```tsx
import {
  AgentEvalRunScreen,
  AgentEvalRunStartScreen,
  AgentEvaluationScreen,
  agentEvalFollowUpUrlValuesOf,
  createAgentEvalsApi,
  createAgentQualityApi,
} from "@mgamadeus/ddd-agents/admin";

export const agentQualityApi = createAgentQualityApi({ baseApi: adminApi, apiPrefix: "/api/admin/ai/agentQuality" });
export const agentEvalsApi = createAgentEvalsApi({ baseApi: adminApi, apiPrefix: "/api/admin/ai/agentEvals" });

<AgentEvaluationScreen qualityApi={agentQualityApi} evalsApi={agentEvalsApi} agentName={agentName}
  evalRunStartHref="/agent/quality/evaluation/start" buildEvalRunHref={(id) => `/agent/quality/evaluation/runs/${id}`} />;
<AgentEvalRunStartScreen evalsApi={agentEvalsApi} agentName={agentName} modelNames={offeredModelNames}
  urlStateAdapter={urlStateAdapter} onEvalRunStarted={(run) => navigate(`/agent/quality/evaluation/runs/${run.id}`)}
  buildEvalRunHref={(id) => `/agent/quality/evaluation/runs/${id}`} usageLogSettingsHref="/agent/settings" />;
<AgentEvalRunScreen qualityApi={agentQualityApi} evalsApi={agentEvalsApi} evalRunId={evalRunId} agentName={agentName}
  buildEvalRunStartHref={(followUp) => `/agent/quality/evaluation/start?${new URLSearchParams(agentEvalFollowUpUrlValuesOf(followUp))}`} />;
```

- `createAgentEvalsApi({ baseApi, apiPrefix })` (tag `AGENT_EVALS_TAG`): `useEvalSuitesQuery`, `useEvalEstimateMutation`,
  `useStartEvalRunMutation`, `useActiveEvalRunQuery`, `useEvalRunProgressQuery`, `useStopEvalRunMutation`,
  `useEvalFollowUpSelectionQuery`. Start and stop invalidate the quality's run list. The active run and the progress
  poll every `EVAL_RUN_POLLING_INTERVAL_MS` while the run is active and stop at an end state (`withEvalRunPolling`,
  `evalRunPollingIntervalOf`). `createStaticAgentEvalsApi(data)` answers fixed data (`StaticAgentEvalsData`).
- `AgentEvaluationScreen` (`qualityApi`, `evalsApi`, `agentName?`, `evalRunStartHref?`, `buildEvalRunHref?`,
  `describeModelName?`, `describeAccount?`, `title?`, `description?`, `headerActions?`, `belowHeader?`,
  `urlStateAdapter?` with `AGENT_EVALUATION_URL_KEYS`, `pageSize?`): the active run (progress, time left, cost against
  the cap), the runs with state (`AGENT_EVAL_RUN_OUTCOME`, `evalRunOutcomeOf`), starter (account or console), models,
  case runs and cost; "Start run" is locked while a run runs; without any run an empty state explains a run and the
  first estimate.
- `AgentEvalRunStartScreen` (`evalsApi`, `agentName?`, `modelNames?`, `describeModelName?`, `describeStage?`,
  `describeAccount?`, `followUp?` or the URL keys `AGENT_EVAL_RUN_START_URL_KEYS`, `buildEvalRunHref?`,
  `onEvalRunStarted?`, `usageLogSettingsHref?`, `estimateDelayMs?`, the page-head props): suites or single cases, a
  skill filter, models (each with its cost per case run and its measured / assumed units), the flavor when a chosen
  suite has two, the cap (required, presets above the estimate, none above the highest cap a start accepts —
  `maxCapInUSD` of the estimate or the environment, named under the field; a cap above it blocks the start with
  `cap_above_maximum`), the judge's and the simulated user's model; beside it
  the estimate by part (`EvalCostBreakdown`) with the sum, the range, the cap against it (`EvalCapMeter`), the duration,
  the writing and the skipped case runs and every blocker (`evalStartBlockersOf`, `parseEvalCapInput`,
  `evalCapCheckOf`, `evalCapPresetsOf`). "Continue to confirmation" asks with every line, the start sends the shown
  estimate. A 409 shows "Run #N is already running" with its link (`agentEvalRunStartRefusalOf`). A follow-up comes as
  a reference (`agentEvalFollowUpUrlValuesOf`, `parseAgentEvalFollowUpReference`), never as a long URL.
- `AgentEvalRunScreen` (`qualityApi`, `evalsApi?`, `evalRunId`, `agentName?`, `buildEvalRunStartHref?(followUp)`,
  `canStopRun?`, `buildConversationHref?`, `describeModelName?`, `describeAccount?`, `backLink?`, `headerActions?`,
  `urlStateAdapter?` with `AGENT_EVAL_RUN_URL_KEYS`, `pageSize?`): preparing ("Cancel start"), running (progress by
  state, time left, cost so far against the cap with projection and estimate, cost by part, the case runs running now,
  "Stop run" with `EvalStopDialog`), stopping, and after the end why it ended with "Prepare rest run" and "Prepare
  repeat" (also per failed case run), its figures, cost and case runs; when the repeat names no case run (with
  `useEvalFollowUpSelectionQuery` in `evalsApi`, optional since 3.22.2) "Prepare repeat" is disabled with the reason
  (`EvalFollowUpEmptyReason`, `isEmptyEvalFollowUpSelection`); the start screen states it instead of an empty choice.
  `AgentQualityEvalRunScreen` keeps its props
  (`api`) and renders this screen; pass `evalsApi` to make it live.
- The texts are keys of `i18n-keys.json` (contexts `agent-eval-run-state`, `agent-eval-cost-part`, `agent-eval-cost`,
  `agent-eval-run`, `agent-eval-start`, `agent-eval-flavor`, `agent-eval-unit`, `agent-eval-progress`,
  `agent-eval-origin`, `agent-evaluation`, `agent-eval-case`). Every export: skill `ddd-module-agents-specialist` ›
  `references/admin-exports.md` › "Eval runs"; routes and gates: `references/admin-views.md` › "Eval runs".

### The conversation's workspace, rounds and runs (`/admin`, since 0.46.0)

The conversation detail shows what the agent did as data, read from the tool calls' outcomes
(`ConversationToolCallOutcome`, the server's `ToolCallOutcome`), never from a narrator call: a summary per round, a
sentence per step, the live strip of the running round, the tab "Workspace" (tab key `files`) with every file of the
conversation, downloads included, and the runs in the tab `backgroundJobs`. The URL keeps the filters (`round`,
`fileStep`, `job` in `AGENT_CONVERSATION_DETAIL_KEYS`).

**Reads.** `createAgentInspectApi` injects two optional queries: `useWorkspaceFilesQuery` on
`GET <prefix>/{conversationId}/workspaceFiles` (`AgentInspectWorkspaceFilesArg`: `turnNumber`, `changeTypes`, `states`,
`onlyPosted`, `onlyShown`, `agentBackgroundJobId`, `stepId`, `limit`, `offset`; answer
`AgentInspectWorkspaceFilesResponse`, mapped by `mapAgentInspectWorkspace` to `AgentInspectWorkspace`: the files
(`AgentInspectWorkspaceFile` with round, step, folder, state, shown and posted), the totals and state counts, the
counts per round (`AgentInspectRoundCount`, `mapAgentInspectRoundCounts`), the files the calls did not store
(`AgentInspectMissingFile`) and the outcome of each step of the page (`AgentInspectStepOutcome`)) and `useRunsQuery` on
`GET <prefix>/{conversationId}/runs` (`AgentInspectRunsArg`: `turnNumber`; answer `AgentInspectRunsResponse`, mapped by
`mapAgentInspectRuns` to `AgentInspectRuns`, each run an `AgentInspectRun`). A host whose server has neither route
leaves them out: the tab "Workspace" shows the recorded file changes, the tab of the jobs the jobs.
`createStaticAgentInspectApi` answers them from `workspaceFiles` and `runs`. The file states are
`AGENT_INSPECT_FILE_STATES` (`AgentInspectFileState`: `RELEASED`, `PENDING_SCAN`, `BLOCKED`, `QUARANTINED`, `MISSING`).

**Props of the screen.** `buildDriveFileHref(file: AgentInspectDriveFileReference)` builds the link "Open in the file
storage" of a file (drive space, node, path); it is asked only for a file the reader may see in the drive, without it
the tab shows no link. `renderFileThumbnail(fileChange, pixelSize, fallback)` (`AgentInspectRenderFileThumbnail`) draws
the thumbnail of a released picture the reader may see (an `<img>` that fills the tile, `fallback` while it loads or
when the drive has none; the tile lays it on a checkerboard
of two fixed greys, the same in light and dark, `CHECKERBOARD_STYLE`); without it a tile shows the file's type. `headTileWithTaskPlan` (`AgentInspectHeadTileWithTaskPlan`: `PLAN`, the default, or `FILES`)
picks the fourth tile of the head when the conversation has a task plan. A tab filtered from elsewhere is an
`AgentInspectTabFilter` on an `AgentInspectFilteredTab` (`files`, `backgroundJobs`, `requests`, `conversation`).

**One count.** The step's `fileCount` (each file once, at the first step that stored or named it) is the one count:
the line of a steps block adds its steps, the round's chip and side column read the round, the head tile and the tab's
counter read the conversation (`allFileCount`). Runs count by the server's rule (`AgentInspectRun.isCounted`,
`ConversationTraceStep.isCountedRun`): the round's chip, the tab's counter (`AgentInspectRuns.countedRunCount`, with a
live dot while `hasRunningRun`) and the line at the step show counted runs only; the tab lists the short ones apart.

**The round.** An opened round shows under its steps the block "Workspace of this round" (`RoundWorkspaceBlock`: tiles,
"+n", scan state, what was not stored, the link into the tab, a tile opens the file card as a drawer; it reads the
round when it comes near the screen, and again on every change signal while the round runs), each counted run's line
at its step (`RoundRunLine`, through the trace binding `renderStepFooter`: what it did, its files, how long, how it
ended; live with its phase and a bar; "goes on after the round" for a job that outlives it; the wait over the detach
window) and beside the steps the side column (`RoundSideFacts`: wait, files, runs, "Show only this round"). The chips
of the round's summary open the round at its block; on a phone they open `RoundWorkspaceSheet`. "Show the steps" opens
the round's steps blocks. The block is one component for every view of a round.

**Parts** (each usable on its own inside the screen's scope):

| Export | What |
|---|---|
| `RoundSummary` / `NotableIssueChip` / `describeRoundNow()` / `initialsOfName()` | the summary above a round: who asked where, the outcome badge (`AGENT_TURN_OUTCOME_STATE`), duration, cost, answer start, links into the tabs filtered on the round, notable issues as chips (each jumps to its place) / one chip / "step 7 captures the page example.com/fi-fi" for the running round / the avatar's initials |
| `LiveRoundStrip` | the strip of the running round on every tab: the phase each call reported with time and limit, what it waits for, step count, the task plan's current item, files in the scan, the round's buttons; read from the reader's activity. `LiveRoundFactsContext` / `useLiveRoundFacts()` hand its facts to the round's summary |
| `WorkspacePanel` / `groupWorkspaceFiles()` / `groupFileGroupsByRound()` / `buildStepOutcomeMap()` / `buildRoundFactsMap()` (`WorkspaceRoundFacts`) / `SelectedFile` / `AGENT_FILE_STATE` / `AGENT_FILE_STATE_CONTEXT` | the tab "Workspace": at "All rounds" one group per round to fold (newest first), in it the steps and jobs (a big group as tiles, released first), or by folder; group heads worded from the step's outcome, filters, state split, the picked file with preview, diff and the host's link, a sheet on a phone / the grouping / the outcomes of a loaded trace by step id / the state badges and their text context |
| `RoundWorkspaceBlock` / `RoundSideFacts` / `RoundWorkspaceSheet` / `buildStepNumbers()` / `ROUND_BLOCK_TILE_COUNT` | the round's workspace under its steps / the side column of a round / the phone's sheet "Workspace · Round n" / the reader's step numbers of a round / the tiles a block reads (7) |
| `RoundRunLine` / `isCountedRunStep()` | the line of a counted run under its step / whether a step gets one |
| `WorkspaceFileTile` / `isPictureFile()` / `CHECKERBOARD_STYLE` | a file's tile: thumbnail on the checkerboard, hatched while held, else its type / a picture by type or extension / the checkerboard |
| `describeBackgroundJob()` / `BackgroundJobFacts` / `AGENT_BACKGROUND_JOB_KIND_TEXTS` / `AGENT_BACKGROUND_JOB_KIND_CONTEXT` | a job's sentence by its kind in the reader's language (the stored label is the provider's English text; a command's or a wake-up's label is data and stands as the target) / what it reads of a job / the texts by kind / their text context |
| `RoundFilter` / `ROUND_FILTER_MAX_CHIPS` / `filterChipClassName()` | "All rounds" and a chip per round with its count; a select from six rounds on / the chip limit (5) / the class of a filter chip |
| `RunsTimeline` / `layoutRunsTimeline()` / `RunsTimelineLayout` / `RunsTimelineBar` | the runs on one axis: each call's foreground (inside, then over its detach window) and its job in the background; a bar opens its step / the pure layout (null without a run with a start) |
| `AgentRunStateFilter` / `isRunRunning()` / `hasRunHint()` | the runs' state filter (`ALL`, `RUNNING`, `FINISHED`, `WITH_HINT`) / a run still runs / a run has an outcome other than done, an issue, a note or a wait over its window |
| `StepOutcomeFacts` / `OutcomePhaseTimeline` / `OutcomeFileList` / `DetachWaitBar` | the open step: order, result, hints, wait, where it ran / the phases with time and limit / the files an outcome names (the rest counted) / the wait against the detach window and the job that ran on |
| `ChatDeliveryLine` | under an answer of a chat conversation: posted where and when, the jump to the post for a member of the channel, or not posted (`ConversationTraceChatDelivery`) |
| `convertChatLinkMarkup()` / `convertChatLinkMarkupToPlain()` / `hasChatLinkMarkup()` | Slack's link and mention markup as markdown / as plain text / whether a text holds it |
| `useIsNarrowScreen()` / `NARROW_SCREEN_MAX_WIDTH_PX` | the screen is a phone (below 640 px) / 639 |

**Words of the outcomes** (pure, `outcome-words.ts`). A tool reports keys, the view words them through the admin UI's
`t` (`OutcomeTranslate`): a tool's own text under its raw key wins, else the package's English defaults
(`AGENT_OUTCOME_ACTION_TEXTS`, `AGENT_OUTCOME_UNIT_TEXTS`, `AGENT_OUTCOME_NOTE_TEXTS`, `AGENT_OUTCOME_FACT_TEXTS`,
`AGENT_OUTCOME_PHASE_TEXTS`, `AGENT_OUTCOME_REASON_LABELS`), else the key in words (`wordsOfOutcomeKey()`).
`composeOutcomeSentence()` writes a step's line ("Saved the page example.com · 2 files · Logo not found") from
`describeOutcomeAction()`, `describeOutcomeCount()` and `describeOutcomeIssue()`; `describeOutcomeNote()`,
`describeOutcomePhase()`, `describeNotableIssue()` / `describeNotableIssueShort()` (the chip), `formatByteSize()`.
`AGENT_OUTCOME_STATUS` is the chip of a status other than `DONE`. `foldRepeatedSteps()` folds identical calls in a row
into one row with `repeatCount` (`AgentInspectStepWithRepeats`); `readDetachWait()` reads a step's `DetachWait`
(foreground against the detach window). New texts in the contexts `agent-outcome-*`, `agent-step-outcome`,
`agent-round`, `agent-round-outcome`, `agent-round-filter`, `agent-notable-issue`, `agent-live-strip`,
`agent-workspace`, `agent-workspace-filter`, `agent-file-state`, `agent-runs-timeline`, `agent-run`, `agent-run-filter`,
`agent-step-wait`, `agent-chat-delivery`, `agent-run-line`, `agent-round-workspace`, `agent-round-side`,
`agent-background-job-kind` (`i18n-keys.json`); they say "the agent", the host names it.

**Rights.** Everyone who may read the conversation sees names and sources of its files; a file outside the reader's
drive rights comes without drive node, space, versions and diff preview (no preview, no link, no download), and with
its scan state only while the server's `AI.conversationFiles.scanStateForEveryReader` is on. A reader at the trace
level RESULT gets both reads empty. Server side: skill `ddd-module-agents-observability-specialist`,
turn-trace-and-inspect, section 10a.

### The connections pages (`/admin`, since 2.0.0)

Two pages: the list `AgentConnectionsScreen` (tabs `accounts`, `standard` while there is a choice, `history`; `?tab=`)
and one page per account `AgentConnectionAccountScreen` (tabs `rights`, `channels` and `people` of the Slack bot,
`folders` with files, `signature` with mail, `history`; `agentConnectionAccountTabsOf()`). Both take
`AgentConnectionsHostProps` (`api`, `accountId`, `writesAllowed`, `oauth`, `texts`, `logos`, `chat`), the host's
`hrefs` (`buildAgentConnectionsHrefs(basePath)` builds the shape of the server's links,
`AgentConnectionsConfiguration::buildConnectionPageUrl()`) and `onNavigate`. The account page reads its query
(`capability`, `place`, `needed`, `cell=edit`, `refusal`, `channel`, `folder`, `reconnect=1`) from `search`:

```tsx
// <settingsPagePath>/[connectionId]/[[...tab]]
const hrefs = buildAgentConnectionsHrefs("/agent/connections");
<AgentConnectionAccountScreen
  api={agentConnectionsApi}
  accountId={accountId}
  connectionId={Number(params.connectionId)}
  tab={agentConnectionAccountTabOf(params.tab?.[0])}
  search={searchParams}
  hrefs={hrefs}
  onNavigate={(href, options) => (options?.replace ? router.replace(href) : router.push(href))}
  onLabelChange={setBreadcrumb}
  slackConversationsHref="/agent/slack?tab=conversations"
/>;

// <settingsPagePath>: forward the older query links first (they stay in chat history)
const redirect = agentConnectionsRedirectOf(searchParams);
if (redirect !== null) router.replace(redirect.kind === "account" ? hrefs.account(redirect.connectionId, redirect.tab, redirect.query) : hrefs.list(redirect.tab));
<AgentConnectionsScreen api={agentConnectionsApi} accountId={accountId} hrefs={hrefs} onNavigate={router.push} tab={listTab} />;
```

The older panel (`AgentConnectionsPanel`) with its drawers and dialogs is removed.

The tab `standard` shows only while two connected accounts offer one capability above OFF. History rows and the
notice of a refusal date a change as "today, 14:02" / "yesterday, 18:44" / "9 Dec, 16:20" and name a team by the
client's team name, never the server's stored `placeLabel`. Text contexts besides the account page's:
`agent-connection-day-time`, `agent-connection-refusal-reason` (translate them with the other keys of `i18n-keys.json`).

### The connections without the screens (`/admin/connections-api`, `/connections/pure`)

`/admin/connections-api` holds the connections without screens, icons or texts: `createAgentConnectionsApi` (with its
static twin, route table and tag), the wire types, the values and pure rules and the OAuth return helpers; it loads
`@mgamadeus/ddd-admin-ui/logic/pure` alone (the endpoint injection). `/connections/pure` holds the same request
builders, wire types, values (the team-share rules of released drive roots included:
`agentConnectionDriveTeamShareFilesLevelChoicesUnder`, `isAgentConnectionDriveTeamShareAsConnection`) and OAuth helpers
and imports no package at all, type-only imports included: for a host
that installs no admin-ui and sends the requests itself (its own client, a worker, server code, a test).

```ts
import { buildAgentConnectionsRequests, canManageAgentConnection } from "@mgamadeus/ddd-agents/connections/pure";

const requests = buildAgentConnectionsRequests("/api/admin/agent-connections");
const { url, method, body } = requests.setPlaceLevel({ connectionId: 12, placeKey: "owner", capability: "MAIL", level: "DRAFT" });
await fetch(url, { method: method ?? "GET", body: body === undefined ? undefined : JSON.stringify(body), headers: { "Content-Type": "application/json" } });
```

A request is `AgentConnectionsRequest` (`url` with its query string, `method`, `body`; the shape of admin-ui's
`InjectedRequest`), the builders' type `AgentConnectionsRequests`. All three entries hand out the same bindings.

### The Slack bot's channels and people (`/admin`, since 0.32.0)

Since 2.0.0 the channels and people of the agent's Slack bot are the tabs `channels` and `people` of its account page
(`AgentConnectionAccountScreen`; `?channel=<id>` opens a channel's drawer); its conversations stay on the Slack page
(`slackConversationsHref`). The parts: Channels (released channels, the ones the bot is in but not released,
`/invite @<bot>`, the release and edit drawer `AgentConnectionSlackChannelDrawer`), people (link to an admin, unlink)
and the log in the tab `history` (each
row's operation and outcome as translated labels, contexts `agent-connection-operation` and `agent-connection-outcome`,
the server's words only as the tooltip; the last error under the head and on the connection card as a translated
summary of `lastErrorKind`, context `agent-connection-last-error`, its text only as a detail; since 0.33.2). It
needs the backend routes `GET connections/{id}/slack/channels`, `…/slack/users`, `…/addressChoices`,
`POST …/addresses/remove`, `…/accountLinks/remove`; `createAgentConnectionsApi` injects them as optional hooks
(`useAgentConnectionSlackChannelsQuery`, `useAgentConnectionSlackUsersQuery`, `useAgentConnectionAddressChoicesQuery`,
`useRemoveAgentConnectionAddressMutation`, `useUnlinkAgentConnectionAccountMutation`; an api object a host builds itself
without them shows no channel tabs). The older link `?slack=<id>` redirects to `<id>/channels`. The texts are English keys in the context `agent-connection-slack`
(`i18n-keys.json`); the bot is named by the workspace's bot name, else the connection's name.


### The Slack page and the analysis of a Slack conversation

`AgentSlackScreen` is the Slack page of a menu of its own: the agent's Slack bot (the first one the reader may manage,
`findAgentSlackConnection()`) as `AgentConnectionSlackDetail` with `variant="page"`: the workspace and the bot in the
head, a link to the connection itself (`buildConnectionHref`), the tabs Channels · Conversations · Accounts · Log. The
host keeps its place in the URL (`readAgentSlackPageLocation()`, `agentSlackPageParametersOf()`,
`buildAgentSlackPageQuery()`: `?tab=`, `?channel=`, `?conversation=&round=`).

The two views of one conversation link to each other per round:

| From | Link | Binding |
|---|---|---|
| the analysis' head, each round, the end of the rounds, the line of what was read along | the Slack view at the round | `buildChatConversationHref` (`AgentConversationDetailScreen`, `AgentConversationsScreen`) |
| each round, the end of the rounds | the message in Slack, in its workspace (locked for a reader who is no member of the channel) | the trace's links |
| each answer in the Slack view | "Follow round n" (the round block beside the transcript) | `renderRoundTrace` (chat binding): the host renders `AgentConversationRoundTrace` with its inspection API |
| each answer, the round block's head | "Round n in the analysis" (`?round=n`) | `buildConversationHref` (chat binding) and `buildAgentInspectRoundHref()` |

```tsx
<AgentSlackScreen
  api={agentConnectionsApi}
  accountId={accountId}
  chat={{
    buildConversationHref: (aiConversationId) => `/agent/conversations/${aiConversationId}`,
    renderRoundTrace: ({ aiConversationId, turnNumber }) => <AgentConversationRoundTrace api={agentInspectApi} conversationId={aiConversationId} turnNumber={turnNumber} />,
  }}
  buildConnectionHref={(connectionId, channelId) => hrefs.account(connectionId, "channels", channelId ? { channel: channelId } : null)}
/>
```

Text contexts: `agent-chat-place`, `agent-chat-link`, `agent-chat-watch`, `agent-chat-footer`, `agent-chat-read-along`,
`agent-slack-page`, `agent-connection-chat-round`, `agent-connection-chat-counts`, `agent-connection-chat-peer`.

### The Slack bot's conversations (`/admin`, since 0.33.0)

The channel drawer sets a channel's behaviour (`READ_WHEN_ASKED`, `WATCH` with its cooldown
`AGENT_CONNECTION_WATCH_COOLDOWN_CHOICES` / `AGENT_CONNECTION_DEFAULT_WATCH_COOLDOWN_MINUTES`, `ALWAYS`), answers
without a mention and the channel's space; `agentConnectionAddressSettingsProblemOf()` names what the backend refuses
(ALWAYS or a space for an EXTERNAL channel), `agentConnectionEffectiveBehaviourOf()` reads the values of 0.32
(`AgentConnectionAddressLegacyBehaviour`) as WATCH, `AgentConnectionBehaviourBadge` shows it,
`AGENT_CONNECTION_ADDRESS_AUDIENCE_SHORT_LABEL` the audience in a table cell.

The Slack detail gains the tab Conversations (`AgentConnectionChatConversationsTab` with `AgentConnectionChatConversationsTable`),
a channel's conversations (`AgentConnectionChatChannelView`) and one conversation with its markers and a trace per
turn (`AgentConnectionChatConversationView`). They need the backend routes of `AdminAgentConnectionChatConversationsTrait`
(`GET connections/{id}/chatConversations`, `…/chatChannels/{channelId}/conversations`, `…/chatConversations/{conversationId}`;
the DDL of 0.33 first); `createAgentConnectionsApi` injects them as optional hooks
(`useAgentConnectionChatConversationsQuery`, `useAgentConnectionChatChannelConversationsQuery`,
`useAgentConnectionChatConversationQuery`; without them there is no Conversations tab). The host keeps the open channel
or conversation in its URL and binds the links into its own screens:

```tsx
<AgentSlackScreen
  api={agentConnectionsApi}
  accountId={accountId}
  tab={slackTab}
  onTabChange={(tab) => setSearch({ tab })}
  chatView={slackChatView}
  onChatViewChange={(view) => setSlackChatView(view)}
  chat={{
    buildConversationHref: (aiConversationId) => `/admin/agent/conversations/${aiConversationId}`,
    describeModelName: (modelName) => modelLabels[modelName] ?? null,
  }}
  texts={{ sharedAgentSpaceName: "Team space" }}
/>
```

`AgentConnectionSlackChatView` is a channel (`{ kind: "channel", channelId }`) or a conversation
(`{ kind: "conversation", conversationId }`); both bindings reach the parts as `AgentConnectionsChatBindings`.
Deep links: `buildAgentConnectionSlackSearch()` writes an `AgentConnectionSlackLocation` as a query string with the
parameters `AGENT_CONNECTION_SLACK_LINK_PARAMETERS`, `readAgentConnectionSlackLocation()` reads it back,
`agentConnectionSlackChannelHref()` opens a channel in Slack.

Wire types and values: `AgentConnectionChatConversationsResponse`, `AgentConnectionChatConversationResponse`,
`AgentConnectionChatMessage`, `AgentConnectionChatMarker`, `AgentConnectionChatDecidedBy`, `AgentConnectionChatScope`,
`AgentConnectionChatState`, `AgentConnectionChatRange`, `AgentConnectionChatChannelCounts`,
`AgentConnectionChatFilterChoice`, `AgentConnectionChatTimeline` (`AgentConnectionChatTimelineSegment`),
`AgentConnectionChatTranscriptEntry`, `AgentConnectionChatTranscriptFilter`; the lists `AGENT_CONNECTION_CHAT_SCOPES`,
`AGENT_CONNECTION_CHAT_STATES`, `AGENT_CONNECTION_CHAT_RANGES`, `AGENT_CONNECTION_CHAT_TRANSCRIPT_FILTERS` and their
texts `AGENT_CONNECTION_CHAT_SCOPE_LABEL`, `AGENT_CONNECTION_CHAT_SCOPE_HEAD_LABEL`, `AGENT_CONNECTION_CHAT_STATE`,
`AGENT_CONNECTION_CHAT_RANGE_LABEL`, `AGENT_CONNECTION_CHAT_MARKER_LABEL`, `AGENT_CONNECTION_CHAT_DECIDED_BY_LABEL`,
`AGENT_CONNECTION_CHAT_TRIGGER_LABEL`, `AGENT_CONNECTION_CHAT_TRANSCRIPT_FILTER_LABEL` (context
`AGENT_CONNECTION_CHAT_CONTEXT`). Pure rules: `filterAgentConnectionChatConversations()`,
`sortAgentConnectionChatConversations()`, `agentConnectionChatCountsByChannel()`, `agentConnectionChatFilterChoicesOf()`,
`agentConnectionChatRangeFromOf()`, `agentConnectionChatCooldownEndOf()`, `agentConnectionChatSilentReadsOf()`,
`agentConnectionChatToolCountsOf()`, `agentConnectionChatModelLabelOf()`, `agentConnectionChatInitialsOf()`,
`buildAgentConnectionChatTimeline()`, `buildAgentConnectionChatTranscript()`, `isAgentConnectionChatMessageShown()`,
the guards `isAgentConnectionChatScope()`, `isAgentConnectionChatState()`, `isAgentConnectionChatRange()`. The text of a
direct conversation is shown to its own person only (the backend sends none to others).

### Mail signatures (`/admin`, widgets, since 0.43.0)

A mail account (`hasAgentConnectionMailAccess()`, in `./admin`, `./admin/connections-api` and
`./connections/pure`) has the tab `signature` on its account page (since 2.0.0; before, the drawer of its menu): per send-as address the signature as a recipient sees it (light and
dark in a sandboxed frame, and as text), its source (GMAIL or MANAGED), auto-append, the versions (view, compare,
restore), a test mail to the mailbox's own address and, without Gmail's signature permission, the hint to consent once
more. It needs the backend routes of `AdminAgentConnectionMailSignaturesTrait` (`GET connections/{id}/mailSignatures`,
`POST …/mailSignatures/set`, `…/revert`, `…/settings`, `…/loadFromProvider`, `…/testMail`); `createAgentConnectionsApi`
injects them as optional hooks (`useAgentConnectionMailSignaturesQuery`, `useSetAgentConnectionMailSignatureMutation`,
`useRevertAgentConnectionMailSignatureMutation`, `useUpdateAgentConnectionMailSignatureSettingsMutation`,
`useLoadAgentConnectionMailSignatureFromProviderMutation`, `useSendAgentConnectionMailSignatureTestMailMutation`;
without them there is no tab `signature`). A host lets the agent design a signature by opening its chat with a
prefilled request:

```tsx
<AgentConnectionAccountScreen
  {...accountPageProps}
  onDraftSignatureWithAgent={(connectionId, address) =>
    openAgentChat({ prompt: `Design a mail signature for ${address} (connection ${connectionId}).` })}
/>
```

Without `onDraftSignatureWithAgent` the tab offers no "Let the agent design it". The texts are English keys in the
contexts `agent-connection-mail-signature-*`.

The chat draws three new widgets: `MailSignatureProposal` (the signature found in the sent mails, its evidence and
variants), `MailSignatureDesign` (the layouts light, dark and as text) and `MailSignatureChange` (the step of
`setMailSignature`, Run and Discard). `MailThread` marks inline pictures and forwarded mails among the attachments;
`MailDraftPreview` shows the send-as address, the files with their origin, the forwarded mail and the signature.

### Read-only transcripts and the live view (`/admin`, `/chat`, since 0.42.0)

The inspection's tab "Conversation" and one Slack conversation render their messages with the chat's own renderer,
read-only, and follow a running turn live. The renderer loads lazily with the first transcript (the `./admin` entry
stays loadable without `window`); until then a message shows as plain text.

```tsx
import {
  AgentConversationDetailScreen,
  AgentSlackScreen,
  createAgentConnectionChatReadClient,
  createAgentInspectReadClient,
  readAgentConnectionChatRealtimeToken,
  readAgentInspectRealtimeToken,
} from "@mgamadeus/ddd-agents/admin";

const transcriptClient = useMemo(
  () =>
    createAgentInspectReadClient({
      baseApi: adminApi,
      apiPrefix: "/api/admin/ai/agentInspect",
      dispatch,
      // subscribeWithGrant: the host's own transport over the inspector's grant; leave out to read at an interval
      subscribeToConversationChanges: (conversationId, onSignal, onEnd) =>
        subscribeWithGrant(() => readAgentInspectRealtimeToken({ baseApi: adminApi, apiPrefix: "/api/admin/ai/agentInspect", dispatch }, conversationId), onSignal, onEnd),
    }),
  [dispatch],
);

<AgentConversationDetailScreen api={agentInspectApi} conversationId={conversationId} transcriptClient={transcriptClient} />;

<AgentSlackScreen
  api={agentConnectionsApi}
  accountId={accountId}
  chat={{
    buildTranscriptClient: ({ connectionId, conversationId, describeAnswerVia }) =>
      createAgentConnectionChatReadClient({ baseApi: adminApi, apiPrefix: "/api/admin/agent-connections", dispatch, connectionId, conversationId, describeAnswerVia }),
    transcriptFrameAttributes: { "data-agents-theme": "admin" },
  }}
/>;
```

- **Read-only client.** `createReadOnlyConversationClient(reads)` (`./chat`, `ReadOnlyConversationReads`) answers only
  the reads it is given and rejects every write and every other read with `AgentsClientError` `forbidden`, code
  `READ_ONLY_TRANSCRIPT`; no write-only member exists on it, so no widget offers an action.
  `createAgentInspectReadClient` (`CreateAgentInspectReadClientOptions`) and `createAgentConnectionChatReadClient`
  (`CreateAgentConnectionChatReadClientOptions`, with `describeAnswerVia` for the words of `BUTTON` / `TEXT`) build it on
  the view's own routes (`GET …/stepConfirmations/{id}`, `GET …/activity`), run through the host's base query
  (`readInjectedQuery`, `InjectedQueryDispatch`). `readAgentInspectRunState` reads the run state from the inspection's
  header for a transport's fallback.
- **Grants of the change signal.** `readAgentInspectRealtimeToken` and `readAgentConnectionChatRealtimeToken` read the
  host's grant (`AgentInspectRealtimeTokenResponse`: `token`, `path`, `conversationId`, `expiresInSeconds`); 404 until
  the host implements it on the backend. The host signs in to its transport with it and passes
  `subscribeToConversationChanges`; `useInspectLiveSignal` (`InspectLiveState`: `off`, `live`, `disconnected`) turns
  signals into re-reads, at most one per 1.2 s. The signal carries ids and a status only.
- **Rendering parts.** `ConversationTranscriptScope` (the frame: providers, the read-only context) and
  `ConversationTranscriptMessage` (`ConversationTranscriptMessageRole`: `USER`, `PERSON`, `ASSISTANT`) from `./chat`;
  `useIsReadOnlyTranscript()` tells a widget it is inside one (contract: skill `ddd-module-agents-widgets-specialist`,
  interaction-contracts). `ConversationTranscriptReadOnlyContext` itself is exported from `./chat` too, for a host
  frame of its own; the live chat provides it for a reader who may only read (`isReadOnlyForReader`). `parseConnectionEnvelope` takes a chat turn's envelope apart (`ConnectionEnvelope`,
  `ConnectionEnvelopePlace`, `ConnectionEnvelopeMessage`, `ConnectionEnvelopeMarker`); `ConnectionOriginChip` shows
  one message's origin and `InspectOwnerMessage` the message that started a turn (the raw envelope only with debug).
  A line of a person's text shaped like a message start of another channel stays text.
- **Stored step.** `AgentInspectStepConfirmationResponse` carries `answeredByName` and `answeredVia`; the card shows
  "Run by %name% · %time%" / "Discarded by %name% · %time%" and "View only". In a Slack conversation an answer row
  without an author folds into its card (`isAgentConnectionChatAnswerFoldedIntoCard`).
- **Live view.** `ReadOnlyTurnActivity` (`ReadOnlyTurnActivityProps`) shows "%agentName% is working · running for
  0:42", the turn's step lines (the owner's narrated line, else "Tool: %name%"; a delegation "{count} helpers started")
  and the open background jobs by label with their clock; no Stop. `ReadOnlyViewNote` (`ReadOnlyViewNoteProps`) is the
  sticky bar under a transcript ("View only. …", "To the newest"); `--agents-read-only-note-bottom` (default 0.5rem)
  lifts it above a floating composer of the host.
- **Texts.** New keys in the contexts `agent-read-only-activity`, `agent-read-only-view`, `agent-inspect-live`,
  `agent-connection-origin`, `agent-inspect-turn-facts`, `agent-connection-chat-step-answer` (`i18n-keys.json`).

## The agent composer bar (`AgentComposerBar`, `/chat`)

The agent's input, always open at the bottom of every page: the host's mascot left of a pill, centred in the content
area. Mount it once in the shell, outside the page content, so a half-typed draft survives a page change. It reuses
`ConversationMessageInput` (compact form) and takes the voice start button as a slot.

```tsx
import { AgentComposerBar } from "@mgamadeus/ddd-agents/chat";
import { AgentVoiceChatStartButton } from "@mgamadeus/ddd-agents/voice";

<AgentComposerBar
  mascot={(state) => <MyMascot state={state} />}       // idle | compact | focused | busy
  placeholder="Ask anything"                            // a text key
  onSubmit={(text) => openMyChatWith(text)}             // false keeps the text
  onOpenConversation={() => openMyChat()}               // a click on the mascot
  isHidden={isMyChatOpen || isOnMyChatRoute}
  isBusy={isRunning}
  countBadge={unread > 0 ? <MyBadge count={unread} /> : null}
  voiceStartButton={<AgentVoiceChatStartButton agentSpaceId={spaceId} onStart={openMyChatForVoice} />}
  firstVisitHint={{ text: t("Ask me anything, right here"), storageKey: "my.agentBarHint" }}
  keyboardShortcut
/>
```

**Behaviour.**

- **Wide windows** (tablet and desktop): fixed at the bottom centre of the content area, starting after
  `var(--ddd-content-inset-left, 0px)`; at most 720 px wide, shifted right where the area is too narrow for the mascot
  beside it. 12 px above `env(safe-area-inset-bottom)` plus the lifts (`--ddd-bottom-bar-lift`,
  `--agents-composer-bar-page-lift`).
- **Scroll shrink:** while a scroller moves down by at least `AGENT_COMPOSER_BAR_SCROLL_THRESHOLD_PX` (8) the bar is the
  short pill (as wide as its translated placeholder on one line, only the placeholder or the start of a draft, the
  mascot at 80 %); it grows back on the way up, within `AGENT_COMPOSER_BAR_PAGE_EDGE_PX` (24) of the scroller's top or
  end, once the scroll rested `restDelayMs` (`AGENT_COMPOSER_BAR_REST_DELAY_MS`, 700), under the pointer and with the
  focus. By default it follows every scroll of the page — the window and inner containers, caught in the capture phase
  on `document`, each scroller with its own last position; `scrollContainer` (`AgentComposerBarScrollContainer`) restricts it to one element. The hook is
  `useAgentComposerBarScrollCompact`.
- **Phone** (window ≤ `phoneMaxWidthPx`, default `AGENTS_PHONE_MAX_WIDTH_PX`, 767; independent of
  `AgentsEnvironment.phoneLayout`): the band spans the window, the mascot 12 px from the left, bottom
  `calc(4px + env(safe-area-inset-bottom) + var(--ddd-bottom-bar-lift, 0px))` with 8 px padding below, so it rests as a
  48 px input pill exactly on the line of a shell's 48 px menu button (12 px from the bottom). With a
  shell's bottom bar (`body[data-ddd-bottom-bar]`) it ends before the menu button
  (`padding-right: calc(20px + var(--ddd-bottom-bar-menu-width, 0px))`), on its line. With the focus it grows, takes the
  whole row and stands above the keyboard (`+ var(--ddd-keyboard-inset)`, else the bar's own measure). Without a shell
  it works standalone, with no menu offset.
- **Hidden** by `isHidden`, `body[data-ddd-bottom-bar="other"]`, `body.agent-modal-open` and a page bottom bar that asks
  so; hidden, it is `inert` (or `visibility: hidden`), out of the tab order. Fade and an 8 px sink of 400 ms; with
  `prefers-reduced-motion: reduce` no transitions at all.
- **Sending:** `onSubmit(text, options)` (the host opens its chat with the text as the first message); without it the bar
  starts a conversation in `agentSpaceKey` through the conversation client around (`startConversation`), hands it to
  `onConversationStarted` and opens it with `onOpenConversation(conversationId)`. After an accepted send the input lets
  the focus go, so the bar rests again.
- **Keyboard:** `keyboardShortcut` makes ⌘J / Ctrl+J (`isAgentComposerBarShortcut`, the physical key; also inside a
  text field) put the caret into the bar's input; while the bar shows no input (hidden, the face form, a page bar, an
  open agent window) `onKeyboardShortcutWithoutInput` runs instead — e.g. the host opens its chat and calls
  `focusAgentsComposerInput(chatWindowElement)`, which focuses a package composer below the scope now or as soon as one
  mounts (at most `AGENTS_COMPOSER_FOCUS_WAIT_MS`, 4 s; answers the cancel). Every package composer marks its editable
  text with `data-agents-composer-input` (`AGENTS_COMPOSER_INPUT_ATTRIBUTE`). The mascot button names the shortcut
  (`aria-keyshortcuts`, a title with `agentComposerBarShortcutLabel()`), never while the first-visit bubble shows.

**Host options.**

| Prop | Default | |
|---|---|---|
| `mascot` | — | a node or `(state: AgentComposerBarState) => node`; the root also carries `data-agent-composer-bar-state` for a CSS rig. Not interactive itself: with `onOpenConversation` the bar wraps it in a button exactly the mascot's box (no padding, no line height, no box shadow; a shadow is `--agents-composer-bar-face-shadow`, a `filter`) |
| `mascotLabel` | "Open the conversation" | the mascot button's accessible name, translated |
| `placeholder` | "Ask anything" | a text key |
| `form` | `bar` | `AgentComposerBarForm`; `face`: the mascot alone in the bottom end corner ("face only") |
| `isHidden`, `isBusy` | `false` | hide it (the host's chat route, its window open); the state `busy` |
| `countBadge` | — | a node on the mascot's top end corner (unread answers) |
| `onSubmit`, `agentSpaceKey`, `onConversationStarted`, `onOpenConversation` | — | sending, above |
| `scrollContainer`, `restDelayMs`, `phoneMaxWidthPx` | page, 700, 767 | scroll shrink and the phone band |
| `voiceStartButton` | — | in place of send while the input is empty |
| `firstVisitHint` | — | `AgentComposerBarFirstVisitHint` `{ text, storageKey? }`: a bubble above the mascot, once per browser until closed (`useAgentComposerBarFirstVisitHint`, key `AGENT_COMPOSER_BAR_FIRST_VISIT_HINT_STORAGE_KEY`) |
| `keyboardShortcut`, `onKeyboardShortcutWithoutInput` | `false` | above |
| `inputProps` | — | further props of `ConversationMessageInput` (`AgentComposerBarInputProps`: `actionsSlot`, `actionsSlotStart`, `topSlot`, `hostComposerWidgets`, `onFilesPasted`, …) |
| `inputApiRef` | — | the input's handle (`focusInput`, `insertTextIntoInput`) |
| `testId` | `agent-composer-bar` | the input's is `<testId>-input`, the mascot `-mascot`, the badge `-count`, the bubble `-hint` |

**A page that pins its own bottom bar** (a save bar): put `data-agents-page-bottom-bar` on it (`AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE`;
no value or `face`: the mascot alone in the corner, `hidden`: no bar), or call
`useAgentComposerBarPageBottomBar(mode, { pageBarRef, isShown })` (`AgentComposerBarPageBottomBarMode`): `face` and
`hidden` set the attribute while mounted, `lift` measures the page bar and publishes its height as
`--agents-composer-bar-page-lift` (`AGENTS_COMPOSER_BAR_PAGE_LIFT_PROPERTY`) on `<body>`, so the bar stands on it.

**Colours and sizes** (roles, all optional): `--agents-composer-bar-pill` (the pill; unset `--agents-bg`, white),
`--agents-composer-bar-glow` (the glow around it, stronger on the short pill; unset the CTA colour; the reference look
is a cyan), `--agents-composer-bar-face-size` (56 px) and `--agents-composer-bar-face-size-phone` (44 px),
`--agents-composer-bar-face-shadow` (a `filter`, unset none), `--agents-composer-bar-hint-surface`,
`--agents-composer-bar-hint-shadow`, `--agents-composer-bar-layer` (the `z-index`; unset one above the shell's
chrome, `calc(var(--layer-chrome, 30) + 1)`). The glow role restyles the
package's default `GlowFrame`; a host's own `GlowFrame` component draws its own.

### The bottom-bar contract with a host shell

A shell with a phone bottom bar and a menu button (e.g. `@mgamadeus/ddd-admin-ui`) and this bar agree through
documented names on `<body>`; neither package imports the other. The names are exported as constants from `/chat` and
pinned by a spec; renaming one is a breaking change on both sides.

| Name | Constant | Who writes | Meaning |
|---|---|---|---|
| `body[data-ddd-bottom-bar]` = `rest` \| `composer` \| `other` | `DDD_BOTTOM_BAR_ATTRIBUTE`, `DDD_BOTTOM_BAR_STATE_REST`, `DDD_BOTTOM_BAR_STATE_COMPOSER`, `DDD_BOTTOM_BAR_STATE_OTHER` (`DddBottomBarState`) | the shell; the composer only `composer` ↔ `rest` | absent: no bottom bar (the composer works standalone). `rest`: menu button and pill share the row. `composer`: the input has the focus, the menu button steps aside. `other`: another layer owns the bottom edge, both hide |
| `--ddd-bottom-bar-menu-width` | `DDD_BOTTOM_BAR_MENU_WIDTH_PROPERTY` | the shell | the menu button's width, px |
| `--ddd-content-inset-left` | `DDD_CONTENT_INSET_LEFT_PROPERTY` | the shell | where the content area starts on a wide window (side menu or rail) |
| `--ddd-keyboard-inset` | `DDD_KEYBOARD_INSET_PROPERTY` | the shell | the on-screen keyboard's height, px |
| `--ddd-bottom-bar-lift` | `DDD_BOTTOM_BAR_LIFT_PROPERTY` | the host (the shell only reads it) | how far a bar the host pins to the bottom edge lifts the row, px; read with a `0px` fallback |
| `body.agent-modal-open` | `AGENT_MODAL_OPEN_CLASS_NAME` | the host's agent window | both hide |
| `ddd-bottom-bar-composer-focus` on `document`, `detail.focused` | `DDD_BOTTOM_BAR_COMPOSER_FOCUS_EVENT` (`DddBottomBarComposerFocusDetail`) | the composer, on every focus change | a shell that keeps the attribute from its own state follows it (so an open keyboard reads `composer`, not `other`) |
| `--ddd-composer-band-height` | `DDD_COMPOSER_BAND_HEIGHT_PROPERTY` | the composer | the window's bottom its band takes, px: the band's height with its offset from the bottom edge (the face alone in the face form), `0px` while it is hidden (`isHidden`, `other`, `agent-modal-open`, a page bar's `hidden`); kept while the phone band rides on the keyboard; removed on unmount. The shell pads its content by it, so the last row stays above the band |
| `--layer-chrome` | `DDD_SHELL_CHROME_LAYER_PROPERTY` | the shell's theme | its fixed chrome's `z-index`; the band sits at `calc(var(--layer-chrome, 30) + 1)`, under the shell's overlays |

On every focus change the composer first dispatches the event, then sets the attribute to `composer` (focus) or back to
`rest` (blur), only while the attribute is present and never over `other` (`markDddBottomBarComposerFocus`,
`readDddBottomBarState`); unmounted with the focus it reports the blur. `DDD_BOTTOM_BAR_CONTRACT_PROPERTIES` lists the
four properties the composer reads (three written by the shell, the lift by the host); the package check lets the stylesheet read exactly these, `--layer-chrome` and
`--ddd-composer-band-height` besides `--agents-*`, every read with a fallback.

### Host adoption of the composer bar

What a host sets to put the composer bar on every page (no new peer and no changed peer range; `lucide-react` and the
other peers as in 2.4):

1. **Mount** `AgentComposerBar` once in the shell, outside the page content, where the host's agents environment
   reaches it (its texts; the conversation client only when the bar starts conversations itself).
2. **Mascot and texts:** `mascot` (the host's own figure; a function of `AgentComposerBarState` for its poses),
   `mascotLabel`, `placeholder` (a text key), `firstVisitHint` with the host's own text and storage key.
3. **Sending and opening:** `onSubmit` to open the host's chat with the text (or `agentSpaceKey` and
   `onConversationStarted` to let the bar start the conversation), `onOpenConversation` for a click on the mascot,
   `isHidden` on the host's chat route or while its agent window is open, `isBusy`, `countBadge`, `voiceStartButton`,
   `keyboardShortcut` with `onKeyboardShortcutWithoutInput`.
4. **Shell:** a shell with a phone bottom bar (e.g. `@mgamadeus/ddd-admin-ui` 0.17.0 or later with `bottomBar`) needs
   nothing more: the contract above does the rest. The host's agent window sets `agent-modal-open` on `<body>` while
   open; a page with its own bottom bar marks it (`data-agents-page-bottom-bar`) or calls
   `useAgentComposerBarPageBottomBar`.
5. **Look:** the roles `--agents-composer-bar-*` in the host's theme (pill, glow, face sizes, layer).
6. **Texts:** re-run the text export; the mascot's default name "Open the conversation" is now also used without a
   context.

## Stylesheet and theme

- The package's root rules (`:root` variables, the image render's `html, body` reset) sit in the cascade layer
  `agents-defaults`: a plain host rule or a host layer declared after it wins (`@layer agents-defaults, base, …;`).
- Dark: `prefers-color-scheme`, `data-theme="dark|light"` on the root element, and `data-agents-theme="dark|light"`,
  which pins over both. `followHostColorScheme({ darkClassName: "dark" })` or `({ attributeName: "data-mode" })` mirrors
  a host theme kept as a class or an attribute into `data-agents-theme`; it returns the stop.
- Colour tokens: set the plain variables (`--agents-fg`, `--agents-fg-cta`, `--agents-shadow`, …); package rules mix
  them with `color-mix()`. The `--agents-<name>-rgb` triplets of 0.1 keep working at the root element: each plain colour
  of the triplet list defaults to `rgb(var(--agents-<name>-rgb))`.
- `--agents-fg-on-cta` is the text on the `--agents-fg-cta` fill (the primary button; white by default in both themes);
  a host whose CTA colour is light in dark mode sets it dark there.
- `--agents-fg-on-accent` is the text on an accent fill (white in light, dark in dark mode); `--agents-fg-on-dark` stays
  white for text over a dark scrim.
- **Sizes** derive from `--agents-font-size-base` (default `16px`), not from the root's font size: the build writes
  every `rem` of the package's stylesheets as `calc(<n> * var(--agents-font-size-base, 16px))`. A host whose root is
  14 px keeps the package's sizes (the terminal's text stays 12 px); at a 16 px root every size computes as before. A
  host sets the variable on purpose to scale the package's text and room as a whole. Container queries keep `rem`
  thresholds (a custom property cannot stand there). The SCSS sources exported as files still write `rem`.
- `--agents-terminal-command` (optional) is the colour of the terminal block's command line; unset it is the
  terminal's text colour `--agents-terminal-fg` (no longer the fixed white of `--agents-fg-on-dark`), so a host that
  lightens the panel (`--agents-terminal-bg`, `--agents-terminal-fg`) keeps the command at 4.5:1 or more
  (`_terminal-contrast.spec.ts`).
- `--agents-view-modes-track` is the rail of the view mode switch (`TraceViewModeSwitch`); unset it is a 6 % tint of
  `--agents-fg`. A host whose neutral controls share one surface colour sets it to that colour.
- **Design roles** (all optional; unset, each keeps the look the package has without it, so a host sets only the ones
  its design language needs):

  | Role | What it colours | Unset |
  |---|---|---|
  | `--agents-steps-surface`, `--agents-steps-radius`, `--agents-steps-padding` | the steps of a turn in the thread (`TurnTrace`) as a card of their own | flat on the chat |
  | `--agents-pill-active-bg`, `-fg`, `-shadow`, `-hover-bg` | the strong pill: the shown view mode (Kurz / Normal / Ausführlich) and the Stop button of a running turn | white raised pill; outlined Stop |
  | `--agents-primary-action-bg`, `-fg`, `-hover-bg` | the primary action (`Button` variant `shimmer`: send, retry, submit) | the shimmer gradient |
  | `--agents-composer-edge`, `--agents-composer-focus` | the composer's edge (`--ai-border-size` wide) and its edge while typing | `--ai-stroke-color` |
  | `--agents-card-shadow` | the shadow of a card on the chat (widgets, markers, notices); popovers and tooltips keep theirs | the card shadow |
  | `--agents-plan-done`, `-done-fg`, `--agents-plan-running`, `--agents-plan-you`, `-you-fg`, `-you-edge` | the task plan's marks, progress segments and the "waits for you" chip | `--agents-fg-cta`, the warning tint |
  | `--agents-plan-section-running`, `--agents-plan-section-criterion`, `--agents-plan-detail-shadow` | the step drawer of the task plan: the "Running" and "Done when" sections, the drawer's shadow over the tree | the CTA tint, the neutral fill, the drawer shadow |
  | `--agents-highlight`, `--agents-highlight-edge` | the row a plan item or a search hit jumps to (`data-trace-highlighted`) | an accent tint |
  | `--agents-font-display`, `--agents-font-display-weight` | titles and big figures: the plan's title, a step's title, the widget text variants `hero`, `headline`, `title`, `gaugeValue` | the chat's face |
  | `--agents-day-pill`, `-edge`, `-padding`, `-height`, `-gap`, `-mark`, `-mark-display` | the day separator's label as a pill with a small mark | bare text |
  | `--agents-call-marker`, `-fg`, `-shadow`, `-height`, `-padding`, `-weight`, `-icon-bg`, `-icon-fg`, `-started-bg`, `-started-fg`, `-meta`, `-meta-weight` | the call marker in the thread ("voice call started · 10:12") | the raised surface pill with a state badge |

  A host whose chat sits in a shadowed window sets `--agents-card-shadow` to a hairline (`0 0 0 1px …`): one shadowed
  layer, the cards inside lift by their edge.
- **Design-language roles** (all optional, like the design roles: unset, each part keeps exactly the value it has
  without them, held by `src/styles/_design-language-roles.spec.ts`). A host with a design language of its own sets
  them, typically on `body` under its own switch; the package never defines them. Declarations a part had no value
  for before (the answer pill's shadow, hover fill and focus ring, the option tile's focus ring, the running plan row's
  text colour and corner, the level switch's shadow and backdrop filter) are emitted only below an ancestor with
  `data-agents-design-language` (any value, e.g. on `body`): without it these parts declare nothing new, so a host's
  own `button` shadow or surface shadow keeps showing. The other roles need no attribute:

  | Role | What it styles | Unset |
  |---|---|---|
  | `--agents-selected`, `--agents-selected-fg` | a selected step: the own message of the agent chat (`ConversationMessageUser` `theme="dark"`, radius 20, no line), the chosen answer pill (`QuickReplies`), a selected option tile (`MultiChoice`, its inset ring takes the same colour), the selected tab of a widget | bubble `--agents-chat-user-bubble-background` / `-text`; pill `--agents-fg-cta` / `--agents-bg-surface`; tile an 8 % CTA tint with a CTA ring, label `--agents-fg-cta`; tab `--agents-bg-surface` / `--agents-fg` |
  | `--agents-control-fill`, `--agents-control-fill-hover`, `--agents-control-shadow` | a control straight on the chat: the answer pills and the option tiles of the setup and choice widgets; the pill's hover fill and shadow only with `data-agents-design-language` | `--agents-bg-surface`, no hover fill, pill no shadow, tile THE card shadow (`--agents-card-shadow` or the package's) |
  | `--agents-control-edge` | the edge line of a control: the answer pill's border (rest and hover), a default button's inset edge and a field's border inside a widget; `transparent` drops the line | pill `--agents-brd-gl`, hover `--agents-fg-cta`; button and field `--agents-brd-gl` |
  | `--agents-control-tint`, `--agents-control-tint-hover` | a control inside a widget, on the card ground (the widget host's wrapper `[data-agents-widget-root]` or a widget surface `[data-surface-level]`): default and muted buttons, text fields, selects, date inputs, the tab track | default button `--agents-bg-surface` / hover `--agents-bg-var`; muted 6 % / 10 % of `--agents-fg`; fields `--agents-bg-surface`; tab track `--agents-bg-var` |
  | `--agents-focus-ring` | the focus ring (a `box-shadow`) of the answer pills and the option tiles (only with `data-agents-design-language`; the tile's rule keeps the specificity of `.option`), and of buttons, tabs and fields inside a widget | pills none, tiles their shadow, buttons and tabs a 2 px surface gap with a 2 px CTA ring, fields an 18 % CTA glow |
  | `--agents-focus-outline` | the focus outline of the answer pills and option tiles; set it to `none` with `--agents-focus-ring` | `2px solid --agents-fg-cta` (pill, offset 2 px), `0.125rem solid --agents-fg-cta` inset (tile) |
  | `--agents-card-radius` | the corner of a top-level widget frame on the chat: `WidgetSurface` elevated, a rich kit node's own tile, the entity mention card, the canvas launcher cards | the card radius, 16 px; nested tiles, compact frames and chips keep theirs |
  | `--agents-control-blur` | the backdrop filter of a control on the chat, a whole `backdrop-filter` value (`blur(16px) saturate(140%)`); today the level switch's track | `none` |
  | `--agents-own-message-radius` | the corner of the own message of the agent chat (`ConversationMessageUser` `theme="dark"`) | 20 px |
  | `--agents-own-message-fill`, `--agents-own-message-shadow` | the own message on a phone (`phoneLayout`): its glass fill and shadow, blurred by `--agents-control-blur` | `--agents-selected`, else the bubble colour; no shadow |
  | `--agents-sheet-surface`, `--agents-sheet-shadow`, `--agents-sheet-veil` | the bottom sheet of the phone layout (`AgentSheet`) and the veil under it | the surface; a soft shadow; a 32 % dark veil |
  | `--agents-viewer-veil` | the veil of the file viewer (`FileViewer`) and the ring around its focused controls | 90 % of `--agents-neutral-950` (the darkest neutral, `#081018` in light and dark: rgba(8, 16, 24, 0.9)) |
  | `--agents-accent-on-dark` | the focus ring of the file viewer's controls on the veil | `--agents-fg-on-dark` |
  | `--agents-file-viewer-layer` | the stacking level (`z-index`) of the file viewer, above the host's own windows | 1100 (above the sheets' 1000) |
  | `--agents-composer-tiles-padding`, `--agents-composer-tiles-gap` | the room of the composer's file tiles (`AttachedFilesComposerTiles`; the list carries `data-slot="attached-files-composer-tiles"`, `ATTACHED_FILES_COMPOSER_TILES_SLOT`): the list's padding and the gap between tiles | 8 px 8 px 0 (`0.5rem 0.5rem 0`); 10 px |
  | `--agents-space-chip-fill`, `--agents-space-chip-fill-hover` | the space chip in the composer's bottom row (`AgentSpaceChip`): its fill and the button's hover fill | `--agents-bg-var`; `--agents-bg-hover-primary` |
  | `--agents-space-chip-narrow-label-max-width` | the widest name of the space chip in a narrow row with `truncatesLabelWhenNarrow` (cut with "…") | 96 px |
  | `--agents-gallery-tile-edge` | the 1 px edge of an `ImageGallery` tile (each tile carries `data-slot="image-gallery-tile"`, `IMAGE_GALLERY_TILE_SLOT`); `transparent` drops the line and keeps the tile's size; the selected tile keeps its CTA edge and ring | `--agents-brd-gl` |
  | `--agents-proposal-eyebrow-color` | the line above a widget in which the agent proposes a step ("%agentName% suggests", `AgentProposalEyebrow`; today `ExtendConnectionPermission`, both forms; hidden by `AgentsEnvironment.showsProposalEyebrow: false`), shared by every such widget | the muted text colour `--agents-fg-light` |
  | `--agents-chat-message-gap` | the room between the rows of the message list (own message, a turn's trace, the answer) and between the lines of a turn's trace; set, the trace's own margin drops to 0, so every pair stands this far apart | 24 px between rows, 8 px between trace lines (compact 6 px), the trace 6 px (compact 4 px) further from its neighbours |
  | `--agents-plan-running-row-fill`, `--agents-plan-running-row-edge` | the running step row of the work plan (`TaskPlanPane`): its fill and its 1 px inset line (`transparent` = no line); the marks keep `--agents-plan-running` | a 10 % CTA tint, a 35 % CTA line |
  | `--agents-plan-running-row-fg`, `--agents-plan-running-row-radius` | the running step row's text colour (the title; the number and the note keep the light foreground) and corner; only with `data-agents-design-language` | the inherited colour, 12 px |

  With `data-agents-design-language` the level switch's track (`TraceViewModeSwitch`) is a control on the chat: fill
  `--agents-view-modes-track`, else `--agents-control-fill`, else the 6 % tint; shadow `--agents-control-shadow`;
  backdrop filter `--agents-control-blur` (each unset: today's track, no shadow, no filter). The setup progress stepper
  is the host's own node (`progressStepperSlot`): the package draws no stepper and has no roles for it.

  The frame shadow of widgets and kit nodes is the existing `--agents-card-shadow`. A role that names another variable
  (`--agents-control-fill: var(--my-control-fill)`) resolves where it is set: a host that re-points its own variable on
  a card or a dark surface sets the role there too. The package's own highlight (`--agents-highlight`) is a different
  role (the row a plan item jumps to) and is not part of this set.
