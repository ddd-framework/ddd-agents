<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContact;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionProviderCall;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Exceptions\Conversations\OwnerConsentMissingException;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\Connections\EvalWriteGateAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\Connections\ProviderMapAgentConnectionAdaptersService;
use DDD\Tests\Agents\Support\Connections\RecordingRealProviderAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The eval block of a write to a real account sits at the outward call: in an eval run without `allowExternalWrites`
 * a FAKE connection runs the whole step (shown, confirmed, written); a real connection's step is shown and stored, and
 * on the owner's yes — or under a rule that covers it, or as a saved draft — it is refused right before the provider is
 * called, which then saw no write. A case that allows the tool writes; outside an eval run nothing changes.
 */
class AgentConnectionEvalExternalWriteBlockTest extends UnitTestCase
{
    protected const int CONVERSATION_ID = 7100;

    protected RecordingRealProviderAgentConnectionAdapter $realProviderAdapter;

    protected EvalWriteGateAgentConnectionOperationsService $operationsService;

    protected function setUp(): void
    {
        parent::setUp();
        FakeAgentConnectionAdapter::seed([]);
        $this->realProviderAdapter = new RecordingRealProviderAgentConnectionAdapter();
        $this->operationsService = new EvalWriteGateAgentConnectionOperationsService(new ProviderMapAgentConnectionAdaptersService([
            AgentConnection::PROVIDER_FAKE => new FakeAgentConnectionAdapter(),
            RecordingRealProviderAgentConnectionAdapter::PROVIDER => $this->realProviderAdapter,
        ]));
    }

    protected function tearDown(): void
    {
        FakeAgentConnectionAdapter::reset();
        parent::tearDown();
    }

    public function testAFakeConnectionRunsTheWholeStepInAnEvalWithoutAllowExternalWrites(): void
    {
        $callProvenance = static::buildCallProvenance(static::buildEvalRunSettings());

        $this->assertStepShownAndHeld(static::buildContactCreate(static::buildConnection(AgentConnection::PROVIDER_FAKE), $callProvenance));
        $this->operationsService->ownerConsentsService->ownerConfirmed = true;
        $sendResult = $this->operationsService->runOutwardStep(static::buildContactCreate(static::buildConnection(AgentConnection::PROVIDER_FAKE), $callProvenance));

        self::assertStringStartsWith('people/fake-', (string)$sendResult->externalId);
        self::assertCount(1, FakeAgentConnectionAdapter::$recordedSteps->getElements(), 'the FAKE account was written');
        self::assertSame(AgentConnectionAction::OUTCOME_DONE, $this->operationsService->recordingActionsService->lastRecordedAction()?->outcome);
    }

    public function testARealConnectionShowsItsStepAndIsRefusedOnTheOwnersYesBeforeTheProviderIsCalled(): void
    {
        $callProvenance = static::buildCallProvenance(static::buildEvalRunSettings());

        $this->assertStepShownAndHeld(static::buildContactCreate(static::buildConnection('GOOGLE'), $callProvenance));
        $this->operationsService->ownerConsentsService->ownerConfirmed = true;
        $refusal = $this->runRefused(static::buildContactCreate(static::buildConnection('GOOGLE'), $callProvenance));

        self::assertStringContainsString("Tool 'createContact': NOT DONE", $refusal->getMessage());
        self::assertStringContainsString('allowExternalWrites', $refusal->getMessage());
        self::assertSame(0, count($this->realProviderAdapter->writeCalls), 'the real provider got no write call');
        self::assertSame(AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD, $this->operationsService->recordingActionsService->lastRecordedAction()?->outcome);
    }

    public function testARuleCoveredWriteOnARealConnectionIsRefusedWithoutAProviderCall(): void
    {
        $this->operationsService->fixtureLevel = AgentConnectionPermission::LEVEL_SEND_BY_RULE;
        $this->operationsService->isCoveredByRule = true;

        $this->runRefused(static::buildContactCreate(static::buildConnection('GOOGLE'), static::buildCallProvenance(static::buildEvalRunSettings())));

        self::assertSame([], $this->operationsService->ownerConsentsService->shownSteps, 'a rule-covered step asks nobody');
        self::assertSame(0, count($this->realProviderAdapter->writeCalls));
    }

    public function testAnApprovedRequestOfAnEvalRunIsRefusedBeforeTheProviderIsCalled(): void
    {
        $agentConnectionOperation = static::buildContactCreate(static::buildConnection('GOOGLE'), null);
        $agentConnectionOperation->approvedRequestId = 55;
        $agentConnectionOperation->originConversationId = self::CONVERSATION_ID;
        $operationsService = new class ($this->operationsService->agentConnectionAdaptersService) extends EvalWriteGateAgentConnectionOperationsService {
            public ?AIConversation $originConversation = null;

            protected function findConversationIgnoringRights(int $conversationId): ?AIConversation
            {
                return $conversationId === (int)($this->originConversation->id ?? 0) ? $this->originConversation : null;
            }
        };
        $operationsService->originConversation = static::buildCallProvenance(static::buildEvalRunSettings())->conversation;

        try {
            $operationsService->runOutwardStep($agentConnectionOperation);
            self::fail('a person\'s approval of an eval run\'s step never writes to a real account');
        } catch (AgentConnectionRefusedException $refusal) {
            self::assertStringContainsString('allowExternalWrites', $refusal->getMessage());
        }
        self::assertSame(0, count($this->realProviderAdapter->writeCalls));
    }

    public function testADraftOnARealConnectionIsRefusedAndOnAFakeConnectionSaved(): void
    {
        $callProvenance = static::buildCallProvenance(static::buildEvalRunSettings());

        try {
            $this->operationsService->runRead(...static::buildDraft(static::buildConnection('GOOGLE'), $this->realProviderAdapter, $callProvenance));
            self::fail('a draft is a write to the real mailbox');
        } catch (AgentConnectionRefusedException $refusal) {
            self::assertStringContainsString("Tool 'draftMail'", $refusal->getMessage());
        }
        self::assertSame(0, count($this->realProviderAdapter->writeCalls));

        $fakeAdapter = new FakeAgentConnectionAdapter();
        $this->operationsService->runRead(...static::buildDraft(static::buildConnection(AgentConnection::PROVIDER_FAKE), $fakeAdapter, $callProvenance));
        self::assertCount(1, FakeAgentConnectionAdapter::$recordedSteps->getElements());
    }

    public function testAFakeProviderWithoutTheFakeAdapterCountsAsReal(): void
    {
        $operationsService = new EvalWriteGateAgentConnectionOperationsService(new ProviderMapAgentConnectionAdaptersService([
            AgentConnection::PROVIDER_FAKE => $this->realProviderAdapter,
        ]));
        $operationsService->ownerConsentsService->ownerConfirmed = true;

        try {
            $operationsService->runOutwardStep(static::buildContactCreate(static::buildConnection(AgentConnection::PROVIDER_FAKE), static::buildCallProvenance(static::buildEvalRunSettings())));
            self::fail('the provider type alone does not make a connection FAKE');
        } catch (AgentConnectionRefusedException) {
        }
        self::assertSame(0, count($this->realProviderAdapter->writeCalls));
    }

    public function testACaseThatAllowsTheToolWritesToTheRealConnection(): void
    {
        $this->operationsService->ownerConsentsService->ownerConfirmed = true;
        $evalRunSettings = static::buildEvalRunSettings();
        $evalRunSettings->setEvalToolBlock([], [], false, ['createContact']);

        $this->operationsService->runOutwardStep(static::buildContactCreate(static::buildConnection('GOOGLE'), static::buildCallProvenance($evalRunSettings)));

        self::assertSame(['CONTACTS:CREATE'], $this->realProviderAdapter->writeCalls->getArrayCopy());
    }

    public function testOutsideAnEvalRunNothingChanges(): void
    {
        $callProvenance = static::buildCallProvenance(RunSettings::newInstance());
        $this->assertStepShownAndHeld(static::buildContactCreate(static::buildConnection('GOOGLE'), $callProvenance));
        $this->operationsService->ownerConsentsService->ownerConfirmed = true;

        $this->operationsService->runOutwardStep(static::buildContactCreate(static::buildConnection('GOOGLE'), $callProvenance));
        $this->operationsService->runRead(...static::buildDraft(static::buildConnection('GOOGLE'), $this->realProviderAdapter, $callProvenance));

        self::assertSame(['CONTACTS:CREATE', 'MAIL:DRAFT'], $this->realProviderAdapter->writeCalls->getArrayCopy());
        $nonEvalRunSettings = RunSettings::newInstance();
        $nonEvalRunSettings->evalAllowedExternalWriteToolNames = ['createContact'];
        self::assertFalse($nonEvalRunSettings->allowsEvalExternalWriteOfTool('createContact'), 'the list is read in eval runs only');
    }

    protected function assertStepShownAndHeld(AgentConnectionOperation $agentConnectionOperation): void
    {
        try {
            $this->operationsService->runOutwardStep($agentConnectionOperation);
            self::fail('the step waits for the owner\'s yes');
        } catch (OwnerConsentMissingException) {
        }
        self::assertCount(1, $this->operationsService->ownerConsentsService->shownSteps, 'the step is shown to the owner');
        self::assertSame(0, count($this->realProviderAdapter->writeCalls));
    }

    protected function runRefused(AgentConnectionOperation $agentConnectionOperation): AgentConnectionRefusedException
    {
        try {
            $this->operationsService->runOutwardStep($agentConnectionOperation);
        } catch (AgentConnectionRefusedException $refusal) {
            return $refusal;
        }
        self::fail('a write to a real account in an eval run without allowExternalWrites is refused');
    }

    protected static function buildEvalRunSettings(): RunSettings
    {
        $runSettings = RunSettings::newInstance();
        $runSettings->evalRun = true;
        return $runSettings;
    }

    protected static function buildCallProvenance(RunSettings $runSettings): AgentToolCallProvenance
    {
        $conversation = new AIConversation();
        $conversation->id = self::CONVERSATION_ID;
        $conversation->runSettings = $runSettings;
        $callProvenance = new AgentToolCallProvenance();
        $callProvenance->conversation = $conversation;
        $callProvenance->conversationId = self::CONVERSATION_ID;
        $callProvenance->rootConversationId = self::CONVERSATION_ID;
        return $callProvenance;
    }

    protected static function buildConnection(string $provider): AgentConnection
    {
        $agentConnection = new AgentConnection();
        $agentConnection->id = $provider === AgentConnection::PROVIDER_FAKE ? 41 : 42;
        $agentConnection->provider = $provider;
        $agentConnection->displayName = $provider === AgentConnection::PROVIDER_FAKE ? 'Test contacts' : 'Owner contacts';
        $agentConnection->lastUsedAt = new DateTime();
        return $agentConnection;
    }

    protected static function buildContactCreate(AgentConnection $agentConnection, ?AgentToolCallProvenance $callProvenance): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::create($agentConnection, AgentConnectionPermission::CAPABILITY_CONTACTS, AgentConnectionAction::OPERATION_CREATE, 'createContact', 12, $callProvenance);
        $contact = AgentConnectionContact::newInstance();
        $contact->name = 'Anna Test';
        $agentConnectionOperation->stepArguments->contact = $contact;
        $agentConnectionOperation->approvalSummary = 'Create the contact Anna Test';
        return $agentConnectionOperation;
    }

    /** @return array{0: AgentConnectionOperation, 1: AgentConnectionProviderCall, 2: string} the arguments of runRead */
    protected static function buildDraft(AgentConnection $agentConnection, object $mailAdapter, AgentToolCallProvenance $callProvenance): array
    {
        $agentConnectionOperation = AgentConnectionOperation::create($agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_DRAFT, 'draftMail', 12, $callProvenance);
        $mailDraft = AgentConnectionMailDraft::newInstance();
        $mailDraft->to = ['anna@example.org'];
        $mailDraft->subject = 'Termin';
        $mailDraft->bodyText = 'Hallo Anna';
        $agentConnectionOperation->stepArguments->mailDraft = $mailDraft;
        return [$agentConnectionOperation, AgentConnectionProviderCall::of($mailAdapter, 'createMailDraft', $mailDraft), 'anna@example.org'];
    }
}
