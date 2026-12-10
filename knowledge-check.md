# Knowledge check 1.1.3

Version: 1.1.3
Since: v1.1.2

## Changelog entries

- **A refused calendar entry is no longer offered "to send".** When the owner's own step through his personal connection was refused in a shared place, the ways out the model read asked "Shall I send it through your own account?" for every kind of step (`AgentConnectionOperationsService::buildWaysOutGuidance()`), so the agent offered to "send" a calendar entry. The wording now follows the step: only a SEND (a mail, a chat post) says "send it"; every other step reads "Shall I do it through your own account?" (`AgentConnectionOperationsService::buildOwnerRequestOfferQuestion()`, new owner-facing key `ownerRequest.offerStep`). The Slack cards and the web widget follow the same rule (`ConnectionPermissionRefusalConversationWidget::isSendStep()`, web `isSendStep()`: both count only the operation SEND). The path is also no longer offered where it cannot help: the owner's request skips only the release of the place, so a connection whose own level or the application's ceiling stays below the step (a calendar on READ) gets no "through your own account" offer (`AgentConnectionOperationsService::canOwnerRequestRunStep()`); raising its level is the way out. - **What an owner notices:** for such a step the web widget no longer shows "Once through my own account", the model no longer proposes it, and in a Slack thread without a connection "for the agent" the owner gets no ephemeral offer at all (before, the offer led to a second refusal). The widget's chain still names the connection's level as the stop. - **New text keys** (owner-facing, through `AgentConnectionsService::getOwnerFacingText()`): `ownerRequest.offerStep`; Slack `permissions.slack.ownerRequestOfferStep`, `permissions.slack.ownAccountOnceStepMessage`, `permissions.slack.useAgentConnectionStepButton`, `permissions.slack.useAgentConnectionStepMessage`, `permissions.slack.declinedAgentStepOffer`, `permissions.slack.releaseRequestOnlyOnceStep`, `permissions.slack.dismissedStep`; web (`web/src/i18n-keys.json`) "Yes, do it through my own account (connection %connectionId%), only this once." and "Do it with "%connectionName%" (connection %connectionId%).". A SEND keeps the old keys, so its translation stays. Every other step reads the new key: a host that translated `ownerRequest.offer`, the Slack keys or the web texts shows the English default there until it adds the `…Step` keys. The new keys deliberately do not fall back to the old ones, which say "send". — `ddd-module-agents-tools-specialist` › references/agent-connections.md ("Permissions management": the way out "through your own account", which operations, level and ceiling, the question by kind of step and its keys; "Slack permission cards": every `…Step…` key and the four builders) and SKILL.md (routing row: a calendar entry offered "to send", the `…Step` keys, the missing offer); the agent skill `Agent.Connections` (config/app/AI/Skills/Agent/Connections/Overview.md: ask in the words the refusal gives, no offer when the account stays below the step); the web widget's ConnectionPermissionRefusalConversationWidget.md (the posted message by `operation`; completed by this pass: when the button shows).
- **The own-account offer follows the gate's own answer.** `AgentConnectionOperationsService::canOwnerRequestRunStep()` asked the switch (`AgentConnectionsService::isOwnerRequestAllowed()`), not the gate's host hook `AgentConnectionsService::mayUseOnOwnerRequest()`, so a host that forbids or narrows the owner's request there still saw the offer, and the request was refused again. It now asks that hook, and it offers nothing in an unattended run (a schedule, an admin task), where the gate refuses the request anyway (found and fixed by this pass). — `ddd-module-agents-tools-specialist` › references/agent-connections.md ("Permissions management": the offer asks `AgentConnectionsService::mayUseOnOwnerRequest()` and offers nothing unattended).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentConnectionChatPermissionCardsService::buildOwnAccountOnceMessage()` | src/Domain/AI/Services/Connections/AgentConnectionChatPermissionCardsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionChatPermissionCardsService::buildUseAgentConnectionButtonLabel()` | src/Domain/AI/Services/Connections/AgentConnectionChatPermissionCardsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionChatPermissionCardsService::buildUseAgentConnectionMessage()` | src/Domain/AI/Services/Connections/AgentConnectionChatPermissionCardsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionOperationsService::buildOwnerRequestOfferQuestion()` | src/Domain/AI/Services/Connections/AgentConnectionOperationsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `ConnectionPermissionRefusalConversationWidget::isSendStep()` | src/Domain/AI/Entities/Conversations/Widgets/ConnectionPermissionRefusalConversationWidget.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description changed (the tools skill's
  `description` already routes "connection permissions" and "the agent in Slack"). Its body routing row for the
  permissions management now also names "a refused calendar entry offered "to send"", "the `…Step` text keys" and
  "through my own account" missing on a refusal.
- References and READMEs updated: agent-connections.md (feature commit; completed by this pass: the offer follows the
  gate's host hook and is never made unattended), the agent skill Overview.md (feature commit), the web widget's md
  (feature commit; completed: the button shows only for a step the request can run). CHANGELOG completed: every new
  key named (one PHP owner-facing, seven Slack, two web), what an owner notices when the offer is gone, why the new
  keys do not fall back to the old ones.
- Checked in the code:
  - (a) Translations: `AgentConnectionsService::getOwnerFacingText()` is the only owner-facing text hook (default:
    the English text). A SEND reads the old keys unchanged in the model hint, the Slack cards and the web widget, so
    a host's translation keeps working there. Every other step reads a `…Step` key and shows the English default until
    a host adds it; falling back to the old key's translation would bring "send" back for a calendar entry, the bug
    this release removes, so no fallback (named in the CHANGELOG). The model hint quotes the question in the host's
    words, the model words its own line. No consuming application overrides the hook or translates these web
    texts today.
  - (b) `canOwnerRequestRunStep()` against the gate: under the owner's request the gate's level is
    `min(the connection's level, findHighestAllowedLevel(), AgentConnectionAccess::getCeiling() = SEND_BY_RULE)`
    (`AgentConnectionsService::getEffectiveLevel()`), so "own level and application ceiling reach the step" is exact:
    no path that works is hidden (a place limit, the personal cap in a space and "only for me" are all lifted by the
    request). Defects found and fixed (separate `fix:` commit, tests): the method asked the switch
    (`isOwnerRequestAllowed()`) where the gate asks the host hook `mayUseOnOwnerRequest()` (a host that forbids or
    narrows it got an offer the gate refused), and it offered the path in an unattended run, which
    `runOwnerRequestedStep()` always refuses. Left situational, refused by the gate with its own reason: the owner on
    the phone line or without a direct-message card (`findReasonWithoutOwnerClickCard()`), a read-only drive place
    (`requirePlaceAllowsWrites()`).
  - (c) `ConnectionPermissionRefusalConversationWidget::isSendStep()` (`operation === AgentConnectionAction::OPERATION_SEND`,
    'SEND') and web `isSendStep()` (`operation === "SEND"`, the payload's trimmed `operation`) agree; the widget row
    carried `operation` already in 1.1.2, a row without it is worded neutrally on both sides; the model hint uses the
    same test. CHAT steps never get a refusal widget (`showPermissionRefusal()`).
  - (d) Removing the offer for a connection below the step is a change an owner notices (the web button, the model's
    question and, in a Slack thread without a connection "for the agent", the whole ephemeral offer disappear); it
    only removes a path that ended in a second refusal. Named in the CHANGELOG.
- Stale knowledge removed: none; no symbol renamed or removed. `buildOwnerRequestOfferText()` takes an optional
  widget (no argument keeps "send it"), so callers of 1.1.2 still compile.
- `ddd-standards`: no token, secret, setting or foreign input in the diff.
- Public repository: the diff names no application, person or local path.
- Trigger questions (a fresh session picks the right skill):
  - "The agent asked me 'Shall I send it through your own account?' for a calendar entry in our team space. Where is
    that worded, and which keys do I translate?" → `ddd-module-agents-tools-specialist` (agent-connections.md,
    "Permissions management" and "Slack permission cards").
  - "Why does the refusal no longer show 'Once through my own account' for my calendar on READ?" →
    `ddd-module-agents-tools-specialist` (agent-connections.md: the request skips only the release; raise the level).
  - "We forbid the owner's request in our subclass of `mayUseOnOwnerRequest()`, but the agent still offers it." →
    `ddd-module-agents-tools-specialist` (agent-connections.md: the offer asks that hook since 1.1.3).
