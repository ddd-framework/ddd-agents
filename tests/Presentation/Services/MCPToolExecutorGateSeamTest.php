<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolGatePass;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeReadAndWriteMCPPackage;
use DDD\Tests\Agents\Presentation\Services\Probes\WriteLockedToolExecutor;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionProperty;

/**
 * The two halves of one tool call ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService::passGatesOfToolCall()},
 * {@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService::executeWithGatePass()}) answer as the whole call: a
 * refusal of a gate is the same refusal and runs no body; a pass names the package the tool resolved to and runs the
 * body only in the second half, once, with the same result; a pass read back from its stored form runs the same way.
 */
class MCPToolExecutorGateSeamTest extends UnitTestCase
{
    protected ?Account $accountBeforeTest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBeforeTest = AuthService::instance()->getAccount();
        // the agent path runs in an account context: the envelope of the call is the account's
        $account = new Account();
        $account->id = 7;
        (new ReflectionProperty(AuthService::class, 'account'))->setValue(null, $account);
        ProbeReadAndWriteMCPPackage::forgetRuns();
    }

    protected function tearDown(): void
    {
        ProbeReadAndWriteMCPPackage::forgetRuns();
        (new ReflectionProperty(AuthService::class, 'account'))->setValue(null, $this->accountBeforeTest);
        parent::tearDown();
    }

    public function testARefusalOfTheGatesIsTheSameRefusalAndRunsNoBody(): void
    {
        $wholeCallResult = $this->createExecutor(true)->execute('probeWriteNoteUnderWriteLock', [], [ProbeReadAndWriteMCPPackage::class]);

        $mCPToolGateOutcome = $this->createExecutor(true)->passGatesOfToolCall('probeWriteNoteUnderWriteLock', [], [ProbeReadAndWriteMCPPackage::class], null, $this->buildProvenance());

        self::assertTrue($mCPToolGateOutcome->isRefused());
        self::assertNull($mCPToolGateOutcome->gatePass);
        self::assertTrue($mCPToolGateOutcome->refusal->isError);
        self::assertSame($wholeCallResult->content, $mCPToolGateOutcome->refusal->content);
        self::assertSame($wholeCallResult->isError, $mCPToolGateOutcome->refusal->isError);
        self::assertSame([], ProbeReadAndWriteMCPPackage::$toolNamesOfRuns);
    }

    public function testAPassRunsTheBodyOnlyInTheSecondHalfWithTheResultOfTheWholeCall(): void
    {
        $wholeCallResult = $this->createExecutor(false)->execute('probeReadNoteUnderWriteLock', [], [ProbeReadAndWriteMCPPackage::class]);
        ProbeReadAndWriteMCPPackage::forgetRuns();
        $executor = $this->createExecutor(false);

        $mCPToolGateOutcome = $executor->passGatesOfToolCall('probeReadNoteUnderWriteLock', [], [ProbeReadAndWriteMCPPackage::class], null, $this->buildProvenance());
        self::assertFalse($mCPToolGateOutcome->isRefused());
        self::assertSame(ProbeReadAndWriteMCPPackage::class, $mCPToolGateOutcome->gatePass->toolPackageClass);
        self::assertSame([], ProbeReadAndWriteMCPPackage::$toolNamesOfRuns, 'the gates run no body');

        $toolResult = $executor->executeWithGatePass('probeReadNoteUnderWriteLock', [], [ProbeReadAndWriteMCPPackage::class], null, $this->buildProvenance(), $mCPToolGateOutcome->gatePass);

        self::assertFalse($toolResult->isError);
        self::assertSame($wholeCallResult->content, $toolResult->content);
        self::assertSame(['probeReadNoteUnderWriteLock'], ProbeReadAndWriteMCPPackage::$toolNamesOfRuns);
    }

    public function testAPassReadBackFromItsStoredFormRunsTheSameBody(): void
    {
        $mCPToolGateOutcome = $this->createExecutor(false)->passGatesOfToolCall('probeReadNoteUnderWriteLock', [], [ProbeReadAndWriteMCPPackage::class], null, $this->buildProvenance());
        $storedPass = new MCPToolGatePass();
        $storedForm = json_decode((string)json_encode($mCPToolGateOutcome->gatePass->toObject(true, true)));
        $storedPass->setPropertiesFromObject($storedForm);

        $toolResult = $this->createExecutor(false)->executeWithGatePass('probeReadNoteUnderWriteLock', [], [ProbeReadAndWriteMCPPackage::class], null, $this->buildProvenance(), $storedPass);

        self::assertFalse($toolResult->isError);
        self::assertSame(['probeReadNoteUnderWriteLock'], ProbeReadAndWriteMCPPackage::$toolNamesOfRuns);
        self::assertFalse($storedPass->holdsUntrustedReadConsentReservation());
    }

    protected function createExecutor(bool $writeLockActive): WriteLockedToolExecutor
    {
        $executor = new WriteLockedToolExecutor();
        $executor->writeLockActive = $writeLockActive;
        $executor->answersWithStubbedTargetAgentSpace = true;
        return $executor;
    }

    protected function buildProvenance(): AgentToolCallProvenance
    {
        return new AgentToolCallProvenance(toolName: 'probeReadNoteUnderWriteLock');
    }
}
