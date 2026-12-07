// @vitest-environment jsdom
import { cleanup, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { AgentsConversationClientProvider } from "../../../../client/AgentsConversationClientContext";
import { createInMemoryAgentsConversationClient } from "../../../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationStepConfirmation } from "../../../../contract/conversation";
import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../../../provider/environment";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../../../renderer/ConversationWidgetCallbacksContext";
import { OwnerStepConfirmationConversationWidget } from "../../OwnerStepConfirmationConversationWidget";
import { findStepPreviewBody } from "../step-preview-bodies";
import { DriveItemChangePreviewBody } from "./DriveItemChangePreviewBody";
import { findStepPreviewHeader } from "../step-preview-bodies";
import { describeDrivePlace, parseDriveItemChangePreview, readDriveItemChangeHeader, readSafeWebLink } from "./drive-item-change-preview";

/**
 * The drive change preview inside the step confirmation (D6): each change family draws its item, its folder line, its
 * excerpt, cells or names; every value is plain text; the provider's page is offered once the step ran, https only; a
 * preview kind the widget does not know leaves the two lines alone.
 */
describe("DRIVE_ITEM_CHANGE preview body", () => {
  let environmentBefore: AgentsEnvironment;
  const TEST_ID = "owner-step-confirmation-widget-preview";

  beforeEach(() => {
    environmentBefore = getAgentsEnvironment();
    setAgentsEnvironment({
      texts: { translate: (key, replacements) => `«${key.replace(/%(\w+)%/g, (whole, name: string) => String(replacements?.[name] ?? whole))}»` },
      useOwnerSettings: () => ({ locale: "en", dateLocale: "en-GB", timeZone: "UTC" }),
    });
  });
  afterEach(() => {
    cleanup();
    setAgentsEnvironment(environmentBefore);
  });

  const baseStep: ConversationStepConfirmation = {
    id: 41,
    toolName: "renameFile",
    contentHash: "hash-1",
    targetLine: 'rename "angebot_final_v3.docx" in the folder "Kunden/Berg" of the drive "Team-Ablage" to "Angebot Berg.docx"',
    consequenceLine: "only the name changes; the item keeps its folder and its content",
    targetText: null,
    consequenceText: null,
    status: "OPEN",
    expiresAt: null,
    answeredAt: null,
    resultExcerpt: null,
  };

  const angebot = {
    name: "angebot_final_v3.docx",
    kind: "FILE",
    mimeType: "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
    sizeBytes: 48211,
    modifiedAt: "2026-11-30T09:12:00+00:00",
    modifiedByName: "Anna Berg",
    webViewLink: "https://drive.google.com/file/d/file-angebot/view",
  };

  const renderBody = (data: Record<string, unknown>, step: ConversationStepConfirmation = baseStep) =>
    render(<DriveItemChangePreviewBody preview={{ kind: "DRIVE_ITEM_CHANGE", data }} stepConfirmation={step} testId={TEST_ID} />);

  it("is the package's body of the drive change kind", () => {
    expect(findStepPreviewBody("DRIVE_ITEM_CHANGE")).toBe(DriveItemChangePreviewBody);
    expect(findStepPreviewBody("SOMETHING_ELSE")).toBeNull();
  });

  it("names the step in its head: the change, the account with its provider, the count of a copy, the danger of a trash", () => {
    const header = (data: Record<string, unknown>) => findStepPreviewHeader({ kind: "DRIVE_ITEM_CHANGE", data });
    expect(findStepPreviewHeader({ kind: "SOMETHING_ELSE", data: {} })).toBeNull();
    expect(header({ change: "RENAME", connectionName: "Anna (Google)", provider: "GOOGLE", item: angebot, newName: "x.docx" })).toMatchObject({
      title: "Rename a file",
      kicker: "Anna (Google)",
      provider: "GOOGLE",
      capability: "FILES",
      isDestructive: false,
      titleContext: "one",
    });
    expect(header({ change: "MOVE", item: { name: "Archiv", kind: "FOLDER" } })?.title).toBe("Move a folder");
    expect(header({ change: "TRASH", item: angebot })?.isDestructive).toBe(true);
    expect(header({ change: "COPY_BATCH", itemCount: 7, itemNames: ["a.pdf"] })).toMatchObject({
      title: "Copy %count% file",
      titleReplacements: { count: 7 },
      titleContext: "other",
    });
    expect(readDriveItemChangeHeader({ kind: "DRIVE_ITEM_CHANGE", data: { change: "NOPE" } })).toBeNull();
  });

  it("RENAME: the old name struck, the new name, the item's facts and the folder it stays in", () => {
    renderBody({ change: "RENAME", driveName: "Team-Ablage", folderPath: "Kunden/Berg", item: angebot, newName: "Angebot Berg.docx" });
    expect(screen.getByTestId(`${TEST_ID}-from`)).toHaveTextContent("angebot_final_v3.docx");
    expect(screen.getByTestId(`${TEST_ID}-to`)).toHaveTextContent("Angebot Berg.docx");
    const facts = screen.getByTestId(`${TEST_ID}-item-facts`).textContent ?? "";
    expect(facts).toContain("DOCX");
    expect(facts).toContain("47.1 KB");
    expect(facts).toContain("by Anna Berg");
    expect(screen.getByTestId(`${TEST_ID}-place`)).toHaveTextContent("Team-Ablage › Kunden › Berg");
    expect(screen.queryByTestId(`${TEST_ID}-open`)).toBeNull();
  });

  it("MOVE: from the current folder to the target, or the target alone when the current one was not read", () => {
    renderBody({ change: "MOVE", driveName: "Team-Ablage", folderPath: "Kunden/Berg", toFolderPath: "Archiv", item: angebot });
    expect(screen.getByTestId(`${TEST_ID}-from`)).toHaveTextContent("Team-Ablage › Kunden › Berg");
    expect(screen.getByTestId(`${TEST_ID}-to`)).toHaveTextContent("Team-Ablage › Archiv");
    cleanup();
    renderBody({ change: "MOVE", driveName: "Team-Ablage", toFolderPath: "Archiv", item: angebot });
    expect(screen.queryByTestId(`${TEST_ID}-from`)).toBeNull();
    expect(screen.getByTestId(`${TEST_ID}-to`)).toHaveTextContent("Team-Ablage › Archiv");
    expect(screen.getByTestId(`${TEST_ID}-item-name`)).toHaveTextContent("angebot_final_v3.docx");
  });

  it("TRASH: the folder the item leaves, marked as destructive, and never a link to the trashed item", () => {
    renderBody({ change: "TRASH", driveName: "Team-Ablage", folderPath: "Preise", item: { ...angebot, name: "preisliste-2025.pdf" } }, { ...baseStep, status: "EXECUTED" });
    expect(screen.getByTestId(`${TEST_ID}-from`)).toHaveTextContent("Team-Ablage › Preise");
    expect(screen.queryByTestId(`${TEST_ID}-to`)).toBeNull();
    expect(screen.queryByTestId(`${TEST_ID}-open`)).toBeNull();
  });

  it("CREATE_FOLDER and CREATE_FILE: the new item and the folder it lands in; a new text as plain text", () => {
    renderBody({ change: "CREATE_FOLDER", driveName: "Team-Ablage", folderPath: "Bestellungen", item: { name: "Silvester 2026", kind: "FOLDER" } });
    expect(screen.getByTestId(`${TEST_ID}-item-name`)).toHaveTextContent("Silvester 2026");
    expect(screen.getByTestId(`${TEST_ID}-to`)).toHaveTextContent("Team-Ablage › Bestellungen");
    cleanup();
    const { container } = renderBody({
      change: "CREATE_FILE",
      driveName: "Team-Ablage",
      folderPath: "",
      item: { name: "notiz.txt", kind: "FILE", mimeType: "text/plain", sizeBytes: 31 },
      textExcerpt: 'Hallo <img src=x onerror="alert(1)"> **fett**\nzweite Zeile',
    });
    expect(screen.getByTestId(`${TEST_ID}-to`)).toHaveTextContent("Team-Ablage");
    expect(screen.getByTestId(`${TEST_ID}-excerpt`)).toHaveTextContent('Hallo <img src=x onerror="alert(1)"> **fett**');
    expect(container.querySelector("img")).toBeNull();
    expect(container.querySelector("strong")).toBeNull();
  });

  it("UPDATE_SHEET: the range and the cells as values, and how many rows are not shown", () => {
    renderBody({
      change: "UPDATE_SHEET",
      driveName: "Team-Ablage",
      folderPath: "Kunden",
      item: { name: "Bestellungen", kind: "GOOGLE_SHEET" },
      range: "Tabelle1!A1:B30",
      rows: [["Kunde", "Menge"], ["<b>Berg</b>", 3], [true, ""]],
      rowCount: 30,
    });
    expect(screen.getByTestId(`${TEST_ID}-rows-range`)).toHaveTextContent("Tabelle1!A1:B30");
    expect(screen.getByTestId(`${TEST_ID}-rows-row-1`)).toHaveTextContent("<b>Berg</b>3");
    expect(screen.getByTestId(`${TEST_ID}-rows-row-2`)).toHaveTextContent("TRUE");
    expect(screen.getByTestId(`${TEST_ID}-rows-more`)).toHaveTextContent("«and 27 more row»");
    expect(screen.getByTestId(`${TEST_ID}-item-facts`)).toHaveTextContent("«Spreadsheet»");
    expect(screen.getByTestId(`${TEST_ID}-place`)).toHaveTextContent("Team-Ablage › Kunden");
  });

  it("COMMENT: the start of the comment as plain text", () => {
    renderBody({ change: "COMMENT", driveName: "Team-Ablage", folderPath: "Kunden", item: angebot, commentExcerpt: "Bitte **Preis** prüfen" });
    expect(screen.getByTestId(`${TEST_ID}-excerpt`)).toHaveTextContent("Bitte **Preis** prüfen");
  });

  it("COPY_BATCH: the first names, how many more, and the folder the copy lands in", () => {
    renderBody({ change: "COPY_BATCH", driveName: "Meine Ablage", folderPath: "Buchhaltung/November", itemCount: 7, itemNames: ["Archiv/", "rechnung-1.pdf", "rechnung-2.pdf"] });
    expect(screen.getByTestId(`${TEST_ID}-item-0`)).toHaveTextContent("Archiv/");
    expect(screen.getByTestId(`${TEST_ID}-item-2`)).toHaveTextContent("rechnung-2.pdf");
    expect(screen.getByTestId(`${TEST_ID}-more`)).toHaveTextContent("«and 4 more item»");
    expect(screen.getByTestId(`${TEST_ID}-to`)).toHaveTextContent("Meine Ablage › Buchhaltung › November");
  });

  it("EXECUTED: offers the item's page at the provider, https only", () => {
    renderBody({ change: "RENAME", driveName: "Team-Ablage", item: angebot, newName: "Angebot Berg.docx" }, { ...baseStep, status: "EXECUTED" });
    const openLink = screen.getByTestId(`${TEST_ID}-open`);
    expect(openLink).toHaveAttribute("href", "https://drive.google.com/file/d/file-angebot/view");
    expect(openLink).toHaveAttribute("target", "_blank");
    expect(openLink).toHaveAttribute("rel", "noopener noreferrer");
    cleanup();
    renderBody({ change: "RENAME", item: { ...angebot, webViewLink: "javascript:alert(1)" }, newName: "x" }, { ...baseStep, status: "EXECUTED" });
    expect(screen.queryByTestId(`${TEST_ID}-open`)).toBeNull();
  });

  it("draws nothing for data that names no known change", () => {
    const { container } = renderBody({ change: "FORMAT_DISK", item: angebot });
    expect(container).toBeEmptyDOMElement();
  });

  it("parses defensively and names a place by its drive and folders", () => {
    expect(parseDriveItemChangePreview({ change: "RENAME", item: { name: "" }, rows: "x", itemNames: [1, "a"] })).toMatchObject({ item: null, rows: [], itemNames: ["a"] });
    expect(describeDrivePlace("Team", "Kunden/Berg")).toBe("Team › Kunden › Berg");
    expect(describeDrivePlace(null, "")).toBeNull();
    expect(readSafeWebLink("http://drive.google.com/x")).toBeNull();
    expect(readSafeWebLink(" https://drive.google.com/x ")).toBe("https://drive.google.com/x");
  });

  describe("inside the OwnerStepConfirmation widget", () => {
    const renderWidget = (step: ConversationStepConfirmation) => {
      const client = createInMemoryAgentsConversationClient({
        conversations: [
          {
            conversation: {
              id: 7,
              agentSpaceKey: 3,
              runState: "IDLE",
              agentTurnOwedAt: null,
              title: "Ablage",
              titleManuallyEdited: false,
              summary: null,
              created: null,
              updated: null,
              purposeName: null,
              initiatorType: null,
              scheduleId: null,
              entryPointKey: null,
              progressSteps: [],
            },
            messages: [],
            stepConfirmations: [step],
          },
        ],
      });
      render(
        <AgentsConversationClientProvider client={client}>
          <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: 7 }}>
            <OwnerStepConfirmationConversationWidget payload={JSON.stringify({ stepConfirmationId: 41, contentHash: "hash-1" })} interactive messageId={10} />
          </ConversationWidgetContext.Provider>
        </AgentsConversationClientProvider>,
      );
    };

    it("draws the drive change under its own head, the consequence below it", async () => {
      renderWidget({
        ...baseStep,
        preview: { kind: "DRIVE_ITEM_CHANGE", data: { change: "RENAME", connectionName: "Anna (Google)", provider: "GOOGLE", driveName: "Team-Ablage", item: angebot, newName: "Angebot Berg.docx" } },
      });
      expect(await screen.findByTestId(`${TEST_ID}-to`)).toHaveTextContent("Angebot Berg.docx");
      expect(screen.getByTestId("owner-step-confirmation-widget-head-title")).toHaveTextContent("«Rename a file»");
      expect(screen.getByTestId("owner-step-confirmation-widget-head-account")).toHaveTextContent("Anna (Google)");
      expect(screen.getByTestId("owner-step-confirmation-widget").textContent).not.toContain("rename \"angebot_final_v3.docx\"");
      expect(screen.getByTestId("owner-step-confirmation-widget").textContent).toContain("only the name changes");
      expect(screen.getByTestId("owner-step-confirmation-widget-run")).toBeInTheDocument();
    });

    it("keeps the two lines alone for a kind it does not know", async () => {
      renderWidget({ ...baseStep, preview: { kind: "TICKET_CHANGE", data: { change: "RENAME" } } });
      expect(await screen.findByTestId("owner-step-confirmation-widget-run")).toBeInTheDocument();
      expect(screen.queryByTestId(TEST_ID)).toBeNull();
      expect(screen.queryByTestId("owner-step-confirmation-widget-head")).toBeNull();
      expect(screen.getByTestId("owner-step-confirmation-widget").textContent).toContain("only the name changes");
    });
  });
});
