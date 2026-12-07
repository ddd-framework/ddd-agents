---
name: ContactsList
emitter: tool
summary: The people a contacts search or a label holds, one row each — name, e-mail, number, organization, source — with the account, the count and the "as of" line.
description: Written by `findContacts` and `listContactGroupMembers` (never by the model) in a chat with the owner, once per owner message and search or label. The head names the search ("Contacts for …") or the label and the connection; a search over every connection names the connection per row instead. Each row shows the initials, the name, the first e-mail and the first number (each with its type), the organization and the source; a row that shares an e-mail with other listed rows names them ("Same e-mail as …", computed over the listed rows only, a hint: the people stay separate); a row whose read returned more than it shows expands in place to the card body it carries (`details`, no read of its own). At most 25 rows; more matches are noted, not listed. An empty search or label says so. Data-complete: nothing is read again. A block without a `contacts` list renders nothing.
---

# ContactsListConversationWidget

## Description
A list card. The head carries an icon (person for a search, tag for a label), the title — "Contacts for “%query%”",
"Label “%groupName%”" — and the connection chip. One row per person: small initials, the name over its e-mail
and number (each with its type tag) and organization (each only when known), the "Same e-mail as %names%" hint when
other listed rows share one of its e-mails, and at the end the source chip, in a search over several connections the
connection's name, and an expand button when the row carries `details`. Expanded, the row shows the card body under
it (job title, every e-mail and number with types, addresses, birthday, websites, short notes; never labels, whose
names would need a read) — from the block, never read again. Rows are divided by hairlines; at phone width the trailing column wraps under
the text. The footer holds the count ("%count% contact", plural through the context), a note when more people
matched than the list shows, and the "as of" line.

Names, e-mails, numbers, organizations and connection names are the owner's data and shown as written; the title,
the source names and the interface lines are text keys.

A connection found expired or revoked at the live read (`useSnapshotConnection`) dims the stored rows (`-body`, `data-stale`, no expanding) and shows `SnapshotReconnectNotice` (`-reconnect-needed`, "Connect again" `-reconnect` for its owner).

## Data structure
```ts
interface ContactsListPayload {
  connectionId?: number;        // omitted for a search over several connections
  connection?: string;
  connectionAddress?: string;
  provider?: string;
  query?: string;               // the search; omitted for a label
  groupId?: string;             // the label; omitted for a search
  groupName?: string;
  contacts: Array<{
    contactId: string;
    name: string;
    primaryEmail?: string;
    primaryEmailType?: string;  // work, home, an own label
    primaryPhone?: string;
    primaryPhoneType?: string;  // mobile, work …
    organization?: string;
    source: "CONTACTS" | "OTHER_CONTACTS" | "DIRECTORY";
    connection?: string;        // per row in a search over several connections
    sameEmailAs?: string[];     // other listed rows sharing an e-mail ("name" or "name (connection)"), at most 3
    details?: {                 // what the read returned beyond the row, for the inline expand (at most 5 per list)
      emailAddresses?: string[]; emailAddressTypes?: string[];
      phoneNumbers?: string[]; phoneNumberTypes?: string[];
      jobTitle?: string;
      addresses?: string[]; addressTypes?: string[];
      birthday?: string; websites?: string[];
      notes?: string;           // at most 280 characters
      webLink?: string;
    };
  }>;                           // at most 25
  hasMore: boolean;
  readAt?: string;
}
```

## Test ids
`contacts-list-widget` (root), `-title`, `-connection`, `-contact-<contactId>` (the same id again gets `-<index>`)
with `-name`, `-email` (`-email-type`), `-phone` (`-phone-type`), `-organization`, `-source`, `-connection`,
`-same-email`, `-expand` and `-details` (the card body's ids below it: `-details-email-<i>` …, `-details-job-title`); `-empty`, `-count`, `-has-more`,
`-as-of`.
