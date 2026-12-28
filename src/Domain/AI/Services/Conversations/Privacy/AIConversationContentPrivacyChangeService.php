<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Privacy;

use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentField;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentFields;
use DDD\Domain\AI\Entities\Conversations\Privacy\AIConversationContentPrivacyChangeResult;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Exceptions\Conversations\AIConversationContentLockedException;
use DDD\Domain\AI\Exceptions\Conversations\Privacy\AIConversationContentPrivacyChangeRefusedException;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionActionModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionApprovalRequestModel;
use DDD\Domain\AI\Repo\DB\Conversations\BackgroundJobs\ToolCalls\DBAgentBackgroundToolCallModel;
use DDD\Domain\AI\Repo\DB\Conversations\Compaction\DBAIConversationCompactionNodeModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChangeModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessages;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\Embeddings\DBAIConversationMessageEmbeddingModel;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Repo\DB\Conversations\TraceEvents\DBAIConversationTraceEventModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls\DBAgentWriteToolCallModel;
use DDD\Domain\AI\Repo\DB\Voice\Calls\DBAgentVoiceCallModel;
use DDD\Domain\AI\Services\ClientTools\AgentClientToolRequestsService;
use DDD\Domain\AI\Services\Conversations\AgentActivityLinesService;
use DDD\Domain\AI\Services\Conversations\AIConversationRunClaimsService;
use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoriesService;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoryStoreService;
use DDD\Domain\AI\Services\SystemPrompts\AgentBaseSystemPromptCacheService;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonValueKind;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\MathEntities\Vector;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use DDD\Infrastructure\Services\Service;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Throwable;

/**
 * Converts an EXISTING conversation from open to private content or back
 * ({@see changeContentPrivacyOfConversation()}): every stored text of the conversation and of its delegated children
 * is brought into the stored form of the new state, the keys and hashes built from text are recalculated, and going
 * private deletes what a private conversation does not keep. Runs only inside the caller's open transaction and never
 * commits: a rollback of the caller leaves everything as before.
 *
 * The direction is the parameter; the old state is never read from
 * {@see AIConversationContentCodecService::isConversationContentPrivate()} (an application overrides it and may have
 * switched its own binding before or after the call). While the change runs, the codec follows the target
 * ({@see AIConversationContentCodecService::enterContentPrivacyChangeOfConversation()}), so neither the entity
 * mapping nor any encode path of the package writes the wrong form. The key of the conversation is required in both
 * directions ({@see AIConversationContentLockedException} without it).
 *
 * Every step is a protected method an application's same-path subclass may override (its own tables, its own memory
 * store, its scorecard): {@see deleteRecordsNotKeptByPrivateConversations()}, {@see recalculateStepConfirmationKeys()},
 * {@see convertContentFieldsOfConversations()}, {@see recalculateBackgroundToolCallArgumentsHashes()},
 * {@see recalculateTurnEventKeys()}, {@see recalculateConnectionContentHashes()}, {@see convertMemoriesOfConversations()},
 * {@see convertApplicationRecordsOfConversations()}, {@see storeContentPrivacyOfConversations()}. No text of the
 * conversation goes into a log, a trace, an issues event or an exception message: the work runs inside the issues
 * log's private content scope.
 */
class AIConversationContentPrivacyChangeService extends Service
{
    /** @var int The rows one statement reads per table (bounded memory; the next batch starts after the last id) */
    public const int CONVERSION_BATCH_ROWS = 200;

    /** @var string[] Keys of a request snapshot a private conversation does not keep (full request, raw response, retries) */
    public const array REQUEST_SNAPSHOT_KEYS_NOT_KEPT_BY_PRIVATE_CONVERSATIONS = ['sentPayloadJson', 'rawResponseJson', 'modelCallRetriesJson'];

    /** @var string[] Keys of a tool call a private conversation does not keep (the record-change capture) */
    public const array TOOL_CALL_KEYS_NOT_KEPT_BY_PRIVATE_CONVERSATIONS = ['recordChanges'];

    /**
     * @var array<string, string> The stored content hash of a step before the running change => after it: a widget
     *      that names the step carries the hash the click sends back, so the documents of the conversation follow.
     *      State of the running change only; never serialised, never returned.
     */
    protected array $replacedStepContentHashesOfRunningChange = [];

    /** @var array<string, bool> Whether a table exists, by name, for the running change (a host may not have every table). Never returned. */
    protected array $tableExistenceOfRunningChange = [];

    /**
     * @var array<int, int|null> The space of each converted conversation (the row read under its lock), by id. State
     *      of the running change only; never returned.
     */
    protected array $agentSpaceIdsOfRunningChange = [];

    /**
     * Converts `$conversation` (a root conversation) and its delegated children, recursively, to private content
     * (`$makeContentPrivate` true) or to open content (false), inside the caller's open transaction:
     *
     * 1. Refused ({@see AIConversationContentPrivacyChangeRefusedException}, 409) outside an open transaction, for a
     *    delegated child, and while a turn of the root or a child runs, waits for its sub-agents, is queued or owed.
     *    The rows are locked `FOR UPDATE` first, so no run can claim them until the caller's transaction ends.
     * 2. The key of every converted conversation must be available ({@see AIConversationContentLockedException}).
     * 3. Going private deletes what a private conversation does not keep ({@see deleteRecordsNotKeptByPrivateConversations()}).
     * 4. Every column of {@see AIConversationContentFields} is converted value by value (idempotent: an encoded value
     *    is not encoded again, an open value not decoded), the keys built from text are recalculated, the memories of
     *    the conversations are converted unless `$areMemoriesConverted` is false (an application that keeps memories
     *    of private conversations in a store of its own), and the conversations' privacy setting is stored.
     *
     * Nothing is committed here. After the commit the caller compacts the tables of
     * {@see AIConversationContentPrivacyChangeResult::getTableNamesToCompact()} and erases the stored diffs
     * ({@see eraseStoredDiffsAfterCommit()}). After a rollback the caller reloads the conversation (its in-memory
     * setting was switched).
     *
     * @throws AIConversationContentPrivacyChangeRefusedException
     * @throws AIConversationContentLockedException the key of a converted conversation is not available
     * @throws NotFoundException the conversation has no row
     * @throws Throwable a failed statement (the caller rolls back)
     */
    public function changeContentPrivacyOfConversation(
        AIConversation $conversation,
        bool $makeContentPrivate,
        bool $areMemoriesConverted = true
    ): AIConversationContentPrivacyChangeResult {
        $connection = $this->getConnection();
        if (!$connection->isTransactionActive()) {
            throw AIConversationContentPrivacyChangeRefusedException::forNoOpenTransaction();
        }
        $rootConversationId = (int)($conversation->id ?? 0);
        $this->resetStateOfRunningChange();
        $conversationIds = $this->lockConversationTree($rootConversationId);
        $this->refuseWhileATurnIsInProgress($conversation);
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        foreach ($conversationIds as $conversationId) {
            $aiConversationContentCodecService->assertContentKeyOfConversationAvailable($conversationId);
        }
        $aiConversationContentPrivacyChangeResult = AIConversationContentPrivacyChangeResult::forDirection($makeContentPrivate);
        $aiConversationContentPrivacyChangeResult->convertedConversationIds = $conversationIds;

        $contentPrivacyTargetsBefore = [];
        foreach ($conversationIds as $conversationId) {
            $contentPrivacyTargetsBefore[$conversationId] = AIConversationContentCodecService::enterContentPrivacyChangeOfConversation($conversationId, $makeContentPrivate);
        }
        /** @var IssuesLogService $issuesLogService */
        $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
        $privateContentScopeOpenBefore = $issuesLogService->enterPrivateContentScope();
        try {
            $this->convertConversations($conversationIds, $makeContentPrivate, $areMemoriesConverted, $aiConversationContentPrivacyChangeResult);
        } catch (Throwable $conversionFailure) {
            // logged later (by the caller or the capture) it carries class and place only
            IssuesLogService::markPrivateContentThrowable($conversionFailure);
            throw $conversionFailure;
        } finally {
            $issuesLogService->restorePrivateContentScope($privateContentScopeOpenBefore);
            foreach ($contentPrivacyTargetsBefore as $conversationId => $contentPrivacyTargetBefore) {
                AIConversationContentCodecService::restoreContentPrivacyChangeOfConversation($conversationId, $contentPrivacyTargetBefore);
            }
            $this->resetStateOfRunningChange();
        }
        // the conversation in memory and every object of the tree in this process follow the new state
        $conversation->setContentPrivate($makeContentPrivate);
        foreach ($conversationIds as $conversationId) {
            AIConversationContentCodecService::noteContentPrivacyChangeOfConversation($conversationId, $makeContentPrivate);
            DoctrineEntityRegistry::getInstance()->forgetEntity(AIConversation::getRepoClassInstance()::class, $conversationId);
        }
        return $aiConversationContentPrivacyChangeResult;
    }

    /**
     * Erases the stored diffs of file changes a change to private left behind
     * ({@see AIConversationContentPrivacyChangeResult::$diffStorageKeysToErase}): call it AFTER the commit (an object
     * store takes no part in the transaction). Never throws; returns the objects deleted.
     */
    public function eraseStoredDiffsAfterCommit(AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): int
    {
        if ($aiConversationContentPrivacyChangeResult->diffStorageKeysToErase === []) {
            return 0;
        }
        /** @var AIConversationFileChangesService $aiConversationFileChangesService */
        $aiConversationFileChangesService = DDDService::instance()->getService(AIConversationFileChangesService::class);
        return $aiConversationFileChangesService->eraseStoredDiffsOfStorageKeys($aiConversationContentPrivacyChangeResult->diffStorageKeysToErase);
    }

    /**
     * The steps of one change, in order. The conversation rows are locked and the codec follows the target.
     *
     * @param int[] $conversationIds
     */
    protected function convertConversations(
        array $conversationIds,
        bool $makeContentPrivate,
        bool $areMemoriesConverted,
        AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult
    ): void {
        if ($makeContentPrivate) {
            $this->deleteRecordsNotKeptByPrivateConversations($conversationIds, $aiConversationContentPrivacyChangeResult);
        }
        $this->recalculateStepConfirmationKeys($conversationIds, $makeContentPrivate, $aiConversationContentPrivacyChangeResult);
        $this->convertContentFieldsOfConversations($conversationIds, $makeContentPrivate, $aiConversationContentPrivacyChangeResult);
        $this->recalculateBackgroundToolCallArgumentsHashes($conversationIds, $makeContentPrivate, $aiConversationContentPrivacyChangeResult);
        $this->recalculateTurnEventKeys($conversationIds, $makeContentPrivate, $aiConversationContentPrivacyChangeResult);
        $this->recalculateConnectionContentHashes($conversationIds, $makeContentPrivate, $aiConversationContentPrivacyChangeResult);
        if ($areMemoriesConverted) {
            $this->convertMemoriesOfConversations($conversationIds, $makeContentPrivate, $aiConversationContentPrivacyChangeResult);
        } else {
            $aiConversationContentPrivacyChangeResult->memoriesLeftToTheApplication = true;
        }
        $this->convertApplicationRecordsOfConversations($conversationIds, $makeContentPrivate, $aiConversationContentPrivacyChangeResult);
        $this->storeContentPrivacyOfConversations($conversationIds, $makeContentPrivate, $aiConversationContentPrivacyChangeResult);
    }

    /**
     * The extension point for an application's own tables of conversation content: convert them here with the same
     * codec methods ({@see AIConversationContentCodecService::encodeTextForContentPrivacyChange()},
     * {@see AIConversationContentCodecService::decodeText()}) and note the tables in the result. Default: nothing.
     *
     * @param int[] $conversationIds
     */
    protected function convertApplicationRecordsOfConversations(array $conversationIds, bool $makeContentPrivate, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Lock and refusal
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Locks the root's row and the rows of its delegated children, recursively (`FOR UPDATE`, one level after the
     * other), and returns their ids, the root first. A delegated child given as root is refused.
     *
     * @return int[]
     * @throws AIConversationContentPrivacyChangeRefusedException|NotFoundException
     */
    protected function lockConversationTree(int $rootConversationId): array
    {
        $connection = $this->getConnection();
        $conversationsTableName = DBAIConversationModel::getTableName();
        $rootRow = $connection->fetchAssociative(
            "SELECT `id`, `runState`, `agentTurnOwedAt`, `delegatedFromMessageId`, `agentSpaceId` FROM `{$conversationsTableName}` WHERE `id` = :id FOR UPDATE",
            ['id' => $rootConversationId]
        );
        if ($rootRow === false) {
            throw new NotFoundException('The conversation does not exist.');
        }
        if ($rootRow['delegatedFromMessageId'] !== null) {
            throw AIConversationContentPrivacyChangeRefusedException::forDelegatedChild($rootConversationId);
        }
        $this->refuseRowWithATurnInProgress($rootRow);
        $this->agentSpaceIdsOfRunningChange[$rootConversationId] = $rootRow['agentSpaceId'] !== null ? (int)$rootRow['agentSpaceId'] : null;
        $conversationIds = [$rootConversationId];
        $parentConversationIds = [$rootConversationId];
        while ($parentConversationIds !== []) {
            $childRows = $connection->fetchAllAssociative(
                "SELECT `child`.`id`, `child`.`runState`, `child`.`agentTurnOwedAt`, `child`.`agentSpaceId` FROM `{$conversationsTableName}` `child`"
                . ' WHERE `child`.`delegatedFromMessageId` IN (SELECT `parentMessage`.`id` FROM `' . DBAIConversationMessageModel::getTableName() . '` `parentMessage`'
                . ' WHERE `parentMessage`.`aiConversationId` IN (:parentConversationIds)) ORDER BY `child`.`id` FOR UPDATE',
                ['parentConversationIds' => $parentConversationIds],
                ['parentConversationIds' => ArrayParameterType::INTEGER]
            );
            $parentConversationIds = [];
            foreach ($childRows as $childRow) {
                $childConversationId = (int)$childRow['id'];
                if (in_array($childConversationId, $conversationIds, true)) {
                    continue;
                }
                $this->refuseRowWithATurnInProgress($childRow);
                $this->agentSpaceIdsOfRunningChange[$childConversationId] = $childRow['agentSpaceId'] !== null ? (int)$childRow['agentSpaceId'] : null;
                $conversationIds[] = $childConversationId;
                $parentConversationIds[] = $childConversationId;
            }
        }
        return $conversationIds;
    }

    /**
     * Refuses a locked row whose turn runs, waits for its sub-agents, is queued or owed. A row at rest — idle, or
     * ended (completed, failed, cancelled) — never refuses; an owed-turn mark counts only on a row that has not ended.
     *
     * @param array<string, mixed> $conversationRow the locked row (`id`, `runState`, `agentTurnOwedAt`)
     * @throws AIConversationContentPrivacyChangeRefusedException
     */
    protected function refuseRowWithATurnInProgress(array $conversationRow): void
    {
        $runState = $conversationRow['runState'] ?? null;
        if (in_array($runState, AIConversationRunState::NON_TERMINAL, true)) {
            throw AIConversationContentPrivacyChangeRefusedException::forTurnInProgress((int)$conversationRow['id']);
        }
        if (!in_array($runState, AIConversationRunState::TERMINAL, true) && ($conversationRow['agentTurnOwedAt'] ?? null) !== null) {
            throw AIConversationContentPrivacyChangeRefusedException::forTurnInProgress((int)$conversationRow['id']);
        }
    }

    /**
     * Refuses while the root rests between two steps of the same turn: unfinished work that wakes it, a resume waiting
     * for its turn ({@see AIConversationRunClaimsService::isTurnStillUnderwayWhileIdle()}). Only for a root at rest
     * that has not ended.
     *
     * @throws AIConversationContentPrivacyChangeRefusedException
     */
    protected function refuseWhileATurnIsInProgress(AIConversation $conversation): void
    {
        $runState = $this->getConnection()->fetchOne(
            'SELECT `runState` FROM `' . DBAIConversationModel::getTableName() . '` WHERE `id` = :id',
            ['id' => (int)$conversation->id]
        );
        if (in_array($runState, AIConversationRunState::TERMINAL, true)) {
            return;
        }
        /** @var AIConversationRunClaimsService $aiConversationRunClaimsService */
        $aiConversationRunClaimsService = DDDService::instance()->getService(AIConversationRunClaimsService::class);
        if ($aiConversationRunClaimsService->isTurnStillUnderwayWhileIdle($conversation)) {
            throw AIConversationContentPrivacyChangeRefusedException::forTurnInProgress((int)$conversation->id);
        }
    }

    // ---------------------------------------------------------------------------------------------------------------
    // What a private conversation does not keep
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Going private: deletes the trace events (also those of the conversations' voice calls), the message embeddings,
     * clears the embedding of every compaction node (the zero vector), the texts of the write calls and the diff
     * texts of the file changes (the stored diff objects are named in the result, erased after the commit), the
     * scorecards ({@see deleteScorecardsOfConversations()}), and forgets the cached activity lines, prompts and
     * client-tool requests. The full request snapshots, the retry records and the record-change capture are dropped
     * from the documents by the content conversion.
     *
     * @param int[] $conversationIds
     */
    protected function deleteRecordsNotKeptByPrivateConversations(array $conversationIds, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $this->deleteTraceEventsOfConversations($conversationIds, $aiConversationContentPrivacyChangeResult);
        $this->deleteMessageEmbeddingsOfConversations($conversationIds, $aiConversationContentPrivacyChangeResult);
        $this->clearCompactionNodeEmbeddingsOfConversations($conversationIds, $aiConversationContentPrivacyChangeResult);
        $this->clearWriteToolCallTextsOfConversations($conversationIds, $aiConversationContentPrivacyChangeResult);
        $this->clearFileChangeDiffsOfConversations($conversationIds, $aiConversationContentPrivacyChangeResult);
        $this->deleteScorecardsOfConversations($conversationIds, $aiConversationContentPrivacyChangeResult);
        $this->forgetCachedContentOfConversations($conversationIds);
    }

    /** @param int[] $conversationIds */
    protected function deleteTraceEventsOfConversations(array $conversationIds, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $traceEventsTableName = DBAIConversationTraceEventModel::getTableName();
        if (!$this->doesTableExist($traceEventsTableName)) {
            return;
        }
        $connection = $this->getConnection();
        $deletedRowCount = (int)$connection->executeStatement(
            "DELETE FROM `{$traceEventsTableName}` WHERE `aiConversationId` IN (:conversationIds)",
            ['conversationIds' => $conversationIds],
            ['conversationIds' => ArrayParameterType::INTEGER]
        );
        $voiceCallsTableName = DBAgentVoiceCallModel::getTableName();
        if ($this->doesTableExist($voiceCallsTableName)) {
            $deletedRowCount += (int)$connection->executeStatement(
                "DELETE FROM `{$traceEventsTableName}` WHERE `agentVoiceCallId` IN (SELECT `voiceCall`.`id` FROM `{$voiceCallsTableName}` `voiceCall` WHERE `voiceCall`.`aiConversationId` IN (:conversationIds))",
                ['conversationIds' => $conversationIds],
                ['conversationIds' => ArrayParameterType::INTEGER]
            );
        }
        $aiConversationContentPrivacyChangeResult->noteDeletedRows($traceEventsTableName, $deletedRowCount);
    }

    /** @param int[] $conversationIds */
    protected function deleteMessageEmbeddingsOfConversations(array $conversationIds, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $messageEmbeddingsTableName = DBAIConversationMessageEmbeddingModel::getTableName();
        if (!$this->doesTableExist($messageEmbeddingsTableName)) {
            return;
        }
        $deletedRowCount = (int)$this->getConnection()->executeStatement(
            "DELETE FROM `{$messageEmbeddingsTableName}` WHERE `aiConversationMessageId` IN (SELECT `message`.`id` FROM `"
            . DBAIConversationMessageModel::getTableName() . '` `message` WHERE `message`.`aiConversationId` IN (:conversationIds))',
            ['conversationIds' => $conversationIds],
            ['conversationIds' => ArrayParameterType::INTEGER]
        );
        $aiConversationContentPrivacyChangeResult->noteDeletedRows($messageEmbeddingsTableName, $deletedRowCount);
    }

    /** @param int[] $conversationIds */
    protected function clearCompactionNodeEmbeddingsOfConversations(array $conversationIds, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $clearedRowCount = (int)EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAIConversationCompactionNodeModel::class . ' compactionNode SET compactionNode.summaryEmbedding = VEC_FROM_TEXT(:zeroVector)'
            . ' WHERE compactionNode.aiConversationId IN (:conversationIds) AND compactionNode.summaryEmbedding != VEC_FROM_TEXT(:zeroVector)'
        )->setParameters([
            'zeroVector' => DBAIConversationMessages::buildZeroVectorText(Vector::DIMENSION_OPENAI_EMBEDDING_SMALL),
            'conversationIds' => $conversationIds,
        ])->execute();
        $aiConversationContentPrivacyChangeResult->noteClearedRows(DBAIConversationCompactionNodeModel::getTableName(), $clearedRowCount);
    }

    /** @param int[] $conversationIds */
    protected function clearWriteToolCallTextsOfConversations(array $conversationIds, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $writeToolCallsTableName = DBAgentWriteToolCallModel::getTableName();
        if (!$this->doesTableExist($writeToolCallsTableName)) {
            return;
        }
        $clearedRowCount = (int)$this->getConnection()->executeStatement(
            "UPDATE `{$writeToolCallsTableName}` SET `argumentsSummary` = NULL, `reason` = NULL"
            . ' WHERE `conversationId` IN (:conversationIds) AND (`argumentsSummary` IS NOT NULL OR `reason` IS NOT NULL)',
            ['conversationIds' => $conversationIds],
            ['conversationIds' => ArrayParameterType::INTEGER]
        );
        $aiConversationContentPrivacyChangeResult->noteClearedRows($writeToolCallsTableName, $clearedRowCount);
    }

    /** @param int[] $conversationIds */
    protected function clearFileChangeDiffsOfConversations(array $conversationIds, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $fileChangesTableName = DBAIConversationFileChangeModel::getTableName();
        if (!$this->doesTableExist($fileChangesTableName)) {
            return;
        }
        $connection = $this->getConnection();
        $diffStorageKeys = $connection->fetchFirstColumn(
            "SELECT `diffStorageKey` FROM `{$fileChangesTableName}` WHERE `aiConversationId` IN (:conversationIds) AND `diffStorageKey` IS NOT NULL",
            ['conversationIds' => $conversationIds],
            ['conversationIds' => ArrayParameterType::INTEGER]
        );
        foreach ($diffStorageKeys as $diffStorageKey) {
            if (is_string($diffStorageKey) && $diffStorageKey !== '') {
                $aiConversationContentPrivacyChangeResult->diffStorageKeysToErase[] = $diffStorageKey;
            }
        }
        $clearedRowCount = (int)$connection->executeStatement(
            "UPDATE `{$fileChangesTableName}` SET `diffPreview` = NULL, `diffStorageKey` = NULL,"
            . ' `diffState` = CASE WHEN `diffState` IN (:diffStatesWithText) THEN :unavailable ELSE `diffState` END'
            . ' WHERE `aiConversationId` IN (:conversationIds)'
            . ' AND (`diffPreview` IS NOT NULL OR `diffStorageKey` IS NOT NULL OR `diffState` IN (:diffStatesWithText))',
            [
                'conversationIds' => $conversationIds,
                'diffStatesWithText' => [AIConversationFileChange::DIFF_STATE_INLINE, AIConversationFileChange::DIFF_STATE_STORED],
                'unavailable' => AIConversationFileChange::DIFF_STATE_UNAVAILABLE,
            ],
            ['conversationIds' => ArrayParameterType::INTEGER, 'diffStatesWithText' => ArrayParameterType::STRING]
        );
        $aiConversationContentPrivacyChangeResult->noteClearedRows($fileChangesTableName, $clearedRowCount);
    }

    /**
     * Deletes the scorecards of the conversations: the package writes none (the default quality component writes
     * nothing), so the default does nothing; an application whose quality component stores scorecards deletes them
     * here (same-path subclass) and notes its table.
     *
     * @param int[] $conversationIds
     */
    protected function deleteScorecardsOfConversations(array $conversationIds, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
    }

    /**
     * Forgets what the shared cache holds of the conversations: the narrated activity lines and turn feeds of the
     * root, the cached base prompt of the root, the client-tool requests of every conversation. A cache is not part
     * of the transaction: a rollback leaves them forgotten, which costs a rebuild only. Never throws.
     *
     * @param int[] $conversationIds
     */
    protected function forgetCachedContentOfConversations(array $conversationIds): void
    {
        $rootConversationId = (int)$conversationIds[0];
        // a system read: the caller decided the change, its rights decide nothing here
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $rootConversation = AIConversation::getService()->find($rootConversationId, false);
        } catch (Throwable) {
            $rootConversation = null;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if ($rootConversation instanceof AIConversation) {
            try {
                /** @var AgentBaseSystemPromptCacheService $agentBaseSystemPromptCacheService */
                $agentBaseSystemPromptCacheService = DDDService::instance()->getService(AgentBaseSystemPromptCacheService::class);
                $agentBaseSystemPromptCacheService->forgetCachedPromptsOfConversation($rootConversation);
            } catch (Throwable) {
                // a cache that cannot be reached holds nothing to forget here
            }
            try {
                $messageRows = $this->getConnection()->fetchAllAssociative(
                    'SELECT `id`, `indexInConversation` FROM `' . DBAIConversationMessageModel::getTableName() . '` WHERE `aiConversationId` IN (:conversationIds)',
                    ['conversationIds' => $conversationIds],
                    ['conversationIds' => ArrayParameterType::INTEGER]
                );
                $messageIds = [];
                $messageIndexes = [];
                foreach ($messageRows as $messageRow) {
                    $messageIds[] = (int)$messageRow['id'];
                    $messageIndexes[] = (int)$messageRow['indexInConversation'];
                }
                /** @var AgentActivityLinesService $agentActivityLinesService */
                $agentActivityLinesService = DDDService::instance()->getService(AgentActivityLinesService::class);
                $agentActivityLinesService->forgetCachedActivityLinesOfRootConversation(
                    $rootConversationId,
                    $messageIds,
                    array_values(array_unique($messageIndexes)),
                    $rootConversation->resolveReplyLanguageCode()
                );
            } catch (Throwable) {
                // the lines expire with their lifetime
            }
        }
        /** @var AgentClientToolRequestsService $agentClientToolRequestsService */
        $agentClientToolRequestsService = DDDService::instance()->getService(AgentClientToolRequestsService::class);
        $accountId = $rootConversation instanceof AIConversation ? (int)($rootConversation->accountId ?? 0) : 0;
        foreach ($conversationIds as $conversationId) {
            try {
                $agentClientToolRequestsService->forgetRequestsOfConversation($conversationId, $accountId);
            } catch (Throwable) {
                // a request expires with its wait window
            }
        }
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Keys and hashes built from text
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * The keys of the step confirmations: `contentHash` (tool and arguments), `targetKey` and `linesHash`. The
     * content hash is recalculated from the stored tool and arguments; it also tells in which state a row was written
     * (the plain hash: open; the keyed hash: private). Going private keys the three of an open row (a content hash that
     * matches neither form is keyed as it is); going open sets the plain content hash of a private row and leaves
     * `targetKey` and `linesHash` keyed (their texts are not stored: a newer step of the same target then does not
     * replace the open one, and the click finds the lines changed and asks the tool again). A changed content hash is
     * also replaced in the documents of the conversation (the widget of the step carries it).
     *
     * @param int[] $conversationIds
     */
    protected function recalculateStepConfirmationKeys(array $conversationIds, bool $makeContentPrivate, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $stepConfirmationsTableName = DBAgentStepConfirmationModel::getTableName();
        if (!$this->doesTableExist($stepConfirmationsTableName)) {
            return;
        }
        $aiConversationContentCodecService = $this->getContentCodecService();
        $connection = $this->getConnection();
        $afterId = 0;
        do {
            $stepRows = $connection->fetchAllAssociative(
                "SELECT `id`, `aiConversationId`, `toolName`, `toolArgumentsJson`, `contentHash`, `targetKey`, `linesHash` FROM `{$stepConfirmationsTableName}`"
                . ' WHERE `aiConversationId` IN (:conversationIds) AND `id` > :afterId ORDER BY `id` LIMIT ' . static::CONVERSION_BATCH_ROWS,
                ['conversationIds' => $conversationIds, 'afterId' => $afterId],
                ['conversationIds' => ArrayParameterType::INTEGER]
            );
            foreach ($stepRows as $stepRow) {
                $afterId = (int)$stepRow['id'];
                $conversationId = (int)$stepRow['aiConversationId'];
                $storedContentHash = $stepRow['contentHash'];
                if ($storedContentHash === null) {
                    continue;
                }
                $toolArgumentsJson = $aiConversationContentCodecService->decodeText($conversationId, $stepRow['toolArgumentsJson'], AIConversationContentFields::STEP_CONFIRMATION_TOOL_ARGUMENTS);
                $toolArguments = json_decode((string)$toolArgumentsJson, true);
                $plainContentHash = AgentStepConfirmation::computeContentHash((string)$stepRow['toolName'], is_array($toolArguments) ? $toolArguments : [], null);
                $keyedContentHash = $aiConversationContentCodecService->calculateKeyedContentHashForContentPrivacyChange($conversationId, $plainContentHash);
                $isWrittenPrivate = $storedContentHash === $keyedContentHash;
                $newColumnValues = [];
                if ($makeContentPrivate && !$isWrittenPrivate) {
                    $newColumnValues['contentHash'] = $storedContentHash === $plainContentHash
                        ? $keyedContentHash
                        : $aiConversationContentCodecService->calculateKeyedContentHashForContentPrivacyChange($conversationId, (string)$storedContentHash);
                    foreach (['targetKey', 'linesHash'] as $keyColumnName) {
                        if ($stepRow[$keyColumnName] !== null) {
                            $newColumnValues[$keyColumnName] = $aiConversationContentCodecService->calculateKeyedContentHashForContentPrivacyChange($conversationId, (string)$stepRow[$keyColumnName]);
                        }
                    }
                } elseif (!$makeContentPrivate && $isWrittenPrivate) {
                    $newColumnValues['contentHash'] = $plainContentHash;
                }
                if ($newColumnValues === []) {
                    continue;
                }
                $this->updateColumnsOfRow($stepConfirmationsTableName, (int)$stepRow['id'], $newColumnValues);
                $this->replacedStepContentHashesOfRunningChange[(string)$storedContentHash] = $newColumnValues['contentHash'];
                $aiConversationContentPrivacyChangeResult->recalculatedKeyCount += count($newColumnValues);
                $aiConversationContentPrivacyChangeResult->noteWrittenTable($stepConfirmationsTableName);
            }
        } while (count($stepRows) === static::CONVERSION_BATCH_ROWS);
    }

    /**
     * The arguments hash of the background tool calls (the duplicate-call question): md5 of the arguments open, the
     * keyed hash of the root (32 characters) private, recalculated from the arguments of the call's message.
     *
     * @param int[] $conversationIds
     */
    protected function recalculateBackgroundToolCallArgumentsHashes(array $conversationIds, bool $makeContentPrivate, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $backgroundToolCallsTableName = DBAgentBackgroundToolCallModel::getTableName();
        if (!$this->doesTableExist($backgroundToolCallsTableName)) {
            return;
        }
        $aiConversationContentCodecService = $this->getContentCodecService();
        $connection = $this->getConnection();
        $afterId = 0;
        do {
            $toolCallRows = $connection->fetchAllAssociative(
                'SELECT `backgroundToolCall`.`id`, `backgroundToolCall`.`rootConversationId`, `backgroundToolCall`.`argumentsHash`,'
                . ' `callMessage`.`aiConversationId` AS `messageConversationId`, `callMessage`.`toolCall` AS `storedToolCall`'
                . " FROM `{$backgroundToolCallsTableName}` `backgroundToolCall`"
                . ' LEFT JOIN `' . DBAIConversationMessageModel::getTableName() . '` `callMessage` ON `callMessage`.`id` = `backgroundToolCall`.`toolCallMessageId`'
                . ' WHERE `backgroundToolCall`.`rootConversationId` IN (:conversationIds) AND `backgroundToolCall`.`id` > :afterId'
                . ' ORDER BY `backgroundToolCall`.`id` LIMIT ' . static::CONVERSION_BATCH_ROWS,
                ['conversationIds' => $conversationIds, 'afterId' => $afterId],
                ['conversationIds' => ArrayParameterType::INTEGER]
            );
            foreach ($toolCallRows as $toolCallRow) {
                $afterId = (int)$toolCallRow['id'];
                if ($toolCallRow['storedToolCall'] === null || $toolCallRow['messageConversationId'] === null) {
                    continue;
                }
                $toolCallDocument = json_decode((string)$aiConversationContentCodecService->decodeJsonDocument(
                    (int)$toolCallRow['messageConversationId'],
                    (string)$toolCallRow['storedToolCall'],
                    AIConversationContentFields::MESSAGE_TOOL_CALL
                ), true);
                if (!is_array($toolCallDocument)) {
                    continue;
                }
                $toolArguments = is_array($toolCallDocument['arguments'] ?? null) ? $toolCallDocument['arguments'] : [];
                // as ToolCall::argumentsAsJson() writes them
                $argumentsJson = $toolArguments === [] ? '{}' : (string)json_encode($toolArguments);
                $rootConversationId = (int)$toolCallRow['rootConversationId'];
                $argumentsHash = $makeContentPrivate
                    ? substr($aiConversationContentCodecService->calculateKeyedContentHashForContentPrivacyChange($rootConversationId, $argumentsJson), 0, 32)
                    : md5($argumentsJson);
                if ($argumentsHash === $toolCallRow['argumentsHash']) {
                    continue;
                }
                $this->updateColumnsOfRow($backgroundToolCallsTableName, (int)$toolCallRow['id'], ['argumentsHash' => $argumentsHash]);
                $aiConversationContentPrivacyChangeResult->recalculatedKeyCount++;
                $aiConversationContentPrivacyChangeResult->noteWrittenTable($backgroundToolCallsTableName);
            }
        } while (count($toolCallRows) === static::CONVERSION_BATCH_ROWS);
    }

    /**
     * The event key of the turn events (built from the subject open, from its keyed hash private). A key another
     * event of the conversation holds already (the same event recorded once before and once after an earlier switch)
     * is kept by that event: the converted duplicate is deleted.
     *
     * @param int[] $conversationIds
     */
    protected function recalculateTurnEventKeys(array $conversationIds, bool $makeContentPrivate, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $turnEventsTableName = DBAIConversationTurnEventModel::getTableName();
        $aiConversationContentCodecService = $this->getContentCodecService();
        $connection = $this->getConnection();
        $afterId = 0;
        do {
            $turnEventRows = $connection->fetchAllAssociative(
                "SELECT `id`, `aiConversationId`, `initiatorMessageIndex`, `evaluationMessageIndex`, `kind`, `site`, `subject`, `eventKey` FROM `{$turnEventsTableName}`"
                . ' WHERE `aiConversationId` IN (:conversationIds) AND `subject` IS NOT NULL AND `id` > :afterId ORDER BY `id` LIMIT ' . static::CONVERSION_BATCH_ROWS,
                ['conversationIds' => $conversationIds, 'afterId' => $afterId],
                ['conversationIds' => ArrayParameterType::INTEGER]
            );
            foreach ($turnEventRows as $turnEventRow) {
                $afterId = (int)$turnEventRow['id'];
                $conversationId = (int)$turnEventRow['aiConversationId'];
                $plainSubject = (string)$aiConversationContentCodecService->decodeText($conversationId, $turnEventRow['subject'], AIConversationContentFields::TURN_EVENT_SUBJECT);
                $eventKey = AIConversationTurnEvent::buildEventKey(
                    $conversationId,
                    $turnEventRow['initiatorMessageIndex'] !== null ? (int)$turnEventRow['initiatorMessageIndex'] : null,
                    $turnEventRow['evaluationMessageIndex'] !== null ? (int)$turnEventRow['evaluationMessageIndex'] : null,
                    (string)$turnEventRow['kind'],
                    $turnEventRow['site'],
                    $makeContentPrivate ? $aiConversationContentCodecService->calculateKeyedContentHashForContentPrivacyChange($conversationId, $plainSubject) : $plainSubject
                );
                if ($eventKey === $turnEventRow['eventKey']) {
                    continue;
                }
                $holderOfEventKey = $connection->fetchOne(
                    "SELECT `id` FROM `{$turnEventsTableName}` WHERE `eventKey` = :eventKey AND `id` <> :id",
                    ['eventKey' => $eventKey, 'id' => (int)$turnEventRow['id']]
                );
                if ($holderOfEventKey !== false) {
                    $aiConversationContentPrivacyChangeResult->noteDeletedRows($turnEventsTableName, (int)$connection->executeStatement(
                        "DELETE FROM `{$turnEventsTableName}` WHERE `id` = :id",
                        ['id' => (int)$turnEventRow['id']]
                    ));
                    continue;
                }
                $this->updateColumnsOfRow($turnEventsTableName, (int)$turnEventRow['id'], ['eventKey' => $eventKey]);
                $aiConversationContentPrivacyChangeResult->recalculatedKeyCount++;
                $aiConversationContentPrivacyChangeResult->noteWrittenTable($turnEventsTableName);
            }
        } while (count($turnEventRows) === static::CONVERSION_BATCH_ROWS);
    }

    /**
     * The content hash of the connection operations: an approval request's is recalculated from its capability,
     * operation and stored step arguments (plain sha256 open, the keyed hash private), and an action of an approval
     * request takes it over. An action without an approval request stores no arguments: going private clears its
     * hash (nothing compares it), going open leaves it.
     *
     * @param int[] $conversationIds
     */
    protected function recalculateConnectionContentHashes(array $conversationIds, bool $makeContentPrivate, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $approvalRequestsTableName = DBAgentConnectionApprovalRequestModel::getTableName();
        $actionsTableName = DBAgentConnectionActionModel::getTableName();
        $aiConversationContentCodecService = $this->getContentCodecService();
        $connection = $this->getConnection();
        $contentHashesByApprovalRequestId = [];
        if ($this->doesTableExist($approvalRequestsTableName)) {
            $afterId = 0;
            do {
                $approvalRequestRows = $connection->fetchAllAssociative(
                    "SELECT `id`, `aiConversationId`, `capability`, `operation`, `stepArgumentsJson`, `contentHash` FROM `{$approvalRequestsTableName}`"
                    . ' WHERE `aiConversationId` IN (:conversationIds) AND `id` > :afterId ORDER BY `id` LIMIT ' . static::CONVERSION_BATCH_ROWS,
                    ['conversationIds' => $conversationIds, 'afterId' => $afterId],
                    ['conversationIds' => ArrayParameterType::INTEGER]
                );
                foreach ($approvalRequestRows as $approvalRequestRow) {
                    $afterId = (int)$approvalRequestRow['id'];
                    $conversationId = (int)$approvalRequestRow['aiConversationId'];
                    $stepArgumentsJson = $aiConversationContentCodecService->decodeText($conversationId, $approvalRequestRow['stepArgumentsJson'], AIConversationContentFields::CONNECTION_APPROVAL_REQUEST_STEP_ARGUMENTS);
                    // as AgentConnectionOperation::getContentHash() reads them
                    $contentText = $approvalRequestRow['capability'] . '|' . $approvalRequestRow['operation'] . '|' . AgentConnectionStepArguments::fromStoredJson($stepArgumentsJson)->toStoredJson();
                    $contentHash = $makeContentPrivate
                        ? $aiConversationContentCodecService->calculateKeyedContentHashForContentPrivacyChange($conversationId, $contentText)
                        : hash('sha256', $contentText);
                    $contentHashesByApprovalRequestId[(int)$approvalRequestRow['id']] = $contentHash;
                    if ($contentHash === $approvalRequestRow['contentHash']) {
                        continue;
                    }
                    $this->updateColumnsOfRow($approvalRequestsTableName, (int)$approvalRequestRow['id'], ['contentHash' => $contentHash]);
                    $aiConversationContentPrivacyChangeResult->recalculatedKeyCount++;
                    $aiConversationContentPrivacyChangeResult->noteWrittenTable($approvalRequestsTableName);
                }
            } while (count($approvalRequestRows) === static::CONVERSION_BATCH_ROWS);
        }
        if (!$this->doesTableExist($actionsTableName)) {
            return;
        }
        $afterId = 0;
        do {
            $actionRows = $connection->fetchAllAssociative(
                "SELECT `id`, `agentConnectionApprovalRequestId`, `contentHash` FROM `{$actionsTableName}`"
                . ' WHERE `aiConversationId` IN (:conversationIds) AND `id` > :afterId ORDER BY `id` LIMIT ' . static::CONVERSION_BATCH_ROWS,
                ['conversationIds' => $conversationIds, 'afterId' => $afterId],
                ['conversationIds' => ArrayParameterType::INTEGER]
            );
            foreach ($actionRows as $actionRow) {
                $afterId = (int)$actionRow['id'];
                $approvalRequestId = $actionRow['agentConnectionApprovalRequestId'] !== null ? (int)$actionRow['agentConnectionApprovalRequestId'] : null;
                if ($approvalRequestId !== null && isset($contentHashesByApprovalRequestId[$approvalRequestId])) {
                    $contentHash = $contentHashesByApprovalRequestId[$approvalRequestId];
                } elseif ($makeContentPrivate) {
                    $contentHash = null;
                } else {
                    continue;
                }
                if ($contentHash === $actionRow['contentHash']) {
                    continue;
                }
                $this->updateColumnsOfRow($actionsTableName, (int)$actionRow['id'], ['contentHash' => $contentHash]);
                $aiConversationContentPrivacyChangeResult->recalculatedKeyCount++;
                $aiConversationContentPrivacyChangeResult->noteWrittenTable($actionsTableName);
            }
        } while (count($actionRows) === static::CONVERSION_BATCH_ROWS);
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Content columns
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Every column of {@see AIConversationContentFields::getContentFieldDefinitions()} that names its conversation
     * (the memories are {@see convertMemoriesOfConversations()}), value by value, in batches by id.
     *
     * @param int[] $conversationIds
     */
    protected function convertContentFieldsOfConversations(array $conversationIds, bool $makeContentPrivate, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        foreach (AIConversationContentFields::getContentFieldDefinitions()->getElements() as $aiConversationContentField) {
            if ($aiConversationContentField->conversationIdColumnName === null || !$this->doesTableExist($aiConversationContentField->getTableName())) {
                continue;
            }
            $this->convertContentFieldOfConversations($aiConversationContentField, $conversationIds, $makeContentPrivate, $aiConversationContentPrivacyChangeResult);
        }
    }

    /**
     * One content column of the conversations, in batches by id: a row whose stored value changes is written with a
     * targeted `UPDATE` of that column (past the entity mapping).
     *
     * @param int[] $conversationIds
     */
    protected function convertContentFieldOfConversations(
        AIConversationContentField $aiConversationContentField,
        array $conversationIds,
        bool $makeContentPrivate,
        AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult
    ): void {
        $tableName = $aiConversationContentField->getTableName();
        $idColumnName = $aiConversationContentField->idColumnName;
        $columnName = $aiConversationContentField->columnName;
        $conversationIdColumnName = (string)$aiConversationContentField->conversationIdColumnName;
        $connection = $this->getConnection();
        $afterId = 0;
        do {
            $contentRows = $connection->fetchAllAssociative(
                "SELECT `{$idColumnName}` AS `rowId`, `{$conversationIdColumnName}` AS `conversationId`, `{$columnName}` AS `storedValue` FROM `{$tableName}`"
                . " WHERE `{$conversationIdColumnName}` IN (:conversationIds) AND `{$idColumnName}` > :afterId AND `{$columnName}` IS NOT NULL"
                . " ORDER BY `{$idColumnName}` LIMIT " . static::CONVERSION_BATCH_ROWS,
                ['conversationIds' => $conversationIds, 'afterId' => $afterId],
                ['conversationIds' => ArrayParameterType::INTEGER]
            );
            foreach ($contentRows as $contentRow) {
                $afterId = (int)$contentRow['rowId'];
                $storedValue = (string)$contentRow['storedValue'];
                $convertedValue = $this->convertStoredValue($aiConversationContentField, (int)$contentRow['conversationId'], $storedValue, $makeContentPrivate);
                if ($convertedValue === $storedValue) {
                    continue;
                }
                $connection->executeStatement(
                    "UPDATE `{$tableName}` SET `{$columnName}` = :convertedValue WHERE `{$idColumnName}` = :rowId",
                    ['convertedValue' => $convertedValue, 'rowId' => (int)$contentRow['rowId']]
                );
                $aiConversationContentPrivacyChangeResult->convertedValueCount++;
                $aiConversationContentPrivacyChangeResult->noteWrittenTable($tableName);
            }
        } while (count($contentRows) === static::CONVERSION_BATCH_ROWS);
    }

    /**
     * The stored form of one value in the new state; the stored value itself when nothing changes. A text column is
     * one text, a JSON column is converted value by value ({@see convertJsonDocument()}). A replaced step content
     * hash is replaced inside the text as well.
     */
    protected function convertStoredValue(AIConversationContentField $aiConversationContentField, int $conversationId, string $storedValue, bool $makeContentPrivate): string
    {
        if ($aiConversationContentField->isJsonDocument) {
            return $this->convertJsonDocument($aiConversationContentField, $conversationId, $storedValue, $makeContentPrivate);
        }
        $aiConversationContentCodecService = $this->getContentCodecService();
        if ($makeContentPrivate) {
            if (AIConversationContentCodecService::isEncodedText($storedValue)) {
                return $aiConversationContentCodecService->encodeTextForContentPrivacyChange($conversationId, $storedValue, $aiConversationContentField->name);
            }
            return $aiConversationContentCodecService->encodeTextForContentPrivacyChange($conversationId, $this->replaceStepContentHashesInText($storedValue), $aiConversationContentField->name);
        }
        if (!AIConversationContentCodecService::isEncodedText($storedValue)) {
            return $storedValue;
        }
        return $this->replaceStepContentHashesInText((string)$aiConversationContentCodecService->decodeText($conversationId, $storedValue, $aiConversationContentField->name));
    }

    /**
     * A stored JSON document in the new state: going private, the plain strings are encoded by the column's rule
     * (encoded values stay) and the keys a private conversation does not keep are dropped
     * ({@see findDocumentKeysNotKeptByPrivateConversations()}); going open, every encoded value is decoded. The
     * stored text is returned when the document does not change.
     */
    protected function convertJsonDocument(AIConversationContentField $aiConversationContentField, int $conversationId, string $storedJson, bool $makeContentPrivate): string
    {
        $aiConversationContentCodecService = $this->getContentCodecService();
        $document = json_decode($storedJson, false);
        if ($document === null && trim($storedJson) !== 'null') {
            // a text that is no JSON: stored as one encoded text when private
            if (!$makeContentPrivate || AIConversationContentCodecService::isEncodedJson($storedJson)) {
                return $storedJson;
            }
            return (string)json_encode(
                $aiConversationContentCodecService->encodeTextForContentPrivacyChange($conversationId, $storedJson, $aiConversationContentField->name),
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
        }
        if (is_string($document) && AIConversationContentCodecService::isEncodedText($document)) {
            // a document stored as ONE encoded text: open again it is the JSON text it holds
            return $makeContentPrivate
                ? $storedJson
                : (string)$aiConversationContentCodecService->decodeText($conversationId, $document, $aiConversationContentField->name);
        }
        $jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;
        $documentJsonBefore = json_encode($document, $jsonFlags);
        if ($makeContentPrivate) {
            $convertedDocument = $this->replaceStepContentHashesInDocument($this->withoutDocumentKeys(
                $document,
                $this->findDocumentKeysNotKeptByPrivateConversations($aiConversationContentField->name)
            ));
            $convertedDocument = $aiConversationContentCodecService->encodeJsonContentForContentPrivacyChange($conversationId, $convertedDocument, $aiConversationContentField->name);
        } else {
            $convertedDocument = $this->replaceStepContentHashesInDocument(
                $aiConversationContentCodecService->decodeJsonContent($conversationId, $document, $aiConversationContentField->name)
            );
        }
        $convertedJson = json_encode($convertedDocument, $jsonFlags);
        return $convertedJson === $documentJsonBefore ? $storedJson : (string)$convertedJson;
    }

    /**
     * The top-level keys of a document of `$contentFieldName` a private conversation does not keep: the full request,
     * the raw response and the retry record of a request snapshot, the record-change capture of a tool call.
     *
     * @return string[]
     */
    protected function findDocumentKeysNotKeptByPrivateConversations(string $contentFieldName): array
    {
        return match ($contentFieldName) {
            AIConversationContentFields::MESSAGE_REQUEST_SNAPSHOT => static::REQUEST_SNAPSHOT_KEYS_NOT_KEPT_BY_PRIVATE_CONVERSATIONS,
            AIConversationContentFields::MESSAGE_TOOL_CALL, AIConversationContentFields::BACKGROUND_TOOL_CALL_OUTCOME_TOOL_CALL => static::TOOL_CALL_KEYS_NOT_KEPT_BY_PRIVATE_CONVERSATIONS,
            default => [],
        };
    }

    /**
     * The document without the given top-level keys.
     *
     * @param string[] $removedKeys
     */
    protected function withoutDocumentKeys(mixed $document, array $removedKeys): mixed
    {
        foreach ($removedKeys as $removedKey) {
            if ($document instanceof \stdClass && property_exists($document, $removedKey)) {
                unset($document->$removedKey);
            } elseif (is_array($document) && array_key_exists($removedKey, $document)) {
                unset($document[$removedKey]);
            }
        }
        return $document;
    }

    /** Every plain string of a (decoded) document with the replaced step content hashes replaced; encoded strings stay */
    protected function replaceStepContentHashesInDocument(mixed $document): mixed
    {
        if ($this->replacedStepContentHashesOfRunningChange === []) {
            return $document;
        }
        if (is_string($document)) {
            return AIConversationContentCodecService::isEncodedText($document) ? $document : $this->replaceStepContentHashesInText($document);
        }
        if ($document instanceof \stdClass) {
            foreach (get_object_vars($document) as $propertyName => $propertyValue) {
                $document->$propertyName = $this->replaceStepContentHashesInDocument($propertyValue);
            }
        } elseif (is_array($document)) {
            foreach ($document as $documentKey => $documentValue) {
                $document[$documentKey] = $this->replaceStepContentHashesInDocument($documentValue);
            }
        }
        return $document;
    }

    protected function replaceStepContentHashesInText(string $text): string
    {
        if ($this->replacedStepContentHashesOfRunningChange === []) {
            return $text;
        }
        return strtr($text, $this->replacedStepContentHashesOfRunningChange);
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Memories
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * The memories whose source message belongs to a converted conversation: `content` and `subject` in the new
     * stored form, `contentHash` (and with it the dedup key `scopeKey|contentHash`) recalculated — the keyed hash of
     * the space private ({@see AgentMemoryStoreService::calculatePrivateMemoryContentHash()}), the application's hash
     * open ({@see AgentMemoriesService::calculateMemoryContentHash()}). Going private, a memory belongs to the space of
     * its conversation (an account-wide memory is moved into that space), its embedding becomes the zero vector, and a
     * memory of a conversation without a space is deleted (a private conversation keeps none). Going open, the
     * embedding stays the zero vector until the embedding repair embeds the text again.
     *
     * Dedup: a current memory whose new key another current memory of its scope holds already is retired (valid to
     * and invalidated now, superseded by the holder): the memory that held the key first stays, as when a memory is
     * replaced. A host that keeps memories of private conversations in its own store overrides this method (or the
     * caller passes `$areMemoriesConverted` false).
     *
     * @param int[] $conversationIds
     */
    protected function convertMemoriesOfConversations(array $conversationIds, bool $makeContentPrivate, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $memoriesTableName = AIConversationContentFields::getContentFieldDefinitions()->findByName(AIConversationContentFields::MEMORY_CONTENT)?->getTableName();
        if ($memoriesTableName === null || !$this->doesTableExist($memoriesTableName)) {
            return;
        }
        $aiConversationContentCodecService = $this->getContentCodecService();
        $connection = $this->getConnection();
        $convertedMemoryIds = [];
        $afterId = 0;
        do {
            $memoryRows = $connection->fetchAllAssociative(
                'SELECT `memory`.`id`, `memory`.`content`, `memory`.`subject`, `memory`.`contentHash`, `memory`.`scopeKey`, `memory`.`agentSpaceId`,'
                . ' `memory`.`validTo`, `memory`.`invalidatedAt`, `sourceMessage`.`aiConversationId` AS `conversationId`'
                . " FROM `{$memoriesTableName}` `memory`"
                . ' INNER JOIN `' . DBAIConversationMessageModel::getTableName() . '` `sourceMessage` ON `sourceMessage`.`id` = `memory`.`sourceMessageId`'
                . ' WHERE `sourceMessage`.`aiConversationId` IN (:conversationIds) AND `memory`.`id` > :afterId ORDER BY `memory`.`id` LIMIT ' . static::CONVERSION_BATCH_ROWS,
                ['conversationIds' => $conversationIds, 'afterId' => $afterId],
                ['conversationIds' => ArrayParameterType::INTEGER]
            );
            foreach ($memoryRows as $memoryRow) {
                $afterId = (int)$memoryRow['id'];
                $conversationId = (int)$memoryRow['conversationId'];
                $plainContent = (string)$aiConversationContentCodecService->decodeText($conversationId, $memoryRow['content'], AIConversationContentFields::MEMORY_CONTENT);
                $newColumnValues = [];
                if ($makeContentPrivate) {
                    $agentSpaceId = $memoryRow['agentSpaceId'] !== null ? (int)$memoryRow['agentSpaceId'] : ($this->agentSpaceIdsOfRunningChange[$conversationId] ?? null);
                    if ($agentSpaceId === null) {
                        // a private conversation without a space keeps no memory
                        $aiConversationContentPrivacyChangeResult->noteDeletedRows($memoriesTableName, (int)$connection->executeStatement(
                            "DELETE FROM `{$memoriesTableName}` WHERE `id` = :id",
                            ['id' => (int)$memoryRow['id']]
                        ));
                        continue;
                    }
                    $newColumnValues['agentSpaceId'] = $agentSpaceId;
                    $newColumnValues['scopeKey'] = AgentMemory::SCOPE_KEY_PREFIX_AGENT_SPACE . $agentSpaceId;
                    $newColumnValues['content'] = $aiConversationContentCodecService->encodeTextForContentPrivacyChange($conversationId, (string)$memoryRow['content'], AIConversationContentFields::MEMORY_CONTENT);
                    if ($memoryRow['subject'] !== null) {
                        $newColumnValues['subject'] = $aiConversationContentCodecService->encodeTextForContentPrivacyChange($conversationId, (string)$memoryRow['subject'], AIConversationContentFields::MEMORY_SUBJECT);
                    }
                    $newColumnValues['contentHash'] = $this->getAgentMemoryStoreService()->calculatePrivateMemoryContentHash($agentSpaceId, $plainContent);
                    $convertedMemoryIds[] = (int)$memoryRow['id'];
                } else {
                    $newColumnValues['content'] = $plainContent;
                    if ($memoryRow['subject'] !== null) {
                        $newColumnValues['subject'] = (string)$aiConversationContentCodecService->decodeText($conversationId, $memoryRow['subject'], AIConversationContentFields::MEMORY_SUBJECT);
                    }
                    $newColumnValues['contentHash'] = $this->getAgentMemoriesService()->calculateMemoryContentHash($plainContent);
                }
                $newColumnValues = $this->withoutUnchangedColumnValues($newColumnValues, $memoryRow);
                if ($newColumnValues === []) {
                    continue;
                }
                $isCurrentMemory = $memoryRow['validTo'] === null && $memoryRow['invalidatedAt'] === null;
                if ($isCurrentMemory) {
                    $holderOfDedupKey = $connection->fetchOne(
                        "SELECT `id` FROM `{$memoriesTableName}` WHERE `scopeKey` = :scopeKey AND `contentHash` = :contentHash"
                        . ' AND `validTo` IS NULL AND `invalidatedAt` IS NULL AND `id` <> :id ORDER BY `id` LIMIT 1',
                        [
                            'scopeKey' => $newColumnValues['scopeKey'] ?? $memoryRow['scopeKey'],
                            'contentHash' => $newColumnValues['contentHash'] ?? $memoryRow['contentHash'],
                            'id' => (int)$memoryRow['id'],
                        ]
                    );
                    if ($holderOfDedupKey !== false) {
                        $retiredAt = (new DateTime())->format('Y-m-d H:i:s');
                        $newColumnValues['validTo'] = $retiredAt;
                        $newColumnValues['invalidatedAt'] = $retiredAt;
                        $newColumnValues['supersededByMemoryId'] = (int)$holderOfDedupKey;
                        $aiConversationContentPrivacyChangeResult->retiredMemoryCount++;
                    }
                }
                $this->updateColumnsOfRow($memoriesTableName, (int)$memoryRow['id'], $newColumnValues);
                $aiConversationContentPrivacyChangeResult->convertedMemoryCount++;
                $aiConversationContentPrivacyChangeResult->noteWrittenTable($memoriesTableName);
            }
        } while (count($memoryRows) === static::CONVERSION_BATCH_ROWS);
        if ($makeContentPrivate && $convertedMemoryIds !== []) {
            $this->clearEmbeddingsOfMemories($convertedMemoryIds, $aiConversationContentPrivacyChangeResult);
        }
    }

    /**
     * The column values that differ from the stored row.
     *
     * @param array<string, mixed> $newColumnValues
     * @param array<string, mixed> $storedRow
     * @return array<string, mixed>
     */
    protected function withoutUnchangedColumnValues(array $newColumnValues, array $storedRow): array
    {
        foreach ($newColumnValues as $columnName => $newColumnValue) {
            if (array_key_exists($columnName, $storedRow) && (string)$storedRow[$columnName] === (string)$newColumnValue && ($storedRow[$columnName] === null) === ($newColumnValue === null)) {
                unset($newColumnValues[$columnName]);
            }
        }
        return $newColumnValues;
    }

    /**
     * The zero vector for the embeddings of memories made private (no text reaches an embedding provider, no vector
     * of the text stays).
     *
     * @param int[] $memoryIds
     */
    protected function clearEmbeddingsOfMemories(array $memoryIds, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $memoryModelClassName = (string)AIConversationContentFields::getContentFieldDefinitions()->findByName(AIConversationContentFields::MEMORY_CONTENT)?->modelClassName;
        foreach (array_chunk($memoryIds, static::CONVERSION_BATCH_ROWS) as $memoryIdChunk) {
            $clearedRowCount = (int)EntityManagerFactory::getInstance()->createQuery(
                'UPDATE ' . $memoryModelClassName . ' memory SET memory.embedding = VEC_FROM_TEXT(:zeroVector)'
                . ' WHERE memory.id IN (:memoryIds) AND memory.embedding != VEC_FROM_TEXT(:zeroVector)'
            )->setParameters([
                'zeroVector' => DBAIConversationMessages::buildZeroVectorText(Vector::DIMENSION_OPENAI_EMBEDDING_SMALL),
                'memoryIds' => $memoryIdChunk,
            ])->execute();
            $aiConversationContentPrivacyChangeResult->noteClearedRows(($memoryModelClassName)::getTableName(), $clearedRowCount);
        }
    }

    // ---------------------------------------------------------------------------------------------------------------
    // The setting
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Stores the new state in the conversations' privacy setting (`contextRetentionSettings.isContentPrivate`: true,
     * or removed for open).
     *
     * @param int[] $conversationIds
     */
    protected function storeContentPrivacyOfConversations(array $conversationIds, bool $makeContentPrivate, AIConversationContentPrivacyChangeResult $aiConversationContentPrivacyChangeResult): void
    {
        $sqlDialect = EntityManagerFactory::getDialect();
        $jsonDocumentUpdate = $sqlDialect->jsonUpdate('`contextRetentionSettings`');
        $isContentPrivatePath = JsonPath::fromKeys('isContentPrivate');
        $settingWriteSql = $makeContentPrivate
            ? $jsonDocumentUpdate->set($isContentPrivatePath, $sqlDialect->boolLiteral(true), JsonValueKind::BOOLEAN)->toSql()
            : $jsonDocumentUpdate->remove($isContentPrivatePath)->toSql();
        $conversationsTableName = DBAIConversationModel::getTableName();
        $this->getConnection()->executeStatement(
            "UPDATE `{$conversationsTableName}` SET `contextRetentionSettings` = {$settingWriteSql} WHERE `id` IN (:conversationIds)",
            ['conversationIds' => $conversationIds],
            ['conversationIds' => ArrayParameterType::INTEGER]
        );
        $aiConversationContentPrivacyChangeResult->noteWrittenTable($conversationsTableName);
    }

    // ---------------------------------------------------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------------------------------------------------

    /**
     * One targeted `UPDATE` of the named columns of a row (past the entity mapping).
     *
     * @param array<string, mixed> $columnValues column name => value
     */
    protected function updateColumnsOfRow(string $tableName, int $rowId, array $columnValues): void
    {
        $assignments = [];
        $parameters = ['rowId' => $rowId];
        foreach ($columnValues as $columnName => $columnValue) {
            $assignments[] = "`{$columnName}` = :value_{$columnName}";
            $parameters['value_' . $columnName] = $columnValue;
        }
        $this->getConnection()->executeStatement(
            "UPDATE `{$tableName}` SET " . implode(', ', $assignments) . ' WHERE `id` = :rowId',
            $parameters
        );
    }

    /** Whether the table exists here (an application may leave a module's tables out), asked once per change */
    protected function doesTableExist(string $tableName): bool
    {
        if ($this->tableExistenceOfRunningChange === []) {
            // one read of the table names; compared without quotes and case (PostgreSQL keeps the mixed-case names quoted)
            $this->tableExistenceOfRunningChange[''] = false;
            foreach ($this->getConnection()->createSchemaManager()->listTableNames() as $existingTableName) {
                $this->tableExistenceOfRunningChange[strtolower(trim((string)$existingTableName, '"`'))] = true;
            }
        }
        return $this->tableExistenceOfRunningChange[strtolower($tableName)] ?? false;
    }

    protected function resetStateOfRunningChange(): void
    {
        $this->replacedStepContentHashesOfRunningChange = [];
        $this->tableExistenceOfRunningChange = [];
        $this->agentSpaceIdsOfRunningChange = [];
    }

    protected function getConnection(): Connection
    {
        return EntityManagerFactory::getInstance()->getConnection();
    }

    protected function getContentCodecService(): AIConversationContentCodecService
    {
        /** @var AIConversationContentCodecService $aiConversationContentCodecService */
        $aiConversationContentCodecService = DDDService::instance()->getService(AIConversationContentCodecService::class);
        return $aiConversationContentCodecService;
    }

    protected function getAgentMemoryStoreService(): AgentMemoryStoreService
    {
        /** @var AgentMemoryStoreService $agentMemoryStoreService */
        $agentMemoryStoreService = DDDService::instance()->getService(AgentMemoryStoreService::class);
        return $agentMemoryStoreService;
    }

    protected function getAgentMemoriesService(): AgentMemoriesService
    {
        /** @var AgentMemoriesService $agentMemoriesService */
        $agentMemoriesService = DDDService::instance()->getService(AgentMemoriesService::class);
        return $agentMemoriesService;
    }
}
