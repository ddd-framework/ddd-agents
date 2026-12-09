<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionCallOutcome;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentDecisionResult;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentDialogue;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Exceptions\Conversations\OwnerConsentMissingException;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatStepCardsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionChangesService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * A send on the owner's explicit request with the run button of the chat switched OFF
 * (`AI.ownerConsent.stepConfirmation.byButtonInChat`, the default): the real consent service stores the step and its
 * direct message card, the decision model never reads a yes, and nothing reaches the adapter before the owner's click
 * on the stored step; the click sends once and the history names the click. Where no card can reach the owner (the
 * phone line, a chat that cannot send the owner a direct message with a button) the step is refused up front.
 *
 * Only the database edges are replaced: the stored steps live in memory, the consent windows read none, the turn
 * events are kept in a list, the provider call is counted. The consent decision itself is the package's.
 */
class AgentConnectionOwnerRequestCardClickTest extends IntegrationTestCase
{
    protected const int CONVERSATION_ID = 50;

    protected const int OWNER_ACCOUNT_ID = 7;

    protected InMemoryStepConfirmationsService $stepConfirmationsService;

    protected RecordingOwnerConsentsService $ownerConsentsService;

    protected function setUp(): void
    {
        parent::setUp();
        $ownerConsentSettings = new OwnerConsentSettings();
        $ownerConsentSettings->confirmsStepsByButtonInChat = false;
        OwnerConsentSettings::useForCurrentProcess($ownerConsentSettings);
        $this->stepConfirmationsService = new InMemoryStepConfirmationsService();
        $this->replaceService(AgentStepConfirmationsService::class, $this->stepConfirmationsService);
        $this->ownerConsentsService = new RecordingOwnerConsentsService();
    }

    protected function onTearDown(): void
    {
        OwnerConsentSettings::useForCurrentProcess(null);
    }

    public function testASendOnTheOwnersRequestNeverReachesTheAdapterBeforeTheClickWithTheRunButtonOff(): void
    {
        self::assertFalse(OwnerConsentSettings::current()->confirmsStepsByButtonInChat, 'the run button of the chat is off');
        foreach ([AgentConnectionAction::OPERATION_SEND, AgentConnectionAction::OPERATION_CREATE] as $operation) {
            $this->stepConfirmationsService->storedSteps = [];
            $operationsService = $this->buildOperationsService(null);

            try {
                $operationsService->runOwnerRequestedStepForTest($this->buildOperation($operation, $this->buildCallInConversation($this->buildConversation())), 'team@example.com');
                self::fail("$operation ran before the owner's click");
            } catch (OwnerConsentMissingException $waitingForTheClick) {
                self::assertStringContainsString('NOT DONE YET', $waitingForTheClick->getMessage());
            }

            self::assertSame(0, $operationsService->providerCalls, "$operation: nothing reached the adapter");
            self::assertSame(0, $this->ownerConsentsService->decisionModelCalls, "$operation: no typed yes was read");
            self::assertCount(1, $this->stepConfirmationsService->storedSteps, "$operation: the step is stored for the click");
            $storedStep = $this->stepConfirmationsService->storedSteps[0];
            self::assertTrue($storedStep->isOpen());
            self::assertTrue($storedStep->chatCard?->isDirectMessage, "$operation: its card goes to the owner alone");
            self::assertSame([OwnerConsentVerdict::FAILURE_AWAITING_OWNER_CLICK], $this->ownerConsentsService->recordedFailures);
            self::assertSame([], $operationsService->recordedUses);
            $this->ownerConsentsService->recordedFailures = [];

            // the owner's click runs the stored step: it sends once, and the history names the click
            $clickProvenance = $this->stepConfirmationsService->buildStoredStepProvenance($storedStep, []);
            $operationsService->runOwnerRequestedStepForTest($this->buildOperation($operation, $clickProvenance), 'team@example.com');
            self::assertSame(1, $operationsService->providerCalls, "$operation: the click sends");
            self::assertSame([AgentConnectionOperationsService::OWNER_REQUEST_CONFIRMED_BY_CLICK], $operationsService->recordedUses);
        }
    }

    public function testOnThePhoneLineTheOwnersRequestIsRefusedNeverLeftToATypedYes(): void
    {
        $conversationOnThePhone = new class extends AIConversation {
            public function isOwnerOnThePhoneLine(?array $messagesInContext = null): bool
            {
                return true;
            }
        };
        $conversationOnThePhone->id = self::CONVERSATION_ID;
        $conversationOnThePhone->accountId = self::OWNER_ACCOUNT_ID;
        $operationsService = $this->buildOperationsService(null);

        try {
            $operationsService->runOwnerRequestedStepForTest($this->buildOperation(AgentConnectionAction::OPERATION_SEND, $this->buildCallInConversation($conversationOnThePhone)), 'team@example.com');
            self::fail('a send on the owner\'s request ran on the phone line');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('the owner is on the phone line', $refused->getMessage());
            self::assertStringContainsString('A typed yes never counts', $refused->getMessage());
        }
        self::assertSame(0, $operationsService->providerCalls);
        self::assertSame([], $this->stepConfirmationsService->storedSteps);
        self::assertSame([AgentConnectionAction::OUTCOME_REFUSED_BY_GUARD], $operationsService->auditedOutcomes);

        // the consent service on its own refuses such a step there too, without the decision model
        $request = OwnerConsentRequest::forAction('sendMail', 'send through Work mail', 'send to team@example.com', 'It reaches team@example.com.', 'mail:team');
        $request->confirmsInDirectMessage = true;
        $reservation = $this->ownerConsentsService->reserveOwnerConsentForStep($this->buildCallInConversation($conversationOnThePhone), $request);
        self::assertFalse($reservation->isWriteAllowed());
        self::assertSame(OwnerConsentVerdict::FAILURE_NO_CLICK_CARD, $reservation->verdict->failure);
        self::assertSame(0, $this->ownerConsentsService->decisionModelCalls);
        self::assertStringContainsString('a typed yes never counts', $reservation->buildModelFacingText());
    }

    public function testInAChatThreadThatCannotSendTheOwnerADirectMessageTheOwnersRequestIsRefused(): void
    {
        $chatStepCardsService = new class extends AgentConnectionChatStepCardsService {
            protected function findSharedThreadOfConversation(int $aiConversationId): ?AgentConnectionThread
            {
                $agentConnectionThread = new AgentConnectionThread();
                $agentConnectionThread->agentConnectionId = 9;
                $agentConnectionThread->aiConversationId = $aiConversationId;
                return $agentConnectionThread;
            }

            protected function findConnectionIgnoringRights(int $agentConnectionId): ?AgentConnection
            {
                $chatConnection = AgentConnection::newInstance();
                $chatConnection->id = $agentConnectionId;
                $chatConnection->provider = 'FAKE';
                return $chatConnection;
            }

            protected function findSlackAdapter(AgentConnection $agentConnection): ?SlackAgentConnectionAdapter
            {
                return null;
            }
        };
        $operationsService = $this->buildOperationsService($chatStepCardsService);

        try {
            $operationsService->runOwnerRequestedStepForTest($this->buildOperation(AgentConnectionAction::OPERATION_SEND, $this->buildCallInConversation($this->buildConversation())), 'team@example.com');
            self::fail('a send on the owner\'s request ran in a chat without a direct message card');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('this chat cannot send the owner a direct message with a button', $refused->getMessage());
        }
        self::assertSame(0, $operationsService->providerCalls);
        self::assertSame([], $this->stepConfirmationsService->storedSteps);
        self::assertSame(0, $this->ownerConsentsService->decisionModelCalls);
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->id = self::CONVERSATION_ID;
        $conversation->accountId = self::OWNER_ACCOUNT_ID;
        return $conversation;
    }

    protected function buildCallInConversation(AIConversation $conversation): AgentToolCallProvenance
    {
        $callProvenance = new AgentToolCallProvenance(conversationId: self::CONVERSATION_ID, toolName: 'sendMail');
        $callProvenance->conversation = $conversation;
        $callProvenance->conversationMessages = new AIConversationMessages();
        $callProvenance->conversationOwnerAccountId = self::OWNER_ACCOUNT_ID;
        $callProvenance->toolCallId = 'call_owner_request';
        $callProvenance->toolPackageClass = 'App\\Presentation\\Mcp\\Mail\\MailMCPPackage';
        $callProvenance->toolArguments = ['to' => 'team@example.com'];
        return $callProvenance;
    }

    protected function buildOperation(string $operation, AgentToolCallProvenance $callProvenance): AgentConnectionOperation
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 3;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $agentConnection->displayName = 'Work mail';
        $agentConnectionOperation = AgentConnectionOperation::create($agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, $operation, 'sendMail', self::OWNER_ACCOUNT_ID, $callProvenance);
        $agentConnectionOperation->isConnectionNamedByCall = true;
        $agentConnectionOperation->accessKind = AgentConnectionAccess::KIND_OWNER_REQUEST;
        $agentConnectionOperation->recipients = ['team@example.com'];
        $agentConnectionOperation->approvalSummary = "$operation through Work mail";
        return $agentConnectionOperation;
    }

    /** The operations service with the real consent path: only the provider, the audit and the history are counted */
    protected function buildOperationsService(?AgentConnectionChatStepCardsService $chatStepCardsService): OwnerRequestOperationsService
    {
        return new OwnerRequestOperationsService($this->ownerConsentsService, $chatStepCardsService ?? new NoSharedThreadChatStepCardsService());
    }
}

/** The operations service of the test: the provider call counted, the audit and the history kept in memory */
class OwnerRequestOperationsService extends AgentConnectionOperationsService
{
    public int $providerCalls = 0;

    /** @var string[] */
    public array $auditedOutcomes = [];

    /** @var string[] */
    public array $recordedUses = [];

    public function __construct(protected OwnerConsentsService $testOwnerConsentsService, protected AgentConnectionChatStepCardsService $testChatStepCardsService)
    {
    }

    public function runOwnerRequestedStepForTest(AgentConnectionOperation $agentConnectionOperation, string $target): AgentConnectionSendResult
    {
        return $this->runOwnerRequestedStep($agentConnectionOperation, $target);
    }

    public function isRunUnattended(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return false;
    }

    public function findShownContentMessageIndex(AgentConnectionOperation $agentConnectionOperation): ?int
    {
        return null;
    }

    protected function callProvider(AgentConnectionOperation $agentConnectionOperation, object $providerCall, string $target, ?int $approvalRequestId = null): mixed
    {
        $this->providerCalls++;
        return AgentConnectionSendResult::newInstance();
    }

    protected function audit(AgentConnectionOperation $agentConnectionOperation, string $outcome, string $target, ?string $outcomeText, ?int $approvalRequestId = null): void
    {
        $this->auditedOutcomes[] = $outcome;
    }

    protected function describePlaceOfOperation(AgentConnectionOperation $agentConnectionOperation): ?string
    {
        return null;
    }

    protected function showOwnerRequestOutcome(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return false;
    }

    protected function getOwnerConsentsService(): OwnerConsentsService
    {
        return $this->testOwnerConsentsService;
    }

    protected function getChatStepCardsService(): AgentConnectionChatStepCardsService
    {
        return $this->testChatStepCardsService;
    }

    protected function getPermissionChangesService(): AgentConnectionPermissionChangesService
    {
        $operationsService = $this;
        return new class ($operationsService) extends AgentConnectionPermissionChangesService {
            public function __construct(protected OwnerRequestOperationsService $operationsService)
            {
            }

            public function recordOwnerRequestUse(AgentConnectionOperation $agentConnectionOperation, string $target, ?string $placeLabel, string $confirmedHow): ?AgentConnectionPermissionChange
            {
                $this->operationsService->recordedUses[] = $confirmedHow;
                return null;
            }
        };
    }
}

/** The package's consent service with its database edges in memory: no stored window, the turn events in a list */
class RecordingOwnerConsentsService extends OwnerConsentsService
{
    public int $decisionModelCalls = 0;

    /** @var string[] */
    public array $recordedFailures = [];

    protected function findOwnerConsentWorkingStateNumber(AIConversation $conversation, JsonPath $toolPath, string $toolName): int
    {
        return -1;
    }

    protected function recordTurnEvent(
        AIConversation $conversation,
        OwnerConsentRequest $request,
        OwnerConsentVerdict $verdict,
        ?OwnerConsentDialogue $dialogue,
        ?AgentDecisionCallOutcome $outcome,
        int $elapsedMs,
        ?OwnerConsentDecisionResult $ownerConsentDecisionResult = null
    ): void {
        $this->recordedFailures[] = (string)$verdict->failure;
    }

    public function decideDialogue(
        OwnerConsentRequest $request,
        OwnerConsentDialogue $dialogue,
        string $channel,
        ?Entity $billingEntity,
        ?Account $budgetAccount,
        string $decidedBy,
        ?float $timeoutSeconds = null
    ): OwnerConsentDecisionResult {
        // a decision model that would say yes: it must never be asked for a step on the owner's request
        $this->decisionModelCalls++;
        return OwnerConsentDecisionResult::create(OwnerConsentVerdict::ungated());
    }
}

/** The step service with its steps in memory */
class InMemoryStepConfirmationsService extends AgentStepConfirmationsService
{
    /** @var AgentStepConfirmation[] */
    public array $storedSteps = [];

    protected function findOpenOfConversation(int $aiConversationId, string $contentHash): ?AgentStepConfirmation
    {
        return null;
    }

    protected function supersedeOpenOfTarget(int $aiConversationId, string $toolName, string $targetKey): void
    {
    }

    protected function persist(AgentStepConfirmation $agentStepConfirmation): void
    {
        $agentStepConfirmation->id = 41 + count($this->storedSteps);
        $this->storedSteps[] = $agentStepConfirmation;
    }

    public function findIgnoringRights(int $stepConfirmationId): ?AgentStepConfirmation
    {
        foreach ($this->storedSteps as $storedStep) {
            if ((int)$storedStep->id === $stepConfirmationId) {
                return $storedStep;
            }
        }
        return null;
    }

    public function showStepInChat(AgentToolCallProvenance $callProvenance, AgentStepConfirmation $agentStepConfirmation, OwnerConsentRequest $request): bool
    {
        return true;
    }

    protected function findConversationIgnoringRights(int $aiConversationId): ?AIConversation
    {
        return null;
    }

    protected function findAgentSpaceOfStep(AgentStepConfirmation $agentStepConfirmation): ?AgentSpace
    {
        return null;
    }
}

/** A conversation that answers in no chat thread others read: its card is the step widget of the conversation */
class NoSharedThreadChatStepCardsService extends AgentConnectionChatStepCardsService
{
    protected function findSharedThreadOfConversation(int $aiConversationId): ?AgentConnectionThread
    {
        return null;
    }
}
