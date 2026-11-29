<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `createGoogleDocument`: a new Google Doc, Sheet or Slides file in a folder of a connected drive. */
class AgentConnectionDocumentCreateRequestDto extends RequestDto
{
    /** @var string|null The drive connection by its name or id (listConnections); omitted = the one the folder belongs to */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $connection = null;

    /** @var string The target folder: its path (`drivespaces/Sales`, `drivespaces/Sales/Offers`) or the reference findFiles answered (`external/23`) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $in = '';

    /** @var string The new file's name (without extension) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $name = '';

    /** @var string SHEET, DOC or SLIDES */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $kind = 'SHEET';

    /** @var array[]|null A sheet's content: rows from A1, the first row the header, e.g. [["Status", "People"], ["Won", 80]] */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $rows = null;

    /** @var string|null A doc's text (plain text, paragraphs by line breaks) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $text = null;
}
