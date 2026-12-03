<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Mandates\Dtos;

use DDD\Domain\AI\Entities\Mandates\AgentMandateListItems;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The mandates of the admin list, newest first, each with what it allows, what it is bound to and its last use. */
class AdminAgentMandatesGetResponseDto extends RestResponseDto
{
    /** @var string Whose mandates the list holds: `own` or `all` */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public string $scope = 'own';

    /** @var AgentMandateListItems The listed mandates */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentMandateListItems $items;
}
