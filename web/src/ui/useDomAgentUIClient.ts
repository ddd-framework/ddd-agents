import { useMemo, useRef } from "react";
import type { AgentUIState, AgentUIStateSource } from "./agent-ui-state";
import { type AgentWindowAdapterOptions, createAgentWindowAdapter } from "./agent-window";
import type { AgentUIClient } from "./AgentUIClient";
import {
  buildTargetRoute,
  CLIENT_TOOL_OUTCOMES,
  type ClientToolRequestHandler,
  type ScreenAdapters,
  type ScreenLocation,
  type ScreenNavigationBlocker,
  type ScreenNavigator,
  type ScreenOpenRequest,
  type ScreenTarget,
  type ScreenTargetFilter,
  type ScreenTargetSource,
  screenTargetFiltersOfTab,
} from "./client-tools";
import { DomScreenActor, type ScreenActionNote } from "./DomScreenActor";
import { DomScreenHighlighter, type DomScreenHighlighterOptions } from "./DomScreenHighlighter";
import { createDomScreenPathGuide } from "./DomScreenPathGuide";
import { AGENT_ATTRIBUTES, DomScreenReader, ScreenReferenceRegistry } from "./DomScreenReader";
import { createDomScreenTargetSource } from "./DomScreenTargetSource";
import { createDomScreenPictureCapturer } from "./screen-picture";
import { useAgentUIClient } from "./useAgentUIClient";

/** The texts of the DOM client; the application translates them (read at the call, so they follow a language change). */
export interface DomAgentUIClientTexts {
  /** The sentence the live region reads after a mark, e.g. "The assistant marked: End date" */
  announceMark: (labels: string[]) => string;
  /** The note beside the mark while the agent acts on the screen (`actOnScreen`), e.g. "The assistant opens this row" */
  describeAction?: ScreenActionNote;
  /** Where the agent window is, in the application's words, e.g. `full screen: it covers the page`; the screen read names it */
  describeAgentWindow?: () => string | null;
}

/**
 * The options of `useDomAgentUIClient()`. The first five are the application's part; the rest have DOM defaults. Every
 * function is read at the call, so an application may pass a new object on every render.
 */
export interface DomAgentUIClientOptions {
  /** Opens an href (path and query) with the application's router, e.g. `href => router.push(href)` */
  navigate: (href: string) => void;
  /** The path the user is on, without the basePath and the query */
  currentRoute: () => string;
  /** The main menu (entries `data-nav-key`, groups `data-nav-group`): the reader names it, the path guide lights its way */
  findMainMenu: () => Element | null;
  /** The agent window's modes (`createAgentWindowAdapter()`): steps aside before a screen opens or a mark, takes `setAgentWindowMode`; `asideMode` and `stepAsideFor` are read once */
  window: AgentWindowAdapterOptions;
  texts: DomAgentUIClientTexts;
  /** The screens the user may open; default the `data-agent-anchor` marks of the page (`createDomScreenTargetSource()`) */
  screenTargetSource?: ScreenTargetSource;
  /** Filters per target key, with their values: a declared filter replaces the mark's filter of the same key, others are added */
  filters?: Readonly<Record<string, readonly ScreenTargetFilter[]>>;
  /** Views per target key (`?view=`); replace the views of the mark */
  views?: Readonly<Record<string, readonly string[]>>;
  /** A navigator of the application instead of the default over `navigate` and the URL query */
  navigator?: ScreenNavigator;
  /** The content root the reader reads; default `<main>`, else `<body>` */
  findRoot?: () => Element | null;
  /** The elements of the way to a target, in order; default the menu groups above its entry and the entry */
  findPathElements?: (target: ScreenTarget, request: ScreenOpenRequest) => Element[];
  /** Why leaving the screen would lose the user's work; default an open modal dialog outside `data-agent-skip` */
  describeBlockers?: () => ScreenNavigationBlocker | null;
  /** `no`, or `yes (<form> (<fields>))`; default `unknown` */
  describeUnsavedChanges?: () => string;
  /** The URL filters of the open screen with their values; default from the open target's filters and the query */
  describeFilters?: () => string | null;
  /** Resolves once the screen settled (a list loaded); default: no `aria-busy="true"` in the root for a moment */
  settle?: () => Promise<void>;
  /** Scrolls a mark beside the agent window and reports each mark (`DomScreenHighlighter`) */
  highlighter?: Pick<DomScreenHighlighterOptions, "getOccludingRect" | "onHighlight">;
  /** The UI state the client reports; default the route, the tab and view of the open target, visibility */
  uiStateSource?: AgentUIStateSource;
  /** Whether the tab is visible; default `document.visibilityState` */
  isVisible?: () => boolean;
  /** Handlers of further request types */
  requestHandlers?: Record<string, ClientToolRequestHandler>;
}

/** The longest wait for an opened screen to arrive and settle. */
const SETTLE_MAX_MS = 6000;
/** How long the root must show no loading state. */
const SETTLE_QUIET_MS = 300;
const SETTLE_POLL_MS = 50;
const BUSY_SELECTOR = '[aria-busy="true"]';
const OPEN_MODAL_SELECTOR = 'dialog[open], [role="dialog"][aria-modal="true"], [role="alertdialog"][aria-modal="true"]';
const SKIP_SELECTOR = "[data-agent-skip]";

const wait = (milliseconds: number): Promise<void> => new Promise(resolve => setTimeout(resolve, milliseconds));

const isOnScreen = (element: Element): boolean => element.getClientRects().length > 0;

/** The filters and views an application declared for a target, over what its mark says. */
const withDeclaredFiltersAndViews = (target: ScreenTarget, options: DomAgentUIClientOptions): ScreenTarget => {
  const declaredFilters = options.filters?.[target.key];
  const declaredViews = options.views?.[target.key];
  if (!declaredFilters && !declaredViews) return target;
  let filters = target.filters;
  if (declaredFilters) {
    const declaredKeys = new Set(declaredFilters.map(filter => filter.key));
    filters = [...target.filters.filter(filter => !declaredKeys.has(filter.key)), ...declaredFilters];
  }
  return { ...target, filters, views: declaredViews ? [...declaredViews] : target.views };
};

/** The query of a URL as sorted `key=value` pairs, for comparing two queries. */
const queryPairs = (search: string): string[] =>
  Array.from(new URLSearchParams(search).entries()).map(([key, value]) => `${key}=${value}`);

interface MatchedScreenTarget {
  target: ScreenTarget;
  tab: string | null;
}

/** The target whose route pattern the path matches (a record id for every `:parameter`, optionally one of its tabs). */
const matchScreenTargetOfPath = (targets: ScreenTarget[], path: string): MatchedScreenTarget | null => {
  const pathSegments = path.split("?")[0].split("/").filter(segment => segment !== "");
  let best: { match: MatchedScreenTarget; parameterCount: number } | null = null;
  for (const target of targets) {
    const patternSegments = target.routePattern.split("/").filter(segment => segment !== "");
    const hasTab = pathSegments.length === patternSegments.length + 1;
    if (pathSegments.length !== patternSegments.length && !hasTab) continue;
    const matches = patternSegments.every((segment, index) => segment.startsWith(":") || segment === pathSegments[index]);
    if (!matches) continue;
    const tab = hasTab ? pathSegments[pathSegments.length - 1] : null;
    if (tab !== null && !target.tabs.includes(tab)) continue;
    const parameterCount = patternSegments.filter(segment => segment.startsWith(":")).length;
    if (best === null || parameterCount < best.parameterCount) best = { match: { target, tab }, parameterCount };
  }
  return best?.match ?? null;
};

/**
 * Whether a heading is shown: not inside a hidden, aria-hidden or never-read (`data-agent-skip`) subtree, and laid out
 * (display: none has no boxes)
 */
const isHeadingRendered = (heading: Element): boolean => {
  if (heading.closest(`[${AGENT_ATTRIBUTES.skip}], [hidden], [aria-hidden="true"]`)) return false;
  const htmlElement = heading as HTMLElement;
  return typeof htmlElement.getClientRects !== "function" || htmlElement.getClientRects().length > 0;
};

/**
 * The agent's UI client (`Agent.UI`) over the DOM, from the package's blocks: the targets of the `data-agent-anchor`
 * marks, a navigator over the application's router and the URL query, `DomScreenReader` with the main menu,
 * `DomScreenHighlighter`, `DomScreenActor` (the typed actions of `actOnScreen`), the picture capturer, the path guide
 * and the agent-window adapter, all sharing one reference registry. The application gives its router, its route, its
 * main menu, its window modes and its texts. One per mount of the agent window; hand the result to the conversation
 * client as `uiClient`.
 */
export const useDomAgentUIClient = (options: DomAgentUIClientOptions): AgentUIClient => {
  const optionsRef = useRef(options);
  optionsRef.current = options;

  const { adapters, uiStateSource } = useMemo(() => {
    const latest = (): DomAgentUIClientOptions => optionsRef.current;
    const defaultTargetSource = createDomScreenTargetSource();
    const listTargets = (): ScreenTarget[] =>
      (latest().screenTargetSource ?? defaultTargetSource).listTargets().map(target => withDeclaredFiltersAndViews(target, latest()));
    const findRoot = (): Element | null =>
      latest().findRoot?.() ?? (typeof document === "undefined" ? null : (document.querySelector("main") ?? document.body));
    const currentSearch = (): string => (typeof window === "undefined" ? "" : window.location.search);
    const currentLocation = (): ScreenLocation => {
      // the first h1 the page shows: a hidden one (a notice with display: none, hidden, aria-hidden) is no title
      const heading = Array.from(findRoot()?.querySelectorAll("h1") ?? []).find(isHeadingRendered);
      return {
        route: `${latest().currentRoute()}${currentSearch()}`,
        title: (heading?.textContent ?? "").trim() || (typeof document === "undefined" ? "" : document.title),
      };
    };
    const matchCurrentTarget = (): MatchedScreenTarget | null => matchScreenTargetOfPath(listTargets(), latest().currentRoute());
    // the open target with the filters of its open tab: what `setFilters` may set and the read names
    const currentTarget = (): ScreenTarget | null => {
      const match = matchCurrentTarget();
      return match ? { ...match.target, filters: screenTargetFiltersOfTab(match.target, match.tab) } : null;
    };
    const describeBlockers = (): ScreenNavigationBlocker | null => {
      const describe = latest().describeBlockers;
      if (describe) return describe();
      if (typeof document === "undefined") return null;
      const openModal = Array.from(document.querySelectorAll(OPEN_MODAL_SELECTOR)).find(element => element.closest(SKIP_SELECTOR) === null);
      return openModal
        ? { outcome: CLIENT_TOOL_OUTCOMES.dialogOpen, reason: "A dialog is open on the screen; the user closes it first." }
        : null;
    };
    const describeFilters = (): string | null => {
      const describe = latest().describeFilters;
      if (describe) return describe();
      const target = currentTarget();
      if (!target || target.filters.length === 0) return null;
      const query = new URLSearchParams(currentSearch());
      return target.filters.map(filter => (query.get(filter.key) ? `${filter.key}=${query.get(filter.key)}` : filter.key)).join(" · ");
    };
    /** Waits until `hasArrived` holds and the root shows no loading state for a moment (or the limit passed). */
    const settleAfter = async (hasArrived: () => boolean): Promise<void> => {
      const startedAt = Date.now();
      while (!hasArrived() && Date.now() - startedAt < SETTLE_MAX_MS) await wait(SETTLE_POLL_MS);
      const settle = latest().settle;
      if (settle) {
        await settle();
        return;
      }
      let quietSince: number | null = null;
      while (Date.now() - startedAt < SETTLE_MAX_MS) {
        if (findRoot()?.querySelector(BUSY_SELECTOR)) quietSince = null;
        else {
          quietSince ??= Date.now();
          if (Date.now() - quietSince >= SETTLE_QUIET_MS) return;
        }
        await wait(SETTLE_POLL_MS);
      }
    };
    const defaultNavigator: ScreenNavigator = {
      describeBlockers,
      currentLocation,
      currentTarget,
      open: async (target, request) => {
        const path = buildTargetRoute(target, request.recordIds, request.tab) ?? target.routePattern;
        const query = new URLSearchParams();
        for (const [key, value] of Object.entries(request.filters)) if (value !== "") query.set(key, value);
        const search = query.toString();
        latest().navigate(search ? `${path}?${search}` : path);
        const openedPairs = queryPairs(search);
        await settleAfter(() => {
          const currentPairs = queryPairs(currentSearch());
          return latest().currentRoute() === path && openedPairs.every(pair => currentPairs.includes(pair));
        });
        return currentLocation();
      },
      // only the given keys change; every other parameter of the URL stays
      applyFilters: async (_target, filters) => {
        const searchBefore = currentSearch();
        const query = new URLSearchParams(searchBefore);
        for (const [key, value] of Object.entries(filters)) {
          if (value === "") query.delete(key);
          else query.set(key, value);
        }
        const search = query.toString();
        if (`?${search}` === searchBefore || (search === "" && searchBefore === "")) return currentLocation();
        const path = latest().currentRoute();
        latest().navigate(search ? `${path}?${search}` : path);
        await settleAfter(() => currentSearch() !== searchBefore);
        return currentLocation();
      },
    };
    // the navigator of the application, when it brings one, read at every call
    const navigator: ScreenNavigator = {
      describeBlockers: () => (latest().navigator ?? defaultNavigator).describeBlockers(),
      currentLocation: () => (latest().navigator ?? defaultNavigator).currentLocation(),
      open: (target, request) => (latest().navigator ?? defaultNavigator).open(target, request),
    };
    Object.defineProperties(navigator, {
      currentTarget: {
        enumerable: true,
        get: () => {
          const active = latest().navigator ?? defaultNavigator;
          return active.currentTarget ? () => active.currentTarget?.() ?? null : undefined;
        },
      },
      applyFilters: {
        enumerable: true,
        get: () => {
          const active = latest().navigator ?? defaultNavigator;
          const applyFilters = active.applyFilters;
          return applyFilters ? (target: ScreenTarget, filters: Record<string, string>) => applyFilters.call(active, target, filters) : undefined;
        },
      },
    });
    const findPathElements = (target: ScreenTarget, request: ScreenOpenRequest): Element[] => {
      const find = latest().findPathElements;
      if (find) return find(target, request);
      const menu = latest().findMainMenu();
      if (!menu) return [];
      const escapedKey = typeof CSS !== "undefined" && typeof CSS.escape === "function" ? CSS.escape(target.key) : target.key;
      const entry = Array.from(menu.querySelectorAll(`[data-nav-key="${escapedKey}"], [data-agent-anchor="${escapedKey}"]`)).find(isOnScreen);
      if (!entry) return [];
      const groups: Element[] = [];
      for (let group = entry.parentElement?.closest("[data-nav-group]") ?? null; group && menu.contains(group); group = group.parentElement?.closest("[data-nav-group]") ?? null) {
        // a group of a list is the whole `<li>` with its entries: its row is the first child
        const row = group.tagName === "LI" ? (group.firstElementChild ?? group) : group;
        if (isOnScreen(row)) groups.unshift(row);
      }
      return [...groups, entry];
    };
    const registry = new ScreenReferenceRegistry();
    const highlighter = new DomScreenHighlighter({
      registry,
      announce: labels => latest().texts.announceMark(labels),
      getOccludingRect: () => latest().highlighter?.getOccludingRect?.() ?? null,
      onHighlight: event => latest().highlighter?.onHighlight?.(event),
    });
    const builtAdapters: ScreenAdapters = {
      targets: { listTargets },
      navigator,
      reader: new DomScreenReader({
        registry,
        findRoot,
        currentLocation: () => navigator.currentLocation(),
        describeUnsavedChanges: () => latest().describeUnsavedChanges?.() ?? "unknown",
        findNavigation: () => latest().findMainMenu(),
        describeAgentWindow: () => latest().texts.describeAgentWindow?.() ?? null,
        describeFilters,
      }),
      highlighter,
      actions: new DomScreenActor({
        registry,
        highlighter,
        currentLocation: () => navigator.currentLocation(),
        describeBlockers: () => navigator.describeBlockers(),
        describeAction: (action, label) => latest().texts.describeAction?.(action, label) ?? null,
        settle: () => settleAfter(() => true),
      }),
      isVisible: () => latest().isVisible?.() ?? (typeof document !== "undefined" && document.visibilityState === "visible"),
      picture: createDomScreenPictureCapturer(),
      pathGuide: createDomScreenPathGuide({ findPathElements, currentRoute: () => latest().currentRoute() }),
      // the modes and the functions are read at every call; the aside mode and the step-aside list at the mount
      agentWindow: createAgentWindowAdapter({
        get modes() {
          return latest().window.modes;
        },
        asideMode: latest().window.asideMode,
        stepAsideFor: latest().window.stepAsideFor,
        getMode: () => latest().window.getMode(),
        applyMode: mode => latest().window.applyMode(mode),
      }),
    };
    Object.defineProperty(builtAdapters, "requestHandlers", { enumerable: true, get: () => latest().requestHandlers });
    const builtUIStateSource: AgentUIStateSource = {
      readUIState: (): AgentUIState | null => {
        const source = latest().uiStateSource;
        if (source) return source.readUIState();
        const match = matchCurrentTarget();
        const view = new URLSearchParams(currentSearch()).get("view");
        return {
          routePath: latest().currentRoute(),
          tab: match?.tab ?? null,
          view: view !== null && match?.target.views.includes(view) ? view : null,
          visible: builtAdapters.isVisible(),
          capturedAt: new Date().toISOString(),
        };
      },
    };
    return { adapters: builtAdapters, uiStateSource: builtUIStateSource };
  }, []);

  return useAgentUIClient(adapters, uiStateSource);
};

