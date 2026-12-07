# Knowledge check 0.31.0

Version: 0.31.0
Since: v0.30.1

A minor release (new public members on a tool result and new web exports), two commits:

- `ef07d50d` (PHP, agent skills): the chat channels usable here are named as name and id by `listConnections`; a
  released channel's name given as `channelId` is resolved to its id (anything else is refused with the released
  channels); the skill `Agent.Connections.Overview` tells the model that it never sees a connection's credentials and
  where they are set.
- `717df9ad` (`web/`): the context breakdown in the chat's look in `./chat` (`AgentChatContextDialog`,
  `AgentChatContextPanel`, the shared logic moved to `web/src/context-composition/`), host tabs and tab labels in the
  side pane, host tooltips and a price format in the chat-window parts, and `ConversationContextComposition.breakdown`
  in the HTTP conversation client.

## Changelog entries

- **The chat channels usable here, as name and id** — tools references/agent-connections.md (the bullet "Chat
  channels as name and id"), tools SKILL.md (the AgentConnections row); agent skills `Agent.Connections.Overview`
  and `Agent.Connections.Chat` (use the id, where the list is); the docblocks of `listConnections`,
  `readChatThread`, `postChatMessage` and `AgentConnectionSummaryDto::$chatChannels`.
- **A released channel's name is resolved to its id** — the same bullet and skills.
- **The agent says that it never sees a connection's credentials** — agent skill `Agent.Connections.Overview`
  (body bullet "Passwords, tokens and keys", description); tools references/agent-connections.md (the bullet
  "Credentials are never the agent's").
- **The context breakdown in the chat's look (web)** — widgets references/chat-window-parts.md (section "Context
  fill", the side pane example), widgets SKILL.md (the chat-window parts row), web/README.md (Chat-window parts).
- **Host tabs and tab labels in the side pane (web)** — chat-window-parts.md (section "Side pane", "Host tabs and
  labels"), web/README.md.
- **Host tooltips and price format (web)** — chat-window-parts.md (the intro, the model picker table, the compact
  trace view menu).

## New symbols

PHP (`ef07d50d`):

| Symbol | Knowledge |
|---|---|
| `AgentConnectionSummaryDto::$chatChannels` | CHANGELOG.md; references/agent-connections.md; agent skills Overview and Chat |
| `AgentConnectionsOverviewMCPPackage::CHAT_CHANNELS_NONE_RELEASED` | CHANGELOG.md; references/agent-connections.md |
| `AgentConnectionsBaseMCPPackage::findReleasedChatChannelIds()`, `findChatChannelNamesById()`, `describeChatChannels()` (protected) | CHANGELOG.md (the first two); references/agent-connections.md (the first two) |
| `AgentConnectionsChatMCPPackage::resolveReleasedChannelId()`, `findAllowedChannelIds()`, `refuseChannelOutsideReleasedChannels()`, `buildChannelNameResolvedNote()`, `normalizeChannelName()` (protected) | CHANGELOG.md, references/agent-connections.md (resolve, refuse, note) |
| `AgentConnectionsOverviewMCPPackage::describeChatChannelsUsableHere()` (protected) | the docblock |

No PHP class, tool, config key, route, console command or server message is new. The tool result of
`listConnections` carries one more nullable field per connection (the web types do not carry it; it is null on the
admin screens); the descriptions of `listConnections`, `readChatThread` and `postChatMessage` changed (no tool
surface snapshot is kept in the repository). `AgentConnectionsChatMCPPackage::requireChannelAllowed()` stays for
subclasses (exact ids; the tools now call `resolveReleasedChannelId()`).

Web (`717df9ad`, `./chat` unless named):

| Web symbol | Knowledge |
|---|---|
| `AgentChatContextDialog`, `AgentChatContextDialogProps` | CHANGELOG.md; chat-window-parts.md; README; SKILL.md |
| `AgentChatContextPanel`, `AgentChatContextPanelProps`, `AgentChatContextView` | CHANGELOG.md; chat-window-parts.md; README |
| `agentChatContextReadsOfClient`, `agentContextCompositionResponseOfClient`, `AgentChatContextClient` | CHANGELOG.md; chat-window-parts.md |
| `AgentContextReads`, `AgentContextQueryState`, `AgentContextQueryHook` | CHANGELOG.md; chat-window-parts.md |
| `ConversationContextComposition.breakdown` (`./contract`, `./client`) | CHANGELOG.md; chat-window-parts.md; README |
| `AgentSidePaneHostTab`, `AgentSidePaneTabLabels`, `agentSidePaneTabIdsOf`, `agentSidePaneTabLabelOf`; props `extraTabs`, `labels`, `renderTab` | CHANGELOG.md; chat-window-parts.md; README |
| `AgentChatPartTooltipRenderer`, `formatAgentModelListPrice`; props `renderTooltip` (`AgentModelPicker`, `TraceViewModeMenu`), `formatPrice` | CHANGELOG.md; chat-window-parts.md |
| `AgentContextCompositionEntry.positionInFamily`, `AgentContextSegmentView.family` / `.positionInFamily` (`./admin`) | CHANGELOG.md |
| `formatAgentContextPluralText`, `AgentContextTranslateFn` (internal, `src/context-composition/`) | chat-window-parts.md (the plural) |

`public-api.json`: additions only (`./chat`: 7 values, 10 types; `./admin` unchanged). `i18n-keys.json`: 11 new
keys, none removed, no context changed (the shared texts moved from the admin marker `m` to `textKey` with the same
contexts). `AgentContextDialog` in `./admin` is unchanged; the shared files moved from `src/admin/context/` to
`src/context-composition/` and the admin entry exports the same names from there.

A new public member: agents 0.31.0, so ddd-agent-sandbox releases in the same run.

## Knowledge pass (a fresh session, not the one that built the change)

Done by a session that did not build the change, against `git diff v0.30.1..HEAD`, adversarially. Result: no
blocker. The builders' two sections are merged into this one file; the PHP section's "`web/` is unchanged" was wrong
once `717df9ad` landed and is gone, and the same phrase in the CHANGELOG's first entry now says that the web types do
not carry the field.

- **Channel names stay among the released channels.** `resolveReleasedChannelId()` takes the exact id when it is
  released, else compares the reference only with the display names of the ids `findAllowedChannelIds()` returns
  (`findChatChannelNamesById()` is called with those ids and only describes them: a name never adds a channel). An
  unreleased channel's name therefore never resolves; it is refused like an unreleased id. An exact released id wins
  over a released channel whose display name is that id (both are released; nothing crosses).
- **Refusals list only released channels**, built from `findAllowedChannelIds()` again. The ambiguity refusal lists
  every released channel, not only the matching ones.
- **No channel leaks where the connection may not be used.** `refuseChannelOutsideReleasedChannels()` always runs
  `requireConnectionGatesBeforeBoundary()` first (usable: stage, revoked, expired, paused, not connected; audience;
  level of the tool's declared operation), before any channel is named, also when the account has access here; with
  no access here `findAllowedChannelIds()` runs the gates itself. The shared-space test asserts the "only for me"
  refusal without a channel id. A resolved name goes through `runRead` / `runOutwardStep` with their full gates
  before any provider call; the note is written only after that.
- **`chatChannels` in `listConnections`** is filled only for a connection with a CHAT permission row, and is null
  unless the connection is usable (the same three conditions as `requireUsableConnection()`: status CONNECTED,
  current stage, not paused), the CHAT level here is READ or above (`getEffectiveLevel()` is OFF without access here,
  which covers space and audience) and the reach has access (`findReleasedChatChannelIds()` non-null). READ / SEND
  follows the level here (SEND from SEND_WITH_APPROVAL up).
- **Ambiguous and normalised names.** The comparison is trimmed, leading `#` characters stripped, `mb_strtolower`;
  two channels whose names normalise alike ("Sales", "#sales") count as two matches and are refused as ambiguous, so
  two channels are never taken as one. An empty or `#`-only reference matches nothing. Side effect: "#sales" is
  refused although one channel is named exactly "#sales" when another is named "Sales" (fail closed, no wrong post).
- **Credentials skill text.** Accurate: no connection MCP package or its DTOs reads or returns a password, token, key
  or secret (searched `src/Presentation/Mcp/Client/Connections`), and "the connection settings" is the term the skill
  already uses for connecting. The description is 838 characters (whitespace folded); the catalog entry with the
  sub-skills stays within `AISkill::MAX_DECISION_CATALOG_ENTRY_CHARS` (test
  `AgentConnectionsOverviewCredentialsSkillTextTest`).
- **The breakdown read is DEBUG on the server.** `AgentConversationTraceTrait::getAIConversationMessageContextComposition()`
  (the route `GET …/{id}/messages/{messageId}/contextComposition` the HTTP conversation client calls) runs
  `authorizeConversationAccess()`, `findTraceableConversation()` and `throwForbiddenUnlessTraceDebugAllowed()` before
  building the composition; the admin route has its own trait. The client gate (`resolveCanSeeAgentDebugParts`) only
  decides what is drawn: `AgentChatContextPanel` and `AgentChatContextDialog` render the reading `CompositionView`
  only after it.
- **`breakdown` exposes nothing new to the customer-side client.** The route always answered the whole composition
  (segment texts, provenance, threshold) to a DEBUG reader; the HTTP mapper used to keep only the flat segments
  (labels, tokens). The trimming was client-side and never a protection: whoever got the answer had the texts on the
  wire. `breakdown` keeps in memory what that same reader already received. A host's own older route behind the
  binding (`contextComposition` on the wire) keeps its own gate, as before.
- **`./admin` exports identical.** `public-api.json` changes by additions only, all in `./chat`; `web/src/entries/admin.ts`
  changes only the source paths of the same names.
- **The import walk** (`_AgentChatContextDialog.spec.tsx`) starts at `entries/chat.ts`, follows every relative
  `import` / `export … from` transitively (type-only and side-effect imports included, multi-line specifiers too) and
  fails on any `@mgamadeus/ddd-admin-ui` specifier; it asserts that `AgentChatContextDialog.tsx` was reached. It does
  not follow dynamic `import()` or SCSS `@use`; neither occurs in the walked tree (the chat's stylesheet uses only
  `../trace/trace-mixins`), and no source imports with a `.js` suffix (which the walk would skip silently).
- **A host tab whose id is a built-in id** (`extraTabs: [{ id: "context" }]`) is excluded only by the docblock ("never
  one of the built-in ids"), not at run time: the row then draws two buttons with the same React key, both with the
  host's label and both selected, and `AgentSidePaneBody` draws the built-in body, never `renderTab`. No gate is
  bypassed (the built-in context body keeps its own debug gate). Not a blocker; see the open points.
- **Host labels and tooltips are text.** Tab labels, `AgentSidePaneHostTab.label` and the labels handed to
  `renderTooltip` are rendered as JSX text or passed as strings; no `dangerouslySetInnerHTML` in `src/chat` or
  `src/context-composition`. The chat's segment texts are plain text too. What a host's `renderTooltip` does with the
  string is the host's.
- **Public surface.** No application or persona names and no local paths in the added lines of the diff.

## Runs

- `vendor/bin/phpunit`: 9778 tests OK (364 skipped), 59227 assertions.
- Web: `pnpm typecheck` clean; `pnpm test` (vitest) 309 files / 2741 tests passed.
- `ddd-knowledge-check release --since v0.30.1 --dir .`: coverage 19 new symbols (2 of them members of classes the
  tag had), 17 named, 2 left out with a reason, 0 not named; consistency 6051 symbols and 243 links, 0 findings; the
  only complaint is the version (`composer.json` still names 0.30.1 until the release bump).

## Open points

- Channel names come from the display names of the connection's addresses (the connection settings). A channel
  released only by a CHANNEL boundary, without an address, is listed by its id alone and cannot be named; the
  package asks no provider for channel names (that would be a provider call outside the gate on every
  `listConnections`). If evaluations show boundary-only channels, a name lookup belongs in the adapters
  (`ChatAgentConnectionAdapter`), cached, as a minor.
- READ/SEND in `chatChannels` follows the CHAT level here, the same for every channel. Outside production a post
  reaches only the internal channels; that is named in `recipients` (`posts: only …`), not per channel.
- The credential sentence names "the connection settings" generically; a host with another name for that screen
  overrides the skill file.
- `extraTabs` does not guard against an id of a built-in tab (see the pass above); a later patch could drop or rename
  such a tab, or the reference could state the rule beside the docblock.
- The chat's dialog shows the sent payload only through an `api` with `useSentPayloadQuery` (the admin's api); the
  HTTP conversation client has no sent-payload read yet. A client method would be a later minor.
- The dialog renders in place as a fixed layer (no portal), so the `--agents-*` roles of the chat around apply; a
  transformed ancestor clips it.
