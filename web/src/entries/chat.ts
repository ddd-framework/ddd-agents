// `@mgamadeus/ddd-agents/chat` — the agent chat: the default chat (`AgentChat`), the controller behind it, the chat
// store with its hooks, the default slot components, the conversation view and the chat-bound widget provider.
export { AgentChat, type AgentChatProps } from "../chat/AgentChat/AgentChat";
export {
  AgentChatController,
  type AgentChatActivityHistoryProps,
  type AgentChatAssistantAvatarProps,
  type AgentChatActivityProps,
  type AgentChatComposerHandle,
  type AgentChatControllerProps,
  type AgentChatSendModelSource,
  type AgentChatStartOptimisationGoalsSource,
  type AgentChatTurnTraceProps,
} from "../chat/controller/AgentChatController";
// The turns of a conversation as the chat delimits them: which message can start a turn, which turn is in flight and
// which owner messages wait behind it.
export { findTurnsInFlight, isTurnInitiatorMessage, type TurnsInFlight } from "../chat/controller/turn-initiators";
// The trace of a turn: `ConversationTurnTrace` (the ready-made `TurnTrace` slot over the client's `getTurnTraces`) and
// the blocks it is made of: step rows, terminal and file blocks, sub-agent groups, the status line of a running turn.
export * from "../chat/trace";
// The conversation client of the chat around (the `client` of `AgentChat` or the one `AgentsProvider` mounted).
export {
  useAgentsConversationClient,
  useOptionalAgentsConversationClient,
} from "../client/AgentsConversationClientContext";
export {
  AgentChatActivityIndicator,
  type AgentChatActivityIndicatorProps,
} from "../chat/AgentChatActivityIndicator/AgentChatActivityIndicator";
export { AgentChatActivityStack, ACTIVITY_STACK_VISIBLE_LINES } from "../chat/AgentChatActivityStack/AgentChatActivityStack";
export {
  AgentChatActivityDots,
  type AgentChatActivityDotsProps,
  type AgentChatActivityDotsVariant,
} from "../chat/AgentChatActivityDots/AgentChatActivityDots";
export { AgentChatActivityHistory } from "../chat/AgentChatActivityHistory/AgentChatActivityHistory";
export { ConversationClosedBar, type ConversationClosedBarProps } from "../chat/ConversationClosedBar/ConversationClosedBar";
// The agent's input always open at the bottom of every page (mascot, scroll shrink, phone band), the bottom-bar contract
// it shares with a host shell's phone bottom bar, and the hook of a page that pins a bottom bar of its own.
export {
  AgentComposerBar,
  type AgentComposerBarFirstVisitHint,
  type AgentComposerBarForm,
  type AgentComposerBarInputProps,
  type AgentComposerBarProps,
  type AgentComposerBarState,
} from "../chat/AgentComposerBar/AgentComposerBar";
export {
  AGENT_COMPOSER_BAR_PAGE_EDGE_PX,
  AGENT_COMPOSER_BAR_REST_DELAY_MS,
  AGENT_COMPOSER_BAR_SCROLL_THRESHOLD_PX,
  useAgentComposerBarScrollCompact,
  type AgentComposerBarScrollContainer,
} from "../chat/AgentComposerBar/use-agent-composer-bar-compact";
export {
  AGENTS_COMPOSER_FOCUS_WAIT_MS,
  AGENTS_COMPOSER_INPUT_ATTRIBUTE,
  agentComposerBarShortcutLabel,
  focusAgentsComposerInput,
  isAgentComposerBarShortcut,
} from "../chat/AgentComposerBar/agent-composer-bar-shortcut";
export {
  AGENT_COMPOSER_BAR_FIRST_VISIT_HINT_STORAGE_KEY,
  useAgentComposerBarFirstVisitHint,
} from "../chat/AgentComposerBar/first-visit-hint";
export {
  AGENTS_COMPOSER_BAR_PAGE_LIFT_PROPERTY,
  AGENTS_PAGE_BOTTOM_BAR_ATTRIBUTE,
  useAgentComposerBarPageBottomBar,
  type AgentComposerBarPageBottomBarMode,
} from "../chat/AgentComposerBar/page-bottom-bar";
export {
  AGENT_MODAL_OPEN_CLASS_NAME,
  DDD_BOTTOM_BAR_ATTRIBUTE,
  DDD_BOTTOM_BAR_COMPOSER_FOCUS_EVENT,
  DDD_BOTTOM_BAR_CONTRACT_PROPERTIES,
  DDD_BOTTOM_BAR_LIFT_PROPERTY,
  DDD_BOTTOM_BAR_MENU_WIDTH_PROPERTY,
  DDD_BOTTOM_BAR_STATE_COMPOSER,
  DDD_BOTTOM_BAR_STATE_OTHER,
  DDD_BOTTOM_BAR_STATE_REST,
  DDD_COMPOSER_BAND_HEIGHT_PROPERTY,
  DDD_CONTENT_INSET_LEFT_PROPERTY,
  DDD_KEYBOARD_INSET_PROPERTY,
  DDD_SHELL_CHROME_LAYER_PROPERTY,
  markDddBottomBarComposerFocus,
  readDddBottomBarState,
  type DddBottomBarComposerFocusDetail,
  type DddBottomBarState,
} from "../chat/AgentComposerBar/ddd-bottom-bar-contract";
export * from "../chat/store";
export { useAgentsConversationRunStatus } from "../chat/controller/use-conversation-live-updates";
export {
  useConversationMessageSearch,
  useConversationsSearch,
  type ConversationMessageSearchState,
  type ConversationsSearchState,
  type UseConversationsSearchOptions,
} from "../chat/controller/use-conversation-search";
export { deriveAgentActivity, type AgentActivity } from "../chat/controller/derive-agent-activity";
export type { ActivityTicker, ActivityTickerTurn } from "../chat/controller/use-activity-ticker";
export type { ChatScrollTarget } from "../chat/controller/chat-scroll-target";
export type { ChatMessage } from "../chat/chat-message";
export type { ChatAssistantCategory, ChatAssistantIdentity, ChatAssistantOpening } from "../chat/chat-assistant-identity";
export type { SendMessageHandler, SendMessageOptions } from "../chat/conversation-send-message";
export { ConversationView, type ConversationViewProps } from "../chat/ConversationView";
export { ConversationErrorWidget, type ConversationErrorWidgetProps } from "../chat/ConversationErrorWidget/ConversationErrorWidget";
/** @deprecated Renamed to `ConversationErrorWidget` (and `ConversationErrorWidgetProps`). */
export {
  ConversationErrorWidget as ConversationErrorCard,
  type ConversationErrorWidgetProps as ConversationErrorCardProps,
} from "../chat/ConversationErrorWidget/ConversationErrorWidget";
export { ConversationMessageInputAttachmentsErrorBox } from "../chat/ConversationMessageInput/ConversationMessageInputAttachments/ConversationMessageInputAttachmentsErrorBox";
export { ConversationMessageInputAttachmentsPreviewStrip } from "../chat/ConversationMessageInput/ConversationMessageInputAttachments/ConversationMessageInputAttachmentsPreviewStrip";
export { normalizeServerMessageToMarkdown } from "../chat/normalize-server-message-to-markdown";
// The SIGNAL sources an app's own message rows read: the phone call's started / ended markers and every source that
// owes no work (never makes a failed run retryable).
export {
  PHONE_CALL_LIFECYCLE_SIGNAL_SOURCES,
  SIGNAL_SOURCES_THAT_OWE_NO_WORK,
  isSignalSourceThatOwesNoWork,
  registerSignalSourcesThatOweNoWork,
} from "../chat/last-wire-message-is-unanswered-user-message";
// The widget provider bound to the chat store (the chat-free callbacks are in `./renderer`), the canvas restore and the
// mount of a widget a page opens (`?agentWidget=`) with its feature gate and error boundary.
export { ConversationWidgetProvider, type ConversationWidgetProviderProps } from "../renderer/ConversationWidgetContext";
export { CanvasRestoreOnMount, type CanvasRestoreOnMountProps } from "../renderer/canvas/CanvasRestoreOnMount";
export {
  ConversationDeepLinkedWidget,
  type ConversationDeepLinkedWidgetProps,
} from "../renderer/ConversationDeepLinkedWidget";
// The building blocks a host composes its own chat surface from: the canvas pane, the message list, the message rows,
// the input with its attachment shapes, and the activity ticker an app's own activity face paces itself by.
export { CanvasPane } from "../chat/CanvasPane/CanvasPane";
export {
  ConversationMessageList,
  findUnansweredWidgetMessageId,
} from "../chat/ConversationMessageList/ConversationMessageList";
// When what was written: the time marks of a message list and their words in the owner's locale and time zone.
export {
  buildMessageTimeMarks,
  createMessageTimeFormat,
  formatCallLength,
  MESSAGE_TIME_PAUSE_MS,
  type MessageTimeFormat,
  type MessageTimeMarks,
  type MessageTimesMode,
  useMessageTimeFormat,
} from "../chat/ConversationMessageList/message-times";
export {
  ConversationMessageUser,
  type ConversationMessageUserProps,
  type ConversationMessageUserTheme,
} from "../chat/ConversationMessage/ConversationMessageUser/ConversationMessageUser";
export {
  ConversationMessageWidgets,
  type ConversationMessageWidgetsProps,
} from "../chat/ConversationMessage/ConversationMessageWidgets/ConversationMessageWidgets";
export {
  ConversationMessageSystem,
  type ConversationMessageSystemProps,
} from "../chat/ConversationMessage/ConversationMessageSystem/ConversationMessageSystem";
export {
  ConversationMessageInput,
  MAX_MESSAGE_LENGTH,
  type ConversationMessageInputHandle,
  type ConversationMessageInputProps,
} from "../chat/ConversationMessageInput/ConversationMessageInput";
export type { PastedFiles } from "../chat/ConversationMessageInput/pasted-files";
// The composer's suggestions (slash commands, mentions): the host's trigger and entries, the package's list.
export type {
  ComposerDraft,
  ComposerSuggestion,
  ComposerSuggestionProvider,
  ComposerSuggestionRenderState,
  ComposerTextRange,
  SuggestionQuery,
} from "../chat/ConversationMessageInput/composer-suggestions";
export {
  ConversationMessageInputAttachmentPreviewWidget,
  type ConversationMessageInputAttachmentPreview,
  type ConversationMessageInputAttachmentPreviewWidgetProps,
  type ConversationMessageInputAttachmentUploadStatus,
} from "../chat/ConversationMessageInput/ConversationMessageInputAttachments/ConversationMessageInputAttachmentPreviewWidget";
export type { AssistantServerMessagePayload } from "../chat/normalize-server-message-to-markdown";
export { useActivityTicker, SUCCESS_BEAT_MS } from "../chat/controller/use-activity-ticker";
export {
  type AgentChatActivityTiming,
  type ResolvedAgentChatActivityTiming,
  DEFAULT_AGENT_CHAT_ACTIVITY_TIMING,
  resolveAgentChatActivityTiming,
} from "../chat/controller/chat-activity-timing";
export { formatElapsedClock, isStepStillRunning, type ActivityTickerLine } from "../chat/controller/activity-ticker";
// The chat-window parts a host binds around the chat instead of its own copies: the model picker, the context fill of
// the composer, the side pane with its tabs, the panel at the start of the window, the attach button with drop and
// paste, and the debug gate they share (`canSeeAgentDebugParts`, default: the trace view policy allows DEBUG). The
// compact trace view menu (`TraceViewModeMenu`) comes with the trace blocks above. The context breakdown in the chat's
// look is `AgentChatContextDialog` / `AgentChatContextPanel` (reads: the conversation client, or any
// `AgentContextReads`); `./admin` keeps `AgentContextDialog` / `AgentContextPanels` for admin hosts.
export { AgentModelPicker, formatAgentModelListPrice, type AgentModelPickerProps } from "../chat/parts/AgentModelPicker";
export {
  AgentOptimisationGoalsPicker,
  formatAgentOptimisationGoalLabel,
  toggleAgentOptimisationGoal,
  type AgentOptimisationGoalsPickerProps,
} from "../chat/parts/AgentOptimisationGoalsPicker";
export {
  useConversationOptimisationGoals,
  type ConversationOptimisationGoalsState,
  type UseConversationOptimisationGoalsOptions,
} from "../chat/parts/use-conversation-optimisation-goals";
export {
  useStartOptimisationGoals,
  type StartOptimisationGoalsState,
  type UseStartOptimisationGoalsOptions,
} from "../chat/parts/use-start-optimisation-goals";
export {
  AGENT_OPTIMISATION_GOALS_CHIP_COMPACT_BELOW_ROW_WIDTH,
  AGENT_SPACE_CHIP_ICON_ONLY_BELOW_ROW_WIDTH,
  AGENT_SPACE_CHIP_SEARCH_FROM_SPACE_COUNT,
  AGENTS_COMPOSER_ROW_ATTRIBUTE,
  AgentSpaceChip,
  findAgentComposerRowElement,
  AgentSpaceSwitchNote,
  filterAgentSpaceChoices,
  groupAgentSpaceChoices,
  type AgentSpaceChipListSide,
  type AgentSpaceChipProps,
  type AgentSpaceChoice,
  type AgentSpaceChoiceGroup,
  type AgentSpaceSwitchNoteProps,
  useIsAgentComposerRowNarrow,
} from "../chat/parts/AgentSpaceChip";
export {
  mapListedAgentSpacesToChoices,
  renderListedAgentSpaceIcon,
  useAgentSpaces,
  type UseAgentSpacesOptions,
  type UseAgentSpacesResult,
} from "../chat/parts/use-agent-spaces";
export {
  useConversationHistory,
  type UseConversationHistoryOptions,
  type UseConversationHistoryResult,
} from "../chat/parts/use-conversation-history";
export type { AgentChatPartTooltipRenderer } from "../chat/parts/chat-part-tooltip";
export { canSeeAgentDebugPartsOfPolicy, resolveCanSeeAgentDebugParts } from "../chat/parts/agent-debug-parts";
export { contextFillOfComposition, useLatestContextFill, type LatestContextFill } from "../chat/parts/use-latest-context-fill";
export { AgentContextFillRing, type AgentContextFillRingProps } from "../chat/parts/AgentContextFillRing";
export {
  AgentChatContextDialog,
  AgentChatContextPanel,
  type AgentChatContextDialogProps,
  type AgentChatContextPanelProps,
  type AgentChatContextView,
} from "../chat/parts/AgentChatContextDialog";
export {
  agentChatContextReadsOfClient,
  agentContextCompositionResponseOfClient,
  type AgentChatContextClient,
} from "../chat/parts/agent-chat-context-reads";
export type { AgentContextQueryHook, AgentContextQueryState, AgentContextReads } from "../context-composition/agent-context-reads";
export {
  AgentSidePaneBody,
  AgentSidePaneTabs,
  agentSidePaneCountsOf,
  agentSidePaneTabIdsOf,
  agentSidePaneTabLabelOf,
  agentSidePaneTabsOf,
  useAgentSidePaneContent,
  type AgentSidePaneBodyProps,
  type AgentSidePaneContent,
  type AgentSidePaneHostTab,
  type AgentSidePaneTab,
  type AgentSidePaneTabLabels,
  type AgentSidePaneTabsProps,
} from "../chat/parts/AgentSidePane";
export {
  AgentAdminSettingsPane,
  type AgentAdminSettingsClient,
  type AgentAdminSettingsHiddenName,
  type AgentAdminSettingsModel,
  type AgentAdminSettingsPaneProps,
  type AgentAdminSettingsSection,
  type AgentAdminSettingsSectionId,
} from "../chat/parts/AgentAdminSettingsPane";
export {
  AGENT_ADMIN_SETTINGS_STORAGE_KEY,
  AGENT_ADMIN_SETTING_CHOICES,
  DEFAULT_AGENT_ADMIN_SETTINGS,
  agentAdminDriveOverridesOf,
  countAgentAdminActiveOverrides,
  getAgentAdminSettings,
  normalizeAgentAdminSettings,
  resetAgentAdminSettings,
  updateAgentAdminSettings,
  useAgentAdminSettings,
  type AgentAdminOnOffSetting,
  type AgentAdminReasoningEffortSetting,
  type AgentAdminSettingName,
  type AgentAdminSettings,
  type AgentAdminTurnClosingSetting,
  type AgentAdminYesNoSetting,
} from "../chat/parts/agent-admin-settings";
export { ResizableSplitHandle, type ResizableSplitHandleProps } from "../chat/ResizableSplit/ResizableSplitHandle";
export {
  RESIZABLE_SPLIT_KEY_STEP_PX,
  clampResizableSplitWidth,
  useResizableSplit,
  type ResizableSplit,
  type ResizableSplitLimit,
  type ResizableSplitSeparatorProps,
  type UseResizableSplitOptions,
} from "../chat/ResizableSplit/use-resizable-split";
export {
  AgentWindowSidePanel,
  type AgentWindowSidePanelProps,
  type AgentWindowSidePanelSearch,
} from "../chat/parts/AgentWindowSidePanel";
export {
  ComposerAttachButton,
  ComposerDropHint,
  dropCarriesFolder,
  useComposerFileDrop,
  useComposerFilePaste,
  type ComposerAttachButtonProps,
  type ComposerAttachMenuItem,
  type ComposerDropHintProps,
} from "../chat/parts/ComposerAttachmentControls";
// The chat on a phone (`AgentsEnvironment.phoneLayout`, window ≤ 767 px by default): whether it applies now, the
// keyboard's inset, the bottom sheet the chat's own sheets use (the attach menu, the window panel, the side pane) for
// the host's sheets too, the side pane as a sheet, one layer at a time, and the one-line name cut in the middle.
export {
  AGENTS_KEYBOARD_UP_THRESHOLD_PX,
  AGENTS_PHONE_MAX_WIDTH_PX,
  agentsKeyboardInsetOf,
  agentsPhoneMediaQueryOf,
  isAgentsPhoneWidth,
  resolveAgentsPhoneMaxWidthPx,
  useAgentsKeyboardInset,
  useAgentsPhoneLayout,
} from "../chat/phone/phone-layout";
export {
  AGENT_SHEET_CLOSE_MS,
  AGENT_SHEET_FADE_MS,
  AGENT_SHEET_KEEP_OPEN_SHARE,
  AGENT_SHEET_OPEN_MS,
  AgentSheet,
  AgentSheetRow,
  shouldAgentSheetCloseAfterDrag,
  type AgentSheetProps,
  type AgentSheetRowProps,
} from "../chat/phone/AgentSheet";
export { claimAgentPhoneLayer, closeAgentPhoneLayers, countOpenAgentPhoneLayers } from "../chat/phone/phone-layers";
export {
  MIDDLE_ELLIPSIS_KEPT_END_LENGTH,
  MiddleEllipsisText,
  middleEllipsisPartsOf,
  type MiddleEllipsisTextProps,
} from "../chat/phone/middle-ellipsis";
export { AgentSidePaneSheet, type AgentSidePaneSheetProps } from "../chat/parts/AgentSidePaneSheet";
// The read-only transcript: the chat's message rendering for a reader who only looks (an admin's inspection, the
// transcript of a chat connection) — its frame, one message, the read-only client and the envelope of a chat turn.
export {
  ConversationTranscriptMessage,
  ConversationTranscriptScope,
  type ConversationTranscriptMessageProps,
  type ConversationTranscriptMessageRole,
  type ConversationTranscriptScopeProps,
} from "../chat/transcript/ConversationTranscript";
export { createReadOnlyConversationClient, type ReadOnlyConversationReads } from "../chat/transcript/read-only-conversation-client";
export {
  parseConnectionEnvelope,
  type ConnectionEnvelope,
  type ConnectionEnvelopeMarker,
  type ConnectionEnvelopeMessage,
  type ConnectionEnvelopePlace,
} from "../chat/transcript/connection-envelope";
export { useIsReadOnlyTranscript } from "../renderer/ConversationTranscriptReadOnlyContext";
