<?php

declare(strict_types=1);

namespace DDD\Symfony\Commands\Agents\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeWriteResults;
use DDD\Domain\AI\Services\Chronicles\ChronicleAreasService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * What the chronicle commands that write share: the area option and the result table.
 */
trait ChronicleCommandTrait
{
    /**
     * @param InputInterface $input
     * @return string[] The areas of `--areas` (comma-separated), or every area in write order
     * @throws BadRequestException An unknown area
     */
    protected function readAreasOption(InputInterface $input): array
    {
        /** @var ChronicleAreasService $chronicleAreasService */
        $chronicleAreasService = DDDService::instance()->getService(ChronicleAreasService::class);
        $areaNames = $chronicleAreasService->getAreaNamesInWriteOrder();
        $areasOption = trim((string)($input->getOption('areas') ?? ''));
        if ($areasOption === '') {
            return $areaNames;
        }
        $areas = [];
        foreach (explode(',', strtoupper($areasOption)) as $area) {
            $area = trim($area);
            if ($area === '') {
                continue;
            }
            if (!in_array($area, $areaNames, true)) {
                throw new BadRequestException('unknown area "' . $area . '" (one of ' . ($areaNames === [] ? 'none: no area source is registered' : implode(', ', $areaNames)) . ')');
            }
            $areas[] = $area;
        }
        return $areas;
    }

    /**
     * @param SymfonyStyle $symfonyStyle
     * @param ChronicleNodeWriteResults $chronicleNodeWriteResults
     * @return int How many entries failed
     */
    protected function writeResults(SymfonyStyle $symfonyStyle, ChronicleNodeWriteResults $chronicleNodeWriteResults): int
    {
        $rows = [];
        foreach ($chronicleNodeWriteResults->getElements() as $chronicleNodeWriteResult) {
            $outcome = $chronicleNodeWriteResult->hasFailed() ? 'FAILED: ' . $chronicleNodeWriteResult->error : ($chronicleNodeWriteResult->written ? 'written' : 'exists');
            $rows[] = [$chronicleNodeWriteResult->period, $chronicleNodeWriteResult->area, $chronicleNodeWriteResult->nodeId ?? '-', $outcome];
        }
        $symfonyStyle->table(['Period', 'Area', 'Entry', 'Outcome'], $rows);
        return $chronicleNodeWriteResults->countFailed();
    }
}
