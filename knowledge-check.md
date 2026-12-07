# Knowledge check 0.26.0

Version: 0.26.0
Since: v0.25.0

Minor, not a patch: ten new widget wire names, two canvas kinds, three answer classes, four new calendar tools and
`showConnections`, a new route (`GET …/{aiConversationId}/connections`) and new contract fields. No schema change
(the step preview is stored inside the existing `AgentStepConfirmations.targetText` JSON column).

## Changelog entries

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

Pending: to be done by another session before the tag (diff `v0.25.0..HEAD`, the host developer's reading of the
widgets and connections references and the changelog, trigger questions, findings).
