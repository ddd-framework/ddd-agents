<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The channels of a Slack workspace, each once by its id
 *
 * @property AgentConnectionSlackChannel[] $elements
 * @method AgentConnectionSlackChannel[] getElements()
 * @method AgentConnectionSlackChannel|null first()
 */
class AgentConnectionSlackChannels extends ObjectSet
{
    public function findByChannelId(string $channelId): ?AgentConnectionSlackChannel
    {
        $agentConnectionSlackChannel = $this->getByUniqueKey(AgentConnectionSlackChannel::uniqueKeyStatic($channelId));
        return $agentConnectionSlackChannel instanceof AgentConnectionSlackChannel ? $agentConnectionSlackChannel : null;
    }

    /** @return string[] the channel ids, in order */
    public function getChannelIds(): array
    {
        $channelIds = [];
        foreach ($this->getElements() as $agentConnectionSlackChannel) {
            $channelIds[] = $agentConnectionSlackChannel->channelId;
        }
        return $channelIds;
    }

    /** Sorted by name (case-insensitive), then id */
    public function sortByName(): static
    {
        $this->sort(static fn (AgentConnectionSlackChannel $first, AgentConnectionSlackChannel $second): int => [mb_strtolower($first->name), $first->channelId] <=> [mb_strtolower($second->name), $second->channelId]);
        return $this;
    }
}
