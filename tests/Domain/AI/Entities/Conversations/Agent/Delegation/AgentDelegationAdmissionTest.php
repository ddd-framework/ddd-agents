<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\Delegation;

use DDD\Domain\AI\Entities\Conversations\Agent\Delegation\AgentDelegationAdmission;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The description of one admission: whether a spawned child was left queued although it could have run, the combined
 * admission of a retry, and the reason the `delegate` answer names — the real count, never the cap.
 */
class AgentDelegationAdmissionTest extends UnitTestCase
{
    public function testAChildLeftQueuedWithAFreeSlotOrWithoutTheLockCouldHaveRun(): void
    {
        $admissionThatDidNotSeeTheChild = AgentDelegationAdmission::forTree(900, 5);
        self::assertTrue($admissionThatDidNotSeeTheChild->leavesChildQueuedWhileSlotCouldBeFree([201]), 'no slot occupied, the child not admitted');

        $fullAdmission = AgentDelegationAdmission::forTree(900, 5);
        $fullAdmission->occupiedSlotCount = 4;
        $fullAdmission->admittedChildIds = [200];
        self::assertFalse($fullAdmission->leavesChildQueuedWhileSlotCouldBeFree([201]), 'every slot is taken');
        self::assertFalse($fullAdmission->leavesChildQueuedWhileSlotCouldBeFree([200]), 'the child was admitted');

        $admissionWithoutTheLock = AgentDelegationAdmission::forTree(900, 5);
        $admissionWithoutTheLock->occupiedSlotCount = 5;
        $admissionWithoutTheLock->lockOutcome = AgentDelegationAdmission::LOCK_TIMED_OUT;
        self::assertTrue($admissionWithoutTheLock->leavesChildQueuedWhileSlotCouldBeFree([201]), 'the count without the lock decides nothing');
    }

    public function testARetryKeepsTheChildrenEitherAdmittedAndTheTakenSlotsOfTheRetry(): void
    {
        $firstAdmission = AgentDelegationAdmission::forTree(900, 5);
        $firstAdmission->occupiedSlotCount = 1;
        $firstAdmission->admittedChildIds = [201];
        $retryAdmission = AgentDelegationAdmission::forTree(900, 5);
        $retryAdmission->occupiedSlotCount = 2; // the first admission's child counts now
        $retryAdmission->queuedChildIds = [202];
        $retryAdmission->admittedChildIds = [202];

        $combinedAdmission = $firstAdmission->withRetry($retryAdmission);

        self::assertSame([201, 202], $combinedAdmission->admittedChildIds);
        self::assertSame(3, $combinedAdmission->getTakenSlotCountAfterAdmission());
        self::assertTrue($combinedAdmission->retried);
        self::assertTrue($combinedAdmission->hasAdmittedChild(201));
    }

    public function testTheQueuedReasonNamesTheRealCountOrTheMissingLock(): void
    {
        $fullAdmission = AgentDelegationAdmission::forTree(900, 5);
        $fullAdmission->occupiedSlotCount = 3;
        $fullAdmission->admittedChildIds = [201, 202];
        self::assertSame('no slot is free: 5 of 5 sub-agent slots of this conversation are taken; it starts when one of them ends', $fullAdmission->buildQueuedReasonText());

        $admissionWithoutTheLock = AgentDelegationAdmission::forTree(900, 5);
        $admissionWithoutTheLock->lockOutcome = AgentDelegationAdmission::LOCK_REFUSED;
        self::assertSame(
            'the admission could not run now, its lock was not obtained; 0 of 5 sub-agent slots of this conversation are taken; it starts at the next admission',
            $admissionWithoutTheLock->buildQueuedReasonText()
        );

        $admissionWithAFreeSlot = AgentDelegationAdmission::forTree(900, 5);
        self::assertSame('0 of 5 sub-agent slots of this conversation are taken; it starts at the next admission', $admissionWithAFreeSlot->buildQueuedReasonText());
        self::assertSame(
            ['rootConversationId', 'lockOutcome', 'lockAttempts', 'concurrencyCap', 'occupiedSlotCount', 'toolRunConcurrencyCap', 'occupiedToolRunSlotCount', 'toolRunChildIds', 'queuedChildIds', 'admittedChildIds', 'retried'],
            array_keys($admissionWithAFreeSlot->buildTurnEventPayload())
        );
    }

    public function testTheToolRunsCountInAPoolOfTheirOwn(): void
    {
        $admission = AgentDelegationAdmission::forTree(900, 5, 12);
        $admission->occupiedSlotCount = 5;
        $admission->occupiedToolRunSlotCount = 3;
        $admission->queuedChildIds = [301, 302];
        $admission->toolRunChildIds = [301, 302];
        $admission->admittedChildIds = [301, 302];

        self::assertSame(5, $admission->getTakenSlotCountAfterAdmission(), 'the admitted tool runs take no model sub-agent slot');
        self::assertSame(5, $admission->getTakenToolRunSlotCountAfterAdmission());
        self::assertFalse($admission->hasFreeSlotAfterAdmission());
        self::assertTrue($admission->hasFreeToolRunSlotAfterAdmission());
        self::assertTrue($admission->leavesChildQueuedWhileSlotCouldBeFree([303]), 'a child the admission did not read: the tool-run pool has room');

        $queuedToolRun = AgentDelegationAdmission::forTree(900, 5, 2);
        $queuedToolRun->occupiedToolRunSlotCount = 2;
        $queuedToolRun->queuedChildIds = [401];
        $queuedToolRun->toolRunChildIds = [401];
        self::assertFalse($queuedToolRun->leavesChildQueuedWhileSlotCouldBeFree([401]), 'its own pool is full although model slots are free');
        self::assertSame('no slot is free: 2 of 2 tool-run slots of this conversation are taken; it starts when one of them ends', $queuedToolRun->buildQueuedReasonText(401));
        self::assertSame('0 of 5 sub-agent slots of this conversation are taken; it starts at the next admission', $queuedToolRun->buildQueuedReasonText());
    }

    public function testARetryKeepsTheTakenSlotsOfEachPool(): void
    {
        $firstAdmission = AgentDelegationAdmission::forTree(900, 5, 12);
        $firstAdmission->toolRunChildIds = [201];
        $firstAdmission->admittedChildIds = [201];
        $retryAdmission = AgentDelegationAdmission::forTree(900, 5, 12);
        $retryAdmission->occupiedToolRunSlotCount = 1;
        $retryAdmission->occupiedSlotCount = 0;
        $retryAdmission->queuedChildIds = [202];
        $retryAdmission->admittedChildIds = [202];

        $combinedAdmission = $firstAdmission->withRetry($retryAdmission);

        self::assertSame(1, $combinedAdmission->getTakenToolRunSlotCountAfterAdmission());
        self::assertSame(1, $combinedAdmission->getTakenSlotCountAfterAdmission());
    }
}
