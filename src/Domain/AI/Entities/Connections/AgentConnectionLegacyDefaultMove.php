<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One line of the connections redesign's data step ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionsService::moveLegacyDefaultsToOwnerPlace()}):
 * a connection that carried the former per-connection default, one capability of it, and what the step did or would
 * do there. Never stored.
 */
class AgentConnectionLegacyDefaultMove extends ValueObject
{
    /** @var string The capability became (or would become) the owner's standard account */
    public const string RESULT_MADE_STANDARD = 'made the standard';

    /** @var string Dry run: the capability would become the owner's standard account */
    public const string RESULT_WOULD_BECOME_STANDARD = 'would become the standard';

    /** @var string The connection already is the owner's standard account of the capability */
    public const string RESULT_ALREADY_STANDARD = 'already the standard';

    /** @var string The connection has no owner (an account of the agent has no owner's place) */
    public const string RESULT_SKIPPED_NO_OWNER = 'skipped: no owner (an account of the agent has no owner\'s place)';

    /** @var string The capability shown on a line that concerns the whole connection */
    public const string CAPABILITY_WHOLE_CONNECTION = '-';

    /** @var int The connection that carried the former default */
    public int $agentConnectionId = 0;

    /** @var int The owner's account; 0 when the connection has none */
    public int $ownerAccountId = 0;

    /** @var string The capability of the line, {@see CAPABILITY_WHOLE_CONNECTION} for the whole connection */
    public string $capability = self::CAPABILITY_WHOLE_CONNECTION;

    /** @var string What the step did or would do (one of the RESULT_ constants, or a skip naming the other standard account) */
    public string $result = '';

    public static function create(int $agentConnectionId, int $ownerAccountId, string $capability, string $result): static
    {
        $agentConnectionLegacyDefaultMove = static::newInstance();
        $agentConnectionLegacyDefaultMove->agentConnectionId = $agentConnectionId;
        $agentConnectionLegacyDefaultMove->ownerAccountId = $ownerAccountId;
        $agentConnectionLegacyDefaultMove->capability = $capability;
        $agentConnectionLegacyDefaultMove->result = $result;
        return $agentConnectionLegacyDefaultMove;
    }

    /** The result of a capability skipped because another connection of the owner is its standard account already */
    public static function buildResultSkippedForOtherStandard(int $otherStandardAgentConnectionId): string
    {
        return 'skipped: connection #' . $otherStandardAgentConnectionId . ' is the standard already';
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->agentConnectionId . '_' . $this->capability);
    }
}
