<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The attachments of one mail ({@see AgentConnectionMailAttachment}), unique by their part id.
 *
 * @property AgentConnectionMailAttachment[] $elements
 * @method AgentConnectionMailAttachment[] getElements()
 * @method AgentConnectionMailAttachment|null first()
 */
class AgentConnectionMailAttachments extends ObjectSet
{
}
