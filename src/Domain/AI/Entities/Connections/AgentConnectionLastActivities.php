<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The last activities of a connection, each key once
 *
 * @property AgentConnectionLastActivity[] $elements
 * @method AgentConnectionLastActivity[] getElements()
 * @method AgentConnectionLastActivity|null first()
 */
class AgentConnectionLastActivities extends ObjectSet
{
    public function findLastActiveAt(string $key): ?DateTime
    {
        $agentConnectionLastActivity = $this->getByUniqueKey(AgentConnectionLastActivity::uniqueKeyStatic($key));
        return $agentConnectionLastActivity instanceof AgentConnectionLastActivity ? $agentConnectionLastActivity->lastActiveAt : null;
    }

    /** Keeps the later time of a key (several sources of one key: received and posted) */
    public function addLaterOf(string $key, ?DateTime $lastActiveAt): static
    {
        if ($lastActiveAt === null) {
            return $this;
        }
        $knownLastActiveAt = $this->findLastActiveAt($key);
        if ($knownLastActiveAt !== null && $knownLastActiveAt >= $lastActiveAt) {
            return $this;
        }
        $agentConnectionLastActivity = AgentConnectionLastActivity::of($key, $lastActiveAt);
        if ($knownLastActiveAt !== null) {
            $knownLastActivity = $this->getByUniqueKey(AgentConnectionLastActivity::uniqueKeyStatic($key));
            $this->remove($knownLastActivity);
        }
        $this->add($agentConnectionLastActivity);
        return $this;
    }
}
