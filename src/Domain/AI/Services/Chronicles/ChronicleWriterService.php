<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Chronicles;

use DDD\Domain\AI\Entities\Chronicles\ChronicleFactSheet;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeText;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeWriteResult;
use DDD\Domain\AI\Entities\Chronicles\ChronicleNodeWriteResults;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Domain\AI\Entities\Chronicles\ChronicleReference;
use DDD\Domain\AI\Repo\Argus\Chronicles\ArgusChronicleNodeText;
use DDD\Domain\AI\Exceptions\Chronicles\ChronicleAreaEntriesMissingException;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * Writes the entries of the agent's chronicle: the host's area source composes the fact sheet of the area and period
 * ({@see \DDD\Domain\AI\Interfaces\ChronicleAreaInterface}), one model call writes headline, prose, attention and
 * importance ({@see ArgusChronicleNodeText}), the code stores the entry with the fact sheet's numbers and records. A
 * roll-up (WEEK, MONTH, YEAR) also reads the entries of the shorter interval it covers; the overall entry is written
 * from the area entries of the same period. A period is written once; a period that is not over is never written.
 *
 * Callers: the tool `writeDueChronicleNodes` (the daily scheduled run), the commands `app:agent:chronicle:write` and
 * `app:agent:chronicle:backfill`.
 */
class ChronicleWriterService extends Service
{
    /** @var int Days back the due run fills missing DAY entries, when `AI.chronicle.catchUpDays` names none */
    public const int DEFAULT_CATCH_UP_DAYS = 7;

    /** @var int Characters of a covered entry's prose a roll-up reads */
    public const int COVERED_NODE_TEXT_LENGTH = 2500;

    /** @var int Characters of all covered entries' prose a roll-up reads together */
    public const int COVERED_NODES_TEXT_BUDGET = 40000;

    /** @var int Characters of the previous entry's prose the model reads for continuity */
    public const int PREVIOUS_NODE_TEXT_LENGTH = 1500;

    /** @var int The importance of an entry whose answer named none */
    public const int DEFAULT_IMPORTANCE = 2;

    /** @var string|null The model of the prose (a cheaper one for a backfill); null = `AI.chronicle.aiModelName`, else the repo's default */
    protected ?string $aiModelName = null;

    /**
     * @var bool Whether the fact sheets composed now are for a dry run (`app:agent:chronicle:write --dryRun`): an area
     *     source that would call a model or another paid service while composing skips it
     */
    protected bool $composingFactSheetsForDryRun = false;

    /**
     * Whether the fact sheets composed now are for a dry run. An area source whose
     * {@see \DDD\Domain\AI\Interfaces\ChronicleAreaInterface::composeFactSheet()} calls a model or another paid
     * service asks it (`DDDService::instance()->getService(ChronicleWriterService::class)`) and skips that call, adding
     * a gap instead; the dry run is model-free only when every area does.
     *
     * @return bool
     */
    public function isComposingFactSheetsForDryRun(): bool
    {
        return $this->composingFactSheetsForDryRun;
    }

    /**
     * Marks the following fact sheets as composed for a dry run (or not); restore the previous value in `finally`.
     *
     * @param bool $composingFactSheetsForDryRun
     * @return bool The value before
     */
    public function setComposingFactSheetsForDryRun(bool $composingFactSheetsForDryRun): bool
    {
        $composingFactSheetsForDryRunBefore = $this->composingFactSheetsForDryRun;
        $this->composingFactSheetsForDryRun = $composingFactSheetsForDryRun;
        return $composingFactSheetsForDryRunBefore;
    }

    /**
     * @param string|null $aiModelName The model for the following writes; null = the default
     * @return void
     */
    public function setAIModelName(?string $aiModelName): void
    {
        $this->aiModelName = $aiModelName;
    }

    /**
     * @return string|null The model the writes use (an area source that calls a model itself may follow it)
     */
    public function getAIModelName(): ?string
    {
        if ($this->aiModelName !== null) {
            return $this->aiModelName;
        }
        $configuredAIModelName = Config::getSetting('AI.chronicle.aiModelName');
        return is_string($configuredAIModelName) && $configuredAIModelName !== '' ? $configuredAIModelName : null;
    }

    /**
     * Writes the entry of one area and period. An existing entry is answered unchanged unless `$rewrite` (the backfill
     * on purpose), which replaces it.
     *
     * @param string $area
     * @param ChroniclePeriod $chroniclePeriod
     * @param string $generatedBy ChronicleNode::GENERATED_BY_*
     * @param int|null $sourceConversationId
     * @param bool $rewrite
     * @return ChronicleNodeWriteResult The entry's id and whether it was written now
     * @throws BadRequestException An unknown area, a period that is not over, an overall entry without area entries
     * @throws InternalErrorException The model wrote no headline or prose
     */
    public function writeNode(string $area, ChroniclePeriod $chroniclePeriod, string $generatedBy, ?int $sourceConversationId = null, bool $rewrite = false): ChronicleNodeWriteResult
    {
        $chronicleAreasService = $this->getAreasService();
        $areaNames = $chronicleAreasService->getAreaNamesInWriteOrder();
        if (!in_array($area, $areaNames, true)) {
            throw new BadRequestException('unknown chronicle area "' . $area . '" (one of ' . ($areaNames === [] ? 'none: the host registered no area' : implode(', ', $areaNames)) . ')');
        }
        if (!$chroniclePeriod->isOver()) {
            throw new BadRequestException('the period ' . $chroniclePeriod->describe() . ' is not over yet; a chronicle entry is written after its last day');
        }
        $chronicleNodeWriteResult = ChronicleNodeWriteResult::create($area, $chroniclePeriod);
        $chronicleNodesService = $this->getNodesService();
        $existingNode = $chronicleNodesService->findByCoverageAsSystem($area, $chroniclePeriod->periodType, $chroniclePeriod->getFirstDate());
        if ($existingNode !== null && !$rewrite) {
            $chronicleNodeWriteResult->nodeId = (int)$existingNode->id;
            return $chronicleNodeWriteResult;
        }
        $chronicleFactSheet = $this->composeFactSheet($area, $chroniclePeriod);
        $this->addCoveredNodes($chronicleFactSheet, $chroniclePeriod);
        $previousNode = $chronicleNodesService->findPreviousAsSystem($area, $chroniclePeriod->periodType, $chroniclePeriod->getFirstDate());

        $chronicleNodeText = $this->writeNodeText(
            $chronicleFactSheet->toModelText(),
            $previousNode !== null ? $this->describeNodeForModel($previousNode, static::PREVIOUS_NODE_TEXT_LENGTH) : '',
            ChronicleNode::SUMMARY_MAX_LENGTHS[$chroniclePeriod->periodType]
        );
        if ($chronicleNodeText->summary === null || $chronicleNodeText->headline === null) {
            throw new InternalErrorException('the chronicle text of ' . $area . ' ' . $chroniclePeriod->describe() . ' was not written: '
                . ($chronicleNodeText->failureReason ?? 'the answer had no headline or summary'));
        }

        $chronicleNode = $existingNode ?? ChronicleNode::newInstance();
        $chronicleNode->area = $area;
        $chronicleNode->periodType = $chroniclePeriod->periodType;
        $chronicleNode->periodFrom = $chroniclePeriod->getFirstDate();
        $chronicleNode->periodTo = $chroniclePeriod->getLastDate();
        $chronicleNode->coverageKey = ChronicleNode::buildCoverageKey($area, $chroniclePeriod->periodType, $chroniclePeriod->getFirstDate());
        $chronicleNode->headline = $chronicleNodeText->headline;
        $chronicleNode->summaryText = $chronicleNodeText->summary;
        $chronicleNode->attention = $chronicleNodeText->attention;
        $chronicleNode->importance = $chronicleNodeText->importance ?? static::DEFAULT_IMPORTANCE;
        $chronicleNode->facts = $chronicleFactSheet->facts;
        $chronicleNode->references = $chronicleFactSheet->references;
        $chronicleNode->generatedBy = $generatedBy;
        $chronicleNode->sourceConversationId = $sourceConversationId;
        $chronicleNode->aiModelName = $chronicleNodeText->aiModelName;
        $storedChronicleNode = $chronicleNodesService->storeNode($chronicleNode);
        $chronicleNodeWriteResult->nodeId = (int)$storedChronicleNode->id;
        $chronicleNodeWriteResult->written = true;
        return $chronicleNodeWriteResult;
    }

    /**
     * The model's part of one entry: one call of {@see ArgusChronicleNodeText} with the writer's model. Override point
     * (a test, a host with another writer).
     *
     * @param string $factSheetText
     * @param string $previousNodeText
     * @param int $maxSummaryLength
     * @return ChronicleNodeText Headline and summary null when the answer had none ({@see ChronicleNodeText::$failureReason})
     */
    protected function writeNodeText(string $factSheetText, string $previousNodeText, int $maxSummaryLength): ChronicleNodeText
    {
        $argusChronicleNodeText = ArgusChronicleNodeText::newInstance();
        $aiModelName = $this->getAIModelName();
        if ($aiModelName !== null) {
            $argusChronicleNodeText->useAIModelName($aiModelName);
        }
        $argusChronicleNodeText->factSheetText = $factSheetText;
        $argusChronicleNodeText->previousNodeText = $previousNodeText;
        $argusChronicleNodeText->maxSummaryLength = $maxSummaryLength;
        $argusChronicleNodeText->argusLoad(useArgusEntityCache: false, useApiACallCache: false);
        $argusChronicleNodeText->failureReason = $argusChronicleNodeText->getLastLoadFailureReason();
        $argusChronicleNodeText->aiModelName = $argusChronicleNodeText->getAIModel()?->name ?? $aiModelName;
        return $argusChronicleNodeText;
    }

    /**
     * One entry, its outcome as a result (the due run and the backfill report every entry, a failure included): a
     * failure is part of the result and never stops the other entries.
     *
     * @param string $area
     * @param ChroniclePeriod $chroniclePeriod
     * @param string $generatedBy
     * @param int|null $sourceConversationId
     * @param bool $rewrite
     * @return ChronicleNodeWriteResult
     */
    public function writeNodeAndReport(string $area, ChroniclePeriod $chroniclePeriod, string $generatedBy, ?int $sourceConversationId, bool $rewrite): ChronicleNodeWriteResult
    {
        try {
            return $this->writeNode($area, $chroniclePeriod, $generatedBy, $sourceConversationId, $rewrite);
        } catch (Throwable $throwable) {
            // one entry that cannot be written is reported in the answer and does not stop the other entries of the run
            $chronicleNodeWriteResult = ChronicleNodeWriteResult::create($area, $chroniclePeriod);
            $chronicleNodeWriteResult->error = get_class($throwable) . ': ' . mb_substr($throwable->getMessage(), 0, 500);
            return $chronicleNodeWriteResult;
        }
    }

    /**
     * Writes every entry that is due as of today: the DAY entries of the last catch-up days that are missing, then the
     * newest finished WEEK, MONTH and YEAR when they are missing; per period the host's areas, then the overall entry.
     *
     * @param string $generatedBy
     * @param int|null $sourceConversationId
     * @param string[]|null $areas null = every area
     * @return ChronicleNodeWriteResults
     */
    public function writeDueNodes(string $generatedBy, ?int $sourceConversationId = null, ?array $areas = null): ChronicleNodeWriteResults
    {
        $chronicleNodeWriteResults = new ChronicleNodeWriteResults();
        $areaNames = $areas ?? $this->getAreasService()->getAreaNamesInWriteOrder();
        foreach ($this->findDuePeriods() as $chroniclePeriod) {
            foreach ($areaNames as $area) {
                $chronicleNodeWriteResult = $this->writeNodeAndReport($area, $chroniclePeriod, $generatedBy, $sourceConversationId, false);
                $chronicleNodeWriteResults->add($chronicleNodeWriteResult);
            }
        }
        return $chronicleNodeWriteResults;
    }

    /**
     * What {@see writeDueNodes()} would do, without writing: per due period and area the existing entry, or none (an
     * evaluation replay of the scheduled run stores nothing).
     *
     * @param string[]|null $areas
     * @return ChronicleNodeWriteResults
     */
    public function listDueNodes(?array $areas = null): ChronicleNodeWriteResults
    {
        $chronicleNodeWriteResults = new ChronicleNodeWriteResults();
        $chronicleNodesService = $this->getNodesService();
        $areaNames = $areas ?? $this->getAreasService()->getAreaNamesInWriteOrder();
        foreach ($this->findDuePeriods() as $chroniclePeriod) {
            foreach ($areaNames as $area) {
                $chronicleNodeWriteResult = ChronicleNodeWriteResult::create($area, $chroniclePeriod);
                try {
                    $existingNode = $chronicleNodesService->findByCoverageAsSystem($area, $chroniclePeriod->periodType, $chroniclePeriod->getFirstDate());
                    $chronicleNodeWriteResult->nodeId = $existingNode !== null ? (int)$existingNode->id : null;
                } catch (Throwable $throwable) {
                    $chronicleNodeWriteResult->error = get_class($throwable) . ': ' . mb_substr($throwable->getMessage(), 0, 500);
                }
                $chronicleNodeWriteResults->add($chronicleNodeWriteResult);
            }
        }
        return $chronicleNodeWriteResults;
    }

    /**
     * @return int Days back the due run fills missing DAY entries (`AI.chronicle.catchUpDays`, at least 1)
     */
    public function getCatchUpDays(): int
    {
        $catchUpDays = Config::getSetting('AI.chronicle.catchUpDays');
        return is_int($catchUpDays) && $catchUpDays > 0 ? $catchUpDays : static::DEFAULT_CATCH_UP_DAYS;
    }

    /**
     * @return ChroniclePeriod[] The due periods, oldest first: the DAY periods of the catch-up days up to yesterday, the
     *     previous WEEK, MONTH and YEAR
     */
    public function findDuePeriods(): array
    {
        $today = ChroniclePeriod::today();
        $dayPeriod = ChroniclePeriod::containing(ChronicleNode::INTERVAL_DAY, $today)->previous();
        $dayPeriods = [$dayPeriod];
        for ($daysBack = 1; $daysBack < $this->getCatchUpDays(); $daysBack++) {
            $dayPeriod = $dayPeriod->previous();
            $dayPeriods[] = $dayPeriod;
        }
        $duePeriods = array_reverse($dayPeriods);
        foreach ([ChronicleNode::INTERVAL_WEEK, ChronicleNode::INTERVAL_MONTH, ChronicleNode::INTERVAL_YEAR] as $periodType) {
            $duePeriods[] = ChroniclePeriod::containing($periodType, $today)->previous();
        }
        return $duePeriods;
    }

    /**
     * An entry as the model reads it (previous entry, covered entries): header, headline, prose cut to a length,
     * attention items.
     *
     * @param ChronicleNode $chronicleNode
     * @param int $maxSummaryLength
     * @return string
     */
    public function describeNodeForModel(ChronicleNode $chronicleNode, int $maxSummaryLength): string
    {
        $text = '### ' . $chronicleNode->area . ' ' . $chronicleNode->periodType . ' ' . $chronicleNode->describePeriod()
            . ' (entry #' . $chronicleNode->id . ', importance ' . ($chronicleNode->importance ?? '?') . ")\n"
            . trim((string)($chronicleNode->headline ?? '')) . "\n\n"
            . mb_substr(trim((string)($chronicleNode->summaryText ?? '')), 0, $maxSummaryLength);
        $attentionItems = $chronicleNode->getAttentionItems();
        if ($attentionItems !== []) {
            $text .= "\nAttention: " . implode(' | ', $attentionItems);
        }
        return $text;
    }

    /**
     * The fact sheet of one area and period: the overall entry's from the area entries, an area's from its source.
     *
     * @param string $area
     * @param ChroniclePeriod $chroniclePeriod
     * @return ChronicleFactSheet
     * @throws BadRequestException
     */
    public function composeFactSheet(string $area, ChroniclePeriod $chroniclePeriod): ChronicleFactSheet
    {
        if ($area === ChronicleNode::AREA_OVERALL) {
            return $this->composeOverallFactSheet($chroniclePeriod);
        }
        $chronicleAreaSource = $this->getAreasService()->findAreaSource($area);
        if ($chronicleAreaSource === null) {
            throw new BadRequestException('no source is registered for the chronicle area "' . $area . '"');
        }
        $chronicleFactSheet = ChronicleFactSheet::create($area, $chroniclePeriod);
        $chronicleFactSheet->areaDescription = $chronicleAreaSource->getAreaDescription();
        $chronicleAreaSource->composeFactSheet($chronicleFactSheet, $chroniclePeriod);
        return $chronicleFactSheet;
    }

    /**
     * The fact sheet of an overall entry: built from the area entries of the same period only (no fact gathering of
     * its own). Per area: headline, importance, attention items as lines and candidates, its numbers taken over
     * unchanged (key `<AREA>.<key>`), a reference to the area entry and to the records it names; its prose as a covered
     * text. A missing area entry is a gap the text names. Without any area entry there is nothing to tell.
     *
     * @param ChroniclePeriod $chroniclePeriod
     * @return ChronicleFactSheet
     * @throws BadRequestException No area entry exists for the period
     */
    public function composeOverallFactSheet(ChroniclePeriod $chroniclePeriod): ChronicleFactSheet
    {
        $chronicleFactSheet = ChronicleFactSheet::create(ChronicleNode::AREA_OVERALL, $chroniclePeriod);
        $chronicleFactSheet->areaDescription = ChronicleAreasService::OVERALL_AREA_DESCRIPTION;
        $chronicleNodesService = $this->getNodesService();
        $foundAreaCount = 0;
        foreach ($this->getAreasService()->getAreaSources() as $chronicleAreaSource) {
            $area = $chronicleAreaSource->getAreaName();
            $areaNode = $chronicleNodesService->findByCoverageAsSystem($area, $chroniclePeriod->periodType, $chroniclePeriod->getFirstDate());
            if ($areaNode === null) {
                $chronicleFactSheet->addGap('no ' . $area . ' entry exists for this period: say that this area is missing');
                continue;
            }
            $foundAreaCount++;
            $sectionTitle = $area . ' (entry #' . $areaNode->id . ', importance ' . ($areaNode->importance ?? '?') . ')';
            $chronicleFactSheet->addLines($sectionTitle, 'Headline: ' . trim((string)($areaNode->headline ?? '')));
            foreach ($areaNode->getAttentionItems() as $attentionItem) {
                $chronicleFactSheet->addLines($sectionTitle, 'Attention: ' . $attentionItem);
                $chronicleFactSheet->addAttentionCandidate($area . ': ' . $attentionItem);
            }
            $factLines = [];
            foreach ($areaNode->facts?->getElements() ?? [] as $chronicleFact) {
                $chronicleFactSheet->facts->addFact($area . '.' . $chronicleFact->key, $area . ': ' . $chronicleFact->label, $chronicleFact->value, $chronicleFact->unit);
                $factLines[] = $chronicleFact->toLine();
            }
            if ($factLines !== []) {
                $chronicleFactSheet->addLines($sectionTitle, 'Numbers: ' . implode(' · ', $factLines));
            }
            $chronicleFactSheet->coveredNodeTexts[] = $this->describeNodeForModel($areaNode, static::COVERED_NODE_TEXT_LENGTH);
            $chronicleFactSheet->references->addReference(ChronicleReference::KIND_CHRONICLE_NODE, (int)$areaNode->id, $area . ' ' . $areaNode->periodType . ' ' . $areaNode->describePeriod());
            foreach ($areaNode->references?->getElements() ?? [] as $areaReference) {
                if ($areaReference->kind !== ChronicleReference::KIND_CHRONICLE_NODE) {
                    $chronicleFactSheet->references->addReferenceWithReasonCodes($areaReference->kind, $areaReference->recordId, $areaReference->reasonCodes, $areaReference->label);
                }
            }
        }
        if ($foundAreaCount === 0) {
            throw new ChronicleAreaEntriesMissingException('no area entry exists for ' . $chroniclePeriod->describe() . ': the OVERALL entry is written from them, write the areas first');
        }
        return $chronicleFactSheet;
    }

    /**
     * Adds the entries of the shorter interval a roll-up covers (a month whose weeks reach over its edges reads its
     * days), with a gap when fewer exist than the period has.
     *
     * @param ChronicleFactSheet $chronicleFactSheet
     * @param ChroniclePeriod $chroniclePeriod
     * @return void
     */
    protected function addCoveredNodes(ChronicleFactSheet $chronicleFactSheet, ChroniclePeriod $chroniclePeriod): void
    {
        $childPeriodType = ChronicleNode::CHILD_INTERVALS[$chroniclePeriod->periodType] ?? null;
        if ($childPeriodType === null) {
            return;
        }
        $chronicleNodesService = $this->getNodesService();
        $coveredNodes = $chronicleNodesService->findInsidePeriodAsSystem($chronicleFactSheet->area, $childPeriodType, $chroniclePeriod->getFirstDate(), $chroniclePeriod->getLastDate());
        if ($coveredNodes->count() === 0 && $childPeriodType === ChronicleNode::INTERVAL_WEEK) {
            $childPeriodType = ChronicleNode::INTERVAL_DAY;
            $coveredNodes = $chronicleNodesService->findInsidePeriodAsSystem($chronicleFactSheet->area, $childPeriodType, $chroniclePeriod->getFirstDate(), $chroniclePeriod->getLastDate());
        }
        $textLength = (int)max(600, min(static::COVERED_NODE_TEXT_LENGTH, intdiv(static::COVERED_NODES_TEXT_BUDGET, max(1, $coveredNodes->count()))));
        foreach ($coveredNodes->getElements() as $coveredNode) {
            $chronicleFactSheet->coveredNodeTexts[] = $this->describeNodeForModel($coveredNode, $textLength);
            $chronicleFactSheet->references->addReference(ChronicleReference::KIND_CHRONICLE_NODE, (int)$coveredNode->id, $coveredNode->periodType . ' ' . $coveredNode->describePeriod());
        }
        $expectedCount = match ($chroniclePeriod->periodType) {
            ChronicleNode::INTERVAL_WEEK => 7,
            ChronicleNode::INTERVAL_YEAR => 12,
            default => null,
        };
        if ($expectedCount !== null && $coveredNodes->count() < $expectedCount) {
            $chronicleFactSheet->addGap('only ' . $coveredNodes->count() . ' of ' . $expectedCount . ' ' . $childPeriodType . ' entries exist for this period; the numbers above cover the whole period');
        }
    }

    protected function getNodesService(): ChronicleNodesService
    {
        /** @var ChronicleNodesService $chronicleNodesService */
        $chronicleNodesService = DDDService::instance()->getService(ChronicleNodesService::class);
        return $chronicleNodesService;
    }

    protected function getAreasService(): ChronicleAreasService
    {
        /** @var ChronicleAreasService $chronicleAreasService */
        $chronicleAreasService = DDDService::instance()->getService(ChronicleAreasService::class);
        return $chronicleAreasService;
    }
}
