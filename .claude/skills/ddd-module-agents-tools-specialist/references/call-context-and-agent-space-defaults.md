# Call context and agent-space defaults

**Reader:** host developer

Contents
- The provenance a tool receives
- Was the call caused by an admin?
- The argument the space fills
- The space a call targets
- The account a tool reads and writes for
- The AI usage envelope and the budget
- Time

## The provenance a tool receives

A tool that declares a parameter typed `AgentToolCallProvenance`
(`DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance`) gets the call context of the agent loop, built by
`AgentToolCallExecutionService::executeToolCall()` for every call. It implements `MCPServerProvidedInput`: the model
never sees it in the schema and can never forge it. On the HTTP path it is an empty instance (all fields null).

| Field or method | What it holds |
|---|---|
| `$sourceUserMessage`, `getSourceUserMessageId()` | the owner message the turn started from |
| `$toolCallOriginMessage`, `getToolCallOriginMessageId()` | the assistant message that emitted the call |
| `$conversationId` | the conversation the call runs in (a sub-agent's own conversation when delegated) |
| `$rootConversationId`, `getTreeRootConversationIdForToolCall()` | the owner's thread at the root of the delegation tree; a tool that must reach the owner targets this |
| `$agentSpace`, `$agentSpaceId` | the space the conversation works for; null for a conversation without a space |
| `$conversationMessages`, `getOwnerThreadMessages()` | the live messages (what a consent check reads); null in a delegation child for the owner thread |
| `$scheduleId` | set when the conversation is a scheduled run |
| `$toolName`, `$toolCallId` | the running tool and the provider's id of this call |
| `$conversation`, `getConversationToWriteInto()` | the live conversation a tool's row is written into |
| `$isEvalHarnessCall` | a call the evaluation harness makes itself; consent gates do not apply to it |
| `isInDelegationChild()`, `isOwnerOnThePhoneLine()` | the two questions a widget-writing tool asks |
| `$isInParallelToolCallChild` | the call runs as a parallel call in a fork-join child: a parallel-safe tool that writes a widget only now and then writes none here and says so in its result |
| `getTimezone()`, `isTimezoneUnverified()` | the zone the call thinks in |
| `AgentToolCallProvenance::isCausedByAdmin()`, `AgentToolCallProvenance::getAdminAccountId()`, `AgentToolCallProvenance::findOwnerInputCausingCall()` | whether a verified admin operating the owner's session sent the owner input that caused this call, and who (next section) |

The provenance is a transient carrier: its held objects carry `HideProperty`, it is never persisted and never
returned to the model.

## Was the call caused by an admin?

In the turn worker only the owner's account is authenticated; who typed the message is not. A host that lets an admin
act at once where the owner may not (an immediate delete instead of a request) asks the provenance:

```php
if ($agentToolCallProvenance->isCausedByAdmin()) {
    $deletedByAdminAccountId = $agentToolCallProvenance->getAdminAccountId();
    // … delete now, audit with the admin's id
}
```

- **What is stamped.** When the platform appends an owner input while a verified admin operates the session of an
  HTTP request, it stamps the row with the admin's account id: the owner row of a drive
  (`AIConversationAgentService::driveConversation()`: the admin console, a customer drive under an admin login or an
  impersonation), the start signal of a signal-only drive, a signal the client posts
  (`AIConversationTurnSignalsService::injectSignal()`, a widget click; a source with `isPostedByTheClient()`). The
  stamp is EXECUTION STATE, never stored (3.28.0): `AgentWorkingState::$adminOperatedOwnerMessages`
  (`AdminOperatedOwnerMessages` of `AdminOperatedOwnerMessage`: row index, row id, admin account id;
  `AgentWorkingState::getAdminOperatedOwnerMessages()`) holds it in the process that appended the row, and the shared
  cache carries it to the worker for the life of the turn: one entry per conversation in the `redis` cache group
  (`AgentAdminOperatedOwnerInputService::CACHE_KEY_PREFIX` + the conversation id, per database scope, a safety-net TTL of
  `AgentAdminOperatedOwnerInputService::CACHE_TTL_SECONDS`, 2 h), deleted for the rows a finished turn answered
  (`AgentAdminOperatedOwnerInputService::forgetStampsAnsweredByTurn()`, called at the turn end of the release; a turn
  that waits for its sub-agents and a release that re-fires for an owner input that arrived during the turn keep it;
  two stamps of one conversation written at the same moment may lose one — read, change and write of one entry). `AgentAdminOperatedOwnerInputService::findAdminAccountIdOfOwnerInput()` reads
  this process's copy, then the cache. Fail closed: no `redis` group (no other group is used, it may write to disk), a
  cache error, an expired or deleted entry, a turn recovered after a crash, a message the running turn absorbed after the
  entry was deleted — all read "no admin". `AgentWorkingState::markOwnerMessageOperatedByAdmin()` /
  `AgentWorkingState::findAdminAccountIdOfOwnerMessage()` write and read the process copy; only
  `AgentAdminOperatedOwnerInputService::stampOwnerInputOperatedByAdmin()` stamps. Nothing in the package restricts on
  the stamp: a message an admin typed has the effect of the customer's own (orders, consents, names SEND_BY_RULE
  recipients); `isCausedByAdmin()` is a hook for applications. The way the message came stays on the row
  (`OwnerDevice`, e.g. the admin console) — which admin typed it does not. A working state stored before 3.28.0 that
  still holds the key is never read; `app:agent:working-state:remove-retired-keys` removes it.
- **Who counts as the admin.** `AgentAdminOperatedOwnerInputService::findAdminAccountIdOperatingCurrentRequest()`: in
  an HTTP request, the impersonating admin (`AuthService::getAdminAccountOrNull()`), else the authenticated account when
  it is itself an admin, both only with `isAdminWithAccessToAllResources()`. An admin in a conversation of their own account
  counts too: their own input reads as caused by an admin. A drive asks
  `findAdminAccountIdOfDriveOwnerInput()` (also null for a schedule's run, an owner-absent initiator type, a phone call,
  a chat connection, an external agent); a signal asks `findAdminAccountIdOfInjectedSignal()`. Never a request field,
  never the model. Override points of a same-path subclass: `findVerifiedAdminAccountOperatingCurrentRequest()`,
  `isAdminAccountVerified()`, `isHandlingAnHttpRequest()`, `isOwnerDeviceAdminOperable()`, `findStampsCache()` (the
  cache the stamps travel in; null keeps them in the appending process only).
- **Which input caused the call.** `findOwnerInputCausingCall()`: the turn's owner message (`$sourceUserMessage`),
  unless a newer inbound input lies before the call's row — the owner's text, or a signal of the owner or the platform
  that owes work (a widget click, a work order); the loop's own notes and the agent's own work coming back do not
  count. The stamp must name that row by index AND id (an edit or branch re-issues indexes).
- **The click on a stored step.** The step-confirmation route
  (`AgentConversationStepConfirmationsTrait::executeStepConfirmation()`) runs the click of an operating admin through
  `AgentStepConfirmationsService::executeClickedByOperatingAdmin()`; the step's call carries the admin
  (`AgentToolCallProvenance::recordOwnerClickByAdmin()`, held in a protected field: no payload sets it, no serialization
  shows it). A click from a chat connection or a typed agreement names no admin.
- **Fail-closed: false and null** for a later owner message nobody stamped, a scheduled run, a call in a sub-agent, a
  row relayed from a phone call, a chat connection or an external agent, the eval harness, a direct call without the
  agent (the HTTP-MCP path included), a process without an HTTP request (a schedule fired by a cron, a voice task), a
  conversation or row written before the stamp existed, and an owner row that landed while a turn ran (the worker reads
  the working state it loaded at the turn start).
- **Never seen by the model or the customer.** The stamp lives in the working state, not on the row; no model input
  reads it, and the customer routes hide the whole `agentWorkingState`.

## The argument the space fills

The package's tools name the space with the argument `agentSpaceId`
(`AgentSpacesService::TOOL_ARGUMENT_AGENT_SPACE_ID`). In a conversation WITH a space:

1. The executor fills the argument when the model left it out, or sent 0 or an empty string, before the gates and the
   hydration (`MCPToolExecutorService::applyAgentSpaceDefaultsToToolArguments()` →
   `AgentSpacesService::applyAgentSpaceDefaultsToToolArgumentsOfCall()` →
   `AgentSpacesService::applyAgentSpaceDefaultsToToolArguments()`). It fills it only when a request DTO of the tool
   declares the property. An argument the model passed always wins — work on another space stays possible.
2. **"Do not narrow"**: a filled argument the model passes as `"none"`
   (`AgentSpacesService::TOOL_ARGUMENT_VALUE_NOT_NARROWED_TO_AGENT_SPACE`, any case;
   `AgentSpacesService::isToolArgumentValueNotNarrowedToAgentSpace()` decides) is left out and never filled, in a
   conversation with a space and without one: the tool runs as without the argument (the DTO keeps its default), and
   the gates check the conversation's space. Only a positive id names a space; 0 and '' still mean "this
   conversation's". The default prefix does not offer the value; a host whose tools read across spaces returns
   `DESCRIPTION_PREFIX_OF_TOOL_ARGUMENT_FILLED_FROM_AGENT_SPACE_OR_NOT_NARROWED` for those arguments.
3. The agent's tool schema puts `DESCRIPTION_PREFIX_OF_TOOL_ARGUMENT_FILLED_FROM_AGENT_SPACE` ("OPTIONAL — omit it …")
   in front of the argument's description (`ToolDefinition::toOpenAiToolSchema()` with
   `AgentSpacesService::getDescriptionPrefixesOfToolArgumentsFilledFromAgentSpaceOfConversation()`, asked with the
   conversation and its loaded space; its default is `getDescriptionPrefixesOfToolArgumentsFilledFromAgentSpace()`).
   It would also drop the argument from a required list, but the generated schema carries none.
4. The read dedup line of a paused turn leaves out the arguments
   `AgentSpacesService::getToolArgumentNamesLeftOutOfTheReadDedupLine()` names (default: the filled ones), its own
   list apart from the prefixes.

In a conversation without a space and on the HTTP path nothing is filled and the schema stays as declared.

**The working context of a personal conversation.** With the personal space beside the host's own spaces
(`AI.agentSpaceAnchors` → `personal.besideApplicationSpaces`) a conversation of the owner's personal space may name one
of the host's spaces as its working context (`AIConversation::$workingContextAgentSpaceId`). Step 1 then fills the
argument of the HOST's tools from that space, not from the conversation's: the executor asks
`AgentWorkingContextsService::findAgentSpaceFillingToolArgumentsOfCall()` for the space it hands to
`applyAgentSpaceDefaultsToToolArgumentsOfCall()`. The context is checked for the conversation's owner at every call
(the host's `AgentSpacesService::requireAgentSpaceUsableByAccount()`); unavailable, it fills nothing and the
conversation's personal space fills the argument as before. The package's own tools keep the personal space
(`AgentWorkingContextsService::isToolArgumentDefaultKeptOnConversationAgentSpace()`: request classes of the package).
The filled id then goes through "The space a call targets" like an id the model passed. Details:
`ddd-module-agents-specialist` › agent-space-anchors.md.

**Description suffixes of an argument, per conversation.** The same schema path also appends text AFTER an argument's
description: `AgentOfferedToolsInputs::$toolArgumentDescriptionSuffixes` is a `ToolArgumentDescriptionSuffixes` set of
`ToolArgumentDescriptionSuffix` value objects (`toolName`, `argumentName`, `text`), read by
`ToolDefinition::toOpenAiToolSchema()` as its third parameter (by argument name, like the prefixes) and filled per
conversation by `AIConversation::getToolArgumentDescriptionSuffixes()`. The schedule tools use it to list the run
purposes an account may pick after `purposeName` (skills-and-purposes skill, "The schedule offer"). A tool of the host
that needs a conversation-dependent hint on one argument returns its suffixes the same way.

**A host whose tools name the space by an id of its own entity** overrides, in its subclass of
`AgentSpacesService`, `applyAgentSpaceDefaultsToToolArguments()` (fill its argument from the space),
`getDescriptionPrefixesOfToolArgumentsFilledFromAgentSpace()` (name its argument; per conversation and space:
`getDescriptionPrefixesOfToolArgumentsFilledFromAgentSpaceOfConversation()`, for spaces that fill different arguments
by kind), `getToolArgumentNamesLeftOutOfTheReadDedupLine()` (when the dedup line strips other arguments than the
prefixes name) and `findAgentSpaceOfToolCall()` (resolve its argument to a space, with the same usability check). How the package finds such a subclass:
`ddd-module-agents-specialist`, override points. How the space maps onto the
host's entity is the entry skill's (`ddd-module-agents-specialist`).

A tool reads the space from its request DTO, never from `$agentSpaceId` of the provenance: the argument may name
another space, and the executor checked that one.

An application that calls the space otherwise on the wire (say shopId) sets `AI.agentSpaceToolArgument`
(`config/app/AI/agentSpaceToolArgument.php`): the schemas carry its name, the resolver reads it first, the DTOs keep
`agentSpaceId` ([tool overlays and the space argument](tool-overlays-and-the-space-argument.md)).
`AgentToolCallProvenance::$toolArguments` holds the call's whole arguments for a resolver override.

## The space a call targets

`MCPToolExecutorService::dispatchTool()` asks `AgentSpacesService::findAgentSpaceOfToolCall()` once per call: the
space an argument names, else the conversation's space, else none (the call works at account level). A named space
that does not exist or that the acting account may not use refuses the call before it runs
(`AgentSpacesService::requireAgentSpaceUsableByAccount()`: the space belongs to the account, or the account is an admin with access to
all resources). The answer is handed to every gate — feature flags, automation eligibility, mandate.

## The account a tool reads and writes for

`AgentToolCallProvenance::getConversationOwnerAccountIdOrAuthAccountId($authAccountId)` — the owner of the conversation (a delegation child
carries its root's account), else the authenticated account. Scope rows on this account as a query filter, not on
the read rights alone: the rights are lifted inside many service paths of a turn, and the authenticated account is
not always the owner (an admin driving a conversation).

## The AI usage envelope and the budget

Every tool call runs inside an AI usage envelope of `mgamadeus/ddd-ai` (`AIUsageEnvelopesService`): in the loop the
turn's envelope is reused; on a path without one (HTTP, a console command of the host) the executor opens
`AgentAIUsageScope::ENVELOPE_MCP_TOOL_CALL` for the authenticated account around the dispatch and the rendering. So a
model call a tool makes is attributed without any work in the tool. `WithAIEnvelope` on a tool method is read by
nothing (the executor invokes the method by reflection); a tool that wants a scope of its own opens it itself —
`AIUsageEnvelopesService::openEnvelope($accountId, $scope)`, then `AIUsageEnvelopesService::closeEnvelope($envelopeContext)` in `finally`. A
tool never grants a budget bypass; the grant and the budget are the loop skill's (`ddd-module-agents-loop-specialist`).

A tool that reads a budget for the call names its payer in one protected method that gets the space, the acting
account and the provenance, instead of reading the acting account inline: the task tools' `findBudgetPayerOfCall()`
(`AgentTasksMCPPackage`, default the acting account; the start-time check of `startBackgroundTask` and every
schedule budget line read it; a host overriding it overrides `AIConversationSchedulesService::findBudgetPayerOfSchedule()`,
the payer at the fire step, with the same rule), like `WebSearchHostService::findPayer()` for the web research
(web-research.md).

## Time

`AgentToolCallProvenance::getTimezone()` is the conversation's zone, or null (HTTP, a conversation without a stored zone: no conversion).
The executor converts arguments and the rendering (schema-and-dtos.md, "Dates and time zones"); the tool body sees
UTC. The clock itself is the context skill's (`ddd-module-agents-context-specialist`).
