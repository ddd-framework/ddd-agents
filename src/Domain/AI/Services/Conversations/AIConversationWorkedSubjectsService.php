<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationOwnedSubjectInterface;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubject;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubjectDescription;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubjects;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationWorkedSubject;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationWorkedSubjectEntries;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationWorkedSubjectEntry;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationWorkedSubjects;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolAttributeCatalog;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolWorksOnSubject;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Repo\DB\Conversations\Subjects\DBAIConversationWorkedSubject;
use DDD\Domain\AI\Repo\DB\Conversations\Subjects\DBAIConversationWorkedSubjectModel;
use DDD\Domain\AI\Repo\DB\Conversations\Subjects\DBAIConversationWorkedSubjects;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Repo\DB\Dialect\SqlDialect;
use DDD\Domain\Base\Repo\DB\Dialect\Write\ColumnWrite;
use DDD\Domain\Base\Repo\DB\Dialect\Write\ColumnWrites;
use DDD\Domain\Base\Repo\DB\Dialect\Write\UpdatePolicy;
use DDD\Domain\Base\Repo\DB\Dialect\Write\UpsertSpec;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\IssuesLogService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Psr\Cache\InvalidArgumentException;
use Psr\Log\LogLevel;
use ReflectionException;
use ReflectionMethod;
use RuntimeException;
use Throwable;

/**
 * The records conversations WORKED on ({@see AIConversationWorkedSubject}): the second kind of binding next to the
 * one subject a conversation is about ({@see AIConversationSubjectBindingsService}).
 *
 * Writing — one writer, the loop: after every tool call {@see recordWorkedSubjectsOfToolCall()} collects the records
 * of the call (the {@see MCPToolWorksOnSubject} declarations, read on the call's arguments, and the records the tool
 * reported through {@see AgentToolCallProvenance::addWorkedSubject()}), stamps them on the call
 * ({@see ToolCall::$workedSubjects}) and upserts one row per conversation and record. The rules: only a WRITE or DELETE
 * tool binds, a read never (not even through the report); only a call that answered without an error binds, a write
 * held for the owner's consent binds as a try ({@see AIConversationWorkedSubject::$heldCallCount}); at most
 * {@see MAX_SUBJECTS_PER_CALL} records per call; nothing without a conversation (the HTTP-MCP route, a console call,
 * a tool evaluation's harness call). FAIL-OPEN like the file changes: the tool already ran, so a failure is logged and
 * the call's answer stays — except a database error inside an open claim-fenced write.
 *
 * Reading — {@see findWorkedSubjectsOfConversation()} and {@see findWorkOnSubject()} under the reader's rights (the
 * second widens to every account only where the application allows it,
 * {@see AgentAccountRightsService::isAccountReaderOfWorkOnSubject()}), {@see describeWorkedSubjects()} for a client
 * (name and link from the application's describer, records the reader cannot read left out),
 * {@see restrictConversationQueryToWorkedSubject()} for the conversations of a record.
 *
 * The rows live in their own table. A host that has not created it keeps working: {@see isWorkedSubjectTableAvailable()}
 * is false, nothing is written (the stamp on the call is still set), every read is empty.
 *
 * @method AIConversationWorkedSubject find(string|int|null $entityId, bool $useEntityRegistrCache = true)
 * @method AIConversationWorkedSubjects findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method DBAIConversationWorkedSubject getEntityRepoClassInstance()
 * @method DBAIConversationWorkedSubjects getEntitySetRepoClassInstance()
 */
class AIConversationWorkedSubjectsService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AIConversationWorkedSubject::class;

    /**
     * @var int The records one call binds (a collective action on 100 rows with two owners each, and a reserve); the
     *     rest is not bound, counted on the call ({@see ToolCall::$workedSubjectsOmittedCount}) and logged once
     */
    public const int MAX_SUBJECTS_PER_CALL = 250;

    /** @var int The rows one read answers (a run works on at most a few hundred records) */
    public const int MAX_ROWS_PER_READ = 500;

    /** @var int The number of the next savepoint of an owned-row read (unique per process) */
    protected static int $savepointCounter = 0;

    /** @var int How long a "table missing" answer is kept in a worker before the catalog is asked again */
    public const int MISSING_TABLE_RECHECK_SECONDS = 60;

    /** @var bool|null Whether the table exists, per process; null = not asked yet */
    protected static ?bool $workedSubjectTableAvailable = null;

    /** @var int When {@see $workedSubjectTableAvailable} was last asked (unix seconds) */
    protected static int $workedSubjectTableCheckedAt = 0;

    /**
     * Whether `AIConversationWorkedSubjects` exists in the connected database (MariaDB or PostgreSQL). A yes is kept
     * for the life of the process; a no is asked again after {@see MISSING_TABLE_RECHECK_SECONDS}, so a worker picks
     * the table up once the DDL ran.
     */
    public function isWorkedSubjectTableAvailable(): bool
    {
        if (static::$workedSubjectTableAvailable === true
            || (static::$workedSubjectTableAvailable === false && time() - static::$workedSubjectTableCheckedAt < static::MISSING_TABLE_RECHECK_SECONDS)) {
            return static::$workedSubjectTableAvailable;
        }
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $schemaFunction = EntityManagerFactory::getDialect()->name() === SqlDialect::POSTGRES ? 'current_schema()' : 'DATABASE()';
        $matchingTableCount = (int)$connection->fetchOne(
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = {$schemaFunction} AND table_name = :tableName",
            ['tableName' => DBAIConversationWorkedSubjectModel::getTableName()]
        );
        static::$workedSubjectTableAvailable = $matchingTableCount > 0;
        static::$workedSubjectTableCheckedAt = time();
        return static::$workedSubjectTableAvailable;
    }

    /** Forget the cached table check (tests, and a host that runs the DDL inside a long process). */
    public static function forgetWorkedSubjectTableCheck(): void
    {
        static::$workedSubjectTableAvailable = null;
        static::$workedSubjectTableCheckedAt = 0;
    }

    /**
     * The one writer, called by the loop after the executor ran a call
     * ({@see AgentToolCallExecutionService::executeToolCall()}): collects the records of the call
     * ({@see collectWorkedSubjectsOfToolCall()}), stamps them on the call and upserts one row per conversation and
     * record. Also called for a call that threw (`$toolResult` null) and for the owner's click on a stored step
     * ({@see AgentStepConfirmationsService::runStoredStep()}). Never throws to the loop — except a database error inside
     * an open claim-fenced write.
     *
     * @param ToolCall $toolCall the call; its {@see ToolCall::$workedSubjects} is set here
     * @param ToolResult|null $toolResult what the executor answered; null when the call threw (a timeout, an exception)
     * @param AgentToolCallProvenance $agentToolCallProvenance the provenance the executor handed to the tool
     * @return AIConversationSubjects the records bound (empty when none)
     * @throws DBALException only inside an open claim-fenced write
     */
    public function recordWorkedSubjectsOfToolCall(ToolCall $toolCall, ?ToolResult $toolResult, AgentToolCallProvenance $agentToolCallProvenance): AIConversationSubjects
    {
        $aIConversationSubjects = new AIConversationSubjects();
        try {
            $aIConversationSubjects = $this->collectWorkedSubjectsOfToolCall($toolCall, $toolResult, $agentToolCallProvenance);
            if ($aIConversationSubjects->isEmpty()) {
                return $aIConversationSubjects;
            }
            $toolCall->workedSubjects = $aIConversationSubjects;
            $aiConversationId = $this->resolveConversationIdOfCall($agentToolCallProvenance);
            if ($aiConversationId === null || !$this->isWorkedSubjectTableAvailable()) {
                return $aIConversationSubjects;
            }
            $isHeld = static::isHeldCall($agentToolCallProvenance);
            foreach ($aIConversationSubjects->getElements() as $aIConversationSubject) {
                $this->upsertWorkedSubject($agentToolCallProvenance, $aiConversationId, $aIConversationSubject, $isHeld);
            }
        } catch (Throwable $recordingFailure) {
            $this->rethrowInsideClaimFencedWrite($recordingFailure);
            $this->logRecordingFailure($recordingFailure, $agentToolCallProvenance);
        }
        return $aIConversationSubjects;
    }

    /**
     * The records a call worked on, without writing anything: the records its declarations name in its arguments,
     * then the records the tool reported, each once, at most {@see MAX_SUBJECTS_PER_CALL} (the rest counted on the call,
     * {@see ToolCall::$workedSubjectsOmittedCount}). Empty for a call that binds nothing: a tool that is no WRITE or
     * DELETE, a call that ended with an error or threw and wrote nothing (a call held for the owner is a try; a call
     * that failed after it had written, {@see ToolCall::$recordChanges} not empty, binds), a direct call without the
     * agent (the HTTP-MCP route, a console call; the owner's click on a stored step binds).
     *
     * @param ToolCall $toolCall
     * @param ToolResult|null $toolResult null when the call threw
     * @param AgentToolCallProvenance $agentToolCallProvenance
     * @return AIConversationSubjects
     */
    public function collectWorkedSubjectsOfToolCall(ToolCall $toolCall, ?ToolResult $toolResult, AgentToolCallProvenance $agentToolCallProvenance): AIConversationSubjects
    {
        $aIConversationSubjects = new AIConversationSubjects();
        if (!$this->isBoundForCall($agentToolCallProvenance) || !$this->isWritingCall($toolCall)) {
            return $aIConversationSubjects;
        }
        $hasWritten = $toolCall->recordChanges !== null && $toolCall->recordChanges->count() > 0;
        if (($toolResult === null || $toolResult->isError) && !static::isHeldCall($agentToolCallProvenance) && !$hasWritten) {
            return $aIConversationSubjects;
        }
        $toolName = (string)($toolCall->name ?? '');
        $arguments = is_array($toolCall->arguments ?? null) ? $toolCall->arguments : [];
        $omittedCount = 0;
        foreach ($this->findDeclarationsOfTool($toolName, $agentToolCallProvenance->toolPackageClass) as $mCPToolWorksOnSubject) {
            if (static::isOwnedRecordClass($mCPToolWorksOnSubject->subjectEntityClass)) {
                // a row of a record: its owners were read before the call (below)
                continue;
            }
            foreach (static::readSubjectIdsOfArgument($arguments[$mCPToolWorksOnSubject->argument] ?? null) as $subjectEntityId) {
                $omittedCount += $this->addWithinCapAndCountOmitted($aIConversationSubjects, AIConversationSubject::of($mCPToolWorksOnSubject->subjectEntityClass, $subjectEntityId));
            }
        }
        foreach ($agentToolCallProvenance->owningSubjectsBeforeCall?->getElements() ?? [] as $owningSubject) {
            $omittedCount += $this->addWithinCapAndCountOmitted($aIConversationSubjects, $owningSubject);
        }
        // a row the call kept may have moved to another owner (an order moved to another customer): that owner is worked on too
        if ($toolCall->getEffect()?->effect !== MCPToolEffect::DELETE) {
            foreach ($agentToolCallProvenance->ownedRecordsOfCall?->getElements() ?? [] as $ownedRecord) {
                // without the registry cache: the write changed the row after the read before the call
                foreach ($this->readOwningSubjectsOfRecord($ownedRecord, false)->getElements() as $owningSubject) {
                    $omittedCount += $this->addWithinCapAndCountOmitted($aIConversationSubjects, $owningSubject);
                }
            }
        }
        foreach ($agentToolCallProvenance->reportedWorkedSubjects?->getElements() ?? [] as $reportedSubject) {
            $omittedCount += $this->addWithinCapAndCountOmitted($aIConversationSubjects, $reportedSubject);
        }
        $omittedCount += $agentToolCallProvenance->ownedRecordsOmittedCount;
        $toolCall->workedSubjectsOmittedCount = $omittedCount;
        if ($omittedCount > 0) {
            $this->logRecordingFailure(
                new RuntimeException(sprintf('%d more records of one call than the %d bound', $omittedCount, static::MAX_SUBJECTS_PER_CALL)),
                $agentToolCallProvenance
            );
        }
        return $aIConversationSubjects;
    }

    /**
     * Before the call: reads the rows the call's declarations name by an {@see AIConversationOwnedSubjectInterface} class (by the
     * argument's ids, at most {@see MAX_SUBJECTS_PER_CALL}) and keeps them and the records they belong to on the
     * provenance, so a DELETE still binds the owners of the row it removes. Read under the caller's rights through the
     * entity service (its registry cache: the tool's own `find()` of the same row needs no second query). Only for a
     * WRITE or DELETE call in a conversation; a row that cannot be read binds nothing. Never throws.
     *
     * @param ToolCall $toolCall
     * @param AgentToolCallProvenance $agentToolCallProvenance its {@see AgentToolCallProvenance::$ownedRecordsOfCall} and {@see AgentToolCallProvenance::$owningSubjectsBeforeCall} are set
     * @return void
     */
    public function readOwningSubjectsBeforeCall(ToolCall $toolCall, AgentToolCallProvenance $agentToolCallProvenance): void
    {
        try {
            if (!$this->isBoundForCall($agentToolCallProvenance) || !$this->isWritingCall($toolCall)) {
                return;
            }
            $arguments = is_array($toolCall->arguments ?? null) ? $toolCall->arguments : [];
            $ownedRecords = new AIConversationSubjects();
            $owningSubjects = new AIConversationSubjects();
            foreach ($this->findDeclarationsOfTool((string)($toolCall->name ?? ''), $agentToolCallProvenance->toolPackageClass) as $mCPToolWorksOnSubject) {
                if (!static::isOwnedRecordClass($mCPToolWorksOnSubject->subjectEntityClass)) {
                    continue;
                }
                foreach (static::readSubjectIdsOfArgument($arguments[$mCPToolWorksOnSubject->argument] ?? null) as $recordId) {
                    $ownedRecord = AIConversationSubject::of($mCPToolWorksOnSubject->subjectEntityClass, $recordId);
                    if ($ownedRecords->containsSubject($ownedRecord)) {
                        continue;
                    }
                    if ($ownedRecords->count() >= static::MAX_SUBJECTS_PER_CALL) {
                        // beyond the cap: not read, counted on the call (collect) and logged there
                        $agentToolCallProvenance->ownedRecordsOmittedCount++;
                        continue;
                    }
                    $ownedRecords->addSubjectOnce($ownedRecord);
                    foreach ($this->readOwningSubjectsOfRecord($ownedRecord)->getElements() as $owningSubject) {
                        $owningSubjects->addSubjectOnce($owningSubject);
                    }
                }
            }
            if (!$ownedRecords->isEmpty()) {
                $agentToolCallProvenance->ownedRecordsOfCall = $ownedRecords;
                $agentToolCallProvenance->owningSubjectsBeforeCall = $owningSubjects;
            }
        } catch (Throwable $readFailure) {
            $this->logRecordingFailure($readFailure, $agentToolCallProvenance);
        }
    }

    /**
     * The records one row belongs to, read now under the caller's rights; empty when the row is gone or cannot be read.
     *
     * @param AIConversationSubject $ownedRecord the row: an {@see AIConversationOwnedSubjectInterface} class and the row's id
     * @param bool $useEntityRegistryCache true before the call (the tool's own read shares the cache); false after it
     * @return AIConversationSubjects
     */
    public function readOwningSubjectsOfRecord(AIConversationSubject $ownedRecord, bool $useEntityRegistryCache = true): AIConversationSubjects
    {
        $ownedRecordClass = $ownedRecord->getNormalizedEntityClass();
        if (!static::isOwnedRecordClass($ownedRecordClass)) {
            return new AIConversationSubjects();
        }
        try {
            /** @var Entity $ownedRecordClass */
            $entitiesService = $ownedRecordClass::getService();
            if (!$entitiesService instanceof EntitiesService) {
                return new AIConversationSubjects();
            }
            $throwErrorsBefore = $entitiesService->disableThrowErrors();
            try {
                // inside a caller's transaction on PostgreSQL in a savepoint: a failed read rolls back to it and never
                // aborts the transaction of the call's own write
                $ownedRecordEntity = $this->findOwnedRecordIsolatedInOpenTransaction($entitiesService, (int)$ownedRecord->subjectEntityId, $useEntityRegistryCache);
            } finally {
                $entitiesService->restoreThrowErrors($throwErrorsBefore);
            }
        } catch (NotFoundException|BadRequestException) {
            return new AIConversationSubjects();
        }
        return $ownedRecordEntity instanceof AIConversationOwnedSubjectInterface ? $ownedRecordEntity->findOwningAIConversationSubjects() : new AIConversationSubjects();
    }

    /** Whether `$entityClass` names rows that belong to records ({@see AIConversationOwnedSubjectInterface}) rather than a record. */
    public static function isOwnedRecordClass(string $entityClass): bool
    {
        $entityClass = ltrim($entityClass, '\\');
        return $entityClass !== '' && class_exists($entityClass) && is_subclass_of($entityClass, AIConversationOwnedSubjectInterface::class);
    }

    /**
     * The declarations of a tool: read on the package class the executor ran it from, else through the catalog of the
     * bound packages (a tool name is global).
     *
     * @param string $toolName
     * @param string|null $toolPackageClass
     * @return MCPToolWorksOnSubject[]
     */
    public function findDeclarationsOfTool(string $toolName, ?string $toolPackageClass): array
    {
        if ($toolName === '') {
            return [];
        }
        if ($toolPackageClass !== null && method_exists($toolPackageClass, $toolName)) {
            $declarations = [];
            foreach ((new ReflectionMethod($toolPackageClass, $toolName))->getAttributes(MCPToolWorksOnSubject::class) as $reflectionAttribute) {
                $declarations[] = $reflectionAttribute->newInstance();
            }
            return $declarations;
        }
        return MCPToolAttributeCatalog::getAttributesOfToolName($toolName, MCPToolWorksOnSubject::class);
    }

    /**
     * The ids an argument names: one positive whole number (also as a numeric string, `#12` accepted), or a list of
     * them; anything else names nothing.
     *
     * @param mixed $argumentValue
     * @return int[]
     */
    public static function readSubjectIdsOfArgument(mixed $argumentValue): array
    {
        $values = is_array($argumentValue) ? array_values($argumentValue) : [$argumentValue];
        $subjectEntityIds = [];
        foreach ($values as $value) {
            $subjectEntityId = null;
            if (is_int($value)) {
                $subjectEntityId = $value;
            } elseif (is_string($value) && preg_match('/^\s*#?(\d{1,18})\s*$/', $value, $match) === 1) {
                $subjectEntityId = (int)$match[1];
            } elseif (is_float($value) && floor($value) === $value) {
                $subjectEntityId = (int)$value;
            }
            if ($subjectEntityId !== null && $subjectEntityId > 0) {
                $subjectEntityIds[$subjectEntityId] = $subjectEntityId;
            }
        }
        return array_values($subjectEntityIds);
    }

    /**
     * The records one conversation worked on, oldest first: with `$includeDelegationTree` those of its whole
     * delegation tree (the run with its sub-agents; a sub-agent's records count for the run), else its own rows only.
     * The rows follow the conversation: the caller has read it under its rights (the chat's visibility hook, an
     * admin's inspect access), so the rows are read without a filter of their own — which records the reader may see
     * named is decided per record by {@see describeWorkedSubjects()}. Empty where the table is missing. One page by
     * keyset: the rows after `$afterId`, at most `$limit` (≤ {@see MAX_ROWS_PER_READ}); a full page means there may be
     * more, ask again after the last row's id.
     *
     * @param AIConversation $conversation a conversation the reader read under its rights
     * @param bool $includeDelegationTree
     * @param int|null $afterId the id of the last row of the previous page
     * @param int $limit
     * @return AIConversationWorkedSubjects
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findWorkedSubjectsOfConversation(AIConversation $conversation, bool $includeDelegationTree = true, ?int $afterId = null, int $limit = self::MAX_ROWS_PER_READ): AIConversationWorkedSubjects
    {
        if (!isset($conversation->id) || !$this->isWorkedSubjectTableAvailable()) {
            return AIConversationWorkedSubjects::newInstance();
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $baseModelAlias = $repoClass::getBaseModelAlias();
        if ($includeDelegationTree) {
            $queryBuilder->andWhere("{$baseModelAlias}.rootConversationId = :rootConversationId")
                ->setParameter('rootConversationId', $conversation->getTreeRootConversationId());
        } else {
            $queryBuilder->andWhere("{$baseModelAlias}.aiConversationId = :aiConversationId")
                ->setParameter('aiConversationId', (int)$conversation->id);
        }
        static::applyKeysetPage($queryBuilder, $baseModelAlias, $afterId, $limit);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            return $repoClass->find($queryBuilder, false) ?? AIConversationWorkedSubjects::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The rows of one run (a delegation tree, by its root), oldest first, read WITHOUT the rights filter: for a worker
     * that holds the run (the end of an unattended run) and has no auth account. Optionally of one entity class only.
     * Empty where the table is missing. One page by keyset (see {@see findWorkedSubjectsOfConversation()}); every row
     * of the run: {@see findAllWorkedSubjectsOfRun()}.
     *
     * @param int $rootConversationId
     * @param string|null $subjectEntityClass only records of this class (or a subclass stored under its own name: compared verbatim)
     * @param int|null $afterId the id of the last row of the previous page
     * @param int $limit
     * @return AIConversationWorkedSubjects
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findWorkedSubjectsOfRun(int $rootConversationId, ?string $subjectEntityClass = null, ?int $afterId = null, int $limit = self::MAX_ROWS_PER_READ): AIConversationWorkedSubjects
    {
        if ($rootConversationId <= 0 || !$this->isWorkedSubjectTableAvailable()) {
            return AIConversationWorkedSubjects::newInstance();
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("{$baseModelAlias}.rootConversationId = :rootConversationId")
            ->setParameter('rootConversationId', $rootConversationId);
        if ($subjectEntityClass !== null) {
            $queryBuilder->andWhere("{$baseModelAlias}.subjectEntityClass = :subjectEntityClass")
                ->setParameter('subjectEntityClass', ltrim($subjectEntityClass, '\\'));
        }
        static::applyKeysetPage($queryBuilder, $baseModelAlias, $afterId, $limit);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            return $repoClass->find($queryBuilder, false) ?? AIConversationWorkedSubjects::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Every row of one run, page by page (keyset over the id): the base for a derivation that needs the whole set
     * (never conclude from a capped page). Same filter and rights as {@see findWorkedSubjectsOfRun()}.
     *
     * @param int $rootConversationId
     * @param string|null $subjectEntityClass
     * @return AIConversationWorkedSubjects
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findAllWorkedSubjectsOfRun(int $rootConversationId, ?string $subjectEntityClass = null): AIConversationWorkedSubjects
    {
        $allRows = AIConversationWorkedSubjects::newInstance();
        $afterId = null;
        do {
            $page = $this->findWorkedSubjectsOfRun($rootConversationId, $subjectEntityClass, $afterId, static::MAX_ROWS_PER_READ);
            $pageRows = $page->getElements();
            foreach ($pageRows as $row) {
                $allRows->add($row);
                $afterId = (int)$row->id;
            }
        } while (count($pageRows) === static::MAX_ROWS_PER_READ);
        return $allRows;
    }

    /** Orders by id and limits to one page after `$afterId` (keyset paging). */
    protected static function applyKeysetPage(DoctrineQueryBuilder $queryBuilder, string $baseModelAlias, ?int $afterId, int $limit): void
    {
        if ($afterId !== null && $afterId > 0) {
            $queryBuilder->andWhere("{$baseModelAlias}.id > :afterId")->setParameter('afterId', $afterId);
        }
        $queryBuilder->addOrderBy("{$baseModelAlias}.id", 'ASC')->setMaxResults(max(1, min($limit, static::MAX_ROWS_PER_READ)));
    }

    /**
     * The work on one record as facts, newest first: one row per conversation that changed it or tried to (who, when,
     * changed or held). Under the reader's rights — its own conversations — unless the application lets the reader
     * see the work of every account on this record ({@see AgentAccountRightsService::isAccountReaderOfWorkOnSubject()},
     * default no); never the content of a conversation. The caller has read the record under its rights
     * ({@see AIConversationSubject::findReadableSubjectEntity()}). Empty where the table is missing.
     *
     * @param AIConversationSubject $aIConversationSubject
     * @return AIConversationWorkedSubjects
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findWorkOnSubject(AIConversationSubject $aIConversationSubject): AIConversationWorkedSubjects
    {
        if (!$this->isWorkedSubjectTableAvailable()) {
            return AIConversationWorkedSubjects::newInstance();
        }
        $repoClass = $this->getEntitySetRepoClassInstance();
        $queryBuilder = $repoClass::createQueryBuilder(true);
        $baseModelAlias = $repoClass::getBaseModelAlias();
        $queryBuilder->andWhere("{$baseModelAlias}.subjectEntityClass = :subjectEntityClass")
            ->andWhere("{$baseModelAlias}.subjectEntityId = :subjectEntityId")
            ->setParameter('subjectEntityClass', $aIConversationSubject->getNormalizedEntityClass())
            ->setParameter('subjectEntityId', (int)$aIConversationSubject->subjectEntityId)
            ->addOrderBy("{$baseModelAlias}.updated", 'DESC')
            ->addOrderBy("{$baseModelAlias}.id", 'DESC')
            ->setMaxResults(static::MAX_ROWS_PER_READ);
        $authAccount = AuthService::instance()->getAccount();
        $readsEveryAccount = $authAccount instanceof Account
            && $this->getAgentAccountRightsService()->isAccountReaderOfWorkOnSubject($authAccount, $aIConversationSubject);
        if (!$readsEveryAccount) {
            return $repoClass->find($queryBuilder, false) ?? AIConversationWorkedSubjects::newInstance();
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            return $repoClass->find($queryBuilder, false) ?? AIConversationWorkedSubjects::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The rows as a client reads them: the counts, the jump targets, the first and the last touch, and the record's
     * name and link as the application's describer gives them now. A record the reader cannot read under its rights
     * (or that is gone) is left out. Each record is read and described once, also when several rows name it.
     *
     * @param AIConversationWorkedSubjects $aIConversationWorkedSubjects rows the reader may read
     * @return AIConversationWorkedSubjectEntries
     */
    public function describeWorkedSubjects(AIConversationWorkedSubjects $aIConversationWorkedSubjects): AIConversationWorkedSubjectEntries
    {
        $aIConversationWorkedSubjectEntries = new AIConversationWorkedSubjectEntries();
        $describedRecords = [];
        foreach ($aIConversationWorkedSubjects->getElements() as $aIConversationWorkedSubject) {
            $aIConversationSubject = $aIConversationWorkedSubject->toSubject();
            $subjectKey = $aIConversationSubject->describe();
            if (!array_key_exists($subjectKey, $describedRecords)) {
                $describedRecords[$subjectKey] = $this->describeReadableSubject($aIConversationSubject);
            }
            if ($describedRecords[$subjectKey] === false) {
                continue;
            }
            $aIConversationWorkedSubjectEntry = AIConversationWorkedSubjectEntry::of($aIConversationWorkedSubject, $describedRecords[$subjectKey]);
            $aIConversationWorkedSubjectEntries->add($aIConversationWorkedSubjectEntry);
        }
        return $aIConversationWorkedSubjectEntries;
    }

    /**
     * Restrict a conversation query to the conversations (runs, by their root) that worked on `$aIConversationSubject`.
     * Combined by the caller with OR on the subject binding ({@see AIConversationSubjectBindingsService::restrictConversationQueryToSubject()})
     * through {@see buildWorkedOnSubjectCondition()}; this method adds it as its own condition.
     *
     * @param DoctrineQueryBuilder $queryBuilder a builder on the conversation model
     * @param string $conversationAlias the alias of the conversation model in the query
     * @param AIConversationSubject $aIConversationSubject
     * @return void
     */
    public static function restrictConversationQueryToWorkedSubject(DoctrineQueryBuilder $queryBuilder, string $conversationAlias, AIConversationSubject $aIConversationSubject): void
    {
        $queryBuilder->andWhere(static::buildWorkedOnSubjectCondition($queryBuilder, $conversationAlias, $aIConversationSubject));
    }

    /**
     * The DQL condition "this conversation is the root of a run that worked on the record", with its parameters set on
     * `$queryBuilder`.
     *
     * @param DoctrineQueryBuilder $queryBuilder
     * @param string $conversationAlias
     * @param AIConversationSubject $aIConversationSubject
     * @return string
     */
    public static function buildWorkedOnSubjectCondition(DoctrineQueryBuilder $queryBuilder, string $conversationAlias, AIConversationSubject $aIConversationSubject): string
    {
        $workedSubjectModelClass = DBAIConversationWorkedSubjectModel::class;
        $queryBuilder->setParameter('subjectEntityClassOfWorkedSubject', $aIConversationSubject->getNormalizedEntityClass())
            ->setParameter('subjectEntityIdOfWorkedSubject', (int)$aIConversationSubject->subjectEntityId);
        return "EXISTS (SELECT workedSubjectOfConversation.id FROM {$workedSubjectModelClass} workedSubjectOfConversation"
            . " WHERE workedSubjectOfConversation.rootConversationId = {$conversationAlias}.id"
            . ' AND workedSubjectOfConversation.subjectEntityClass = :subjectEntityClassOfWorkedSubject'
            . ' AND workedSubjectOfConversation.subjectEntityId = :subjectEntityIdOfWorkedSubject)';
    }

    /**
     * Deletes every row of one record, of every conversation: for the application when it deletes the record (an
     * account deletion). Read without the rights filter. 0 where the table is missing.
     *
     * @param AIConversationSubject $aIConversationSubject
     * @return int the rows deleted
     * @throws DBALException
     */
    public function deleteAllOfSubject(AIConversationSubject $aIConversationSubject): int
    {
        if (!$this->isWorkedSubjectTableAvailable()) {
            return 0;
        }
        $sqlDialect = EntityManagerFactory::getDialect();
        $tableName = $sqlDialect->quote(DBAIConversationWorkedSubjectModel::getTableName());
        return (int)EntityManagerFactory::getInstance()->getConnection()->executeStatement(
            "DELETE FROM {$tableName} WHERE {$sqlDialect->quote('subjectEntityClass')} = :subjectEntityClass AND {$sqlDialect->quote('subjectEntityId')} = :subjectEntityId",
            ['subjectEntityClass' => $aIConversationSubject->getNormalizedEntityClass(), 'subjectEntityId' => (int)$aIConversationSubject->subjectEntityId]
        );
    }

    /**
     * The ids of the conversations of a set of runs whose rows name one record — a read for an application that
     * joins the rows to its own tables. Read without the rights filter.
     *
     * @param int[] $rootConversationIds
     * @param AIConversationSubject $aIConversationSubject
     * @return int[]
     * @throws DBALException
     */
    public function findRootConversationIdsOfSubjectAmong(array $rootConversationIds, AIConversationSubject $aIConversationSubject): array
    {
        $rootConversationIds = array_values(array_unique(array_filter(array_map('intval', $rootConversationIds))));
        if ($rootConversationIds === [] || !$this->isWorkedSubjectTableAvailable()) {
            return [];
        }
        $sqlDialect = EntityManagerFactory::getDialect();
        $tableName = $sqlDialect->quote(DBAIConversationWorkedSubjectModel::getTableName());
        return array_map('intval', EntityManagerFactory::getInstance()->getConnection()->fetchFirstColumn(
            "SELECT DISTINCT {$sqlDialect->quote('rootConversationId')} FROM {$tableName}"
            . " WHERE {$sqlDialect->quote('rootConversationId')} IN (:rootConversationIds)"
            . " AND {$sqlDialect->quote('subjectEntityClass')} = :subjectEntityClass AND {$sqlDialect->quote('subjectEntityId')} = :subjectEntityId",
            [
                'rootConversationIds' => $rootConversationIds,
                'subjectEntityClass' => $aIConversationSubject->getNormalizedEntityClass(),
                'subjectEntityId' => (int)$aIConversationSubject->subjectEntityId,
            ],
            ['rootConversationIds' => ArrayParameterType::INTEGER]
        ));
    }

    /**
     * Writes one row of the call: a new row with the counts of this call, or the stored row with its counts raised,
     * its last call and its update time replaced (first call and creation kept). One atomic statement, outside the
     * entity manager.
     *
     * @param AgentToolCallProvenance $agentToolCallProvenance
     * @param int $aiConversationId
     * @param AIConversationSubject $aIConversationSubject
     * @param bool $isHeld the write was held for the owner's consent
     * @return void
     * @throws DBALException
     */
    protected function upsertWorkedSubject(AgentToolCallProvenance $agentToolCallProvenance, int $aiConversationId, AIConversationSubject $aIConversationSubject, bool $isHeld): void
    {
        $now = (new DateTime())->format('Y-m-d H:i:s');
        $toolCallId = $agentToolCallProvenance->toolCallId !== null ? mb_substr($agentToolCallProvenance->toolCallId, 0, 191) : null;
        $agentSpaceId = $agentToolCallProvenance->agentSpaceId ?? ($agentToolCallProvenance->agentSpace->id ?? null);
        $columnWrites = ColumnWrites::fromColumnWrites(
            new ColumnWrite('aiConversationId', $aiConversationId, 'integer'),
            new ColumnWrite('subjectEntityClass', $aIConversationSubject->getNormalizedEntityClass(), 'string'),
            new ColumnWrite('subjectEntityId', (int)$aIConversationSubject->subjectEntityId, 'integer'),
            // the row's run, owner and space stay as the first write set them (a later click on a stored step carries
            // less of the conversation); a missing value is filled in
            new ColumnWrite('rootConversationId', $agentToolCallProvenance->getTreeRootConversationIdForToolCall() ?? $aiConversationId, 'integer', updatePolicy: UpdatePolicy::RAW_ACTION, rawOnUpdateAction: 'COALESCE(`rootConversationId`, VALUES(`rootConversationId`))'),
            new ColumnWrite('accountId', $agentToolCallProvenance->getConversationOwnerAccountIdOrAuthAccountId(null), 'integer', updatePolicy: UpdatePolicy::RAW_ACTION, rawOnUpdateAction: 'COALESCE(`accountId`, VALUES(`accountId`))'),
            new ColumnWrite('agentSpaceId', $agentSpaceId !== null ? (int)$agentSpaceId : null, 'integer', updatePolicy: UpdatePolicy::RAW_ACTION, rawOnUpdateAction: 'COALESCE(`agentSpaceId`, VALUES(`agentSpaceId`))'),
            new ColumnWrite('writeCallCount', $isHeld ? 0 : 1, 'integer', updatePolicy: UpdatePolicy::RAW_ACTION, rawOnUpdateAction: '`writeCallCount` + VALUES(`writeCallCount`)'),
            new ColumnWrite('heldCallCount', $isHeld ? 1 : 0, 'integer', updatePolicy: UpdatePolicy::RAW_ACTION, rawOnUpdateAction: '`heldCallCount` + VALUES(`heldCallCount`)'),
            new ColumnWrite('firstToolCallId', $toolCallId, 'string', updatePolicy: UpdatePolicy::RAW_ACTION, rawOnUpdateAction: 'COALESCE(`firstToolCallId`, VALUES(`firstToolCallId`))'),
            new ColumnWrite('lastToolCallId', $toolCallId, 'string', updatePolicy: UpdatePolicy::RAW_ACTION, rawOnUpdateAction: 'COALESCE(VALUES(`lastToolCallId`), `lastToolCallId`)'),
            new ColumnWrite('created', $now, 'string', updatePolicy: UpdatePolicy::KEEP_CREATED),
            new ColumnWrite('updated', $now, 'string'),
        );
        $upsertSpec = new UpsertSpec(
            DBAIConversationWorkedSubjectModel::getTableName(),
            $columnWrites,
            null,
            ['aiConversationId', 'subjectEntityClass', 'subjectEntityId']
        );
        EntityManagerFactory::getDialect()->upsert(EntityManagerFactory::getInstance()->getConnection(), $upsertSpec);
    }

    /**
     * Whether the record of `$aIConversationSubject` is readable by the reader: its description (or null without a
     * describer), false when the record cannot be read.
     *
     * @param AIConversationSubject $aIConversationSubject
     * @return AIConversationSubjectDescription|false|null
     */
    protected function describeReadableSubject(AIConversationSubject $aIConversationSubject): mixed
    {
        try {
            $subjectEntity = $aIConversationSubject->findReadableSubjectEntity();
        } catch (NotFoundException|BadRequestException) {
            return false;
        }
        if (!$subjectEntity instanceof Entity) {
            return false;
        }
        /** @var AIConversationSubjectBindingsService $aIConversationSubjectBindingsService */
        $aIConversationSubjectBindingsService = DDDService::instance()->getService(AIConversationSubjectBindingsService::class);
        return $aIConversationSubjectBindingsService->describeSubject($aIConversationSubject, $subjectEntity);
    }

    /**
     * Whether a call binds at all: a call of the agent (not the HTTP-MCP route, not a console call, not a harness call)
     * or the owner's click on a step the agent stored. A call of a conversation without an id (a transient one) is
     * stamped, nothing is stored.
     */
    protected function isBoundForCall(AgentToolCallProvenance $agentToolCallProvenance): bool
    {
        if ($agentToolCallProvenance->isEvalHarnessCall) {
            return false;
        }
        return !$agentToolCallProvenance->isDirectCallWithoutAgent || $agentToolCallProvenance->stepConfirmationId !== null;
    }

    /** Whether the call's write waits for the owner: held for consent, or stored as a step for the owner's click. */
    public static function isHeldCall(AgentToolCallProvenance $agentToolCallProvenance): bool
    {
        return $agentToolCallProvenance->isWriteHeldForOwnerConsent || $agentToolCallProvenance->isWriteAwaitingOwnerClick;
    }

    /** Whether the called tool is a WRITE or a DELETE: only those bind. */
    protected function isWritingCall(ToolCall $toolCall): bool
    {
        $effect = $toolCall->getEffect()?->effect;
        return $effect === MCPToolEffect::WRITE || $effect === MCPToolEffect::DELETE;
    }

    /**
     * Adds the record unless it is invalid, already there or beyond the cap.
     *
     * @return int 1 when the cap left the record out, else 0
     */
    protected function addWithinCapAndCountOmitted(AIConversationSubjects $aIConversationSubjects, AIConversationSubject $aIConversationSubject): int
    {
        if ($aIConversationSubject->findCapViolation() !== null || $aIConversationSubjects->containsSubject($aIConversationSubject)) {
            return 0;
        }
        if ($aIConversationSubjects->count() >= static::MAX_SUBJECTS_PER_CALL) {
            return 1;
        }
        $aIConversationSubjects->add($aIConversationSubject);
        return 0;
    }

    /**
     * Reads an owned row inside an open transaction of a PostgreSQL connection in its own savepoint (a failed statement
     * aborts a PostgreSQL transaction; the savepoint keeps the caller's write alive); elsewhere, or without an open
     * transaction, a plain read.
     */
    protected function findOwnedRecordIsolatedInOpenTransaction(EntitiesService $entitiesService, int $entityId, bool $useEntityRegistryCache): mixed
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        if (EntityManagerFactory::getDialect()->name() !== SqlDialect::POSTGRES || !$connection->isTransactionActive()) {
            return $entitiesService->find($entityId, $useEntityRegistryCache);
        }
        $savepointName = 'DDD_WORKED_SUBJECTS_READ_' . ++static::$savepointCounter;
        $connection->createSavepoint($savepointName);
        try {
            $ownedRecordEntity = $entitiesService->find($entityId, $useEntityRegistryCache);
        } catch (Throwable $throwable) {
            $connection->rollbackSavepoint($savepointName);
            throw $throwable;
        }
        $connection->releaseSavepoint($savepointName);
        return $ownedRecordEntity;
    }

    protected function resolveConversationIdOfCall(AgentToolCallProvenance $agentToolCallProvenance): ?int
    {
        $aiConversationId = $agentToolCallProvenance->conversationId ?? ($agentToolCallProvenance->conversation->id ?? null);
        return $aiConversationId !== null && (int)$aiConversationId > 0 ? (int)$aiConversationId : null;
    }

    protected function rethrowInsideClaimFencedWrite(Throwable $failure): void
    {
        if ($failure instanceof DBALException && AIConversationMessagesService::isClaimFencedWriteOpen()) {
            throw $failure;
        }
    }

    protected function logRecordingFailure(Throwable $recordingFailure, AgentToolCallProvenance $agentToolCallProvenance): void
    {
        if ($recordingFailure instanceof TableNotFoundException) {
            static::$workedSubjectTableAvailable = false;
            static::$workedSubjectTableCheckedAt = time();
        }
        $context = [
            'conversationId' => $agentToolCallProvenance->conversationId,
            'toolName' => $agentToolCallProvenance->toolName,
            'toolCallId' => $agentToolCallProvenance->toolCallId,
        ];
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable(
                new RuntimeException('The worked records of a tool call were not recorded: ' . $recordingFailure->getMessage(), 0, $recordingFailure),
                LogLevel::WARNING,
                $context
            );
        } catch (Throwable $loggingFailure) {
            DDDService::instance()->getLogger()->warning('[AIConversationWorkedSubjects] not recorded', $context + [
                'reason' => $recordingFailure::class . ': ' . mb_substr($recordingFailure->getMessage(), 0, 200),
                'issuesLogFailure' => mb_substr($loggingFailure->getMessage(), 0, 200),
            ]);
        }
    }

    protected function getAgentAccountRightsService(): AgentAccountRightsService
    {
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        return $agentAccountRightsService;
    }
}
