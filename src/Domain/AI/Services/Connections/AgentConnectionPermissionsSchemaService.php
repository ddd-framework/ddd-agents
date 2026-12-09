<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionActionModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionPermissionChangeModel;

/**
 * Whether the database holds what the permissions management added (the permissions release): the columns of the purpose, the approver
 * rule, the switch "on your explicit request" and the preset on `AgentConnections`, the access kind on
 * `AgentConnectionActions`, and the table `AgentConnectionPermissionChanges`. The code runs before its DDL:
 * - without the connection columns every connection reads with the purpose its ownership stands for
 *   ({@see AgentConnectionsService::findPurposeOfConnection()}: ACCOUNT_GRANTED PERSONAL, AGENT_OWNED AGENT), nothing is
 *   "pending", the approver follows that purpose, the switch is the preset's default, and every route that sets one of
 *   them answers 409 with the missing columns;
 * - without the access kind the audit row is written without it;
 * - without the table no history entry is written and the history reads empty.
 *
 * The probe and its cache are those of {@see AgentConnectionAddedColumnsSchemaService}.
 */
class AgentConnectionPermissionsSchemaService extends AgentConnectionAddedColumnsSchemaService
{
    /** @var string The prefix of the cache key of a table's complete verdict */
    public const string COMPLETE_VERDICT_CACHE_KEY_PREFIX = 'ddd-agents.permissionsSchema.complete.';

    /** @var string[] The columns of the connections added for the permissions management */
    public const array CONNECTION_COLUMNS = ['purpose', 'purposeConfirmedAt', 'purposeConfirmedByAccountId', 'approverRule', 'ownerRequestAllowed', 'presetPurpose'];

    /** @var string[] The column of the audit added for the access kind */
    public const array ACTION_COLUMNS = ['accessKind'];

    /** @var string[] The columns probed in the history table */
    public const array PERMISSION_CHANGE_COLUMNS = ['id', 'agentConnectionId', 'kind', 'capability', 'agentSpaceId', 'fromValue', 'toValue', 'trigger', 'revertsChangeId', 'revertedAt'];

    protected function getProbedColumnsByTableName(): array
    {
        return [
            (string)DBAgentConnectionModel::getTableName() => static::CONNECTION_COLUMNS,
            (string)DBAgentConnectionActionModel::getTableName() => static::ACTION_COLUMNS,
            (string)DBAgentConnectionPermissionChangeModel::getTableName() => static::PERMISSION_CHANGE_COLUMNS,
        ];
    }

    /** Whether the connections hold purpose, approver rule, switch and preset (the DDL ran) */
    public function hasConnectionPermissionColumns(): bool
    {
        $this->findMissingSchemaReason();
        return !$this->isMissingColumnOfModel(DBAgentConnectionModel::class, 'purpose');
    }

    /** Whether the history table exists */
    public function hasPermissionChangesTable(): bool
    {
        $this->findMissingSchemaReason();
        return !$this->isMissingColumnOfModel(DBAgentConnectionPermissionChangeModel::class, 'kind');
    }

    /** Whether the audit holds the access kind */
    public function hasActionAccessKindColumn(): bool
    {
        $this->findMissingSchemaReason();
        return !$this->isMissingColumnOfModel(DBAgentConnectionActionModel::class, 'accessKind');
    }
}
