---
name: OwnerStepConfirmation
emitter: tool
summary: One stored step that waits for the owner's click — what it does, what follows, its state — with "Run" and "Discard".
description: Written by the consent step of a tool (never by the model) when `AI.ownerConsent.stepConfirmation.byButtonInChat` is on. The block names the stored step and the hash it was written for; the widget reads the step through the conversation client (`getStepConfirmation`) and shows its two lines (translated from their text keys), its state as a chip with a word, and once it ran the start of its result. "Run" runs exactly the step shown, with the hash of what was read; "Discard" says no. No chat message is sent: the server signals the conversation and the agent continues. A step that changed since is shown again with a notice and confirmed anew. Without the client functions the widget is one line that the step cannot be confirmed here.
---

# OwnerStepConfirmationConversationWidget

## Description
A compact surface: the step's target line (what it does) and its consequence line (what follows) beside a state chip,
the start of the result once it ran, and two buttons while it waits.

The lines come as text keys (`targetText`, `consequenceText`: an English template and its values); the widget
translates the template through the app's texts (`AgentsEnvironment.texts.translate(template, replacements)`) and shows
the English line the tool wrote (`targetLine`, `consequenceLine`) for a free line. The values and the result excerpt
are data, shown as written.

| State | Chip | Shown |
|---|---|---|
| `OPEN` | "Waiting for you" | "Run" and "Discard" while the message is interactive |
| `RUNNING` | "Running" | read again every 3 s until it ran |
| `EXECUTED` | "Done" | the start of the result |
| `FAILED` | "Failed" | the start of the failure |
| `DISCARDED` | "Discarded" | — |
| `EXPIRED` (or `OPEN` past `expiresAt`) | "Expired" | — |
| `SUPERSEDED` | "Replaced" | "A newer request replaced this step." |

"Run" sends the `contentHash` of the step as READ from the server (`executeStepConfirmation`); the block's own hash is
only compared. A stored hash that differs from the block's, or a run the server refuses with HTTP 400 (the step
changed), shows "This step changed meanwhile. Check it again before you run it." over the step as it stands now. A run
refused with 403 (no longer open) and every other failure reads the step again, so the chip tells why; a failed action
adds a line ("The step could not be run." / "The step could not be discarded."). A second click while an action runs
does nothing; after each action the step is read again. Not in an e-mail capture: there the buttons are left out.

The widget reports `failed` (`INVALID_PROP`) and shows "This step cannot be confirmed here." when the block names no
step or hash, the chat names no conversation (`conversationId` of the widget callbacks), or the conversation client
has no `getStepConfirmation`. With `getStepConfirmation` but without `executeStepConfirmation` and
`discardStepConfirmation` it shows the step and, while it waits, the same line instead of the buttons.

## Data structure
```ts
interface OwnerStepConfirmationPayload {
  stepConfirmationId: number; // the stored step (`AgentStepConfirmation`), above 0
  contentHash: string;        // the hash of the stored call the tool wrote the block for
}
```

## App duty
Mount `AgentConversationStepConfirmationsTrait` in the controller of the chat (beside the reads and writes) when the
setting is on. `createAgentsHttpConversationClient` binds the three port functions to its routes
(`GET /{id}/stepConfirmations/{stepId}`, `POST …/execute` with `{ contentHash }`, `POST …/discard`); a binding of its
own implements `getStepConfirmation`, `executeStepConfirmation` and `discardStepConfirmation`
(`mapWireStepConfirmation` maps the answer). The server refuses a click of anyone but the conversation's owner.
