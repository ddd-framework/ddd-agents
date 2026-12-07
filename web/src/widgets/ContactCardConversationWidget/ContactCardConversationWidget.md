---
name: ContactCard
emitter: tool
summary: One person of a connected address book as it was read — name, role, source and account, e-mails, numbers, addresses, birthday, websites, labels, notes.
description: Written by `getContact` (never by the model) in a chat with the owner, once per owner message and person. Shows the person's initials (never a photo), name, job title and organization, the source (My contacts, Other contacts, Directory) and the connection, then one row per e-mail, number, postal address (each with its type: Work, Mobile, Home … or the owner's own label as written), birthday and website (e-mails, numbers, addresses and websites copyable; websites are text, never links), the labels by name, the notes as plain text (folded past three lines), a read-only line for a person of the directory or of Other contacts, the "as of" line and, for an own contact, a link to the person's page at the provider (https only, through the host's `onNavigate`, else a new tab). Data-complete: nothing is read again. A block without a named person renders nothing.
---

# ContactCardConversationWidget

## Description
A card about one person. The head carries the initials in a round accent mark, the name, the role line
("Head of sales · Mill Nordhessen"), the source chip and the connection chip. Below it the values, one per row with
an icon, the value's type as a quiet tag (a standard type as a text key, the owner's own label as plain text) and,
where it helps, a copy button (`navigator.clipboard`): e-mails, numbers, postal addresses, the birthday
(day and month in the owner's date locale, with the year when known; formatted in UTC) and websites. Labels follow
as chips, then the notes as plain text behind a left rule; notes longer than 240 characters fold to three lines with
"Show more". A person of the directory or of Other contacts gets one line that it is read only. The footer holds the
"as of" line and, when the block carries an `https://` page of the provider, "Open at %provider%" (an anchor with
`target="_blank" rel="noopener noreferrer"`; nothing of the provider is loaded by the browser).

Every value of the person is the owner's data and is shown as written (never translated, never markup); the field
labels, source names and interface lines are text keys.

A connection found expired or revoked at the live read (`useSnapshotConnection`) dims the stored details (`-body`, `data-stale`) and shows `SnapshotReconnectNotice` (`-reconnect-needed`, "Connect again" `-reconnect` for its owner).

## Data structure
```ts
interface ContactCardPayload {
  connectionId?: number;
  connection?: string;          // the connection's name (chip)
  connectionAddress?: string;
  provider?: string;            // GOOGLE, MICROSOFT …
  contact: {
    contactId?: string;         // the provider's resource name
    name: string;               // required
    emailAddresses?: string[];  // at most 10 shown
    emailAddressTypes?: string[]; // the type of each e-mail by index (work, home, other, an own label); '' = none
    phoneNumbers?: string[];    // at most 10 shown
    phoneNumberTypes?: string[]; // by index (mobile, work, home, main, workMobile, homeFax … an own label)
    organization?: string;
    jobTitle?: string;
    addresses?: string[];       // one line each, at most 10 shown
    addressTypes?: string[];    // by index (home, work, other, an own label)
    birthday?: string;          // Y-m-d, or --m-d without a year
    websites?: string[];        // text, never a link
    notes?: string;             // plain text, at most 1000 characters
    groups?: string[];          // label names
    source: "CONTACTS" | "OTHER_CONTACTS" | "DIRECTORY";
    webLink?: string;           // the person's page at the provider (own contacts); only https is offered
    hasPhoto?: boolean;         // a photo exists at the provider (never shown)
  };
  readAt?: string;              // ISO 8601 with offset
}
```

## Test ids
`contact-card-widget` (root), `-avatar`, `-name`, `-organization`, `-source`, `-connection` (`-connection-name`,
`-connection-address`), `-email-<i>`, `-phone-<i>`, `-address-<i>`, `-birthday`, `-website-<i>` (each with
`-value`, `-type` when typed and `-copy` where copyable), `-groups`, `-notes`, `-notes-toggle`, `-read-only`, `-as-of`, `-open`.
