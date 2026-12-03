<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\WorkedSubjects;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Common\Repo\DB\Accounts\DBAccountModel;
use DDD\Domain\AI\Entities\MCPPackages\MCPServerProvidedInput;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use RuntimeException;

/** @internal the executor writes one row, then times out */
class WorkedSubjectsDatabaseTestExecutor extends MCPToolExecutorService
{
    public function __construct()
    {
    }

    public function execute(string $toolName, ?array $arguments, array $packageClasses, ?array $logContext = null, ?MCPServerProvidedInput $serverProvidedInput = null): ToolResult
    {
        if ($serverProvidedInput instanceof AgentToolCallProvenance) {
            $serverProvidedInput->toolPackageClass = WorkedSubjectsDatabaseTestPackage::class;
        }
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $dialect = EntityManagerFactory::getDialect();
        $connection->executeStatement(
            'UPDATE ' . $dialect->quote(DBAccountModel::getTableName()) . ' SET ' . $dialect->quote('email') . ' = ? WHERE id = ?',
            ['newsletter@example.test', 12]
        );
        throw new RuntimeException('timeout after the third reply');
    }
}
