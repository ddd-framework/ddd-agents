<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The levels of one OAuth consent the provider did not grant in full, one {@see AgentConnectionLevelShortfall} per
 * capability. Empty = everything asked for was granted.
 *
 * @property AgentConnectionLevelShortfall[] $elements
 * @method AgentConnectionLevelShortfall[] getElements()
 * @method AgentConnectionLevelShortfall|null first()
 */
class AgentConnectionLevelShortfalls extends ObjectSet
{
    /** @var string The query parameter of the OAuth callback's redirect that carries the shortfalls */
    public const string QUERY_PARAMETER = 'levelShortfalls';

    public function findOfCapability(string $capability): ?AgentConnectionLevelShortfall
    {
        foreach ($this->getElements() as $agentConnectionLevelShortfall) {
            if ($agentConnectionLevelShortfall->capability === $capability) {
                return $agentConnectionLevelShortfall;
            }
        }
        return null;
    }

    /** `MAIL SEND_WITH_APPROVAL, FILES WRITE_WITH_APPROVAL`: capability and requested level of each shortfall */
    public function describeRequestedLevels(): string
    {
        $requestedLevelTexts = [];
        foreach ($this->getElements() as $agentConnectionLevelShortfall) {
            $requestedLevelTexts[] = $agentConnectionLevelShortfall->capability . ' ' . $agentConnectionLevelShortfall->requestedLevel;
        }
        return implode(', ', $requestedLevelTexts);
    }

    /**
     * The value of {@see QUERY_PARAMETER}: `<capability>:<requested level>:<granted level>` per shortfall, joined by
     * commas (`MAIL:SEND_WITH_APPROVAL:READ,FILES:WRITE_WITH_APPROVAL:OFF`); empty for no shortfall
     */
    public function toQueryParameterValue(): string
    {
        $shortfallValues = [];
        foreach ($this->getElements() as $agentConnectionLevelShortfall) {
            $shortfallValues[] = $agentConnectionLevelShortfall->capability . ':' . $agentConnectionLevelShortfall->requestedLevel . ':' . $agentConnectionLevelShortfall->grantedLevel;
        }
        return implode(',', $shortfallValues);
    }
}
