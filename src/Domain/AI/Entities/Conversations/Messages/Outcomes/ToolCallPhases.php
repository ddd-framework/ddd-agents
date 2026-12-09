<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The phases of one tool call in the order they started ({@see ToolCallOutcome::$phases}), at most {@see ToolCallOutcome::MAX_PHASES}.
 *
 * @property ToolCallPhase[] $elements
 * @method ToolCallPhase[] getElements()
 * @method ToolCallPhase|null first()
 * @method ToolCallPhase|null getByUniqueKey(string $uniqueKey)
 */
class ToolCallPhases extends ObjectSet
{
    /** The phase that started last and has not ended; null when every phase ended. */
    public function findOpenPhase(): ?ToolCallPhase
    {
        $openPhase = null;
        foreach ($this->getElements() as $toolCallPhase) {
            if ($toolCallPhase->endedAt === null) {
                $openPhase = $toolCallPhase;
            }
        }
        return $openPhase;
    }
}
