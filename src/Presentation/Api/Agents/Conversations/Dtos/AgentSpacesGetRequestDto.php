<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\Conversations\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Range;

/**
 * The spaces the caller may choose ({@see \DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService::findAgentSpaceChoicesPageOfAccount()}).
 */
class AgentSpacesGetRequestDto extends RequestDto
{
    /** @var string|null A text the label must contain (case-insensitive) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 100)]
    public ?string $search = null;

    /** @var int The most choices to return (at most 200) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Range(min: 1, max: 200)]
    public int $top = 50;

    /** @var int How many matching choices to skip */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Range(min: 0)]
    public int $skip = 0;
}
