<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeWriteResults;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Domain\AI\Entities\Conversations\Usage\AgentAIUsageScope;
use DDD\Domain\AI\Services\Chronicles\ChronicleWriterService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Symfony\Commands\Agents\AgentConsoleCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Writes the chronicle of a past range: the DAY entries of every day, then the WEEK, MONTH and YEAR roll-ups of the
 * periods that lie wholly inside the range and are over; per period the areas, then the overall entry. Existing
 * entries are kept unless --rewrite. One entry that fails is reported and the backfill goes on.
 *
 *   php bin/console app:agent:chronicle:backfill --from=2026-09-27 --to=2026-11-25
 *   php bin/console app:agent:chronicle:backfill --from=2026-09-27 --rollupsOnly
 */
#[AsCommand(
    name: 'app:agent:chronicle:backfill',
    description: 'Write the chronicle of a past range: DAY entries, then the WEEK/MONTH/YEAR roll-ups of the periods inside it'
)]
class AgentChronicleBackfillCommand extends AgentConsoleCommand
{
    use ChronicleCommandTrait;

    protected function configure(): void
    {
        $this->addOption('from', null, InputOption::VALUE_REQUIRED, 'First day (Y-m-d)');
        $this->addOption('to', null, InputOption::VALUE_REQUIRED, 'Last day (Y-m-d); default yesterday');
        $this->addOption('areas', null, InputOption::VALUE_REQUIRED, 'Comma-separated areas; default all');
        $this->addOption('rollupsOnly', null, InputOption::VALUE_NONE, 'Skip the DAY entries, write only the roll-ups');
        $this->addOption('noRollups', null, InputOption::VALUE_NONE, 'Write only the DAY entries');
        $this->addOption('rewrite', null, InputOption::VALUE_NONE, 'Replace existing entries');
        $this->addOption('model', null, InputOption::VALUE_REQUIRED, 'AIModel name for the prose; default the writer\'s model');
        $this->configureIgnoreBudgetOption();
    }

    protected function usesDefaultAccountForConsoleWork(): bool
    {
        return true;
    }

    protected function getUsageEnvelopeScope(InputInterface $input): ?string
    {
        return AgentAIUsageScope::ENVELOPE_AI_CHRONICLE_WRITE;
    }

    protected function executeConsoleWork(InputInterface $input, OutputInterface $output): int
    {
        set_time_limit(0);
        $symfonyStyle = new SymfonyStyle($input, $output);
        $firstDay = (string)$input->getOption('from');
        $lastDay = (string)($input->getOption('to') ?: ChroniclePeriod::yesterday());
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $firstDay) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $lastDay) !== 1 || $firstDay > $lastDay) {
            throw new BadRequestException('--from and --to must be days (Y-m-d), --from not after --to');
        }
        /** @var ChronicleWriterService $chronicleWriterService */
        $chronicleWriterService = DDDService::instance()->getService(ChronicleWriterService::class);
        $chronicleWriterService->setAIModelName($input->getOption('model') ?: null);
        $areas = $this->readAreasOption($input);
        $rewrite = (bool)$input->getOption('rewrite');
        $periodTypes = [];
        if (!$input->getOption('rollupsOnly')) {
            $periodTypes[] = ChronicleNode::INTERVAL_DAY;
        }
        if (!$input->getOption('noRollups')) {
            array_push($periodTypes, ChronicleNode::INTERVAL_WEEK, ChronicleNode::INTERVAL_MONTH, ChronicleNode::INTERVAL_YEAR);
        }
        $chronicleNodeWriteResults = new ChronicleNodeWriteResults();
        foreach ($periodTypes as $periodType) {
            $chroniclePeriod = ChroniclePeriod::containing($periodType, $firstDay);
            if ($chroniclePeriod->firstDay < $firstDay && $periodType !== ChronicleNode::INTERVAL_DAY) {
                $chroniclePeriod = $chroniclePeriod->next();
            }
            while ($chroniclePeriod->lastDay <= $lastDay && $chroniclePeriod->isOver()) {
                foreach ($areas as $area) {
                    $chronicleNodeWriteResult = $chronicleWriterService->writeNodeAndReport($area, $chroniclePeriod, ChronicleNode::GENERATED_BY_CONSOLE, null, $rewrite);
                    $chronicleNodeWriteResults->add($chronicleNodeWriteResult);
                    $symfonyStyle->writeln($chronicleNodeWriteResult->toLine());
                }
                $chroniclePeriod = $chroniclePeriod->next();
            }
        }
        $failedCount = $this->writeResults($symfonyStyle, $chronicleNodeWriteResults);
        $symfonyStyle->text($chronicleNodeWriteResults->count() . ' entries, ' . $failedCount . ' failed.');
        return $failedCount === 0 ? Command::SUCCESS : Command::FAILURE;
    }
}
