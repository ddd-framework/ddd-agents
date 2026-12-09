<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * A page of the files of a conversation.
 *
 * @property AgentInspectConversationFile[] $elements
 * @method AgentInspectConversationFile[] getElements()
 * @method AgentInspectConversationFile|null first()
 * @method AgentInspectConversationFile|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectConversationFiles extends ObjectSet
{
}
