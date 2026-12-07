---
name: ConnectionPicker
emitter: tool
summary: The connections a step could run through, each with its address and level; the owner picks one and may keep it as the default.
description: Written by a connection tool (never by the model) when several connections of one capability fit a step and none is the default. Shows "Which account should I use?", the step in the owner's words, the level the step needs and one row per connection (provider mark, name, address, level, default mark). Connections that cannot do the step (level too low, expired, paused) are greyed with the reason and cannot be picked. "From now on always use this account" makes the picked connection the default of its capabilities. The pick is posted as the owner's widget click with a stored sentence; the agent repeats the call through that connection.
---

# ConnectionPickerConversationWidget

## Description
The owner's answer to "which account?": a list of full-width option tiles (`connection-picker-widget-option-<id>`), a
checkbox to keep the pick as the default (`connection-picker-widget-remember`) and, once sent, the picked account
(`connection-picker-widget-picked`). Names and addresses are data and are never translated; the level names and the
interface lines are text keys.

## Data structure
```ts
interface ConnectionPickerPayload {
  capability: string;               // MAIL, CALENDAR, CONTACTS, FILES or CHAT (required)
  neededLevel?: string;             // the level the step needs (the tool's declared operation)
  requestSummary?: { template: string; replacements: Record<string, string> }; // the step as a text key
  options: Array<{                  // at least one, at most 12
    connectionId: number;           // > 0
    name: string;
    provider: string;               // GOOGLE, MICROSOFT, IMAP, …
    externalAddress?: string;
    status: string;                 // CONNECTED, EXPIRED, GRANT_REVOKED, PAUSED, ERROR
    level: string;                  // the level the connection allows here
    isDefault: boolean;
    isUsableForStep: boolean;       // false = greyed, not pickable
  }>;
}
```

## The pick (a stored contract)
`User picked the connection <id> on the ConnectionPicker widget.` and, with the checkbox,
`User picked the connection <id> on the ConnectionPicker widget and made it the default for <CAPABILITY>.` —
pinned by `connection-picker-widget-contract.json`, read by `ConnectionPickerConversationWidget::readAnswer()`. The
platform makes the connection the default at the start of the next turn (only its owner may).

## App duty
None: the widget posts through the chat's `injectSignal`.
