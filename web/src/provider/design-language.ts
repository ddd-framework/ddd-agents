import { useSyncExternalStore } from "react";

/**
 * The attribute of the design-language opt-in: the package's opt-in stylesheet rules hang below an element that carries
 * it (`:where([data-agents-design-language])`, any value). A host sets it typically on `body`, under its own switch.
 */
export const AGENTS_DESIGN_LANGUAGE_ATTRIBUTE = "data-agents-design-language";

/** The elements whose attribute the markup switch reads: the root element and `body` (where hosts set the opt-in). */
const readDesignLanguageCarriers = (): Element[] =>
  typeof document === "undefined" ? [] : [document.documentElement, document.body].filter((element) => element != null);

/**
 * Whether the design-language opt-in is set on the page: `data-agents-design-language` on the root element or on
 * `body`. False on the server. The same opt-in as the stylesheet's, read for the parts that change their markup under
 * it, not only their styles (the picture block of the own message, the composer's tiles).
 */
export const isAgentsDesignLanguageOn = (): boolean =>
  readDesignLanguageCarriers().some((element) => element.hasAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE));

const subscribeToDesignLanguageAttribute = (onChange: () => void): (() => void) => {
  if (typeof MutationObserver === "undefined") return () => undefined;
  const observer = new MutationObserver(onChange);
  for (const element of readDesignLanguageCarriers()) {
    observer.observe(element, { attributes: true, attributeFilter: [AGENTS_DESIGN_LANGUAGE_ATTRIBUTE] });
  }
  return () => observer.disconnect();
};

const isDesignLanguageOffOnTheServer = (): boolean => false;

/**
 * The markup switch of the design language: true while `data-agents-design-language` is set on the root element or on
 * `body` ({@link isAgentsDesignLanguageOn}); re-renders when the host sets or removes it. One opt-in for the styles and
 * the markup, so a host switches both with one attribute. An opt-in set on an inner element switches the styles below
 * it only; the markup follows the page-wide attribute.
 */
export const useAgentsDesignLanguage = (): boolean =>
  useSyncExternalStore(subscribeToDesignLanguageAttribute, isAgentsDesignLanguageOn, isDesignLanguageOffOnTheServer);
