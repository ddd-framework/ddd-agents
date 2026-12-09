---
name: ConnectionStepOutcome
emitter: tool
summary: One line that a step ran through the owner's own account on his request - through whose account, to whom, how many attachments.
description: Written by the connection gate after a step on the connection owner's explicit request ran (never by the model). One read-only line - "Sent through Anna's Google account to a.huber@example.com · 1 attachment". The owner reads "your account" (AgentsEnvironment.viewerAccountId), everybody else the owner's name. In a conversation others read it is all they see of the step - nothing of the mail itself.
---

# ConnectionStepOutcomeConversationWidget

## Description
A compact surface with a check and one line. SEND reads "Sent through …", DRAFT "Saved as a draft in …", CREATE
"Created through …"; the provider names the account ("Google account", "Microsoft account", else "account"); the
recipients follow after an arrow, the attachment count after a dot.

## Data structure
```ts
interface ConnectionStepOutcomePayload {
  connectionId: number;    // required
  connectionName?: string;
  provider?: string;
  capability?: string;
  operation: string;       // required: SEND, DRAFT, CREATE
  ownerAccountId?: number;
  ownerLabel?: string;
  targets?: string[];      // at most ten
  attachmentCount?: number;
}
```
