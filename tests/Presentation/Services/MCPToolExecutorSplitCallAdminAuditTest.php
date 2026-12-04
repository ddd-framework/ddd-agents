<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeAdminAudienceMCPPackage;
use DDD\Tests\Agents\Presentation\Services\Probes\SplitCallAuditRecordingToolExecutor;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionProperty;

/**
 * The admin audit of a call split into gates and body (a background tool call, `tool.call`): exactly one row per call,
 * written by the half that ends it — the refusal of the gates, the body that ran (in the worker), or the release of a
 * pass whose body never ran.
 */
class MCPToolExecutorSplitCallAdminAuditTest extends UnitTestCase
{
    public const string TOOL_NAME = 'probeListAccountsOfThePlatform';

    protected ?Account $accountBeforeTest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBeforeTest = AuthService::instance()->getAccount();
        $account = new Account();
        $account->id = 7;
        (new ReflectionProperty(AuthService::class, 'account'))->setValue(null, $account);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(AuthService::class, 'account'))->setValue(null, $this->accountBeforeTest);
        parent::tearDown();
    }

    public function testAPassWritesNoRowAndTheBodyThatRanWritesOne(): void
    {
        $executor = new SplitCallAuditRecordingToolExecutor();

        $mCPToolGateOutcome = $executor->passGatesOfToolCall(self::TOOL_NAME, [], [ProbeAdminAudienceMCPPackage::class], null, $this->buildProvenance());
        self::assertFalse($mCPToolGateOutcome->isRefused());
        self::assertSame([], $executor->auditRows, 'the gates passed: the call is not ended yet');

        // the worker's executor is another instance
        $workerExecutor = new SplitCallAuditRecordingToolExecutor();
        $workerExecutor->executeWithGatePass(self::TOOL_NAME, [], [ProbeAdminAudienceMCPPackage::class], null, $this->buildProvenance(), $mCPToolGateOutcome->gatePass);

        self::assertSame([['toolName' => self::TOOL_NAME, 'text' => 'accounts', 'exceptionClass' => null]], $workerExecutor->auditRows);
    }

    public function testARefusalOfTheGatesWritesItsOneRow(): void
    {
        $executor = new SplitCallAuditRecordingToolExecutor();
        $executor->callerIsAdminWithAccessToAllResources = false;

        $mCPToolGateOutcome = $executor->passGatesOfToolCall(self::TOOL_NAME, [], [ProbeAdminAudienceMCPPackage::class], null, $this->buildProvenance());

        self::assertTrue($mCPToolGateOutcome->isRefused());
        self::assertCount(1, $executor->auditRows);
        self::assertStringStartsWith("Tool '" . self::TOOL_NAME . "' was NOT executed: it belongs to the admin audience", (string)$executor->auditRows[0]['text']);
    }

    public function testAPassWhoseBodyNeverRanWritesItsOneRowOnTheRelease(): void
    {
        $executor = new SplitCallAuditRecordingToolExecutor();
        $mCPToolGateOutcome = $executor->passGatesOfToolCall(self::TOOL_NAME, [], [ProbeAdminAudienceMCPPackage::class], null, $this->buildProvenance());

        $executor->releaseGatePassOfCallThatDidNotRun($mCPToolGateOutcome->gatePass, self::TOOL_NAME);

        self::assertSame([[
            'toolName' => self::TOOL_NAME,
            'text' => sprintf(MCPToolExecutorService::BACKGROUND_CALL_NEVER_RAN_TEXT, self::TOOL_NAME),
            'exceptionClass' => null,
        ]], $executor->auditRows);
    }

    protected function buildProvenance(): AgentToolCallProvenance
    {
        return new AgentToolCallProvenance(toolName: self::TOOL_NAME);
    }
}
