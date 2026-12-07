---
name: ConnectionStatus
emitter: tool
summary: The live state of agent connections — connected, expired, paused, failing or disconnected, with the levels per capability — with reconnect and settings buttons.
description: Written by a tool (never by the model) — by the connection gate where a connection blocks a step (expired, paused, failing, disconnected), and by showConnections as the overview of the connections usable here. The one connection widget that reads its data itself, live, through the conversation client (getConversationConnections). A blocked connection is its own head (the provider mark, the name over the address, the status chip on the right), one line why and what the agent cannot do until the state changes, and the buttons its status allows its owner: Reconnect (the app's reconnectConnection) and Settings (openConnectionSettings) — Paused and Error only Settings, a revoked grant and a disconnected connection only Reconnect. Once a reconnect started here is seen connected, the widget shows "Reconnected at HH:MM", tells the agent with a stored sentence and the agent continues. The overview ("Your connections" with one Settings) lists per connection the name, the Default chip, the status chip, the address and who sees it, one line per capability with its level, and a footnote for a connection that is read-only (or lower) in this conversation.
---

# ConnectionStatusConversationWidget

## Description
**A blocked step** (`reason` set): per connection (`connection-status-widget-connection-<id>`) the head — the provider
mark, the name (`…-name`) over the address (`…-address`), the status chip (`…-status`: Expired, Access revoked,
Paused, Connection error, Disconnected, Connected) on the right; no panel and no title above it. Under it one line
(`…-state`): why, and what the agent cannot do until the state changes; the agent is named by the host's
`agentDisplayName`. Status ERROR adds the provider's last error (`…-last-error`). The buttons follow the status: the
primary Reconnect (`…-reconnect`) then Settings (`…-settings`); PAUSED and ERROR only Settings; GRANT_REVOKED and
REVOKED only Reconnect; once a reconnect started here is seen connected, no button and only "Reconnected at HH:MM.
<agent> continues." (`…-reconnected`, the owner's clock time).

**The overview** (no `reason`): the head "Your connections" (`connection-status-widget-title`) with one Settings on the
right (`connection-status-widget-settings`, the settings of the first connection the viewer manages). Then per
connection: the name, the Default chip (`…-default`) and the status chip, the line "address · only for you / for the
whole space" (`…-visibility`), one line per capability with its level (`…-levels-<CAPABILITY>`, "Mail: Drafts"). Last,
a footnote per connection whose `lowerLevelNote` says a level is lower here (`connection-status-widget-footnote-<id>`):
"… is read-only in this conversation" when no capability is above READ here, else "… has lower levels in this
conversation than in its settings". The rows carry no buttons.

Loading shows a skeleton; a failed read an error line with "Try again"; a binding without the read a line that the
state cannot be read here.

## Data structure
```ts
interface ConnectionStatusPayload {
  connectionIds: number[];   // the connections, in order (at least one, at most 20)
  reason?: "EXPIRED" | "GRANT_REVOKED" | "PAUSED" | "ERROR" | "REVOKED"; // why a step was blocked; absent = the overview
  capability?: string;       // the capability of the blocked step
}
```

## The reconnect (a stored contract)
After a reconnect the widget started, once the read says CONNECTED, it posts
`User reconnected the connection <id> on the ConnectionStatus widget.` (blocked-step form only) — pinned by
`connection-status-widget-contract.json`, read by `ConnectionStatusConversationWidget::readReconnectedConnectionId()`.

## App duty
Mount `AgentConversationConnectionsTrait` (the read). Set `reconnectConnection` (resolve true once the provider's
flow completed; return nothing when it leaves the page — the widget reads again on focus) and
`openConnectionSettings`. Without them the widget shows the state without those buttons.
