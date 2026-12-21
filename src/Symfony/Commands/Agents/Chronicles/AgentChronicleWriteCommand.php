<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents\Chronicles;

use DDD\Domain\AI\Exceptions\Chronicles\ChronicleAreaEntriesMissingException;
use DDD\Domain\AI\Entities\Chronicles\ChronicleFactSheet;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeWriteResult;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeWriteResults;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriods;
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

    /** @var string Why `--due` and `--rewrite` are refused together: the due run writes only what is missing */
    public const string DUE_WITH_REWRITE_REFUSAL = '--rewrite cannot be combined with --due: the due run only writes entries that are missing. Rewrite one period with --interval and --date, or a range with app:agent:chronicle:backfill --rewrite.';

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
        if ($input->getOption('due') && $input->getOption('rewrite')) {
            $symfonyStyle->error(static::DUE_WITH_REWRITE_REFUSAL);
            return Command::INVALID;
        }
        if ($input->getOption('dryRun')) {
            $chroniclePeriod = $input->getOption('due') ? null : $this->readPeriodOptions($input);
            $failedCount = $chroniclePeriod === null
                ? $this->printFactSheetsOfDueNodes($symfonyStyle, $chronicleWriterService, $areas, false)
                : $this->printFactSheetsOfPeriods($symfonyStyle, $chronicleWriterService, $areas, ChroniclePeriods::fromList([$chroniclePeriod]));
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
     * The dry run of `--due`: the fact sheets of the due entries that do not exist yet
     * ({@see ChronicleWriterService::listDueNodes()}). The command calls it with `$rewrite` false (it refuses `--due`
     * with `--rewrite`, {@see self::DUE_WITH_REWRITE_REFUSAL}); `$rewrite` true prints every due entry.
     *
     * @param SymfonyStyle $symfonyStyle
     * @param ChronicleWriterService $chronicleWriterService
     * @param string[] $areas
     * @param bool $rewrite
     * @return int How many fact sheets could not be built
     */
    protected function printFactSheetsOfDueNodes(SymfonyStyle $symfonyStyle, ChronicleWriterService $chronicleWriterService, array $areas, bool $rewrite): int
    {
        return $this->printFactSheetsOfPeriods(
            $symfonyStyle,
            $chronicleWriterService,
            $areas,
            ChroniclePeriods::fromList($chronicleWriterService->findDuePeriods()),
            $rewrite ? null : $chronicleWriterService->listDueNodes($areas)
        );
    }

    /**
     * The dry run: per period and area the fact sheet the writer would hand the model
     * ({@see ChronicleWriterService::composeFactSheet()}, {@see ChronicleFactSheet::toModelText()}). No model call, no
     * entry written. An entry named in `$existingNodes` (a result with a `nodeId`) is skipped; an OVERALL sheet reads
     * the area entries that exist; a sheet that cannot be built is named with its reason. While it runs, the writer
     * answers {@see ChronicleWriterService::isComposingFactSheetsForDryRun()} with true, so an area source that would
     * call a model skips it.
     *
     * @param SymfonyStyle $symfonyStyle
     * @param ChronicleWriterService $chronicleWriterService
     * @param string[] $areas
     * @param ChroniclePeriods $chroniclePeriods
     * @param ChronicleNodeWriteResults|null $existingNodes The entries that exist ({@see ChronicleWriterService::listDueNodes()})
     * @return int How many fact sheets could not be built
     */
    public function printFactSheetsOfPeriods(
        SymfonyStyle $symfonyStyle,
        ChronicleWriterService $chronicleWriterService,
        array $areas,
        ChroniclePeriods $chroniclePeriods,
        ?ChronicleNodeWriteResults $existingNodes = null
    ): int {
        $failedCount = 0;
        $composingFactSheetsForDryRunBefore = $chronicleWriterService->setComposingFactSheetsForDryRun(true);
        try {
            $failedCount = $this->printFactSheetsOfPeriodsInDryRun($symfonyStyle, $chronicleWriterService, $areas, $chroniclePeriods, $existingNodes);
        } finally {
            $chronicleWriterService->setComposingFactSheetsForDryRun($composingFactSheetsForDryRunBefore);
        }
        return $failedCount;
    }

    /**
     * The loop of {@see printFactSheetsOfPeriods()}, run while the writer composes for a dry run
     * ({@see ChronicleWriterService::isComposingFactSheetsForDryRun()}).
     *
     * @param SymfonyStyle $symfonyStyle
     * @param ChronicleWriterService $chronicleWriterService
     * @param string[] $areas
     * @param ChroniclePeriods $chroniclePeriods
     * @param ChronicleNodeWriteResults|null $existingNodes
     * @return int How many fact sheets could not be built
     */
    protected function printFactSheetsOfPeriodsInDryRun(
        SymfonyStyle $symfonyStyle,
        ChronicleWriterService $chronicleWriterService,
        array $areas,
        ChroniclePeriods $chroniclePeriods,
        ?ChronicleNodeWriteResults $existingNodes
    ): int {
        $existingNodeIdsByEntryKey = [];
        foreach ($existingNodes?->getElements() ?? [] as $existingNode) {
            if ($existingNode->nodeId !== null) {
                $existingNodeIdsByEntryKey[$existingNode->area . '|' . $existingNode->period] = $existingNode->nodeId;
            }
        }
        $failedCount = 0;
        foreach ($chroniclePeriods->getElements() as $chroniclePeriod) {
            foreach ($areas as $area) {
                $chronicleNodeWriteResult = ChronicleNodeWriteResult::create($area, $chroniclePeriod);
                $heading = $area . ' ' . $chronicleNodeWriteResult->period;
                $entryKey = $area . '|' . $chronicleNodeWriteResult->period;
                if (isset($existingNodeIdsByEntryKey[$entryKey])) {
                    $symfonyStyle->writeln($heading . ': exists (entry #' . $existingNodeIdsByEntryKey[$entryKey] . '), skipped');
                    continue;
                }
                $symfonyStyle->section($heading . ' (dry run: no model call, nothing written)');
                try {
                    $symfonyStyle->writeln($chronicleWriterService->composeFactSheet($area, $chroniclePeriod)->toModelText());
                } catch (ChronicleAreaEntriesMissingException $chronicleAreaEntriesMissingException) {
                    // an empty chronicle (a first installation): the OVERALL sheet waits for the area entries
                    $symfonyStyle->writeln('NOTICE: ' . $chronicleAreaEntriesMissingException->getMessage());
                } catch (Throwable $throwable) {
                    $failedCount++;
                    $symfonyStyle->writeln('FAILED: ' . $throwable->getMessage());
                }
            }
        }
        return $failedCount;
    }

    /**
     * The dry run over a list of periods and a key map of existing entries.
     *
     * @deprecated since 3.6.2: use {@see printFactSheetsOfPeriods()} (a ChroniclePeriods set, the existing entries as
     *     ChronicleNodeWriteResults)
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
        $existingNodes = new ChronicleNodeWriteResults();
        foreach ($existingEntryKeys as $entryKey => $nodeId) {
            [$area, $period] = array_pad(explode('|', (string)$entryKey, 2), 2, '');
            $existingNode = new ChronicleNodeWriteResult();
            $existingNode->area = $area;
            $existingNode->period = $period;
            $existingNode->nodeId = (int)$nodeId;
            $existingNodes->add($existingNode);
        }
        return $this->printFactSheetsOfPeriods($symfonyStyle, $chronicleWriterService, $areas, ChroniclePeriods::fromList($chroniclePeriods), $existingNodes);
    }
}
