<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The commands and file changes of a sandbox chronicle, oldest first.
 *
 * @property AgentInspectSandboxChronicleEntry[] $elements
 * @method AgentInspectSandboxChronicleEntry[] getElements()
 * @method AgentInspectSandboxChronicleEntry|null first()
 * @method AgentInspectSandboxChronicleEntry|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectSandboxChronicleEntries extends ObjectSet
{
}
