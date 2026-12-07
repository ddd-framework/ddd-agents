<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\AgentConnectionAddressChoices;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionAddressChoicesGetResponseDto extends RestResponseDto
{
    /** @var AgentConnectionAddressChoices The account rights a channel may require (`requiredAccountRight`); empty = none offered */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionAddressChoices $rightChoices;

    /** @var AgentConnectionAddressChoices The purposes a new conversation of a channel may start as (`purposeName`); empty = none offered */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionAddressChoices $purposeChoices;

    /** @var AgentConnectionAddressChoices The accounts the signed-in account may link a chat user to (`value` = the account id) */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionAddressChoices $accountChoices;

    public function __construct()
    {
        parent::__construct();
        $this->rightChoices = new AgentConnectionAddressChoices();
        $this->purposeChoices = new AgentConnectionAddressChoices();
        $this->accountChoices = new AgentConnectionAddressChoices();
    }
}
