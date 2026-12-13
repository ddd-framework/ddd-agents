import { registerCanvasKind } from "../renderer/canvas/canvas-kinds";
import { registerConversationWidgets } from "../renderer/conversationWidgetRegistry";
import { FILE_SEARCH_RESULTS_CANVAS_ID, FILE_SEARCH_RESULTS_WIDGET_TYPE } from "./file-search-results";
import {
  createFileSearchResultsCanvasBody,
  createFileSearchResultsConversationWidget,
  type FileSearchResultsWidgetOptions,
} from "./FileSearchResultsConversationWidget";

export type RegisterFileSearchResultsWidgetOptions = FileSearchResultsWidgetOptions;

// the widget registry refuses a name twice: registered once, the options of the latest call are read
let currentOptions: FileSearchResultsWidgetOptions = {};
let isWidgetRegistered = false;

const readCurrentOptions = (): FileSearchResultsWidgetOptions => currentOptions;

/**
 * Registers the chat widget of `FileSearchResults` (the hits of a `findFiles` call) and its canvas
 * (`fileSearchResults`, the whole list with choosing for the next message). Without it the block renders nothing. Call
 * it once, outside React, before the first chat. The widget reads through the conversation client's
 * `getConversationFileSearch` / `searchConversationFilesAgain` (the HTTP binding of the package has both; a host
 * binding adds them for `AgentConversationReadsTrait`'s routes). A later call replaces the options.
 */
export const registerFileSearchResultsWidget = (options: RegisterFileSearchResultsWidgetOptions = {}): void => {
  currentOptions = options;
  if (isWidgetRegistered) return;
  registerConversationWidgets([
    { name: FILE_SEARCH_RESULTS_WIDGET_TYPE, component: createFileSearchResultsConversationWidget(readCurrentOptions) },
  ]);
  registerCanvasKind({
    canvasId: FILE_SEARCH_RESULTS_CANVAS_ID,
    behaviour: { lifetime: "turn", layout: "split", narrowViewport: "overlay", fullBleed: false },
    body: createFileSearchResultsCanvasBody(readCurrentOptions),
    openedByWidgets: [FILE_SEARCH_RESULTS_WIDGET_TYPE],
  });
  isWidgetRegistered = true;
};
