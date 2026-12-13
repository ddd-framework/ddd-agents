<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** Input of `consultAdvisor`: the brief and the pictures the advisor looks at. */
class AgentAdvisorConsultRequestDto extends RequestDto
{
    /** @var string What you ask, complete: the situation, the question, what you already know, what the answer should look like (required). The advisor sees nothing else. */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $brief = '';

    /** @var string[] Pictures the advisor looks at: file references (`images/901`, `drive/812`) or drive paths, e.g. the rendered pages of a document (an overview picture of several pages counts as one); at most 8 */
    #[Parameter(in: Parameter::BODY, required: false)]
    public array $files = [];
}
