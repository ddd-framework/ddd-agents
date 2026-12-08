<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionAddressPostRequestDto extends RequestDto
{
    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;
    /** @var string the channel id */
    #[Parameter(in: Parameter::BODY, required: true)]
    public string $externalAddress = '';
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $displayName = null;
    #[Parameter(in: Parameter::BODY, required: false)]
    /** @var string READ_WHEN_ASKED, WATCH or ALWAYS (ALWAYS is refused for an EXTERNAL channel) */
    public string $behaviour = 'WATCH';
    #[Parameter(in: Parameter::BODY, required: false)]
    public string $postingUse = 'NONE';
    #[Parameter(in: Parameter::BODY, required: false)]
    public string $audience = 'INTERNAL';
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $requiredAccountRight = null;
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $purposeName = null;
    /** @var int WATCH: minutes after the agent's last post or mention during which it keeps reading the channel */
    #[Parameter(in: Parameter::BODY, required: false)]
    public int $watchCooldownMinutes = 60;
    /** @var bool WATCH / ALWAYS: the agent may answer a message without a mention when it is clearly meant for it */
    #[Parameter(in: Parameter::BODY, required: false)]
    public bool $answersWithoutMention = true;
    /**
     * @var int|null The agent space the channel's conversations work in: INTERNAL channels only, set only by a member of
     * the space; null = no space (each turn runs with the writer's own rights)
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $agentSpaceId = null;
}
