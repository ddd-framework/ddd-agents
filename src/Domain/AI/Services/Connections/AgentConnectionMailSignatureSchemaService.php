<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionMailSignatureModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionMailSignatureVersionModel;

/**
 * Whether the database holds the tables of the mail signatures (`AgentConnectionMailSignatures`,
 * `AgentConnectionMailSignatureVersions`, since 0.43.0). The code may run before their DDL (a deploy before the
 * schema). Then {@see AgentConnectionMailSignatureService}:
 * - reads no signature: a draft gets none appended, the admin section lists the send-as addresses without versions,
 *   the signature tools read the sent mails and design as usual;
 * - refuses every write (setting, reverting, auto-append, loading from the provider) with the missing tables named,
 *   and keeps nothing the provider's signature would have become.
 *
 * The probe and its cache are those of {@see AgentConnectionAddedColumnsSchemaService}.
 */
class AgentConnectionMailSignatureSchemaService extends AgentConnectionAddedColumnsSchemaService
{
    /** @var string The prefix of the cache key of a table's complete verdict */
    public const string COMPLETE_VERDICT_CACHE_KEY_PREFIX = 'ddd-agents.mailSignatureSchema.complete.';

    /** @var string[] The columns probed in the signatures table */
    public const array MAIL_SIGNATURE_COLUMNS = ['id', 'agentConnectionId', 'address', 'source', 'isAutoAppendEnabled', 'currentVersionId'];

    /** @var string[] The columns probed in the versions table */
    public const array MAIL_SIGNATURE_VERSION_COLUMNS = ['id', 'agentConnectionMailSignatureId', 'versionNumber', 'html', 'text', 'origin'];

    protected function getProbedColumnsByTableName(): array
    {
        return [
            (string)DBAgentConnectionMailSignatureModel::getTableName() => static::MAIL_SIGNATURE_COLUMNS,
            (string)DBAgentConnectionMailSignatureVersionModel::getTableName() => static::MAIL_SIGNATURE_VERSION_COLUMNS,
        ];
    }

    /** Whether both tables exist: signatures can be read and written */
    public function hasMailSignatureTables(): bool
    {
        return $this->isAddedSchemaComplete();
    }
}
