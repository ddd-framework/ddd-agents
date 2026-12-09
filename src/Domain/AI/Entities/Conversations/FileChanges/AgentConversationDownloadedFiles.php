<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The files one slice of a download stored ({@see AgentConversationFilesRecorder}), written in one statement.
 *
 * @property AgentConversationDownloadedFile[] $elements
 * @method AgentConversationDownloadedFile[] getElements()
 * @method AgentConversationDownloadedFile|null first()
 * @method AgentConversationDownloadedFile|null getByUniqueKey(string $uniqueKey)
 */
class AgentConversationDownloadedFiles extends ObjectSet
{
}
