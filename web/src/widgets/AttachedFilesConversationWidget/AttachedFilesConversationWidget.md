---
name: AttachedFiles
emitter: customer
summary: The files and folders the owner attached to a message, each by reference (`drive/<id>`) with its name, shown above the owner's bubble.
description: Written by the host's composer into the owner's own message (`buildAttachedFilesComposerWidget`), never by the agent or a tool. The registry entry declares `sentInCustomerMessage` and `customerMessagePlacement: "aboveBubble"`, so the fence is taken out of the owner's text and drawn above the bubble. A picture shows its thumbnail through the host's `FilePreviewSource`, a file its type mark, a folder a folder; under the design language the pictures form a picture block that opens the file viewer and a file opens the canvas of its store. The names are the owner's and are shown as text. A block without a file reference renders nothing.
---

# AttachedFilesConversationWidget

## Description
The files of the owner's message. The composer uploads them (the host's upload), then sends the fence with the
message; the agent reads the references and passes them to the file tools. In the composer the same files are tiles
with the host's upload state (`AttachedFilesComposerTiles`: progress, cancel, retry); in the sent message they are a
read-only strip (`AttachedFilesStrip`) above the bubble. At most `getAttachedFilesMax()` files (default 12).

## Data structure
```ts
interface AttachedFilesPayload {
  files: Array<{
    reference: string;   // `<source>/<id>`, never a URL
    name: string;        // the name the host stored the file under (the owner's, untrusted)
    isImage: boolean;    // a picture: the chip shows its thumbnail
    isFolder?: boolean;  // a whole folder (`drive/<folderId>`)
    size?: number;       // bytes, when the composer knew it
    modifiedAt?: string; // UTC `Y-m-d H:i:s` or ISO date-time, when known
  }>;
}
```
