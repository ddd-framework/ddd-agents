<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `findFiles`: words and filters over every drive of the conversation, or one folder of one of them. */
class AgentDriveFilesFindRequestDto extends RequestDto
{
    /** @var string|null Words of the name; an external drive also searches the content. `*.json` = files ending in .json (several allowed). May be empty with a filter */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $query = null;

    /** @var string|null Only below this folder or mount: a workspace path (`drivespaces/<name>/…`, the own drive also `drivespaces/<its title>`, `reports`) or a reference; omit or `drivespaces` for every drive */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $in = null;

    /**
     * @var string[]|null Where to search. `own` = our drive (the own drive and every mounted space: fast); a connected
     *     drive by its path as the place lines and `drivespaces` name it (e.g. a Google Drive: `drivespaces/<name>`;
     *     slow, seconds); `all` = every place, connected drives included (slowest). Several allowed. Not given: every
     *     place (`all`, unless this application set `own` as the default). Pass it whenever the request points to one
     *     place: the own drive, our documents, a file you saved earlier in this conversation, a recent upload, a space
     *     or a folder of one → `["own"]`; a Google Doc, Sheet or Slides or the person naming Google Drive → that drive
     *     only; `all` only when the place is unknown
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $sources = null;

    /**
     * @var string[]|null Narrow our drive to these spaces: `own` (this conversation's own space, the own drive),
     *     `drivespaces/<name>` or the space's name. Not given: every space you may read. Narrow it when the context
     *     names or implies a space (this conversation's space, a folder of a space); with `spaces` and no `sources` only
     *     these spaces are searched
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $spaces = null;

    /**
     * @var bool|null false = names only (the exact file name is known, e.g. `angebot-2025.xlsx`: fast, exact);
     *     true or not given = names and content (words and meaning: for "where does it say …")
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $inContent = null;

    /** @var string|null Created (uploaded) on or after this day (`Y-m-d`): "uploaded yesterday" = createdSince and createdUntil of that day */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $createdSince = null;

    /** @var string|null Created (uploaded) on or before this day (`Y-m-d`) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $createdUntil = null;

    /** @var string|null Only files uploaded by `me` (the person you work for: "that I uploaded") or by a principal key (`account:7`); a connected drive names it as not applied */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $uploadedBy = null;

    /** @var string[]|null How the file came in: UPLOAD (a person uploaded it), AGENT (an agent made it), COPY, IMPORT, MIGRATED; a connected drive names it as not applied */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $origins = null;

    /** @var string[]|null Kinds: FILE, FOLDER, GOOGLE_DOC, GOOGLE_SHEET, GOOGLE_SLIDES, PDF, DOCUMENT, SPREADSHEET, PRESENTATION, IMAGE, TEXT */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $kinds = null;

    /** @var string|null Changed on or after this day (`Y-m-d`); "last month" = changedSince its first day and changedUntil its last day */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $changedSince = null;

    /** @var string|null Changed on or before this day (`Y-m-d`) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $changedUntil = null;

    /** @var int|null Files of at least this many bytes */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $minSizeBytes = null;

    /** @var int|null Files of at most this many bytes */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $maxSizeBytes = null;

    /** @var string[]|null Tags every hit carries (our drive); `#tag` in `query` works too */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $tags = null;

    /** @var int|null Hits in total (default 20, at most 100) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $limit = null;

    /** @var string|null The `continuation` of the previous answer, with the same words and filters */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $continuation = null;

    /** @var bool|null With exactly one file found, its first page comes along (default true; false = the hit lines only) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?bool $readTop = null;
}
