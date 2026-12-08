// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, test, vi } from "vitest";
import { installPhoneLayout } from "../../phone/phone.spec-helper";
import { ConversationMessageInputAttachmentsPreviewStrip } from "./ConversationMessageInputAttachmentsPreviewStrip";

let undoPhoneLayout: () => void;
beforeEach(() => {
  undoPhoneLayout = installPhoneLayout();
});
afterEach(() => {
  cleanup();
  undoPhoneLayout();
});

describe("the attachments on a phone", () => {
  test("a count line, then one row per file with its state; remove and try again name the file", () => {
    const onRemoveAttachment = vi.fn();
    const onRetryAttachment = vi.fn();
    render(
      <ConversationMessageInputAttachmentsPreviewStrip
        attachments={[
          { attachmentId: "a", fileName: "workshop-roboter.jpg", fileSizeBytes: 3_400_000, mimeType: "image/jpeg", uploadStatus: "uploaded", uploadProgressPercent: 100 },
          { attachmentId: "b", fileName: "kursplan-winter-2026.pdf", mimeType: "application/pdf", uploadStatus: "uploading", uploadProgressPercent: 60 },
          { attachmentId: "c", fileName: "preisliste-2027.xlsx", uploadStatus: "failed", uploadProgressPercent: 0 },
        ]}
        onRemoveAttachment={onRemoveAttachment}
        onRetryAttachment={onRetryAttachment}
      />,
    );
    expect(screen.getByTestId("chat-input-attachments-count").textContent).toBe("3 files · 1 uploading1 not uploaded");
    expect(screen.getByTestId("chat-input-attachments-b-state").textContent).toBe("60 %");
    expect(screen.getByTestId("chat-input-attachments-c-state").textContent).toBe("Not uploaded");
    expect(screen.getByRole("group", { name: "preisliste-2027.xlsx, Not uploaded" })).toBeTruthy();
    expect(screen.queryByTestId("chat-input-attachments-a-retry-button")).toBeNull();
    fireEvent.click(screen.getByRole("button", { name: "Upload preisliste-2027.xlsx again" }));
    expect(onRetryAttachment).toHaveBeenCalledWith("c");
    fireEvent.click(screen.getByRole("button", { name: "Remove workshop-roboter.jpg" }));
    expect(onRemoveAttachment).toHaveBeenCalledWith("a");
  });

  test("one file is counted in the singular; no files, no list", () => {
    const { rerender } = render(
      <ConversationMessageInputAttachmentsPreviewStrip
        attachments={[{ attachmentId: "a", fileName: "a.pdf", uploadStatus: "uploaded", uploadProgressPercent: 100 }]}
        onRemoveAttachment={() => undefined}
      />,
    );
    expect(screen.getByTestId("chat-input-attachments-count").textContent).toBe("1 file");
    rerender(<ConversationMessageInputAttachmentsPreviewStrip attachments={[]} onRemoveAttachment={() => undefined} />);
    expect(screen.queryByTestId("chat-input-attachments-strip")).toBeNull();
  });
});
