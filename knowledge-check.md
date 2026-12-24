# Knowledge check 3.26.2

Version: 3.26.2
Since: v3.26.1

## Changelog entries

- **SEND_BY_RULE treats a row an admin typed like the owner's own.** 3.26.0 skipped owner rows with the admin stamp (3.26.1 only those of an admin who is not the conversation's account), so an address an admin typed while impersonating the customer or operating the customer's session asked for a click. Such a row now names its recipient like any row the owner typed; the admin stamp (`AgentWorkingState::findAdminAccountIdOfOwnerMessage()`) stays as the record of who typed. `isOwnerRowTypedByAnotherAdmin()` (protected, 3.26.1) is removed. Unchanged: a row the platform wrote, one the injection check blocked and one another (non-admin) account typed name no recipient. — `ddd-module-agents-tools-specialist` › references/agent-connections.md ("What SEND_BY_RULE covers without asking")

## New symbols

None: no public symbol is new since v3.26.1.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no SKILL.md changed; `ddd-module-agents-tools-specialist` already routes "AgentConnections" and "provenance (isCausedByAdmin)", which covers the question.
- References and READMEs updated: `ddd-module-agents-tools-specialist` › references/agent-connections.md, SEND_BY_RULE paragraph: the admin-typed row counts like the owner's own, the stamp only records who typed, a stamped row never carries the other-account mark (`AIConversationAgentService::isOwnerRowWrittenByOtherAccount()` returns false for it); history 3.26.0 / 3.26.1 named. No README names the rule.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the removed protected method `AgentConnectionOperationsService::isOwnerRowTypedByAnotherAdmin()` is named only in the CHANGELOG (3.26.1 entry and the removal note); no skill, reference, code or test references it. call-context-and-agent-space-defaults.md ("Was the call caused by an admin?"), control-panel-and-admin-drive.md and owner-consent.md describe the stamp and provenance only and say nothing about recipients: still correct. No other package links to the method.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "An admin impersonating a customer typed a mail address and the agent still asks for a click before sending — is that intended?" → `ddd-module-agents-tools-specialist` (AgentConnections, SEND_BY_RULE). "Does a row an admin typed in the customer's session count as the owner's order for outside recipients?" → same skill, agent-connections.md.
