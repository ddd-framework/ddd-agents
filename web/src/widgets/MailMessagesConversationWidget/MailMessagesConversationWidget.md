---
name: MailMessages
emitter: tool
summary: The mails one mailbox search found, as read at one moment — sender, subject, snippet, date, unread and attachment marks — under the connection's chip.
description: Written by the mail tool's searchMail (never by the model) after a successful read, once per call and connection, never in a run without the owner. A snapshot: the block carries every mail and the widget reads no mailbox. The head shows the provider's mark, the headline in the owner's words the search was named with (searchMail's `title`, "Unread mails · last 7 days"; else "Mails") and the connection (chip); one row per mail (at most 20, newest first) with the sender's initials and name, a "Sender not verified" mark when the receiving server did not authenticate the sender, an attachment mark, the date, the subject with an unread dot and one line of the snippet; a row links to the mail on the provider's page when the block carries an https link. The footer counts the mails (and says when the mailbox has more), shows the search and says when the mailbox was read. When the live read of the connection (getConversationConnections) finds it expired or its grant revoked, the stored rows are dimmed and take no pick, and a notice offers its owner "Connect again". While the message is interactive the owner may pick one thread (a row is a button): the pick is posted as the owner's widget click with the stored sentence "User picked the mail thread <threadId> on the MailMessages widget." and the agent reads that thread; the picked row stays outlined. The pick is optional (the widget does not wait for it). No reply, archive or "mark read": the agent answers in its own words.
---

# MailMessagesConversationWidget

## Description
The mails of one search as a mail program lists them. Every text of a mail (sender, subject, snippet) is the sender's:
it is shown as plain text through `escapePlainTextForText`, never as markdown or HTML, and nothing in it becomes a
link. The only link is the provider's own page of a mail (`webLink`, https only), opened as a plain new-tab link.

**The pick.** A row whose mail carries a `threadId` (letters, digits and `._:-`) is a button (`-pick`) while the message
is interactive. A click posts `User picked the mail thread <threadId> on the MailMessages widget.` through the chat's
`injectSignal`, once; the row stays outlined (`data-picked`), the other rows stop being buttons. A refused send keeps
the rows pickable and says so (`-pick-failed`). The sentence is a stored contract (`mail-messages-widget-contract.json`,
read by `MailMessagesConversationWidget::readAnswer()` as a `MailMessagesPick`); never reword it. The link to the
provider's page stays beside the button, never inside.

**A connection that must be connected again.** The widget reads its connection live once (`useSnapshotConnection`,
shared with every snapshot of the conversation for a minute): `EXPIRED` or `GRANT_REVOKED` dims the stored rows
(`-body` with `data-stale`, inert), takes away the pick and shows the notice (`-reconnect-needed`) with "Connect again"
(`-reconnect`, the app's `reconnectConnection`, for the connection's owner). Nothing is read in an email or without
the client function.

Test ids: root `mail-messages-widget`; `-capability`, `-title`, `-query`, `-connection` (the chip: `-connection-name`,
`-connection-address`), `-body`, `-messages`, `-reconnect-needed`, `-reconnect`, `-empty`, `-count`, `-as-of`, `-pick-failed`; per mail `-message-<messageId>`
with `-pick`, `-from`, `-subject`, `-snippet`, `-sent-at`, `-unread`, `-attachments`, `-unverified`, `-open`.

Interface texts are keys ("Mails", "Search: %query%", "No mails found.", "Sender not verified", "Has attachments",
"Unread", "Open in the mailbox", "Read this mail thread", "The pick could not be sent. Try again.", "%count% mail" and "%count% mail shown, the mailbox has more" with the contexts
one/other); dates follow the owner's date locale and the space's time zone.

## Data structure
```ts
interface MailMessagesPayload {
  connectionId: number;
  connection?: string;           // the connection's name as the owner knows it
  connectionAddress?: string;
  provider?: string;             // GOOGLE, MICROSOFT, IMAP, FAKE
  title?: string;                // the headline in the owner's words (searchMail's `title`), at most 120 characters
  query?: string;                // the search in the provider's syntax; omitted for the newest mails
  messages: Array<{              // at most 20, newest first
    messageId: string;
    threadId?: string;
    from: string;                // the sender's address
    fromName?: string;
    to?: string[];               // at most 5
    subject?: string;
    snippet?: string;            // at most 300 characters, whitespace collapsed
    sentAt?: string;             // ISO 8601 with offset
    isUnread: boolean;
    hasAttachments: boolean;
    senderAuthenticated: boolean;
    webLink?: string;            // the mail on the provider's page (https)
  }>;
  hasMore: boolean;              // the mailbox holds more hits than shown
  readAt?: string;               // when the mailbox was read (ISO 8601 with offset)
}
```

## Example
```widget
{"type":"MailMessages","connectionId":12,"connection":"Praxis (Google)","connectionAddress":"praxis@example.org","provider":"GOOGLE","query":"from:anna","messages":[{"messageId":"m-301","threadId":"t-301","from":"anna@example.org","fromName":"Anna Berger","subject":"Terminanfrage","snippet":"Hätten Sie Dienstag einen Termin frei?","sentAt":"2026-12-06T18:42:00+01:00","isUnread":true,"hasAttachments":true,"senderAuthenticated":true,"webLink":"https://mail.google.com/mail/#all/t-301"}],"hasMore":false,"readAt":"2026-12-07T10:00:00+01:00"}
```

## App duty
None: the block carries everything; the link opens through the host's link navigation, the pick goes through the
chat's `injectSignal`.
