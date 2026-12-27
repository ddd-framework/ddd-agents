<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileOrigin;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeText;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeDraft;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeDrafts;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChanges;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeSettings;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangesPurge;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChange;
use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChangeModel;
use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChanges;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Files\AgentTextDiffService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\ObjectStorage\BasicObjectStorage;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Infrastructure\Services\ObjectStorageService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Psr\Cache\InvalidArgumentException;
use Psr\Log\LogLevel;
use ReflectionException;
use RuntimeException;
use Throwable;

/**
 * Records and reads the file changes of tool calls ({@see AIConversationFileChange}).
 *
 * Recording: a tool package that changed a file hands over a draft per file and the provenance of its call
 * ({@see recordFileChange()}, {@see recordFileChanges()}). The service fills the conversation, the tool-call row, the
 * account and the space from the provenance, compares the two texts of the draft ({@see AgentTextDiffService}),
 * shortens credentials in the diff, keeps a preview on the row and the whole diff in the object store named by
 * `AI.fileChanges.objectStorageName`. It is FAIL-OPEN: the file is already changed when the row is written, so a
 * failure is logged and the tool's answer stays (the turn-event writer's rule). Rows are written with one raw INSERT
 * each, outside the entity manager, so no live entity of the turn is touched.
 *
 * Reading: {@see findOfConversation()} and {@see findOfToolCallMessageIds()} apply the conversation's read rights.
 *
 * @method AIConversationFileChange find(string|int|null $entityId, bool $useEntityRegistrCache = true)
 * @method AIConversationFileChanges findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBAIConversationFileChange getEntityRepoClassInstance()
 * @method DBAIConversationFileChanges getEntitySetRepoClassInstance()
 */
class AIConversationFileChangesService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AIConversationFileChange::class;

    public const string CONFIG_KEY = 'AI.fileChanges';

    /** @var string The content type of a stored diff. */
    public const string STORED_DIFF_CONTENT_TYPE = 'text/x-diff';

    /** @var int Up to this many changes of one call each row is written by itself; more are written in multi-row statements. */
    public const int MAX_SINGLE_ROW_WRITES_PER_CALL = 50;

    /** @var int The rows of one multi-row statement. */
    public const int ROWS_PER_INSERT_STATEMENT = 100;

    /** @var int The changes recorded for one call; the rest is dropped and reported once. */
    public const int MAX_RECORDED_CHANGES_PER_CALL = 2_000;

    /**
     * @var bool Set when an insert found no table: the host has not created it yet. The recording then stays off for
     * the rest of the process, so a missing table is reported once and not with every changed file.
     */
    protected static bool $isTableMissingInThisProcess = false;

    /** @var string[] The columns of one inserted row, in statement order. */
    protected const array INSERT_COLUMNS = [
        'aiConversationId', 'rootConversationId', 'aiConversationMessageId', 'toolCallId', 'toolName', 'accountId',
        'agentSpaceId', 'source', 'mountKind', 'mountName', 'driveSpaceId', 'path', 'previousPath', 'changeType',
        'sizeBefore', 'sizeAfter', 'sha256Before', 'sha256After', 'contentType', 'isBinary', 'linesAdded', 'linesRemoved',
        'diffState', 'diffPreview', 'diffStorageKey', 'driveNodeId', 'driveFileVersionId', 'previousDriveFileVersionId',
        'externalItemId', 'externalRevisionId', 'previousExternalRevisionId',
    ];

    /**
     * The columns of a downloaded file (`sourceUrl`, `agentBackgroundJobId`, `fileRole`): written only by a statement
     * whose rows carry one of them and only once the table has them ({@see AIConversationFileChangeSchemaService}), so
     * a host before the additive DDL keeps recording every change, the download without its address, job and role.
     */
    protected const array DOWNLOAD_COLUMNS = AIConversationFileChangeSchemaService::DOWNLOAD_COLUMNS;

    /**
     * The settings of the recording (`AI.fileChanges`).
     *
     * @return AIConversationFileChangeSettings
     */
    public function getSettings(): AIConversationFileChangeSettings
    {
        return AIConversationFileChangeSettings::fromConfigNode($this->readConfigNode(self::CONFIG_KEY));
    }

    /**
     * Whether a call's file changes are recorded: the recording is on and the call runs in a conversation of the
     * agent. A call without one (the HTTP-MCP server, a console call, a harness call of an evaluation) records nothing.
     * A recorder asks this before it reads any bytes for a diff.
     *
     * @param AgentToolCallProvenance|null $callProvenance
     * @return bool
     */
    public function isRecordedForCall(?AgentToolCallProvenance $callProvenance): bool
    {
        if ($callProvenance === null || $callProvenance->isEvalHarnessCall || $callProvenance->isDirectCallWithoutAgent) {
            return false;
        }
        if (static::$isTableMissingInThisProcess || $this->resolveConversationIdOfCall($callProvenance) === null) {
            return false;
        }
        return $this->getSettings()->enabled;
    }

    /**
     * Records one file change of a tool call. The conversation, the tool-call row, the account and the space come from
     * the provenance; the diff is computed from the draft's texts. Never throws to the tool: a failure is logged and
     * answers null — except a database error inside an open claim-fenced write, which must fail that write
     * ({@see rethrowInsideClaimFencedWrite()}).
     *
     * @param AgentToolCallProvenance $callProvenance the provenance of the call that changed the file
     * @param AIConversationFileChangeDraft $fileChangeDraft
     * @return AIConversationFileChange|null the stored row; null when nothing was recorded
     * @throws DBALException only inside an open claim-fenced write
     */
    public function recordFileChange(AgentToolCallProvenance $callProvenance, AIConversationFileChangeDraft $fileChangeDraft): ?AIConversationFileChange
    {
        $fileChangeDrafts = new AIConversationFileChangeDrafts();
        $fileChangeDrafts->add($fileChangeDraft);
        return $this->recordFileChanges($callProvenance, $fileChangeDrafts)->first();
    }

    /**
     * Records the file changes of one tool call, in the order given ({@see recordFileChange()}). Up to
     * {@see MAX_SINGLE_ROW_WRITES_PER_CALL} changes every row is written by itself and carries its id; a call that
     * changed more files writes the rows without a stored diff in multi-row statements (those answer without an id),
     * and beyond {@see MAX_RECORDED_CHANGES_PER_CALL} the rest is dropped and reported.
     *
     * @param AgentToolCallProvenance $callProvenance the provenance of the call that changed the files
     * @param AIConversationFileChangeDrafts $fileChangeDrafts
     * @return AIConversationFileChanges the stored rows
     * @throws DBALException only inside an open claim-fenced write
     */
    public function recordFileChanges(AgentToolCallProvenance $callProvenance, AIConversationFileChangeDrafts $fileChangeDrafts): AIConversationFileChanges
    {
        $recordedFileChanges = AIConversationFileChanges::newInstance();
        try {
            if ($fileChangeDrafts->isEmpty() || !$this->isRecordedForCall($callProvenance)) {
                return $recordedFileChanges;
            }
            $settings = $this->getSettings();
            if (count($fileChangeDrafts) > static::MAX_RECORDED_CHANGES_PER_CALL) {
                $this->logRecordingFailure(
                    new RuntimeException(sprintf('%d file changes of one call, %d recorded', count($fileChangeDrafts), static::MAX_RECORDED_CHANGES_PER_CALL)),
                    'limit',
                    $callProvenance
                );
                $fileChangeDrafts = $fileChangeDrafts->getElementsSlice(0, static::MAX_RECORDED_CHANGES_PER_CALL);
            }
            $writesEveryRowByItself = count($fileChangeDrafts) <= static::MAX_SINGLE_ROW_WRITES_PER_CALL;
            $fileChangesOfMultiRowWrite = [];
            foreach ($fileChangeDrafts->getElements() as $fileChangeDraft) {
                $fullDiff = null;
                $fileChange = $this->buildFileChangeFromDraft($callProvenance, $fileChangeDraft, $settings, $fullDiff);
                if ($fileChange === null) {
                    continue;
                }
                if (!$writesEveryRowByItself && $fullDiff === null) {
                    $fileChangesOfMultiRowWrite[] = $fileChange;
                    continue;
                }
                if ($this->writeFileChange($fileChange, $fullDiff, $settings, $callProvenance)) {
                    $recordedFileChanges->add($fileChange);
                }
            }
            foreach (array_chunk($fileChangesOfMultiRowWrite, static::ROWS_PER_INSERT_STATEMENT) as $fileChangesOfStatement) {
                try {
                    $this->insertFileChanges($fileChangesOfStatement);
                    foreach ($fileChangesOfStatement as $fileChangeOfStatement) {
                        $recordedFileChanges->add($fileChangeOfStatement);
                    }
                } catch (Throwable $insertFailure) {
                    $this->rethrowInsideClaimFencedWrite($insertFailure);
                    $this->logRecordingFailure($insertFailure, 'insert', $callProvenance);
                }
            }
        } catch (Throwable $recordingFailure) {
            $this->rethrowInsideClaimFencedWrite($recordingFailure);
            $this->logRecordingFailure($recordingFailure, 'record', $callProvenance);
        }
        return $recordedFileChanges;
    }

    /**
     * Records the files a download stored, outside the call's own process (a background job's slice, the browser's
     * file sink): the origin names the conversation, the tool-call row and the job, the drafts carry change type
     * `DOWNLOADED`, source `WEB` and the facts of each file. One bulk write as {@see recordFileChanges()}; fail-open.
     *
     * @return AIConversationFileChanges the stored rows
     * @throws DBALException only inside an open claim-fenced write
     */
    public function recordFileChangesOfOrigin(AgentConversationFileOrigin $agentConversationFileOrigin, AIConversationFileChangeDrafts $fileChangeDrafts): AIConversationFileChanges
    {
        if ($agentConversationFileOrigin->aiConversationId === null) {
            return AIConversationFileChanges::newInstance();
        }
        $toolCallOriginMessage = null;
        if ($agentConversationFileOrigin->toolCallMessageId !== null) {
            $toolCallOriginMessage = AIConversationMessage::newInstance();
            $toolCallOriginMessage->id = $agentConversationFileOrigin->toolCallMessageId;
        }
        $callProvenance = new AgentToolCallProvenance(
            toolCallOriginMessage: $toolCallOriginMessage,
            conversationId: $agentConversationFileOrigin->aiConversationId,
            rootConversationId: $agentConversationFileOrigin->rootConversationId ?? $agentConversationFileOrigin->aiConversationId,
            toolName: $agentConversationFileOrigin->toolName
        );
        $callProvenance->toolCallId = $agentConversationFileOrigin->toolCallId;
        $callProvenance->agentSpaceId = $agentConversationFileOrigin->agentSpaceId;
        $callProvenance->conversationOwnerAccountId = $agentConversationFileOrigin->accountId;
        foreach ($fileChangeDrafts->getElements() as $fileChangeDraft) {
            $fileChangeDraft->agentBackgroundJobId ??= $agentConversationFileOrigin->agentBackgroundJobId;
            $fileChangeDraft->sourceUrl ??= $agentConversationFileOrigin->sourceUrl;
        }
        return $this->recordFileChanges($callProvenance, $fileChangeDrafts);
    }

    /**
     * The row of a draft, not yet stored: the ids of the call, the descriptive fields and the diff (state, counts,
     * preview). `$fullDiff` receives the whole diff when it is longer than the preview, null otherwise. Null for a
     * draft without a path or a call without a conversation.
     *
     * @param AgentToolCallProvenance $callProvenance
     * @param AIConversationFileChangeDraft $fileChangeDraft
     * @param AIConversationFileChangeSettings|null $settings the settings; null reads them
     * @param string|null $fullDiff the whole diff when the preview is only its start
     * @return AIConversationFileChange|null
     */
    public function buildFileChangeFromDraft(
        AgentToolCallProvenance $callProvenance,
        AIConversationFileChangeDraft $fileChangeDraft,
        ?AIConversationFileChangeSettings $settings = null,
        ?string &$fullDiff = null
    ): ?AIConversationFileChange {
        $fullDiff = null;
        $aiConversationId = $this->resolveConversationIdOfCall($callProvenance);
        if ($aiConversationId === null || $fileChangeDraft->path === '') {
            return null;
        }
        $settings ??= $this->getSettings();
        $fileChange = AIConversationFileChange::newInstance();
        $fileChange->aiConversationId = $aiConversationId;
        $fileChange->rootConversationId = $callProvenance->getTreeRootConversationIdForToolCall() ?? $aiConversationId;
        $fileChange->aiConversationMessageId = $this->resolveToolCallMessageIdOfCall($callProvenance);
        $fileChange->toolCallId = $callProvenance->toolCallId !== null ? mb_substr($callProvenance->toolCallId, 0, 191) : null;
        $fileChange->toolName = $callProvenance->toolName !== null ? mb_substr($callProvenance->toolName, 0, 191) : null;
        $fileChange->accountId = $callProvenance->getConversationOwnerAccountIdOrAuthAccountId(null);
        $fileChange->agentSpaceId = $callProvenance->agentSpaceId;
        $fileChange->source = $fileChangeDraft->source;
        $fileChange->mountKind = $fileChangeDraft->mountKind;
        $fileChange->mountName = $fileChangeDraft->mountName !== null ? mb_substr($fileChangeDraft->mountName, 0, 191) : null;
        $fileChange->driveSpaceId = $fileChangeDraft->driveSpaceId;
        $fileChange->path = $fileChangeDraft->path;
        $fileChange->previousPath = $fileChangeDraft->previousPath;
        $fileChange->changeType = $fileChangeDraft->changeType;
        $fileChange->sizeBefore = $fileChangeDraft->sizeBefore;
        $fileChange->sizeAfter = $fileChangeDraft->sizeAfter;
        $fileChange->sha256Before = $fileChangeDraft->sha256Before;
        $fileChange->sha256After = $fileChangeDraft->sha256After;
        $fileChange->contentType = $fileChangeDraft->contentType !== null ? mb_substr($fileChangeDraft->contentType, 0, 191) : null;
        $fileChange->isBinary = $fileChangeDraft->isBinary ?? false;
        $fileChange->linesAdded = $fileChangeDraft->linesAdded;
        $fileChange->linesRemoved = $fileChangeDraft->linesRemoved;
        $fileChange->diffState = $fileChangeDraft->diffState ?? AIConversationFileChange::DIFF_STATE_NONE;
        $fileChange->diffPreview = null;
        $fileChange->diffStorageKey = null;
        $fileChange->driveNodeId = $fileChangeDraft->driveNodeId;
        $fileChange->driveFileVersionId = $fileChangeDraft->driveFileVersionId;
        $fileChange->previousDriveFileVersionId = $fileChangeDraft->previousDriveFileVersionId;
        $fileChange->externalItemId = $fileChangeDraft->externalItemId;
        $fileChange->externalRevisionId = $fileChangeDraft->externalRevisionId;
        $fileChange->previousExternalRevisionId = $fileChangeDraft->previousExternalRevisionId;
        $fileChange->sourceUrl = ToolCallOutcomeText::shortenAddress($fileChangeDraft->sourceUrl);
        $fileChange->agentBackgroundJobId = $fileChangeDraft->agentBackgroundJobId;
        $fileChange->fileRole = $fileChangeDraft->fileRole !== null ? mb_substr($fileChangeDraft->fileRole, 0, AIConversationFileChange::FILE_ROLE_MAX_CHARS) : null;
        if ($fileChangeDraft->diffState === null) {
            $fullDiff = $this->applyDiffOfDraft($fileChange, $fileChangeDraft, $settings);
        }
        return $fileChange;
    }

    /**
     * The file changes of one conversation, oldest first, under the reader's rights.
     *
     * @param AIConversation $conversation
     * @return AIConversationFileChanges
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findOfConversation(AIConversation $conversation): AIConversationFileChanges
    {
        if (!isset($conversation->id)) {
            return AIConversationFileChanges::newInstance();
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("{$baseModelAlias}.aiConversationId = :aiConversationId")
            ->setParameter('aiConversationId', $conversation->id)
            ->addOrderBy("{$baseModelAlias}.id", 'ASC');
        return $repoClass->find($queryBuilder, false) ?? AIConversationFileChanges::newInstance();
    }

    /**
     * The file changes of a whole delegation tree (the conversation's root and every sub-agent conversation below
     * it), oldest first, under the reader's rights.
     *
     * @param AIConversation $conversation any conversation of the tree
     * @return AIConversationFileChanges
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findOfConversationTree(AIConversation $conversation): AIConversationFileChanges
    {
        if (!isset($conversation->id)) {
            return AIConversationFileChanges::newInstance();
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("{$baseModelAlias}.rootConversationId = :rootConversationId")
            ->setParameter('rootConversationId', $conversation->getTreeRootConversationId())
            ->addOrderBy("{$baseModelAlias}.id", 'ASC');
        return $repoClass->find($queryBuilder, false) ?? AIConversationFileChanges::newInstance();
    }

    /**
     * The file changes of a set of tool-call rows, oldest first, under the reader's rights.
     *
     * @param int[] $aiConversationMessageIds the ids of the tool-call messages
     * @return AIConversationFileChanges
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findOfToolCallMessageIds(array $aiConversationMessageIds): AIConversationFileChanges
    {
        $aiConversationMessageIds = array_values(array_unique(array_filter(array_map('intval', $aiConversationMessageIds))));
        if ($aiConversationMessageIds === []) {
            return AIConversationFileChanges::newInstance();
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("{$baseModelAlias}.aiConversationMessageId IN (:aiConversationMessageIds)")
            ->setParameter('aiConversationMessageIds', $aiConversationMessageIds)
            ->addOrderBy("{$baseModelAlias}.id", 'ASC');
        return $repoClass->find($queryBuilder, false) ?? AIConversationFileChanges::newInstance();
    }

    /**
     * The whole diff of a file change: the stored object when the row names one and it can be read, else the preview;
     * null for a row without a diff. The text is as it was stored (credentials shortened). Never throws: a failed
     * read of the store is logged and answers the preview.
     *
     * @param AIConversationFileChange $fileChange a row the caller read under its rights
     * @return string|null
     */
    public function readFullDiff(AIConversationFileChange $fileChange): ?string
    {
        $diffPreview = ($fileChange->diffPreview ?? '') !== '' ? $fileChange->diffPreview : null;
        if (!$fileChange->hasStoredDiff()) {
            return $diffPreview;
        }
        try {
            $objectStorage = $this->findObjectStorage($this->getSettings());
            $storedDiff = $objectStorage?->getObjectContent((string)$fileChange->diffStorageKey);
            return $storedDiff !== null && $storedDiff !== '' ? $storedDiff : $diffPreview;
        } catch (Throwable $readFailure) {
            $this->logStoreFailure($readFailure, 'read', (string)$fileChange->diffStorageKey);
            return $diffPreview;
        }
    }

    /**
     * Erases the stored diffs of conversations that are about to be deleted. Call it BEFORE the conversation rows go:
     * the keys are read from the file-change rows, which are deleted with their conversation. Never throws; a failed
     * read or delete is logged.
     *
     * @param int[] $aiConversationIds
     * @return int the objects deleted
     */
    public function eraseStoredDiffsOfConversationIds(array $aiConversationIds): int
    {
        return $this->eraseStoredDiffsOfStorageKeys($this->findStoredDiffStorageKeysOfConversationIds($aiConversationIds));
    }

    /**
     * The keys of the stored diffs of conversations (what {@see eraseStoredDiffsOfStorageKeys()} takes): for a purge
     * that reads before its rows go and erases once they are gone. Never throws; a failed read is logged and answers
     * what was read so far.
     *
     * @param int[] $aiConversationIds
     * @return string[]
     */
    public function findStoredDiffStorageKeysOfConversationIds(array $aiConversationIds): array
    {
        $aiConversationIds = array_values(array_unique(array_filter(array_map('intval', $aiConversationIds))));
        $diffStorageKeys = [];
        if ($aiConversationIds === []) {
            return $diffStorageKeys;
        }
        try {
            $tableName = $this->getTableName();
            $connection = EntityManagerFactory::getInstance()->getConnection();
            foreach (array_chunk($aiConversationIds, 500) as $aiConversationIdChunk) {
                $storedKeys = $connection->fetchFirstColumn(
                    "SELECT `diffStorageKey` FROM `$tableName` WHERE `aiConversationId` IN (:aiConversationIds) AND `diffStorageKey` IS NOT NULL",
                    ['aiConversationIds' => $aiConversationIdChunk],
                    ['aiConversationIds' => ArrayParameterType::INTEGER]
                );
                foreach ($storedKeys as $storedKey) {
                    if (is_string($storedKey) && $storedKey !== '') {
                        $diffStorageKeys[] = $storedKey;
                    }
                }
            }
        } catch (Throwable $readFailure) {
            $this->rethrowInsideClaimFencedWrite($readFailure);
            $this->logStoreFailure($readFailure, 'list', 'the stored diffs of ' . count($aiConversationIds) . ' conversations');
        }
        return $diffStorageKeys;
    }

    /**
     * Deletes stored diffs by key. Never throws; a failed delete is logged.
     *
     * @param string[] $diffStorageKeys
     * @return int the objects deleted
     */
    public function eraseStoredDiffsOfStorageKeys(array $diffStorageKeys): int
    {
        if ($diffStorageKeys === []) {
            return 0;
        }
        $deletedObjects = 0;
        try {
            $objectStorage = $this->findObjectStorage($this->getSettings());
            if ($objectStorage === null) {
                return 0;
            }
            foreach ($diffStorageKeys as $diffStorageKey) {
                try {
                    $objectStorage->deleteObject((string)$diffStorageKey);
                    $deletedObjects++;
                } catch (Throwable $deleteFailure) {
                    $this->logStoreFailure($deleteFailure, 'delete', (string)$diffStorageKey);
                }
            }
        } catch (Throwable $storeFailure) {
            $this->logStoreFailure($storeFailure, 'open', 'the diff store');
        }
        return $deletedObjects;
    }

    /**
     * The retention purge of the file changes: deletes the rows older than `$days` (null = the setting
     * `AI.fileChanges.retentionDays`, default {@see AIConversationFileChangeSettings::DEFAULT_RETENTION_DAYS}) in batches on
     * the `created` index, and erases the stored diff of each deleted row. A batch reads at most `$batchSize` expired
     * rows (PostgreSQL has no `DELETE … LIMIT`) and deletes exactly those; the diffs are erased once their rows are gone,
     * so a failed erase leaves an object without a row, never a row without its diff. A conversation whose rows were
     * purged reads as one without file changes (trace, workspace view, runs); nothing restores a file from these rows.
     * A host before the table answers an empty purge.
     *
     * @param int|null $days
     * @param int $batchSize
     * @param int $maxBatches
     * @return AIConversationFileChangesPurge
     * @throws DBALException
     */
    public function purgeOlderThanDays(?int $days = null, int $batchSize = 5000, int $maxBatches = 200): AIConversationFileChangesPurge
    {
        $retentionDays = max(1, $days ?? $this->getSettings()->retentionDays);
        $aiConversationFileChangesPurge = AIConversationFileChangesPurge::forRetentionDays($retentionDays);
        $batchSize = max(1, $batchSize);
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $tableName = $this->getTableName();
        $cutoff = (new DateTime())->modify("-{$retentionDays} days")->format('Y-m-d H:i:s');
        try {
            for ($batch = 0; $batch < $maxBatches; $batch++) {
                $expiredRows = $connection->fetchAllAssociative(
                    "SELECT `id`, `diffStorageKey` FROM `$tableName` WHERE `created` < :cutoff ORDER BY `created` LIMIT " . $batchSize,
                    ['cutoff' => $cutoff]
                );
                if ($expiredRows === []) {
                    break;
                }
                $expiredRowIds = [];
                $diffStorageKeys = [];
                foreach ($expiredRows as $expiredRow) {
                    $expiredRowIds[] = (int)$expiredRow['id'];
                    if (is_string($expiredRow['diffStorageKey'] ?? null) && $expiredRow['diffStorageKey'] !== '') {
                        $diffStorageKeys[] = $expiredRow['diffStorageKey'];
                    }
                }
                $deletedRowCount = (int)$connection->executeStatement(
                    "DELETE FROM `$tableName` WHERE `id` IN (:expiredRowIds) AND `created` < :cutoff",
                    ['expiredRowIds' => $expiredRowIds, 'cutoff' => $cutoff],
                    ['expiredRowIds' => ArrayParameterType::INTEGER]
                );
                $aiConversationFileChangesPurge->deletedRowCount += $deletedRowCount;
                $aiConversationFileChangesPurge->erasedDiffCount += $this->eraseStoredDiffsOfStorageKeys($diffStorageKeys);
                if (count($expiredRows) < $batchSize) {
                    break;
                }
            }
        } catch (TableNotFoundException) {
            // a host before the table: nothing to purge
        }
        return $aiConversationFileChangesPurge;
    }

    /**
     * Fills the drive ids of the rows a commit of a working copy turned into drive versions: every row of the
     * conversations that has no version yet, names the path and holds the committed content (`sha256After`) gets the
     * node, the new version and the version it replaced. One statement; a path is compared as stored. Never throws
     * (logged), except inside an open claim-fenced write.
     *
     * @param int[] $aiConversationIds the conversations whose calls worked in the committed working copy
     * @param string $path the path of the file as the rows hold it
     * @param string $sha256After the sha256 of the committed content
     * @param int|null $driveNodeId
     * @param int|null $driveFileVersionId the version the commit created
     * @param int|null $previousDriveFileVersionId the version it replaced; null for a new file
     * @param string|null $mountName the mount the rows name; null = the rows of the own drive
     * @return int the rows completed
     * @throws DBALException only inside an open claim-fenced write
     */
    public function completeDriveVersionsOfCommittedFile(
        array $aiConversationIds,
        string $path,
        string $sha256After,
        ?int $driveNodeId,
        ?int $driveFileVersionId,
        ?int $previousDriveFileVersionId,
        ?string $mountName = null
    ): int {
        $aiConversationIds = array_values(array_unique(array_filter(array_map('intval', $aiConversationIds))));
        if ($aiConversationIds === [] || $path === '' || $sha256After === '' || $driveFileVersionId === null) {
            return 0;
        }
        try {
            $tableName = $this->getTableName();
            $mountCondition = $mountName === null ? '`mountName` IS NULL' : '`mountName` = :mountName';
            $parameters = [
                'driveNodeId' => $driveNodeId,
                'driveFileVersionId' => $driveFileVersionId,
                'previousDriveFileVersionId' => $previousDriveFileVersionId,
                'updated' => (new DateTime())->format('Y-m-d H:i:s'),
                'aiConversationIds' => $aiConversationIds,
                'sha256After' => $sha256After,
                'path' => $path,
                'source' => AIConversationFileChange::SOURCE_SANDBOX,
            ];
            if ($mountName !== null) {
                $parameters['mountName'] = $mountName;
            }
            $connection = EntityManagerFactory::getInstance()->getConnection();
            $completedRows = (int)$connection->executeStatement(
                "UPDATE `$tableName` SET `driveNodeId` = :driveNodeId, `driveFileVersionId` = :driveFileVersionId,"
                . ' `previousDriveFileVersionId` = :previousDriveFileVersionId, `updated` = :updated'
                . ' WHERE `aiConversationId` IN (:aiConversationIds) AND `sha256After` = :sha256After AND `source` = :source'
                . " AND `driveFileVersionId` IS NULL AND `path` = :path AND $mountCondition",
                $parameters,
                ['aiConversationIds' => ArrayParameterType::INTEGER]
            );
            // the rows of a private conversation store the path encoded: they are matched by the decoded path
            $encodedPathRowIds = $this->findRowIdsWithEncodedPath($tableName, $mountCondition, $parameters, $path);
            if ($encodedPathRowIds !== []) {
                $completedRows += (int)$connection->executeStatement(
                    "UPDATE `$tableName` SET `driveNodeId` = :driveNodeId, `driveFileVersionId` = :driveFileVersionId,"
                    . ' `previousDriveFileVersionId` = :previousDriveFileVersionId, `updated` = :updated'
                    . ' WHERE `id` IN (:encodedPathRowIds) AND `driveFileVersionId` IS NULL',
                    [
                        'driveNodeId' => $driveNodeId,
                        'driveFileVersionId' => $driveFileVersionId,
                        'previousDriveFileVersionId' => $previousDriveFileVersionId,
                        'updated' => $parameters['updated'],
                        'encodedPathRowIds' => $encodedPathRowIds,
                    ],
                    ['encodedPathRowIds' => ArrayParameterType::INTEGER]
                );
            }
            return $completedRows;
        } catch (Throwable $updateFailure) {
            $this->rethrowInsideClaimFencedWrite($updateFailure);
            $this->logRecordingFailure($updateFailure, 'complete the drive versions', null);
            return 0;
        }
    }

    /**
     * The ids of the uncompleted sandbox rows of {@see completeDriveVersionsOfCommittedFile()} whose path is stored
     * encoded (a private conversation) and decodes to `$path`; a row of a locked conversation is left for later.
     *
     * @param string $mountCondition the mount condition of the completion statement (kept for overrides; the mount name
     *                               of such a row is encoded and compared decoded)
     * @param array<string, mixed> $parameters the values of the completion statement
     * @return int[]
     * @throws DBALException
     */
    protected function findRowIdsWithEncodedPath(string $tableName, string $mountCondition, array $parameters, string $path): array
    {
        $candidateParameters = [
            'aiConversationIds' => $parameters['aiConversationIds'],
            'sha256After' => $parameters['sha256After'],
            'source' => $parameters['source'],
            'encodedPathPattern' => AIConversationContentCodecService::STORED_FORM_PREFIX . '%',
        ];
        // the mount name of such a row is stored encoded too: it is compared decoded, like the path
        $candidateRows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            "SELECT `id`, `aiConversationId`, `path`, `mountName` FROM `$tableName`"
            . ' WHERE `aiConversationId` IN (:aiConversationIds) AND `sha256After` = :sha256After AND `source` = :source'
            . ' AND `driveFileVersionId` IS NULL AND `path` LIKE :encodedPathPattern',
            $candidateParameters,
            ['aiConversationIds' => ArrayParameterType::INTEGER]
        );
        $mountName = $parameters['mountName'] ?? null;
        $matchingRowIds = [];
        foreach ($candidateRows as $candidateRow) {
            try {
                $conversationId = (int)$candidateRow['aiConversationId'];
                $decodedPath = $this->contentCodecService()->decodeText($conversationId, (string)$candidateRow['path'], AIConversationContentFields::FILE_CHANGE_PATH);
                $decodedMountName = $candidateRow['mountName'] === null
                    ? null
                    : $this->contentCodecService()->decodeText($conversationId, (string)$candidateRow['mountName'], AIConversationContentFields::FILE_CHANGE_MOUNT_NAME);
            } catch (AIConversationContentLockedException) {
                continue;
            }
            if ($decodedPath === $path && $decodedMountName === $mountName) {
                $matchingRowIds[] = (int)$candidateRow['id'];
            }
        }
        return $matchingRowIds;
    }

    /**
     * The ids of the conversations that hold sandbox rows without a drive version for one committed content: what a
     * commit listener that does not know the conversations asks before {@see completeDriveVersionsOfCommittedFile()}.
     * Never throws (logged).
     *
     * @param string[] $sha256sAfter the sha256 of the committed contents
     * @param int|null $agentSpaceId the space the working copy belongs to; null = account level
     * @param int|null $accountId the account the working copy belongs to, when it is known
     * @return int[]
     */
    public function findConversationIdsWithUncommittedSandboxChanges(array $sha256sAfter, ?int $agentSpaceId, ?int $accountId = null): array
    {
        $sha256sAfter = array_values(array_unique(array_filter($sha256sAfter, static fn (mixed $sha256): bool => is_string($sha256) && $sha256 !== '')));
        if ($sha256sAfter === []) {
            return [];
        }
        try {
            $tableName = $this->getTableName();
            $parameters = ['sha256sAfter' => $sha256sAfter, 'source' => AIConversationFileChange::SOURCE_SANDBOX];
            $spaceCondition = '`agentSpaceId` IS NULL';
            if ($agentSpaceId !== null) {
                $spaceCondition = '`agentSpaceId` = :agentSpaceId';
                $parameters['agentSpaceId'] = $agentSpaceId;
            }
            $accountCondition = '';
            if ($accountId !== null) {
                $accountCondition = ' AND `accountId` = :accountId';
                $parameters['accountId'] = $accountId;
            }
            $conversationIds = EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
                "SELECT DISTINCT `aiConversationId` FROM `$tableName` WHERE `sha256After` IN (:sha256sAfter) AND `source` = :source"
                . " AND `driveFileVersionId` IS NULL AND $spaceCondition$accountCondition",
                $parameters,
                ['sha256sAfter' => ArrayParameterType::STRING]
            );
            return array_values(array_map('intval', $conversationIds));
        } catch (Throwable $readFailure) {
            $this->rethrowInsideClaimFencedWrite($readFailure);
            $this->logRecordingFailure($readFailure, 'find the uncommitted changes', null);
            return [];
        }
    }

    /**
     * A text with its credentials shortened, as every diff is stored ({@see RequestSnapshot::shortenSecretsInText()}).
     *
     * @param string $text
     * @return string
     */
    public function shortenSecretsInText(string $text): string
    {
        return RequestSnapshot::shortenSecretsInText($text);
    }

    /**
     * The start of a diff that fits the preview: whole lines up to `$previewMaxBytes`, never a cut inside a line or
     * inside a multi-byte character. A first line that is longer than the limit is cut at a character border.
     *
     * @param string $fullDiff
     * @param int $previewMaxBytes
     * @return string
     */
    public function buildDiffPreview(string $fullDiff, int $previewMaxBytes): string
    {
        if (strlen($fullDiff) <= $previewMaxBytes) {
            return $fullDiff;
        }
        $previewCandidate = substr($fullDiff, 0, $previewMaxBytes);
        $lastLineEnd = strrpos($previewCandidate, "\n");
        if ($lastLineEnd !== false) {
            return substr($previewCandidate, 0, $lastLineEnd + 1);
        }
        return mb_strcut($fullDiff, 0, $previewMaxBytes, 'UTF-8');
    }

    /**
     * The object key of a file change's whole diff: `<prefix><conversation id>/<file change id>.diff`.
     *
     * @param AIConversationFileChangeSettings $settings
     * @param int $aiConversationId
     * @param int $fileChangeId
     * @return string
     */
    public function buildDiffStorageKey(AIConversationFileChangeSettings $settings, int $aiConversationId, int $fileChangeId): string
    {
        return $settings->objectKeyPrefix . $aiConversationId . '/' . $fileChangeId . '.diff';
    }

    /**
     * Compares the texts of a draft and writes the outcome onto the row: the state, the counts, the binary flag and
     * the preview. A new file compares against nothing, a deleted one leaves nothing; any other change needs both
     * texts, else the row has no diff (`UNAVAILABLE` for a content change, `NONE` for a change without content).
     *
     * @return string|null the whole diff when it is longer than the preview
     */
    protected function applyDiffOfDraft(AIConversationFileChange $fileChange, AIConversationFileChangeDraft $fileChangeDraft, AIConversationFileChangeSettings $settings): ?string
    {
        $textBefore = $fileChangeDraft->textBefore;
        $textAfter = $fileChangeDraft->textAfter;
        if ($textBefore === null && $textAfter !== null && $fileChangeDraft->changeType === AIConversationFileChange::CHANGE_ADDED) {
            $textBefore = '';
        }
        if ($textAfter === null && $textBefore !== null && $fileChangeDraft->changeType === AIConversationFileChange::CHANGE_DELETED) {
            $textAfter = '';
        }
        if ($textBefore === null || $textAfter === null) {
            $changesContent = in_array($fileChangeDraft->changeType, [AIConversationFileChange::CHANGE_ADDED, AIConversationFileChange::CHANGE_MODIFIED], true);
            $fileChange->diffState = $fileChange->isBinary
                ? AIConversationFileChange::DIFF_STATE_BINARY
                : ($changesContent ? AIConversationFileChange::DIFF_STATE_UNAVAILABLE : AIConversationFileChange::DIFF_STATE_NONE);
            return null;
        }
        $isAdded = $fileChangeDraft->changeType === AIConversationFileChange::CHANGE_ADDED;
        $isDeleted = $fileChangeDraft->changeType === AIConversationFileChange::CHANGE_DELETED;
        $agentTextDiff = $this->findTextDiffService()->buildDiff(
            $textBefore,
            $textAfter,
            $isAdded ? '' : ($fileChangeDraft->previousPath ?? $fileChangeDraft->path),
            $isDeleted ? '' : $fileChangeDraft->path
        );
        if ($agentTextDiff->isBinary) {
            $fileChange->isBinary = true;
            $fileChange->diffState = AIConversationFileChange::DIFF_STATE_BINARY;
            return null;
        }
        if ($agentTextDiff->isTooLarge) {
            $fileChange->diffState = AIConversationFileChange::DIFF_STATE_TOO_LARGE;
            return null;
        }
        $fileChange->linesAdded = $agentTextDiff->linesAdded;
        $fileChange->linesRemoved = $agentTextDiff->linesRemoved;
        if (!$agentTextDiff->hasChanges()) {
            $fileChange->diffState = AIConversationFileChange::DIFF_STATE_NONE;
            return null;
        }
        $unifiedDiff = $this->shortenSecretsInText($agentTextDiff->unifiedDiff);
        if (strlen($unifiedDiff) <= $settings->previewMaxBytes) {
            $fileChange->diffState = AIConversationFileChange::DIFF_STATE_INLINE;
            $fileChange->diffPreview = $unifiedDiff;
            return null;
        }
        // longer than the preview: the row keeps the start; the key is set once the store took the whole diff
        $fileChange->diffState = AIConversationFileChange::DIFF_STATE_STORED;
        $fileChange->diffPreview = $this->buildDiffPreview($unifiedDiff, $settings->previewMaxBytes);
        return $unifiedDiff;
    }

    /**
     * Writes one row and, for a diff longer than the preview, the whole diff to the object store. A failed store
     * write leaves the row with its preview and no key.
     *
     * @return bool whether the row was written
     * @throws DBALException only inside an open claim-fenced write
     */
    protected function writeFileChange(
        AIConversationFileChange $fileChange,
        ?string $fullDiff,
        AIConversationFileChangeSettings $settings,
        AgentToolCallProvenance $callProvenance
    ): bool {
        try {
            $fileChange->id = $this->insertFileChange($fileChange);
        } catch (Throwable $insertFailure) {
            $this->rethrowInsideClaimFencedWrite($insertFailure);
            $this->logRecordingFailure($insertFailure, 'insert', $callProvenance);
            return false;
        }
        // a row of a private conversation keeps no diff ({@see insertFileChanges()}): nothing goes to the store
        if ($fullDiff === null || $fileChange->id === null || ($fileChange->diffState ?? null) !== AIConversationFileChange::DIFF_STATE_STORED) {
            return true;
        }
        try {
            $objectStorage = $this->findObjectStorage($settings);
            if ($objectStorage === null) {
                return true;
            }
            $diffStorageKey = $this->buildDiffStorageKey($settings, (int)$fileChange->aiConversationId, (int)$fileChange->id);
            $objectStorage->putObject($diffStorageKey, $fullDiff, self::STORED_DIFF_CONTENT_TYPE);
            $this->updateDiffStorageKey($fileChange, $diffStorageKey);
            $fileChange->diffStorageKey = $diffStorageKey;
        } catch (Throwable $storeFailure) {
            $this->rethrowInsideClaimFencedWrite($storeFailure);
            $this->logStoreFailure($storeFailure, 'write', 'the diff of file change ' . $fileChange->id);
        }
        return true;
    }

    /**
     * Inserts one row with a raw statement (no entity manager, no rights: the writer is the call itself) and answers
     * its id.
     *
     * @param AIConversationFileChange $fileChange
     * @return int|null the id of the new row
     * @throws DBALException
     */
    protected function insertFileChange(AIConversationFileChange $fileChange): ?int
    {
        $this->insertFileChanges([$fileChange]);
        $insertedId = EntityManagerFactory::getInstance()->getConnection()->lastInsertId();
        return is_numeric($insertedId) && (int)$insertedId > 0 ? (int)$insertedId : null;
    }

    /**
     * Inserts rows with one raw multi-row statement.
     *
     * @param AIConversationFileChange[] $fileChanges
     * @return void
     * @throws DBALException
     */
    protected function insertFileChanges(array $fileChanges): void
    {
        if ($fileChanges === []) {
            return;
        }
        $now = (new DateTime())->format('Y-m-d H:i:s');
        $downloadColumns = $this->findDownloadColumnsOfRows($fileChanges);
        $columnNames = [...static::INSERT_COLUMNS, ...$downloadColumns, 'created', 'updated'];
        $rowPlaceholders = [];
        $parameters = [];
        // per conversation once: whether its paths are stored encoded (a private conversation)
        $contentPrivacyByConversationId = [];
        foreach (array_values($fileChanges) as $rowIndex => $fileChange) {
            $placeholdersOfRow = [];
            $conversationId = (int)($fileChange->aiConversationId ?? 0);
            $contentPrivacyByConversationId[$conversationId] ??= $this->contentCodecService()->isConversationContentPrivate($conversationId);
            if ($contentPrivacyByConversationId[$conversationId]) {
                // a private conversation keeps no diff text: no preview in the row, nothing in the store
                if (in_array($fileChange->diffState ?? null, [AIConversationFileChange::DIFF_STATE_INLINE, AIConversationFileChange::DIFF_STATE_STORED], true)) {
                    $fileChange->diffState = AIConversationFileChange::DIFF_STATE_UNAVAILABLE;
                }
                $fileChange->diffPreview = null;
            }
            $columnValues = $this->buildColumnValues($fileChange, $now, $downloadColumns);
            if ($contentPrivacyByConversationId[$conversationId]) {
                $columnValues = $this->encodeContentColumnValuesOfPrivateConversation($conversationId, $columnValues);
            }
            foreach ($columnValues as $columnName => $columnValue) {
                $placeholdersOfRow[] = ":{$columnName}_{$rowIndex}";
                $parameters["{$columnName}_{$rowIndex}"] = $columnValue;
            }
            $rowPlaceholders[] = '(' . implode(', ', $placeholdersOfRow) . ')';
        }
        $tableName = $this->getTableName();
        $columnList = implode(', ', array_map(static fn (string $columnName): string => "`$columnName`", $columnNames));
        EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            "INSERT INTO `$tableName` ($columnList) VALUES " . implode(', ', $rowPlaceholders),
            $parameters
        );
    }

    /**
     * The column values of one row, in the order of {@see INSERT_COLUMNS}, the download columns of the statement and
     * `created` and `updated`.
     *
     * @param AIConversationFileChange $fileChange
     * @param string $now
     * @param string[] $downloadColumns {@see findDownloadColumnsOfRows()}
     * @return array<string, int|string|null>
     */
    protected function buildColumnValues(AIConversationFileChange $fileChange, string $now, array $downloadColumns = []): array
    {
        $columnValues = [];
        foreach ([...static::INSERT_COLUMNS, ...$downloadColumns] as $columnName) {
            $columnValue = $fileChange->$columnName ?? null;
            $columnValues[$columnName] = is_bool($columnValue) ? (int)$columnValue : $columnValue;
        }
        $columnValues['created'] = $now;
        $columnValues['updated'] = $now;
        return $columnValues;
    }

    /**
     * The column values of a row of a private conversation with its content columns encoded: `path`, `previousPath`
     * ({@see AIConversationContentFields::FILE_CHANGE_PATH}, {@see AIConversationContentFields::FILE_CHANGE_PREVIOUS_PATH}),
     * `sourceUrl`, `mountName` and `diffPreview`, which a private conversation never fills ({@see insertFileChanges()}).
     *
     * @param array<string, int|string|null> $columnValues
     * @return array<string, int|string|null>
     * @throws \DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException the conversation is locked
     */
    protected function encodeContentColumnValuesOfPrivateConversation(int $conversationId, array $columnValues): array
    {
        // a stand-in carrying the setting just read: the codec does not read the row again per column
        $privateConversation = AIConversation::newInstance();
        $privateConversation->id = $conversationId;
        $privateConversation->setContentPrivate(true);
        foreach ([
            'path' => AIConversationContentFields::FILE_CHANGE_PATH,
            'previousPath' => AIConversationContentFields::FILE_CHANGE_PREVIOUS_PATH,
            'diffPreview' => AIConversationContentFields::FILE_CHANGE_DIFF_PREVIEW,
            'sourceUrl' => AIConversationContentFields::FILE_CHANGE_SOURCE_URL,
            'mountName' => AIConversationContentFields::FILE_CHANGE_MOUNT_NAME,
        ] as $columnName => $contentField) {
            if (array_key_exists($columnName, $columnValues) && is_string($columnValues[$columnName])) {
                $columnValues[$columnName] = $this->contentCodecService()->encodeText($privateConversation, $columnValues[$columnName], $contentField);
            }
        }
        return $columnValues;
    }

    protected function contentCodecService(): AIConversationContentCodecService
    {
        /** @var AIConversationContentCodecService $aIConversationContentCodecService */
        $aIConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return $aIConversationContentCodecService;
    }

    /**
     * The download columns the rows of one statement carry a value in: all three when one row is a download, none
     * otherwise, and none while the table lacks them (a host before the additive DDL,
     * {@see AIConversationFileChangeSchemaService}).
     *
     * @param AIConversationFileChange[] $fileChanges
     * @return string[]
     */
    protected function findDownloadColumnsOfRows(array $fileChanges): array
    {
        if (!$this->carriesDownloadValue($fileChanges) || !$this->getFileChangeSchemaService()->areDownloadColumnsAvailable()) {
            return [];
        }
        return static::DOWNLOAD_COLUMNS;
    }

    /**
     * Whether one of the rows carries a value in a download column.
     *
     * @param AIConversationFileChange[] $fileChanges
     * @return bool
     */
    protected function carriesDownloadValue(array $fileChanges): bool
    {
        foreach ($fileChanges as $fileChange) {
            foreach (static::DOWNLOAD_COLUMNS as $downloadColumn) {
                if (($fileChange->$downloadColumn ?? null) !== null) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Sets the key of a row's stored diff.
     *
     * @param AIConversationFileChange $fileChange
     * @param string $diffStorageKey
     * @return void
     * @throws DBALException
     */
    protected function updateDiffStorageKey(AIConversationFileChange $fileChange, string $diffStorageKey): void
    {
        $tableName = $this->getTableName();
        EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            "UPDATE `$tableName` SET `diffStorageKey` = :diffStorageKey WHERE `id` = :id",
            ['diffStorageKey' => $diffStorageKey, 'id' => (int)$fileChange->id]
        );
    }

    /** The probe of the download columns ({@see DOWNLOAD_COLUMNS}). */
    protected function getFileChangeSchemaService(): AIConversationFileChangeSchemaService
    {
        /** @var AIConversationFileChangeSchemaService $aiConversationFileChangeSchemaService */
        $aiConversationFileChangeSchemaService = DDDService::instance()->getService(AIConversationFileChangeSchemaService::class);
        return $aiConversationFileChangeSchemaService;
    }

    /** The table of the file changes. */
    protected function getTableName(): string
    {
        return (string)DBAIConversationFileChangeModel::getTableName();
    }

    /** The conversation a call runs in; null for a call without one. */
    protected function resolveConversationIdOfCall(AgentToolCallProvenance $callProvenance): ?int
    {
        $aiConversationId = $callProvenance->conversationId ?? ($callProvenance->conversation->id ?? null);
        return $aiConversationId !== null && (int)$aiConversationId > 0 ? (int)$aiConversationId : null;
    }

    /**
     * The tool-call row of a call: the message the provenance holds, else the row of the conversation's loaded
     * messages that carries the call's id; null when neither is known.
     */
    protected function resolveToolCallMessageIdOfCall(AgentToolCallProvenance $callProvenance): ?int
    {
        $toolCallMessageId = $callProvenance->getToolCallOriginMessageId();
        if ($toolCallMessageId !== null || $callProvenance->toolCallId === null || $callProvenance->conversationMessages === null) {
            return $toolCallMessageId;
        }
        $conversationMessages = $callProvenance->conversationMessages->getElements();
        for ($messageIndex = count($conversationMessages) - 1; $messageIndex >= 0; $messageIndex--) {
            $conversationMessage = $conversationMessages[$messageIndex];
            if (!$conversationMessage instanceof AIConversationMessage || !isset($conversationMessage->toolCall, $conversationMessage->id)) {
                continue;
            }
            if (($conversationMessage->toolCall->toolCallId ?? null) === $callProvenance->toolCallId) {
                return (int)$conversationMessage->id;
            }
        }
        return null;
    }

    /** A node of the configuration (null when it is not set). */
    protected function readConfigNode(string $configKey): mixed
    {
        return Config::get($configKey);
    }

    /** The store of the whole diffs; null when none is named or it is not configured (the preview is then all there is). */
    protected function findObjectStorage(AIConversationFileChangeSettings $settings): ?BasicObjectStorage
    {
        if ($settings->objectStorageName === null) {
            return null;
        }
        return $this->resolveObjectStorage($settings->objectStorageName);
    }

    /**
     * The Core object store of a name at the basic level (put, get, delete, exists); null when it is not configured.
     */
    protected function resolveObjectStorage(string $objectStorageName): ?BasicObjectStorage
    {
        /** @var ObjectStorageService $objectStorageService */
        $objectStorageService = DDDService::instance()->getService(ObjectStorageService::class);
        return $objectStorageService->getBasicObjectStorage($objectStorageName);
    }

    protected function findTextDiffService(): AgentTextDiffService
    {
        /** @var AgentTextDiffService $agentTextDiffService */
        $agentTextDiffService = DDDService::instance()->getService(AgentTextDiffService::class);
        return $agentTextDiffService;
    }

    /**
     * Fail-open ends where a claim-fenced write is open: a database error there (a deadlock rolls the whole
     * transaction back on the server) must fail that write — swallowed, its later statements would run under
     * autocommit, outside the fence.
     *
     * @throws DBALException
     */
    protected function rethrowInsideClaimFencedWrite(Throwable $failure): void
    {
        if ($failure instanceof DBALException && AIConversationMessagesService::isClaimFencedWriteOpen()) {
            throw $failure;
        }
    }

    /** Writes a recording failure into the issues log (the application log when that fails too). */
    protected function logRecordingFailure(Throwable $recordingFailure, string $operation, ?AgentToolCallProvenance $callProvenance): void
    {
        if ($recordingFailure instanceof TableNotFoundException) {
            static::$isTableMissingInThisProcess = true;
        }
        if ($recordingFailure instanceof AIConversationContentLockedException) {
            return; // a locked private conversation is no failure: nothing is recorded
        }
        $context = [
            'conversationId' => $callProvenance?->conversationId,
            'toolName' => $callProvenance?->toolName,
            'toolCallId' => $callProvenance?->toolCallId,
        ];
        // a private conversation's failure is logged with its class and place only (a message may quote a path);
        // an unreadable setting counts as private
        try {
            $isOfPrivateConversation = $callProvenance?->conversationId !== null
                && $this->contentCodecService()->isConversationContentPrivate((int)$callProvenance->conversationId);
        } catch (Throwable) {
            $isOfPrivateConversation = true;
        }
        $privateContentScopeOpenBefore = null;
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $privateContentScopeOpenBefore = $isOfPrivateConversation ? $issuesLogService->enterPrivateContentScope() : null;
            $issuesLogService->logThrowable(
                new RuntimeException("The file changes of a tool call were not recorded ({$operation}): " . $recordingFailure->getMessage(), 0, $recordingFailure),
                LogLevel::WARNING,
                $context
            );
        } catch (Throwable $loggingFailure) {
            DDDService::instance()->getLogger()->warning('[AIConversationFileChanges] not recorded (' . $operation . ')', $context + [
                'reason' => $isOfPrivateConversation
                    ? $recordingFailure::class . ' at ' . basename($recordingFailure->getFile()) . ':' . $recordingFailure->getLine()
                    : $recordingFailure::class . ': ' . mb_substr($recordingFailure->getMessage(), 0, 200),
                'issuesLogFailure' => $isOfPrivateConversation ? $loggingFailure::class : mb_substr($loggingFailure->getMessage(), 0, 200),
            ]);
        } finally {
            if ($privateContentScopeOpenBefore !== null) {
                $issuesLogService->restorePrivateContentScope($privateContentScopeOpenBefore);
            }
        }
    }

    /** Writes a failure of the diff store into the issues log (the application log when that fails too). */
    protected function logStoreFailure(Throwable $storeFailure, string $operation, string $subject): void
    {
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable(
                new RuntimeException("The file diff store could not {$operation} {$subject}: " . $storeFailure->getMessage(), 0, $storeFailure),
                LogLevel::WARNING
            );
        } catch (Throwable $loggingFailure) {
            DDDService::instance()->getLogger()->warning('[AIConversationFileChanges] diff store could not ' . $operation . ' ' . $subject, [
                'reason' => $storeFailure::class . ': ' . mb_substr($storeFailure->getMessage(), 0, 200),
                'issuesLogFailure' => mb_substr($loggingFailure->getMessage(), 0, 200),
            ]);
        }
    }
}
