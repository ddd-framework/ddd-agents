import type { ComponentType, ErrorInfo, ReactNode } from "react";
import type { AgentsComponents } from "./components/types";
import type { ConversationWidgetStatePartition } from "../renderer/conversation-widget-state-partition";
import type { ChatAssistantCategory } from "../chat/chat-assistant-identity";
import type { AgentChatActivityTiming } from "../chat/controller/chat-activity-timing";
import type { SpaceMoveLineSpace } from "../chat/ConversationMessage/ConversationSpaceMoveMarker/space-move-line";
import type { ComposedNodeSchemaApplicationPart } from "../renderer/widget-tree/composed-node-schema";
import type { CanvasBehaviour } from "../renderer/canvas/canvas-behaviours";
import type { OpenEntityActionTarget } from "../renderer/canvas/entity-detail-instance";
import englishPluralTexts from "./english-plural-texts.json";

/** The English plural of every counted key whose key is its singular (key → text for the context `other`). */
const ENGLISH_PLURAL_TEXTS: Readonly<Record<string, string>> = englishPluralTexts;

/** Translates interface copy. The key is the English source text. */
export interface AgentsTexts {
  translate: (key: string, replacements?: Record<string, string | number>, context?: string) => string;
}

/** The permission of an agent connection a step needs (`AgentsEnvironment.openConnectionPermissions`). */
export interface AgentsConnectionPermissionTarget {
  /** The connection's id. */
  connectionId: number;
  /** The capability: MAIL, CALENDAR, CONTACTS, FILES or CHAT. */
  capability: string;
  /** The level the step needs (a level constant of the backend, e.g. SEND_WITH_APPROVAL). */
  level: string;
}

/** The connection a widget asks the app to connect again (`AgentsEnvironment.reconnectConnection`). */
export interface AgentsConnectionReconnectTarget {
  /** The connection's id. */
  connectionId: number;
  /** The connection's provider (GOOGLE, MICROSOFT, IMAP, SLACK, …): which consent flow to start. */
  provider: string;
  /** The connection's status before the reconnect: EXPIRED, GRANT_REVOKED, REVOKED or IN_PROGRESS (a revoked one is a new connect). */
  status: string;
}

/** One image of a gallery the app opens over the page. */
export interface AgentsGalleryImage {
  /** Identifies the image within the gallery. */
  id: string;
  url: string;
  name?: string;
}

/**
 * A file the package's file viewer hands to the app (`AgentsEnvironment.downloadFile`, `showFileInFiles`): a file named
 * by reference, as the blocks name it.
 */
/**
 * What a start in the owner's personal space carries besides the first message (the `ContinueInPersonalSpace` widget's
 * button). `workingContextAgentSpaceId`: the application's space the request was asked in, to be the new conversation's
 * WORKING CONTEXT (send it as `workingContextAgentSpaceId` of the start, see `AgentsConversationClient.startConversation`;
 * the server checks it again); null when the block names none.
 */
export interface AgentsPersonalSpaceStartOptions {
  /** The application's space to keep as the working context of the new personal conversation; null for none. */
  workingContextAgentSpaceId: number | null;
}

export interface AgentsFileTarget {
  /** `<source>/<id>` (`drive/812`), never a URL. */
  reference: string;
  /** The name the file is shown and saved under. */
  name: string;
  /**
   * The key of the agent space of the conversation the file is shown in (as `FilePreviewReadContext.agentSpaceKey`);
   * absent when none is known.
   */
  agentSpaceKey?: number;
}

/**
 * An action the package dispatches into the state store. The index signature is the shape of redux 5's
 * `UnknownAction`, so a host store that registers the package's reducers keeps the action type react-redux 9 expects.
 */
export interface AgentsStateAction {
  type: string;
  payload?: unknown;
  [extraProps: string]: unknown;
}

/**
 * A state store as React hooks: the package keeps its widget hydration state in it, and an app's older chat state
 * partitions are read through it (`defaultChatStatePartition`). Without an app store the package uses its own.
 */
export interface AgentsStateStore {
  useSelector: <Selected>(selector: (state: any) => Selected) => Selected;
  useDispatch: () => (action: AgentsStateAction) => unknown;
}

/** The owner's language and the active agent space's date and time settings. Every field may be missing. */
export interface AgentsOwnerSettings {
  /** The owner's language (`de`). */
  languageCode?: string | null;
  /** The owner's locale (`de-DE`). */
  locale?: string | null;
  /** The date locale of the active agent space (`de-DE`). */
  dateLocale?: string | null;
  /** The time zone of the active agent space. */
  timeZone?: string | null;
  /** The active agent space writes times with AM/PM. */
  usesAmPm?: boolean | null;
}

/** What the error card of a reached budget offers (the error card's upgrade data). */
export interface AgentsBudgetLimit {
  /** An upgrade lifts the limit: the card offers it. */
  canUpgrade: boolean;
  /** Opens the app's upgrade flow. */
  openUpgrade: () => void;
  /** The app presents the budget as a fair-use allowance (the card uses that wording). */
  showsFairUseWording: boolean;
}

/** The badge of a named assistant's icon (its intro card, its openings). */
export interface AgentsAssistantIconBadgeProps {
  /** The icon's name in the app's icon set (`ChatAssistantIdentity.iconClass`). */
  iconName: string;
  color: string;
  backgroundColor: string;
  /** Larger on the intro card than on an opening. */
  isLarge?: boolean;
}

/** The background of a chat with a named assistant's category (or with none, the overview of every category). */
export interface AgentsAssistantBackgroundProps {
  category?: ChatAssistantCategory;
  /** The category's alias; undefined for a chat without a category. */
  categoryAlias?: string;
}

/** The state of the app's map script loader. */
export interface AgentsMapsLoaderState {
  isLoaded: boolean;
  loadError: Error | undefined;
  languageCode: string | undefined;
}

/**
 * Further names of the sandbox and readiness signals that an app declares beside the package's own (`AGENTS_VISUALIZATION`,
 * `--agents-*`, `__AGENTS_WIDGET_IMAGE_V1__`, `__AGENTS_WIDGET_PREVIEW_V1__`): the names its stored visualization scripts,
 * its skill texts or its headless capture already use. Every list is optional; the package's names always exist.
 */
/**
 * How the agent chat lays out its canvas, for a host that frames the canvas itself (its own card, tabs, close control).
 * Every member is optional and defaults to the package's own chrome, so a host without the setting sees no change.
 */
export interface AgentsCanvasLayout {
  /** The canvas pane's own "Close canvas" button. Default true; a host whose frame closes the canvas sets false. */
  showsCloseButton?: boolean;
  /** The round canvas toggle on the divider (where the chat enables it). Default true. */
  showsDividerToggle?: boolean;
  /** The "Re-open canvas" control over the chat of a narrow viewport. Default true. */
  showsNarrowReopenControl?: boolean;
  /**
   * The package's resize handle on the edge of a split canvas (`CanvasResizeHandle`). Default true; a host that draws
   * its own handle (`useResizableSplit`, `ResizableSplitHandle`) sets false. Without the handle the divider toggle
   * shows again where `showsDividerToggle` allows it.
   */
  showsResizeHandle?: boolean;
  /**
   * The narrowest the chat column gets beside an open canvas, in px: the default split and every pull of the edge stop
   * there. Default `CHAT_COLUMN_MIN_WIDTH_PX`.
   */
  chatColumnMinWidthPx?: number;
  /** The inset of the side-split canvas from its pane edge, in px, while the chat boxes the canvas. Default `CANVAS_BOXED_INSET_PX`. */
  boxedInsetPx?: number;
  /**
   * The canvas pane's own surface: `card` (default) paints the rounded surface of a boxed canvas and pads the pane;
   * `none` leaves both to the host's frame (its `SplitView` replacement draws the card).
   */
  paneSurface?: "card" | "none";
}

/**
 * The chat on a phone: below a window width the chat lays itself out for a phone (a 16 px thread gutter, the composer
 * as a pill beside the paperclip, the attach menu, the history and the search as bottom sheets, the canvas as a
 * whole-screen layer without the composer). Absent, the chat keeps its one layout at every width; set (`{}` is
 * enough), the phone layout applies while the window is at most `maxWidthPx` wide. Wider windows never change.
 */
export interface AgentsPhoneLayout {
  /** The widest window that gets the phone layout, in px (a media query on the window, not the chat's box). Default `AGENTS_PHONE_MAX_WIDTH_PX` (767). */
  maxWidthPx?: number;
}

export type AgentsSandboxLegacyAliases = {
  /** Further names of the sandbox global, e.g. the name stored scripts of the app read. */
  visualizationGlobalNames?: string[];
  /** Further prefixes of the frame's theme variables, e.g. `--app-` (each variable is set under every prefix). */
  themeVariablePrefixes?: string[];
  /** Further names of the image-capture readiness signal on `window`. */
  imageReadinessGlobalNames?: string[];
  /** Further names of the preview readiness signal on `window`. */
  previewReadinessGlobalNames?: string[];
};

/**
 * Everything an app supplies to the package. Every member is optional: the package has a default for each.
 * An app sets it once at start (`setAgentsEnvironment`) or per subtree (`AgentsProvider`); the functions are read
 * from the app-wide environment only.
 */
export interface AgentsEnvironment {
  /**
   * The state store hooks (see `AgentsStateStore`). Default: the package's own widget hydration store (one per page,
   * `createAgentsWidgetHydrationStateStore`). An app supplies its own to keep the hydration state in its store
   * (host application: its Redux store, which mounts `WidgetHydrationReducer` under `AIExtensionsWidgetHydration`).
   */
  stateStore?: AgentsStateStore;
  /**
   * The partition of the app's own chat state a widget provider reads when its host passes neither a chat store nor a
   * partition (host application: the AI-Extensions chat's slice). Default: none — such a provider keeps a store of its own.
   */
  defaultChatStatePartition?: ConversationWidgetStatePartition;
  /** A React hook returning the owner's settings. Default: none known (the browser's language stands in). */
  useOwnerSettings?: () => AgentsOwnerSettings;
  /**
   * A React hook returning the key of the agent space the owner works in. The key of an agent space is what the
   * client knows it by: the id of the space, unless the app's backend hands out another key
   * (`AgentSpace::getWidgetSelfHydrationKey()`). Default: no agent space.
   */
  useActiveAgentSpaceKey?: () => number | undefined;
  /** Reads the display name of an agent space (the header of a widget of another agent space). Default: no name. */
  readAgentSpaceName?: (agentSpaceKey: number, signal: AbortSignal) => Promise<string | undefined>;
  /**
   * Reads the display name of one side of a move's timeline line (`ConversationSpaceMoveMarker`) from the whole side
   * the line's data block stores (`SpaceMoveLineSpace`: `kind`, `agentSpaceId`, `agentSpaceKey`, `name`), also a side
   * without a key (a personal or shared space). Tried first; no name (null, undefined, blank) or a failure hands on to
   * `readAgentSpaceName(key)` when the side has a key, then to the stored name. Default: none.
   */
  readSpaceMoveLineSpaceName?: (space: SpaceMoveLineSpace, signal: AbortSignal) => Promise<string | null | undefined>;
  /**
   * The field of a widget block that carries the key of the block's agent space, as the app's backend writes it
   * (`WidgetBlockFieldNames::WIDGET_SELF_HYDRATION_KEY`). An app whose stored conversations use another field name
   * declares it here and in its backend class. Default: `agentSpaceId`.
   */
  widgetSelfHydrationKeyFieldName?: string;
  /**
   * The owner's text for a click on a widget of another agent space than the active one: returns the text with the
   * suffix the app's backend reads that agent space from
   * (`WidgetBlockFieldNames::OWNER_TEXT_SUFFIX_PATTERN_OF_ANOTHER_SPACE`). Default: the text unchanged.
   */
  appendAnotherAgentSpaceToOwnerText?: (ownerText: string, anotherAgentSpaceKey: number) => string;
  /** The label of an agent space whose name is not known. Default: `#<key>`. */
  buildUnnamedAgentSpaceLabel?: (agentSpaceKey: number) => string;
  /**
   * The sentence that tells the owner that a widget shows another agent space than the active one; `agentSpaceLabel`
   * is its name or the label above. Default: a sentence that names no kind of agent space.
   */
  buildWidgetOfAnotherAgentSpaceExplanation?: (agentSpaceLabel: string) => string;
  /** The name the owner knows the agent by, for the interface texts that name it. Default: `the assistant`. */
  agentDisplayName?: string;
  /**
   * The line above a widget in which the agent proposes a step ("<agentDisplayName> suggests", without a name "Suggested
   * by the agent"; today `ExtendConnectionPermission`), coloured by `--agents-proposal-eyebrow-color`. Default true; a
   * host that does not want the line sets false.
   */
  showsProposalEyebrow?: boolean;
  /**
   * The account id of the person viewing the chat. A widget with a control only one person may use (the connection
   * owner's "once through my own account") shows it to that account alone and a waiting line to everybody else.
   * Default: unknown — the widget then trusts the backend, which writes such a control only for its owner.
   */
  viewerAccountId?: number;
  /**
   * The timing of every chat's activity reads and working indicator, for the fields a chat's own `activityTiming`
   * leaves out (`AgentChatActivityTiming`). Default: the package's values (one activity read per 3 s, a line at least
   * 2.2 s beside the face). A host with a realtime push that writes `activityUpdatedAt` lowers the read window.
   */
  chatActivityTiming?: AgentChatActivityTiming;
  /** A React hook returning what the error card of a reached budget offers. Default: no upgrade, the plain wording. */
  useBudgetLimit?: () => AgentsBudgetLimit;
  /** A React hook returning the map script loader's state. Default: no maps. */
  useMapsLoader?: () => AgentsMapsLoaderState;
  /**
   * The action that tells the app whether an agent chat surface is open (dispatched into the state store when the
   * first surface mounts and the last unmounts). Default: nothing is dispatched.
   */
  buildChatSurfaceOpenChangedAction?: (isOpen: boolean) => AgentsStateAction;
  /**
   * Hosts an image in model text may load from, besides the page's own origin and inline raster data: `cdn.example.com`
   * or `*.example.com` (https only). Model text is foreign; an image of any other host renders as a link, so a page the
   * agent read cannot make the browser send data to its host. Default: none.
   */
  markdownImageHosts?: readonly string[];
  components?: Partial<AgentsComponents>;
  /** How the chat lays out its canvas (see `AgentsCanvasLayout`). Default: the package's own chrome. */
  canvasLayout?: AgentsCanvasLayout;
  /** The chat's phone layout (`AgentsPhoneLayout`); absent: off, the chat keeps its one layout at every width. */
  phoneLayout?: AgentsPhoneLayout;
  texts?: AgentsTexts;
  /**
   * Prepares a plain text (a model's words, the owner's own message, a business name) for the app's `Text`, `Button`,
   * `StatusBadge` and `Tooltip` replacements, which may read a string as markup. Default: the text unchanged.
   */
  escapePlainTextForText?: (text: string) => string;
  /**
   * Decides where a link of the package goes — every anchor (Markdown links, sources, kit links) and every link the
   * package opens by code (a video's watch page, an `openUrl` action, a gallery image when neither the app's lightbox
   * nor the file viewer can open it). `event` is the click, null when there is none. Return true when the host navigated itself (an in-app route; the package then
   * does nothing), false to let the package open the link in a new tab. Default: every link opens in a new tab.
   */
  onNavigate?: (href: string, event: MouseEvent | null) => boolean;
  /**
   * Opens the entity of an `openEntity` action (a composed view's row, a map point) on a host route instead of the
   * `entityDetail` canvas. Return true when the host opened it, false to open the canvas. Default: the canvas.
   */
  onOpenEntity?: (target: OpenEntityActionTarget) => boolean;
  /**
   * Opens the images in the app's lightbox, starting at `startIndex`. Default: the package's file viewer over the page
   * (`FileViewer`); without a document, the start image in a new tab.
   */
  openImageGallery?: (images: AgentsGalleryImage[], startIndex: number) => void;
  /**
   * Saves a file of the file viewer ("Download" in its head): the app reads the original under the viewer's rights and
   * hands it to the browser. Rejects when it could not; the app tells the owner itself. Default: none — the viewer
   * shows no "Download".
   */
  downloadFile?: (target: AgentsFileTarget) => Promise<void> | void;
  /**
   * Shows a file of the file viewer in the app's own file screen ("Show in Files": the folder it lies in). Resolve or
   * return anything but false once the app navigated (the viewer then closes); false keeps the viewer open. Default:
   * none — the viewer shows no "Show in Files".
   */
  showFileInFiles?: (target: AgentsFileTarget) => Promise<boolean | void> | boolean | void;
  /**
   * Starts a NEW conversation in the owner's personal agent space whose first message is `ownerText`, and shows it (the
   * `ContinueInPersonalSpace` widget's button: a request that only a connection of the owner alone may answer, asked in
   * a conversation others read). Nothing goes back into the conversation the button sits in. Default: none — the
   * widget then renders nothing.
   */
  startConversationInPersonalSpace?: (ownerText: string, options?: AgentsPersonalSpaceStartOptions) => void;
  /**
   * Opens the app's settings of an agent connection with the permission a step needs preselected (the
   * `ExtendConnectionPermission` widget's button). The level takes effect only once the owner raised it there.
   * Default: none — the widget then renders nothing.
   */
  openConnectionPermissions?: (target: AgentsConnectionPermissionTarget) => void;
  /**
   * Connects an agent connection again (the `ConnectionStatus` widget's "Reconnect"): the provider's consent flow for an
   * expired, failing or disconnected connection, or the resume of a paused one. Resolve true once the app knows the flow
   * completed (the widget then reads the state and, when connected, tells the agent to continue); return nothing when
   * the flow leaves the page (the widget reads the state again when the page gets the focus back). Default: none — the
   * widget then shows the state without the button.
   */
  reconnectConnection?: (target: AgentsConnectionReconnectTarget) => Promise<boolean> | boolean | void;
  /**
   * Opens the app's settings of one agent connection (the `ConnectionStatus` widget's "Settings"), without a
   * permission preselected. Default: none — the widget then shows no settings button.
   */
  openConnectionSettings?: (connectionId: number) => void;
  /** Reports a widget that crashed while rendering. Default: nothing (the crash is logged to the console). */
  reportWidgetCrash?: (widgetName: string, error: Error, errorInfo: ErrorInfo) => void;
  /**
   * The footer under an assistant message (host application: the admin's forensics panel, which gates itself). Receives the
   * message as the message view got it. Default: none.
   */
  MessageFooter?: ComponentType<{ message?: unknown }>;
  /**
   * The colour theme class of a named assistant's category (the assistant identity and theme). Default:
   * none — the generic chat colours.
   */
  readAssistantThemeClassName?: (categoryAlias: string) => string;
  /** The badge of a named assistant's icon. Default: none. */
  AssistantIconBadge?: ComponentType<AgentsAssistantIconBadgeProps>;
  /** The chat's own background when the host paints none (host application: the category illustrations). Default: none. */
  AssistantBackground?: ComponentType<AgentsAssistantBackgroundProps>;
  /**
   * Wraps the body of an open canvas (host application: page components inside a canvas must not mirror their filters into
   * the page URL). Default: no wrapper.
   */
  CanvasBodyContainer?: ComponentType<{ children: ReactNode }>;
  /**
   * Tells the app that a turn of the agent runs in an open chat (the host application keeps the tab "ambient active" then);
   * returns the release the chat calls when the turn ends. Default: nothing.
   */
  reportRunningTurn?: () => () => void;
  /**
   * Further names of the CustomVisualization sandbox (its global, its theme variable prefixes) and of the image and
   * preview readiness signals, beside the package's own names (see `AgentsSandboxLegacyAliases`). An app whose stored
   * scripts or capture read older names declares them here. Default: none — only the package's names exist.
   */
  sandboxLegacyAliases?: AgentsSandboxLegacyAliases;
  /**
   * The app's part of the ComposedView node schema: the node types, widgets (which embed, at which size), data sources
   * and entity types its own classes declare, as its backend generates them beside the package's
   * `composed-node-schema.json`. The tree readers and the kit read the package's schema with this part added
   * (`getComposedNodeSchema`). Default: none — only the package's own types exist.
   */
  composedNodeSchemaApplicationPart?: ComposedNodeSchemaApplicationPart;
  /**
   * The path prefix of the app's API reads a live widget image capture lets through (same origin, GET only, sent with
   * the capture's bearer; every other request of the capture fails it). Default: `/api/`.
   */
  widgetImageCaptureReadPathPrefix?: string;
  /**
   * The app's widgets that draw a Google map: a widget image capture of one of them, or of a `ComposedView` that embeds
   * one, may load the Maps SDK (the narrow transport exception of the capture; the twin of the backend's list that opens
   * the capture page's CSP). A `ComposedView` holding a `Map` node always may. Default: none.
   */
  googleMapWidgetNames?: string[];
  /**
   * Further `signalSource`s a widget click of the app posts (`injectSignal`), beside the package's own
   * (`FRONTEND_WIDGET_CLICK`, `OWNER_ACTION_CONFIRM`): the message list reads every one of them as the owner's answer to
   * a widget, so an answered widget never comes back interactive after a reload. Default: none.
   */
  furtherWidgetClickSignalSources?: string[];
  /**
   * Further `signalSource`s whose SIGNAL rows owe no work (the backend registry's `owesWork() === false` for a source of
   * another package or the app, e.g. a drive's `DRIVE_FILE_CHANGED_BY_PERSON`), beside the package's own
   * (`SIGNAL_SOURCES_THAT_OWE_NO_WORK`): the chat does not show the agent as working for such a newest row. Default: none.
   */
  furtherSignalSourcesThatOweNoWork?: string[];
  /**
   * The most files one `AttachedFiles` block carries: the backend's `AI.fileSources` `attachedFiles.maxFiles` (a message
   * with more is refused). Default 12; at most 50.
   */
  attachedFilesMax?: number;
  /**
   * The canvases of the app's widgets (canvas id → behaviour), beside the package's own (`packageCanvasBehaviours`):
   * every canvas an app widget lists in `opensCanvases`. The app registers each one's body with `registerCanvasBodies`
   * and, when gated, its requirement with `registerCanvasFeatureFlags`. A package canvas id here is ignored. Default:
   * none.
   */
  furtherCanvasBehaviours?: Readonly<Record<string, CanvasBehaviour>>;
}

let appEnvironment: AgentsEnvironment = {};
const environmentListeners = new Set<() => void>();

/** Sets the app-wide environment. Call it once before the first render; a later call re-renders the readers. */
export const setAgentsEnvironment = (environment: AgentsEnvironment): void => {
  appEnvironment = environment;
  for (const notifyListener of environmentListeners) notifyListener();
};

export const getAgentsEnvironment = (): AgentsEnvironment => appEnvironment;

export const subscribeToAgentsEnvironment = (listener: () => void): (() => void) => {
  environmentListeners.add(listener);
  return () => {
    environmentListeners.delete(listener);
  };
};

const substitutePlaceholders = (key: string, replacements?: Record<string, string | number>): string =>
  replacements
    ? key.replace(/%([A-Za-z0-9_]+)%/g, (placeholder, name: string) =>
        Object.hasOwn(replacements, name) ? String(replacements[name]) : placeholder,
      )
    : key;

/**
 * The English text of a key in the context `other` (a count other than one): the plural the package ships
 * (`english-plural-texts.json`, listed as `defaultTextOther` in `i18n-keys.json`), else the key. A host's translate may
 * fall back to it for a key its own texts lack.
 */
export const readEnglishDefaultText = (key: string, context?: string): string =>
  context === "other" ? (ENGLISH_PLURAL_TEXTS[key] ?? key) : key;

/** The package default: the English text (the plural for the context `other`) with its placeholders substituted. */
export const DEFAULT_AGENTS_TEXTS: AgentsTexts = {
  translate: (key, replacements, context) => substitutePlaceholders(readEnglishDefaultText(key, context), replacements),
};

/** Translates an interface text through the app-wide environment, for a string a component hands on (a label). */
export const translateText = (key: string, replacements?: Record<string, string | number>, context?: string): string =>
  (appEnvironment.texts ?? DEFAULT_AGENTS_TEXTS).translate(key, replacements, context);

/** A plain text as the app's text components take it (`AgentsEnvironment.escapePlainTextForText`). */
export const escapePlainTextForText = (text: string): string =>
  appEnvironment.escapePlainTextForText ? appEnvironment.escapePlainTextForText(text) : text;

/** The package's default of `openImageGallery` without a document: the start image in a new tab (or the host's route). */
const openStartImageInNewTab = (images: AgentsGalleryImage[], startIndex: number): void => {
  const startImage = images[startIndex];
  if (!startImage) return;
  if (appEnvironment.onNavigate?.(startImage.url, null) === true) return;
  window.open(startImage.url, "_blank", "noopener,noreferrer");
};

/**
 * Opens an image gallery over the page: the app's lightbox (`AgentsEnvironment.openImageGallery`), else the package's
 * file viewer (`FileViewer`, loaded on first use), else — without a document or when the viewer cannot load — the start
 * image in a new tab.
 */
export const openImageGallery = (images: AgentsGalleryImage[], startIndex: number): void => {
  if (appEnvironment.openImageGallery) {
    appEnvironment.openImageGallery(images, startIndex);
    return;
  }
  if (!images[startIndex]) return;
  if (typeof document === "undefined") {
    openStartImageInNewTab(images, startIndex);
    return;
  }
  void import("../widgets/FileViewer/open-file-viewer-over-page")
    .then((viewerModule) => viewerModule.openImagesInFileViewerOverPage(images, startIndex))
    .catch(() => openStartImageInNewTab(images, startIndex));
};

/** Whether the app can save a file of the file viewer (`AgentsEnvironment.downloadFile`). */
export const canDownloadFile = (): boolean => appEnvironment.downloadFile !== undefined;

/** Saves a file through the app (`AgentsEnvironment.downloadFile`); rejects when the app could not, false when it cannot. */
export const downloadFile = async (target: AgentsFileTarget): Promise<boolean> => {
  if (!appEnvironment.downloadFile) return false;
  await appEnvironment.downloadFile(target);
  return true;
};

/** Whether the app can show a file in its file screen (`AgentsEnvironment.showFileInFiles`). */
export const canShowFileInFiles = (): boolean => appEnvironment.showFileInFiles !== undefined;

/**
 * Shows a file in the app's file screen (`AgentsEnvironment.showFileInFiles`): true once the app navigated, false when
 * it answered false or cannot; rejects when the app's call failed.
 */
export const showFileInFiles = async (target: AgentsFileTarget): Promise<boolean> => {
  if (!appEnvironment.showFileInFiles) return false;
  return (await appEnvironment.showFileInFiles(target)) !== false;
};

/** Whether the app can start a conversation in the owner's personal space (`AgentsEnvironment.startConversationInPersonalSpace`). */
export const canStartConversationInPersonalSpace = (): boolean => appEnvironment.startConversationInPersonalSpace !== undefined;

/**
 * Starts a conversation in the owner's personal space with `ownerText` as its first message (and, when given, the
 * application's space as its working context); false when the app cannot.
 */
export const startConversationInPersonalSpace = (ownerText: string, options?: AgentsPersonalSpaceStartOptions): boolean => {
  if (!appEnvironment.startConversationInPersonalSpace) return false;
  appEnvironment.startConversationInPersonalSpace(ownerText, options ?? { workingContextAgentSpaceId: null });
  return true;
};

/** Whether the app can open the permissions of a connection (`AgentsEnvironment.openConnectionPermissions`). */
export const canOpenConnectionPermissions = (): boolean => appEnvironment.openConnectionPermissions !== undefined;

/** Opens the permissions of a connection in the app; false when the app cannot. */
export const openConnectionPermissions = (target: AgentsConnectionPermissionTarget): boolean => {
  if (!appEnvironment.openConnectionPermissions) return false;
  appEnvironment.openConnectionPermissions(target);
  return true;
};

/** Whether the app can connect an agent connection again (`AgentsEnvironment.reconnectConnection`). */
export const canReconnectConnection = (): boolean => appEnvironment.reconnectConnection !== undefined;

/**
 * Starts the app's reconnect of a connection. Resolves true when the app reports the flow completed, false when it
 * reports it did not (or the app cannot reconnect), null when the flow left the page and the outcome is unknown.
 */
export const reconnectConnection = async (target: AgentsConnectionReconnectTarget): Promise<boolean | null> => {
  if (!appEnvironment.reconnectConnection) return false;
  const reconnectResult = await appEnvironment.reconnectConnection(target);
  return typeof reconnectResult === "boolean" ? reconnectResult : null;
};

/** Whether the app can open the settings of a connection (`AgentsEnvironment.openConnectionSettings`). */
export const canOpenConnectionSettings = (): boolean => appEnvironment.openConnectionSettings !== undefined;

/** Opens the settings of a connection in the app; false when the app cannot. */
export const openConnectionSettings = (connectionId: number): boolean => {
  if (!appEnvironment.openConnectionSettings) return false;
  appEnvironment.openConnectionSettings(connectionId);
  return true;
};

/** The block field of the package's backend default (`WidgetBlockFieldNames::WIDGET_SELF_HYDRATION_KEY`). */
export const DEFAULT_WIDGET_SELF_HYDRATION_KEY_FIELD_NAME = "agentSpaceId";

/** The field of a widget block that carries the key of its agent space (`AgentsEnvironment.widgetSelfHydrationKeyFieldName`). */
export const getWidgetSelfHydrationKeyFieldName = (): string =>
  appEnvironment.widgetSelfHydrationKeyFieldName ?? DEFAULT_WIDGET_SELF_HYDRATION_KEY_FIELD_NAME;

/** The owner's text for a click on a widget of another agent space (`AgentsEnvironment.appendAnotherAgentSpaceToOwnerText`). */
export const appendAnotherAgentSpaceToOwnerText = (ownerText: string, anotherAgentSpaceKey: number): string =>
  appEnvironment.appendAnotherAgentSpaceToOwnerText
    ? appEnvironment.appendAnotherAgentSpaceToOwnerText(ownerText, anotherAgentSpaceKey)
    : ownerText;

/** The label of an agent space without a known name (`AgentsEnvironment.buildUnnamedAgentSpaceLabel`). */
export const buildUnnamedAgentSpaceLabel = (agentSpaceKey: number): string =>
  appEnvironment.buildUnnamedAgentSpaceLabel ? appEnvironment.buildUnnamedAgentSpaceLabel(agentSpaceKey) : `#${agentSpaceKey}`;

/** The sentence under a widget of another agent space (`AgentsEnvironment.buildWidgetOfAnotherAgentSpaceExplanation`). */
export const buildWidgetOfAnotherAgentSpaceExplanation = (agentSpaceLabel: string): string =>
  appEnvironment.buildWidgetOfAnotherAgentSpaceExplanation
    ? appEnvironment.buildWidgetOfAnotherAgentSpaceExplanation(agentSpaceLabel)
    : translateText("This widget shows data for %label%, not for what you currently have selected.", {
        label: agentSpaceLabel,
      });

/** The further sandbox and readiness names the app declares (`AgentsEnvironment.sandboxLegacyAliases`). */
export const getSandboxLegacyAliases = (): AgentsSandboxLegacyAliases => appEnvironment.sandboxLegacyAliases ?? {};

/** The package default of `AgentsEnvironment.widgetImageCaptureReadPathPrefix`. */
export const DEFAULT_WIDGET_IMAGE_CAPTURE_READ_PATH_PREFIX = "/api/";

/** The path prefix of the API reads a live widget image capture lets through (`AgentsEnvironment.widgetImageCaptureReadPathPrefix`). */
export const getWidgetImageCaptureReadPathPrefix = (): string =>
  appEnvironment.widgetImageCaptureReadPathPrefix ?? DEFAULT_WIDGET_IMAGE_CAPTURE_READ_PATH_PREFIX;

/** The app's widgets that draw a Google map (`AgentsEnvironment.googleMapWidgetNames`). */
export const getGoogleMapWidgetNames = (): readonly string[] => appEnvironment.googleMapWidgetNames ?? [];

/** The app's further widget click signal sources (`AgentsEnvironment.furtherWidgetClickSignalSources`). */
export const getFurtherWidgetClickSignalSources = (): readonly string[] =>
  appEnvironment.furtherWidgetClickSignalSources ?? [];

/** The app's further signal sources that owe no work (`AgentsEnvironment.furtherSignalSourcesThatOweNoWork`). */
export const getFurtherSignalSourcesThatOweNoWork = (): readonly string[] =>
  appEnvironment.furtherSignalSourcesThatOweNoWork ?? [];

/** The most files of one `AttachedFiles` block (`AgentsEnvironment.attachedFilesMax`; default 12, at most 50). */
export const getAttachedFilesMax = (): number => {
  const configuredMax = appEnvironment.attachedFilesMax;
  return typeof configuredMax === "number" && Number.isInteger(configuredMax) && configuredMax > 0 ? Math.min(50, configuredMax) : 12;
};

/** The canvases of the app's widgets (`AgentsEnvironment.furtherCanvasBehaviours`). */
export const getFurtherCanvasBehaviours = (): Readonly<Record<string, CanvasBehaviour>> =>
  appEnvironment.furtherCanvasBehaviours ?? {};

/** The account id of the person viewing the chat (`AgentsEnvironment.viewerAccountId`), or null when the app names none. */
export const getViewerAccountId = (): number | null => (typeof appEnvironment.viewerAccountId === "number" ? appEnvironment.viewerAccountId : null);

/**
 * Whether the viewer may use a control that only `ownerAccountId` may use: true when the app names no viewer (the
 * backend wrote the control for its owner only), else only for that account.
 */
export const isViewerTheAccount = (ownerAccountId: number | null): boolean => {
  const viewerAccountId = getViewerAccountId();
  return viewerAccountId === null || (ownerAccountId !== null && viewerAccountId === ownerAccountId);
};

/** The name the owner knows the agent by (`AgentsEnvironment.agentDisplayName`). */
export const getAgentDisplayName = (): string => appEnvironment.agentDisplayName ?? translateText("the assistant");

/** The name the app gives the agent (`AgentsEnvironment.agentDisplayName`), or null when it names none. */
export const findAgentDisplayName = (): string | null => {
  const agentDisplayName = appEnvironment.agentDisplayName?.trim();
  return agentDisplayName ? agentDisplayName : null;
};

/** Whether a widget in which the agent proposes a step shows the line naming the agent (`AgentsEnvironment.showsProposalEyebrow`; default true). */
export const showsProposalEyebrow = (): boolean => appEnvironment.showsProposalEyebrow !== false;

/** Reports a running turn of an open chat (`AgentsEnvironment.reportRunningTurn`); returns the release. */
export const reportRunningTurn = (): (() => void) | undefined => appEnvironment.reportRunningTurn?.();

/** Reports a crashed widget (`AgentsEnvironment.reportWidgetCrash`). */
export const reportWidgetCrash = (widgetName: string, error: Error, errorInfo: ErrorInfo): void => {
  appEnvironment.reportWidgetCrash?.(widgetName, error, errorInfo);
};
