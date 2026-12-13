import { describe, expect, it } from "vitest";
import { packageConversationWidgets } from "./conversationWidgetRegistry";
import composedNodeSchema from "./widget-tree/composed-node-schema.json";

/**
 * Every widget type the module's backend writes (`composedNodeSchema.widgetTypes`, generated from the PHP widget
 * classes) has a renderer: a component the package registers itself, or an entry of the list below — a widget whose
 * component needs the host's api and words and is registered by the host with one call. A new backend widget without
 * either fails here instead of rendering nothing in every host (an unknown block is dropped without a trace).
 */
const WIDGET_TYPES_REGISTERED_BY_THE_HOST: Readonly<Record<string, string>> = {
  // `@mgamadeus/ddd-agents/admin/chat-widgets`: the approval reads and writes through the host's `createAgentSchedulesApi(…)`
  ScheduleOrderApproval: "registerScheduleOrderApprovalWidget",
  // `@mgamadeus/ddd-agents/admin/chat-widgets`: the hits draw with the rows of `@mgamadeus/ddd-admin-ui/search-hit`
  FileSearchResults: "registerFileSearchResultsWidget",
};

describe("a renderer for every widget type of the backend", () => {
  const packageWidgetNames = new Set(packageConversationWidgets.map((entry) => entry.name));

  it("names each one in the package's registry or in the list of host-registered widgets", () => {
    const withoutRenderer = composedNodeSchema.widgetTypes.filter(
      (widgetType) => !packageWidgetNames.has(widgetType) && WIDGET_TYPES_REGISTERED_BY_THE_HOST[widgetType] === undefined,
    );
    expect(withoutRenderer).toEqual([]);
  });

  it("lists no host-registered widget the package registers itself or the backend no longer writes", () => {
    const listedNames = Object.keys(WIDGET_TYPES_REGISTERED_BY_THE_HOST);
    expect(listedNames.filter((widgetType) => packageWidgetNames.has(widgetType))).toEqual([]);
    expect(listedNames.filter((widgetType) => !composedNodeSchema.widgetTypes.includes(widgetType))).toEqual([]);
  });
});
