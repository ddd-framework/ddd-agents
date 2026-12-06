// @vitest-environment jsdom
import { cleanup, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { StandaloneConversationWidgetProvider } from "../../renderer/ConversationWidgetCallbacksContext";
import { type FilePreviewSource, registerFilePreviewSource, unregisterFilePreviewSource } from "../_shared/file-preview-source";
import { AttachedFilesStrip } from "./AttachedFilesStrip";

afterEach(() => {
  cleanup();
  unregisterFilePreviewSource();
});

/** A folder chip reads no picture, also when a host's own file carries `isImage` beside `isFolder`. */
describe("AttachedFilesStrip with a folder", () => {
  it("asks the preview source only for the picture, never for the folder", async () => {
    const readPictureUrl = vi.fn<FilePreviewSource["readPictureUrl"]>(async (reference) => `blob:${reference}`);
    registerFilePreviewSource({ readPictureUrl });
    render(
      <StandaloneConversationWidgetProvider callbacks={{ chatAgentSpaceKey: 1 }}>
        <AttachedFilesStrip
          files={[
            { reference: "drive/40", name: "Shop", isImage: true, isFolder: true },
            { reference: "drive/41", name: "logo.png", isImage: true },
          ]}
        />
      </StandaloneConversationWidgetProvider>,
    );
    expect(screen.getAllByTestId("attached-files-widget-file")).toHaveLength(2);
    await waitFor(() => expect(readPictureUrl).toHaveBeenCalled());
    expect(readPictureUrl.mock.calls.map(([reference]) => reference)).toEqual(["drive/41"]);
  });
});
