import React from "react";
import { Text } from "../../provider/components";
import styles from "./WidgetNotShownNotice.module.scss";

/**
 * The hast element name `remarkWidgetFencePlugin` gives a widget block whose JSON does not parse: lower case with a
 * hyphen, so it never meets a registered widget name (those are PascalCase).
 */
export const WIDGET_NOT_SHOWN_ELEMENT_NAME = "agents-widget-not-shown";

/** The attribute that carries the widget type the broken block names (read from its text), when it names one. */
export const WIDGET_NOT_SHOWN_TYPE_ATTRIBUTE = "data-widget-type";

/**
 * The visible notice in place of a widget block whose JSON does not parse — the owner sees that something was meant to
 * be shown instead of nothing. The agent loop asks the model once to repair such a block before its answer stands; this
 * notice is what is left when the repair failed (and a stored older answer). Carries no JSON and no control.
 */
export const WidgetNotShownNotice = (props: Record<string, unknown>) => {
  const widgetType = typeof props[WIDGET_NOT_SHOWN_TYPE_ATTRIBUTE] === "string" ? (props[WIDGET_NOT_SHOWN_TYPE_ATTRIBUTE] as string) : undefined;
  return (
    <div className={styles.notice} role="note" data-testid="widget-not-shown" data-widget-type={widgetType}>
      <Text>This widget could not be shown.</Text>
    </div>
  );
};
