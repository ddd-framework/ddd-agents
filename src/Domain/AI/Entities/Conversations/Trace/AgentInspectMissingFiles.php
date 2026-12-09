<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The files the conversation's calls looked for and did not store.
 *
 * @property AgentInspectMissingFile[] $elements
 * @method AgentInspectMissingFile[] getElements()
 * @method AgentInspectMissingFile|null first()
 * @method AgentInspectMissingFile|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectMissingFiles extends ObjectSet
{
}
