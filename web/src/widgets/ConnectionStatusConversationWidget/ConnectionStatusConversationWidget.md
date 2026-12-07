---
name: ConnectionStatus
emitter: tool
summary: The live state of agent connections — connected, expired, paused, failing or disconnected, with the levels per capability — with reconnect and settings buttons.
description: Written by a tool (never by the model) — by the connection gate where a connection blocks a step (expired, paused, failing, disconnected), and by showConnections as the overview of the connections usable here. The one connection widget that reads its data itself, live, through the conversation client (getConversationConnections). Each connection shows its account, status and what the state means; in the overview also the level per capability, the default mark, who sees it and why a level is lower here. Its owner gets "Connect again" (the app's reconnectConnection) and "Settings" (openConnectionSettings). Once a reconnect started here is seen connected, the widget tells the agent with a stored sentence and the agent continues.
---

# ConnectionStatusConversationWidget

## Description
One tile per connection (`connection-status-widget-connection-<id>`): the account chip, the status chip, one line
what it means (or "Connected again at …"), the provider's last error (status ERROR), and in the overview the levels
per capability (`…-levels-<CAPABILITY>`), the default mark, the visibility and the lower-level note. Loading shows a
skeleton; a failed read an error line with "Try again"; a binding without the read a line that the state cannot be
read here.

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
