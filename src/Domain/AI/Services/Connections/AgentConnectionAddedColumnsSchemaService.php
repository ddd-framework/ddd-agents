<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Services\Service;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Throwable;

/**
 * Whether the database holds the columns (and tables) a version of the connections added, so the code runs before its
 * DDL (a deploy before the schema): a repository of such a table reads and writes only the columns the table has
 * ({@see narrowSelectToStoredColumns()}, {@see removeMissingColumnsFromModel()}, {@see isMissingColumnOfModel()}), the
 * new properties keep their entity defaults. A subclass names its tables and columns
 * ({@see getProbedColumnsByTableName()}) and its cache key prefix.
 *
 * One probe statement per table (`SELECT <columns> FROM <table> WHERE 1 = 0`, no row read). A complete table is kept
 * for the process and in the shared cache ({@see COMPLETE_VERDICT_CACHE_TTL_SECONDS}, keyed per database and table),
 * so a web request after the DDL probes nothing; a missing one is never cached (a fresh DDL is seen at once) and is
 * probed again in the process after {@see MISSING_SCHEMA_RECHECK_SECONDS}. A cache that fails is skipped: the table is
 * probed.
 */
abstract class AgentConnectionAddedColumnsSchemaService extends Service
{
    /** @var int Seconds after which a schema found incomplete is probed again (the DDL may have run meanwhile) */
    public const int MISSING_SCHEMA_RECHECK_SECONDS = 60;

    /** @var int Seconds the shared cache keeps the verdict that a table is complete */
    public const int COMPLETE_VERDICT_CACHE_TTL_SECONDS = 3600;

    /** @var string The prefix of the cache key of a table's complete verdict (a subclass names its own) */
    public const string COMPLETE_VERDICT_CACHE_KEY_PREFIX = 'ddd-agents.addedColumnsSchema.complete.';

    protected bool $isAddedSchemaComplete = false;

    protected ?string $missingSchemaReason = null;

    protected ?int $missingSchemaProbedAt = null;

    /** @var array<string, string[]> The new columns missing per table name, as last probed (a missing table: all) */
    protected array $missingColumnsByTableName = [];

    /**
     * The tables and the columns probed in each (a table that must exist names some of its columns)
     *
     * @return array<string, string[]> table name => column names
     */
    abstract protected function getProbedColumnsByTableName(): array;

    /** Null when the schema is complete; else what is missing (table and column names) */
    public function findMissingSchemaReason(): ?string
    {
        if ($this->isAddedSchemaComplete) {
            return null;
        }
        if ($this->missingSchemaProbedAt !== null && time() - $this->missingSchemaProbedAt < static::MISSING_SCHEMA_RECHECK_SECONDS) {
            return $this->missingSchemaReason;
        }
        $missingSchemaReasons = [];
        $this->missingColumnsByTableName = [];
        foreach ($this->getProbedColumnsByTableName() as $tableName => $columnNames) {
            $missingTableReason = $this->probeTableUnlessKnownComplete((string)$tableName, $columnNames);
            if ($missingTableReason !== null) {
                $missingSchemaReasons[] = $missingTableReason;
                $this->missingColumnsByTableName[(string)$tableName] = $columnNames;
            }
        }
        if ($missingSchemaReasons === []) {
            $this->isAddedSchemaComplete = true;
            return null;
        }
        $this->missingSchemaReason = implode('; ', $missingSchemaReasons);
        $this->missingSchemaProbedAt = time();
        return $this->missingSchemaReason;
    }

    /** Whether the database holds every probed column and table */
    public function isAddedSchemaComplete(): bool
    {
        return $this->findMissingSchemaReason() === null;
    }

    /**
     * Null when the table holds every column: the shared cache's complete verdict, else a probe whose complete
     * verdict is cached. A cache that fails never stops the probe.
     *
     * @param string[] $columnNames
     */
    protected function probeTableUnlessKnownComplete(string $tableName, array $columnNames): ?string
    {
        $cacheKey = null;
        try {
            $cacheKey = $this->buildCompleteVerdictCacheKey($tableName, $columnNames);
            if ($this->readCompleteVerdictFromCache($cacheKey)) {
                return null;
            }
        } catch (Throwable) {
            // no cache: probe
        }
        $missingTableReason = $this->probeTable($tableName, $columnNames);
        if ($missingTableReason === null && $cacheKey !== null) {
            try {
                $this->writeCompleteVerdictToCache($cacheKey);
            } catch (Throwable) {
                // the next process probes again
            }
        }
        return $missingTableReason;
    }

    /**
     * The cache key of a table's complete verdict: the database (driver, host, port, name), the table and the probed
     * columns, so a new column list of a later version is probed again
     *
     * @param string[] $columnNames
     */
    protected function buildCompleteVerdictCacheKey(string $tableName, array $columnNames): string
    {
        $connectionParameters = EntityManagerFactory::getInstance()->getConnection()->getParams();
        $databaseIdentity = implode('|', [
            (string)($connectionParameters['driver'] ?? ''),
            (string)($connectionParameters['host'] ?? ''),
            (string)($connectionParameters['port'] ?? ''),
            (string)($connectionParameters['dbname'] ?? ''),
        ]);
        return static::COMPLETE_VERDICT_CACHE_KEY_PREFIX . hash('sha256', $databaseIdentity . '|' . $tableName . '|' . implode(',', $columnNames));
    }

    /** Whether the shared cache holds the complete verdict (override point: another store) */
    protected function readCompleteVerdictFromCache(string $cacheKey): bool
    {
        return Cache::instance()->get($cacheKey) === true;
    }

    /** Stores the complete verdict in the shared cache (override point: another store) */
    protected function writeCompleteVerdictToCache(string $cacheKey): void
    {
        Cache::instance()->set($cacheKey, true, static::COMPLETE_VERDICT_CACHE_TTL_SECONDS);
    }

    /** Removes the complete verdict from the shared cache (override point: another store) */
    protected function deleteCompleteVerdictFromCache(string $cacheKey): void
    {
        Cache::instance()->delete($cacheKey);
    }

    /**
     * The new columns of the model's table that the database does not have yet; empty for a complete schema and for
     * every other model
     *
     * @return string[]
     */
    public function findMissingColumnsOfModel(string $modelClass): array
    {
        if ($this->findMissingSchemaReason() === null) {
            return [];
        }
        /** @var DoctrineModel $modelClass */
        return $this->missingColumnsByTableName[(string)$modelClass::getTableName()] ?? [];
    }

    /** Whether the field of the model is a new column the database does not have yet */
    public function isMissingColumnOfModel(string $modelClass, string $fieldName): bool
    {
        return in_array($fieldName, $this->findMissingColumnsOfModel($modelClass), true);
    }

    /**
     * Narrows the select of a query on the model to the columns the table has: the whole model becomes a partial
     * select without the missing columns, a partial select loses them. Nothing changes for a complete schema.
     */
    public function narrowSelectToStoredColumns(DoctrineQueryBuilder $queryBuilder, string $modelClass): void
    {
        $missingColumns = $this->findMissingColumnsOfModel($modelClass);
        if ($missingColumns === []) {
            return;
        }
        /** @var DoctrineModel $modelClass */
        $modelAlias = $modelClass::MODEL_ALIAS;
        $storedFieldNames = array_values(array_diff(
            EntityManagerFactory::getInstance()->getClassMetadata($modelClass)->getFieldNames(),
            $missingColumns
        ));
        $selectExpressions = [];
        foreach ($queryBuilder->getDQLPart('select') as $selectPart) {
            foreach (is_object($selectPart) && method_exists($selectPart, 'getParts') ? $selectPart->getParts() : [$selectPart] as $selectExpression) {
                $selectExpressions[] = (string)$selectExpression;
            }
        }
        $queryBuilder->resetDQLPart('select');
        $partialPattern = '/^partial\s+' . preg_quote($modelAlias, '/') . '\.\{(.*)\}$/s';
        foreach ($selectExpressions as $selectExpression) {
            if (trim($selectExpression) === $modelAlias) {
                $selectExpression = sprintf('partial %s.{%s}', $modelAlias, implode(', ', $storedFieldNames));
            } elseif (preg_match($partialPattern, trim($selectExpression), $partialMatch)) {
                $selectedFieldNames = array_diff(array_map('trim', explode(',', $partialMatch[1])), $missingColumns);
                $selectExpression = sprintf('partial %s.{%s}', $modelAlias, implode(', ', $selectedFieldNames));
            }
            $queryBuilder->addSelect($selectExpression);
        }
    }

    /** Leaves the missing columns out of a write: an uninitialised model field is not written */
    public function removeMissingColumnsFromModel(DoctrineModel $doctrineModel): void
    {
        foreach ($this->findMissingColumnsOfModel($doctrineModel::class) as $missingColumn) {
            unset($doctrineModel->$missingColumn);
        }
    }

    /**
     * Forgets what was probed, here and in the shared cache: the next question probes the database again (after a
     * schema change in the same process)
     */
    public function forgetProbedSchema(): void
    {
        foreach ($this->getProbedColumnsByTableName() as $tableName => $columnNames) {
            try {
                $this->deleteCompleteVerdictFromCache($this->buildCompleteVerdictCacheKey((string)$tableName, $columnNames));
            } catch (Throwable) {
                // nothing cached or no cache
            }
        }
        $this->isAddedSchemaComplete = false;
        $this->missingSchemaReason = null;
        $this->missingSchemaProbedAt = null;
        $this->missingColumnsByTableName = [];
    }

    /**
     * Null when the table holds every column; else what is missing. Only a missing table or column is an answer: every
     * other failure (no connection, no right) is thrown.
     *
     * @param string[] $columnNames
     */
    protected function probeTable(string $tableName, array $columnNames): ?string
    {
        $columnList = '`' . implode('`, `', $columnNames) . '`';
        try {
            EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative("SELECT $columnList FROM `$tableName` WHERE 1 = 0");
        } catch (TableNotFoundException) {
            return "table $tableName is missing";
        } catch (InvalidFieldNameException $missingColumn) {
            return "a column of $tableName is missing (" . implode(', ', $columnNames) . '): ' . mb_substr($missingColumn->getMessage(), 0, 160);
        }
        return null;
    }
}
