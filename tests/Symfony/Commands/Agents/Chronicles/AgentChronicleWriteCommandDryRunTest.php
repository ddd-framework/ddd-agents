<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Chronicles;

use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Domain\AI\Entities\Chronicles\ChronicleFactSheet;
use DDD\Domain\AI\Exceptions\Chronicles\ChronicleAreaEntriesMissingException;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeWriteResult;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeWriteResults;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriods;
use DDD\Domain\AI\Services\Chronicles\ChronicleAreasService;
use DDD\Domain\AI\Services\Chronicles\ChronicleWriterService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Symfony\Commands\Agents\Chronicles\AgentChronicleWriteCommand;
use DDD\Tests\Agents\Domain\AI\Services\Chronicles\ChronicleAreaSourceDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * `app:agent:chronicle:write --dryRun` prints the fact sheet the model would read, per area and period, without a
 * model call and without writing; an existing entry of a due period is skipped; a sheet that cannot be built is named.
 */
class AgentChronicleWriteCommandDryRunTest extends IntegrationTestCase
{
    protected ChronicleAreasService $chronicleAreasService;

    protected function setUp(): void
    {
        parent::setUp();
        static::bootTestKernel();
        /** @var ChronicleAreasService $chronicleAreasService */
        $chronicleAreasService = DDDService::instance()->getService(ChronicleAreasService::class);
        $this->chronicleAreasService = $chronicleAreasService;
    }

    protected function onTearDown(): void
    {
        $this->chronicleAreasService->setChronicleAreaSources([]);
    }

    public function testTheDryRunPrintsTheFactSheetsAndWritesNothing(): void
    {
        $areaSource = new ChronicleAreaSourceDouble('SALES');
        $this->chronicleAreasService->setChronicleAreaSources([$areaSource]);
        /** @var ChronicleWriterService $chronicleWriterService */
        $chronicleWriterService = DDDService::instance()->getService(ChronicleWriterService::class);
        $chroniclePeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, '2026-11-25');
        $existingDayKey = 'SALES|' . ChronicleNodeWriteResult::create('SALES', $chroniclePeriod->previous())->period;
        $bufferedOutput = new BufferedOutput();
        $symfonyStyle = new SymfonyStyle(new ArrayInput([]), $bufferedOutput);

        $failedCount = (new AgentChronicleWriteCommand())->printFactSheets(
            $symfonyStyle,
            $chronicleWriterService,
            ['SALES', 'UNKNOWN'],
            [$chroniclePeriod->previous(), $chroniclePeriod],
            [$existingDayKey => 41]
        );

        $printed = $bufferedOutput->fetch();
        self::assertCount(1, $areaSource->askedPeriods, 'only the period without an entry is composed');
        self::assertStringContainsString('dry run: no model call, nothing written', $printed);
        self::assertStringContainsString('exists (entry #41), skipped', $printed);
        self::assertStringContainsString($chronicleWriterService->composeFactSheet('SALES', $chroniclePeriod)->toModelText(), $printed);
        self::assertSame(2, $failedCount, 'an area without a source fails in both periods');
        self::assertStringContainsString('FAILED: no source is registered for the chronicle area "UNKNOWN"', $printed);
    }

    public function testTheCommandOffersTheDryRunOption(): void
    {
        self::assertTrue((new AgentChronicleWriteCommand())->getDefinition()->hasOption('dryRun'));
    }

    public function testThePeriodSetFormSkipsExistingEntriesLikeTheDeprecatedForm(): void
    {
        $areaSource = new ChronicleAreaSourceDouble('SALES');
        $this->chronicleAreasService->setChronicleAreaSources([$areaSource]);
        /** @var ChronicleWriterService $chronicleWriterService */
        $chronicleWriterService = DDDService::instance()->getService(ChronicleWriterService::class);
        $chroniclePeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, '2026-11-25');
        $existingNode = ChronicleNodeWriteResult::create('SALES', $chroniclePeriod->previous());
        $existingNode->nodeId = 41;
        $existingNodes = new ChronicleNodeWriteResults();
        $existingNodes->add($existingNode);
        $bufferedOutput = new BufferedOutput();
        $symfonyStyle = new SymfonyStyle(new ArrayInput([]), $bufferedOutput);

        $failedCount = (new AgentChronicleWriteCommand())->printFactSheetsOfPeriods(
            $symfonyStyle,
            $chronicleWriterService,
            ['SALES'],
            ChroniclePeriods::fromList([$chroniclePeriod->previous(), $chroniclePeriod]),
            $existingNodes
        );

        self::assertSame(0, $failedCount);
        self::assertCount(1, $areaSource->askedPeriods, 'only the period without an entry is composed');
        self::assertSame([true], $areaSource->dryRunAnswers, 'the area source learns that it composes for a dry run');
        self::assertFalse($chronicleWriterService->isComposingFactSheetsForDryRun(), 'the flag is restored afterwards');
        self::assertStringContainsString('exists (entry #41), skipped', $bufferedOutput->fetch());
    }

    public function testDueWithRewriteIsRefusedBeforeAnyWork(): void
    {
        $areaSource = new ChronicleAreaSourceDouble('SALES');
        $this->chronicleAreasService->setChronicleAreaSources([$areaSource]);
        $commandTester = new CommandTester(new AgentChronicleWriteCommand());

        $exitCode = $commandTester->execute(['--due' => true, '--rewrite' => true, '--dryRun' => true]);

        self::assertSame(Command::INVALID, $exitCode);
        self::assertStringContainsString('--rewrite cannot be combined with --due', $commandTester->getDisplay());
        self::assertSame([], $areaSource->askedPeriods);
    }

    public function testAnOverallSheetWithoutAreaEntriesIsANoticeNotAFailure(): void
    {
        $chronicleWriterService = new class extends ChronicleWriterService {
            public function composeFactSheet(string $area, ChroniclePeriod $chroniclePeriod): ChronicleFactSheet
            {
                if ($area === ChronicleNode::AREA_OVERALL) {
                    throw new ChronicleAreaEntriesMissingException('no area entry exists for the period: write the areas first');
                }
                throw new InternalErrorException('the area source failed');
            }
        };
        $bufferedOutput = new BufferedOutput();
        $symfonyStyle = new SymfonyStyle(new ArrayInput([]), $bufferedOutput);
        $chroniclePeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, '2026-11-25');

        $overallFailedCount = (new AgentChronicleWriteCommand())->printFactSheetsOfPeriods(
            $symfonyStyle,
            $chronicleWriterService,
            [ChronicleNode::AREA_OVERALL],
            ChroniclePeriods::fromList([$chroniclePeriod])
        );
        self::assertSame(0, $overallFailedCount, 'an empty chronicle is the normal first-install case');
        self::assertStringContainsString('NOTICE: no area entry exists', $bufferedOutput->fetch());

        $areaFailedCount = (new AgentChronicleWriteCommand())->printFactSheetsOfPeriods(
            $symfonyStyle,
            $chronicleWriterService,
            ['SALES'],
            ChroniclePeriods::fromList([$chroniclePeriod])
        );
        self::assertSame(1, $areaFailedCount, 'a real failure still counts');
        self::assertStringContainsString('FAILED: the area source failed', $bufferedOutput->fetch());
    }
}
