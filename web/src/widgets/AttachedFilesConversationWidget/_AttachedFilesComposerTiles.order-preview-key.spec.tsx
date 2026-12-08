// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import type { ReactNode } from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { AGENTS_DESIGN_LANGUAGE_ATTRIBUTE } from "../../provider/design-language";
import { StandaloneConversationWidgetProvider } from "../../renderer/ConversationWidgetCallbacksContext";
import { type AttachedFile, type AttachedFileUpload, attachedFileUploadPreviewUrlOf } from "./attached-files";
import { ATTACHED_FILES_COMPOSER_TILES_SLOT } from "./AttachedFilesComposerTiles";
import { AttachedFilesStrip } from "./AttachedFilesStrip";

const inChat = (children: ReactNode) => (
  <StandaloneConversationWidgetProvider callbacks={{ chatAgentSpaceKey: 3 }}>{children}</StandaloneConversationWidgetProvider>
);

const composer = (files: AttachedFile[], uploads: AttachedFileUpload[]) =>
  inChat(<AttachedFilesStrip inComposer files={files} uploads={uploads} onRemove={() => undefined} onCancelUpload={() => undefined} />);

const tileKeys = () =>
  Array.from(screen.getByTestId("attached-files-widget").querySelectorAll(":scope > li")).map((tile) => tile.getAttribute("data-key"));

afterEach(() => {
  cleanup();
  document.body.removeAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE);
});

describe("attachedFileUploadPreviewUrlOf", () => {
  it.each([
    ["blob:https://app.example/1f0c", "blob:https://app.example/1f0c"],
    ["data:image/png;base64,iVBOR", "data:image/png;base64,iVBOR"],
    ["https://cdn.example/p.jpg", "https://cdn.example/p.jpg"],
    [" /previews/7.jpg ", "/previews/7.jpg"],
    ["javascript:alert(1)", null],
    ["data:text/html,<b>x</b>", null],
    ["//other.example/p.jpg", null],
    ["/\\other.example/p.jpg", null],
    ["/\t/other.example/p.jpg", null],
    ["/pre\nviews/7.jpg", null],
    ["<img src=x>", null],
    ["", null],
  ])("takes %s as %s", (previewUrl, expected) => {
    expect(attachedFileUploadPreviewUrlOf({ key: "a", name: "a.jpg", state: "uploading", previewUrl })).toBe(expected);
  });
});

describe("the composer's tiles: one order, preview, data-key, data-slot", () => {
  beforeEach(() => document.body.setAttribute(AGENTS_DESIGN_LANGUAGE_ATTRIBUTE, ""));

  it("keeps a tile's place when its upload finishes", () => {
    const { rerender } = render(
      composer([{ reference: "drive/1", name: "a.pdf", isImage: false }], [
        { key: "u1", name: "one.jpg", state: "uploading" },
        { key: "u2", name: "two.jpg", state: "uploading", fileReference: "drive/22" },
      ]),
    );
    expect(tileKeys()).toEqual(["drive/1", "u1", "u2"]);
    rerender(
      composer(
        [
          { reference: "drive/1", name: "a.pdf", isImage: false },
          { reference: "drive/22", name: "two.jpg", isImage: true },
        ],
        [{ key: "u1", name: "one.jpg", state: "uploading" }],
      ),
    );
    expect(tileKeys()).toEqual(["drive/1", "u1", "drive/22"]);
    // the first upload finishes too, its file carries its name: it takes the upload's place
    rerender(
      composer(
        [
          { reference: "drive/1", name: "a.pdf", isImage: false },
          { reference: "drive/22", name: "two.jpg", isImage: true },
          { reference: "drive/21", name: "one.jpg", isImage: true },
        ],
        [],
      ),
    );
    expect(tileKeys()).toEqual(["drive/1", "drive/21", "drive/22"]);
  });

  it("shows an upload's preview as its picture, only in an img, and falls back to the type mark", () => {
    render(
      composer([], [
        { key: "u1", name: "team.jpg", state: "uploading", previewUrl: "blob:https://app.example/1", testId: "upload-team" },
        { key: "u2", name: "notes.txt", state: "uploading", previewUrl: "javascript:alert(1)", testId: "upload-notes" },
      ]),
    );
    const preview = screen.getByTestId("upload-team-preview");
    expect(preview.tagName).toBe("IMG");
    expect(preview.getAttribute("src")).toBe("blob:https://app.example/1");
    expect(screen.queryByTestId("upload-notes-preview")).toBeNull();
    fireEvent.error(preview);
    expect(screen.queryByTestId("upload-team-preview")).toBeNull();
    expect(screen.getByTestId("upload-team").textContent).toContain("JPG");
  });

  it("puts the file's reference or the upload's key on each tile as data-key", () => {
    render(
      composer([{ reference: "drive/1", name: "a.pdf", isImage: false }], [{ key: "u1", name: "b.pdf", state: { failed: "Too large" } }]),
    );
    expect(screen.getByTestId("attached-files-widget-file").getAttribute("data-key")).toBe("drive/1");
    expect(screen.getByTestId("attached-files-widget-upload").getAttribute("data-key")).toBe("u1");
  });

  it("marks the list with its data-slot", () => {
    render(composer([{ reference: "drive/1", name: "a.pdf", isImage: false }], []));
    expect(screen.getByTestId("attached-files-widget").getAttribute("data-slot")).toBe(ATTACHED_FILES_COMPOSER_TILES_SLOT);
    expect(ATTACHED_FILES_COMPOSER_TILES_SLOT).toBe("attached-files-composer-tiles");
  });
});

describe("the composer's chips without the design language", () => {
  it("carry data-key too", () => {
    render(composer([{ reference: "drive/1", name: "a.pdf", isImage: false }], [{ key: "u1", name: "b.pdf", state: "uploading" }]));
    expect(screen.getByTestId("attached-files-widget-file").getAttribute("data-key")).toBe("drive/1");
    expect(screen.getByTestId("attached-files-widget-upload").getAttribute("data-key")).toBe("u1");
  });
});
