<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\AgentSpaces\Anchors;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * How many conversations of the caller's history each chip of the history filter shows (the conversations list with
 * `includeCountsByAgentSpaceKind`): the counts of `agentSpaceKind=SHARED`, `PERSONAL` and `ALL`
 * ({@see AgentSpaceConversationsFilter}), ROOT conversations only, customer-visible, under the read rights. Each count
 * is the `totalCount` the list answers for that kind (without further `filters`).
 *
 * - `shared`: the conversations in the shared spaces whose audience the caller belongs to;
 * - `personal`: the caller's OWN conversations in its personal space and its own conversations without a space;
 * - `all`: their union (the two never overlap, nothing is counted twice).
 */
class AgentSpaceKindConversationCounts extends ValueObject
{
    /** @var int The root conversations of the shared spaces of the caller's audiences */
    public int $shared = 0;

    /** @var int The caller's own root conversations in its personal space and without a space */
    public int $personal = 0;

    /** @var int The union of `shared` and `personal` */
    public int $all = 0;
}
