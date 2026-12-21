<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\WriteToolCalls;

use DDD\Domain\AI\Entities\Conversations\WriteToolCalls\AgentWriteToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Repo\DB\Conversations\WriteToolCalls\DBAgentWriteToolCallModel;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\AI\Services\Conversations\WriteToolCalls\AgentWriteToolCallsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Tests\Agents\Support\DatabaseTestCase;
use ReflectionMethod;

/**
 * The audit of writing tool calls on both engines: off by default (no row, no read of the table); on, a write, a
 * delete and a tool without a declared effect leave one row each with their outcome, a read leaves none, a call nobody
 * is authenticated for leaves none; an account reads the rows of its own calls only.
 */
class AgentWriteToolCallsDatabaseTest extends DatabaseTestCase
{
    protected const int OPERATOR_ACCOUNT_ID = 7;

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
    }

    public function testOffByDefaultNoRowIsWritten(): void
    {
        $this->authenticate(self::OPERATOR_ACCOUNT_ID);
        $this->recordCall('updateOrder', MCPToolResponse::success('saved'), null);
        self::assertSame(0, $this->countRows());
    }

    public function testWhenOnEveryWritingCallLeavesOneRowWithItsOutcome(): void
    {
        Config::overrideSettingForTest('AI.writeToolCallAudit.enabled', true);
        $this->authenticate(self::OPERATOR_ACCOUNT_ID);
        $this->recordCall('readOrder', MCPToolResponse::success('read'), null);
        $this->recordCall('updateOrder', MCPToolResponse::success('saved', ['applied' => false]), null);
        $this->recordCall('deleteOrder', null, \RuntimeException::class);
        $this->recordCall('touchOrder', MCPToolResponse::success('done'), null);
        self::assertSame(3, $this->countRows());

        /** @var AgentWriteToolCallsService $agentWriteToolCallsService */
        $agentWriteToolCallsService = DDDService::instance()->getService(AgentWriteToolCallsService::class);
        $updateCalls = $agentWriteToolCallsService->findCallsOfConversations([55], 'updateOrder', AgentWriteToolCall::OUTCOME_NO_CHANGE);
        self::assertCount(1, $updateCalls->getElements());
        self::assertSame('{"orderId":12}', $updateCalls->first()?->argumentsSummary);
        $deleteCalls = $agentWriteToolCallsService->findCallsOfConversations([55], 'deleteOrder', AgentWriteToolCall::OUTCOME_FAILED);
        self::assertSame(MCPToolEffect::DELETE, $deleteCalls->first()?->effect);
        self::assertSame(\RuntimeException::class, $deleteCalls->first()?->errorClass);
        self::assertCount(1, $agentWriteToolCallsService->findCallsOfConversations([55], 'touchOrder', AgentWriteToolCall::OUTCOME_APPLIED)->getElements());
    }

    public function testACallWithoutAnAccountLeavesNoRowAndAnAccountReadsItsOwnRows(): void
    {
        Config::overrideSettingForTest('AI.writeToolCallAudit.enabled', true);
        $this->recordCall('updateOrder', MCPToolResponse::success('saved'), null);
        self::assertSame(0, $this->countRows());
        $this->authenticate(self::OPERATOR_ACCOUNT_ID);
        $this->recordCall('updateOrder', MCPToolResponse::success('saved'), null);
        $this->authenticate(8);
        $this->recordCall('updateOrder', MCPToolResponse::success('saved'), null);
        self::assertSame(2, $this->countRows());
        /** @var AgentWriteToolCallsService $agentWriteToolCallsService */
        $agentWriteToolCallsService = DDDService::instance()->getService(AgentWriteToolCallsService::class);
        $readableCalls = $agentWriteToolCallsService->findAll();
        self::assertCount(1, $readableCalls?->getElements() ?? []);
        self::assertSame(8, $readableCalls?->first()?->accountId);
    }

    public function testAReaderOfTheWholeAuditReadsEveryRowWithoutReadingEveryAgentRow(): void
    {
        Config::overrideSettingForTest('AI.writeToolCallAudit.enabled', true);
        $this->authenticate(self::OPERATOR_ACCOUNT_ID);
        $this->recordCall('updateOrder', MCPToolResponse::success('saved'), null);
        $this->authenticate(8);
        $this->recordCall('updateOrder', MCPToolResponse::success('saved'), null);
        $this->replaceService(AgentAccountRightsService::class, new WriteToolCallAuditReaderRightsDouble([self::OPERATOR_ACCOUNT_ID]));
        /** @var AgentWriteToolCallsService $agentWriteToolCallsService */
        $agentWriteToolCallsService = DDDService::instance()->getService(AgentWriteToolCallsService::class);

        $this->authenticate(self::OPERATOR_ACCOUNT_ID);
        self::assertCount(2, $agentWriteToolCallsService->findAll()?->getElements() ?? []);
        $this->authenticate(8);
        $readableCalls = $agentWriteToolCallsService->findAll();
        self::assertCount(1, $readableCalls?->getElements() ?? []);
        self::assertSame(8, $readableCalls?->first()?->accountId);
    }

    protected function recordCall(string $toolName, ?MCPToolResponse $mcpToolResponse, ?string $exceptionClass): void
    {
        /** @var MCPToolExecutorService $mcpToolExecutorService */
        $mcpToolExecutorService = DDDService::instance()->getService(MCPToolExecutorService::class);
        $recordMethod = new ReflectionMethod($mcpToolExecutorService, 'recordWriteToolCallAuditRow');
        $recordMethod->invoke($mcpToolExecutorService, $toolName, ['orderId' => 12], [WriteToolCallAuditFixtureMCPPackage::class], 40, $mcpToolResponse, $exceptionClass, null);
        if ($mcpToolResponse !== null || $exceptionClass !== null) {
            $this->getDatabaseConnection()->executeStatement('UPDATE ' . $this->getSqlDialect()->quote(DBAgentWriteToolCallModel::getTableName()) . ' SET ' . $this->getSqlDialect()->quote('conversationId') . ' = 55');
        }
    }

    protected function authenticate(int $accountId): void
    {
        $account = new Account();
        $account->id = $accountId;
        AuthService::instance()->setAccount($account);
    }

    protected function countRows(): int
    {
        return (int)$this->getDatabaseConnection()->fetchOne('SELECT COUNT(*) FROM ' . $this->getSqlDialect()->quote(DBAgentWriteToolCallModel::getTableName()));
    }
}
