// @vitest-environment jsdom
import { cleanup, render, screen, waitFor } from "@testing-library/react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { AgentsProvider } from "../../provider/AgentsProvider";
import { StandaloneConversationWidgetProvider } from "../../renderer/ConversationWidgetCallbacksContext";
import {
  type FilePictureUrlOptions,
  type FilePreviewSource,
  type FilePreviewVariant,
  registerFilePreviewSource,
  unregisterFilePreviewSource,
  useFilePictureUrl,
} from "./file-preview-source";

afterEach(() => {
  cleanup();
  unregisterFilePreviewSource();
});

const Picture = ({ reference, variant = "THUMBNAIL", options }: { reference: string | null; variant?: FilePreviewVariant; options?: FilePictureUrlOptions }) => {
  const picture = useFilePictureUrl(reference, variant, options);
  return <span data-testid="picture" data-status={picture.status} data-url={picture.url ?? ""} />;
};

const registerRecordingSource = () => {
  const readPictureUrl = vi.fn<FilePreviewSource["readPictureUrl"]>(async (reference, variant, _signal, context) => `blob:${reference}/${variant}/${context?.agentSpaceKey ?? "none"}`);
  registerFilePreviewSource({ readPictureUrl });
  return readPictureUrl;
};

const readPictureUrlOfScreen = async () => {
  await waitFor(() => expect(screen.getByTestId("picture").dataset.status).toBe("loaded"));
  return screen.getByTestId("picture").dataset.url;
};

/** The pictures of files by reference: the host's source gets the agent space of the conversation as a context object. */
describe("useFilePictureUrl", () => {
  it("hands the source the chat's agent space", async () => {
    const readPictureUrl = registerRecordingSource();
    render(
      <StandaloneConversationWidgetProvider callbacks={{ chatAgentSpaceKey: 42 }}>
        <Picture reference="media/7" />
      </StandaloneConversationWidgetProvider>,
    );
    expect(await readPictureUrlOfScreen()).toBe("blob:media/7/THUMBNAIL/42");
    expect(readPictureUrl).toHaveBeenCalledWith("media/7", "THUMBNAIL", expect.any(AbortSignal), { agentSpaceKey: 42 });
  });

  it("falls back to the active agent space when the chat names none (0 is none)", async () => {
    registerRecordingSource();
    render(
      <AgentsProvider environment={{ useActiveAgentSpaceKey: () => 9 }}>
        <StandaloneConversationWidgetProvider callbacks={{ chatAgentSpaceKey: 0 }}>
          <Picture reference="media/7" variant="PREVIEW" />
        </StandaloneConversationWidgetProvider>
      </AgentsProvider>,
    );
    expect(await readPictureUrlOfScreen()).toBe("blob:media/7/PREVIEW/9");
  });

  it("passes an empty context outside any chat and agent space, and a widget's own agent space over the conversation's", async () => {
    const readPictureUrl = registerRecordingSource();
    const { unmount } = render(<Picture reference="media/7" />);
    expect(await readPictureUrlOfScreen()).toBe("blob:media/7/THUMBNAIL/none");
    expect(readPictureUrl).toHaveBeenLastCalledWith("media/7", "THUMBNAIL", expect.any(AbortSignal), {});
    unmount();
    render(
      <StandaloneConversationWidgetProvider callbacks={{ chatAgentSpaceKey: 42 }}>
        <Picture reference="media/7" options={{ agentSpaceKey: 5 }} />
      </StandaloneConversationWidgetProvider>,
    );
    expect(await readPictureUrlOfScreen()).toBe("blob:media/7/THUMBNAIL/5");
  });

  it("still takes a source written for three arguments", async () => {
    const threeArgumentSource: FilePreviewSource = { readPictureUrl: async (reference, variant, signal) => `blob:${reference}/${variant}/${signal.aborted}` };
    registerFilePreviewSource(threeArgumentSource);
    render(
      <StandaloneConversationWidgetProvider callbacks={{ chatAgentSpaceKey: 42 }}>
        <Picture reference="media/7" />
      </StandaloneConversationWidgetProvider>,
    );
    expect(await readPictureUrlOfScreen()).toBe("blob:media/7/THUMBNAIL/false");
  });

  it("says notConnected without a source", () => {
    render(<Picture reference="media/7" />);
    expect(screen.getByTestId("picture").dataset.status).toBe("notConnected");
  });
});
