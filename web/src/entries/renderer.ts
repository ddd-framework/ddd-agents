// `@mgamadeus/ddd-agents/renderer` — the message renderer, the widget host and its contexts, the registry, the canvas
// model, hydration and the render report.
export { ConversationMarkdown, type ConversationMarkdownProps } from "../renderer/ConversationMarkdown";
// The link of a chat message, for a host `Markdown` replacement that wraps it (`components.a`).
export { MarkdownLink, type MarkdownLinkProps } from "../renderer/MarkdownLink";
export { ConversationWidgetHost, type ConversationWidgetRenderProps } from "../renderer/ConversationWidgetHost";
export { ConversationWidgetErrorBoundary } from "../renderer/ConversationWidgetErrorBoundary";
export {
  type ConversationWidgetUpsellProps,
  ConversationWidgetFeatureGate,
} from "../renderer/_access/ConversationWidgetFeatureGate";
// The widget callbacks without the chat. `ConversationWidgetProvider` (bound to the chat's state partition) joins with
// the chat subpath.
export * from "../renderer/ConversationWidgetCallbacksContext";
export type {
  BaseConversationWidgetProps,
  ComposerConversationWidgetProps,
  PayloadConversationWidgetProps,
} from "../renderer/conversation-widget-props";
// controls whose action the server guards (a stored step) follow the server's state in an open chat, not the message's age
export { mayUseServerGuardedControls } from "../renderer/conversation-widget-props";
export {
  conversationWidgetRegistry,
  getConversationWidgetRegistryRevision,
  readConversationWidgetRegistrations,
} from "../renderer/conversationWidgetRegistry";
export { closestWidgetNames, resolveCanonicalWidgetName, resolveWidgetName } from "../renderer/widget-name-resolver";
export * from "../renderer/render-report/widget-render-report";
export * from "../renderer/widget-hydration";
// The counterpart of `registerWidgetHydrator`: a host that layers its own hydrators (a story) takes them off again.
export { unregisterWidgetHydrator } from "../renderer/widget-hydration/widget-hydration.registry";
export * from "../renderer/canvas/canvas-behaviours";
// The canvas pane's title slot (`titleBesideCloseButton`): an app's canvas body portals its title into it.
export { CanvasTitleSlotContext, useCanvasTitleSlot } from "../renderer/canvas/canvas-title-slot-context";
// The open canvas's short name (a file's name): a body reports it, a host that frames the canvas reads it as `sideLabel`.
export { CanvasLabelContext, useCanvasLabel } from "../renderer/canvas/canvas-label-context";
// The head and the action bar of the whole-screen canvas on a phone (`AgentsEnvironment.phoneLayout`): a body reports
// the line under its title, its actions (two buttons, the rest under "…") and one icon button beside "…".
export {
  CANVAS_PHONE_SHOWN_ACTION_COUNT,
  CanvasHeadContext,
  splitCanvasPhoneActions,
  useCanvasActions,
  useCanvasCaption,
  type CanvasAction,
  type CanvasActionsOptions,
  type CanvasHeadReport,
  type CanvasPrimaryIconAction,
} from "../renderer/canvas/canvas-head-context";
// A media-library file a canvas puts into the composer (`attachLibraryFilesToComposer`).
export type { ComposerLibraryFile } from "../renderer/composer-library-file";
// A composer widget and its fence in a customer message: an app's host-held composer widget (`hostComposerWidgets`).
export type { ConversationComposerWidget } from "../renderer/conversation-composer-widget";
export {
  buildComposerWidgetFenceBlock,
  buildMessageTextWithComposerWidgets,
  splitComposerWidgetFencesFromMessageText,
  type SplitComposerWidgetFencesResult,
} from "../renderer/composer-widget-fence";
export * from "../renderer/canvas/canvas-state";
export {
  canvasBodies,
  canvasFeatureFlagOf,
  getPackageCanvasBody,
  packageCanvasBodies,
  type CanvasBodyProps,
} from "../renderer/canvas/canvasBodies";
// The gallery's canvas body by name, for a host that wraps or replaces it (`registerCanvasBodies({ imageGallery: … })`).
// Here, not in `/widgets`: a canvas body reads the canvas store, and `/widgets` loads without window.
export { ImageGalleryCanvasBody } from "../widgets/ImageGalleryConversationWidget/ImageGalleryCanvasBody";
// The entity an `openEntity` action opens, for a host's own `onOpenEntity` of the composed-view renderer.
export {
  readOpenEntityActionTarget,
  type OpenEntityActionTarget,
} from "../renderer/canvas/entity-detail-instance";
export { composedViewTreeToWire, readComposedViewTree } from "../renderer/widget-tree/composed-view-tree";
export {
  addComposedNodeSchemaApplicationPart,
  composedNodeSchema,
  getComposedNodeSchema,
  registerComposedNodeSchemaPart,
  type ComposedNodeSchema,
  type ComposedNodeSchemaApplicationPart,
  type ComposedNodeSchemaPackagePart,
} from "../renderer/widget-tree/composed-node-schema";
// What an app's own widgets and canvas bodies read: the presentation scope (conversation or e-mail capture), the
// action area, the agent space a block names, the anchor of a canvas, the widget variant, the canvas model a host's
// own chat state applies, the render report signal, and the deep-link allow-list.
export { ConversationWidgetRenderContext, useIsEmailWidgetRender } from "../renderer/ConversationWidgetRenderContext";
export { ConversationWidgetActions } from "../renderer/ConversationWidgetActions/ConversationWidgetActions";
export { ConversationWidgetGateSkeleton } from "../renderer/_access/ConversationWidgetGateSkeleton";
export { ConversationWidgetAgentSpaceFrame } from "../renderer/_agent-space/ConversationWidgetAgentSpaceFrame";
export {
  ConversationWidgetAgentSpaceHeader,
  type ConversationWidgetAgentSpaceHeaderProps,
} from "../renderer/_agent-space/ConversationWidgetAgentSpaceHeader";
export { useConversationWidgetAgentSpaceFallback } from "../renderer/_agent-space/use-conversation-widget-agent-space-fallback";
export {
  useResolvedConversationWidgetAgentSpaceKey,
  type ResolvedConversationWidgetAgentSpaceKey,
} from "../renderer/_agent-space/use-resolved-conversation-widget-agent-space-key";
export {
  buildWidgetAgentSpaceKeyProps,
  readWidgetAgentSpaceKeyAttribute,
  type WidgetAgentSpaceKeyAttribute,
} from "../renderer/_agent-space/widget-agent-space-key-attribute";
export {
  findWidgetFenceByPayloadHash,
  findWidgetFencesInMarkdown,
  type WidgetFenceInMessage,
} from "../renderer/canvas/find-widget-fences-in-markdown";
export { useAnchorWidgetAgentSpaceKey, useAnchorWidgetFenceAgentSpaceKey } from "../renderer/canvas/use-anchor-widget-agent-space-key";
export { useAnchorWidgetPayload } from "../renderer/canvas/use-anchor-widget-payload";
export {
  applyClearCanvas,
  applyCloseCanvas,
  applyOpenCanvas,
  applyResetCanvasForNewTurn,
  applySetCanvasCreatedEntityId,
  type CanvasCreatedEntity,
  type CanvasSliceState,
} from "../renderer/canvas/canvas-reducers";
export { withConversationWidgetVariant, type ConversationWidgetVariant } from "../renderer/read-conversation-widget-variant";
export {
  buildWidgetRenderReportSignal,
  parseWidgetRenderReportSignal,
  WIDGET_RENDER_REPORT_SIGNAL_SOURCE,
  type ParsedWidgetRenderReport,
  type WidgetRenderBlockReport,
} from "../renderer/render-report/widget-render-report-collector";
export { deepLinkableWidgetNameForCanvas, resolveDeepLinkableWidget } from "../renderer/resolve-deep-linkable-widget";
// The widget click sources (the package's own and the app's further ones), to tell an answered widget from an open one.
export { getWidgetClickSignalSources, isWidgetClickSignalSource } from "../renderer/widget-click-signal-sources";
