// `@mgamadeus/ddd-agents/admin/chat-widgets` — the chat widgets of the admin views that need the host's api and words,
// and the functions that register them in the chat's widget registry: today the approval of a scheduled task's order
// (`ScheduleOrderApproval`, `registerScheduleOrderApprovalWidget`). It loads the chat's widget registry (and with it the
// package's widgets), so a host imports it only where it sets up the chat, in the browser; `./admin` imports nothing of
// it and stays loadable on the server. Like `./admin` it loads the optional peers `@mgamadeus/ddd-admin-ui`,
// `@mgamadeus/ddd-web` and `lucide-react` (`boundary.json`).
export {
  createScheduleOrderApprovalConversationWidget,
  parseScheduleOrderApprovalPayload,
  SCHEDULE_ORDER_APPROVAL_WIDGET_TYPE,
  type ScheduleOrderApprovalPayload,
  type ScheduleOrderApprovalWidgetOptions,
} from "../admin-chat-widgets/ScheduleOrderApprovalConversationWidget";
export {
  registerScheduleOrderApprovalWidget,
  type RegisterScheduleOrderApprovalWidgetOptions,
} from "../admin-chat-widgets/registerScheduleOrderApprovalWidget";
// The hits of a `findFiles` call (`FileSearchResults`) with its canvas; rows and tiles of `@mgamadeus/ddd-admin-ui/search-hit`.
export {
  createFileSearchResultsCanvasBody,
  createFileSearchResultsConversationWidget,
  type FileSearchResultsWidgetOptions,
} from "../admin-chat-widgets/FileSearchResultsConversationWidget";
export {
  FILE_SEARCH_PICTURE_TILES,
  FILE_SEARCH_RESULTS_CANVAS_ID,
  FILE_SEARCH_RESULTS_WIDGET_TYPE,
  FILE_SEARCH_TOP_ROWS,
  fileSearchResultsFormOf,
  type FileSearchResultsForm,
  type FileSearchResultsPayload,
  parseFileSearchResultsPayload,
} from "../admin-chat-widgets/file-search-results";
export {
  registerFileSearchResultsWidget,
  type RegisterFileSearchResultsWidgetOptions,
} from "../admin-chat-widgets/registerFileSearchResultsWidget";
