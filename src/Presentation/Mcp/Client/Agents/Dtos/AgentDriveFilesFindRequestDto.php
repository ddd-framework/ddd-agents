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

    /** @var string[]|null Kinds: FILE, FOLDER, GOOGLE_DOC, GOOGLE_SHEET, GOOGLE_SLIDES, PDF, DOCUMENT, SPREADSHEET, PRESENTATION, IMAGE, TEXT */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $kinds = null;

    /** @var string|null Changed on or after this day (`Y-m-d`) */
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
