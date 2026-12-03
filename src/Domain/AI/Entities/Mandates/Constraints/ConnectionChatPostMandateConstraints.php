<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Mandates\Constraints;

use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStep;

/**
 * Post into named channels of ONE chat connection ({@see \DDD\Domain\AI\Entities\Mandates\AgentMandate::ACTION_CONNECTION_CHAT_POST}).
 * Covers a post of the same connection into one of {@see $channelIds}.
 */
class ConnectionChatPostMandateConstraints extends AgentMandateConstraints
{
    public const ?string ACTION_CLASS = AgentMandate::ACTION_CONNECTION_CHAT_POST;

    /** @var int|null The chat connection */
    public ?int $agentConnectionId = null;

    /** @var string[] The provider's channel ids */
    public array $channelIds = [];

    /** @var string[] The channel names as the owner reads them; display only */
    public array $channelLabels = [];

    /**
     * @param int $agentConnectionId
     * @param string[] $channelIds
     * @param string[] $channelLabels
     * @return static
     */
    public static function create(int $agentConnectionId, array $channelIds, array $channelLabels = []): static
    {
        $constraints = new static();
        $constraints->agentConnectionId = $agentConnectionId;
        $constraints->channelIds = static::normalizeList($channelIds);
        $constraints->channelLabels = array_values(array_map('strval', $channelLabels));
        return $constraints;
    }

    public function covers(AgentMandateStep $agentMandateStep): bool
    {
        if ($this->agentConnectionId === null || $agentMandateStep->agentConnectionId !== $this->agentConnectionId) {
            return false;
        }
        $stepChannelIds = static::normalizeList($agentMandateStep->channelIds);
        if ($stepChannelIds === []) {
            return false;
        }
        foreach ($stepChannelIds as $stepChannelId) {
            if (!in_array($stepChannelId, $this->channelIds, true)) {
                return false;
            }
        }
        return true;
    }

    public function toCanonicalArray(): array
    {
        return [
            'objectType' => static::class,
            'agentConnectionId' => $this->agentConnectionId,
            'channelIds' => static::normalizeList($this->channelIds),
        ];
    }

    public function describeForOwner(): string
    {
        $channels = $this->channelLabels !== [] ? $this->channelLabels : $this->channelIds;
        return 'post into ' . implode(', ', $channels) . ' (connection #' . $this->agentConnectionId . ')';
    }

    public function getAgentConnectionId(): ?int
    {
        return $this->agentConnectionId;
    }
}
