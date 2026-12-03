<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsMailMCPPackage;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Tests\Agents\Domain\AI\Services\Mandates\AgentMandatesServiceScheduleStepTest;
use DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes\MandatesServiceWithScriptedRunDouble;
use DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes\ScheduleApprovalsServiceWithStoredRowsDouble;
use DDD\Tests\Agents\Presentation\Services\Probes\ManagedRunGateToolExecutor;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeManagedRunGateMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The gate of an owner-absent run of a managed schedule for writes without a gate of their own
 * ({@see MCPToolExecutorService::refuseUngatedWriteInManagedRun()}): under an approved order such a WRITE or DELETE is
 * refused; reads, workspace calls, memory writes, the internal writes a tool names with MCPToolAllowedInManagedRun and
 * the tools whose own gate the order decides (mandate, consent step, connection step) pass on to that gate. A legacy
 * schedule, a run a person wrote into, a call outside a schedule, the harness's own calls and the owner's click on a
 * stored step keep the rules they had.
 */
class MCPToolExecutorManagedRunWriteGateTest extends UnitTestCase
{
    protected const int SCHEDULE_ID = 501;

    protected const int ORDER_ID = 700;

    protected const int RUN_CONVERSATION_ID = 900;

    protected ScheduleApprovalsServiceWithStoredRowsDouble $approvalsService;

    protected MandatesServiceWithScriptedRunDouble $mandatesService;

    protected ManagedRunGateToolExecutor $executor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->approvalsService = new ScheduleApprovalsServiceWithStoredRowsDouble();
        $this->mandatesService = new MandatesServiceWithScriptedRunDouble($this->approvalsService);
        $this->mandatesService->fixtureSchedule = AgentMandatesServiceScheduleStepTest::buildManagedSchedule();
        $this->mandatesService->fixtureRootConversation = static::buildRunConversation(self::ORDER_ID);
        $this->approvalsService->activeOrderByScheduleId[self::SCHEDULE_ID] = AgentMandatesServiceScheduleStepTest::buildOrderRow(self::ORDER_ID, $this->mandatesService->fixtureSchedule);
        $this->approvalsService->permissionRowsByOrderId[self::ORDER_ID] = [];
        $this->executor = new ManagedRunGateToolExecutor($this->mandatesService);
    }

    public function testAWriteOrRemovalWithoutAGateIsRefusedUnderAnApprovedOrder(): void
    {
        foreach (['probeChangeCustomerData', 'probeRemoveRecord', 'probeWithoutEffect'] as $toolName) {
            $refusal = $this->gate($toolName, static::buildProvenanceOfTheRun());

            self::assertNotNull($refusal, $toolName . ' runs unchecked in a managed run');
            self::assertTrue($refusal->isFinalRefusal(), $toolName);
            self::assertStringContainsString('NOT DONE', $refusal->content[0]['text']);
            self::assertStringContainsString('a person must decide', $refusal->content[0]['text']);
        }
    }

    public function testReadsWorkspaceMemoryAndAllowedInternalWritesRun(): void
    {
        foreach (['probeReadRecord', 'probeRunWorkspaceCommand', 'probeRemember', 'probeWriteInternalNote'] as $toolName) {
            self::assertNull($this->gate($toolName, static::buildProvenanceOfTheRun()), $toolName);
        }
    }

    public function testAToolWithItsOwnGateIsLeftToThatGate(): void
    {
        self::assertNull($this->gate('probeSendAfterConsent', static::buildProvenanceOfTheRun()), 'the consent step asks the order');
        self::assertNull($this->gate('probeActUnderMandate', static::buildProvenanceOfTheRun()), 'the mandate gate asks the order');
        self::assertFalse(
            MCPToolExecutorService::isUngatedWriteForManagedRun(
                new ReflectionClass(AgentConnectionsMailMCPPackage::class),
                new ReflectionMethod(AgentConnectionsMailMCPPackage::class, 'sendMail')
            ),
            'a write of a connected service is a connection step the order\'s connection rows decide'
        );
    }

    public function testARunWhoseOrderEndedIsRefusedToo(): void
    {
        unset($this->approvalsService->activeOrderByScheduleId[self::SCHEDULE_ID]);

        self::assertNotNull($this->gate('probeChangeCustomerData', static::buildProvenanceOfTheRun()));
    }

    public function testEveryCallOutsideAnApprovedOrderKeepsItsRules(): void
    {
        $this->mandatesService->fixtureSchedule->requiresApprovedOrder = false;
        self::assertNull($this->gate('probeChangeCustomerData', static::buildProvenanceOfTheRun()), 'a legacy schedule');
        $this->mandatesService->fixtureSchedule->requiresApprovedOrder = true;

        $chatCall = new AgentToolCallProvenance(sourceUserMessage: new AIConversationMessage(), conversationId: 77, rootConversationId: 77, toolName: 'probeChangeCustomerData');
        self::assertNull($this->gate('probeChangeCustomerData', $chatCall), 'a chat call');
        self::assertNull($this->gate('probeChangeCustomerData', null), 'no agent call');

        $harnessCall = static::buildProvenanceOfTheRun();
        $harnessCall->isEvalHarnessCall = true;
        self::assertNull($this->gate('probeChangeCustomerData', $harnessCall), 'the harness\'s own call');

        $clickedStep = static::buildProvenanceOfTheRun();
        $clickedStep->stepConfirmationId = 41;
        $clickedStep->isDirectCallWithoutAgent = true;
        self::assertNull($this->gate('probeChangeCustomerData', $clickedStep), 'the owner clicked exactly this step');
    }

    public function testATurnAPersonStartedInTheRunKeepsItsRules(): void
    {
        $this->mandatesService->fixtureOwnerRowsUpToTheTurn = 2;

        self::assertNull($this->gate('probeChangeCustomerData', static::buildProvenanceOfTheRun()));
    }

    protected function gate(string $toolName, ?AgentToolCallProvenance $provenance): ?MCPToolResponse
    {
        $method = new ReflectionMethod(MCPToolExecutorService::class, 'refuseUngatedWriteInManagedRun');
        return $method->invoke(
            $this->executor,
            $toolName,
            new ReflectionClass(ProbeManagedRunGateMCPPackage::class),
            new ReflectionMethod(ProbeManagedRunGateMCPPackage::class, $toolName),
            $provenance
        );
    }

    protected static function buildProvenanceOfTheRun(): AgentToolCallProvenance
    {
        $seed = new AIConversationMessage();
        $seed->indexInConversation = 0;
        return new AgentToolCallProvenance(
            sourceUserMessage: $seed,
            conversationId: self::RUN_CONVERSATION_ID,
            rootConversationId: self::RUN_CONVERSATION_ID,
            scheduleId: self::SCHEDULE_ID,
            toolName: 'probeChangeCustomerData'
        );
    }

    protected static function buildRunConversation(?int $stampedOrderMandateId): AIConversation
    {
        $runConversation = new AIConversation();
        $runConversation->id = self::RUN_CONVERSATION_ID;
        $runConversation->scheduleId = self::SCHEDULE_ID;
        $runConversation->runSettings = RunSettings::newInstance();
        $runConversation->runSettings->orderMandateId = $stampedOrderMandateId;
        return $runConversation;
    }
}
