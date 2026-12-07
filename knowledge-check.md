# Knowledge check 0.26.5

Version: 0.26.5
Since: v0.26.4

Patch from two findings of a host's evaluation of the connection flows. (1) The evaluation's owner click
(`[[ownerStep:run]]` / `[[ownerStep:discard]]`) and the judged run's transcript knew only `OwnerStepConfirmation`; the
proposal widgets (`MailDraftPreview`, `ContactChangeProposal`, `CalendarEventProposal`) carry the stored step and its
hash too and are now read through one interface. (2) `updateContact` without an `etag` stored no step; the tool now
binds the change to the read it makes anyway. New: `OwnerStepBoundConversationWidget` (`findOwnerStepConfirmationId()`,
`findOwnerStepContentHash()`, implemented by `OwnerStepConfirmationConversationWidget`,
`StepProposalConversationWidget`, narrowed by `MailDraftPreviewConversationWidget`), `AgentEvalShownOwnerStep::fromWidgetBlock()`
and `$widgetType`, `AgentConnectionsContactsMCPPackage::CONTACT_ETAG_MISSING`, `CONTACT_CHANGED_SINCE_READ` and the
protected `resolveEtagOfContactUpdate()`. Changed: `AgentConnectionContactUpdateRequestDto::$etag` is `?string`, not
required. No route, config key, table or column.

## Changelog entries

- **Fixed: the evaluation's owner click reaches every widget bound to a stored step, the proposals included.** —
  `ddd-module-agents-observability-specialist` references/evaluation-fixtures.md (`followUpPrompts`: which widgets a
  click takes, which are no clickable step), references/building-evaluation-in-the-host.md (the owner's click row; the
  transcript override point); `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md (the
  proposal base row: the interface)
- **Changed: `updateContact` without an etag binds the change to the read it makes.** —
  `ddd-module-agents-tools-specialist` references/agent-connections.md (contacts: the etag binding, the two refusals);
  the agent skill `Agent.Connections.Contacts` (config/app/AI/Skills/Agent/Connections/Contacts.md: "Read before write")

## New symbols

- `OwnerStepBoundConversationWidget`, `findOwnerStepConfirmationId()`, `findOwnerStepContentHash()` —
  references/widget-classes-and-wire-names.md, references/evaluation-fixtures.md,
  references/building-evaluation-in-the-host.md
- `AgentEvalShownOwnerStep::fromWidgetBlock()`, `AgentEvalShownOwnerStep::$widgetType` —
  references/building-evaluation-in-the-host.md
- `AgentConnectionsContactsMCPPackage::CONTACT_ETAG_MISSING`, `CONTACT_CHANGED_SINCE_READ`,
  `resolveEtagOfContactUpdate()` (protected) — references/agent-connections.md

## Knowledge pass (a fresh session, not the one that built the change)

Pending.
