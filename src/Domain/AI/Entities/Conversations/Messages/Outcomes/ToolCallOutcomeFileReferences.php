<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The files one tool call stored or changed ({@see ToolCallOutcome::$fileReferences}), at most {@see ToolCallOutcome::MAX_FILE_REFERENCES}.
 *
 * @property ToolCallOutcomeFileReference[] $elements
 * @method ToolCallOutcomeFileReference[] getElements()
 * @method ToolCallOutcomeFileReference|null first()
 * @method ToolCallOutcomeFileReference|null getByUniqueKey(string $uniqueKey)
 */
class ToolCallOutcomeFileReferences extends ObjectSet
{
}
