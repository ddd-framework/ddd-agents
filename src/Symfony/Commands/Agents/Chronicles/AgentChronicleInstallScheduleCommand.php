<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents\Chronicles;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedules;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Services\Conversations\AIConversationSchedulesService;
use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\AI\Services\Mandates\AgentScheduleApprovalsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Symfony\Commands\Agents\AgentConsoleCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Installs the daily chronicle run: one scheduled task of an account that reads every agent row
 * ({@see AgentAccountRightsService::isAccountReaderOfAllAgentRows()}), at the slot of `AI.chronicle.scheduleCron` in
 * `AI.chronicle.scheduleTimezone`, whose run calls `writeDueChronicleNodes` once. In the space `--agentSpaceId` (or the
 * host's space options) names, else at account level. Idempotent: an existing chronicle schedule
 * ({@see findChronicleSchedule()}: the title {@see SCHEDULE_TITLE}, else a task that calls
 * {@see SCHEDULE_TASK_MARKER}, so a schedule a host renamed is found too) is reported (a package task text brought up to
 * date, a host's own task text that calls the tool kept), not created again. `--fireNow` fires it once (the run-now rule: once an hour).
 *
 * Approved orders: a new schedule waits for its order's approval; the installer records the go given outside the
 * screen with `--approvedByAccountId` (required for a new install; the order holds no outward permission — the run
 * writes chronicle entries only).
 *
 *   php bin/console app:agent:chronicle:install-schedule --accountId=1 --approvedByAccountId=1
 *   php bin/console app:agent:chronicle:install-schedule --accountId=1 --approvedByAccountId=1 --fireNow
 */
#[AsCommand(
    name: 'app:agent:chronicle:install-schedule',
    description: 'Install the daily chronicle schedule of an account; idempotent (title or task); --fireNow runs it once'
)]
class AgentChronicleInstallScheduleCommand extends AgentConsoleCommand
{
    /** @var string The title of a new schedule, and the first key an existing one is found by */
    public const string SCHEDULE_TITLE = 'Write the chronicle';

    /**
     * @var string The tool every chronicle run calls: a schedule whose task names it is the chronicle schedule whatever
     * its title ({@see findChronicleSchedule()})
     */
    public const string SCHEDULE_TASK_MARKER = 'writeDueChronicleNodes';

    /** @var string The daily slot when `AI.chronicle.scheduleCron` names none */
    public const string DEFAULT_SCHEDULE_CRON = '30 5 * * *';

    /** @var string The run's mission */
    public const string SCHEDULE_TASK = 'Write the chronicle: call writeDueChronicleNodes once (skill Agent.Chronicle). Report in one or two sentences how many entries were written and name every FAILED line with its period and area. Do nothing else.';

    /**
     * @var string[] Task texts earlier package versions installed: a reinstall replaces them with {@see self::SCHEDULE_TASK}
     *     (any other text that calls {@see self::SCHEDULE_TASK_MARKER} is the host's and stays)
     */
    public const array PREVIOUS_SCHEDULE_TASKS = [];

    /** @var string Option: a reinstall replaces the stored task text with {@see self::SCHEDULE_TASK} whatever it says */
    public const string OPTION_REPLACE_TASK = 'replaceTask';

    /** @var string[] The statuses of a schedule that counts as the existing chronicle schedule ({@see isLiveSchedule()}) */
    public const array LIVE_SCHEDULE_STATUSES = [
        AIConversationScheduleStatus::ACTIVE,
        AIConversationScheduleStatus::PENDING_APPROVAL,
        AIConversationScheduleStatus::PAUSED,
    ];

    /** @var float One run: a few dozen model calls of the writer plus the run's own turn */
    public const float PER_RUN_COST_CAP_USD = 3.0;

    protected function configure(): void
    {
        $this->addOption('accountId', null, InputOption::VALUE_REQUIRED, 'The account that owns the schedule (a reader of every agent row)');
        $this->addOption('approvedByAccountId', null, InputOption::VALUE_REQUIRED, 'The account that gave the go for the task (approves its order; required for a new install)');
        $this->addOption('fireNow', null, InputOption::VALUE_NONE, 'Fire the schedule once now (after installing it)');
        $this->addOption(static::OPTION_REPLACE_TASK, null, InputOption::VALUE_NONE, 'Replace the task text of an existing schedule with the package task, also a host text that calls writeDueChronicleNodes');
        $this->configureAgentSpaceOptions();
    }

    protected function liftsEntityRightsRestrictions(): bool
    {
        return true;
    }

    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        $symfonyStyle = new SymfonyStyle($input, $output);
        $accountId = (int)$input->getOption('accountId');
        if ($accountId <= 0) {
            $symfonyStyle->error('--accountId is required');
            return Command::INVALID;
        }
        $approvedByAccountId = (int)$input->getOption('approvedByAccountId');
        $accountsService = Account::getService();
        $throwErrorsBefore = $accountsService->disableThrowErrors();
        try {
            $account = $accountsService->find($accountId);
        } finally {
            $accountsService->restoreThrowErrors($throwErrorsBefore);
        }
        /** @var AgentAccountRightsService $agentAccountRightsService */
        $agentAccountRightsService = DDDService::instance()->getService(AgentAccountRightsService::class);
        if (!$account instanceof Account || !$agentAccountRightsService->isAccountReaderOfAllAgentRows($account)) {
            $symfonyStyle->error('account #' . $accountId . ' does not exist or does not read every agent row');
            return Command::INVALID;
        }
        $this->actAsAccount($account);
        $agentSpace = $this->resolveAgentSpaceFromInput($input);
        /** @var AIConversationSchedulesService $aiConversationSchedulesService */
        $aiConversationSchedulesService = DDDService::instance()->getService(AIConversationSchedulesService::class);
        /** @var AgentScheduleApprovalsService $agentScheduleApprovalsService */
        $agentScheduleApprovalsService = DDDService::instance()->getService(AgentScheduleApprovalsService::class);
        $existingSchedules = $agentSpace !== null
            ? $aiConversationSchedulesService->findSchedulesOfAgentSpace($agentSpace)
            : $aiConversationSchedulesService->findSchedulesOfAccountWithoutAgentSpace($account);
        $schedule = $this->findChronicleScheduleOfScope($existingSchedules, $account, $agentSpace);
        if ($schedule instanceof AIConversationSchedule) {
            // a reinstall brings a package task text up to date (skill and tool names change with the package);
            // a host's own text that still calls the tool stays
            $replacementTaskText = $this->findReplacementTaskTextOfReinstall(
                $schedule,
                (bool)$input->getOption(static::OPTION_REPLACE_TASK)
            );
            if ($replacementTaskText !== null) {
                $schedule->task = $replacementTaskText;
                $aiConversationSchedulesService->persistScheduleEdit($schedule, ['task']);
                $symfonyStyle->writeln('Updated: the task text of schedule #' . $schedule->id);
                if ($schedule->isManagedByApprovedOrder() && $schedule->isPendingApproval()) {
                    if ($approvedByAccountId > 0) {
                        if (!$this->approveOrder($agentScheduleApprovalsService, $schedule, $approvedByAccountId, $symfonyStyle)) {
                            return Command::FAILURE;
                        }
                    } else {
                        $symfonyStyle->writeln('Waits: the changed task needs the owner\'s approval (or rerun with --approvedByAccountId)');
                    }
                }
            }
            $symfonyStyle->writeln('Exists: schedule #' . $schedule->id . ' (' . $schedule->status . ', ' . ($schedule->schedule ?? '?') . ' ' . ($schedule->timezone ?? 'UTC') . ', next ' . ($schedule->nextRunAt?->format('Y-m-d H:i') ?? '-') . ' UTC)');
        } else {
            if ($approvedByAccountId <= 0) {
                $symfonyStyle->error('--approvedByAccountId is required for a new install (the account that gave the go for the task)');
                return Command::INVALID;
            }
            $schedule = AIConversationSchedule::newInstance();
            $schedule->accountId = (int)$account->id;
            if ($agentSpace !== null) {
                $schedule->agentSpaceId = (int)$agentSpace->id;
            }
            $schedule->initiatorType = AIConversationSchedule::INITIATOR_TYPE_ADMIN;
            $schedule->title = $this->findScheduleTitle();
            $schedule->task = static::SCHEDULE_TASK;
            $schedule->schedule = $this->findScheduleCron();
            $schedule->timezone = $this->findScheduleTimezone();
            $schedule->reportChannel = AIConversationSchedule::REPORT_CHANNEL_CHAT;
            $schedule->perRunCostCapUsd = static::PER_RUN_COST_CAP_USD;
            $schedule = $aiConversationSchedulesService->createSchedule($schedule);
            if (!$this->approveOrder($agentScheduleApprovalsService, $schedule, $approvedByAccountId, $symfonyStyle)) {
                return Command::FAILURE;
            }
            $symfonyStyle->writeln('Created: schedule #' . $schedule->id . ' (' . $schedule->status . ', ' . $schedule->schedule . ' ' . $schedule->timezone . ', next ' . ($schedule->nextRunAt?->format('Y-m-d H:i') ?? '-') . ' UTC)');
        }
        if ($input->getOption('fireNow')) {
            $runConversation = $aiConversationSchedulesService->fireScheduleNow($schedule);
            $symfonyStyle->writeln($runConversation !== null
                ? 'Fired: run conversation #' . $runConversation->id
                : 'Not fired (the run-now rule refused: once an hour, ACTIVE only, or a run is in progress)');
        }
        return Command::SUCCESS;
    }

    /**
     * The existing chronicle schedule among the live ones ({@see self::LIVE_SCHEDULE_STATUSES}): the one titled
     * `AI.chronicle.scheduleTitle` or {@see self::SCHEDULE_TITLE} (also a schedule an earlier version installed), else the first whose task names {@see self::SCHEDULE_TASK_MARKER} (a host that gave the schedule a
     * title of its own).
     *
     * @param AIConversationSchedules $aiConversationSchedules
     * @return AIConversationSchedule|null
     */
    public function findChronicleSchedule(AIConversationSchedules $aiConversationSchedules): ?AIConversationSchedule
    {
        $liveSchedules = AIConversationSchedules::newInstance();
        foreach ($aiConversationSchedules->getElements() as $aiConversationSchedule) {
            if ($this->isLiveSchedule($aiConversationSchedule)) {
                $liveSchedules->add($aiConversationSchedule);
            }
        }
        $scheduleByTitle = $this->findScheduleByTitle($liveSchedules);
        if ($scheduleByTitle instanceof AIConversationSchedule) {
            return $scheduleByTitle;
        }
        foreach ($liveSchedules->getElements() as $aiConversationSchedule) {
            if (str_contains((string)($aiConversationSchedule->task ?? ''), static::SCHEDULE_TASK_MARKER)) {
                return $aiConversationSchedule;
            }
        }
        return null;
    }

    /**
     * The existing chronicle schedule of the scope the command installs into: {@see findChronicleSchedule()} over the
     * schedules of `$account` in `$agentSpace` (null = the account's schedules without a space) only, so a schedule of
     * another account or another space never counts.
     *
     * @param AIConversationSchedules $aiConversationSchedules
     * @param Account $account
     * @param AgentSpace|null $agentSpace
     * @return AIConversationSchedule|null
     */
    public function findChronicleScheduleOfScope(
        AIConversationSchedules $aiConversationSchedules,
        Account $account,
        ?AgentSpace $agentSpace
    ): ?AIConversationSchedule {
        $agentSpaceId = $agentSpace !== null ? (int)$agentSpace->id : null;
        $schedulesOfScope = AIConversationSchedules::newInstance();
        foreach ($aiConversationSchedules->getElements() as $aiConversationSchedule) {
            $scheduleAgentSpaceId = isset($aiConversationSchedule->agentSpaceId) ? (int)$aiConversationSchedule->agentSpaceId : null;
            if ($scheduleAgentSpaceId !== $agentSpaceId) {
                continue;
            }
            // a space's schedule belongs to the space whoever created it; an account-level one to its account only
            if ($agentSpaceId === null && (int)($aiConversationSchedule->accountId ?? 0) !== (int)$account->id) {
                continue;
            }
            $schedulesOfScope->add($aiConversationSchedule);
        }
        return $this->findChronicleSchedule($schedulesOfScope);
    }

    /**
     * Whether a schedule still runs or can run again, so it counts as the chronicle schedule: ACTIVE, PENDING_APPROVAL or
     * PAUSED. A finished, expired, cancelled or archived one does not (a reinstall creates a new one).
     *
     * @param AIConversationSchedule $aiConversationSchedule
     * @return bool
     */
    protected function isLiveSchedule(AIConversationSchedule $aiConversationSchedule): bool
    {
        return in_array($aiConversationSchedule->status, static::LIVE_SCHEDULE_STATUSES, true);
    }

    /**
     * @return string The title of a new chronicle schedule: `AI.chronicle.scheduleTitle`, else {@see self::SCHEDULE_TITLE}
     */
    public function findScheduleTitle(): string
    {
        $scheduleTitle = Config::getSetting('AI.chronicle.scheduleTitle');
        return is_string($scheduleTitle) && trim($scheduleTitle) !== '' ? trim($scheduleTitle) : static::SCHEDULE_TITLE;
    }

    /**
     * The task text a reinstall writes into an existing chronicle schedule, or null to keep the stored one. A text that
     * is empty, does not call {@see self::SCHEDULE_TASK_MARKER} or is one of the package's earlier texts
     * ({@see self::PREVIOUS_SCHEDULE_TASKS}) is replaced by {@see self::SCHEDULE_TASK}; a host's own text that calls the
     * tool is kept.
     *
     * @param AIConversationSchedule $aiConversationSchedule
     * @return string|null
     */
    public function findReplacementTaskText(AIConversationSchedule $aiConversationSchedule): ?string
    {
        $storedTaskText = trim((string)($aiConversationSchedule->task ?? ''));
        if ($storedTaskText === static::SCHEDULE_TASK) {
            return null;
        }
        if ($storedTaskText === ''
            || !str_contains($storedTaskText, static::SCHEDULE_TASK_MARKER)
            || in_array($storedTaskText, static::PREVIOUS_SCHEDULE_TASKS, true)
        ) {
            return static::SCHEDULE_TASK;
        }
        return null;
    }

    /**
     * The task text a reinstall writes: with `--replaceTask` ({@see self::OPTION_REPLACE_TASK}) always
     * {@see self::SCHEDULE_TASK} unless the stored text is already it, without it {@see self::findReplacementTaskText()}.
     *
     * @param AIConversationSchedule $aiConversationSchedule
     * @param bool $replaceHostTaskText Whether a host's own text that calls the tool is replaced too
     * @return string|null The text to write, or null to keep the stored one
     */
    public function findReplacementTaskTextOfReinstall(
        AIConversationSchedule $aiConversationSchedule,
        bool $replaceHostTaskText
    ): ?string {
        if ($replaceHostTaskText) {
            return trim((string)($aiConversationSchedule->task ?? '')) === static::SCHEDULE_TASK ? null : static::SCHEDULE_TASK;
        }
        return $this->findReplacementTaskText($aiConversationSchedule);
    }

    /**
     * @param AIConversationSchedules $aiConversationSchedules
     * @return AIConversationSchedule|null The schedule titled `AI.chronicle.scheduleTitle` or {@see self::SCHEDULE_TITLE}
     */
    protected function findScheduleByTitle(AIConversationSchedules $aiConversationSchedules): ?AIConversationSchedule
    {
        $scheduleTitles = array_unique([$this->findScheduleTitle(), static::SCHEDULE_TITLE]);
        foreach ($aiConversationSchedules->getElements() as $aiConversationSchedule) {
            if (in_array($aiConversationSchedule->title ?? null, $scheduleTitles, true)) {
                return $aiConversationSchedule;
            }
        }
        return null;
    }

    /**
     * @return string The slot of the daily run (`AI.chronicle.scheduleCron`)
     */
    protected function findScheduleCron(): string
    {
        $scheduleCron = Config::getSetting('AI.chronicle.scheduleCron');
        return is_string($scheduleCron) && trim($scheduleCron) !== '' ? trim($scheduleCron) : static::DEFAULT_SCHEDULE_CRON;
    }

    /**
     * @return string The zone of the slot (`AI.chronicle.scheduleTimezone`, else UTC)
     */
    protected function findScheduleTimezone(): string
    {
        $scheduleTimezone = Config::getSetting('AI.chronicle.scheduleTimezone');
        return is_string($scheduleTimezone) && trim($scheduleTimezone) !== '' ? trim($scheduleTimezone) : 'UTC';
    }

    /**
     * Approves the schedule's order with the go of `$approvedByAccountId` (no outward permission).
     *
     * @param AgentScheduleApprovalsService $agentScheduleApprovalsService
     * @param AIConversationSchedule $schedule
     * @param int $approvedByAccountId
     * @param SymfonyStyle $symfonyStyle
     * @return bool Whether the order was approved
     */
    protected function approveOrder(
        AgentScheduleApprovalsService $agentScheduleApprovalsService,
        AIConversationSchedule $schedule,
        int $approvedByAccountId,
        SymfonyStyle $symfonyStyle
    ): bool {
        $scheduleOrderApprovalOutcome = $agentScheduleApprovalsService->grantOrderByConsole($schedule, $approvedByAccountId);
        if (!$scheduleOrderApprovalOutcome->approved) {
            $symfonyStyle->error('The order of schedule #' . $schedule->id . ' was not approved: ' . $scheduleOrderApprovalOutcome->refusalText);
            return false;
        }
        $symfonyStyle->writeln('Approved: order #' . $scheduleOrderApprovalOutcome->orderMandateId . ' of schedule #' . $schedule->id . ' (go of account #' . $approvedByAccountId . ')');
        return true;
    }
}
