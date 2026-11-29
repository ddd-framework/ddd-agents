<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Schedules;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\Schedules\AgentScheduleAdministrationService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Presentation\Mcp\Client\Agents\AgentTasksMCPPackage;

/**
 * The schedule administration with its three collaborators handed in by the test: the schedules service, the
 * conversations service and the agent's schedule tools.
 */
class ScheduleAdministrationServiceWithScriptedCollaboratorsDouble extends AgentScheduleAdministrationService
{
    public function __construct(
        public SchedulesServiceWithScriptedSchedulesDouble $scriptedSchedulesService,
        public ConversationsServiceRecordingScheduleRunReadsDouble $scriptedConversationsService,
        public ScheduleToolsRecordingCallsDouble $scriptedScheduleTools
    ) {
    }

    protected function getSchedulesService(): AIConversationSchedulesService
    {
        return $this->scriptedSchedulesService;
    }

    protected function getConversationsService(): AIConversationsService
    {
        return $this->scriptedConversationsService;
    }

    protected function getScheduleTools(): AgentTasksMCPPackage
    {
        return $this->scriptedScheduleTools;
    }

    /** @var Account[] the accounts that exist, by id: the owners a schedule of another account is administered as */
    public array $storedAccountsById = [];

    /** @var string[] `<signed-in account> <operation> <schedule> of <owner>` for each administration of another account's schedule */
    public array $loggedAdministrationsOfOtherAccounts = [];

    protected function findOwnerAccountOfSchedule(AIConversationSchedule $schedule): ?Account
    {
        return $this->storedAccountsById[$schedule->accountId ?? 0] ?? null;
    }

    protected function logAdministrationOfScheduleOfOtherAccount(AIConversationSchedule $schedule, Account $account, string $operation): void
    {
        $this->loggedAdministrationsOfOtherAccounts[] = "{$account->id} {$operation} {$schedule->id} of {$schedule->accountId}";
    }
}
