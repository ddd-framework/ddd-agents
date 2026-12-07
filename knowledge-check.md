# Knowledge check 0.26.4

Version: 0.26.4
Since: v0.26.3

Patch: the eval block of connection writes moves from the tool name to the outward call. A host's evaluation of the
connection write flows (mail, contacts, calendar, overview, files) failed in every write case: the name block refused
the tool before its owner-confirmation step. Connection tools now run their flow in an eval run; a write through a
real provider is refused right before the adapter is called unless the case allows the tool; a FAKE connection
writes. New: `AgentConnectionOperationsService::requireEvalExternalWriteAllowed()`, `EVAL_EXTERNAL_WRITE_REFUSED`
(with the protected `isFakeConnection()`, `findEvalRunSettingsOfOperation()`, `findConversationIgnoringRights()`,
`getOwnerConsentsService()`), `AgentConnectionOperation::$originConversationId`,
`RunSettings::$evalAllowedExternalWriteToolNames` and `allowsEvalExternalWriteOfTool()`,
`AgentEvalRunOptions::$allowedExternalWriteToolNames`. Changed signatures (optional arguments, compatible):
`RunSettings::setEvalToolBlock()`, `AgentEvalArms::buildEvalRunSettings()`, `AgentEvalCase::resolveBlockedToolNames()`.
No route, config key, table or column (the run settings are stored as JSON).

## Changelog entries

- **Changed: connection write flows are testable in evaluations; real accounts are blocked at the outward call.** —
  `ddd-module-agents-observability-specialist` references/eval-safety.md ("The eval tool block": the runner leaves
  connection tools to the outward call; new section "Writes to connected accounts": every path and where it is
  refused, the FAKE exemption, the unchanged early refusals); references/evaluation-fixtures.md (`allowExternalWrites`);
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("Rules the code keeps": eval runs write real
  accounts only when allowed)

## New symbols

- `AgentConnectionOperationsService::requireEvalExternalWriteAllowed()`, `EVAL_EXTERNAL_WRITE_REFUSED` —
  references/eval-safety.md, references/agent-connections.md
- `AgentConnectionOperation::$originConversationId` — references/eval-safety.md
- `AgentConnectionStepArguments::$evalRunAllowsExternalWrite`, `AgentConnectionOperationsService::EVAL_CHECK_CONVERSATION_UNREADABLE`
  (with the protected `throwUnlessEvalExternalWriteAllowed()`, `markStepArgumentsWithEvalRun()`,
  `findReadableConversationOfOperation()`) — references/eval-safety.md
- `RunSettings::$evalAllowedExternalWriteToolNames`, `allowsEvalExternalWriteOfTool()` — references/eval-safety.md
- `AgentEvalRunOptions::$allowedExternalWriteToolNames` — references/eval-safety.md
- Test support `EvalWriteGateAgentConnectionOperationsService`, `OwnerClickAgentConnectionOwnerConsentsService`,
  `ProviderMapAgentConnectionAdaptersService`, `RecordingRealProviderAgentConnectionAdapter`,
  `RecordingAgentConnectionApprovalRequestsService` (tests only)

## Knowledge pass (a fresh session, not the one that built the change)

- Version 0.26.4, since v0.26.3 (commits `40dce53c`, `72b5bfac`; the docs fixes of this pass on top). Read:
  `git diff v0.26.3..HEAD`, with focus on `requireEvalExternalWriteAllowed()` and `findEvalRunSettingsOfOperation()`,
  every caller of an adapter write method, the approval request path and the FAKE exemption; then the changelog and
  the touched references as the host developer reads them.
- Checks run: `vendor/bin/phpunit` green (9647 tests, 58714 assertions, 346 skipped; 8 deprecations, 46 notices,
  no failure); `ddd-knowledge-check release --since v0.26.3` reports only the version of `composer.json` (0.26.3
  until the release); 0 new symbols counted by the coverage (the new members sit on existing classes), consistency
  5815 symbols and 241 links, 0 findings.
- Verified against the code:
  - Adapter writes: `sendMail`, `createMailDraft`, `create/update/cancelCalendarEvent`, `create/update/deleteContact`,
    `changeContactGroupMembers`, `moveContactPhoto`, `postChatMessage`, `createTextFile` and every drive and document
    write (`createDriveFolder`, `uploadNewDriveFile`, `replaceDriveFileContent`, `uploadNewRevision`,
    `createNativeDocument`, `copyDriveItem`, `moveDriveItem`, `renameDriveItem`, `trashDriveItem`, `editGoogleDoc`,
    `editSlides`, `updateSheetRange`, `appendSheetRows`, `createComment`, `replyToComment`, `resolveComment`). Every
    one a tool reaches runs inside `AgentConnectionOperationsService::executeStep()` (the drive steps through
    `AgentConnectionDriveStepsService::executeStep()`, the merge through `AgentConnectionContactMergesService::executeMerge()`),
    behind the new check; the draft behind the check in `runRead()`. `executeStep()` is reached only through
    `callProvider()` from `runOutwardStep()` (owner's yes, rule, covered order, approved request) and `runPersonStep()`.
    The connected-drive writes of the cloud drive package go through `runOutwardStep()` (agent) and `runPersonStep()`
    (person). `AgentConnectionDriveItemWrittenListener` runs after the provider write and writes no provider.
  - Direct adapter writes outside the gate, none reachable from a tool call: the approval post
    (`AgentConnectionApprovalRequestsService::postToApprovalChannels()`, skipped by the eval outbound guard in a tool
    call of an eval run), thread replies and inbound lines (eval outbound guard; inbound comes from a real chat),
    `shareDriveItem` / `unshareDriveItem` (admin drive releases), `revokeGrant` (disconnect). `keepRevisionForever`
    has no caller. No connection tool runs as a background job.
  - Eval marker at the outward call: the persisted `runSettings` of the root (else the conversation's own), read by
    the call's conversation or by `$originConversationId` for an approved request, so a resumed run, a worker, a
    delegation child and a fork-join child keep it; inside a tool call of an eval run `EvalRunOutboundScope` refuses
    even when the conversation cannot be read. Eval schedule runs carry `evalRun` without the list, so every real
    write is refused there (stricter than the name block, which no persisted schedule run carried).
  - FAKE exemption: provider `FAKE` and `getAdapter(FAKE)` an instance of `FakeAgentConnectionAdapter`, the same
    resolution `executeStep()` uses; production refuses the FAKE adapter in `isAdapterEnabled()`; a FAKE provider
    mapped to another adapter counts as real (covered by a test).
  - `evalAllowedExternalWriteToolNames` is set only by `setEvalToolBlock()` from the eval runner
    (`AgentEvalArms::buildEvalRunSettings()`); clients reach run settings only through `RunSettingsOverride` (decision
    model rows), a schedule copies only `maxStepsPerTurn`, the cost cap and `evalRun`, and the list is read only
    while `evalRun` is true.
- Findings:
  - **BLOCKING — an approved request of a transient eval run writes a real account.** A `scheduledRun` case replays a
    firing on a conversation that is never stored (`AIConversation::markAsEvalScheduledRun()`); its tool calls carry
    `conversationId` and `rootConversationId` null and `scheduleId` -1, so the run is unattended
    (`isCallUnattended()`). A real-connection write without a recipient the eval guard refuses (contacts, drive,
    calendar without attendees, a mail to a test inbox) reaches `openApprovalRequestAndWait()`; `openRequest()` stores
    the request with `aiConversationId` = `getConversationId()` = null (AgentConnectionApprovalRequestsService.php:64).
    A person who approves it later (admin list; the chat post is skipped) runs `executeApproved()` with
    `$originConversationId` null and no call provenance (AgentConnectionApprovalRequestsService.php:259), so
    `findEvalRunSettingsOfOperation()` finds no run and no `EvalRunOutboundScope` is open:
    `requireEvalExternalWriteAllowed()` returns (AgentConnectionOperationsService.php:1063-1066) and the adapter is
    called. Reproduced with the gate double of `AgentConnectionEvalExternalWriteBlockTest` (approved operation, origin
    null → `CONTACTS:CREATE` on the real adapter). The name block refused the tool before any request existed. The eval
    purge does not remove such a row (it deletes by conversation id). Not fixed in this pass.
  - Non-blocking, hardening: outside a tool call the check fails open when the conversation id is known but the row
    cannot be read (`findConversationIgnoringRights()` answers null on any exception). Both findings close if the
    request (and a stored step) carries the eval decision itself, stamped when it is opened inside an eval scope, and
    the check refuses when a stored id cannot be read.
  - Non-blocking: a refusal in `executeStep()` is audited twice (`refuse()` writes a row, `callProvider()` catches
    the refusal and writes a second one); the draft refusal in `runRead()` writes one.
- Docs fixed in this pass: eval-safety.md ("Writes to connected accounts": the compared tool name, runs without the
  list, simulated errors only for a name-blocked tool, a host connection tool must write through the gate);
  agent-connections.md (the same host rule); the changelog entry (`draftMail` by its own name, the two checks of
  existing cases and host tools).

## Blocking finding fixed after the pass

The building session fixed the blocking finding and both hardening findings above (tests in
`AgentConnectionEvalExternalWriteBlockTest`):

- **No approval request for a blocked eval write.** `openApprovalRequestAndWait()` calls
  `requireEvalExternalWriteAllowed()` first: in an eval run or eval scope, on a real connection, with the tool not in
  `allowExternalWrites`, the step is refused with `EVAL_EXTERNAL_WRITE_REFUSED` and one audit row before
  `openRequest()` stores anything. The transient `scheduledRun` replay now stores no request and calls no provider.
  The attended path is unchanged (its stored step lives in a findable eval conversation).
- **Eval marker on the request.** A request opened in an eval run (a FAKE connection, or an allowed tool) carries
  `AgentConnectionStepArguments::$evalRunAllowsExternalWrite` in its existing `stepArgumentsJson` (hashed with the
  content; omitted when null, so every other step keeps its stored form and hash; set by the protected
  `markStepArgumentsWithEvalRun()`). The outward call refuses a step marked `false` without reading a conversation.
- **Unreadable conversation refuses.** `findEvalRunSettingsOfOperation()` reads ids through the new protected
  `findReadableConversationOfOperation()`: a conversation or root id that cannot be read refuses the step with
  `EVAL_CHECK_CONVERSATION_UNREADABLE` instead of passing.
- **One audit row per refusal.** `executeStep()` calls the new protected `throwUnlessEvalExternalWriteAllowed()`
  (no audit); `callProvider()` writes the one row. `requireEvalExternalWriteAllowed()` keeps auditing for its other
  callers (draft, approval request).
- Docs: eval-safety.md ("Writes to connected accounts": the unattended row, the marker row, the unreadable rule, one
  audit row); the changelog entry. New test support: `RecordingAgentConnectionApprovalRequestsService` (tests only).
- Re-check of the blocking fix (c7804b8a): holds. `openRequest()` has one caller, `openApprovalRequestAndWait()`,
  which refuses (one audit row) before it stores; `executeStep()` runs only inside `callProvider()`; no endpoint edits
  `stepArgumentsJson` and no tool input hydrates it; a null marker stays out of the stored form (hash unchanged).
  Non-blocking: the marker `false` is never stored by the current paths (the refusal comes first; it is defence in
  depth); a request whose conversation row was hard-deleted (no foreign key on `aiConversationId`) or a failed lookup
  now ends FAILED instead of running (fail closed; the package only soft-deletes production conversations).
