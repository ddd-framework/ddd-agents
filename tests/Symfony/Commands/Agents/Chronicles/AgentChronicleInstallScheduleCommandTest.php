<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Chronicles;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedules;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Libs\Config;
use DDD\Symfony\Commands\Agents\Chronicles\AgentChronicleInstallScheduleCommand;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The installer finds the existing chronicle schedule by its title, else by the tool its task calls: a host that gave
 * the schedule a title of its own gets it brought up to date instead of a second schedule.
 */
class AgentChronicleInstallScheduleCommandTest extends UnitTestCase
{
    protected function buildSchedules(AIConversationSchedule ...$aiConversationSchedules): AIConversationSchedules
    {
        $schedules = new AIConversationSchedules();
        foreach ($aiConversationSchedules as $aiConversationSchedule) {
            $schedules->add($aiConversationSchedule);
        }
        return $schedules;
    }

    protected function buildSchedule(int $id, string $title, string $task): AIConversationSchedule
    {
        $aiConversationSchedule = new AIConversationSchedule();
        $aiConversationSchedule->id = $id;
        $aiConversationSchedule->title = $title;
        $aiConversationSchedule->task = $task;
        return $aiConversationSchedule;
    }

    public function testAScheduleWithThePackageTitleIsFound(): void
    {
        $command = new AgentChronicleInstallScheduleCommand();
        $schedules = $this->buildSchedules(
            $this->buildSchedule(1, 'Weekly report', 'Write the weekly report.'),
            $this->buildSchedule(2, AgentChronicleInstallScheduleCommand::SCHEDULE_TITLE, 'An older task text.')
        );

        self::assertSame(2, $command->findChronicleSchedule($schedules)?->id);
    }

    public function testAScheduleWithARenamedTitleIsFoundByTheToolItsTaskCalls(): void
    {
        $command = new AgentChronicleInstallScheduleCommand();
        $schedules = $this->buildSchedules(
            $this->buildSchedule(1, 'Weekly report', 'Write the weekly report.'),
            $this->buildSchedule(3, 'Chronik schreiben', AgentChronicleInstallScheduleCommand::SCHEDULE_TASK)
        );

        self::assertStringContainsString(AgentChronicleInstallScheduleCommand::SCHEDULE_TASK_MARKER, AgentChronicleInstallScheduleCommand::SCHEDULE_TASK);
        self::assertSame(3, $command->findChronicleSchedule($schedules)?->id);
    }

    public function testNoChronicleScheduleIsFoundAmongOthers(): void
    {
        $command = new AgentChronicleInstallScheduleCommand();
        $schedules = $this->buildSchedules($this->buildSchedule(1, 'Weekly report', 'Write the weekly report.'));

        self::assertNull($command->findChronicleSchedule($schedules));
    }

    public function testAHostTaskTextThatCallsTheToolIsKept(): void
    {
        $command = new AgentChronicleInstallScheduleCommand();
        $hostTaskText = 'Chronik schreiben: rufe writeDueChronicleNodes einmal auf und berichte kurz.';

        self::assertNull($command->findReplacementTaskText($this->buildSchedule(3, 'Chronik schreiben', $hostTaskText)));
        self::assertNull($command->findReplacementTaskText($this->buildSchedule(4, AgentChronicleInstallScheduleCommand::SCHEDULE_TITLE, AgentChronicleInstallScheduleCommand::SCHEDULE_TASK)));
    }

    public function testAMissingOrForeignTaskTextIsReplacedByThePackageText(): void
    {
        $command = new AgentChronicleInstallScheduleCommand();

        self::assertSame(AgentChronicleInstallScheduleCommand::SCHEDULE_TASK, $command->findReplacementTaskText($this->buildSchedule(2, AgentChronicleInstallScheduleCommand::SCHEDULE_TITLE, '')));
        self::assertSame(AgentChronicleInstallScheduleCommand::SCHEDULE_TASK, $command->findReplacementTaskText($this->buildSchedule(2, AgentChronicleInstallScheduleCommand::SCHEDULE_TITLE, 'An older task text.')));
    }

    public function testAFinishedOrCancelledScheduleDoesNotCount(): void
    {
        $command = new AgentChronicleInstallScheduleCommand();
        $cancelledSchedule = $this->buildSchedule(5, AgentChronicleInstallScheduleCommand::SCHEDULE_TITLE, AgentChronicleInstallScheduleCommand::SCHEDULE_TASK);
        $cancelledSchedule->status = AIConversationScheduleStatus::CANCELLED;
        $doneSchedule = $this->buildSchedule(6, 'Chronik schreiben', AgentChronicleInstallScheduleCommand::SCHEDULE_TASK);
        $doneSchedule->status = AIConversationScheduleStatus::DONE;
        $pausedSchedule = $this->buildSchedule(7, 'Chronik schreiben', AgentChronicleInstallScheduleCommand::SCHEDULE_TASK);
        $pausedSchedule->status = AIConversationScheduleStatus::PAUSED;

        self::assertNull($command->findChronicleSchedule($this->buildSchedules($cancelledSchedule, $doneSchedule)));
        self::assertSame(7, $command->findChronicleSchedule($this->buildSchedules($cancelledSchedule, $doneSchedule, $pausedSchedule))?->id);
    }

    public function testOnlyAScheduleOfTheTargetedAccountAndSpaceCounts(): void
    {
        $command = new AgentChronicleInstallScheduleCommand();
        $account = new Account();
        $account->id = 10;
        $agentSpace = new AgentSpace();
        $agentSpace->id = 20;
        $otherAccountSchedule = $this->buildSchedule(1, AgentChronicleInstallScheduleCommand::SCHEDULE_TITLE, AgentChronicleInstallScheduleCommand::SCHEDULE_TASK);
        $otherAccountSchedule->accountId = 11;
        $otherAccountSchedule->agentSpaceId = null;
        $spaceSchedule = $this->buildSchedule(2, AgentChronicleInstallScheduleCommand::SCHEDULE_TITLE, AgentChronicleInstallScheduleCommand::SCHEDULE_TASK);
        $spaceSchedule->accountId = 11;
        $spaceSchedule->agentSpaceId = 20;
        $accountSchedule = $this->buildSchedule(3, AgentChronicleInstallScheduleCommand::SCHEDULE_TITLE, AgentChronicleInstallScheduleCommand::SCHEDULE_TASK);
        $accountSchedule->accountId = 10;
        $accountSchedule->agentSpaceId = null;
        $schedules = $this->buildSchedules($otherAccountSchedule, $spaceSchedule, $accountSchedule);

        self::assertSame(3, $command->findChronicleScheduleOfScope($schedules, $account, null)?->id);
        self::assertSame(2, $command->findChronicleScheduleOfScope($schedules, $account, $agentSpace)?->id);
        self::assertNull($command->findChronicleScheduleOfScope($this->buildSchedules($otherAccountSchedule), $account, null));
    }

    public function testTheScheduleTitleComesFromTheSetting(): void
    {
        $command = new AgentChronicleInstallScheduleCommand();
        Config::overrideSettingForTest('AI.chronicle.scheduleTitle', 'Chronik schreiben');
        try {
            self::assertSame('Chronik schreiben', $command->findScheduleTitle());
            $renamedSchedule = $this->buildSchedule(8, 'Chronik schreiben', 'Eigener Text ohne Werkzeugnamen.');
            self::assertSame(8, $command->findChronicleSchedule($this->buildSchedules($renamedSchedule))?->id, 'found by the configured title');
        } finally {
            Config::resetSettingOverridesForTest();
        }
        self::assertSame(AgentChronicleInstallScheduleCommand::SCHEDULE_TITLE, $command->findScheduleTitle());
    }

    public function testReplaceTaskReplacesAHostTaskTextThatCallsTheTool(): void
    {
        $command = new AgentChronicleInstallScheduleCommand();
        $hostTaskText = 'Chronik schreiben: rufe writeDueChronicleNodes auf (Skill Chronicle.Review).';
        $schedule = $this->buildSchedule(3, 'Chronik schreiben', $hostTaskText);

        self::assertTrue($command->getDefinition()->hasOption(AgentChronicleInstallScheduleCommand::OPTION_REPLACE_TASK));
        self::assertNull($command->findReplacementTaskTextOfReinstall($schedule, false), 'without the option the host text stays');
        self::assertSame(AgentChronicleInstallScheduleCommand::SCHEDULE_TASK, $command->findReplacementTaskTextOfReinstall($schedule, true));
        self::assertNull($command->findReplacementTaskTextOfReinstall(
            $this->buildSchedule(4, 'Chronik schreiben', AgentChronicleInstallScheduleCommand::SCHEDULE_TASK),
            true
        ), 'the package text is not written again');
    }
}
