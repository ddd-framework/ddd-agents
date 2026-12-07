// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, describe, expect, it } from "vitest";
import { ContactsListConversationWidget } from "./ContactsListConversationWidget";
import { CONTACTS_LIST_MAX_CONTACTS, parseContactsListPayload } from "./shared/contacts-list-payload";

/**
 * The people a search or a label holds: one row each (name, e-mail, number, organization, source), the account in the
 * head or the connection per row, the count, the "as of" line and the empty state.
 */
describe("ContactsList widget", () => {
  afterEach(() => cleanup());

  const block = {
    connectionId: 12,
    connection: "Anna (Google)",
    connectionAddress: "anna@example.org",
    provider: "GOOGLE",
    query: "mill",
    contacts: [
      {
        contactId: "people/c1",
        name: "Marco Schulz",
        primaryEmail: "marco@mill.example",
        primaryPhone: "+49 171 555 01 23",
        organization: "Mill Nordhessen",
        source: "CONTACTS",
      },
      { contactId: "otherContacts/o9", name: "Mill orders", primaryEmail: "orders@mill.example", source: "OTHER_CONTACTS" },
    ],
    hasMore: false,
    readAt: "2026-12-07T09:45:00+01:00",
  };
  const renderList = (fields: Record<string, unknown>) => render(<ContactsListConversationWidget payload={JSON.stringify(fields)} />);

  it("shows one row per person with its values and source", () => {
    renderList(block);
    expect(screen.getByTestId("contacts-list-widget-title").textContent).toContain("mill");
    expect(screen.getByTestId("contacts-list-widget-connection-name").textContent).toBe("Anna (Google)");
    expect(screen.getByTestId("contacts-list-widget-contact-people/c1-name").textContent).toBe("Marco Schulz");
    expect(screen.getByTestId("contacts-list-widget-contact-people/c1-email").textContent).toBe("marco@mill.example");
    expect(screen.getByTestId("contacts-list-widget-contact-people/c1-phone").textContent).toBe("+49 171 555 01 23");
    expect(screen.getByTestId("contacts-list-widget-contact-people/c1-organization").textContent).toBe("Mill Nordhessen");
    expect(screen.getByTestId("contacts-list-widget-contact-otherContacts/o9-source").textContent).toContain("Other contacts");
    expect(screen.queryByTestId("contacts-list-widget-contact-otherContacts/o9-phone")).toBeNull();
    expect(screen.getByTestId("contacts-list-widget-count").textContent).toContain("2");
    expect(screen.getByTestId("contacts-list-widget-as-of")).toBeTruthy();
    expect(screen.queryByTestId("contacts-list-widget-has-more")).toBeNull();
  });

  it("shows the types, names rows sharing an e-mail and expands a row to the card body it already holds", () => {
    renderList({
      ...block,
      contacts: [
        {
          contactId: "people/c1",
          name: "Marco Schulz",
          primaryEmail: "marco@mill.example",
          primaryEmailType: "work",
          primaryPhone: "+49 171 555 01 23",
          primaryPhoneType: "mobile",
          source: "CONTACTS",
          sameEmailAs: ["Mill orders"],
          details: {
            emailAddresses: ["marco@mill.example", "orders@mill.example"],
            emailAddressTypes: ["work", ""],
            jobTitle: "Head of sales",
            addresses: ["Mühlenweg 3, 34117 Kassel"],
            addressTypes: ["work"],
            notes: "Delivers on Tuesdays.",
          },
        },
        { contactId: "people/c2", name: "Mill orders", primaryEmail: "orders@mill.example", source: "CONTACTS", sameEmailAs: ["Marco Schulz"] },
      ],
    });
    const rowTestId = "contacts-list-widget-contact-people/c1";
    expect(screen.getByTestId(`${rowTestId}-email-type`).textContent).toBe("Work");
    expect(screen.getByTestId(`${rowTestId}-phone-type`).textContent).toBe("Mobile");
    expect(screen.getByTestId(`${rowTestId}-same-email`).textContent).toContain("Mill orders");
    expect(screen.getByTestId("contacts-list-widget-contact-people/c2-same-email").textContent).toContain("Marco Schulz");
    expect(screen.queryByTestId("contacts-list-widget-contact-people/c2-expand")).toBeNull();
    expect(screen.queryByTestId(`${rowTestId}-details`)).toBeNull();
    fireEvent.click(screen.getByTestId(`${rowTestId}-expand`));
    expect(screen.getByTestId(`${rowTestId}-details-email-1-value`).textContent).toBe("orders@mill.example");
    expect(screen.getByTestId(`${rowTestId}-details-address-0-type`).textContent).toBe("Work");
    expect(screen.getByTestId(`${rowTestId}-details-job-title`).textContent).toBe("Head of sales");
    expect(screen.getByTestId(`${rowTestId}-details-notes`).textContent).toBe("Delivers on Tuesdays.");
    fireEvent.click(screen.getByTestId(`${rowTestId}-expand`));
    expect(screen.queryByTestId(`${rowTestId}-details`)).toBeNull();
  });

  it("names the connection per row in a search over several connections", () => {
    renderList({
      query: "dora",
      contacts: [
        { contactId: "people/d1", name: "Dora Directory", source: "DIRECTORY", connection: "Anna (Google)" },
        { contactId: "people/d1", name: "Dora Directory", source: "DIRECTORY", connection: "Office" },
      ],
    });
    expect(screen.queryByTestId("contacts-list-widget-connection")).toBeNull();
    expect(screen.getByTestId("contacts-list-widget-contact-people/d1-connection").textContent).toBe("Anna (Google)");
    expect(screen.getByTestId("contacts-list-widget-contact-people/d1-1-connection").textContent).toBe("Office");
  });

  it("shows the label's name and an empty label", () => {
    renderList({ ...block, query: undefined, groupId: "contactGroups/suppliers", groupName: "Suppliers", contacts: [] });
    expect(screen.getByTestId("contacts-list-widget-title").textContent).toContain("Suppliers");
    expect(screen.getByTestId("contacts-list-widget-empty").textContent).toContain("label");
  });

  it("says that nothing matched the search", () => {
    renderList({ ...block, contacts: [] });
    expect(screen.getByTestId("contacts-list-widget-empty").textContent).toContain("mill");
    expect(screen.queryByTestId("contacts-list-widget-count")).toBeNull();
  });

  it("caps the rows, notes more and keeps a person's markup as text", () => {
    const rows = Array.from({ length: 30 }, (_, index) => ({ contactId: `people/c${index}`, name: `<b>Person ${index}</b>` }));
    const parsedPayload = parseContactsListPayload(JSON.stringify({ query: "p", contacts: rows }));
    expect(parsedPayload?.contacts).toHaveLength(CONTACTS_LIST_MAX_CONTACTS);
    expect(parsedPayload?.hasMore).toBe(true);
    renderList({ query: "p", contacts: rows });
    expect(screen.getByTestId("contacts-list-widget-has-more")).toBeTruthy();
    expect(screen.getByTestId("contacts-list-widget-contact-people/c0-name").textContent).toBe("<b>Person 0</b>");
    expect(screen.getByTestId("contacts-list-widget").querySelector("b")).toBeNull();
    expect(parseContactsListPayload(JSON.stringify({ query: "p" }))).toBeNull();
    cleanup();
    renderList({ query: "<i>mill</i>", contacts: [] });
    expect(screen.getByTestId("contacts-list-widget-title").textContent).toContain("<i>mill</i>");
    expect(screen.getByTestId("contacts-list-widget-empty").textContent).toContain("<i>mill</i>");
    expect(screen.getByTestId("contacts-list-widget").querySelector("i")).toBeNull();
    cleanup();
    renderList({ query: "p", contacts: [{ contactId: "people/c1", name: "P", source: "CONTACTS", sameEmailAs: ["<b>Q</b>"] }] });
    expect(screen.getByTestId("contacts-list-widget-contact-people/c1-same-email").textContent).toContain("<b>Q</b>");
    expect(screen.getByTestId("contacts-list-widget").querySelector("b")).toBeNull();
  });
});
