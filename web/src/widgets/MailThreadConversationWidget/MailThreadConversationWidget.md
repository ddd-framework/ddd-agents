---
name: MailThread
emitter: tool
canvas: mailThread
summary: One mail thread to read in the chat, as read at one moment — the subject, the mails oldest first with the newest open, their plain-text bodies and attachment names.
description: Written by the mail tool's readMailThread (never by the model) after a successful read, once per call and thread, never in a run without the owner. A snapshot: the block carries the thread and the widget reads no mailbox. The head shows the subject, how many mails the thread has and the connection (chip); the mails follow oldest first (at most 15, the newest kept; older ones left out are counted), each folded to one line (sender, start of the body, date) except the newest, which is open with its recipients, its body as plain text and its attachments by name and size. The owner opens and folds any mail. A "Sender not verified" mark when the receiving server did not authenticate the sender; a line when a body was cut. The footer says when the mailbox was read and links to the thread on the provider's page when the block carries an https link. A long thread (more than 3 mails with the left-out ones, or a body over about 1 500 characters) opens in the canvas mailThread: on a wide chat a card with the subject, the count and the senders opens the thread beside the chat (it opens by itself when the message arrives live); on a narrow one the thread shows inline with "Open in canvas". No reply button: the agent proposes a reply in its own words.
---

# MailThreadConversationWidget

## Description
A thread as a mail program shows it. Bodies, subjects, names and file names are the senders' text: shown as plain text
through `escapePlainTextForText` (line breaks kept), never as markdown or HTML; a link in a body stays text and no
image loads. Attachments show their name and size only; nothing is opened or downloaded. The only link is the
provider's page of the thread (`webLink`, https only), a plain new-tab link.

**Long threads.** More than 3 mails (`messages` plus `omittedMessageCount`) or a body over 1 500 characters open the
package canvas `mailThread` through `CanvasWidgetSwitch` (`CanvasLauncherWidget`): the card (`mail-thread-widget`,
its button `-open-canvas`) carries the subject, "%count% mail" and up to three sender names; the canvas body
(`MailThreadCanvasBody`) re-reads the block from its message and shows the same thread (`mail-thread-widget-canvas`,
the same parts below it). Shorter threads stay inline.

Test ids: root `mail-thread-widget`; `-subject`, `-count`, `-connection` (the chip), `-omitted`, `-as-of`, `-open`;
per mail `-message-<messageId>` with `-toggle` (`aria-expanded`), `-body`, `-truncated`, `-attachments` (an item
`-attachments-<index>`), `-unverified`.

Interface texts are keys ("Mail thread", "%count% mail" and "%count% older mail is not shown here" with the contexts
one/other, "to %recipients%", "Sender not verified", "The text is longer; the rest is in the mailbox.", "Open in the
mailbox"); dates follow the owner's date locale and the space's time zone, sizes the owner's locale.

A connection found expired or revoked at the live read (`useSnapshotConnection`) adds `SnapshotReconnectNotice` above the footer (`-reconnect-needed`, "Connect again" `-reconnect` for its owner); the stored mails stay readable and foldable.

## Data structure
```ts
interface MailThreadPayload {
  connectionId: number;
  connection?: string;
  connectionAddress?: string;
  provider?: string;
  threadId: string;
  subject?: string;              // the first mail's subject
  messages: Array<{              // at most 15, oldest first: the newest is the last
    messageId: string;
    from: string;
    fromName?: string;
    to?: string[];
    cc?: string[];
    sentAt?: string;             // ISO 8601 with offset
    bodyText: string;            // plain text, at most 4 000 characters
    isTruncated: boolean;
    attachments: Array<{ fileName: string; mimeType?: string; sizeBytes?: number }>; // at most 20
    senderAuthenticated: boolean;
  }>;
  omittedMessageCount?: number;  // older mails left out (only when > 0)
  webLink?: string;              // the thread on the provider's page (https)
  readAt?: string;
}
```

## Example
```widget
{"type":"MailThread","connectionId":12,"connection":"Praxis (Google)","connectionAddress":"praxis@example.org","provider":"GOOGLE","threadId":"t-301","subject":"Terminanfrage","messages":[{"messageId":"m-301","from":"anna@example.org","fromName":"Anna Berger","to":["praxis@example.org"],"sentAt":"2026-12-06T18:42:00+01:00","bodyText":"Hätten Sie Dienstag einen Termin frei?","isTruncated":false,"attachments":[{"fileName":"Befund.pdf","mimeType":"application/pdf","sizeBytes":245760}],"senderAuthenticated":true}],"webLink":"https://mail.google.com/mail/#all/t-301","readAt":"2026-12-07T10:00:00+01:00"}
```

## App duty
None: the block carries everything; the link opens through the host's link navigation.
