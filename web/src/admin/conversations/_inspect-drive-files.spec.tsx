// @vitest-environment jsdom
import { act, cleanup, render, screen, waitFor } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { ConversationTranscriptMessage } from "../../chat/transcript/ConversationTranscript";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { createAgentsWidgetHydrationStateStore } from "../../renderer/widget-hydration/widget-hydration-state-store";
import {
  DRIVE_FILE_CARDS_READ_TIMEOUT_MS,
  type DriveFileCardsSource,
  registerDriveFileCardsSource,
  registerDriveFilesHydrator,
  unregisterDriveFileCardsSource,
} from "../../widgets/DriveFilesConversationWidget/shared/drive-file-cards-source";
import type { DriveFileCard } from "../../widgets/DriveFilesConversationWidget/shared/drive-files";

/**
 * The read-only view of a conversation (agent inspect: "View only, you are watching live") renders a row's widgets
 * read-only through the transcript renderer, without the chat around it. A `DriveFiles` card there must read its files
 * like in the chat: a source that needs the page's store binds it through `useSourceBinding`, and a read that never
 * settles ends in the error state with a retry, never in the skeleton forever.
 */

const ROW_TEXT = 'The report:\n\n```widget\n{"type":"DriveFiles","store":"drive","references":["drive/801"]}\n```\n';
const REPORT: DriveFileCard = { reference: "drive/801", name: "report.pdf", path: "out/report.pdf", contentType: "application/pdf", sizeBytes: 2048, urlsExpireAt: "2099-01-01 00:00:00" };

/** A source like a store-backed one: every read waits until the page bound its store. */
const buildSourceThatNeedsBinding = () => {
  let bindStore: (() => void) | null = null;
  const storeBound = new Promise<void>((resolve) => {
    bindStore = resolve;
  });
  const useSourceBinding = vi.fn(() => {
    bindStore?.();
  });
  const readFileCards = vi.fn(() => storeBound.then(() => [REPORT]));
  const source: DriveFileCardsSource = { readFileCards, readFileContent: vi.fn(), useSourceBinding };
  return { source, readFileCards, useSourceBinding };
};

const renderReadOnlyRow = () => render(<ConversationTranscriptMessage role="ASSISTANT" text={ROW_TEXT} messageId={77} />);

describe("DriveFiles in the read-only view of a conversation", () => {
  let environmentBefore: AgentsEnvironment;

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({ stateStore: createAgentsWidgetHydrationStateStore() });
    registerDriveFilesHydrator();
  });

  afterEach(() => {
    cleanup();
    vi.useRealTimers();
    unregisterDriveFileCardsSource();
    setAgentsEnvironment(environmentBefore);
  });

  it("binds the source where the row renders and shows the file the viewer may open", async () => {
    const { source, readFileCards, useSourceBinding } = buildSourceThatNeedsBinding();
    registerDriveFileCardsSource(source);
    renderReadOnlyRow();
    await waitFor(() => expect(screen.getAllByTestId("drive-files-widget-card")).toHaveLength(1));
    expect(useSourceBinding).toHaveBeenCalled();
    expect(readFileCards).toHaveBeenCalledTimes(1);
    expect(screen.getByText("report.pdf")).toBeTruthy();
  });

  it("shows a clear state for a file the viewer may not open", async () => {
    registerDriveFileCardsSource({ readFileCards: vi.fn(() => Promise.resolve([])), readFileContent: vi.fn() });
    renderReadOnlyRow();
    await waitFor(() => expect(screen.getByText("No file to show")).toBeTruthy());
  });

  it("ends a read that never settles in the error state with a retry, not in the skeleton", async () => {
    vi.useFakeTimers();
    registerDriveFileCardsSource({ readFileCards: vi.fn(() => new Promise<DriveFileCard[]>(() => {})), readFileContent: vi.fn() });
    renderReadOnlyRow();
    await act(async () => {
      await vi.advanceTimersByTimeAsync(DRIVE_FILE_CARDS_READ_TIMEOUT_MS + 1);
    });
    expect(screen.getByText("The files could not be loaded.")).toBeTruthy();
    expect(screen.getByTestId("drive-files-widget-retry")).toBeTruthy();
  });
});
