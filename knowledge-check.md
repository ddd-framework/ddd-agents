# Knowledge check 3.27.0

Version: 3.27.0
Since: v3.26.2

## Changelog entries

- **A message an admin types in the admin console has the effect of one the customer types.** The admin console drive (`AIConversationAgentService::driveAdminConversation()`) no longer marks its owner row as written by the platform (`AgentWorkingState::$platformWrittenOwnerMessageIndexes`), so such a message now: names SEND_BY_RULE recipients (`AgentConnectionOperationsService::findAddressesNamedByOwner()`), counts as the owner's order or consent of a step (`OwnerConsentsService`, no `OWNER_ORDER_SKIP_WRITTEN_BY_PLATFORM`), is part of the consent dialogue (`OwnerConsentsService::buildOwnerConsentDialogue()`) and confirms a waiting step by a typed yes (`AgentStepConfirmationsService`, no `TYPED_AGREEMENT_SKIP_WRITTEN_BY_PLATFORM`). The row keeps the admin-console device and the admin stamp as the record of who typed; nothing in the package restricts on the stamp. Rows the platform itself writes (marked by an application, e.g. a voice relay or a system message) stay excluded. Override point `AIConversationAgentService::marksAdminConsoleRowsAsWrittenByPlatform()` (true = the old behaviour). Rows written before this version keep their mark. — skill `ddd-module-agents-observability-specialist` › references/control-panel-and-admin-drive.md (owner device row); `ddd-module-agents-decisions-and-guards-specialist` › references/owner-consent.md (order message, consent dialogue, typed agreement); `ddd-module-agents-tools-specialist` › references/agent-connections.md (SEND_BY_RULE)

## New symbols

None: no public symbol is new since v3.26.2.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill; no description change needed (a behaviour change of the admin console drive, found through the existing triggers of the observability and decisions-and-guards skills).
- References and READMEs updated: control-panel-and-admin-drive.md (by the change: console rows are not platform-written since 3.27.0, hook `marksAdminConsoleRowsAsWrittenByPlatform()`); owner-consent.md (knowledge pass: the platform-written exclusion of the order message and the typed agreement names what it covers and that an admin-console message counts; the consent dialogue takes it); agent-connections.md (knowledge pass: SEND_BY_RULE lists the admin console among the admin rows that count like the owner's). No README change.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): no symbol renamed or removed; the only stale statement (an admin typing in the console is platform-written) stood in the `AgentWorkingState::$platformWrittenOwnerMessageIndexes` doc block and the drive comment, both fixed by the change. config/app/AI/ownerConsent.php and the remaining "row the platform wrote" mentions stay true. No other package links here for this behaviour.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "Why does a message I type in the admin console now run a gated step without a card?" → `ddd-module-agents-decisions-and-guards-specialist` (owner-consent.md) / `ddd-module-agents-observability-specialist` (control-panel-and-admin-drive.md); "How do I keep admin-console messages out of the owner's orders?" → control-panel-and-admin-drive.md, override `AIConversationAgentService::marksAdminConsoleRowsAsWrittenByPlatform()`.
