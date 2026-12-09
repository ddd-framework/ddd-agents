<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The files whose state a reader asks for in one call ({@see AgentConversationFileStatesProvider}).
 *
 * @property AgentConversationFileReference[] $elements
 * @method AgentConversationFileReference[] getElements()
 * @method AgentConversationFileReference|null first()
 * @method AgentConversationFileReference|null getByUniqueKey(string $uniqueKey)
 */
class AgentConversationFileReferences extends ObjectSet
{
}
