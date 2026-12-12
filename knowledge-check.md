# Knowledge check 2.8.2

Version: 2.8.2
Since: v2.8.1

## Changelog entries

- docs(runtime): several different pictures go through ONE `delegate` call (one tool-run item per picture); image tools ~30 s, run alone; `listImageModels` names the price per quality (medium unless print); `Agentic.md` lever 1 only for tools safe to run together, slow independent calls of one tool via `delegate` tool runs, rule 5 / lever 3 allow the tool-run mode. — runtime skill `config/app/AI/Skills/Agent/ImageGeneration.md`, `config/app/AI/Prompts/AI/Agent/Agentic.md`, `ddd-module-agents-tools-specialist` › references/image-generation.md; guarded by `AgentImageGenerationGuidanceTest`. Pass by the orchestrator session (did not build it): texts read against the tool summaries and the delegate tool description; consistent.
- fix: `GET …/listAllConversations` and `GET …/listConversationsOfSubject` expand their list (`AIConversations::expand()`), so a relation that no database join serves is loaded too: `expand=agentSpace(expand=agentSpaceChoice)` returns each row's space WITH its `agentSpaceChoice` (key, kind, label, icon, group); before, the space came from the join and its choice was never loaded. The space is the conversation's parent relation: the expand needs `Base.QueryOptions.expandOnParentElements` `true` in the host (else the framework answers 400 for `agentSpace`). No host change beyond the update. — `ddd-module-agents-specialist` › references/agent-space-anchors.md (each row's space: `expand=agentSpace(expand=agentSpaceChoice)` loaded when the route expands its list, also on `…/listConversationsOfSubject`; the parent expand needs `Base.QueryOptions.expandOnParentElements`, else 400), AGENTS.md (rule "A route that takes an `expand` expands what it read").
- fix: the other lists that take an `expand` expand what they read too: `GET …/agentMandates/list` (`AdminAgentMandatesTrait::listAgentMandates()`; e.g. `expand=sourceConversation`, loaded by a method of the mandate, under the caller's read rights), `GET …/calls` (`AdminAgentVoiceCallsTrait::listAgentVoiceCalls()`) and the tool `getVoiceCalls` (e.g. `expand=aiConversation(expand=agentSpace(expand=agentSpaceChoice))`). Before, a relation that no database join serves was missing from the answer without an error. No host change beyond the update. — `ddd-module-agents-specialist` › references/admin-views.md (mandates list: `expand=sourceConversation`, under the caller's rights); `ddd-module-agents-voice-specialist` › references/routes-ring-tools-and-admin.md ("Expand": the call list and `getVoiceCalls`, nested `aiConversation(expand=agentSpace(expand=agentSpaceChoice))`, parent expand setting).
- test: `RoutesThatTakeAnExpandExpandTheirReadsTest` fails for a route or tool of the package whose request takes an `expand` (`#[DtoQueryOptions]` without an `expose` that leaves it out) and that never calls `expand()` on what it read; exempt are tools that hide `expand` (`#[MCPHiddenQueryOptions(DtoQueryOptions::EXPAND)]`) and the listed routes whose answer carries no entity of the options. — AGENTS.md (rule "A route that takes an `expand` expands what it read", names `tests/Presentation/RoutesThatTakeAnExpandExpandTheirReadsTest.php` and its exemption list); the test's class docblock.

## New symbols

None: no public symbol is new since v2.8.1.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, descriptions unchanged.
  `ddd-module-agents-specialist` ("agent spaces (shared admin, personal, move, history filter)", "mandates") routes the
  space and mandate questions to its routing rows (anchored spaces → agent-space-anchors.md; approvals and mandates
  routes → admin-views.md); `ddd-module-agents-voice-specialist` ("the admin call list", "getVoiceCalls") routes the
  call questions. The general rule (a route that accepts `expand` calls `expand()`, lists included) is Core's
  `ddd-endpoint-specialist` checklist; the package states it for its own routes in AGENTS.md.
- References and READMEs updated: with the change — agent-space-anchors.md, admin-views.md,
  routes-ring-tools-and-admin.md, AGENTS.md. Checked in the code: `$responseDto->aiConversations->expand()` in
  `AgentConversationReadsTrait` (listAllConversations) and `AgentConversationSubjectsTrait` (listConversationsOfSubject),
  `$agentMandates->expand()` inside the options snapshot of `AdminAgentMandatesTrait::listAgentMandates()`,
  `->expand()` inside the snapshot of `AdminAgentVoiceCallsTrait` and `AgentVoiceMCPPackage` (getVoiceCalls); the
  guard test reads the source of public methods (and one `$this->` level) and keeps its three exemptions alive
  (each must still take query options). purposes-seeded-plan-done-criteria.md (listConversationsOfSubject takes the
  query options of the conversations list) stays true and now holds for `expand` as well.
- `ddd-standards`: no token, link, secret, env variable or setting introduced; `Base.QueryOptions.expandOnParentElements`
  is Core's existing setting, read through `Config::getSetting()`.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): nothing renamed or
  removed, no new public symbol. Contradiction fixed with the change: agent-space-anchors.md promised the choice on
  `expand=agentSpace(expand=agentSpaceChoice)`, which the list did not deliver. Side note for Core (not this package):
  `ddd-query-options-specialist` does not name `Base.QueryOptions.expandOnParentElements`; only the 4.0 migration
  reference does.
- Trigger questions (1–2 per feature, a fresh session picks the right skill): "`expand=agentSpace(expand=agentSpaceChoice)`
  returns no choice" → `ddd-module-agents-specialist` (description "agent spaces"; routing row of the anchored spaces) ›
  references/agent-space-anchors.md (loaded when the route expands its list; update to 2.8.2). "expand on a list route
  is ignored" (mandates list / call list / getVoiceCalls) → `ddd-module-agents-specialist` › references/admin-views.md
  for mandates, `ddd-module-agents-voice-specialist` (description "the admin call list", "getVoiceCalls") ›
  references/routes-ring-tools-and-admin.md "Expand"; for a route of the package itself AGENTS.md and
  `RoutesThatTakeAnExpandExpandTheirReadsTest`. "400 on expand of a parent relation (`agentSpace`)" →
  `ddd-module-agents-specialist` › references/agent-space-anchors.md and the voice reference: set
  `Base.QueryOptions.expandOnParentElements` `true` in the host.
