---
name: ConnectionPermissionRefusal
emitter: tool
summary: Why a step through a connection was refused here (not released), with the three limits, the agent's own account that may act there, and the ways out.
description: Written by the connection gate (never by the model) when a step that creates or sends something through a connection is refused in a place others share for a permission reason. Shows "Permission · not released here" with the connection and the place, the chain of the three limits (the connection's level, the release of the place, the application's ceiling; each "enough" or "stops"), "Already works there" with a connection for the agent, and the buttons "Once through my own account" (only the connection's owner, and only for a creating or sending step that the connection's own level and the application's ceiling reach; posts the owner's own message, which is the request), "From <agent>'s account" (posts the asker's message naming that connection) and "View the permission" (the deep link into the profile). In a Slack thread the same facts are posted as a message with buttons instead.
---

# ConnectionPermissionRefusalConversationWidget

## Description
A head with the capability's mark, the kicker "Permission · not released here" and "Mail · Anna (Google) · Admin team";
the chain of the three limits as rows (icon, name, level, "Enough" or "Stops"); "Already works there: Team mailbox"
when a connection for the agent may act there; then the buttons. A click posts one message and disables both message
buttons. `OWNER_REQUEST_OFFER` blocks (a chat thread's offer) show only the owner's line and button.
The posted message follows the step: for `operation` SEND (a mail, a chat post) "Yes, send it through my own account
…" / "Send it from …"; for every other step (a calendar entry, a contact, a file, a draft) "Yes, do it through my own
account …" / "Do it with …".

## Who sees what
"Once through my own account" only when `offersOwnerRequest` and the viewer is `ownerAccountId`
(`AgentsEnvironment.viewerAccountId`); "From <agent>'s account" only for `askerAccountId`. Without `viewerAccountId`
the backend's gating holds: it sets `offersOwnerRequest` only when the person who asked owns the connection.

## Data structure
```ts
interface ConnectionPermissionRefusalPayload {
  kind?: "REFUSAL" | "OWNER_REQUEST_OFFER";
  cardToken: string;                // the chat card's key; not shown
  connectionId: number;             // required
  connectionName?: string;
  provider?: string;
  capability: string;               // required: MAIL, CALENDAR, CONTACTS, FILES
  operation?: string;               // SEND, CREATE, DRAFT, …: only SEND is worded "send it"
  placeLabel?: string;
  placeAgentSpaceId?: number;
  limits?: { kind: "CONNECTION_LEVEL" | "RELEASE" | "APPLICATION_CEILING"; level: string; isEnough: boolean }[];
  stoppingLimitKind?: string;
  ownerAccountId?: number;
  ownerLabel?: string;
  askerAccountId?: number;
  offersOwnerRequest?: boolean;
  agentConnection?: { connectionId: number; name: string; address?: string };
  releaseLevel?: string;
  permissionLink?: string;          // https or an app path
}
```
