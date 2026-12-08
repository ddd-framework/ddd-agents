// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, describe, expect, it } from "vitest";
import { AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, AgentsDesignLanguageScope } from "../../provider/design-language";
import { StandaloneConversationWidgetProvider } from "../../renderer/ConversationWidgetCallbacksContext";
import type { AttachedFile } from "./attached-files";
import { AttachedFilesStrip } from "./AttachedFilesStrip";

const FILES: AttachedFile[] = [{ reference: "drive/1", name: "plan.pdf", isImage: false }];

const inChat = (children: ReactNode) => (
  <StandaloneConversationWidgetProvider callbacks={{ chatAgentSpaceKey: 3 }}>{children}</StandaloneConversationWidgetProvider>
);

afterEach(() => cleanup());

describe("AttachedFilesStrip under the design language of one surface", () => {
  it("draws the composer's tiles inside an AgentsDesignLanguageScope, the chips outside it", () => {
    render(
      inChat(
        <>
          <AgentsDesignLanguageScope>
            <AttachedFilesStrip inComposer files={FILES} testId="scoped-strip" />
          </AgentsDesignLanguageScope>
          <AttachedFilesStrip inComposer files={FILES} testId="page-strip" />
        </>,
      ),
    );
    expect(screen.getByTestId("scoped-strip").tagName).toBe("UL");
    expect(screen.getByTestId("page-strip").tagName).toBe("DIV");
  });

  it("draws the message's gallery below a host element that carries the attribute", () => {
    const hostSurface = document.createElement("div");
    hostSurface.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, "");
    document.body.appendChild(hostSurface);
    try {
      render(inChat(<AttachedFilesStrip files={FILES} />), { container: hostSurface });
      expect(screen.getByTestId("attached-files-widget-file").tagName).not.toBe("DIV");
      expect(document.body.hasAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE)).toBe(false);
    } finally {
      cleanup();
      hostSurface.remove();
    }
  });
});
