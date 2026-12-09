---
name: MailSignatureChange
emitter: tool
summary: A mail signature change exactly as it will run — before and after, where it is stored, when it is appended, the way back — with Run and Discard.
description: Written by setMailSignature (never by the model) as the step's proposal: bound to the stored step that waits for the owner's click, or unattended to the approval request. Inside StepProposalShell (state chip, Run "Set the signature" / "Restore the signature", Discard). The head names the kind (Set the signature, Restore a signature), the connection chip and "Send as %address%". Before (its text, or "No signature yet") and after (a sandboxed light frame of the HTML and its text form) side by side, stacked on a narrow chat; then Where (in Gmail under "Send as" and here, or only here), Appended (once to every mail the agent writes, above a quote) and Way back (the earlier version in the connection's "Signature" section). A block bound to nothing, of an unknown kind or without an after text renders nothing.
---

# MailSignatureChangeConversationWidget

## Description
Written by setMailSignature (never by the model) as the step's proposal: bound to the stored step that waits for the owner's click, or unattended to the approval request. Inside StepProposalShell (state chip, Run "Set the signature" / "Restore the signature", Discard). The head names the kind (Set the signature, Restore a signature), the connection chip and "Send as %address%". Before (its text, or "No signature yet") and after (a sandboxed light frame of the HTML and its text form) side by side, stacked on a narrow chat; then Where (in Gmail under "Send as" and here, or only here), Appended (once to every mail the agent writes, above a quote) and Way back (the earlier version in the connection's "Signature" section). A block bound to nothing, of an unknown kind or without an after text renders nothing.

Since ddd-agents 0.41.0 (plan 07, RB boards AV-28 to AV-30).

## Data structure
```ts
interface MailSignatureChangePayload {
  stepConfirmationId?: number; approvalRequestId?: number; contentHash: string;
  changeKind: "SET" | "REVERT";
  connectionId?: number; connection?: string; connectionAddress?: string; provider?: string;
  address: string; source: "GMAIL" | "MANAGED";
  beforeText?: string; afterText: string; afterHtml?: string; layout?: string; logoFileReference?: string;
  readAt?: string;
}
```
