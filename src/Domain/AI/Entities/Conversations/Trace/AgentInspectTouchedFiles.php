<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The files a conversation touched in one mount, by path.
 *
 * @property AgentInspectTouchedFile[] $elements
 * @method AgentInspectTouchedFile[] getElements()
 * @method AgentInspectTouchedFile|null first()
 * @method AgentInspectTouchedFile|null getByUniqueKey(string $uniqueKey)
 */
class AgentInspectTouchedFiles extends ObjectSet
{
    /**
     * @param string $path
     * @return AgentInspectTouchedFile|null The touched file of a path, or null
     */
    public function findByPath(string $path): ?AgentInspectTouchedFile
    {
        foreach ($this->getElements() as $agentInspectTouchedFile) {
            if ($agentInspectTouchedFile->path === $path) {
                return $agentInspectTouchedFile;
            }
        }
        return null;
    }
}
