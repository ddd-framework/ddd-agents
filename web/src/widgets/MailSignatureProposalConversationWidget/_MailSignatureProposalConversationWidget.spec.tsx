// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, describe, expect, it } from "vitest";
import { MailSignatureProposalConversationWidget } from "./MailSignatureProposalConversationWidget";
import { parseMailSignatureProposalPayload } from "./mail-signature-proposal-payload";

/**
 * The signature found in the sent mails (RB AV-28): the proposed variant first with its evidence, "not found", the
 * other variants folded with their differences. Lines are plain text. A block without a variant renders nothing.
 */
describe("MailSignatureProposal widget", () => {
  afterEach(() => cleanup());

  const payload = {
    connection: "Max · Mail",
    connectionAddress: "max@example.org",
    provider: "GOOGLE",
    address: "max@example.org",
    mailsRead: 3,
    variants: [
      { lines: ["Max Beispiel", "Radbonus GmbH"], isProposed: false, mailsCarryingIt: 1, differences: ["+ Radbonus GmbH", "- www.radbonus.com"], exampleSubjects: [] },
      { lines: ["Max Beispiel", "<b>Partner</b>", "www.radbonus.com"], isProposed: true, mailsCarryingIt: 2, differences: [], exampleSubjects: ["Termin"] },
    ],
    notFound: ["address"],
    readAt: "2026-12-09T10:00:00+01:00",
  };

  it("shows the proposed variant first with its evidence and folds the others", () => {
    render(<MailSignatureProposalConversationWidget payload={JSON.stringify(payload)} messageId={1} />);
    expect(screen.getByTestId("mail-signature-proposal-widget-variant-0-lines").textContent).toBe("Max Beispiel\n<b>Partner</b>\nwww.radbonus.com");
    expect(screen.getByTestId("mail-signature-proposal-widget-variant-0-evidence").textContent).toBe("In 2 of 3 mails");
    expect(screen.getByTestId("mail-signature-proposal-widget-not-found").textContent).toContain("address");
    expect(screen.queryByTestId("mail-signature-proposal-widget-variant-1")).toBeNull();
    fireEvent.click(screen.getByTestId("mail-signature-proposal-widget-others-toggle"));
    expect(screen.getByTestId("mail-signature-proposal-widget-variant-1-differences").textContent).toContain("+ Radbonus GmbH");
  });

  it("renders nothing for a block without a variant", () => {
    expect(parseMailSignatureProposalPayload(JSON.stringify({ ...payload, variants: [] }))).toBeNull();
    const { container } = render(<MailSignatureProposalConversationWidget payload={JSON.stringify({ variants: [{ lines: [" "] }] })} messageId={1} />);
    expect(container.textContent).toBe("");
  });
});
