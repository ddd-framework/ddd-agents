<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The files of one chat post with their bytes, in order, read right before the upload; never stored.
 *
 * @property AgentConnectionChatUpload[] $elements
 * @method AgentConnectionChatUpload[] getElements()
 */
class AgentConnectionChatUploads extends ObjectSet
{
}
