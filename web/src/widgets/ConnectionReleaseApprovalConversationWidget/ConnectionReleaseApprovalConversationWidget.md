---
name: ConnectionReleaseApproval
emitter: tool
summary: The proposal to release one capability of the owner's connection to a place, with before and after, who approves, what comes with it and how to take it back.
description: Written by proposeConnectionPermission for the connection's owner only (never by the model) when a release of the place stops a step. Shows "Change the release" with the capability, the connection and the place, before and after, the facts (who approves a step there, what comes with the level, how to take it back) and the consent line, then "Release" and "No". A click posts the stored sentence as the owner's widget click (injectSignal); the platform applies exactly that release through the permission settings before the next turn, and the agent repeats the refused step. The sentences are pinned by connection-release-approval-widget-contract.json.
---

# ConnectionReleaseApprovalConversationWidget

## Description
Head (capability mark, kicker "Change the release", "Mail · Anna (Google) → Admin team"), a before → after band, the
facts as a two-column list (one column on a phone), the consent line and the buttons "No" / "Release". After a click
the buttons give way to a "Released" or "Declined" chip. In a read-only transcript or a mail render no buttons.

## Reaction sentences (stored contract)
- `User approved the release of <CAPABILITY> at <LEVEL> for the space <id> of connection <id> on the ConnectionReleaseApproval widget.`
- `User declined the release of connection <id> on the ConnectionReleaseApproval widget.`

## Data structure
```ts
interface ConnectionReleaseApprovalPayload {
  connectionId: number;        // required
  connectionName?: string;
  connectionAddress?: string;
  provider?: string;
  capability: string;          // required
  placeAgentSpaceId: number;   // required
  placeLabel?: string;
  audienceLabel?: string;
  levelBefore?: string;        // OFF, a level or FOLLOWS_CONNECTION
  levelAfter: string;          // required
  approverRule?: "OWNER" | "ASKER";
  approverLabel?: string;
}
```
