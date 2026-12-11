<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Permissions;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * Several purpose confirmations of one request ({@see AgentConnectionPurposeConfirmation}). Since the connections redesign.
 *
 * @property AgentConnectionPurposeConfirmation[] $elements
 * @method AgentConnectionPurposeConfirmation[] getElements()
 * @method AgentConnectionPurposeConfirmation|null first()
 */
class AgentConnectionPurposeConfirmations extends ObjectSet
{
}
