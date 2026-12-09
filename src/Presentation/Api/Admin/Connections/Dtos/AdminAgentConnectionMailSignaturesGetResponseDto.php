<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureOverviews;
use DDD\Presentation\Base\Dtos\RestResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/** The signatures of a mail connection, one per send-as address. Since 0.43.0 */
class AdminAgentConnectionMailSignaturesGetResponseDto extends RestResponseDto
{
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public int $connectionId = 0;

    /** @var string|null The connection's provider (GOOGLE, IMAP, FAKE) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $provider = null;

    /** @var AgentConnectionMailSignatureOverviews One per send-as address */
    #[Parameter(in: Parameter::RESPONSE, required: true)]
    public AgentConnectionMailSignatureOverviews $mailSignatures;

    /** @var string|null What a change did (set, reverted, switched, loaded, test mail sent) */
    #[Parameter(in: Parameter::RESPONSE, required: false)]
    public ?string $note = null;

    public function __construct()
    {
        parent::__construct();
        $this->mailSignatures = new AgentConnectionMailSignatureOverviews();
    }
}
