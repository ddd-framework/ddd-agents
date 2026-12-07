# Knowledge check 0.31.0

Version: 0.31.0
Since: v0.30.1

A minor release (a new public member on a tool result): two gaps a host's connection evaluations found. The chat
channels usable here are named as name and id by `listConnections`, and a released channel's name given as
`channelId` is resolved to its id (anything else is refused with the released channels). The skill
`Agent.Connections.Overview` tells the model that it never sees a connection's credentials and where they are set.

## Changelog entries

- **The chat channels usable here, as name and id** — tools references/agent-connections.md (the bullet "Chat
  channels as name and id"), tools SKILL.md (the AgentConnections row); agent skills `Agent.Connections.Overview`
  and `Agent.Connections.Chat` (use the id, where the list is); the docblocks of `listConnections`,
  `readChatThread`, `postChatMessage` and `AgentConnectionSummaryDto::$chatChannels`.
- **A released channel's name is resolved to its id** — the same bullet and skills.
- **The agent says that it never sees a connection's credentials** — agent skill `Agent.Connections.Overview`
  (body bullet "Passwords, tokens and keys", description); tools references/agent-connections.md (the bullet
  "Credentials are never the agent's").

## New symbols

| Symbol | Knowledge |
|---|---|
| `AgentConnectionSummaryDto::$chatChannels` | CHANGELOG.md; references/agent-connections.md; agent skills Overview and Chat |
| `AgentConnectionsOverviewMCPPackage::CHAT_CHANNELS_NONE_RELEASED` | CHANGELOG.md; references/agent-connections.md |
| `AgentConnectionsBaseMCPPackage::findReleasedChatChannelIds()`, `findChatChannelNamesById()`, `describeChatChannels()` (protected) | CHANGELOG.md (the first two); references/agent-connections.md (the first two) |
| `AgentConnectionsChatMCPPackage::resolveReleasedChannelId()`, `findAllowedChannelIds()`, `refuseChannelOutsideReleasedChannels()`, `buildChannelNameResolvedNote()`, `normalizeChannelName()` (protected) | CHANGELOG.md, references/agent-connections.md (resolve, refuse, note) |
| `AgentConnectionsOverviewMCPPackage::describeChatChannelsUsableHere()` (protected) | the docblock |

No class, tool, config key, route, console command, server message or web export is new; `web/` is unchanged (the
field is null on the admin screens). The tool result of `listConnections` carries one more nullable field per
connection; the descriptions of `listConnections`, `readChatThread` and `postChatMessage` changed (no tool surface
snapshot is kept in the repository). `AgentConnectionsChatMCPPackage::requireChannelAllowed()` stays (exact ids;
the tools now call `resolveReleasedChannelId()`). A new public member: agents 0.31.0, so ddd-agent-sandbox releases in
the same run.

## Web: the chat's context breakdown, host tabs, tooltips (`web/`, same release)

This section is the web change of 0.31.0; it supersedes "no web export is new; `web/` is unchanged" above.

Changelog entries:

- **The context breakdown in the chat's look** — widgets references/chat-window-parts.md (section "Context fill",
  the side pane example), widgets SKILL.md (the chat-window parts row), web/README.md (Chat-window parts).
- **Host tabs and tab labels in the side pane** — chat-window-parts.md (section "Side pane", "Host tabs and labels"),
  web/README.md.
- **Host tooltips and price format** — chat-window-parts.md (the intro, the model picker table, the compact trace view
  menu).

| Web symbol (`./chat`) | Knowledge |
|---|---|
| `AgentChatContextDialog`, `AgentChatContextDialogProps` | CHANGELOG.md; chat-window-parts.md; README; SKILL.md |
| `AgentChatContextPanel`, `AgentChatContextPanelProps`, `AgentChatContextView` | CHANGELOG.md; chat-window-parts.md; README |
| `agentChatContextReadsOfClient`, `agentContextCompositionResponseOfClient`, `AgentChatContextClient` | CHANGELOG.md; chat-window-parts.md |
| `AgentContextReads`, `AgentContextQueryState`, `AgentContextQueryHook` | CHANGELOG.md; chat-window-parts.md |
| `ConversationContextComposition.breakdown` (`./contract`, `./client`) | CHANGELOG.md; chat-window-parts.md |
| `AgentSidePaneHostTab`, `AgentSidePaneTabLabels`, `agentSidePaneTabIdsOf`, `agentSidePaneTabLabelOf`; props `extraTabs`, `labels`, `renderTab` | CHANGELOG.md; chat-window-parts.md; README |
| `AgentChatPartTooltipRenderer`, `formatAgentModelListPrice`; props `renderTooltip` (`AgentModelPicker`, `TraceViewModeMenu`), `formatPrice` | CHANGELOG.md; chat-window-parts.md |
| `AgentContextCompositionEntry.positionInFamily`, `AgentContextSegmentView.family` / `.positionInFamily` (`./admin`) | CHANGELOG.md |
| `formatAgentContextPluralText`, `AgentContextTranslateFn` (internal, `src/context-composition/`) | chat-window-parts.md (the plural) |

`public-api.json`: additions only (./chat: 7 values, 10 types). `i18n-keys.json`: 11 new keys, no context changed
(the shared texts moved from the admin marker `m` to `textKey` with the same contexts). `AgentContextDialog` in
`./admin` is unchanged; the shared files moved from `src/admin/context/` to `src/context-composition/` (the admin
entry exports the same names). Web runs: typecheck clean, vitest 309 files / 2741 tests, `check-package` ok.

Open points (web):

- The chat's dialog shows the sent payload only through an `api` with `useSentPayloadQuery` (the admin's api); the
  HTTP conversation client has no sent-payload read yet. A client method would be a later minor.
- The chat's segment texts are plain text (no markdown, no JSON tree), as befits texts of unknown origin.
- The dialog renders in place as a fixed layer (no portal), so the `--agents-*` roles of the chat around apply; a
  transformed ancestor clips it.

## Knowledge pass (a fresh session, not the one that built the change)

Pending: to be done by a session that did not build the change, against `git diff v0.30.1..HEAD`, before the tag.

## Runs

- `vendor/bin/phpunit`: 9778 tests OK (364 skipped), 59227 assertions.
- `ddd-knowledge-check check --dir .`: coverage since v0.30.1 2 new symbols, 2 named, 0 left out, 0 not named;
  consistency 6037 symbols and 243 links, 0 findings.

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
