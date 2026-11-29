<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The file changes one tool call hands over to be recorded ({@see AIConversationFileChangeDraft}), in the order they
 * are recorded ({@see \DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService::recordFileChanges()}).
 *
 * @property AIConversationFileChangeDraft[] $elements
 * @method AIConversationFileChangeDraft[] getElements()
 * @method AIConversationFileChangeDraft|null first()
 * @method AIConversationFileChangeDraft|null getByUniqueKey(string $uniqueKey)
 */
class AIConversationFileChangeDrafts extends ObjectSet
{
}
