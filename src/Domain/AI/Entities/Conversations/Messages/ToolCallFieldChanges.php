<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The fields one tool call changed on one record ({@see ToolCallRecordChange::$fieldChanges}), in the order the
 * statement wrote them.
 *
 * @property ToolCallFieldChange[] $elements
 * @method ToolCallFieldChange[] getElements()
 * @method ToolCallFieldChange|null first()
 * @method ToolCallFieldChange|null getByUniqueKey(string $uniqueKey)
 */
class ToolCallFieldChanges extends ObjectSet
{
    /**
     * The change of the field $fieldName; null when the call did not change it.
     *
     * @param string $fieldName
     * @return ToolCallFieldChange|null
     */
    public function findByFieldName(string $fieldName): ?ToolCallFieldChange
    {
        foreach ($this->getElements() as $toolCallFieldChange) {
            if ($toolCallFieldChange->fieldName === $fieldName) {
                return $toolCallFieldChange;
            }
        }
        return null;
    }
}
