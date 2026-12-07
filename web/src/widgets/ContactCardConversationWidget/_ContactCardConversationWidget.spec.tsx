// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import React from "react";
import { afterEach, describe, expect, it, vi } from "vitest";
import { AgentsProvider } from "../../provider/AgentsProvider";
import { getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";
import { ContactCardConversationWidget } from "./ContactCardConversationWidget";
import { CONTACT_CARD_MAX_VALUES, parseContactCardPayload } from "./shared/contact-card-payload";
import { buildContactInitials, formatContactBirthday, readSafeWebLink } from "./shared/contact-values";

/**
 * The person `getContact` read: initials (never a photo), the values one per row, labels, notes as plain text, the
 * read-only line of the directory, the "as of" line and only an https page of the provider as a link.
 */
describe("ContactCard widget", () => {
  afterEach(() => cleanup());

  const contact = {
    contactId: "people/c4821",
    name: "Marco Schulz",
    emailAddresses: ["marco@mill.example", "orders@mill.example"],
    phoneNumbers: ["+49 561 700 21 30"],
    organization: "Mill Nordhessen",
    jobTitle: "Head of sales",
    addresses: ["Mühlenweg 3, 34117 Kassel"],
    birthday: "1975-04-07",
    websites: ["https://mill.example"],
    notes: "Delivers on Tuesdays.",
    groups: ["Suppliers", "Organic"],
    source: "CONTACTS",
    webLink: "https://contacts.google.com/person/c4821",
    hasPhoto: true,
  };
  const block = {
    connectionId: 12,
    connection: "Anna (Google)",
    connectionAddress: "anna@example.org",
    provider: "GOOGLE",
    contact,
    readAt: "2026-12-07T09:44:00+01:00",
  };
  const renderCard = (fields: Record<string, unknown>) => render(<ContactCardConversationWidget payload={JSON.stringify(fields)} />);

  it("shows the person with every value on its own row", () => {
    renderCard(block);
    expect(screen.getByTestId("contact-card-widget-name").textContent).toBe("Marco Schulz");
    expect(screen.getByTestId("contact-card-widget-organization").textContent).toBe("Head of sales · Mill Nordhessen");
    expect(screen.getByTestId("contact-card-widget-email-1").textContent).toContain("orders@mill.example");
    expect(screen.getByTestId("contact-card-widget-phone-0").textContent).toContain("+49 561 700 21 30");
    expect(screen.getByTestId("contact-card-widget-address-0").textContent).toContain("Kassel");
    expect(screen.getByTestId("contact-card-widget-birthday").textContent).toContain("1975");
    expect(screen.getByTestId("contact-card-widget-website-0").textContent).toContain("https://mill.example");
    expect(screen.getByTestId("contact-card-widget-groups").textContent).toContain("Suppliers");
    expect(screen.getByTestId("contact-card-widget-notes").textContent).toBe("Delivers on Tuesdays.");
    expect(screen.getByTestId("contact-card-widget-connection-name").textContent).toBe("Anna (Google)");
    expect(screen.getByTestId("contact-card-widget-as-of").textContent).toContain("As of");
    expect(screen.getByTestId("contact-card-widget-avatar").textContent).toBe("MS");
    const openLink = screen.getByTestId("contact-card-widget-open") as HTMLAnchorElement;
    expect(openLink.href).toBe("https://contacts.google.com/person/c4821");
    expect(openLink.target).toBe("_blank");
    expect(openLink.rel).toBe("noopener noreferrer");
    expect(screen.getByTestId("contact-card-widget-email-0-copy")).toBeTruthy();
  });

  it("never loads anything a contact carries: notes with markup and websites stay text, no image, no other link", () => {
    renderCard({ ...block, contact: { ...contact, notes: '<img src=x onerror="alert(1)"> [click](https://evil.example)', webLink: "javascript:alert(1)" } });
    const root = screen.getByTestId("contact-card-widget");
    expect(root.querySelector("img")).toBeNull();
    expect(screen.getByTestId("contact-card-widget-notes").textContent).toContain("<img src=x");
    expect(root.querySelectorAll("a")).toHaveLength(0);
    expect(screen.queryByTestId("contact-card-widget-open")).toBeNull();
  });

  it("hands the provider link to the host's onNavigate and escapes the label names like other foreign text", () => {
    const appEnvironment = getAgentsEnvironment();
    setAgentsEnvironment({ escapePlainTextForText: (text: string) => `«${text}»` });
    const onNavigate = vi.fn(() => true);
    try {
      render(
        <AgentsProvider environment={{ onNavigate }}>
          <ContactCardConversationWidget payload={JSON.stringify({ ...block, contact: { ...contact, groups: ["%name% {{x}}"] } })} />
        </AgentsProvider>,
      );
      expect(screen.getByTestId("contact-card-widget-groups").textContent).toBe("«%name% {{x}}»");
      expect(fireEvent.click(screen.getByTestId("contact-card-widget-open"))).toBe(false);
      expect(onNavigate).toHaveBeenCalledWith("https://contacts.google.com/person/c4821", expect.any(MouseEvent));
    } finally {
      setAgentsEnvironment(appEnvironment);
    }
  });

  it("names a person of the directory as read-only and shows no empty rows", () => {
    renderCard({ ...block, contact: { contactId: "people/d1", name: "Dora Directory", source: "DIRECTORY", emailAddresses: ["dora@example.org"] } });
    expect(screen.getByTestId("contact-card-widget-read-only").textContent).toContain("directory");
    expect(screen.queryByTestId("contact-card-widget-phone-0")).toBeNull();
    expect(screen.queryByTestId("contact-card-widget-groups")).toBeNull();
    expect(screen.queryByTestId("contact-card-widget-notes")).toBeNull();
  });

  it("caps the lists and renders nothing for a nameless person", () => {
    const manyAddresses = Array.from({ length: 14 }, (_, index) => `person${index}@example.org`);
    expect(parseContactCardPayload(JSON.stringify({ ...block, contact: { ...contact, emailAddresses: manyAddresses } }))?.contact.emailAddresses).toHaveLength(
      CONTACT_CARD_MAX_VALUES,
    );
    expect(parseContactCardPayload(JSON.stringify({ ...block, contact: { ...contact, name: "  " } }))).toBeNull();
    const { container } = renderCard({ connectionId: 12 });
    expect(container.innerHTML).toBe("");
  });

  it("shows the type of each value: a standard type as a word, an own label as written", () => {
    renderCard({
      ...block,
      contact: {
        ...contact,
        emailAddressTypes: ["work", ""],
        phoneNumberTypes: ['<b onmouseover="x">Lager</b>'],
        addressTypes: ["HOME"],
      },
    });
    expect(screen.getByTestId("contact-card-widget-email-0-type").textContent).toBe("Work");
    expect(screen.queryByTestId("contact-card-widget-email-1-type")).toBeNull();
    expect(screen.getByTestId("contact-card-widget-email-1-value").textContent).toBe("orders@mill.example");
    expect(screen.getByTestId("contact-card-widget-phone-0-type").textContent).toBe('<b onmouseover="x">Lager</b>');
    expect(screen.getByTestId("contact-card-widget").querySelector("b")).toBeNull();
    expect(screen.getByTestId("contact-card-widget-address-0-type").textContent).toBe("Home");
  });

  it("keeps a type with its value when a blank value is left out", () => {
    const parsedPayload = parseContactCardPayload(
      JSON.stringify({ ...block, contact: { ...contact, emailAddresses: ["", "a@example.org"], emailAddressTypes: ["work", "home"] } }),
    );
    expect(parsedPayload?.contact.emailAddresses).toEqual(["a@example.org"]);
    expect(parsedPayload?.contact.emailAddressTypes).toEqual(["home"]);
  });

  it("builds initials, birthdays and safe links", () => {
    expect(buildContactInitials("Anna-Lena  von Kaltofen")).toBe("AK");
    expect(buildContactInitials("Øystein")).toBe("Ø");
    expect(buildContactInitials("  ")).toBe("?");
    expect(formatContactBirthday("--04-17", "en-US")).toBe("April 17");
    expect(formatContactBirthday("1975-04-07", "en-US")).toBe("April 7, 1975");
    expect(formatContactBirthday("someday", "en-US")).toBe("someday");
    expect(readSafeWebLink("http://contacts.example")).toBeNull();
    expect(readSafeWebLink(" https://contacts.example/p ")).toBe("https://contacts.example/p");
  });
});
