import { createContext, type ReactNode, useCallback, useContext, useEffect, useLayoutEffect, useState, useSyncExternalStore } from "react";

/**
 * The attribute of the design-language opt-in: the package's opt-in stylesheet rules hang below an element that carries
 * it (`:where([data-agents-design-language])`, any value). A host sets it on `body` (the whole page) or on the element
 * of one surface (that surface only).
 */
export const AGENTS_DESIGN_LANGUAGE_ATTRIBUTE = "data-agents-design-language";

const DESIGN_LANGUAGE_SELECTOR = `[${AGENTS_DESIGN_LANGUAGE_ATTRIBUTE}]`;

/** The elements whose attribute the page-wide switch reads: the root element and `body`. */
const readDesignLanguageCarriers = (): Element[] =>
  typeof document === "undefined" ? [] : [document.documentElement, document.body].filter((element) => element != null);

const isDesignLanguageOnThePage = (): boolean =>
  readDesignLanguageCarriers().some((element) => element.hasAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE));

/**
 * Whether the design-language opt-in applies. Without an element: set on the page (`data-agents-design-language` on the
 * root element or on `body`). With an element: set on it or on its nearest ancestor that carries the attribute, as the
 * stylesheet's rules see it — the page's attribute included; an element not in the document reads the page. False on
 * the server. The same opt-in as the stylesheet's, read for the parts that change their markup under it, not only their
 * styles (the picture block of the own message, the composer's tiles).
 */
export const isAgentsDesignLanguageOn = (element?: Element | null): boolean => {
  if (element != null && element.isConnected) return element.closest(DESIGN_LANGUAGE_SELECTOR) !== null;
  return isDesignLanguageOnThePage();
};

// One observer for every reader: the attribute anywhere in the document (filtered, so other mutations cost nothing).
const designLanguageListeners = new Set<() => void>();
let designLanguageObserver: MutationObserver | null = null;

/** Calls `onChange` whenever the attribute is set, changed or removed on any element of the document. */
const subscribeToDesignLanguageAttribute = (onChange: () => void): (() => void) => {
  if (typeof MutationObserver === "undefined" || typeof document === "undefined") return () => undefined;
  designLanguageListeners.add(onChange);
  if (designLanguageObserver === null) {
    designLanguageObserver = new MutationObserver(() => {
      for (const listener of [...designLanguageListeners]) listener();
    });
    designLanguageObserver.observe(document.documentElement, {
      attributes: true,
      attributeFilter: [AGENTS_DESIGN_LANGUAGE_ATTRIBUTE],
      subtree: true,
    });
  }
  return () => {
    designLanguageListeners.delete(onChange);
    if (designLanguageListeners.size === 0 && designLanguageObserver !== null) {
      designLanguageObserver.disconnect();
      designLanguageObserver = null;
    }
  };
};

const isDesignLanguageOffOnTheServer = (): boolean => false;

/** Whether an `AgentsDesignLanguageScope` that is on surrounds the reader. */
const AgentsDesignLanguageScopeContext = createContext<boolean>(false);

export interface AgentsDesignLanguageScopeProps {
  /** Whether the design language applies inside. Default true. Off adds nothing: an outer scope or the page still apply. */
  isOn?: boolean;
  children?: ReactNode;
  className?: string;
  testId?: string;
}

/**
 * Switches the design language on for one surface: a wrapper without a box of its own (`display: contents`) that
 * carries `data-agents-design-language` (the stylesheet's opt-in for everything inside) and tells the markup switch
 * below it without a DOM read (`useAgentsDesignLanguage`). An element of the host's own that carries the attribute
 * does the same for the stylesheet; the markup below it follows through `useScopedAgentsDesignLanguage`.
 */
export const AgentsDesignLanguageScope = ({ isOn = true, children, className, testId }: AgentsDesignLanguageScopeProps) => {
  const isOuterScopeOn = useContext(AgentsDesignLanguageScopeContext);
  return (
    <AgentsDesignLanguageScopeContext.Provider value={isOuterScopeOn || isOn}>
      <div
        {...(isOn ? { [AGENTS_DESIGN_LANGUAGE_ATTRIBUTE]: "" } : {})}
        className={className}
        style={{ display: "contents" }}
        data-testid={testId}
      >
        {children}
      </div>
    </AgentsDesignLanguageScopeContext.Provider>
  );
};

/**
 * The markup switch of the design language: true inside an `AgentsDesignLanguageScope` that is on, or while
 * `data-agents-design-language` is set on the root element or on `body` ({@link isAgentsDesignLanguageOn}); re-renders
 * when the host sets or removes the attribute. No DOM read per render (the page's attribute is observed). One opt-in for
 * the styles and the markup, so a host switches both with one attribute. For the attribute on an element of the host's
 * own, use {@link useScopedAgentsDesignLanguage}.
 */
export const useAgentsDesignLanguage = (): boolean => {
  const isInScope = useContext(AgentsDesignLanguageScopeContext);
  const isPageOn = useSyncExternalStore(subscribeToDesignLanguageAttribute, isDesignLanguageOnThePage, isDesignLanguageOffOnTheServer);
  return isInScope || isPageOn;
};

/** What `useScopedAgentsDesignLanguage` answers: the switch, and the ref for the element it reads from. */
export interface AgentsScopedDesignLanguage {
  isOn: boolean;
  /** A callback ref: put it on the part's own root element. */
  ref: (element: Element | null) => void;
}

const useIsomorphicLayoutEffect = typeof document === "undefined" ? useEffect : useLayoutEffect;

/**
 * The markup switch read from the part's own place: on when `useAgentsDesignLanguage` is, or when the element the
 * returned `ref` is on — or its nearest ancestor — carries `data-agents-design-language` (a host that switched one
 * surface by setting the attribute on its element). The ancestors are read once when the element mounts or changes, and
 * again only when the attribute changes somewhere in the document (one shared observer); never per render. Before the
 * element mounts, and for a part that draws nothing, the answer is the scope's or the page's.
 */
export const useScopedAgentsDesignLanguage = (): AgentsScopedDesignLanguage => {
  const isOnByScopeOrPage = useAgentsDesignLanguage();
  const [element, setElement] = useState<Element | null>(null);
  const [isAncestorOn, setIsAncestorOn] = useState(false);
  const ref = useCallback((nextElement: Element | null) => setElement(nextElement), []);
  useIsomorphicLayoutEffect(() => {
    if (element === null) {
      setIsAncestorOn(false);
      return undefined;
    }
    const readAncestor = () => setIsAncestorOn(element.isConnected && element.closest(DESIGN_LANGUAGE_SELECTOR) !== null);
    readAncestor();
    return subscribeToDesignLanguageAttribute(readAncestor);
  }, [element]);
  return { isOn: isOnByScopeOrPage || isAncestorOn, ref };
};
