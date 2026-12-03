<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStepDecision;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionApprovalPendingException;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Tests\Agents\Support\Connections\ScheduleGateAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The approved order decides an outward connection step of a managed schedule's run before the level's rule (plan
 * agent-approvals/01, section 4): a covered step runs and the audit names its permission row; an uncovered step waits
 * for a person even where SEND_BY_RULE would send it; outside such a run the rule decides as before.
 */
class AgentConnectionScheduleGateTest extends UnitTestCase
{
    public function testACoveredStepRunsAndNamesItsPermissionRow(): void
    {
        $operationsService = new ScheduleGateAgentConnectionOperationsService();
        $operationsService->fixtureScheduleStepDecision = AgentMandateStepDecision::covered(701, 700);
        $agentConnectionOperation = static::buildMailSend();

        $operationsService->runOutwardStep($agentConnectionOperation);

        self::assertSame(['provider'], $operationsService->recordedOutcomes);
        self::assertSame(701, $agentConnectionOperation->coveringMandateId);
    }

    public function testSendByRuleDoesNotBypassAnUncoveredStep(): void
    {
        $operationsService = new ScheduleGateAgentConnectionOperationsService();
        $operationsService->fixtureScheduleStepDecision = AgentMandateStepDecision::notCovered('another recipient', 700);

        try {
            $operationsService->runOutwardStep(static::buildMailSend());
            self::fail('an uncovered step never runs');
        } catch (AgentConnectionApprovalPendingException) {
            self::assertSame(['approvalRequest'], $operationsService->recordedOutcomes);
        }
    }

    public function testOutsideAScheduledRunTheRuleDecidesAsBefore(): void
    {
        $operationsService = new ScheduleGateAgentConnectionOperationsService();

        $operationsService->runOutwardStep(static::buildMailSend());

        self::assertSame(['provider'], $operationsService->recordedOutcomes, 'SEND_BY_RULE and covered by the rule: sent');
        $legacyService = new ScheduleGateAgentConnectionOperationsService();
        $legacyService->fixtureScheduleStepDecision = AgentMandateStepDecision::legacy();
        $legacyService->runOutwardStep(static::buildMailSend());
        self::assertSame(['provider'], $legacyService->recordedOutcomes, 'a legacy schedule keeps the rule');
    }

    public function testAnApprovedRequestRunsWhatWasApprovedBeforeTheOrderIsAsked(): void
    {
        $operationsService = new ScheduleGateAgentConnectionOperationsService();
        $operationsService->fixtureScheduleStepDecision = AgentMandateStepDecision::notCovered('another recipient', 700);
        $agentConnectionOperation = static::buildMailSend();
        $agentConnectionOperation->approvedRequestId = 55;

        $operationsService->runOutwardStep($agentConnectionOperation);

        self::assertSame(['provider'], $operationsService->recordedOutcomes, 'the person\'s approval of exactly this step');
    }

    public function testTheStepOfAnOperationNamesItsClassRecipientsAndRemovals(): void
    {
        $operationsService = new ScheduleGateAgentConnectionOperationsService();
        $mailStep = $operationsService->buildScheduleStepOfOperation(static::buildMailSend());
        $deleteOperation = AgentConnectionOperation::create(static::buildConnection(), AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_DELETE, 'trashDriveItem', 12, null);
        $trashOperation = AgentConnectionOperation::create(static::buildConnection(), AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_UPDATE, 'trashDriveItem', 12, null);
        $trashOperation->stepArguments->stepKind = AgentConnectionDriveStepsService::STEP_TRASH;

        self::assertSame(AgentMandate::ACTION_CONNECTION_MAIL_SEND, $mailStep->actionClass);
        self::assertSame(['ops@team.test'], $mailStep->recipients);
        self::assertSame(31, $mailStep->agentConnectionId);
        self::assertFalse($mailStep->isRemoval);
        self::assertTrue($operationsService->buildScheduleStepOfOperation($deleteOperation)->isRemoval);
        self::assertNull($operationsService->buildScheduleStepOfOperation($deleteOperation)->actionClass);
        self::assertTrue($operationsService->buildScheduleStepOfOperation($trashOperation)->isRemoval);
    }

    protected static function buildMailSend(): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::create(static::buildConnection(), AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_SEND, 'sendMail', 12, null);
        $agentConnectionOperation->recipients = ['ops@team.test'];
        return $agentConnectionOperation;
    }

    protected static function buildConnection(): AgentConnection
    {
        $agentConnection = new AgentConnection();
        $agentConnection->id = 31;
        $agentConnection->displayName = 'Team mailbox';
        return $agentConnection;
    }
}
