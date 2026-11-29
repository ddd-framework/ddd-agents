<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\ControlPanel\Dtos;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentControlPanelStatistics;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use DDD\Infrastructure\Validation\Constraints\Choice;

/** The request for the statistics of the control panel: the range, the bucket and what is left out. */
class AdminAgentControlPanelStatisticsGetRequestDto extends RequestDto
{
    /** @var string|null The first day of the range (`YYYY-MM-DD`, inclusive); omitted = 30 days up to `to` */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $from = null;

    /** @var string|null The last day of the range (`YYYY-MM-DD`, inclusive); omitted = today */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $to = null;

    /** @var string The bucket of the time series: `DAY`, or `WEEK` (keyed by the week's Monday) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Choice(choices: [AgentControlPanelStatistics::GRANULARITY_DAY, AgentControlPanelStatistics::GRANULARITY_WEEK])]
    public string $granularity = AgentControlPanelStatistics::GRANULARITY_DAY;

    /** @var bool Leave the application's test accounts out of the conversation and account counts */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public bool $excludeTestUsers = false;

    /** @var string The ordering of the top conversations: `totalCostInUSD`, `totalTokens` or `messageCount` */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Choice(choices: ['totalCostInUSD', 'totalTokens', 'messageCount'])]
    public string $topConversationsOrderBy = 'totalCostInUSD';
}
