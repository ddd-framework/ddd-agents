---
name: MailSignatureProposal
emitter: tool
summary: The mail signature found in the owner's sent mails: the proposed lines with how many mails carry them, the other variants with their differences, what no mail carries.
description: Written by deriveMailSignature (never by the model), once per owner message and address, in attended runs. Heads with "Signature proposal from %count% mails" and the connection chip with the send-as address; the proposed variant on a soft accent surface with its "Proposal" chip and "In %count% of %total% mails"; "Not found" for parts no mail carries (never filled in); the signature stored in the mailbox when there is one; the other variants fold under "%count% other variants", each with its + / - differences to the proposal. Every line is a line of a sent mail: plain text, never translated. The "as of" line closes it. A block without a variant renders nothing.
---

# MailSignatureProposalConversationWidget

## Description
Written by deriveMailSignature (never by the model), once per owner message and address, in attended runs. Heads with "Signature proposal from %count% mails" and the connection chip with the send-as address; the proposed variant on a soft accent surface with its "Proposal" chip and "In %count% of %total% mails"; "Not found" for parts no mail carries (never filled in); the signature stored in the mailbox when there is one; the other variants fold under "%count% other variants", each with its + / - differences to the proposal. Every line is a line of a sent mail: plain text, never translated. The "as of" line closes it. A block without a variant renders nothing.

Since ddd-agents 0.41.0 (plan 07, RB boards AV-28 to AV-30).

## Data structure
```ts
interface MailSignatureProposalPayload {
  connectionId?: number; connection?: string; connectionAddress?: string; provider?: string;
  address: string;                 // the send-as address
  mailsRead: number;               // sent mails the owner wrote that were read
  variants: { lines: string[]; isProposed: boolean; mailsCarryingIt: number; firstUsedAt?: string; lastUsedAt?: string;
              differences: string[]; exampleSubjects: string[] }[];  // at most 5, the proposed one first
  notFound?: string[];             // parts no mail carries
  providerSignatureText?: string;  // the mailbox's own signature (text)
  currentSignatureText?: string;   // the signature set now (text)
  readAt?: string;
}
```
