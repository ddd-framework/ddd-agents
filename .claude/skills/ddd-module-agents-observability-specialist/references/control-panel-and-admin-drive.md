# Control panel and admin drive

**Reader:** host developer and package maintainer

Contents: what ships · the control panel statistics · the admin drive · edit and branch: truncate · replaying a tool call · the admin's run settings · for the package maintainer · full class names

An admin surface over the agent has two halves: a read-only control panel (usage, volume, active accounts, heavy
tools, top conversations) and a drive that lets an admin start, continue, edit and branch any account's conversation.
The package ships the reads, the value objects, the drive, the controller traits that serve them
(`AdminAgentControlPanelTrait`, `AdminAgentConversationsInspectTrait`, `AdminAgentConversationsDriveTrait`) and their
screens in `@mgamadeus/ddd-agents/admin`; the host writes one controller per trait with its prefix, tag and access hook,
and answers the hooks that name its own records. Mounting, access hooks, runtime settings, quality, schedules and the
skill catalog: `ddd-module-agents-specialist`, admin-views reference.

## What ships

| Ships | The host writes |
|---|---|
| the finders of the panel on `AIConversationsService` and `AIConversationMessagesService`, assembled by `AgentControlPanelStatisticsService` | the controller that uses `AdminAgentControlPanelTrait`, its access hook `throwForbiddenUnlessAgentControlPanelAllowed()` (refuses by default) |
| `AgentControlPanelStatistics` and its parts in the folder `Entities/Conversations/ControlPanel`; `GET /statistics`, `GET /statistics/toolResponseSamples`, `GET /spaces`, `GET /budgets` | the AI usage per bucket from its usage log (`findAIUsagePerBucket()`), the names of spaces and accounts, the budget caps (`findAgentBudgets()`) |
| `AIConversationAgentService::driveAdminConversation()` / `driveConversation()` with `AIConversationDriveScope::ADMIN`, served by `AdminAgentConversationsDriveTrait` | the controller and its hook `throwForbiddenUnlessAgentDriveAllowed()` |
| `AIConversationMessagesService::truncateFrom()` (`POST /{id}/truncate`) | the pages that mount the screens |
| the sent-payload view (`GET /{id}/messages/{messageId}/sentPayload` of `AdminAgentConversationsInspectTrait`) | its access hook `throwForbiddenUnlessAgentInspectAllowed()` ([debugging-a-turn](debugging-a-turn.md)) |

Statistics, spaces and budgets count one population: the conversations of the process's environment, evaluation runs
left out (`AgentConversationPopulation::ofCurrentEnvironment()`); the assembled answers are cached for 90 s
(`AgentAdminReadCacheService`). The statistics are cached per reader partition
(`AdminAgentControlPanelTrait::buildAgentControlPanelStatisticsReaderPartitionKey()`, default
`AgentControlPanelStatisticsService::buildReaderPartitionKey()`: `all` (`AgentControlPanelStatisticsService::READER_PARTITION_ALL`)
for the readers of other accounts' conversation details, else `account:<id>`): a host that filters the statistics further per reader returns its own partition there.

## The control panel statistics

`AgentControlPanelStatistics` is the payload of one panel for a range (`$rangeFrom`, `$rangeTo`) and a
`$granularity` (`GRANULARITY_DAY`, `GRANULARITY_WEEK`, a week keyed by its Monday):

| Part | Read with | Notes |
|---|---|---|
| `$conversationsPerBucket` | `AIConversationsService::findConversationCountsPerBucket($from, $to, $byWeek)` | conversations started; sub-agents left out |
| `$activeAccountsPerBucket` | `findActiveAccountCountsPerBucket()` | an account is active in a bucket when it sent at least one owner message; a week is a real distinct count |
| `$weeklyActiveAccounts`, `$monthlyActiveAccounts` | `countDistinctActiveAccounts($from, $to)` over 7 and 30 days up to `rangeTo` | |
| `$toolResponseStats` | `AIConversationMessagesService::findToolResponseStats($from, $to)` | per tool: calls and the sum, average and maximum of the result size — the tools whose results to shrink first |
| a drill-down of one tool | `findLargestToolResponseSamples($toolName, $from, $to, $limit)` | the largest results with message and conversation id |
| `$topConversations` | `AIConversationsService::findTopConversationStats($from, $to, $orderBy, $limit)` | per root conversation the whole tree's messages, tokens and cost; `$orderBy` is `totalCostInUSD`, `totalTokens` or `messageCount`; `title`, `accountId` and `agentSpaceId` only for conversations the reader may see in detail (below) |
| `$aiUsagePerBucket` | the host's `findAIUsagePerBucket()` hook of the trait, from its usage log | tokens and cost per bucket (`AgentAIUsagePerBucket`); empty by default, then the cost comes from the message rows |
| `$toolResponseDataAvailable` | the host sets it false when the tool finder throws | the tool-size reads need generated columns of the message table; a database without them throws |
| `$satisfactionCaptureAvailable` | stays false | no feedback capture exists yet |

**Other accounts' conversations in the top list.** Passing the control panel gate is not enough to see who had a
conversation and what it was about. `AgentControlPanelStatisticsService::isReaderOfOtherAccountsConversationDetails()`
(protected hook, default: `AgentAccountRightsService::isAuthenticatedAccountReaderOfAllAgentRows()`) decides: a reader
of all agent rows sees every title, account and space; any other reader keeps them only for the conversations the
conversation read rights let it read (`findConversationIdsReadableByReader()`, one id query through the host's
conversation repository) and its own; every other row keeps its figures (cost, tokens, messages) with `title`,
`accountId` and `agentSpaceId` null. A failing rights read keeps only the reader's own details (fail closed).
A host whose `isAccountReaderOfAllAgentRows()` is wide (true for every agent user) must override the hook with its oversight right, otherwise every agent user sees other accounts' titles again.

The per-bucket finders take `$excludedAccountId` and `$excludeTestUsers` to turn the fleet figures into customer
figures; test accounts are a join to the host's tables, returned by the host's subclass of the repository
(`buildTestAccountsExclusionSqlFilter()`, override point of `ddd-module-agents-specialist`).
`findEarliestConversationDate()` tells "no conversation in this period" from "the records do not reach back so far".
The reads are fleet-wide: the trait's access hook refuses by default, the host opens it for its oversight role.

## The admin drive

`AIConversationAgentService::driveAdminConversation($aiConversationId, $agentSpace, $message, …)` is
`driveConversation()` with `AIConversationDriveScope::ADMIN`. Compared with a customer drive (`CUSTOMER`):

| | ADMIN | CUSTOMER |
|---|---|---|
| runs as | the conversation's account, else `$runAsAccount` (a parameter of `driveConversation()` only; the `driveAdminConversation()` wrapper does not pass it), else the owner of the space (impersonated, restored in `finally`) | the authenticated account |
| reads | any account's conversation (rights lifted for the lookup) | its own, by the read rights |
| budget | may lift the check (`$budgetBypass`), stored on the conversation so the worker honours it | always enforced |
| model | any agent-eligible model | only the customer-selectable list, besides the `preferredModelName` of the conversation's purpose (applied without the list) |
| truncate / branch | `$truncateFromIndex` | ignored |
| sync or async | synchronous on an `IDLE` root; forced async when the conversation is not idle or is a sub-agent | always async |
| owner device | `OwnerDevice::adminConsole()` (stored on the row) and the admin stamp (execution state of the turn, never stored since 3.28.0); since 3.27.0 NOT marked as written by the platform (`AIConversationAgentService::marksAdminConsoleRowsAsWrittenByPlatform()`, false): the message orders and consents, names SEND_BY_RULE recipients and confirms a waiting step by a typed yes like the customer's own | the owner's device |

The synchronous admin turn opens its own `ENVELOPE_AI_CONVERSATION_TURN` envelope and dispatches compaction instead
of running it inline. `$compactionSettings` and `$contextRetentionSettings` let an admin start force low thresholds or
full request snapshots on a fresh conversation; on a continue the stored skill-loading strategy stays.
`$supportOverride` lets an admin's conversation run for a space whose automation is not eligible — audited, never
inherited by a customer's sub-agents. A host's start route passes the space and the first message; its continue route
passes the id.

The owner row of an admin drive (and of a customer drive under an admin login or impersonation) is stamped with the
admin's account id, so a tool of the turn can tell the admin's input from the owner's
(`AgentToolCallProvenance::isCausedByAdmin()`; `ddd-module-agents-tools-specialist` ›
call-context-and-agent-space-defaults.md, "Was the call caused by an admin?").

## Edit and branch: truncate

`AIConversationMessagesService::truncateFrom($conversation, $fromIndex)` marks every row from `$fromIndex` on as
truncated (`truncatedAt`) under the message-index lock, and every sub-agent conversation those rows spawned, through
every level. No message is deleted; every read leaves truncated rows out. In the same transaction it drops what was built
from the pruned rows: the compaction nodes that reach into them, the display summary that covers them, the task plans
of the pruned turns (`ddd-module-agents-context-specialist` › context-reduction.md, section 7b). Memories stay; a host
undoes them with `AgentMemoryStoreService::undoMemoriesOfTruncatedMessages()` after the truncate
(memories-and-standing-directives.md, "Undo after a truncation"). The admin drive with `$truncateFromIndex`
truncates, reloads the compaction cover and the tail without the registry cache, then appends the new owner message and
drives — "edit this message" is a truncate from its index plus a new message;
"delete from here" is the truncate alone. The truncate is one set-based `UPDATE` per conversation, not an entity
update, so it needs no switch. Every entity read of the message repository filters `truncatedAt IS NULL` (also with
the rights off); a host's inspector that must show truncated rows sets `DBAIConversationMessage::$includeTruncated`
to true for its read and back in a `finally` (the worker state resetter clears it for every job). The metrics and the
integrity report treat truncated rows as gone or mark them.

## Replaying a tool call

`POST /{aiConversationId}/toolCalls/{messageId}/replay` (`AgentToolCallReplayService::replayReadOnlyToolCall()`) runs a
stored tool call once more to show what the tool answers now. Only a read: the effect stored with the call and the
effect the tool declares today must both be READ (`isReplayable()`). It runs as the conversation's account, under that
account's rights, with the skills loaded at the call, inside the request; nothing is written to the conversation, but
what the tool books (a search fee) is booked.

## The admin's run settings

The switches an admin sets on one conversation (decision sites off or on, reasoning effort, wire API, …) are a
`RunSettingsOverride` applied by `AIConversationsService::applyAdminRunSettingsOverride()`, each stamped with who set
it and when; `driveConversation()` accepts one with the drive. What each switch does: the decision sites of
`ddd-module-agents-decisions-and-guards-specialist`, the wire settings of `ddd-module-agents-context-specialist`.

## For the package maintainer

- The panel finders are raw SQL over the package's tables; a figure that needs a host table goes through an
  `AgentApplicationSqlFilter` the host's repository returns, never a host table name in the package.
- A new admin-only option of the drive is gated on the ADMIN scope or an admin session
  (`AuthService::isCurrentSessionAdmin()`) and is stored on the conversation when the worker must honour it.
- The docblocks of `DBAIConversationMessage::$includeTruncated` and of its read filter still say the truncate sets the
  flag while it writes the marker; the truncate writes by one `UPDATE` and never sets it. Only a host's own read sets
  it today.

## Full class names

The classes this reference names, with their namespace (for the `use` lines of a host's code):
`DDD\Domain\AI\Services\Conversations\AIConversationAgentService` ·
`DDD\Domain\AI\Entities\Conversations\AIConversationDriveScope` ·
`DDD\Domain\AI\Services\Conversations\AIConversationMessagesService` ·
`DDD\Domain\AI\Services\Conversations\AIConversationsService` ·
`DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentAIUsagePerBucket` ·
`DDD\Domain\AI\Entities\Conversations\Scopes\AgentApplicationSqlFilter` ·
`DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelStatistics` ·
`DDD\Infrastructure\Services\AuthService` · `DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice` ·
`DDD\Domain\AI\Entities\Conversations\Messages\RunSettingsOverride` ·
`DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage` ·
`DDD\Presentation\Api\Admin\ControlPanel\AdminAgentControlPanelTrait` ·
`DDD\Domain\AI\Services\Conversations\ControlPanel\AgentControlPanelStatisticsService` ·
`DDD\Domain\AI\Services\Conversations\Trace\AgentToolCallReplayService`
