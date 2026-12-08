// @vitest-environment jsdom
import { cleanup, render } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import type { ChatMessage } from "../../chat/chat-message";
import { buildComposerWidgetFenceBlock } from "../composer-widget-fence";
import { StandaloneConversationWidgetProvider } from "../ConversationWidgetCallbacksContext";
import { CanvasRestoreOnMount } from "./CanvasRestoreOnMount";
import { registerCanvasKind, unregisterCanvasKind } from "./canvas-kinds";
import { canvasInstanceIdForReference, messageAnchor } from "./canvas-state";
import { readStoredCanvas, storeOpenCanvas } from "./canvasStorage";

/** A drive file canvas opened from a file of the owner's message (`AttachedFiles`) restores like one a `DriveFiles` row opened. */
const CONVERSATION_ID = 9;
const CANVAS_ID = "exampleDriveFile";
const INSTANCE_ID = canvasInstanceIdForReference(CANVAS_ID, "drive/90");

const attachedFilesFence = buildComposerWidgetFenceBlock({
  composerWidgetId: "AttachedFiles",
  widgetName: "AttachedFiles",
  fields: { files: [{ reference: "drive/90", name: "plan.pdf", isImage: false }] },
});

const messagesWith = (...messages: ChatMessage[]): ChatMessage[] => messages.map((message) => ({ conversationId: CONVERSATION_ID, ...message }));

const renderRestore = (messages: ChatMessage[]) => {
  const openCanvas = vi.fn();
  render(
    <StandaloneConversationWidgetProvider callbacks={{ openCanvas }}>
      <CanvasRestoreOnMount conversationId={CONVERSATION_ID} messages={messages} />
    </StandaloneConversationWidgetProvider>,
  );
  return openCanvas;
};

const registerDriveFileKind = (lifetime: "turn" | "pinned") =>
  registerCanvasKind({
    canvasId: CANVAS_ID,
    behaviour: { lifetime, layout: "split", narrowViewport: "overlay", fullBleed: false },
    body: () => null,
    openedByWidgets: ["DriveFiles"],
  });

beforeEach(() => window.sessionStorage.clear());

afterEach(() => {
  cleanup();
  unregisterCanvasKind(CANVAS_ID);
  window.sessionStorage.clear();
});

describe("CanvasRestoreOnMount — a canvas an attached file opened", () => {
  it("restores the drive file canvas anchored on the owner's message that carries the file", () => {
    registerDriveFileKind("pinned");
    storeOpenCanvas(CONVERSATION_ID, { canvasId: CANVAS_ID, instanceId: INSTANCE_ID, anchor: messageAnchor(30), origin: "widgetClick", justDelivered: false });
    const openCanvas = renderRestore(
      messagesWith({ id: 30, role: "USER", message: `${attachedFilesFence}\nPlease read this` }, { id: 31, role: "ASSISTANT", message: "Done." }),
    );
    expect(openCanvas).toHaveBeenCalledWith(
      expect.objectContaining({ canvasId: CANVAS_ID, instanceId: INSTANCE_ID, anchor: messageAnchor(30), origin: "restoredAfterReload" }),
    );
  });

  it("restores a turn canvas of the newest owner message, and drops it once the owner wrote again", () => {
    registerDriveFileKind("turn");
    storeOpenCanvas(CONVERSATION_ID, { canvasId: CANVAS_ID, instanceId: INSTANCE_ID, anchor: messageAnchor(30), origin: "widgetClick", justDelivered: false });
    const openCanvas = renderRestore(
      messagesWith({ id: 30, role: "USER", message: attachedFilesFence }, { id: 31, role: "ASSISTANT", message: "Done." }),
    );
    expect(openCanvas).toHaveBeenCalledTimes(1);

    cleanup();
    storeOpenCanvas(CONVERSATION_ID, { canvasId: CANVAS_ID, instanceId: INSTANCE_ID, anchor: messageAnchor(30), origin: "widgetClick", justDelivered: false });
    const laterOpenCanvas = renderRestore(
      messagesWith(
        { id: 30, role: "USER", message: attachedFilesFence },
        { id: 31, role: "ASSISTANT", message: "Done." },
        { id: 32, role: "USER", message: "Next question" },
      ),
    );
    expect(laterOpenCanvas).not.toHaveBeenCalled();
    expect(readStoredCanvas(CONVERSATION_ID)).toBeNull();
  });

  it("drops the pointer when the owner's message carries no file", () => {
    registerDriveFileKind("pinned");
    storeOpenCanvas(CONVERSATION_ID, { canvasId: CANVAS_ID, instanceId: INSTANCE_ID, anchor: messageAnchor(30), origin: "widgetClick", justDelivered: false });
    const openCanvas = renderRestore(messagesWith({ id: 30, role: "USER", message: "Just text" }));
    expect(openCanvas).not.toHaveBeenCalled();
  });
});
