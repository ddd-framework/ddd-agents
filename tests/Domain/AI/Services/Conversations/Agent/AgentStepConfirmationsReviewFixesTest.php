<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentReservation;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\MCPPackages\ToolResult;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;

/**
 * The owner's click on a stored step: a newer step replaces an open one only for the
 * same target; the click runs the step only while the tool still describes it as the owner saw it; the run belongs to
 * the conversation and the tool call that asked; a run that stops without a result fails after a timeout; a failure
 * in our code reaches the owner as a plain sentence and goes on to the error handling; nullable fields stay unset.
 */
class AgentStepConfirmationsReviewFixesTest extends UnitTestCase
{
    public function testANewerStepReplacesAnOpenOneOnlyForTheSameTarget(): void
    {
        $agentStepConfirmationsService = new AgentStepConfirmationsServiceDouble();
        $conversation = new AIConversation();
        $conversation->id = 501;
        $conversation->accountId = 7;
        $callProvenance = $this->callProvenanceOfTool('setSupportTicketStatus', ['supportTicketId' => 13387, 'status' => 'CLOSED']);

        $agentStepConfirmation = $agentStepConfirmationsService->openForStep($callProvenance, $conversation, $this->requestOfTicket(13387));

        self::assertSame([[501, 'setSupportTicketStatus', 'supportTicket:13387:CLOSED']], $agentStepConfirmationsService->supersededTargets, 'only the open step of the same target is superseded');
        self::assertSame('supportTicket:13387:CLOSED', $agentStepConfirmation?->targetKey);
        self::assertSame(AgentStepConfirmation::computeLinesHash($this->requestOfTicket(13387)), $agentStepConfirmation?->linesHash);
    }

    public function testTheClickRunsTheStepOnlyWhileTheToolDescribesItAsTheOwnerSawIt(): void
    {
        $storedStep = new AgentStepConfirmation();
        $storedStep->id = 41;
        $storedStep->linesHash = AgentStepConfirmation::computeLinesHash($this->requestOfTicket(13387));
        $ownerConsentsService = new OwnerConsentsServiceWithClickedStepDouble($storedStep);
        $callProvenance = AgentToolCallProvenance::forDirectCallWithoutAgent();
        $callProvenance->stepConfirmationId = 41;

        $sameReservation = $ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $this->requestOfTicket(13387));
        self::assertTrue($sameReservation->isWriteAllowed(), 'the same lines: the click is the consent');
        self::assertNull($callProvenance->changedStepConsentRequest);

        $changedRequest = $this->requestOfTicket(13387, 'the ticket was reopened by the customer meanwhile; it leaves the open list');
        $changedReservation = $ownerConsentsService->reserveOwnerConsentForStep($callProvenance, $changedRequest);
        self::assertFalse($changedReservation->isWriteAllowed(), 'another consequence than the owner saw: not run');
        self::assertSame(OwnerConsentVerdict::FAILURE_STEP_CHANGED_SINCE_SHOWN, $changedReservation->verdict->failure);
        self::assertSame($changedRequest, $callProvenance->changedStepConsentRequest);
        self::assertStringContainsString('now reads differently', $changedReservation->buildModelFacingText());
    }

    public function testAChangedStepIsShownAnewInsteadOfRun(): void
    {
        $agentStepConfirmationsService = new AgentStepConfirmationsServiceDouble();
        $agentStepConfirmationsService->storedStep = $this->openStoredStep();
        $agentStepConfirmationsService->changedRequestOnRun = $this->requestOfTicket(13387, 'the customer answered meanwhile');

        $agentStepConfirmation = $agentStepConfirmationsService->execute(501, 41, (string)$agentStepConfirmationsService->storedStep->contentHash, 7);

        self::assertSame(AgentStepConfirmation::STATUS_SUPERSEDED, $agentStepConfirmation->status);
        self::assertStringContainsString('now reads differently', $agentStepConfirmationsService->signals[0]);
        self::assertStringContainsString('Call the tool again with the same arguments', $agentStepConfirmationsService->signals[0]);
    }

    public function testAClickOfACallerThatDrivesTheTurnItselfResumesNothing(): void
    {
        $agentStepConfirmationsService = new AgentStepConfirmationsServiceDouble();
        $agentStepConfirmationsService->storedStep = $this->openStoredStep();
        $agentStepConfirmationsService->execute(501, 41, (string)$agentStepConfirmationsService->storedStep->contentHash, 7, false);
        $agentStepConfirmationsService->storedStep = $this->openStoredStep();
        $agentStepConfirmationsService->discard(501, 41, 7);

        self::assertSame([false, true], $agentStepConfirmationsService->signalsResume, 'the evaluation runner drives the turn itself; the button resumes');
    }

    public function testAFailureInOurCodeReachesTheOwnerAsASentenceAndGoesOn(): void
    {
        $agentStepConfirmationsService = new AgentStepConfirmationsServiceDouble();
        $agentStepConfirmationsService->storedStep = $this->openStoredStep();
        $agentStepConfirmationsService->failureOnRun = new RuntimeException('SQLSTATE[08006] connection to 10.0.0.5 lost');

        try {
            $agentStepConfirmationsService->execute(501, 41, (string)$agentStepConfirmationsService->storedStep->contentHash, 7);
            self::fail('the failure must go on to the error handling');
        } catch (RuntimeException $runtimeException) {
            self::assertStringContainsString('SQLSTATE', $runtimeException->getMessage());
        }
        self::assertSame([AgentStepConfirmation::STATUS_FAILED, AgentStepConfirmationsService::INTERNAL_FAILURE_TEXT], $agentStepConfirmationsService->outcomes[0]);
        self::assertStringNotContainsString('SQLSTATE', $agentStepConfirmationsService->signals[0], 'no raw error text in the conversation');
    }

    public function testTheRunOfAStoredStepBelongsToItsConversationAndToolCall(): void
    {
        $agentStepConfirmationsService = new AgentStepConfirmationsServiceDouble();
        $storedStep = $this->openStoredStep();

        $callProvenance = $agentStepConfirmationsService->buildStoredStepProvenance($storedStep, ['supportTicketId' => 13387]);

        self::assertSame(501, $callProvenance->conversationId, 'the handling notes of the application read the conversation of the call');
        self::assertSame(501, $callProvenance->rootConversationId);
        self::assertSame('call_44cc', $callProvenance->toolCallId);
        self::assertSame(41, $callProvenance->stepConfirmationId);
        self::assertTrue($callProvenance->isDirectCallWithoutAgent);
        self::assertNull($callProvenance->conversation, 'no dialogue is read for a yes: the click is the consent');
    }

    public function testARunThatStoppedWithoutAResultFailsAfterTheTimeout(): void
    {
        $agentStepConfirmation = new AgentStepConfirmation();
        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_RUNNING;
        $agentStepConfirmation->answeredAt = (new DateTime())->modify('-' . (AgentStepConfirmation::RUNNING_TIMEOUT_MINUTES + 1) . ' minutes');
        self::assertTrue($agentStepConfirmation->isRunningPastTimeout());

        $agentStepConfirmation->answeredAt = (new DateTime())->modify('-1 minute');
        self::assertFalse($agentStepConfirmation->isRunningPastTimeout(), 'a run in progress');

        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_EXECUTED;
        $agentStepConfirmation->answeredAt = (new DateTime())->modify('-1 day');
        self::assertFalse($agentStepConfirmation->isRunningPastTimeout());

        $agentStepConfirmationsService = new AgentStepConfirmationsServiceDouble();
        $runningStep = $this->openStoredStep();
        $runningStep->status = AgentStepConfirmation::STATUS_RUNNING;
        $runningStep->answeredAt = (new DateTime())->modify('-1 hour');
        $agentStepConfirmationsService->storedStep = $runningStep;
        $agentStepConfirmationsService->requireStepOfOwner(501, 41, 7);
        self::assertSame([AgentStepConfirmation::STATUS_FAILED, AgentStepConfirmationsService::RUN_INTERRUPTED_TEXT], $agentStepConfirmationsService->outcomes[0], 'read after the timeout: FAILED');
    }

    public function testNullableFieldsOfANewStepStayUnset(): void
    {
        $agentStepConfirmation = new AgentStepConfirmation();
        foreach ((new ReflectionClass(AgentStepConfirmation::class))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $type = $property->getType();
            if ($property->getDeclaringClass()->getName() !== AgentStepConfirmation::class || $type === null || !$type->allowsNull()) {
                continue;
            }
            self::assertFalse($property->hasDefaultValue() && $property->getDefaultValue() === null && $property->isInitialized($agentStepConfirmation), $property->getName() . ' has no `= null` default');
        }
    }

    protected function openStoredStep(): AgentStepConfirmation
    {
        $agentStepConfirmation = new AgentStepConfirmation();
        $agentStepConfirmation->id = 41;
        $agentStepConfirmation->accountId = 7;
        $agentStepConfirmation->aiConversationId = 501;
        $agentStepConfirmation->toolCallId = 'call_44cc';
        $agentStepConfirmation->toolName = 'setSupportTicketStatus';
        $agentStepConfirmation->toolPackageClass = 'App\\Presentation\\Mcp\\Support\\SupportTicketsMCPPackage';
        $agentStepConfirmation->toolArgumentsJson = (string)json_encode(['supportTicketId' => 13387, 'status' => 'CLOSED']);
        $agentStepConfirmation->contentHash = AgentStepConfirmation::computeContentHash('setSupportTicketStatus', ['supportTicketId' => 13387, 'status' => 'CLOSED']);
        $agentStepConfirmation->targetLine = 'set support ticket #13387 from OPEN to CLOSED';
        $agentStepConfirmation->status = AgentStepConfirmation::STATUS_OPEN;
        $agentStepConfirmation->expiresAt = (new DateTime())->modify('+1 hour');
        return $agentStepConfirmation;
    }

    protected function requestOfTicket(int $supportTicketId, string $consequenceLine = 'no message is sent; the ticket leaves the open list'): OwnerConsentRequest
    {
        return OwnerConsentRequest::forAction(
            'setSupportTicketStatus',
            'SUPPORT_TICKET_STATUS',
            'set support ticket #' . $supportTicketId . ' from OPEN to CLOSED',
            $consequenceLine,
            'supportTicket:' . $supportTicketId . ':CLOSED'
        );
    }

    /** @param array<string, mixed> $toolArguments */
    protected function callProvenanceOfTool(string $toolName, array $toolArguments): AgentToolCallProvenance
    {
        $callProvenance = new AgentToolCallProvenance(conversationId: 501, toolName: $toolName);
        $callProvenance->toolCallId = 'call_44cc';
        $callProvenance->toolPackageClass = 'App\\Presentation\\Mcp\\Support\\SupportTicketsMCPPackage';
        $callProvenance->toolArguments = $toolArguments;
        return $callProvenance;
    }
}

/** The step service without its database: the stored step, the outcomes and the signals are kept in memory */
class AgentStepConfirmationsServiceDouble extends AgentStepConfirmationsService
{
    /** @var array<int, array{int, string, string}> */
    public array $supersededTargets = [];

    /** @var array<int, array{string, string}> */
    public array $outcomes = [];

    /** @var string[] */
    public array $signals = [];

    public ?AgentStepConfirmation $storedStep = null;

    public ?OwnerConsentRequest $changedRequestOnRun = null;

    public ?RuntimeException $failureOnRun = null;

    protected function findOpenOfConversation(int $aiConversationId, string $contentHash): ?AgentStepConfirmation
    {
        return null;
    }

    protected function supersedeOpenOfTarget(int $aiConversationId, string $toolName, string $targetKey): void
    {
        $this->supersededTargets[] = [$aiConversationId, $toolName, $targetKey];
    }

    protected function persist(AgentStepConfirmation $agentStepConfirmation): void
    {
        $agentStepConfirmation->id = 41;
    }

    public function findIgnoringRights(int $stepConfirmationId): ?AgentStepConfirmation
    {
        return $this->storedStep;
    }

    public function claimOpen(AgentStepConfirmation $agentStepConfirmation, string $newStatus, ?int $answeringAccountId): bool
    {
        $agentStepConfirmation->status = $newStatus;
        return true;
    }

    protected function findAgentSpaceOfStep(AgentStepConfirmation $agentStepConfirmation): null
    {
        return null;
    }

    protected function findConversationIgnoringRights(int $aiConversationId): ?AIConversation
    {
        return null;
    }

    protected function runStoredStep(AgentStepConfirmation $agentStepConfirmation, array $toolArguments, AgentToolCallProvenance $callProvenance): ToolResult
    {
        if ($this->failureOnRun !== null) {
            throw $this->failureOnRun;
        }
        $callProvenance->changedStepConsentRequest = $this->changedRequestOnRun;
        return new ToolResult('NOT DONE', $this->changedRequestOnRun !== null);
    }

    protected function markOutcome(AgentStepConfirmation $agentStepConfirmation, string $outcomeStatus, string $resultText): void
    {
        $agentStepConfirmation->status = $outcomeStatus;
        $this->outcomes[] = [$outcomeStatus, $resultText];
    }

    /** @var bool[] Whether each signal resumes the conversation */
    public array $signalsResume = [];

    protected function signalConversation(AgentStepConfirmation $agentStepConfirmation, string $signalText, bool $resumesConversation = true): void
    {
        $this->signals[] = $signalText;
        $this->signalsResume[] = $resumesConversation;
    }
}

/** The consent service with the clicked step in memory */
class OwnerConsentsServiceWithClickedStepDouble extends OwnerConsentsService
{
    public function __construct(protected AgentStepConfirmation $clickedStep)
    {
    }

    protected function findClickedStep(int $stepConfirmationId): ?AgentStepConfirmation
    {
        return $this->clickedStep;
    }
}
