<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Mandates;

use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\Constraints\ConnectionMailSendMandateConstraints;
use DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes\AgentMandatesRepoRecordingQueries;
use DDD\Tests\Agents\Domain\AI\Services\Mandates\Probes\AgentMandatesServiceOverRecordingRepo;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Rule 3 of the approved orders: the rows of a schedule's order are never read as account mandates. The account's
 * lookups (the gate's active mandate, the list a host authorizes from, the supersede of a new grant) leave them out;
 * only a caller that asks for them gets them; a schedule-bound row never supersedes an account mandate.
 */
class AgentMandatesServiceScheduleRowsLookupTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        AgentMandatesRepoRecordingQueries::$recordedDql = [];
        AgentMandatesRepoRecordingQueries::$storedMandates = [
            AgentMandatesServiceScheduleStepTest::buildPermissionRow(701, 700, ConnectionMailSendMandateConstraints::create(31, ['ops@team.test'])),
            static::buildStandingMandate(),
        ];
    }

    public function testTheListOfAnAccountLeavesTheRowsOfApprovedOrdersOut(): void
    {
        $agentMandates = (new AgentMandatesServiceOverRecordingRepo())->findMandatesForAccount(12);

        self::assertStringContainsString('.scopeType <> :scheduleScopeType', AgentMandatesRepoRecordingQueries::$recordedDql[0]);
        self::assertCount(1, $agentMandates->getElements());
        self::assertSame(AgentMandate::SCOPE_UNLIMITED, $agentMandates->first()->scopeType);
    }

    public function testAScreenThatShowsThemAsksForThem(): void
    {
        $agentMandates = (new AgentMandatesServiceOverRecordingRepo())->findMandatesForAccount(12, null, true);

        self::assertStringNotContainsString('scheduleScopeType', AgentMandatesRepoRecordingQueries::$recordedDql[0]);
        self::assertCount(2, $agentMandates->getElements());
    }

    public function testTheGateNeverFindsARowOfAnApprovedOrder(): void
    {
        (new AgentMandatesServiceOverRecordingRepo())->findActiveMandateFor(12, null, AgentMandate::ACTION_STANDING_AUTOMATION);

        self::assertStringContainsString('.scopeType <> :scheduleScopeType', AgentMandatesRepoRecordingQueries::$recordedDql[0]);
    }

    public function testARowOfAnOrderNeverSupersedesAnAccountMandate(): void
    {
        $scheduleRow = AgentMandatesRepoRecordingQueries::$storedMandates[0];
        $standingMandate = static::buildStandingMandate();

        self::assertFalse($standingMandate->isSupersededBy($scheduleRow));
        self::assertFalse($scheduleRow->isSupersededBy($standingMandate));
        self::assertTrue($scheduleRow->isScheduleBound());
    }

    protected static function buildStandingMandate(): AgentMandate
    {
        $agentMandate = new AgentMandate();
        $agentMandate->id = 650;
        $agentMandate->accountId = 12;
        $agentMandate->scopeType = AgentMandate::SCOPE_UNLIMITED;
        $agentMandate->actionClass = AgentMandate::ACTION_STANDING_AUTOMATION;
        $agentMandate->status = AgentMandate::STATUS_ACTIVE;
        return $agentMandate;
    }
}
