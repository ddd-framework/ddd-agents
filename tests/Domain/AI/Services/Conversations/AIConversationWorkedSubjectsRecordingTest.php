<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallEffect;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallRecordChange;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallRecordChanges;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubject;
use DDD\Domain\AI\Entities\Conversations\Subjects\AIConversationSubjects;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Services\Conversations\AIConversationWorkedSubjectsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The rules of the worked records: which calls bind which records, without a database (the collection and the stamp;
 * the upsert is the dialect's). A read never binds, an error binds only when held or after a write, a direct call only
 * as the owner's click on a stored step, the cap counts what it cut, an owned row binds its owners before and after.
 */
class AIConversationWorkedSubjectsRecordingTest extends UnitTestCase
{
    protected function buildCall(string $toolName, array $arguments, string $effect): ToolCall
    {
        $toolCall = new ToolCall();
        $toolCall->name = $toolName;
        $toolCall->toolCallId = 'call_' . $toolName;
        $toolCall->arguments = $arguments;
        $toolCall->effect = ToolCallEffect::fromMcpToolEffect(new MCPToolEffect($effect));
        return $toolCall;
    }

    protected function buildProvenance(): AgentToolCallProvenance
    {
        $agentToolCallProvenance = new AgentToolCallProvenance(conversationId: 501, rootConversationId: 500);
        $agentToolCallProvenance->toolPackageClass = WorkedSubjectsRecordingTestPackage::class;
        return $agentToolCallProvenance;
    }

    /** @return string[] */
    protected function describe(AIConversationSubjects $aIConversationSubjects): array
    {
        $descriptions = [];
        foreach ($aIConversationSubjects->getElements() as $aIConversationSubject) {
            $descriptions[] = $aIConversationSubject->describe();
        }
        return $descriptions;
    }

    public function testArgumentsBindTheirRecordsAndIdsAreRead(): void
    {
        self::assertSame([12, 13], AIConversationWorkedSubjectsService::readSubjectIdsOfArgument([12, '#13', '12', 0, -4, 'x', 13.0]));
        self::assertSame([], AIConversationWorkedSubjectsService::readSubjectIdsOfArgument(null));
        $service = new AIConversationWorkedSubjectsService();
        $toolCall = $this->buildCall('replyToCases', ['caseIds' => [41, '42'], 'customerId' => 9], MCPToolEffect::WRITE);
        $subjects = $service->collectWorkedSubjectsOfToolCall($toolCall, new ToolResult('ok'), $this->buildProvenance());
        self::assertSame([WorkedSubjectsTestCase::class . '#41', WorkedSubjectsTestCase::class . '#42', WorkedSubjectsTestCustomer::class . '#9'], $this->describe($subjects));
    }

    public function testAReadNeverBindsNotEvenThroughTheReport(): void
    {
        $service = new AIConversationWorkedSubjectsService();
        $agentToolCallProvenance = $this->buildProvenance();
        $agentToolCallProvenance->addWorkedSubject(AIConversationSubject::of(WorkedSubjectsTestCustomer::class, 9));
        $toolCall = $this->buildCall('listCases', ['caseIds' => [41]], MCPToolEffect::READ);
        self::assertTrue($service->collectWorkedSubjectsOfToolCall($toolCall, new ToolResult('ok'), $agentToolCallProvenance)->isEmpty());
    }

    public function testAnErrorBindsNothingUnlessHeldOrAfterAWrite(): void
    {
        $service = new AIConversationWorkedSubjectsService();
        $toolCall = $this->buildCall('replyToCases', ['caseIds' => [41]], MCPToolEffect::WRITE);
        self::assertTrue($service->collectWorkedSubjectsOfToolCall($toolCall, new ToolResult('refused', true), $this->buildProvenance())->isEmpty(), 'an invented id binds nothing');
        self::assertTrue($service->collectWorkedSubjectsOfToolCall($toolCall, null, $this->buildProvenance())->isEmpty(), 'a throw without a write binds nothing');

        $heldProvenance = $this->buildProvenance();
        $heldProvenance->isWriteHeldForOwnerConsent = true;
        self::assertSame([WorkedSubjectsTestCase::class . '#41'], $this->describe($service->collectWorkedSubjectsOfToolCall($toolCall, new ToolResult('held', true), $heldProvenance)), 'a held write is a try');
        self::assertTrue(AIConversationWorkedSubjectsService::isHeldCall($heldProvenance));

        // a collective action cut off after 3 of 20: what it wrote binds
        $toolCall->recordChanges = new ToolCallRecordChanges();
        $recordChange = ToolCallRecordChange::forRecord(ToolCallRecordChange::OPERATION_CREATED, 'CaseMessages', 77);
        $toolCall->recordChanges->add($recordChange);
        self::assertSame([WorkedSubjectsTestCase::class . '#41'], $this->describe($service->collectWorkedSubjectsOfToolCall($toolCall, null, $this->buildProvenance())));
        self::assertSame([WorkedSubjectsTestCase::class . '#41'], $this->describe($service->collectWorkedSubjectsOfToolCall($toolCall, new ToolResult('timeout', true), $this->buildProvenance())));
    }

    public function testADirectCallBindsOnlyAsTheOwnersClickOnAStoredStep(): void
    {
        $service = new AIConversationWorkedSubjectsService();
        $toolCall = $this->buildCall('replyToCases', ['caseIds' => [41]], MCPToolEffect::WRITE);
        $directProvenance = AgentToolCallProvenance::forDirectCallWithoutAgent();
        $directProvenance->toolPackageClass = WorkedSubjectsRecordingTestPackage::class;
        self::assertTrue($service->collectWorkedSubjectsOfToolCall($toolCall, new ToolResult('ok'), $directProvenance)->isEmpty(), 'the HTTP-MCP route and a console call bind nothing');
        $directProvenance->stepConfirmationId = 5;
        $directProvenance->conversationId = 501;
        self::assertSame([WorkedSubjectsTestCase::class . '#41'], $this->describe($service->collectWorkedSubjectsOfToolCall($toolCall, new ToolResult('ok'), $directProvenance)), 'the click on the stored step is the change');
    }

    public function testTheCapCutsAndCountsTheRestOnTheCall(): void
    {
        $service = new AIConversationWorkedSubjectsService();
        $caseIds = range(1, AIConversationWorkedSubjectsService::MAX_SUBJECTS_PER_CALL + 7);
        $toolCall = $this->buildCall('replyToCases', ['caseIds' => $caseIds], MCPToolEffect::WRITE);
        $subjects = $service->collectWorkedSubjectsOfToolCall($toolCall, new ToolResult('ok'), $this->buildProvenance());
        self::assertSame(AIConversationWorkedSubjectsService::MAX_SUBJECTS_PER_CALL, $subjects->count());
        self::assertSame(7, $toolCall->workedSubjectsOmittedCount);
    }

    public function testThePreReadOfOwnedRowsCountsTheRowsBeyondTheCap(): void
    {
        $service = new WorkedSubjectsRecordingTestService();
        $toolCall = $this->buildCall('moveOrder', ['orderId' => range(1, AIConversationWorkedSubjectsService::MAX_SUBJECTS_PER_CALL + 5)], MCPToolEffect::WRITE);
        $agentToolCallProvenance = $this->buildProvenance();
        $service->readOwningSubjectsBeforeCall($toolCall, $agentToolCallProvenance);
        self::assertSame(AIConversationWorkedSubjectsService::MAX_SUBJECTS_PER_CALL, $agentToolCallProvenance->ownedRecordsOfCall?->count());
        self::assertSame(5, $agentToolCallProvenance->ownedRecordsOmittedCount);
        $service->collectWorkedSubjectsOfToolCall($toolCall, new ToolResult('ok'), $agentToolCallProvenance);
        self::assertSame(5, $toolCall->workedSubjectsOmittedCount, 'the rows not read are counted on the call, never dropped silently');
    }

    public function testAnOwnedRowBindsItsOwnersBeforeAndAfterTheCallButNotAfterADelete(): void
    {
        $service = new WorkedSubjectsRecordingTestService();
        $service->ownersByCall = [
            [AIConversationSubject::of(WorkedSubjectsTestCustomer::class, 9), AIConversationSubject::of(WorkedSubjectsTestGroup::class, 3)],
            [AIConversationSubject::of(WorkedSubjectsTestCustomer::class, 10)],
        ];
        $toolCall = $this->buildCall('moveOrder', ['orderId' => 700], MCPToolEffect::WRITE);
        $agentToolCallProvenance = $this->buildProvenance();
        $service->readOwningSubjectsBeforeCall($toolCall, $agentToolCallProvenance);
        self::assertSame([WorkedSubjectsTestOrder::class . '#700'], $this->describe($agentToolCallProvenance->ownedRecordsOfCall));
        $subjects = $service->collectWorkedSubjectsOfToolCall($toolCall, new ToolResult('ok'), $agentToolCallProvenance);
        self::assertSame([WorkedSubjectsTestCustomer::class . '#9', WorkedSubjectsTestGroup::class . '#3', WorkedSubjectsTestCustomer::class . '#10'], $this->describe($subjects), 'the owner the row moved to binds too');
        self::assertSame([true, false], $service->registryCacheByRead, 'the read after the call bypasses the registry cache');

        $deletingService = new WorkedSubjectsRecordingTestService();
        $deletingService->ownersByCall = [[AIConversationSubject::of(WorkedSubjectsTestCustomer::class, 9)], [AIConversationSubject::of(WorkedSubjectsTestCustomer::class, 99)]];
        $deleteCall = $this->buildCall('cancelOrder', ['orderId' => 700], MCPToolEffect::DELETE);
        $deleteProvenance = $this->buildProvenance();
        $deletingService->readOwningSubjectsBeforeCall($deleteCall, $deleteProvenance);
        self::assertSame([WorkedSubjectsTestCustomer::class . '#9'], $this->describe($deletingService->collectWorkedSubjectsOfToolCall($deleteCall, new ToolResult('ok'), $deleteProvenance)), 'a DELETE binds the owners read before it, nothing after');

        $failingService = new WorkedSubjectsRecordingTestService();
        $failingService->ownersByCall = [[AIConversationSubject::of(WorkedSubjectsTestCustomer::class, 9)]];
        $failingProvenance = $this->buildProvenance();
        $failingService->readOwningSubjectsBeforeCall($toolCall, $failingProvenance);
        self::assertTrue($failingService->collectWorkedSubjectsOfToolCall($toolCall, new ToolResult('no', true), $failingProvenance)->isEmpty(), 'owners bind only on success');
    }
}
