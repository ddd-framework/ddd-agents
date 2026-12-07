---
name: MailDraftPreview
emitter: tool
summary: The exact mail of a send step as one compact preview (connection, to, subject, body) — bound to the stored step with Run and Discard, or with one send button — the mail as sent, or a draft saved in the mailbox.
description: Written by the mail tool and the connection gate (never by the model) before a send step that waits for the owner's yes (status DRAFT) and after the mail went out (status SENT). Shows the connection as a chip (older blocks the From row), the thread a reply answers, the recipients, the subject and the body rendered as markdown (lists and tables read as one; a long body folds with "Show more"). A DRAFT bound to the stored send step (stepConfirmationId and contentHash) is the step's proposal - its state, "Send" (Run) and Discard through the step-confirmation port, no chat message; bound to an approval request it says it waits for a person's approval. An unbound DRAFT carries one button "Send"; the click posts the button's label, translated as the owner reads it, as the owner's message, which is the confirmation of exactly this mail. That button goes away once a later row carries the SENT preview of the same contentHash, or once a later owner message answered the preview without the click. A SENT preview shows a "Sent" chip, the moment it went out and no button. A SAVED preview (written by draftMail) shows "Saved as draft", the line that nothing was sent and the link to the draft on the provider's page. The step's life comes from the stored step - a discarded, expired, replaced or failed step shows its state and dims the mail - and a step of a run without the owner shows "Awaiting approval" with the approval request's number. Without a recipient in the block the widget renders nothing.
---

# MailDraftPreviewConversationWidget

## Description
A widget that reads like the mail itself: the connection's chip (`-connection`; a block without `connectionName`
shows the From row instead) and, for a reply, the thread it answers (`-in-reply-to`), then the header fields To, Cc and
Bcc (when set) and Subject in a label column and a value column, a hairline, then the body as markdown (tables
compact, ruled and banded; an image shows only its alt text). A body taller than 240px folds under a fade and offers
"Show more" / "Show less".

`DRAFT` bound to a stored step (`stepConfirmationId` and `contentHash`; the send step held for the owner's click): the
mail inside the `StepProposalShell` — the account and the "Reply to …" line in the shell's head beside the state chip, the
step's state, "changed meanwhile", the outcome, Run (labelled "Send",
`-run`) and Discard (`-discard`) through the step-confirmation port, no chat message. Bound to an approval request
(`approvalRequestId`, a run without the owner): the line that it waits for a person's approval (`-awaiting-approval`),
no buttons.

`DRAFT` without a binding: one button "Send" under the body. The click calls the chat's `sendMessageToChat` with the button's label,
translated through the app's texts, so the owner's message is the word they clicked. While the host takes the message
and until the `SENT` row arrives the button stays, busy and disabled ("Sending…"); a send the host refuses (`false`)
leaves it usable. Without a click the button shows only while the message is interactive and no later owner message
exists. It goes away for good when a later row carries a `MailDraftPreview` block with status `SENT` and the same
`contentHash`.

`SENT`: a "Sent" chip beside the header with the moment the mail went out (`-as-of`, from `sentAt`), no button.

`SAVED` (`draftMail` saved it as a draft; nothing was sent): a "Saved as draft" chip (`-saved`), under the body the line
"In the mailbox drafts. Nothing was sent." (`-saved-note`) and, when the block carries an https `draftWebLink`, "Open
in the mailbox" (`-open`). No button.

The step's life is the stored step's state, never a status of the block: the shell's chip (`-status`) says
"Discarded", "Expired", "Replaced" or "Failed", the buttons go and the mail is dimmed. Bound to an approval request
(no `stepConfirmationId`): an "Awaiting approval" chip (`-awaiting-approval-chip`) and the note "Approval request #418:
the mail goes out only after a person approves it, exactly as shown." (`-awaiting-approval`), no button.

Every interface text (field labels, "Send", "Sending…", "Sent", "Reply to “%subject%”", "Saved as draft", "Awaiting approval", "In the mailbox drafts. Nothing was sent.", "Open in the
mailbox", the approval note, "Show more", "Show less") is an interface key; the
mail's own fields are the owner's data and are shown as written. In an e-mail capture the body is shown whole and
there is no button.

## Data structure
```ts
interface MailDraftPreviewPayload {
  status: "DRAFT" | "SENT" | "SAVED"; // DRAFT waits for the owner's yes; SAVED is a draft in the mailbox; anything else reads as DRAFT
  connectionId?: number;    // the connection the mail goes through
  from?: string;            // the connection's sending address or name (kept for blocks without the chip)
  connectionName?: string;  // the connection's name as the owner knows it: the chip
  connectionAddress?: string;
  provider?: string;        // GOOGLE, MICROSOFT, IMAP, FAKE: the chip's mark
  inReplyToSubject?: string; // the subject of the thread a reply answers
  to: string[];             // the recipients (required, at least one)
  cc?: string[];            // omitted when empty
  bcc?: string[];           // omitted when empty
  subject?: string;
  bodyText?: string;        // the body as written: markdown
  contentHash?: string;     // the hash of the exact send step; binds the SENT row to its DRAFT
  sentAt?: string;          // SENT: when the mail went out (ISO 8601 with offset)
  draftWebLink?: string;    // SAVED: the draft on the provider's page (https)
  stepConfirmationId?: number; // bound: the stored step (Run / Discard through the port)
  approvalRequestId?: number;  // bound: the approval request a run without the owner waits on
  changeKind?: "SEND";
  readAt?: string;
}
```

## App duty
Unbound: none beyond the chat — the send goes through the conversation's `sendMessageToChat`; the backend counts the
owner's message as the confirmation only right after the `DRAFT` row with the step's `contentHash`. Bound: the
conversation client's step-confirmation port (as for `OwnerStepConfirmation`); without it the widget says the step
cannot be confirmed here.
