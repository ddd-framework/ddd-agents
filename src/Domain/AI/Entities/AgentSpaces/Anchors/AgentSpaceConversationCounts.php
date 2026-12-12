<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The conversation counts of the caller's history per space ({@see AgentSpaceConversationCount}).
 *
 * @property AgentSpaceConversationCount[] $elements
 * @method AgentSpaceConversationCount getByUniqueKey(string $uniqueKey)
 * @method AgentSpaceConversationCount[] getElements()
 */
class AgentSpaceConversationCounts extends ObjectSet
{
}
