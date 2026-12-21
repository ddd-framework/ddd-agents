<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Chronicles;

use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedules;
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
}
