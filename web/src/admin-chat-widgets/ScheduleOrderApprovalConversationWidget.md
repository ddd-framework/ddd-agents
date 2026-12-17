---
name: ScheduleOrderApproval
emitter: tool
registeredBy: registerScheduleOrderApprovalWidget
summary: The approval of a scheduled task: what it does, when, and what its runs may do without asking — approve, change or discard.
description: Opt-in widget of `@mgamadeus/ddd-agents/admin/chat-widgets`: it renders only in a host that calls `registerScheduleOrderApprovalWidget()` with its `createAgentSchedulesApi(…)` and words. Written by the task tools after they stored or changed a draft (never by the model). The block carries only the schedule id and the draft hash; the widget reads what it shows from the stored draft (`GET …/schedules/{scheduleId}/draft`) and approves with the hash it was given (`POST …/schedules/{scheduleId}/approve`) — a draft that changed since is refused and shown anew. Buttons: Approve, Change (the owner says what to change in the chat), Discard (deletes the schedule). A task runs only once approved here.
---

# ScheduleOrderApprovalConversationWidget

## Description
The order of a scheduled task as stored: the rhythm, the run purpose, the permissions its runs have without asking,
in the host's words. Without the registration every new task waits in `PENDING_APPROVAL` with no way to approve it
from the chat.

## Data structure
```ts
interface ScheduleOrderApprovalPayload {
  scheduleId: number;  // the scheduled task
  draftHash: string;   // the hash of the draft shown; the approval sends it back
}
```

## Test ids
`schedule-order-approval-widget` (root).
