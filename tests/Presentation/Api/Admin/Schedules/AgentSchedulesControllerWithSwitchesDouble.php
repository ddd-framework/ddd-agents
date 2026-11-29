<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin\Schedules;

use DDD\Domain\AI\Services\Conversations\Schedules\AgentScheduleAdministrationService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Presentation\Api\Admin\Schedules\AdminAgentSchedulesTrait;

/**
 * A controller that mounts the schedule routes for an account that may use them, with the application's answers as
 * switches: whether the account may see every account's schedules (the trait's default until the test sets it) and
 * how the owners are named. The schedule administration and the signed-in account are handed in by the test.
 */
class AgentSchedulesControllerWithSwitchesDouble
{
    use AdminAgentSchedulesTrait {
        isAgentSchedulesFleetViewAllowed as protected isAgentSchedulesFleetViewAllowedByDefault;
    }

    /** @var bool|null null = the trait's own answer */
    public ?bool $isFleetViewAllowed = null;

    /** @var array<int, string> */
    public array $ownerLabelsByAccountId = [];

    /** @var int[] */
    public array $ownerAccountIdsAsked = [];

    public int $ownerLabelReads = 0;

    public function __construct(
        public AgentScheduleAdministrationService $agentScheduleAdministrationService,
        public Account $signedInAccount
    ) {
    }

    protected function throwForbiddenUnlessAgentSchedulesAllowed(): void
    {
    }

    protected function isAgentSchedulesFleetViewAllowed(): bool
    {
        return $this->isFleetViewAllowed ?? $this->isAgentSchedulesFleetViewAllowedByDefault();
    }

    protected function findAgentScheduleOwnerLabels(array $accountIds): array
    {
        $this->ownerLabelReads++;
        $this->ownerAccountIdsAsked = $accountIds;
        return $this->ownerLabelsByAccountId;
    }

    protected function findAccountOfAdministeredAgentSchedules(): Account
    {
        return $this->signedInAccount;
    }

    protected function getAgentScheduleAdministrationServiceOfEndpoints(): AgentScheduleAdministrationService
    {
        return $this->agentScheduleAdministrationService;
    }
}
