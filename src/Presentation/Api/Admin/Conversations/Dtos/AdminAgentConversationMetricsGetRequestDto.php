<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Conversations\Dtos;


/**
 * The metrics above the list of inspected agent conversations: the filters of the list. Without `from` the period is the
 * 30 days up to `to` (or today), so that a period before it exists to compare with.
 */
class AdminAgentConversationMetricsGetRequestDto extends AdminAgentConversationsGetRequestDto
{
}
