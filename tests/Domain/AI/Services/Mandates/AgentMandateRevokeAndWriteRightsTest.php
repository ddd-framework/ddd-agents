<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Mandates;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\Constraints\ConnectionMailSendMandateConstraints;
use DDD\Domain\AI\Repo\DB\Mandates\DBAgentMandate;
use DDD\Domain\Base\Repo\DatabaseRepoEntity;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Domain\Common\Entities\Roles\Roles;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Client\Agents\AgentTasksMCPPackage;
use DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes\MandatesServiceRecordingWritesDouble;
use DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes\ScheduleApprovalsServiceWithStoredRowsDouble;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A revoke of a scheduled task's row only while it is ACTIVE (a draft or an ended row is refused, so no permission of
 * a draft is left behind and no schedule is sent back to the approval by a row that was not in force); a mandate is
 * written only with the entity rights off, after the service's own check — with the rights on the repository refuses
 * every create, update and delete; the approval note of a paused task says that it does not run.
 */
class AgentMandateRevokeAndWriteRightsTest extends UnitTestCase
{
    protected const int SCHEDULE_ID = 501;

    protected const int ORDER_ID = 700;

    protected ScheduleApprovalsServiceWithStoredRowsDouble $approvalsService;

    protected MandatesServiceRecordingWritesDouble $mandatesService;

    protected ?Account $accountBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBefore = AuthService::instance()->getAccount();
        $this->approvalsService = new ScheduleApprovalsServiceWithStoredRowsDouble();
        $this->mandatesService = new MandatesServiceRecordingWritesDouble($this->approvalsService);
        $schedule = AgentMandatesServiceScheduleStepTest::buildManagedSchedule();
        $schedule->status = AIConversationScheduleStatus::ACTIVE;
        $this->approvalsService->schedulesById[self::SCHEDULE_ID] = $schedule;
    }

    protected function tearDown(): void
    {
        AuthService::instance()->setAccount($this->accountBefore);
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideRowsThatAreNotInForce(): iterable
    {
        yield 'a draft order' => [AgentMandate::STATUS_PROPOSED, true];
        yield 'a draft permission' => [AgentMandate::STATUS_PROPOSED, false];
        yield 'a superseded order' => [AgentMandate::STATUS_SUPERSEDED, true];
        yield 'an expired permission' => [AgentMandate::STATUS_EXPIRED, false];
        yield 'a revoked order' => [AgentMandate::STATUS_REVOKED, true];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideRowsThatAreNotInForce')]
    public function testARowOfAScheduledTaskThatIsNotInForceIsNotRevoked(string $status, bool $isOrderRow): void
    {
        $schedule = $this->approvalsService->schedulesById[self::SCHEDULE_ID];
        $row = $isOrderRow
            ? AgentMandatesServiceScheduleStepTest::buildOrderRow(self::ORDER_ID, $schedule)
            : AgentMandatesServiceScheduleStepTest::buildPermissionRow(701, self::ORDER_ID, ConnectionMailSendMandateConstraints::create(31, ['ops@team.test']));
        $row->status = $status;

        try {
            $this->mandatesService->revokeMandate($row);
            self::fail('a ' . $status . ' row of a scheduled task was revoked');
        } catch (BadRequestException $badRequestException) {
            self::assertStringContainsString('only an active order or permission is revoked', $badRequestException->getMessage());
        }
        self::assertSame($status, $row->status);
        self::assertSame([], $this->mandatesService->recordedWrites);
        self::assertSame([], $this->approvalsService->recordedWrites, 'the schedule and the other rows stay as they are');
        self::assertSame(AIConversationScheduleStatus::ACTIVE, $schedule->status);
    }

    public function testTheOrderInForceIsRevokedWithItsPermissionsAndTheTaskWaitsForAnApproval(): void
    {
        $schedule = $this->approvalsService->schedulesById[self::SCHEDULE_ID];
        $orderRow = AgentMandatesServiceScheduleStepTest::buildOrderRow(self::ORDER_ID, $schedule);
        $permissionRow = AgentMandatesServiceScheduleStepTest::buildPermissionRow(701, self::ORDER_ID, ConnectionMailSendMandateConstraints::create(31, ['ops@team.test']));
        $this->approvalsService->activeOrderByScheduleId[self::SCHEDULE_ID] = $orderRow;
        $this->approvalsService->permissionRowsByOrderId[self::ORDER_ID] = [$permissionRow];

        $this->mandatesService->revokeMandate($orderRow);

        self::assertSame([['id' => self::ORDER_ID, 'status' => AgentMandate::STATUS_REVOKED, 'rightsOn' => false]], $this->mandatesService->recordedWrites);
        self::assertSame(AgentMandate::STATUS_REVOKED, $permissionRow->status);
        self::assertSame(AIConversationScheduleStatus::PENDING_APPROVAL, $schedule->status);
        self::assertNotNull($this->approvalsService->findProposedOrderOfSchedule(self::SCHEDULE_ID), 'a draft is the way back');
    }

    public function testAMandateIsWrittenWithTheRightsOffAndTheRightsAreBackAfterwards(): void
    {
        $agentMandate = new AgentMandate();
        $agentMandate->id = 5;
        $agentMandate->status = AgentMandate::STATUS_ACTIVE;

        $this->mandatesService->persistWithoutEntityRights($agentMandate);

        self::assertFalse($this->mandatesService->recordedWrites[0]['rightsOn']);
        self::assertTrue(DatabaseRepoEntity::getApplyRightsRestrictions(), 'the rights are back on');
    }

    public function testWithTheRightsOnNoMandateIsCreatedChangedOrDeleted(): void
    {
        foreach ([Role::SUPERADMIN, 'USER'] as $roleName) {
            $this->authenticateWithRole($roleName);
            foreach (['applyCreateRightsQuery', 'applyUpdateRightsQuery', 'applyDeleteRightsQuery'] as $rightsMethod) {
                $queryBuilder = DBAgentMandate::createQueryBuilder(true);
                self::assertTrue(DBAgentMandate::$rightsMethod($queryBuilder), $rightsMethod . ' / ' . $roleName);
                self::assertSame('1 = 0', (string)$queryBuilder->getDQLPart('where'), $rightsMethod . ' / ' . $roleName);
            }
        }
    }

    public function testWithTheRightsOffTheServiceWritesFreely(): void
    {
        $this->authenticateWithRole('USER');
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            foreach (['applyCreateRightsQuery', 'applyUpdateRightsQuery', 'applyDeleteRightsQuery'] as $rightsMethod) {
                $queryBuilder = DBAgentMandate::createQueryBuilder(true);
                self::assertFalse(DBAgentMandate::$rightsMethod($queryBuilder), $rightsMethod);
                self::assertNull($queryBuilder->getDQLPart('where'), $rightsMethod);
            }
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    public function testTheApprovalNoteOfAPausedTaskSaysThatItDoesNotRun(): void
    {
        $schedule = $this->approvalsService->schedulesById[self::SCHEDULE_ID];
        $schedule->status = AIConversationScheduleStatus::PAUSED;

        $waitsLine = AgentTasksMCPPackage::buildApprovalWaitsLine($schedule);

        self::assertStringContainsString('PAUSED and does not run', $waitsLine);
        self::assertStringContainsString('stays paused until the owner resumes it', $waitsLine);
        self::assertStringNotContainsString('the runs keep', $waitsLine, 'a paused task has no runs');

        $schedule->status = AIConversationScheduleStatus::PENDING_APPROVAL;
        self::assertStringContainsString('DRAFT', AgentTasksMCPPackage::buildApprovalWaitsLine($schedule));
        $schedule->status = AIConversationScheduleStatus::ACTIVE;
        self::assertStringContainsString('no run uses it', AgentTasksMCPPackage::buildApprovalWaitsLine($schedule), 'a managed task ended its order with the change');
        $schedule->requiresApprovedOrder = false;
        self::assertStringContainsString('keeps running as it was before', AgentTasksMCPPackage::buildApprovalWaitsLine($schedule), 'only a legacy task keeps running');
    }

    protected function authenticateWithRole(string $roleName): void
    {
        $role = new Role();
        $role->setName($roleName);
        $roles = new Roles();
        $roles->add($role);
        $account = new Account();
        $account->id = 11;
        $account->roles = $roles;
        AuthService::instance()->setAccount($account);
    }
}
