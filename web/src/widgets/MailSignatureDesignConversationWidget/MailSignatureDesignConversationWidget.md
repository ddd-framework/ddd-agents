---
name: MailSignatureDesign
emitter: tool
summary: Mail signature variants as a recipient sees them: light, dark and plain text, with contrast and readability checks; nothing stored.
description: Written by proposeMailSignatureDesign (never by the model) in attended runs. A tab per variant (A, B, C with the layout: Plain, Logo left, Colour bar); the chosen variant in a light and a dark mail program side by side and as plain text below. The HTML is the package's own layout, every value escaped by the backend, and is drawn only in sandboxed frames (no script, only https and data pictures; a cid: logo shows its alt text). Below: "Contrast in light and dark" or "Accent colours only the bar", and "Readable without pictures". The backend's English notes go to the model, not to the widget. Nothing is stored: the owner names the variant and setMailSignature asks for the yes. A block without a design renders nothing.
---

# MailSignatureDesignConversationWidget

## Description
Written by proposeMailSignatureDesign (never by the model) in attended runs. A tab per variant (A, B, C with the layout: Plain, Logo left, Colour bar); the chosen variant in a light and a dark mail program side by side and as plain text below. The HTML is the package's own layout, every value escaped by the backend, and is drawn only in sandboxed frames (no script, only https and data pictures; a cid: logo shows its alt text). Below: "Contrast in light and dark" or "Accent colours only the bar", and "Readable without pictures". The backend's English notes go to the model, not to the widget. Nothing is stored: the owner names the variant and setMailSignature asks for the yes. A block without a design renders nothing.

Since ddd-agents 0.41.0 (plan 07, RB boards AV-28 to AV-30).

## Data structure
```ts
interface MailSignatureDesignPayload {
  connectionId?: number; connection?: string; connectionAddress?: string; provider?: string;
  address: string;
  designs: { label: string; layout: "PLAIN" | "LOGO_LEFT" | "COLOR_BAR"; html: string; text: string; accentColor?: string;
             contrastOnLight?: number; contrastOnDark?: number; readsWithoutPictures: boolean; notes: string[] }[];
  readAt?: string;
}
```
