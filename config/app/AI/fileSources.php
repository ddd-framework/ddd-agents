<?php

declare(strict_types=1);

/**
 * The agent and the file sources of the application ({@see \DDD\Domain\Common\Services\Files\FileSource}: a media
 * library, the attachments of a ticket, a drive) — read as `Config::get('AI.fileSources')`
 * ({@see \DDD\Domain\AI\Entities\Drives\AgentFileSourceSettings}). An application replaces this file whole with its
 * own `config/app/AI/fileSources.php`; a missing key keeps its default (`viewImages.maxPerCall` and
 * `viewImages.svgMaxEdgePixels`, `viewImages.contactSheetAbove` and `viewImages.maxPerContactSheet` are read per key as
 * settings, `Config::getSetting()`).
 *
 * The drive tools of the package `agent.files` take a file of any source by its reference `<source>/<id>`
 * (`media/901`): shown as a card, read as a document, looked at as a picture, copied into a drive.
 *
 * `findTools`: per source name, the tool that finds or lists its files. A source has no folders; when the model
 * tries to list one, the refusal names this tool.
 * `viewImages`: the limits of the tool that shows pictures to the model. `maxPerCall` (default 8, at most the
 * executor's flood guard of 12 pictures per result), `maxSourceBytes` and `maxSourcePixels` of one source picture,
 * `svgMaxEdgePixels` (default 1024): the long edge of the PNG an SVG picture is rasterised to (Core's `SvgRasterizer`,
 * `rsvg-convert` under a memory cap; the host installs `librsvg2-bin` and `prlimit`, else an SVG is refused with the
 * reason). The picture is rendered by the server
 * (upright, without metadata, at most 2048 pixels on its long edge), brought to the wire profile and kept by the tool
 * picture store (`AI.toolCallImageStore`): process cache, shared cache with a TTL, object store. A picture the
 * application's flow rule forbids to keep durably (a person's own file) never reaches the object store.
 * `contactSheetAbove` (default 6): more pictures than this are shown as ONE numbered contact sheet unless the call asks
 * for `layout` SEPARATE; `maxPerContactSheet` (default 36, at most 64): the most pictures of one sheet
 * (`AgentContactSheetService`: tiles of at most 512 pixels on a sheet of at most 2048 pixels, JPEG).
 * `attachedFiles`: `maxFiles`, the most files one `AttachedFiles` block of an owner's message carries (at most 50): a
 * message with more is refused (400); the composer reads the same value (`AgentsEnvironment.attachedFilesMax`).
 */
return [
    'findTools' => [],
    'viewImages' => [
        'maxPerCall' => 8,
        'svgMaxEdgePixels' => 1024,
        'contactSheetAbove' => 6,
        'maxPerContactSheet' => 36,
        'maxSourceBytes' => 20_971_520,
        'maxSourcePixels' => 50_000_000,
    ],
    'attachedFiles' => [
        'maxFiles' => 12,
    ],
];
