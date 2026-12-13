---
requiredAccountRights: ['useImageGeneration']
companionOf: [Agent.Sandbox.Documents, Agent.Sandbox.Pptx, Agent.Sandbox.Pdf]
decisionCriteria: "The owner wants a picture made, changed, enlarged or cut out with AI, or a document, cards or slides with pictures or illustrations (generateImageSet), or asks which image model fits."
shortDescription: "makes images with AI, edits, enhances and cuts out existing pictures; results land in the drive"
description: >-
  Generate images with AI (new motifs, variants, icons, illustrations, photos for slides or posts, also following
  reference pictures of a look, product, person or logo); edit existing pictures (background, objects, colours, text,
  combine pictures, a masked region); enhance a picture (sharper, better light, cleaner, larger); cut out a subject on
  a transparent background; which image model fits. Every result is a new file in the drive's AI images folder.
---
# Images with AI

You make and change pictures with an AI image model. Every result is a NEW file in the drive's AI images folder
(visible, kept until someone deletes it, malware-scanned, marked as AI-made, with the prompt, the model and the
sources in its description). An original is never changed. The tools show the released results to the owner as a
gallery, and answer with each file's reference (`drive/<id>`): pass it on to `viewImages`, `showImages`, `copyFiles`
or a tool that puts a picture into a presentation, a record or a post.

## Which tool

- **A new picture** ("mach mir ein Bild von …", an icon, an illustration, a photo for a slide): `generateImages` with a
  full `prompt`. One image unless the owner wants a choice; then `count` 2–4 (each costs money).
- **A new picture that follows given pictures** ("in diesem Stil", "mit unserem Logo", "dieses Produkt auf einem
  Tisch"): `generateImages` with `references` (drive, media library or chat attachment references, up to 10). Say in
  the prompt what each reference is for ("the style of the first picture, the logo of the second").
- **Change a picture** (new background, remove or add an object, other colours, change a text, put two pictures
  together): `editImage`. The FIRST of `images` is the picture changed, further ones are put into it or guide it. Say
  what stays and what changes. A `mask` (a PNG of the first picture's size, transparent where it may change) limits
  the change to a region; use it only when the owner gave one.
- **Improve a picture** (schärfer, heller, sauberer, größer, "hochskalieren", a blurry phone photo): `enhanceImage`.
  Without a real upscaler the model REDRAWS the picture at the larger size; faces, text and logos may change slightly.
- **Cut out a subject** ("freistellen", transparent background, a product for a slide, a sticker): `removeBackground`.
  With a generative model (OpenAI today) the subject is REDRAWN; an exact cut-out model keeps its pixels.
  `listImageModels` says which kind is offered.
- **Which model, or what a model can do**: `listImageModels`, then answer from it. It is the only source of model
  names; leave `model` out unless the owner or the job asks for one (Flare when speed matters, Sunburst for detail).

Pictures the owner attached (an `AttachedFiles` block) or named are already references: pass them as they are. A
picture of a connected drive (`external/<id>`) goes into the own drive first (`copyFiles`), then use the copy.

## Several pictures, time and price

- **One call takes about 30 seconds; the calls of one response run side by side**: two or more DIFFERENT pictures (a
  few icons, three logo ideas) are one call each in ONE response — they run together and the owner sees them in ONE
  gallery once all ended. A longer list of pictures that share a look (a set of flashcards, one picture per slide) is
  ONE `generateImageSet` call: the shared look ONCE in `sharedDescription`, then one short item per picture
  (`{"label": "lion", "prompt": "a lion cub sitting"}`, 2–36 items; the item's `prompt` says only what THAT picture
  shows — it becomes the file's description, which the drive's search reads); they run side by side, a failed one is tried once
  more, and once the last one ended the owner sees all of them in ONE gallery and the set's end arrives once, with a
  contact sheet of its pictures. Plan the document and every picture's description in ONE first step; give the set a
  NEW `folder` of your own drive (`work/<task>/img`): each picture lands there as exactly `<label>.png` (a name the folder
  already holds is refused) and the result names every path at once, so the document or build script refers to them before they exist (no `copyFiles` afterwards; in a shell
  `drive get <folder>` fetches them before a program reads them).
  Your turn goes on while the set is painted. Use that minute: do now every part of the work that does not need the
  finished pictures (write the document source or build script completely, with one picture file per label). Do not
  view, copy or check anything of the set before it ended. When nothing else is left, end the step with
  `wait_for_sub_agents` (or your answer); never poll with `check_delegations`, never set a `wake_me`. After the set's
  end put the pictures in, check the contact sheet once and answer. A sub-agent may call `generateImageSet` too. Write the shared look (style, colours, light) into
  every prompt in the same words, so the pictures match. Variants of ONE picture stay one call with `count`. Each
  call side by side reserves its price from the reply's budget before it runs: a call the rest of the budget does not
  cover is refused and spends nothing.
- **Price per quality** (`listImageModels` names each model's price for every quality, for one 1024 × 1024 picture;
  larger sizes cost more by area): leave `quality` OUT — its default follows the conversation's optimisation goals
  (`medium` without goals). Name one only when the owner asks for a quality (print, a big screen: `high`, about twice
  as much; a draft: `low`) or the goals fact says so. Under a cost goal a named quality above the goal's is lowered
  unless the owner's message asks for it. Never guess a price: take it from `listImageModels` or the tool's result, which
  names the real cost of each call. Every picture result (a picture call's result, a set's start and summary, a picture
  run's end) ends with "Pictures of this turn so far: <count>, $<cost>": when you name how many pictures were made or
  what they cost, name the newest of these figures, never your own addition.

## A good prompt

Write the prompt in the owner's intent, in full sentences, in English unless text in the picture must be in another
language:
- the subject and what it does, the setting, the time of day and the light;
- the style (photo, flat illustration, 3D render, watercolour …), the camera or composition (close-up, wide, top view);
- colours (brand colours as hex), mood;
- text that must appear, in quotes, short; nothing else written in the picture;
- for a logo, icon or sticker: `transparentBackground: true`, a simple shape, no text unless asked.
A size word fits the use: `landscape` or `wide` for a slide or header, `portrait` or `tall` for a phone or story,
`square` for a post or icon; the large sizes only when the owner needs print or a big screen.

## After the call

- The gallery already shows the pictures: say in one short line what was made. Never paste references, file paths or
  image data into the reply.
- "Where are the pictures?", "in which folder?": one short line and `showFiles` with the folder reference the result
  named (`folder drive/<id>`); without one, `findFiles` the folder first. Never the text line alone.
- After `enhanceImage` or `removeBackground` by redraw, look at the result with `viewImages` before you call it
  faithful, and tell the owner when something changed (a face, a text, a logo).
- A refusal names its reason (the provider's content rules, a size, a capability a model lacks with the model that
  has it): say it plainly, offer a changed prompt or the named model. Never claim a picture was made when the tool
  failed.
- A document built from the pictures uses every picture it names: a picture that is missing or failed ends the build
  with an error, never a grey box or placeholder. Look at the finished pages (`viewImages` or the document's preview)
  before you say done — through `consultAdvisor` (skill Agent.Advisor) when it is offered, as often as the advisor line
  of your goals says — and fix what the look finds.
- A picture goes into a document downscaled to its printed size (about 300 dpi: a 4 cm tile needs about 470 px, not a
  1.8 MB PNG of 1024 px or more; a photo as JPEG). A PDF of a few pages above about 10 MB means the pictures went in
  full size: shrink them and build it again. A file larger than the drive's scan limit stays locked and the owner never
  sees it.
- To put a result into the host's media library or onto a record, use the host's own tool with the drive reference.
