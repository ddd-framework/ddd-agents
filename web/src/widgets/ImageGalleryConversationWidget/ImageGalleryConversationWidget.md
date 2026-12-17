---
name: ImageGallery
emitter: tool
canvas: imageGallery
summary: Pictures of files as lettered tiles (A, B, C …) the owner enlarges and, when asked to, picks from; the pick names each letter with its file reference.
description: Written by the tool `showImages` (never by the model) with file references (`media/<id>`, `drive/<id>`); the block never holds a URL, each picture is read under the viewer's rights through the host's `FilePreviewSource`. Up to six pictures stay in the message, more (or `display: "canvas"`) open the canvas `imageGallery`; the `large` layout stays in the message with four large pictures and a "more" tile. A picture enlarges in the file viewer. With `selection` one or many the owner picks (or declines all) and the pick is sent as a stored sentence naming the letter and the reference (`ImageGallery: the operator picked A (media/901)`). Inert once a newer owner message follows its message. A block without a file reference renders nothing.
---

# ImageGalleryConversationWidget

## Description
Lettered tiles (`A` … `L`) with an optional label and caption per picture, a title (default "Pictures") and a count
line. The pick controls appear only while the widget may be answered (`interactive`, and no owner message after it).
`selection`: `none` (look only, up to 36 pictures), `one`, `many` (up to 12 pictures).

## Data structure
```ts
interface ImageGalleryPayload {
  title?: string;
  name?: string;                         // names the gallery in the pick sentence when several are on screen
  selection: "none" | "one" | "many";
  display?: "inline" | "canvas";
  layout?: "large";
  files: Array<{ reference: string; letter: string; label?: string; caption?: string }>;
}
```

## Test ids
`image-gallery-widget` (root, inline and canvas).
