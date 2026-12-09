<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation;
use DDD\Domain\AI\Services\Connections\AgentConnectionAccess;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionPermissionChangesService;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Tests\Agents\Support\UnitTestCase;
use RuntimeException;

/**
 * A step on the owner's explicit request never sends or creates without the owner's click: at SEND_BY_RULE, with a
 * rule that covers the step and nothing untrusted read, the send still waits for the owner's confirmation as a direct
 * message. Only a draft runs without a click. (The consent service is a stub here; the real one with the run button
 * of the chat off is {@see AgentConnectionOwnerRequestCardClickTest}.)
 */
class AgentConnectionOwnerRequestConfirmationTest extends UnitTestCase
{
    public function testASendOrCreateOnTheOwnersRequestWaitsForTheOwnersClickEvenAtSendByRule(): void
    {
        foreach ([AgentConnectionAction::OPERATION_SEND, AgentConnectionAction::OPERATION_CREATE] as $operation) {
            $operationsService = $this->buildOperationsService();
            try {
                $operationsService->runOwnerRequestedStepForTest($this->buildOperation($operation), 'team@example.com');
                self::fail("$operation ran without the owner's click");
            } catch (RuntimeException $consentAsked) {
                self::assertSame('consent asked', $consentAsked->getMessage());
            }
            self::assertSame(0, $operationsService->providerCalls, "$operation: nothing went out");
            self::assertCount(1, $operationsService->consentsService->askedRequests, "$operation: the owner was asked");
            self::assertTrue($operationsService->consentsService->askedRequests[0]->confirmsInDirectMessage, "$operation: as a direct message only the owner sees");
        }
    }

    public function testOnlyADraftOnTheOwnersRequestRunsWithoutAClick(): void
    {
        $operationsService = $this->buildOperationsService();
        $operationsService->runOwnerRequestedStepForTest($this->buildOperation(AgentConnectionAction::OPERATION_DRAFT), '');
        self::assertSame(1, $operationsService->providerCalls);
        self::assertSame([], $operationsService->consentsService->askedRequests);
        self::assertSame([AgentConnectionOperationsService::OWNER_REQUEST_DRAFT_WITHOUT_CLICK], $operationsService->recordedUses);
    }

    /** An operations service whose rule covers every step at SEND_BY_RULE, whose provider counts calls and whose owner was asked */
    protected function buildOperationsService(): object
    {
        $consentsService = new class extends OwnerConsentsService {
            /** @var OwnerConsentRequest[] */
            public array $askedRequests = [];

            public function requireOwnerConsentForStep(?AgentToolCallProvenance $callProvenance, OwnerConsentRequest $request): OwnerConsentReservation
            {
                $this->askedRequests[] = $request;
                throw new RuntimeException('consent asked');
            }
        };
        $permissionChangesService = new class extends AgentConnectionPermissionChangesService {
            /** @var string[] */
            public array $confirmedHows = [];

            public function recordOwnerRequestUse(AgentConnectionOperation $agentConnectionOperation, string $target, ?string $placeLabel, string $confirmedHow): ?\DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange
            {
                $this->confirmedHows[] = $confirmedHow;
                return null;
            }
        };
        return new class ($consentsService, $permissionChangesService) extends AgentConnectionOperationsService {
            public int $providerCalls = 0;

            /** @var string[] */
            public array $recordedUses = [];

            public function __construct(public OwnerConsentsService $consentsService, public AgentConnectionPermissionChangesService $testPermissionChangesService)
            {
            }

            public function runOwnerRequestedStepForTest(AgentConnectionOperation $agentConnectionOperation, string $target): mixed
            {
                $result = $this->runOwnerRequestedStep($agentConnectionOperation, $target);
                $this->recordedUses = $this->testPermissionChangesService->confirmedHows;
                return $result;
            }

            public function isRunUnattended(AgentConnectionOperation $agentConnectionOperation): bool
            {
                return false;
            }

            public function isCoveredByRule(AgentConnectionOperation $agentConnectionOperation): bool
            {
                return true;
            }

            public function findShownContentMessageIndex(AgentConnectionOperation $agentConnectionOperation): ?int
            {
                return null;
            }

            protected function findReasonWithoutOwnerClickCard(AgentConnectionOperation $agentConnectionOperation): ?string
            {
                return null;
            }

            protected function callProvider(AgentConnectionOperation $agentConnectionOperation, object $providerCall, string $target, ?int $approvalRequestId = null): mixed
            {
                $this->providerCalls++;
                return \DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult::newInstance();
            }

            protected function describePlaceOfOperation(AgentConnectionOperation $agentConnectionOperation): ?string
            {
                return null;
            }

            protected function getOwnerConsentsService(): OwnerConsentsService
            {
                return $this->consentsService;
            }

            protected function getPermissionChangesService(): AgentConnectionPermissionChangesService
            {
                return $this->testPermissionChangesService;
            }
        };
    }

    protected function buildOperation(string $operation): AgentConnectionOperation
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 3;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = 7;
        $agentConnection->displayName = 'Alex Google';
        $callProvenance = new AgentToolCallProvenance(conversationId: 50);
        $callProvenance->conversationOwnerAccountId = 7;
        $agentConnectionOperation = AgentConnectionOperation::create($agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, $operation, 'sendMail', 7, $callProvenance);
        $agentConnectionOperation->isConnectionNamedByCall = true;
        $agentConnectionOperation->accessKind = AgentConnectionAccess::KIND_OWNER_REQUEST;
        $agentConnectionOperation->recipients = $operation === AgentConnectionAction::OPERATION_SEND ? ['team@example.com'] : [];
        $agentConnectionOperation->approvalSummary = "$operation through Alex Google";
        return $agentConnectionOperation;
    }
}
