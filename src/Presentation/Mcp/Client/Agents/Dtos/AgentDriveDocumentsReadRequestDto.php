<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `readDocuments`: the text of several documents of a drive in one call. */
class AgentDriveDocumentsReadRequestDto extends RequestDto
{
    /** @var string[] The documents: paths (`drivespaces/<space>/…`) or references (`external/<id>`, `drive/<id>`) as findFiles and listFiles answer them; at most AI.documents maxDocumentsPerRead (required) */
    #[Parameter(in: Parameter::BODY, required: true)]
    public array $paths = [];
}
