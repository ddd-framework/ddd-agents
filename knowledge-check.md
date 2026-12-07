# Knowledge check 0.26.0

Version: 0.26.0
Since: v0.25.0

Minor, not a patch: ten new widget wire names, two canvas kinds, three answer classes, four new calendar tools and
`showConnections`, a new route (`GET …/{aiConversationId}/connections`) and new contract fields. No schema change
(the step preview is stored inside the existing `AgentStepConfirmations.targetText` JSON column).

## Changelog entries

- **Fixed: the calendar and contact widgets' links and labels.** — widget docs `CalendarAgendaConversationWidget.md`, `ContactCardConversationWidget.md` (links through `AgentsLink`, https only)
- **Fixed: a step preview written while `targetText` was not loaded keeps the stored target line.** — `ddd-module-agents-specialist` references/tables-and-persisted-names.md (the preview merged into the stored `targetText`)
- **Added: proposal widgets (a stored step shown as a typed proposal).** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md; `ddd-module-agents-tools-specialist` references/agent-connections.md
- **Added: typed step previews.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md; `ddd-module-agents-tools-specialist` references/agent-connections.md; `ddd-module-agents-specialist` references/tables-and-persisted-names.md (the preview inside `targetText`, no column)
- **Added: the drive change preview (`DRIVE_ITEM_CHANGE`).** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md; tools references/agent-files-and-connected-drives.md
- **Added: the Run button names the step.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md
- **Added: preview fixtures serve a stored step.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md
- **Added: `CanvasWidgetSwitch` passes `translateTitle`** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md
- **Changed (build): `pnpm typecheck` types every source file** — CHANGELOG.md only (build of the package, no host knowledge)
- **Added: English plurals for counted texts.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md (counted texts, `readEnglishDefaultText`)
- **Added: connection snapshot widgets base.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md
- **Added: `ConnectionPicker`.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md; `ddd-module-agents-tools-specialist` references/agent-connections.md
- **Added: `ConnectionStatus`.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md; `ddd-module-agents-tools-specialist` references/agent-connections.md; `ddd-module-agents-specialist` references/host-duties.md
- **Added: the mail widgets.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md; `ddd-module-agents-tools-specialist` references/agent-connections.md; skill file config/app/AI/Skills/Agent/Connections/Mail.md
- **Changed: `MailDraftPreview` is the send step's proposal.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md; `ddd-module-agents-tools-specialist` references/agent-connections.md
- **Added: mail adapter fields.** — `ddd-module-agents-tools-specialist` references/agent-connections.md
- **Added: the contact widgets.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md; `ddd-module-agents-tools-specialist` references/agent-connections.md; skill file Contacts.md
- **Added: calendar tools `listAgenda`, `findFreeSlots`, `updateCalendarEvent`, `cancelCalendarEvent`.** — `ddd-module-agents-tools-specialist` references/agent-connections.md; skill file Calendar.md
- **Added: the calendar widgets.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md; skill file Calendar.md
- **Added: the calendar extras.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md
- **Changed: `ExtendConnectionPermission` shows the level ladder.** — `ddd-module-agents-widgets-specialist` references/widget-classes-and-wire-names.md
- **Changed: the Google and Slack marks** — CHANGELOG.md (internal move of the web marks; the admin exports are unchanged)
- **Changed (internal): adapters by capability.** — `ddd-module-agents-tools-specialist` references/agent-connections.md
- **Fixed: activity lines narrate on a cache without locks.** — CHANGELOG.md (protected `acquireNarratorLock()`; behaviour as documented: a cache without locks narrates without the lock)
- **Fixed: the per-turn caps of Agent.UI count.** — CHANGELOG.md (no documented behaviour changed; the caps now hold as documented)
- **Host steps (adoption).** — `ddd-module-agents-specialist` references/host-duties.md; CHANGELOG.md

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIConversationConnectionsGetRequestDto` | src/Presentation/Api/Agents/Conversations/Dtos/Connections/AIConversationConnectionsGetRequestDto.php | left out: *RequestDto |
| `AIConversationConnectionsGetResponseDto` | src/Presentation/Api/Agents/Conversations/Dtos/Connections/AIConversationConnectionsGetResponseDto.php | left out: *ResponseDto |
| `AgentConnectionCalendarAgendaRequestDto` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionCalendarAgendaRequestDto.php | left out: *RequestDto |
| `AgentConnectionCalendarAttendee` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionCalendarAttendee.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionCalendarAttendees` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionCalendarAttendees.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionCalendarEventCancelRequestDto` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionCalendarEventCancelRequestDto.php | left out: *RequestDto |
| `AgentConnectionCalendarEventUpdateRequestDto` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionCalendarEventUpdateRequestDto.php | left out: *RequestDto |
| `AgentConnectionCalendarFreeSlot` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionCalendarFreeSlot.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionCalendarFreeSlotQuery` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionCalendarFreeSlotQuery.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionCalendarFreeSlots` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionCalendarFreeSlots.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionCalendarFreeSlotsMcpResponseDto` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionCalendarFreeSlotsMcpResponseDto.php | left out: *ResponseDto |
| `AgentConnectionCalendarFreeSlotsRequestDto` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionCalendarFreeSlotsRequestDto.php | left out: *RequestDto |
| `AgentConnectionCalendarFreeSlotsService` | src/Domain/AI/Services/Connections/AgentConnectionCalendarFreeSlotsService.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionChoiceRequiredException` | src/Domain/AI/Exceptions/Connections/AgentConnectionChoiceRequiredException.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailAttachment` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailAttachment.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionMailAttachments` | src/Domain/AI/Entities/Connections/Adapters/AgentConnectionMailAttachments.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentConnectionStatusView` | src/Domain/AI/Entities/Connections/AgentConnectionStatusView.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `AgentConnectionStatusViews` | src/Domain/AI/Entities/Connections/AgentConnectionStatusViews.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `AgentConnectionsShowMcpResponseDto` | src/Presentation/Mcp/Client/Connections/Dtos/AgentConnectionsShowMcpResponseDto.php | left out: *ResponseDto |
| `AgentConversationConnectionsTrait` | src/Presentation/Api/Agents/Conversations/Controller/AgentConversationConnectionsTrait.php | .claude/skills/ddd-module-agents-specialist/references/host-duties.md |
| `AgentStepPreview` | src/Domain/AI/Entities/Conversations/StepConfirmations/AgentStepPreview.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `AgentsConnectionReconnectTarget` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `CalendarAgendaConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/CalendarAgendaConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `CalendarEventProposalConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/CalendarEventProposalConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `CalendarFreeSlotsConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/CalendarFreeSlotsConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `CalendarSlotPick` | src/Domain/AI/Entities/Conversations/Widgets/CalendarSlotPick.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `CapabilityMark` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `CapabilityMarkProps` | web/public-api.json | left out: *Props |
| `ConnectionChip` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ConnectionChipProps` | web/public-api.json | left out: *Props |
| `ConnectionPick` | src/Domain/AI/Entities/Conversations/Widgets/ConnectionPick.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ConnectionPickerConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/ConnectionPickerConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ConnectionSnapshotConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/ConnectionSnapshotConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ConnectionStatusConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/ConnectionStatusConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ContactCardConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/ContactCardConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ContactChangeProposalConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/ContactChangeProposalConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ContactsListConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/ContactsListConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ConversationConnectionCapabilityLevel` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ConversationConnectionStatus` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `ConversationStepPreview` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `FakeCalendarAgentConnectionAdapterTrait` | src/Domain/AI/Traits/Connections/FakeCalendarAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `FakeContactsAgentConnectionAdapterTrait` | src/Domain/AI/Traits/Connections/FakeContactsAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `FakeMailAgentConnectionAdapterTrait` | src/Domain/AI/Traits/Connections/FakeMailAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `GoogleCalendarAgentConnectionAdapterTrait` | src/Domain/AI/Traits/Connections/GoogleCalendarAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `GoogleContactsAgentConnectionAdapterTrait` | src/Domain/AI/Traits/Connections/GoogleContactsAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `GoogleMailAgentConnectionAdapterTrait` | src/Domain/AI/Traits/Connections/GoogleMailAgentConnectionAdapterTrait.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `ImapFetchResponseParser` | src/Domain/AI/Services/Connections/Adapters/Imap/ImapFetchResponseParser.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `MailMessagesConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/MailMessagesConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `MailMessagesPick` | src/Domain/AI/Entities/Conversations/Widgets/MailMessagesPick.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `MailThreadConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/MailThreadConversationWidget.php | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `SnapshotAsOf` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `SnapshotAsOfProps` | web/public-api.json | left out: *Props |
| `SnapshotBody` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `SnapshotBodyProps` | web/public-api.json | left out: *Props |
| `SnapshotConnectionState` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `SnapshotReconnectNotice` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `SnapshotReconnectNoticeProps` | web/public-api.json | left out: *Props |
| `StepPreviewBodyProps` | web/public-api.json | left out: *Props |
| `StepPreviewHeader` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `StepPreviewHeaderReader` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `StepPreviewRunAction` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `StepPreviewRunActionReader` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `StepProposalBinding` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `StepProposalConversationWidget` | src/Domain/AI/Entities/Conversations/Widgets/StepProposalConversationWidget.php | .claude/skills/ddd-module-agents-tools-specialist/references/agent-connections.md |
| `StepProposalShell` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `StepProposalShellProps` | web/public-api.json | left out: *Props |
| `WireConnectionCapabilityLevel` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `WireConnectionStatusView` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `WireConversationConnectionsResponse` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `WireStepPreview` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `canOpenConnectionSettings` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `canReconnectConnection` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `findStepPreviewBody` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `findStepPreviewHeader` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `findStepPreviewRunAction` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `mapWireConversationConnections` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `mapWireStepPreview` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `openConnectionSettings` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/host-duties.md |
| `parseStepProposalBinding` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `readBlockFields` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `readEnglishDefaultText` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `reconnectConnection` | web/public-api.json | .claude/skills/ddd-module-agents-specialist/references/host-duties.md |
| `registerStepPreviewBody` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `registerStepPreviewHeader` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `registerStepPreviewRunAction` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |
| `useSnapshotConnection` | web/public-api.json | .claude/skills/ddd-module-agents-widgets-specialist/references/widget-classes-and-wire-names.md |

Left out with a reason: the request and response DTOs of the new route and tools (coverage exceptions `*RequestDto`, `*ResponseDto`), the props types of the documented web components (`*Props`). The test doubles (`InMemoryAgentStepConfirmationsService`, `TestStepProposalConversationWidget`, the recording and Google test adapters) live in `tests/Support/Connections/`. No config key, console command or server message is new; the web i18n keys are in `web/src/i18n-keys.json`. `web/public-api.json` now also declares the exports the patch left undeclared (`readEnglishDefaultText`, `SnapshotBody`, `SnapshotReconnectNotice`, `useSnapshotConnection`, `findStepPreviewHeader`, `registerStepPreviewHeader` and their types).

## Knowledge pass (a fresh session, not the one that built the change)

- Version 0.26.0, since v0.25.0 (commits `2c6c4233`, `b387bfa0`, `6b74d27c`). Read: `git diff v0.25.0..HEAD` with focus
  on the outward calendar writes, the step binding of the proposals, the untrusted texts, the preview inside
  `targetText`, the public-repository rule and the host steps; then the changelog, the tools reference
  agent-connections.md, the widgets reference widget-classes-and-wire-names.md and `web/README.md` as the host
  developer reads them.
- Checks run: `vendor/bin/phpunit` green (9592 tests, 342 skipped); web `pnpm typecheck` green, vitest green (299 files,
  2671 tests), `node scripts/i18n-keys.mjs --check` fresh (2351 keys); the integration test of the preview storage
  (`AgentStepConfirmationPreviewDatabaseTest`) green on MariaDB and PostgreSQL; `ddd-knowledge-check release --since
  v0.25.0` reports only the version of `composer.json` (0.25.0 until the release). The 7 failing integration tests of
  the control panel statistics, the purposed runs and the decision statistics (eval conversations counted) fail the
  same way on a v0.25.0 checkout against the same vendor, on both engines: not caused by this release.
- Verified against the code: `updateCalendarEvent` and `cancelCalendarEvent` go through `runOutwardStep()`; a cancel is
  a removal (`AgentConnectionPermission::REMOVING_OPERATIONS`), never covered by a rule or an order, so it always waits
  for a yes. A proposal is bound to the stored step (`buildStepWidget()` → `bindToStep()` with the stored hash);
  `execute()` takes the arguments from the stored row and checks the hash over tool and arguments, so a client cannot
  run another step than the one stored. The step's target key is the operation's content hash, which carries the
  event's etag: a click on an event changed since is asked anew. The update patches under `If-Match`. Mail, thread,
  agenda and contact reads are marked `MCPToolReturnsUntrustedContent`; the new widgets render foreign text through
  `escapePlainTextForText` / `ModelText`, links only after a scheme check. No query or filter reads `targetText`
  (all readers go through the entity; status writes are partial or DQL and leave the column). No application names,
  internal ids, people or local paths in the diff (fixtures use `example.*` domains).
- Read as the host developer: missing were that a host's own `CalendarAgentConnectionAdapter` must implement the three
  new methods (breaking for an implementer), that a cancel checks no etag (an approved request cancels the event as it
  is then), the client port `getConversationConnections` and the environment hooks `reconnectConnection` /
  `openConnectionSettings` in `web/README.md`, the step `preview` of the step-confirmation port, the English plurals
  (`defaultTextOther`, `readEnglishDefaultText`) in the texts section, and the two package canvas kinds. Added.
- Skills new or updated, their `description` triggers: no description changed (the widgets and tools skills are at
  their limit); the widgets skill got a routing row (proposals, step previews, the connection widgets,
  `ConnectionStatus` with `reconnectConnection`) to "The package's own widgets".
- References and READMEs updated in this pass: CHANGELOG.md (`## Unreleased`: the cancel without etag; host steps 6, a
  calendar adapter of the host's own, and 7, a client binding of the host's own); tools references/agent-connections.md
  ("Calendar tools and widgets": the cancel and the etag, the adapter methods); widgets SKILL.md (routing row);
  `web/README.md` (port table row and "Live connection state", the step `preview` and the bound proposals, the
  English plurals, `reconnectConnection` / `openConnectionSettings`, the canvas kinds `mailThread` / `calendarAgenda`).
- Stale knowledge removed: none found.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "How do I show my own tool's step as a typed proposal instead of the two lines?" -> ddd-module-agents-widgets-specialist
    -> references/widget-classes-and-wire-names.md (`StepProposalConversationWidget`, `StepProposalShell`).
  - "Can the agent move or cancel a meeting, and who confirms it?" -> ddd-module-agents-tools-specialist ->
    references/agent-connections.md ("Calendar tools and widgets").
  - "Our own calendar adapter no longer compiles after the update." -> ddd-module-agents-tools-specialist ->
    references/agent-connections.md (the three adapter methods); CHANGELOG.md host step 6.
  - "The ConnectionStatus widget shows no Reconnect button." -> ddd-module-agents-widgets-specialist ->
    references/widget-classes-and-wire-names.md; `web/README.md` (`reconnectConnection`, `getConversationConnections`).
  - "Where is the drive change preview stored, and do we need a migration?" -> ddd-module-agents-specialist ->
    references/tables-and-persisted-names.md (inside `targetText`, no column).
- Findings for the code, none blocking — fixed after the pass (same release, before the tag):
  - `cancelCalendarEvent()` of the Google adapter deleted without `If-Match`: it now deletes under the etag the step was
    approved on (`deleteGoogleEventIfUnchanged()`); a 412 refuses with `CalendarAgentConnectionAdapter::EVENT_CHANGED_SINCE_READ`.
    The adapter method takes the event (`cancelCalendarEvent(AgentConnectionCalendarEvent)`); the fake adapter checks the
    etag the same way. Tests: `GoogleCalendarEtagPatchTest` (run against google/apiclient), `CalendarToolsTest`.
  - `updateCalendarEvent` and `cancelCalendarEvent` are marked `MCPToolReturnsUntrustedContent`; their own refusal
    marks a quoted title, the adapters name the event by id, and the owner-confirmation refusal of a tool that returns
    untrusted content carries the reading rule in its platform note. Tests: `CalendarToolsTest`,
    `MCPToolExecutorWriteAfterUntrustedReadTest`.
  - `readSafeWebLink()` of the calendar widgets accepts https only; the calendar and contact links render through
    `AgentsLink` (`onNavigate`, else a new tab with `noopener noreferrer`). Tests: the CalendarAgenda and ContactCard specs.
  - `ContactCardDetails.tsx` escapes the label names with `escapePlainTextForText`. Test: the ContactCard spec.
  - `DBAgentStepConfirmation::mapToRepository()` merges a preview written without a loaded `targetText` into the stored
    column; `updatePartialIgnoringRights('preview')` writes `targetText`. Tests: `AgentStepConfirmationPreviewStorageTest`,
    `AgentStepConfirmationPreviewDatabaseTest` (MariaDB and PostgreSQL).
  - Docs updated with them: CHANGELOG.md (`## Unreleased`, the calendar entry and host step 6), tools
    references/agent-connections.md ("Calendar tools and widgets"), the two widget docs, references/tables-and-persisted-names.md.
