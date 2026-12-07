// @vitest-environment jsdom
import { act, cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, describe, expect, it } from "vitest";
import { AgentsConversationClientProvider } from "../../client/AgentsConversationClientContext";
import { createInMemoryAgentsConversationClient } from "../../client/testing/createInMemoryAgentsConversationClient";
import type { ConversationStepConfirmation } from "../../contract/conversation";
import { ConversationWidgetContext, defaultConversationWidgetCallbacks } from "../../renderer/ConversationWidgetCallbacksContext";
import { ContactChangeProposalConversationWidget } from "./ContactChangeProposalConversationWidget";
import { parseContactChangeProposalPayload } from "./shared/contact-change-proposal-payload";

/**
 * A contact write as it will run: an update shows each field before → after, a delete and a merge are destructive,
 * a merge shows both people with what is gained and lost, a label change names its people; Run goes through the
 * step-confirmation port. A block bound to nothing renders nothing.
 */
describe("ContactChangeProposal widget", () => {
  afterEach(() => cleanup());

  const openStep: ConversationStepConfirmation = {
    id: 5530,
    toolName: "updateContact",
    contentHash: "hash-5530",
    targetLine: "Change contact Marco Schulz",
    consequenceLine: "",
    targetText: null,
    consequenceText: null,
    status: "OPEN",
    expiresAt: null,
    answeredAt: null,
    resultExcerpt: null,
  };

  const buildClient = () =>
    createInMemoryAgentsConversationClient({
      conversations: [
        {
          conversation: {
            id: 7,
            agentSpaceKey: 3,
            runState: "IDLE",
            agentTurnOwedAt: null,
            title: "Contacts",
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
          stepConfirmations: [openStep],
        },
      ],
    });

  const renderProposal = (fields: Record<string, unknown>) =>
    render(
      <AgentsConversationClientProvider client={buildClient()}>
        <ConversationWidgetContext.Provider value={{ ...defaultConversationWidgetCallbacks, conversationId: 7 }}>
          <ContactChangeProposalConversationWidget payload={JSON.stringify(fields)} interactive messageId={10} />
        </ConversationWidgetContext.Provider>
      </AgentsConversationClientProvider>,
    );

  const binding = { stepConfirmationId: 5530, contentHash: "hash-5530" };

  it("shows each changed field before and after and runs the bound step", async () => {
    renderProposal({
      ...binding,
      changeKind: "UPDATE",
      contactName: "Marco Schulz",
      contactId: "people/c4821",
      changes: [
        { field: "phoneNumbers", before: "+49 561 700 21 30", after: "+49 561 700 21 45" },
        { field: "jobTitle", before: "Sales", after: "Head of sales" },
        { field: "notes", before: "Old note", after: "" },
      ],
      readAt: "2026-12-07T08:31:00+01:00",
    });
    const runButton = await screen.findByTestId("contact-change-proposal-widget-run");
    expect(screen.getByTestId("contact-change-proposal-widget-name").textContent).toBe("Marco Schulz");
    expect(screen.getByTestId("contact-change-proposal-widget-change-phoneNumbers-before").textContent).toBe("+49 561 700 21 30");
    expect(screen.getByTestId("contact-change-proposal-widget-change-phoneNumbers-after").textContent).toBe("+49 561 700 21 45");
    expect(screen.getByTestId("contact-change-proposal-widget-change-jobTitle").textContent).toContain("Job title");
    expect(screen.getByTestId("contact-change-proposal-widget-change-notes-after").textContent).toContain("(empty)");
    expect(runButton.textContent).toContain("Save the change");
    expect(runButton.querySelector('[data-icon="warning"]')).toBeNull();
    await act(async () => {
      fireEvent.click(runButton);
    });
    expect(screen.getByTestId("contact-change-proposal-widget-result")).toBeTruthy();
    expect(screen.queryByTestId("contact-change-proposal-widget-run")).toBeNull();
  });

  it("draws a delete as destructive and names only what goes", async () => {
    renderProposal({
      ...binding,
      changeKind: "DELETE",
      contactName: "Klaus Fischer",
      contactId: "people/c9",
      contact: { contactId: "people/c9", name: "Klaus Fischer", emailAddresses: ["k.fischer@old.example"], source: "CONTACTS" },
    });
    const runButton = await screen.findByTestId("contact-change-proposal-widget-run");
    expect(runButton.textContent).toContain("Delete the contact");
    expect(runButton.querySelector('[data-icon="warning"]')).not.toBeNull();
    expect(screen.getByTestId("contact-change-proposal-widget-change-emailAddresses-before").textContent).toBe("k.fischer@old.example");
    expect(screen.queryByTestId("contact-change-proposal-widget-change-emailAddresses-after")).toBeNull();
  });

  it("shows both people of a merge with what is gained and lost, destructive", async () => {
    renderProposal({
      ...binding,
      changeKind: "MERGE",
      contactName: "Marco Schulz",
      contactId: "people/c4821",
      donor: { contactId: "people/c2", name: "Mill orders", emailAddresses: ["orders@mill.example"] },
      survivor: { contactId: "people/c4821", name: "Marco Schulz", gains: [{ field: "emailAddresses", value: "orders@mill.example" }] },
      losses: [{ field: "notes", value: "Orders until noon" }, { field: "photo", value: "" }],
    });
    const runButton = await screen.findByTestId("contact-change-proposal-widget-run");
    expect(screen.getByTestId("contact-change-proposal-widget-donor").textContent).toContain("Mill orders");
    expect(screen.getByTestId("contact-change-proposal-widget-donor").textContent).toContain("Deleted after the merge");
    expect(screen.getByTestId("contact-change-proposal-widget-survivor").textContent).toContain("orders@mill.example");
    expect(screen.getByTestId("contact-change-proposal-widget-losses").textContent).toContain("Orders until noon");
    expect(screen.getByTestId("contact-change-proposal-widget-losses").textContent).toContain("photo");
    expect(runButton.textContent).toContain("Merge the contacts");
    expect(runButton.querySelector('[data-icon="warning"]')).not.toBeNull();
  });

  it("shows a new contact and a label change with its people", async () => {
    renderProposal({
      ...binding,
      changeKind: "CREATE",
      contactName: "Petra Vogel",
      contact: { name: "Petra Vogel", organization: "Hotel Lindenhof", emailAddresses: ["p.vogel@lindenhof.example"], groups: ["Key accounts"] },
    });
    expect((await screen.findByTestId("contact-change-proposal-widget-run")).textContent).toContain("Save the contact");
    expect(screen.getByTestId("contact-change-proposal-widget-change-organization-after").textContent).toBe("Hotel Lindenhof");
    expect(screen.queryByTestId("contact-change-proposal-widget-change-organization-before")).toBeNull();
    cleanup();

    renderProposal({
      ...binding,
      changeKind: "LINK",
      group: { groupId: "contactGroups/suppliers", name: "Suppliers", isNew: false },
      addContacts: [{ contactId: "people/c1", name: "Marco Schulz" }],
      removeContacts: [{ contactId: "people/c2", name: "Mill orders" }],
      unnamedMemberCount: 3,
    });
    expect((await screen.findByTestId("contact-change-proposal-widget-run")).textContent).toContain("Change the group");
    expect(screen.getByTestId("contact-change-proposal-widget-group").textContent).toContain("Suppliers");
    expect(screen.getByTestId("contact-change-proposal-widget-member-people/c1").textContent).toContain("Add Marco Schulz");
    expect(screen.getByTestId("contact-change-proposal-widget-member-people/c2").textContent).toContain("Remove Mill orders");
    expect(screen.getByTestId("contact-change-proposal-widget-unnamed-members").textContent).toContain("3");
  });

  it("names the account and the agent's reason as plain text, and shows the types on both sides of a change", async () => {
    renderProposal({
      ...binding,
      changeKind: "UPDATE",
      connection: "Anna (Google)",
      connectionAddress: "anna@example.org",
      provider: "GOOGLE",
      contactName: "Marco Schulz",
      reason: 'He sent his new number <img src=x onerror="alert(1)">',
      changes: [
        {
          field: "phoneNumbers",
          before: "+49 561 700 21 30, +49 171 555 01 23",
          after: "+49 171 555 01 23, +49 561 700 99",
          beforeValues: ["+49 561 700 21 30", "+49 171 555 01 23"],
          beforeTypes: ["work", "mobile"],
          afterValues: ["+49 171 555 01 23", "+49 561 700 99"],
          afterTypes: ["mobile", ""],
        },
      ],
    });
    await screen.findByTestId("contact-change-proposal-widget-run");
    expect(screen.getByTestId("contact-change-proposal-widget-connection-name").textContent).toBe("Anna (Google)");
    expect(screen.getByTestId("contact-change-proposal-widget-reason").textContent).toContain('<img src=x onerror="alert(1)">');
    expect(screen.getByTestId("contact-change-proposal-widget").querySelector("img")).toBeNull();
    const changeTestId = "contact-change-proposal-widget-change-phoneNumbers";
    expect(screen.getByTestId(`${changeTestId}-before-value-0`).textContent).toBe("+49 561 700 21 30");
    expect(screen.getByTestId(`${changeTestId}-before-value-0-type`).textContent).toBe("Work");
    expect(screen.getByTestId(`${changeTestId}-after-value-0-type`).textContent).toBe("Mobile");
    expect(screen.queryByTestId(`${changeTestId}-after-value-1-type`)).toBeNull();
  });

  it("keeps the types of a deleted person's values and of the merge sides", async () => {
    renderProposal({
      ...binding,
      changeKind: "DELETE",
      contactName: "Klaus Fischer",
      contact: { name: "Klaus Fischer", phoneNumbers: ["+49 30 1"], phoneNumberTypes: ["mobile"], source: "CONTACTS" },
    });
    await screen.findByTestId("contact-change-proposal-widget-run");
    expect(screen.getByTestId("contact-change-proposal-widget-change-phoneNumbers-before-value-0-type").textContent).toBe("Mobile");
    expect(screen.queryByTestId("contact-change-proposal-widget-reason")).toBeNull();
    cleanup();
    renderProposal({
      ...binding,
      changeKind: "MERGE",
      donor: { name: "Mill orders", emailAddresses: ["orders@mill.example"], emailAddressTypes: ["work"] },
      survivor: { name: "Marco Schulz" },
    });
    await screen.findByTestId("contact-change-proposal-widget-run");
    expect(screen.getByTestId("contact-change-proposal-widget-donor-type").textContent).toBe("Work");
  });

  it("only says it waits when bound to an approval request, and renders nothing unbound", () => {
    renderProposal({ approvalRequestId: 9, contentHash: "hash-9", changeKind: "DELETE", contactName: "Klaus Fischer" });
    expect(screen.getByTestId("contact-change-proposal-widget-awaiting-approval")).toBeTruthy();
    expect(screen.queryByTestId("contact-change-proposal-widget-run")).toBeNull();
    expect(parseContactChangeProposalPayload(JSON.stringify({ changeKind: "UPDATE", contactName: "X" }))).toBeNull();
    expect(parseContactChangeProposalPayload(JSON.stringify({ ...binding, changeKind: "RENAME" }))).toBeNull();
  });
});
