<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\FileChanges;

use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChangeModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionAddedColumnsSchemaService;

/**
 * Whether `AIConversationFileChanges` holds the columns of a downloaded file (`sourceUrl`, `agentBackgroundJobId`,
 * `fileRole`). The code runs before their DDL: until the three columns exist the repository of the file changes reads
 * and writes the other columns only (the three stay null on every loaded row: the trace, the sandbox chronicle, the
 * workspace files and the runs show the files without address, job and role), and the record of a download writes the
 * row without them ({@see AIConversationFileChangesService::findDownloadColumnsOfRows()}). The probe and its cache are
 * those of {@see AgentConnectionAddedColumnsSchemaService}.
 */
class AIConversationFileChangeSchemaService extends AgentConnectionAddedColumnsSchemaService
{
    /** @var string The prefix of the cache key of the table's complete verdict */
    public const string COMPLETE_VERDICT_CACHE_KEY_PREFIX = 'ddd-agents.fileChangeSchema.complete.';

    /** @var string[] The columns of the file changes added for downloaded files */
    public const array DOWNLOAD_COLUMNS = ['sourceUrl', 'agentBackgroundJobId', 'fileRole'];

    protected function getProbedColumnsByTableName(): array
    {
        return [(string)DBAIConversationFileChangeModel::getTableName() => static::DOWNLOAD_COLUMNS];
    }

    /** Whether a row may carry the address, the background job and the role of a downloaded file (the columns exist) */
    public function areDownloadColumnsAvailable(): bool
    {
        return $this->isAddedSchemaComplete();
    }
}
