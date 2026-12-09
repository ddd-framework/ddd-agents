// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, describe, expect, it } from "vitest";
import { buildMailSignatureDocument } from "../_shared/mail-signature/MailSignaturePreview";
import { MailSignatureDesignConversationWidget } from "./MailSignatureDesignConversationWidget";
import { parseMailSignatureDesignPayload } from "./mail-signature-design-payload";

/**
 * The signature variants (RB AV-29): a tab per variant, the chosen one light and dark in sandboxed frames and as text,
 * its checks. Nothing is stored. A block without a design renders nothing.
 */
describe("MailSignatureDesign widget", () => {
  afterEach(() => cleanup());

  const payload = {
    address: "max@example.org",
    designs: [
      { label: "A", layout: "PLAIN", html: "<div>Max</div>", text: "Max", readsWithoutPictures: true, notes: [] },
      { label: "B", layout: "COLOR_BAR", html: "<table><tr><td>Max</td></tr></table>", text: "Max", accentColor: "#06d6e3", contrastOnLight: 1.6, contrastOnDark: 11, readsWithoutPictures: true, notes: ["weak"] },
    ],
  };

  it("shows the chosen variant light, dark and as text, and switches variants with their checks", () => {
    render(<MailSignatureDesignConversationWidget payload={JSON.stringify(payload)} messageId={1} />);
    expect(screen.getByTestId("mail-signature-design-widget-chosen").getAttribute("data-design-label")).toBe("A");
    expect(screen.getByTestId("mail-signature-design-widget-light").getAttribute("sandbox")).toBe("");
    expect(screen.getByTestId("mail-signature-design-widget-dark").getAttribute("srcdoc")).toContain("#1f1f1f");
    expect(screen.getByTestId("mail-signature-design-widget-text").textContent).toBe("-- \nMax");
    expect(screen.getByTestId("mail-signature-design-widget-checks").textContent).toContain("Readable without pictures");
    fireEvent.click(screen.getByTestId("mail-signature-design-widget-tab-B"));
    expect(screen.getByTestId("mail-signature-design-widget-chosen").getAttribute("data-design-label")).toBe("B");
    expect(screen.getByTestId("mail-signature-design-widget-checks").textContent).toContain("Accent colours only the bar");
  });

  it("builds a frame document that loads nothing but https and inline pictures", () => {
    const document = buildMailSignatureDocument("<b>x</b>", "light");
    expect(document).toContain("default-src 'none'; img-src https: data:");
    expect(document).toContain("#ffffff");
  });

  it("renders nothing for a block without a design and drops an unsafe accent", () => {
    expect(parseMailSignatureDesignPayload(JSON.stringify({ designs: [] }))).toBeNull();
    expect(parseMailSignatureDesignPayload(JSON.stringify({ designs: [{ text: "Max", accentColor: "red;x" }] }))?.designs[0]?.accentColor).toBeNull();
  });
});
