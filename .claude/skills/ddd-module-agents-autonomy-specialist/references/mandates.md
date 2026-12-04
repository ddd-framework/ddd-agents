# Mandates

**Reader:** host developer and package maintainer

Contents: what a mandate is · the entity · declaring a gated tool · the gate chain · one instruction · covered consent steps · unattended runs · the grant path · the tools · revocation · what a host provides · traps

## What a mandate is

A mandate is the owner's persisted permission for the agent to perform one **action class** of the host — for one
request of the owner, for a period, or until revoked. The package gates a tool by a mandate only when the tool says so;
it decides nothing from the tool's effect. Owner consent for one irreversible step in an attended
turn (the tool body calls `OwnerConsentsService`, which reads the owner's own words in the conversation) is a different
gate, owned by the decisions-and-guards skill `ddd-module-agents-decisions-and-guards-specialist`. The two compose — a
tool may need both. A mandate replaces a consent step only where the tool says so:
`MCPToolRequiresOwnerConfirmation(coveredByMandateActionClass: …)` lets a STANDING mandate of that class cover the step
(see [Covered consent steps](#covered-consent-steps)).

## The entity

`AgentMandate` (one row per grant, kept as evidence):

| Group | Properties |
|---|---|
| scope | `accountId`, `agentSpaceId` (empty = account-wide; written once), `actionClass` |
| kind | `scopeType`: `SCOPE_ONE_INSTRUCTION`, `SCOPE_TIME_WINDOW` (needs `validUntil`), `SCOPE_UNLIMITED`; `validFrom` |
| state | `status`: `STATUS_ACTIVE`, `STATUS_CONSUMED`, `STATUS_EXPIRED`, `STATUS_REVOKED`, `STATUS_SUPERSEDED` (+ `supersededByMandateId`); `revokedAt`, `revokedByMessageId` |
| evidence | `customerApprovalExcerpt` (the owner's verbatim words, written by the approval check), `constraintsNote`, `sourceConversationId`, `sourceUserMessageId` |
| binding | `coveredToolName` — the first-use binding of a one-instruction grant |

There is no count field: "the next 20 items" cannot be a mandate; the approval check rejects it and the skill offers a
period or an unlimited grant instead.

**Action classes are the host's.** The package declares only `AgentMandate::ACTION_STANDING_AUTOMATION`. A host
redeclares `ACTION_CLASSES`, `ACTION_CLASS_DESCRIPTIONS` and `ACTION_CLASSES_NEEDING_A_STANDING_GRANT` on its
same-path `AgentMandate`; package code reads them through `getActionClasses()`, `getActionClassDescription()` and
`isStandingGrantNeededForActionClass()`. The descriptions feed the approval check and the `grantMandate` schema.

## Declaring a gated tool

The method attribute `MCPToolRequiresMandate` (`actionClass`, optional `bindingKey`) — named in the tools skill
`ddd-module-agents-tools-specialist` with the other tool attributes. Tools that are one intent of the owner through
different mechanics share a `bindingKey`, so one consent covers both (`MCPToolRequiresMandate::bindingKeyForTool()`).
A gated tool gets `MCPToolRequiresMandate::CONSENT_CHECK_SECONDS` added to its time limit, because the first call may
run the approval check. **No package tool carries the attribute**; the gate is the host's choice per tool.

**"Inward actions need no mandate" is not a package rule.** The gate reads only this attribute — never
`MCPToolEffect` or its `isOutwardAction`, which feed the audit and the MCP hints. A host that wants the rule ("only
consequential actions that leave the account in the owner's name") applies it when it tags its tools. Stopping a
standing automation should never need a mandate: give every such automation an ungated way to switch it off.

## The gate chain

`MCPToolExecutorService` per tool call, in order: admin gate, agent-space defaults, target space, entitlement,
eligibility, **mandate** (`refuseActionLackingMandate()`), then the tool body, which may call the owner-consent step
itself (`OwnerConsentsService`; the attribute `MCPToolRequiresOwnerConfirmation` is only a marker, and the executor
only turns an `OwnerConsentMissingException` into a gate refusal). Calls without `AgentToolCallProvenance` — an MCP client over HTTP, where the authenticated caller is the
consent-giver, and executor-direct calls of a console or admin path — and eval-harness calls are not gated.

`AgentMandatesService::findActiveMandateFor()` (registry cache off, after `markExpiredMandates()`): a mandate of the
call's space or an account-wide one. Then:

Which column applies is decided by the provenance, not the initiator type: a call with a `scheduleId` or inside a
delegation child takes the right column; every other call — a root run of an admin task or of a host's own owner-absent
type without a `scheduleId` included — takes the middle one, and its seed message is the "request" the grant is
checked against.

| Found | Root call without `scheduleId` | Delegation child or call with `scheduleId` |
|---|---|---|
| TIME_WINDOW or UNLIMITED, valid | pass | pass |
| ONE_INSTRUCTION that `authorizesRequest()` | bind it to the tool on first use, then pass | pass (a child) / never covers a scheduled run |
| ONE_INSTRUCTION of an earlier request | consumed, then as "none" | consumed; refusal (a scheduled run: "a deferred order needs a TIME_WINDOW mandate") |
| none | the platform grants a ONE_INSTRUCTION from the current request (`grantOneInstructionMandateFromTheCurrentRequest()`): no consent in the dialogue → refusal `MCPToolResponse::REFUSAL_MANDATE_REQUIRED` telling the model to ask the owner | refusal: a child ends and reports that the parent must make the first gated call; a scheduled run reports the missing permission |

**The consume happens before the refusal.** Any active ONE_INSTRUCTION mandate of the account (the space or
account-wide) and the class that `authorizesRequest()` rejects is closed by `consumeOneInstructionMandate()` before
the gate refuses or re-grants — also one that another conversation is still using. A gated call of a scheduled run, of
a parallel conversation or of another tree therefore ends the owner's live one-instruction grant elsewhere.

A class in `ACTION_CLASSES_NEEDING_A_STANDING_GRANT` is never granted per request; the refusal steers to `grantMandate`.
A call that fails after it stamped a first-use binding gives the binding back
(`releaseOneInstructionMandateBinding()`).

## One instruction

The unit of a ONE_INSTRUCTION grant is **the owner's request, never the tool call**:

- `AgentMandate::authorizesRequest()` passes when the call's root conversation and the owner message it serves
  (`AgentToolCallProvenance`) equal the grant's `sourceConversationId` and `sourceUserMessageId`, and the tool matches
  the binding (or the mandate is still unbound). Nothing is consumed per call; a redelivered call passes again.
- The first gated call binds the mandate to its tool's binding key (`bindOneInstructionMandateToTool()`, a guarded
  update); "delete my drafts" never also covers "publish".
- A sub-agent rides the root's grant without the message comparison. That is safe because the turn start closes the
  conversation's one-instruction mandates of earlier requests (`closeOutOneInstructionMandatesFromEarlierRequests()`),
  so while a turn runs only its own grant is active. The skill tells the model to make the first gated call itself
  before delegating gated work.
- `grantMandate` declares `MCPToolRequiresOwnerWordsAsEvidence`: the grant is judged on the conversation's transcript,
  and a sub-agent's child conversation holds only its task. A delegated run is never offered it (resident, `load_tool`
  catalog and sub-skill tools); a call of it by name in a delegated run is refused finally by the dispatch before it
  executes (`AgentToolCallDispatchService::buildRefusalOfToolLeftOutOfADelegatedRun()`), and the fork admission does not
  fork it; a `delegate` tool run of it is refused (`DelegationSubAgentRefusal::forToolRequiringOwnerWords()`: the root
  makes the grant itself, a delegated run is told that the main conversation makes it). Gated tools
  (`MCPToolRequiresMandate`) stay offered to a sub-agent and pass with the parent's active mandate.
- The served owner message is `AgentToolCallProvenance::$sourceUserMessage`, set per call by
  `AgentToolCallExecutionService::executeToolCall()` to `AIConversation::getNewestUserMessage()` (the newest
  owner-authored loaded row); the dialogue the approval check reads is the provenance's loaded message set. An owner
  message that reaches the run's message set changes it, and the next gated call checks consent against it.
- Before every gate lookup `findActiveMandateFor()` runs `markExpiredMandates()`: passed time windows become EXPIRED and
  one-instruction grants older than a day CONSUMED. A request that runs longer than a day loses its grant.

## Covered consent steps

A tool whose owner-consent step a standing permission may replace (a support reply the owner lets the agent send on its
own) declares the class on its confirmation attribute:

```php
#[MCPTool, MCPToolRequiresOwnerConfirmation(coveredByMandateActionClass: AgentMandate::ACTION_SUPPORT_REPLY)]
public function replyToSupportTicket(..., OwnerConsentsService $ownerConsentsService, AgentToolCallProvenance $callProvenance): ... {}
```

The tool body still calls `reserveOwnerConsentForStep()` / `requireOwnerConsentForStep()`. Before any consent question
the service looks up a mandate of the class, live on every call (`findActiveMandateFor()` for the conversation's
account and space, after the expiry):

| Found | Result |
|---|---|
| an active TIME_WINDOW or UNLIMITED mandate, the host's hook answers covered | `OUTCOME_COVERED_BY_MANDATE`: the write runs, no question; turn event `decidedBy` `mandate` with `coveringMandateId` and `coveringMandateActionClass` |
| the same, the hook answers not applicable | the consent step as without a mandate |
| the same, the hook refuses the case | `NOT_RESERVED`: nothing runs; the model reads `NOT DONE — nothing was changed. <the host's reason> Do not retry this step in this run.`; the call is not marked as held for a confirmation; turn event `decidedBy` `mandate:refused` |
| a ONE_INSTRUCTION mandate, none, revoked, expired | the consent step as without a mandate (an unattended run: NOT DONE, no live owner) |

- **A ONE_INSTRUCTION mandate never covers**: the platform grants it from the same dialogue the consent step reads, so
  it would replace the owner's yes to THIS step by a yes to the request.
- **The host's hook** is `OwnerConsentsService::decideMandateCoverage(AgentMandate, AgentToolCallProvenance,
  OwnerConsentRequest): OwnerConsentMandateCoverage` on a same-path subclass. The default covers every call. Narrow it to
  a context with `OwnerConsentMandateCoverage::notApplicable()` (a purpose, a scheduled run, the tool's arguments in
  `$callProvenance->toolArguments`), refuse a case with `OwnerConsentMandateCoverage::refused('<what to do instead>')`
  (unsure, a trigger: "mark the ticket for a person").
- **Unattended runs**: a scheduled run and a sub-agent are covered like an attended turn — the mandate of the
  conversation's account. Every covered call reads the mandate live, so a revoke stops the next covered step of a
  running schedule; nothing is checked when the schedule fires.
- **After an untrusted read**: while `AI.untrustedContent.writeAfterUntrustedRead` is not `off` and the turn read
  third-party content, the executor does not hand the class on, and the owner confirms the step themselves. With `off`
  (the default) the host's hook is the place to refuse a step the third-party text asks for.
- **Visible** in `app:agent:decision-stats --site=ownerConsent` ("Steps decided by a standing mandate").

## Unattended runs

No owner is present to consent, so a call with a `scheduleId` and a call inside a sub-agent are **never** granted a
mandate by the platform. The gate does not read the initiator type: an owner-absent root run without a `scheduleId`
(an admin task, a host's own type) is treated like an attended turn and its seed message is checked for consent.
A deferred order ("do it tonight at eight") needs a TIME_WINDOW mandate granted while the owner is present, in the
same turn that creates the schedule. Every gated call of a scheduled run passes the live gate, so a revoke stops a
running schedule at its next gated call. Nothing re-checks a mandate when a schedule fires — the docblock of the
revoke speaks of a fire-time re-validation that has no code. A managed schedule (created from approved orders on) runs
under its approved order instead, checked at the spawn and on every step (next section). A worker of the host that acts outward without the agent
loop must ask `findActiveMandateFor()` itself.

## Approved orders of schedules

A schedule created from now on is **managed** (`AIConversationSchedule::$requiresApprovedOrder`, set for good by its
first approval): it runs only under an approved **order** — the owner's approval of exactly this task and of what its
runs may do without asking. The rows live in the same table, scope `AgentMandate::SCOPE_SCHEDULE` (stored only, never
offered by `grantMandate`):

| Row | Fields |
|---|---|
| order row | `actionClass` `ACTION_SCHEDULED_ORDER`, `scheduleId` (FK, cascade), `draftHash` (what the screen showed), `approvedContentHash` (the schedule's hashed fields at approval), `grantSource` (`GRANT_SOURCE_OWNER_CLICK`, `GRANT_SOURCE_CONSOLE_INSTALL`, `GRANT_SOURCE_DIALOGUE_CHECK`), `grantedByAccountId` |
| permission row | `actionClass` one of `SCHEDULE_ONLY_ACTION_CLASSES` (`ACTION_CONNECTION_FILE_WRITE`, `ACTION_CONNECTION_MAIL_SEND`, `ACTION_CONNECTION_CHAT_POST`), `orderMandateId` (the order row; indexed, no foreign key), `agentConnectionId` (FK, set null), `constraints` (typed JSON: `ConnectionFileWriteMandateConstraints`, `ConnectionMailSendMandateConstraints`, `ConnectionChatPostMandateConstraints`) |

Lifecycle, all in `AgentScheduleApprovalsService`:

- **Draft.** Creating or changing a schedule writes a draft (`writeDraft()`: the order row and one PROPOSED row per
  permission; a new draft replaces a waiting one) and the schedule waits in `PENDING_APPROVAL`. The task tools take the
  permissions as `permissions` (`ScheduleOrderPermissionProposal`: `MAIL_SEND` with recipients, `FILE_WRITE` with a
  folder — never a drive root —, `CHAT_POST` with channels) and show the widget `ScheduleOrderApproval`.
- **Approval.** `approveDraft(scheduleId, draftHash, signedInAccount)`: only the schedule's owner (`ForbiddenException`
  otherwise, the session's account — never one another account acts as); a compare-and-set on the draft hash inside one
  transaction (`commitApproval()`), so an old widget never approves a draft its owner did not see
  (`ScheduleOrderApprovalOutcome::REFUSAL_DRAFT_CHANGED`, with the current draft). On success the rows are ACTIVE, the
  previous order SUPERSEDED, the schedule managed and ACTIVE (a PAUSED one stays PAUSED; a task that starts on approval
  gets its moment now). A console installer records the owner's go with `grantOrderByConsole()`.
- **Edit (rule 4).** `onScheduleEdited()` after every persisted edit: when the hashed fields
  (`AIConversationSchedule::buildOrderContentFields()`: task, done criteria, timing, zone, run purpose, report
  channel — not the title or the limits) no longer hash to the order, the order ends (SUPERSEDED), its permissions are
  proposed again and the schedule waits.
- **Revoke.** `AgentMandatesService::revokeMandate()` revokes a SCHEDULE row only while it is ACTIVE: a draft row
  (PROPOSED) or an ended one is refused with a `BadRequestException`, so a revoked draft never leaves a permission
  behind. A revoked order row ends the order and its permission rows (REVOKED); `endOrderAfterRevoke()` then leaves a
  draft with the same permissions as the way back and makes the schedule wait (`PENDING_APPROVAL`) — only when no other
  ACTIVE order of the schedule is in force. A revoked permission row leaves the order in force; the step it covered is
  NOT_COVERED from then on.
- **Close.** Every final status of a managed schedule (ARCHIVED, CANCELLED, EXPIRED, DONE — written by
  `AIConversationSchedulesService::transitionStatus()` or `transitionStatusForAutomationState()`, the archive of
  `deleteScheduleFollowingArchivePolicy()` included) calls `endOrderOfClosedSchedule()`: the order in force and its
  permissions end as EXPIRED, a waiting draft is removed. A step of a run still in progress under a closed schedule is
  NOT_COVERED (also for an order a closing before this rule left ACTIVE). In progress: a turn, a handover, or work
  whose end wakes the run (a background job, a sub-agent; `isRunOfStepStillInProgress()`), so a step of the strand a
  job's end opens after the close is NOT_COVERED too, not NOT_APPLICABLE. That strand is still the turn of the run's
  seed (an end writes a signal row, no owner row): the order's permission rows decide its steps.
- **Delete.** A schedule with approval evidence (`hasApprovalEvidence()`: any of its rows left PROPOSED) is archived,
  never removed; a draft without evidence goes with its schedule.

**Rule 3 — never an account mandate.** `findActiveMandateFor()`, `supersedeCoveredMandates()` and
`findMandatesForAccount()` leave the SCHEDULE rows out (`findMandatesForAccount(…, includeScheduleBoundRows: true)` for
a screen that shows them); `isSupersededBy()` is false for them; `grantMandateFromDialogue()` refuses their classes.
A host lookup that authorizes from the account's list (a support lookup) is safe without a change.

**The gate of a run.** `AgentMandatesService::decideScheduleStep(?AgentToolCallProvenance, AgentMandateStep)` answers
`AgentMandateStepDecision` (`OUTCOME_NOT_APPLICABLE`, `OUTCOME_LEGACY`, `OUTCOME_COVERED`, `OUTCOME_NOT_COVERED`), read
live on every step:

| Case | Outcome |
|---|---|
| no `scheduleId`, an eval-harness call, a closed schedule, a turn a person started in the run | NOT_APPLICABLE (the rules before) |
| a schedule that is not managed | LEGACY (the rules before) |
| no ACTIVE order, the run's stamped `RunSettings::$orderMandateId` is not the order in force (a replacement approval or a revoke after the spawn), the hashed fields changed | NOT_COVERED |
| a removal (`isRemoval`), a step without a class, no permission row whose `coversScheduleStep()` holds | NOT_COVERED |
| a permission row covers it | COVERED (`mandateId` = the row, audited on `AgentConnectionAction::$agentMandateId`) |

It is asked by the connection gate before the level rule (NOT_COVERED opens an approval request even under
SEND_BY_RULE), by the owner-consent step (NOT_COVERED = `OwnerConsentVerdict::FAILURE_NOT_COVERED_BY_ORDER`) and by the
executor's mandate gate for a tagged tool of a run. An eval run of a schedule (`scheduleId` -1) reads the rows of its
case through the hook `findEvalFixtureOrderRowsForStep()` (default: none → NOT_APPLICABLE).

Legacy schedules (stored before, `requiresApprovedOrder` false) run as before until their owner approves a draft.
`AgentScheduleApprovalsService::draftOrderOfLegacySchedule()` (admin route `POST /{scheduleId}/draftOrder` of
`AdminAgentSchedulesTrait`) writes that draft for a live legacy schedule: the stored task, its timing and the
permissions its run purpose proposes (`ScheduleRunPurpose::proposeOrderConstraints()`, default none), or those of a
draft that already waits. It changes nothing for the schedule; the owner's `/approve` of exactly that draft makes it
managed. A managed schedule is refused (its draft stands with the task).

**Permissions of the host's own action classes.** A permission row may also carry a host class (support replies,
ticket status …): the proposal kind `ScheduleOrderPermissionProposal::KIND_ACTION_CLASS` names it (`actionClass`, an
optional `scope` and `scopeRecordId`), and the host lists the constraints class of each such class on its same-path
mandate class (`AgentMandate::CONSTRAINTS_CLASSES_OF_ACTION_CLASSES`, repeat the package's three connection entries and
add yours; `AgentMandate::findConstraintsClassOfActionClass()` reads it). The constraints class builds itself from the
proposal (`AgentMandateConstraints::fromPermissionProposal()`, default: refused) and back
(`toPermissionProposal()`, default: none), so the screens and the task tools show and round-trip it. Its
`coversScheduleStep()`/`covers()` decides a step; a host that needs more facts than the tool call (the tickets of the
write, when the run started) builds its own step in `OwnerConsentsService::buildScheduleStepForConsent()` (default:
`AgentMandateStep::forToolCall()`). The covering row comes back on `AgentMandateStepDecision::$coveringMandate`, which
the consent step hands to the host's `decideMandateCoverage()` — the host still decides each covered call (a covered
class is a ceiling, not a yes). A host class gets no connection (`agentConnectionId` null): the task tools skip the
connection check for such a proposal.

A permission of a host class may also be limited to records: `ScheduleOrderPermissionProposal::$scopeRecordIds` (the
tickets of a test round, for example; empty = no such limit) reaches the host's constraints class beside `scope` and
`scopeRecordId`, and its bounds read it.

**Writes without a gate in a run under an order.** A run of a managed schedule that no person wrote into is decided by
its order step by step; a WRITE or DELETE tool that carries no gate of its own (no `MCPToolRequiresMandate`, no
`MCPToolRequiresOwnerConfirmation`, no connection step, not `MCPToolWritesAgentMemoryOnly`; a tool without a declared
effect counts as a write) would run unchecked, so `MCPToolExecutorService::refuseUngatedWriteInManagedRun()` refuses it.
A host marks the internal writes its runs need (the task plan, the run's own notes on a record) with
`MCPToolAllowedInManagedRun(reason)` and checks its tools in a test with `MCPToolExecutorService::isUngatedWriteForManagedRun()`.
A legacy schedule, a run a person wrote into, a call outside a schedule, the eval harness's calls and the owner's click
on a stored step keep the rules before the orders (`AgentMandateStepDecision::keepsTheRulesBeforeOrders()`). The
package's own `addGoal` / `updateGoalStatus`, the task-schedule tools, `grantMandate` / `revokeMandate` and the voice
tools are refused in such a run.

**Only the package's services write a mandate.** `DBAgentMandate` refuses every create, update and delete while the
entity rights are on (`applyCreateRightsQuery()`, `applyUpdateRightsQuery()`, `applyDeleteRightsQuery()`); the
services write through `AgentMandatesService::persistWithoutEntityRights()` after their own check (grant, supersede,
revoke, the evaluation's tear-down). A host that writes mandates itself calls `persistWithoutEntityRights()`, never
`update()`.

**Evaluation fixture.** A host's eval runner sets the rows of an eval case (`scheduleId` -1) through
`findEvalFixtureOrderRowsForStep()`; give them negative ids (the order -1, the permissions -2, -3, …) so nothing reads
them as stored rows.

## The grant path

`AgentMandatesService::grantMandateFromDialogue()`, used by `grantMandate` and by the per-request auto-grant:

1. Space check; idempotency — a ONE_INSTRUCTION for the same request that already exists is returned without a model
   call (`AgentMandateGrantOutcome::forAlreadyCovered()`).
2. The dialogue is pulled server-side: `AIConversationMessages::buildUserVisibleDialogueExcerptEndingAtMessage()` (owner
   and agent text only, fenced blocks stripped, word-budgeted). The model can neither supply nor forge the evidence.
3. `ArgusAgentMandateApproval` judges consent (prompt `AgentAIPromptNames::APP_AI_MANDATE_APPROVAL_CHECK`, JSON, the
   task prompt in the system role, budget not enforced). It declares no shared system prompt on purpose: it is a
   classifier, and with the assistant persona in the system role the model read the owner's imperatives in the
   dialogue as injection and refused instead of judging. A verdict counts only with a boolean `approved` and a matching
   `verdictCode` (`AgentMandateApproval::VERDICT_CONSENT_FOUND` or one of `REJECTION_VERDICT_CODES`); anything else
   is retried once, then reported as "did not complete", never as a rejection.
   The payload gives `currentDateTime` / `requestedValidUntil` on the space's clock plus their weekdays
   (`currentWeekday`, `requestedValidUntilWeekday`, `AgentClock::formatWeekday()`): a period named by a weekday or a
   week is judged from them, and a period with two honest readings is approved when the window matches one.
   The platform's own ONE_INSTRUCTION check of a refused call (`MCPToolExecutorService::refuseActionLackingMandate()`)
   adds `requestedToolName` and `requestedToolSummary` (the tool's `#[MCPToolSummary]`): the check judges consent to
   THAT call, not to the whole action class. A grant the model asks for carries neither.
4. Approved: the ACTIVE row with the excerpt, then `supersedeCoveredMandates()` (same class, covered space). An
   account-wide grant replaces the class's mandates of every space; a grant for one space never narrows an account-wide
   mandate to that space (`AgentMandate::isSupersededBy()`) — narrowing is left to an explicit revoke.
5. The grant's answer (`AgentMandateMcpResponseDto::forGrantOutcome()`) tells the model: the grant alone changes
   nothing, call the refused tool again now; for a one-instruction grant, run the whole batch of the request through
   the tool used first and do not grant again, a different action of the class needs the owner's own consent; for a
   standing grant, tell the owner in one sentence what the agent may now do on its own, until when, and that a word
   stops it; and the replaced mandates, so the owner hears that the old permission no longer applies. An
   already-covered request answers "retry the refused calls, do not grant again" without a new row.

The prompt's rules a host should know: only the owner's lines count; the class is a fact of the code, not judged; a
direct order of one concrete action is one-instruction consent; a standing grant needs consent to the class as a
standing permission; a later moment allows a TIME_WINDOW ending at it; never reject a subset of what was consented.

## The tools

Package `AgentMandatesMCPPackage` (skill `Agent.Mandates`): `grantMandate` (class, scope, `validUntil`,
constraints, space or account-wide), `listMandates`, `revokeMandate`. Their logic is `AgentMandateToolCallsMCPPackage`.
The skill teaches: never grant on the agent's own initiative; match the scope to the owner's words; revoke on any
utterance that takes a permission back.

## Revocation

`revokeMandateOfAccount()` → REVOKED, no approval check (withdrawing is always allowed). Then
`AgentMandateRevocationEffectsService::onMandateRevoked()` — **the default does nothing**. A host overrides it to switch
off what the mandate allowed (a standing automation of its own). It never blocks the revoke.

## What a host provides

Full class names of what a host extends or calls here: `DDD\Domain\AI\Entities\Mandates\AgentMandate`, `DDD\Domain\AI\Services\Mandates\AgentMandateRevocationEffectsService`, `DDD\Domain\AI\Services\Mandates\AgentMandatesService`.

- Its action classes and descriptions on its same-path `AgentMandate`.
- `MCPToolRequiresMandate` on each tool that needs one, with shared binding keys where one intent spans tools.
- `AgentMandateRevocationEffectsService` when a revoke must stop something.
- A screen to list and revoke mandates, if the owner should see them outside the chat: mount `AdminAgentMandatesTrait`
  (list with kinds, bounds, binding, last use; revoke) next to `AdminAgentSchedulesTrait` (create, draft, approve) —
  `ddd-module-agents-specialist`, admin-views reference.

## Traps

- Reading the SCHEDULE rows as account mandates: a host's own query over the table must exclude
  `scopeType = SCHEDULE` itself (the service's lookups do).
- Writing a mandate with `update()`: refused by the repository's rights; use `persistWithoutEntityRights()`.
- A host write tool without a gate that a scheduled run needs: refused in a run under an approved order until it
  carries `MCPToolAllowedInManagedRun` (or a real gate).
- A tool tagged with an action class the host did not declare: the grant refuses the class.
- Expecting a scheduled run to ride the owner's one-instruction grant: it never does — and its gated call closes that
  grant (see the gate chain).
- Starting an owner-absent run without a `scheduleId` that calls gated tools: the gate reads its seed message as the
  owner's consent.
- A new grant supersedes an active mandate of the same class and space regardless of scope, so a one-instruction
  `grantMandate` replaces an unlimited mandate there. The skill reserves `grantMandate` for standing grants.
