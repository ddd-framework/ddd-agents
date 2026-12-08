// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import { buildComposerWidgetFenceBlock } from "../../../renderer/composer-widget-fence";
import { type ConversationWidgetEntry, conversationWidgetRegistry } from "../../../renderer/conversationWidgetRegistry";
import type { PayloadConversationWidgetProps } from "../../../renderer/conversation-widget-props";
import { ConversationMessageUser } from "./ConversationMessageUser";

/** A widget of the owner's message learns which message it belongs to (a canvas it opens is anchored there). */
const MessageIdProbe = ({ messageId }: PayloadConversationWidgetProps) => (
  <span data-testid="message-id-probe">{messageId === undefined ? "none" : String(messageId)}</span>
);

const PROBE_ENTRIES: ConversationWidgetEntry[] = [
  { name: "MessageIdProbeAbove", component: MessageIdProbe, sentInCustomerMessage: true, customerMessagePlacement: "aboveBubble" },
  { name: "MessageIdProbeInside", component: MessageIdProbe, sentInCustomerMessage: true },
];

const withProbes = (run: () => void) => {
  conversationWidgetRegistry.widgets.push(...PROBE_ENTRIES);
  try {
    run();
  } finally {
    for (const entry of PROBE_ENTRIES) conversationWidgetRegistry.widgets.splice(conversationWidgetRegistry.widgets.indexOf(entry), 1);
  }
};

const fenceOf = (widgetName: string) =>
  buildComposerWidgetFenceBlock({ composerWidgetId: widgetName, widgetName, fields: { note: "x" } });

afterEach(() => cleanup());

describe("ConversationMessageUser — the message id reaches its widgets", () => {
  it("hands the message id to a widget above the bubble and inside it", () => {
    withProbes(() => {
      render(<ConversationMessageUser text={`${fenceOf("MessageIdProbeAbove")}\n${fenceOf("MessageIdProbeInside")}\nHello`} messageId={41} />);
      expect(screen.getAllByTestId("message-id-probe").map((probe) => probe.textContent)).toEqual(["41", "41"]);
    });
  });

  it("hands none while the message has no id yet", () => {
    withProbes(() => {
      render(<ConversationMessageUser text={`${fenceOf("MessageIdProbeAbove")}\nHello`} />);
      expect(screen.getByTestId("message-id-probe").textContent).toBe("none");
    });
  });
});
