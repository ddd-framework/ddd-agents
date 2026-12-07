<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The connections a `ConnectionStatus` widget shows, one per connection, in the order the widget names them.
 *
 * @property AgentConnectionStatusView[] $elements
 * @method AgentConnectionStatusView[] getElements()
 * @method AgentConnectionStatusView|null first()
 * @method AgentConnectionStatusView|null getByUniqueKey(string $uniqueKey)
 */
class AgentConnectionStatusViews extends ObjectSet
{
}
