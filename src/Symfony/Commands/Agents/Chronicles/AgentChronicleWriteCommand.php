<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleFactSheet;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeWriteResult;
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
use Throwable;

/**
 * Writes chronicle entries by hand: the due ones (what the daily scheduled run does), or one interval for the period
 * that contains a day. Runs as the default console account (the area sources read with its rights); its model calls go
 * into one usage envelope.
 *
 *   php bin/console app:agent:chronicle:write --due
 *   php bin/console app:agent:chronicle:write --interval=DAY --date=2026-11-25 --areas=SUPPORT
 *   php bin/console app:agent:chronicle:write --interval=WEEK --date=2026-11-18 --rewrite
 *   php bin/console app:agent:chronicle:write --interval=DAY --date=2026-11-25 --dryRun
 *
 * `--dryRun` builds the fact sheet of every entry the run would write and prints what the model would read
 * ({@see ChronicleFactSheet::toModelText()}), without calling the model and without writing an entry; with `--due` it
 * covers the due entries that do not exist yet.
 */
#[AsCommand(
    name: 'app:agent:chronicle:write',
    description: 'Write chronicle entries: the due ones (--due) or one interval for the period containing --date (areas: all or --areas)'
)]
class AgentChronicleWriteCommand extends AgentConsoleCommand
{
    use ChronicleCommandTrait;

    protected function configure(): void
    {
        $this->addOption('due', null, InputOption::VALUE_NONE, 'Write what is due today (missing DAY entries of the catch-up days, the finished week, month and year)');
        $this->addOption('interval', null, InputOption::VALUE_REQUIRED, 'DAY, WEEK, MONTH or YEAR', ChronicleNode::INTERVAL_DAY);
        $this->addOption('date', null, InputOption::VALUE_REQUIRED, 'A day inside the period (Y-m-d, the chronicle\'s calendar); default yesterday');
        $this->addOption('areas', null, InputOption::VALUE_REQUIRED, 'Comma-separated areas; default all');
        $this->addOption('rewrite', null, InputOption::VALUE_NONE, 'Replace an existing entry of the period');
        $this->addOption('model', null, InputOption::VALUE_REQUIRED, 'AIModel name for the prose; default the writer\'s model');
        $this->addOption('dryRun', null, InputOption::VALUE_NONE, 'Print the fact sheet each entry would be written from (the model\'s input); no model call, nothing written');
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
        /** @var ChronicleWriterService $chronicleWriterService */
        $chronicleWriterService = DDDService::instance()->getService(ChronicleWriterService::class);
        $chronicleWriterService->setAIModelName($input->getOption('model') ?: null);
        $areas = $this->readAreasOption($input);
        if ($areas === []) {
            $symfonyStyle->warning('No chronicle area is registered: nothing to write.');
            return Command::SUCCESS;
        }
        if ($input->getOption('dryRun')) {
            $failedCount = $input->getOption('due')
                ? $this->printFactSheetsOfDueNodes($symfonyStyle, $chronicleWriterService, $areas, (bool)$input->getOption('rewrite'))
                : $this->printFactSheets($symfonyStyle, $chronicleWriterService, $areas, [$this->readPeriodOptions($input)]);
            return $failedCount === 0 ? Command::SUCCESS : Command::FAILURE;
        }
        if ($input->getOption('due')) {
            $chronicleNodeWriteResults = $chronicleWriterService->writeDueNodes(ChronicleNode::GENERATED_BY_CONSOLE, null, $areas);
        } else {
            $chroniclePeriod = $this->readPeriodOptions($input);
            $chronicleNodeWriteResults = new ChronicleNodeWriteResults();
            foreach ($areas as $area) {
                $chronicleNodeWriteResult = $chronicleWriterService->writeNodeAndReport($area, $chroniclePeriod, ChronicleNode::GENERATED_BY_CONSOLE, null, (bool)$input->getOption('rewrite'));
                $chronicleNodeWriteResults->add($chronicleNodeWriteResult);
            }
        }
        return $this->writeResults($symfonyStyle, $chronicleNodeWriteResults) === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @param InputInterface $input
     * @return ChroniclePeriod The period of `--interval` that contains `--date` (default yesterday)
     * @throws BadRequestException An unknown interval
     */
    protected function readPeriodOptions(InputInterface $input): ChroniclePeriod
    {
        $periodType = strtoupper((string)$input->getOption('interval'));
        if (!ChronicleNode::isInterval($periodType)) {
            throw new BadRequestException('--interval must be one of ' . implode(', ', ChronicleNode::INTERVALS));
        }
        $date = (string)($input->getOption('date') ?: ChroniclePeriod::yesterday());
        return ChroniclePeriod::containing($periodType, $date);
    }

    /**
     * The dry run of `--due`: the fact sheets of the due entries that do not exist yet (every due entry with
     * `--rewrite`), {@see ChronicleWriterService::listDueNodes()}.
     *
     * @param SymfonyStyle $symfonyStyle
     * @param ChronicleWriterService $chronicleWriterService
     * @param string[] $areas
     * @param bool $rewrite
     * @return int How many fact sheets could not be built
     */
    protected function printFactSheetsOfDueNodes(SymfonyStyle $symfonyStyle, ChronicleWriterService $chronicleWriterService, array $areas, bool $rewrite): int
    {
        $existingEntryKeys = [];
        if (!$rewrite) {
            foreach ($chronicleWriterService->listDueNodes($areas)->getElements() as $chronicleNodeWriteResult) {
                if ($chronicleNodeWriteResult->nodeId !== null) {
                    $existingEntryKeys[$chronicleNodeWriteResult->area . '|' . $chronicleNodeWriteResult->period] = $chronicleNodeWriteResult->nodeId;
                }
            }
        }
        return $this->printFactSheets($symfonyStyle, $chronicleWriterService, $areas, $chronicleWriterService->findDuePeriods(), $existingEntryKeys);
    }

    /**
     * The dry run: per period and area the fact sheet the writer would hand the model
     * ({@see ChronicleWriterService::composeFactSheet()}, {@see ChronicleFactSheet::toModelText()}). No model call, no
     * entry written. An OVERALL sheet reads the area entries that exist; a sheet that cannot be built is named with its
     * reason.
     *
     * @param SymfonyStyle $symfonyStyle
     * @param ChronicleWriterService $chronicleWriterService
     * @param string[] $areas
     * @param ChroniclePeriod[] $chroniclePeriods
     * @param array<string, int> $existingEntryKeys `<area>|<period>` => the existing entry, left out
     * @return int How many fact sheets could not be built
     */
    public function printFactSheets(
        SymfonyStyle $symfonyStyle,
        ChronicleWriterService $chronicleWriterService,
        array $areas,
        array $chroniclePeriods,
        array $existingEntryKeys = []
    ): int {
        $failedCount = 0;
        foreach ($chroniclePeriods as $chroniclePeriod) {
            foreach ($areas as $area) {
                $chronicleNodeWriteResult = ChronicleNodeWriteResult::create($area, $chroniclePeriod);
                $heading = $area . ' ' . $chronicleNodeWriteResult->period;
                $entryKey = $area . '|' . $chronicleNodeWriteResult->period;
                if (isset($existingEntryKeys[$entryKey])) {
                    $symfonyStyle->writeln($heading . ': exists (entry #' . $existingEntryKeys[$entryKey] . '), skipped');
                    continue;
                }
                $symfonyStyle->section($heading . ' (dry run: no model call, nothing written)');
                try {
                    $symfonyStyle->writeln($chronicleWriterService->composeFactSheet($area, $chroniclePeriod)->toModelText());
                } catch (Throwable $throwable) {
                    $failedCount++;
                    $symfonyStyle->writeln('FAILED: ' . $throwable->getMessage());
                }
            }
        }
        return $failedCount;
    }
}
