# Knowledge check 3.26.1

Version: 3.26.1
Since: v3.26.0

## Changelog entries

- **SEND_BY_RULE covers an admin account's own address in its own conversation again.** 3.26.0 skipped every owner row that carries the admin stamp, but an admin account typing in its OWN conversation is stamped as well (`AgentAdminOperatedOwnerInputService` stamps the signed-in admin), so its typed address asked for a click with `SEND_BY_RULE_NOT_COVERED_RECIPIENT_NOT_TYPED_BY_OWNER`. A stamped row is now skipped only when the stamped admin is not the conversation's account (`AgentConnectionOperationsService::isOwnerRowTypedByAnotherAdmin()`); an impersonating admin's row still names no recipient. The stamp itself is unchanged. — `ddd-module-agents-tools-specialist` › `references/agent-connections.md` (SEND_BY_RULE: rows that are no order of the owner; an admin account's own row in its own conversation stays the owner's, `isOwnerRowTypedByAnotherAdmin()`)

## New symbols

None: no public symbol is new since v3.26.0.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: none new; `ddd-module-agents-tools-specialist` keeps its triggers (connections, SEND_BY_RULE), the fix changes no capability, only who counts as the owner of a stamped row.
- References and READMEs updated: `ddd-module-agents-tools-specialist` › `references/agent-connections.md` (the list of rows that name no recipient now says "a verified admin who is not the conversation's account" and names `AgentConnectionOperationsService::isOwnerRowTypedByAnotherAdmin()`). `references/call-context-and-agent-space-defaults.md` already says an admin in their own conversation is stamped too (`isCausedByAdmin()` true there) and needs no change; `config/app/AI/Skills/Agent/Connections/Overview.md` names no admin rule.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): none renamed or removed; the 3.26.0 wording "one a verified admin typed while operating the session" was the only contradiction and is replaced. The new method is protected (no public symbol). No other reader treats the stamp as "not the owner": `AgentConnectionOperation::isOwnerRequestCandidate()` reads only the injection check and the other-account mark, `AgentToolCallProvenance::isCausedByAdmin()` is a host hook.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "An admin typed a recipient address in their own agent conversation and the send under SEND_BY_RULE still asks for a click — why?" → `ddd-module-agents-tools-specialist` › agent-connections. "Does an address an impersonating admin typed count as the owner's for SEND_BY_RULE?" → same reference (no: the stamped admin is not the conversation's account).
