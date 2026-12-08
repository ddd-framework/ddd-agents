// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen, within } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { AGENTS_DESIGN_LANGUAGE_ATTRIBUTE } from "../../provider/design-language";
import { StandaloneConversationWidgetProvider } from "../../renderer/ConversationWidgetCallbacksContext";
import { attachedFileUploadProgressOf } from "./attached-files";
import { AttachedFilesStrip } from "./AttachedFilesStrip";

const inChat = (children: ReactNode) => (
  <StandaloneConversationWidgetProvider callbacks={{ chatAgentSpaceKey: 3 }}>{children}</StandaloneConversationWidgetProvider>
);

afterEach(() => {
  cleanup();
  document.body.removeAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE);
});

describe("attachedFileUploadProgressOf", () => {
  it("reads the share, else the bytes, clamped; null when unknown or refused", () => {
    expect(attachedFileUploadProgressOf({ key: "a", name: "a", state: "uploading", progress: 0.42 })).toBe(0.42);
    expect(attachedFileUploadProgressOf({ key: "a", name: "a", state: "uploading", progress: 1.7 })).toBe(1);
    expect(attachedFileUploadProgressOf({ key: "a", name: "a", state: "uploading", progress: -1 })).toBe(0);
    expect(attachedFileUploadProgressOf({ key: "a", name: "a", state: "uploading", sentBytes: 250, totalBytes: 1000 })).toBe(0.25);
    expect(attachedFileUploadProgressOf({ key: "a", name: "a", state: "uploading", sentBytes: 250, totalBytes: 0 })).toBeNull();
    expect(attachedFileUploadProgressOf({ key: "a", name: "a", state: "uploading", progress: Number.NaN })).toBeNull();
    expect(attachedFileUploadProgressOf({ key: "a", name: "a", state: "uploading" })).toBeNull();
    expect(attachedFileUploadProgressOf({ key: "a", name: "a", state: { failed: "Too large" }, progress: 0.5 })).toBeNull();
  });
});

describe("the composer's tiles with the host's upload state", () => {
  beforeEach(() => document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, ""));

  it("fills the progress line to a known progress and names it; an unknown one keeps the running line", () => {
    render(
      inChat(
        <AttachedFilesStrip
          inComposer
          files={[]}
          uploads={[
            { key: "a", name: "team.jpg", state: "uploading", progress: 0.42 },
            { key: "b", name: "deck.pdf", state: "uploading", sentBytes: 3, totalBytes: 4 },
            { key: "c", name: "notes.txt", state: "uploading" },
          ]}
        />,
      ),
    );
    const [known, byBytes, unknown] = screen.getAllByTestId("attached-files-widget-upload");
    expect(within(known!).getByTestId("attached-files-widget-upload-upload-progress").getAttribute("data-progress")).toBe("0.42");
    expect(within(known!).getByTestId("attached-files-widget-upload-status").textContent).toBe("team.jpg: Uploading… 42%");
    expect(within(byBytes!).getByTestId("attached-files-widget-upload-upload-progress").getAttribute("data-progress")).toBe("0.75");
    expect(within(unknown!).getByTestId("attached-files-widget-upload-upload-progress").hasAttribute("data-progress")).toBe(false);
    expect(within(unknown!).getByTestId("attached-files-widget-upload-status").textContent).toBe("notes.txt: Uploading…");
  });

  it("removes a running upload with onCancelUpload, and offers retry per upload", () => {
    const onCancelUpload = vi.fn();
    const onDismissUpload = vi.fn();
    const onRetryUpload = vi.fn();
    render(
      inChat(
        <AttachedFilesStrip
          inComposer
          files={[]}
          uploads={[
            { key: "a", name: "team.jpg", state: "uploading", testId: "upload-team" },
            { key: "b", name: "banner.jpg", state: { failed: "The upload broke off" }, testId: "upload-banner" },
            { key: "c", name: "huge.mov", state: { failed: "Too large" }, canRetry: false, testId: "upload-huge" },
          ]}
          onCancelUpload={onCancelUpload}
          onDismissUpload={onDismissUpload}
          onRetryUpload={onRetryUpload}
        />,
      ),
    );
    fireEvent.click(screen.getByTestId("upload-team-remove-button"));
    expect(onCancelUpload).toHaveBeenCalledWith("a");
    expect(onDismissUpload).not.toHaveBeenCalled();
    fireEvent.click(screen.getByTestId("upload-banner-retry-button"));
    expect(onRetryUpload).toHaveBeenCalledWith("b");
    expect(screen.queryByTestId("upload-huge-retry-button")).toBeNull();
    fireEvent.click(screen.getByTestId("upload-huge-remove-button"));
    expect(onDismissUpload).toHaveBeenCalledWith("c");
  });

  it("gives each file's tile the host's test id", () => {
    render(
      inChat(
        <AttachedFilesStrip
          inComposer
          files={[
            { reference: "drive/1", name: "logo.png", isImage: false },
            { reference: "drive/2", name: "plan.pdf", isImage: false },
          ]}
          onRemove={() => undefined}
          testIdOfFile={(file) => `composer-file-${file.reference.replace("/", "-")}`}
        />,
      ),
    );
    expect(screen.getByTestId("composer-file-drive-1")).toBeTruthy();
    expect(screen.getByTestId("composer-file-drive-2-remove-button")).toBeTruthy();
  });

  it("draws the host's state line with its action below the tiles", () => {
    const onSelect = vi.fn();
    render(
      inChat(
        <AttachedFilesStrip
          inComposer
          files={[{ reference: "drive/1", name: "plan.pdf", isImage: false }]}
          statusLine={{ text: "The files are being checked…", isBusy: true, tone: "warning", action: { label: "Send anyway", onSelect } }}
        />,
      ),
    );
    const statusLine = screen.getByTestId("attached-files-widget-status-line");
    expect(statusLine.getAttribute("data-tone")).toBe("warning");
    expect(statusLine.getAttribute("role")).toBe("status");
    expect(statusLine.textContent).toContain("The files are being checked…");
    expect(screen.getByTestId("attached-files-widget-status-line-busy")).toBeTruthy();
    fireEvent.click(screen.getByTestId("attached-files-widget-status-line-action"));
    expect(onSelect).toHaveBeenCalledTimes(1);
  });
});

describe("the composer's chips without the design language", () => {
  it("cancels a running upload, names its progress and draws the state line", () => {
    const onCancelUpload = vi.fn();
    render(
      inChat(
        <AttachedFilesStrip
          inComposer
          files={[{ reference: "drive/1", name: "plan.pdf", isImage: false }]}
          uploads={[{ key: "a", name: "team.jpg", state: "uploading", progress: 0.5 }]}
          onCancelUpload={onCancelUpload}
          testIdOfFile={() => "chip-plan"}
          statusLine={{ text: "Checking" }}
        />,
      ),
    );
    expect(screen.getByTestId("chip-plan")).toBeTruthy();
    const upload = screen.getByTestId("attached-files-widget-upload");
    expect(upload.textContent).toContain("Uploading… 50%");
    fireEvent.click(within(upload).getByRole("button", { name: "Remove team.jpg" }));
    expect(onCancelUpload).toHaveBeenCalledWith("a");
    expect(screen.getByTestId("attached-files-widget-status-line").textContent).toContain("Checking");
  });

  it("shows no state line in the owner's message", () => {
    render(inChat(<AttachedFilesStrip files={[{ reference: "drive/1", name: "plan.pdf", isImage: false }]} statusLine={{ text: "Checking" }} />));
    expect(screen.queryByTestId("attached-files-widget-status-line")).toBeNull();
  });
});
