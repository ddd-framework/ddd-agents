<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeWriteResult;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Domain\AI\Services\Chronicles\ChronicleAreasService;
use DDD\Domain\AI\Services\Chronicles\ChronicleWriterService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Symfony\Commands\Agents\Chronicles\AgentChronicleWriteCommand;
use DDD\Tests\Agents\Domain\AI\Services\Chronicles\ChronicleAreaSourceDouble;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use Symfony\Component\Console\Input\ArrayInput;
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
}
