<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Memories;

use DDD\Domain\AI\Entities\Conversations\Memories\AgentEmbeddingRepairTarget;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemories;
use DDD\Domain\AI\Entities\Conversations\Memories\AgentMemory;
use DDD\Domain\AI\Repo\DB\Conversations\Memories\DBAgentMemoryModel;
use DDD\Domain\AI\Services\Conversations\Memories\AgentMemoryStoreService;
use DDD\Domain\AI\Services\Eval\AIConversationEvalPurgeService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Integration\Conversations\Embeddings\EmbeddingsRepairServiceWithRecordingEmbeddingCalls;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use DDD\Tests\Agents\Support\PackageTestDatabaseSchema;
use ReflectionProperty;

/**
 * Memory rows of a space whose author is unknown (`accountId` empty, as an application's older rows hold them) and a
 * memory table the application maps to another name (`Base.Repo.database.tableNames`), on both engines:
 *
 * - a space memory without an author is listed, searched, found as the duplicate of the same sentence, superseded and
 *   forgotten by an account that may use the space, and shown as a line without an author;
 * - with the table under another name every statement of the store (insert, edit, the raw closing and forgetting), the
 *   embedding repair's scan and write and the purge's column list address the mapped table: the name comes from the
 *   model everywhere, so the regenerated model of the application is all it takes.
 */
class AgentMemoriesWithoutAuthorAndMappedTableDatabaseTest extends DatabaseTestCase
{
    public const int ACCOUNT_ID = 711;

    public const int AGENT_SPACE_ID = 41;

    public const string MAPPED_TABLE_NAME = 'MappedAgentMemories';

    protected ?string $mappedTableName = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->insertRow(DBAccountModel::getTableName(), ['id' => self::ACCOUNT_ID, 'email' => 'memory-author@example.test']);
        $this->insertAgentSpaceRow(['id' => self::AGENT_SPACE_ID, 'accountId' => self::ACCOUNT_ID]);
        $account = Account::newInstance();
        $account->id = self::ACCOUNT_ID;
        AuthService::instance()->setAccount($account);
    }

    protected function onTearDown(): void
    {
        if ($this->mappedTableName !== null) {
            $this->renameMemoryTable($this->mappedTableName, (string)DBAgentMemoryModel::TABLE_NAME);
            $this->mapMemoryModelToTable((string)DBAgentMemoryModel::TABLE_NAME);
            $this->mappedTableName = null;
        }
    }

    public function testASpaceMemoryWithoutAuthorIsReadSearchedDedupedSupersededAndForgotten(): void
    {
        $authorlessMemoryId = $this->insertSpaceMemoryWithoutAuthor('the shop opens at seven');
        $secondAuthorlessMemoryId = $this->insertSpaceMemoryWithoutAuthor('deliveries come on Mondays');
        $agentMemoryStoreService = $this->getAgentMemoryStoreService();

        self::assertSame(
            ['deliveries come on Mondays', 'the shop opens at seven'],
            $this->collectContents($agentMemoryStoreService->findCurrentMemoriesForScope(self::ACCOUNT_ID, self::AGENT_SPACE_ID))
        );
        self::assertSame(['the shop opens at seven'], $this->collectContents($agentMemoryStoreService->findSimilarMemories('opens', self::ACCOUNT_ID, self::AGENT_SPACE_ID)));
        $authorlessMemory = $agentMemoryStoreService->find($authorlessMemoryId, false);
        self::assertInstanceOf(AgentMemory::class, $authorlessMemory);
        self::assertNull($authorlessMemory->accountId ?? null);
        self::assertStringContainsString('"the shop opens at seven"', $authorlessMemory->toLlmMarkdown(), 'shown without an author');
        self::assertSame(
            $authorlessMemoryId,
            (int)$agentMemoryStoreService->findCurrentDuplicateOfContent(self::ACCOUNT_ID, self::AGENT_SPACE_ID, 'The shop opens at seven')?->id
        );
        self::assertSame($authorlessMemoryId, (int)$this->storeSpaceMemory('the shop opens at seven')->id, 'the same sentence confirms the row');

        $successor = $this->storeSpaceMemory('the shop opens at eight');
        self::assertSame(1, $agentMemoryStoreService->closeValidityWindow($authorlessMemoryId, (int)$successor->id, new DateTime('now')));
        self::assertNotNull($agentMemoryStoreService->invalidateMemory($secondAuthorlessMemoryId));
        self::assertSame(
            ['the shop opens at eight'],
            $this->collectContents($agentMemoryStoreService->findCurrentMemoriesForScope(self::ACCOUNT_ID, self::AGENT_SPACE_ID))
        );
    }

    public function testEveryStatementOfTheStoreTheRepairAndThePurgeAddressesAMappedTable(): void
    {
        $this->mapMemoryTable(self::MAPPED_TABLE_NAME);
        $agentMemoryStoreService = $this->getAgentMemoryStoreService();

        $storedMemory = $this->storeSpaceMemory('the shop opens at seven');
        $storedMemory->applyEdit('the shop opens at half past seven', null);
        $editedMemory = $agentMemoryStoreService->persistMemory($storedMemory);
        $successor = $this->storeSpaceMemory('the shop opens at eight');
        self::assertSame(1, $agentMemoryStoreService->closeValidityWindow((int)$editedMemory->id, (int)$successor->id, new DateTime('now')));
        $authorlessMemoryId = $this->insertSpaceMemoryWithoutAuthor('deliveries come on Mondays');
        self::assertNotNull($agentMemoryStoreService->invalidateMemory($authorlessMemoryId));
        self::assertSame(
            ['the shop opens at eight'],
            $this->collectContents($agentMemoryStoreService->findCurrentMemoriesForScope(self::ACCOUNT_ID, self::AGENT_SPACE_ID))
        );
        self::assertSame(3, (int)$this->getDatabaseConnection()->fetchOne('SELECT COUNT(*) FROM ' . $this->getSqlDialect()->quote(self::MAPPED_TABLE_NAME)));

        $memoryRepairTarget = $agentMemoryStoreService->getEmbeddingRepairTargets()->first();
        self::assertInstanceOf(AgentEmbeddingRepairTarget::class, $memoryRepairTarget);
        self::assertSame(self::MAPPED_TABLE_NAME, $memoryRepairTarget->getTableName());
        $repairService = new EmbeddingsRepairServiceWithRecordingEmbeddingCalls();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $zeroVectorRows = $repairService->findZeroVectorRowsOfIdWindow($memoryRepairTarget, 0, PHP_INT_MAX);
            self::assertCount(3, $zeroVectorRows, 'no embedding provider in the test: every row holds the zero vector');
            $repairService->writeVectorOfRowIfStillZero(
                $memoryRepairTarget,
                (int)$successor->id,
                EmbeddingsRepairServiceWithRecordingEmbeddingCalls::buildVectorOfOneValue(0.5)
            );
            self::assertCount(2, $repairService->findZeroVectorRowsOfIdWindow($memoryRepairTarget, 0, PHP_INT_MAX));
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }

        /** @var AIConversationEvalPurgeService $aIConversationEvalPurgeService */
        $aIConversationEvalPurgeService = DDDService::instance()->getService(AIConversationEvalPurgeService::class);
        self::assertArrayHasKey(self::MAPPED_TABLE_NAME . '.sourceMessageId', $aIConversationEvalPurgeService->getColumnsNotPurged());
    }

    /**
     * What an application's regenerated model gives after a `tableNames` entry: the table under the new name, the ORM
     * mapping and {@see DoctrineModel::getTableName()} naming it. A fresh entity manager, so no statement built for the
     * old name is reused.
     */
    protected function mapMemoryTable(string $tableName): void
    {
        $this->renameMemoryTable((string)DBAgentMemoryModel::getTableName(), $tableName);
        $this->mappedTableName = $tableName;
        $this->mapMemoryModelToTable($tableName);
    }

    protected function mapMemoryModelToTable(string $tableName): void
    {
        EntityManagerFactory::closeScope(EntityManagerFactory::SCOPE_DEFAULT);
        $entityManager = EntityManagerFactory::getInstance();
        $entityManager->getClassMetadata(DBAgentMemoryModel::class)->setPrimaryTable(['name' => $tableName]);
        $entityManager->getConfiguration()->getQueryCache()?->clear();
        $tableNameCacheProperty = new ReflectionProperty(DoctrineModel::class, 'tableNameCache');
        $tableNameCache = (array)$tableNameCacheProperty->getValue();
        $tableNameCache[DBAgentMemoryModel::class] = $tableName;
        $tableNameCacheProperty->setValue(null, $tableNameCache);
    }

    protected function renameMemoryTable(string $fromTableName, string $toTableName): void
    {
        $sqlDialect = $this->getSqlDialect();
        $this->getDatabaseConnection()->executeStatement('ALTER TABLE ' . $sqlDialect->quote($fromTableName) . ' RENAME TO ' . $sqlDialect->quote($toTableName));
        PackageTestDatabaseSchema::recreateOnNextUse();
    }

    protected function insertSpaceMemoryWithoutAuthor(string $content): int
    {
        $this->insertRow((string)DBAgentMemoryModel::getTableName(), [
            'accountId' => null,
            'agentSpaceId' => self::AGENT_SPACE_ID,
            'memoryType' => AgentMemory::MEMORY_TYPE_FACT,
            'subject' => AgentMemory::SUBJECT_BUSINESS,
            'content' => $content,
            'source' => AgentMemory::SOURCE_USER_STATED,
            'contentHash' => AgentMemory::hashForContent($content),
            'scopeKey' => AgentMemory::SCOPE_KEY_PREFIX_AGENT_SPACE . self::AGENT_SPACE_ID,
            'validFrom' => '2026-01-01 00:00:00',
        ]);
        return (int)$this->getDatabaseConnection()->fetchOne(
            'SELECT MAX(' . $this->getSqlDialect()->quote('id') . ') FROM ' . $this->getSqlDialect()->quote((string)DBAgentMemoryModel::getTableName())
        );
    }

    protected function storeSpaceMemory(string $content): AgentMemory
    {
        $agentMemory = AgentMemory::buildStated($content, AgentMemory::MEMORY_TYPE_FACT, null);
        $agentMemory->anchorToScope(self::ACCOUNT_ID, self::AGENT_SPACE_ID);
        return $this->getAgentMemoryStoreService()->persistMemory($agentMemory);
    }

    /**
     * @return string[]
     */
    protected function collectContents(AgentMemories $agentMemories): array
    {
        $contents = [];
        foreach ($agentMemories->getElements() as $agentMemory) {
            $contents[] = $agentMemory->content;
        }
        return $contents;
    }

    protected function getAgentMemoryStoreService(): AgentMemoryStoreService
    {
        /** @var AgentMemoryStoreService $agentMemoryStoreService */
        $agentMemoryStoreService = DDDService::instance()->getService(AgentMemoryStoreService::class);
        return $agentMemoryStoreService;
    }
}
