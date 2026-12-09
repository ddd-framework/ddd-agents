import type { StoryObj } from "@storybook/react";
import { useMemo, useState } from "react";
import { expect, userEvent, within } from "storybook/test";
import { AgentsProvider } from "../../provider/AgentsProvider";
import { Icon } from "../../provider/components";
import {
  type CanvasAction,
  type CanvasPrimaryIconAction,
  useCanvasActions,
  useCanvasCaption,
} from "../../renderer/canvas/canvas-head-context";
import { registerCanvasKind, unregisterCanvasKind } from "../../renderer/canvas/canvas-kinds";
import { type CanvasState, messageAnchor } from "../../renderer/canvas/canvas-state";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { CanvasPane } from "./CanvasPane";

/**
 * The canvas on a phone (`AgentsEnvironment.phoneLayout`) with the body's icon button beside "…"
 * (`useCanvasActions(actions, { primaryIconAction })`): the same 40 px round control in a 44 px target, named by its
 * label. The phone layout's width is set wide enough that every viewport of the story counts as a phone.
 */

const STORY_CANVAS_ID = "exampleStoryFolder";

const openCanvas: CanvasState = {
  canvasId: STORY_CANVAS_ID,
  instanceId: `${STORY_CANVAS_ID}:message:1`,
  anchor: messageAnchor(1),
  origin: "widgetClick",
  mountGeneration: 1,
};

/** How many actions the body reports: four put two under "…", two leave the icon button at the row's end. */
interface StoryFolderBodyOptions {
  actionCount: number;
  isSearchDisabled: boolean;
}

let storyFolderBodyOptions: StoryFolderBodyOptions = { actionCount: 4, isSearchDisabled: false };

const STORY_ACTION_LABELS = ["Upload", "New folder", "Show in files", "Share"];

const StoryFolderBody = () => {
  const { actionCount, isSearchDisabled } = storyFolderBodyOptions;
  const [isSearchOpen, setSearchOpen] = useState(false);
  useCanvasCaption("4 files, 1 folder");
  const actions = useMemo<readonly CanvasAction[]>(
    () =>
      STORY_ACTION_LABELS.slice(0, actionCount).map((label) => ({
        id: label.toLowerCase().replace(/ /g, "-"),
        label,
        onSelect: () => {},
      })),
    [actionCount],
  );
  const primaryIconAction = useMemo<CanvasPrimaryIconAction>(
    () => ({
      icon: <Icon name="search" pixelSize={18} />,
      label: "Search",
      onClick: () => setSearchOpen(true),
      testId: "example-canvas-search",
      isDisabled: isSearchDisabled,
    }),
    [isSearchDisabled],
  );
  useCanvasActions(actions, { primaryIconAction });
  return <p data-testid="example-canvas-search-state">{isSearchOpen ? "Search is open" : "Search is closed"}</p>;
};

const prepareStoryCanvas = (options: StoryFolderBodyOptions) => () => {
  storyFolderBodyOptions = options;
  registerCanvasKind({
    canvasId: STORY_CANVAS_ID,
    behaviour: { lifetime: "turn", layout: "split", narrowViewport: "overlay", fullBleed: false },
    body: StoryFolderBody,
  });
  return () => unregisterCanvasKind(STORY_CANVAS_ID);
};

const PhoneCanvas = () => (
  <AgentsProvider environment={{ phoneLayout: { maxWidthPx: 100000 } }}>
    <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, canvas: openCanvas, hostHasCanvasSurface: true }}>
      <CanvasPane messages={[]} label="Events 2026" />
    </ConversationWidgetContext.Provider>
  </AgentsProvider>
);

export default {
  title: "AI Conversations/Canvas/CanvasPane",
  component: PhoneCanvas,
  parameters: {
    layout: "fullscreen",
    controls: { exclude: /.*/g },
  },
};

type Story = StoryObj<typeof PhoneCanvas>;

/** Search as the icon button beside "…"; the two actions past the thumb's two under "…". */
export const PhoneIconButtonBesideMore: Story = {
  beforeEach: prepareStoryCanvas({ actionCount: 4, isSearchDisabled: false }),
  play: async ({ canvasElement }) => {
    const page = within(canvasElement);
    const iconButton = await page.findByRole("button", { name: "Search" }, { timeout: 2000 });
    const moreButton = page.getByTestId("agent-canvas-more");
    await expect(iconButton.nextElementSibling).toBe(moreButton);
    await expect(iconButton.getBoundingClientRect().width).toBe(moreButton.getBoundingClientRect().width);
    await expect(iconButton.getBoundingClientRect().height).toBe(moreButton.getBoundingClientRect().height);
    await userEvent.click(iconButton);
    await expect(page.getByTestId("example-canvas-search-state").textContent).toBe("Search is open");
  },
};

/** Only the thumb's two actions: no "…", the icon button closes the top row. */
export const PhoneIconButtonWithoutMore: Story = {
  beforeEach: prepareStoryCanvas({ actionCount: 2, isSearchDisabled: false }),
  play: async ({ canvasElement }) => {
    const page = within(canvasElement);
    const iconButton = await page.findByTestId("example-canvas-search", undefined, { timeout: 2000 });
    await expect(page.queryByTestId("agent-canvas-more")).toBeNull();
    await expect(iconButton.nextElementSibling).toBeNull();
  },
};

/** A disabled icon button: dimmed, it does not call its action. */
export const PhoneIconButtonDisabled: Story = {
  beforeEach: prepareStoryCanvas({ actionCount: 4, isSearchDisabled: true }),
  play: async ({ canvasElement }) => {
    const page = within(canvasElement);
    const iconButton = await page.findByTestId("example-canvas-search", undefined, { timeout: 2000 });
    await expect((iconButton as HTMLButtonElement).disabled).toBe(true);
    await expect(page.getByTestId("example-canvas-search-state").textContent).toBe("Search is closed");
  },
};
