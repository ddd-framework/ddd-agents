<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The live phases of the running calls of a conversation, one per call, keyed by the provider's call id
 * ({@see findPhaseOfCall()}).
 *
 * @property ToolCallLivePhase[] $elements
 * @method ToolCallLivePhase[] getElements()
 * @method ToolCallLivePhase|null first()
 * @method ToolCallLivePhase|null getByUniqueKey(string $uniqueKey)
 */
class ToolCallLivePhases extends ObjectSet
{
    /** The phase the call `$toolCallId` is in; null when it reported none */
    public function findPhaseOfCall(string $toolCallId): ?ToolCallPhase
    {
        return $this->getByUniqueKey(ToolCallLivePhase::uniqueKeyStatic($toolCallId))?->phase;
    }
}
