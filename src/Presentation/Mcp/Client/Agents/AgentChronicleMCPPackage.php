<?php

declare(strict_types=1);

namespace DDD\Presentation\Mcp\Client\Agents;

use DDD\Domain\AI\Entities\Chronicles\ChronicleNode;
use DDD\Domain\AI\Entities\Chronicles\ChroniclePeriod;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Entitlements\AgentAccountRights;
use DDD\Domain\AI\Entities\MCPPackages\MCPPackage;
use DDD\Domain\AI\Entities\MCPPackages\MCPRequiresAccountRights;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolExecutionTimeout;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolParallelSafe;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolReturnsTrustedContent;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolRunsAsBackgroundJob;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolSummary;
use DDD\Domain\AI\Services\Chronicles\ChronicleAreasService;
use DDD\Domain\AI\Services\Chronicles\ChronicleNodesService;
use DDD\Domain\AI\Services\Chronicles\ChronicleWriterService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Admin\Common\AdminToolResultLines;
use DDD\Presentation\Mcp\Admin\System\Dtos\SystemReportResponseDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\ChronicleNodeGetRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\ChronicleNodesListRequestDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\ChronicleNodesWriteDueRequestDto;

/**
 * The agent's chronicle for `Agent.Chronicle`: the list of entries and one entry with its numbers and records, and the
 * write of the due entries for the scheduled run. The rows' own rights decide what an account reads
 * ({@see \DDD\Domain\AI\Repo\DB\Chronicles\DBChronicleNode}); the right {@see AgentAccountRights::USE_AGENT_CHRONICLE}
 * reaches the package. `writeDueChronicleNodes` needs {@see AgentAccountRights::OPERATE_PLATFORM} and is refused
 * outside a scheduled run. Available only while the host registers an area source.
 */
#[MCPRequiresAccountRights(AgentAccountRights::USE_AGENT_CHRONICLE)]
class AgentChronicleMCPPackage extends MCPPackage
{
    public static ?string $name = 'agent.chronicle';

    public static ?string $description = 'Read the chronicle: what happened overall and per area of the platform per day, week, month and year; the scheduled run writes it.';

    /** @var string What ends a list */
    public const string LIST_NOTE = 'One entry with its text, numbers and records: getChronicleNode. Numbers come from the database; the text was written from them.';

    /** @var int The record ids one kind lists in an entry */
    public const int MAX_REFERENCES_PER_KIND = 30;

    public static function isAvailable(): bool
    {
        /** @var ChronicleAreasService $chronicleAreasService */
        $chronicleAreasService = DDDService::instance()->getService(ChronicleAreasService::class);
        return $chronicleAreasService->isChronicleActive();
    }

    /**
     * The chronicle entries (newest period first): one line each with id, area, interval, period, importance, headline
     * and the count of attention items. Filter by area (OVERALL = the story across all areas, read it first; the first
     * line names the areas this account reads), interval (DAY, WEEK, MONTH, YEAR) and any date range (entries
     * overlapping [from, to]). Use it for "what happened last week / in October / this year", "what is going on in an
     * area", "since when", before reading entries with getChronicleNode.
     *
     * @example {"area": "OVERALL", "interval": "WEEK", "top": 2}
     * @example {"interval": "DAY", "from": "2026-11-20"}
     * @example {"interval": "YEAR"}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolParallelSafe]
    #[MCPToolReturnsTrustedContent('chronicle entries the platform wrote from its own data')]
    #[MCPToolSummary('Chronicle entries per area and period (day, week, month, year), newest first, with headline and importance.')]
    public function listChronicleNodes(ChronicleNodesListRequestDto $requestDto, ChronicleNodesService $chronicleNodesService, ChronicleAreasService $chronicleAreasService): SystemReportResponseDto
    {
        $areas = $this->readArea($requestDto->area, $chronicleAreasService);
        $periodTypes = $this->readInterval($requestDto->interval);
        $skip = $requestDto->getSkip();
        $pageSize = $requestDto->getPageSize();
        $chronicleNodes = $chronicleNodesService->findByCriteria($areas, $periodTypes, $requestDto->from, $requestDto->to, $pageSize, $skip);
        $totalCount = $chronicleNodesService->countByCriteria($areas, $periodTypes, $requestDto->from, $requestDto->to);
        $responseDto = new SystemReportResponseDto();
        $responseDto->setField('totalCount', $totalCount);
        $readableAreaNames = $chronicleAreasService->findReadableAreaNamesOfAccount(AuthService::instance()->getAccount());
        $responseDto->addLines('Areas you read: ' . ($readableAreaNames === [] ? 'none' : implode(', ', $readableAreaNames)) . '.');
        if ($chronicleNodes->count() === 0) {
            $responseDto->addLines('No chronicle entries match' . ($totalCount === 0 ? ' (the chronicle starts with the first written day; listChronicleNodes without filters shows what exists).' : '.'));
            return $responseDto;
        }
        $responseDto->addLines(AdminToolResultLines::windowLine($skip, $chronicleNodes->count(), $totalCount, 'newest period first'));
        foreach ($chronicleNodes->getElements() as $chronicleNode) {
            $responseDto->addLines($chronicleNode->toLlmLine() . $this->describeAge($chronicleNode));
        }
        $responseDto->addLines(static::LIST_NOTE);
        return $responseDto;
    }

    /**
     * One chronicle entry: headline, the text in sections, the attention items, the numbers (from the database) and the
     * records it names (ids by kind; for a week, month or year the covered entries). By id, or by area + interval + a
     * day inside the period.
     *
     * @example {"chronicleNodeId": 41}
     * @example {"area": "OVERALL", "interval": "WEEK", "date": "2026-11-18"}
     */
    #[MCPTool]
    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolParallelSafe]
    #[MCPToolReturnsTrustedContent('a chronicle entry the platform wrote from its own data')]
    #[MCPToolSummary('One chronicle entry with its text, attention items, numbers and record ids.')]
    public function getChronicleNode(ChronicleNodeGetRequestDto $requestDto, ChronicleNodesService $chronicleNodesService, ChronicleAreasService $chronicleAreasService): SystemReportResponseDto
    {
        if ($requestDto->chronicleNodeId !== null) {
            $chronicleNode = $chronicleNodesService->findOrFail($requestDto->chronicleNodeId);
        } else {
            $areas = $this->readArea($requestDto->area, $chronicleAreasService);
            $periodTypes = $this->readInterval($requestDto->interval);
            if (count($areas) !== 1 || count($periodTypes) !== 1 || $requestDto->date === null) {
                throw new BadRequestException('give chronicleNodeId, or area, interval and date (a day inside the period)');
            }
            $chroniclePeriod = ChroniclePeriod::containing($periodTypes[0], $requestDto->date->format('Y-m-d'));
            $chronicleNode = $chronicleNodesService->findByCriteria($areas, $periodTypes, $chroniclePeriod->getFirstDate(), $chroniclePeriod->getFirstDate(), 1)->first();
            if (!$chronicleNode instanceof ChronicleNode || $chronicleNode->periodFrom->format('Y-m-d') !== $chroniclePeriod->firstDay) {
                throw new NotFoundException('no ' . $areas[0] . ' ' . $periodTypes[0] . ' entry for ' . $chroniclePeriod->describe()
                    . ' (not written yet, or the period is not over; the entries of the shorter interval: listChronicleNodes)');
            }
        }
        $responseDto = new SystemReportResponseDto();
        $responseDto->setField('chronicleNodeId', (int)$chronicleNode->id);
        $responseDto->setField('area', $chronicleNode->area);
        $responseDto->setField('interval', $chronicleNode->periodType);
        $responseDto->addLines($chronicleNode->toLlmLine() . $this->describeAge($chronicleNode), '', trim((string)($chronicleNode->summaryText ?? '')));
        $attentionItems = $chronicleNode->getAttentionItems();
        $responseDto->addLines('', '## Attention');
        if ($attentionItems === []) {
            $responseDto->addLines('none');
        }
        foreach ($attentionItems as $attentionItem) {
            $responseDto->addLines('- ' . $attentionItem);
        }
        $factLines = [];
        foreach ($chronicleNode->facts?->getElements() ?? [] as $chronicleFact) {
            $factLines[] = $chronicleFact->toLine();
        }
        if ($factLines !== []) {
            $responseDto->addLines('', '## Numbers (from the database)', implode(' · ', $factLines));
        }
        $referenceLinesByKind = [];
        foreach ($chronicleNode->references?->getElements() ?? [] as $chronicleReference) {
            $referenceLinesByKind[$chronicleReference->kind][] = '#' . $chronicleReference->recordId
                . ($chronicleReference->label !== null && $chronicleReference->label !== '' ? ' ' . $chronicleReference->label : '');
        }
        if ($referenceLinesByKind !== []) {
            $responseDto->addLines('', '## Records');
            foreach ($referenceLinesByKind as $kind => $referenceLines) {
                $responseDto->addLines($kind . ': ' . implode(', ', array_slice($referenceLines, 0, static::MAX_REFERENCES_PER_KIND)));
            }
        }
        return $responseDto;
    }

    /**
     * Writes every chronicle entry that is due: yesterday's DAY entries of every area (and missing days of the last
     * days), the finished week, month and year when missing, then the overall entries. Call it once per run; it
     * answers one line per entry it wrote or that failed. Only in a scheduled run.
     *
     * @example {}
     */
    #[MCPTool]
    #[MCPRequiresAccountRights(AgentAccountRights::OPERATE_PLATFORM)]
    #[MCPToolEffect(MCPToolEffect::WRITE)]
    #[MCPToolExecutionTimeout(1500, 'one model call per due entry; after a gap a few dozen entries')]
    #[MCPToolRunsAsBackgroundJob('writes only ChronicleNodes rows (no conversation row or state, no widget); its model calls are filed under the run conversation through the job message, no other process-static turn state; no mandate, no owner confirmation, no images; refused outside a scheduled run')]
    #[MCPToolSummary('Writes the due chronicle entries (days, week, month, year); only in the scheduled run.')]
    public function writeDueChronicleNodes(
        ChronicleNodesWriteDueRequestDto $requestDto,
        ChronicleWriterService $chronicleWriterService,
        AgentToolCallProvenance $agentToolCallProvenance
    ): SystemReportResponseDto {
        if ($agentToolCallProvenance->scheduleId === null) {
            throw new ForbiddenException('writeDueChronicleNodes runs only in the scheduled chronicle run; nothing was written. To read the chronicle: listChronicleNodes.');
        }
        $responseDto = new SystemReportResponseDto();
        $isEvaluationReplay = $agentToolCallProvenance->scheduleId === AIConversation::EVAL_SCHEDULED_RUN_SCHEDULE_ID
            || ($agentToolCallProvenance->conversation?->isEvalRun() ?? false);
        if ($isEvaluationReplay) {
            // an evaluation replay of the scheduled run stores nothing: the answer is what the run would do
            $chronicleNodeWriteResults = $chronicleWriterService->listDueNodes();
            $missingCount = 0;
            $missingLines = [];
            foreach ($chronicleNodeWriteResults->getElements() as $chronicleNodeWriteResult) {
                if ($chronicleNodeWriteResult->nodeId === null) {
                    $missingCount++;
                    $missingLines[] = $chronicleNodeWriteResult->period . ' ' . $chronicleNodeWriteResult->area . ': would be written';
                }
            }
            $responseDto->setField('evaluationReplay', true);
            $responseDto->addLines('Evaluation replay: nothing stored. ' . ($chronicleNodeWriteResults->count() - $missingCount) . ' due entries exist already, ' . $missingCount . ' would be written.');
            $responseDto->addLines(...$missingLines);
            return $responseDto;
        }
        $chronicleNodeWriteResults = $chronicleWriterService->writeDueNodes(ChronicleNode::GENERATED_BY_SCHEDULE, $agentToolCallProvenance->conversationId);
        $writtenCount = $chronicleNodeWriteResults->countWritten();
        $failedCount = $chronicleNodeWriteResults->countFailed();
        $responseDto->setField('written', $writtenCount);
        $responseDto->setField('failed', $failedCount);
        $responseDto->addLines($writtenCount . ' entries written, ' . ($chronicleNodeWriteResults->count() - $writtenCount - $failedCount) . ' existed already, ' . $failedCount . ' failed.');
        foreach ($chronicleNodeWriteResults->getElements() as $chronicleNodeWriteResult) {
            if ($chronicleNodeWriteResult->written || $chronicleNodeWriteResult->hasFailed()) {
                $responseDto->addLines($chronicleNodeWriteResult->toLine());
            }
        }
        return $responseDto;
    }

    /**
     * @param string|null $area
     * @param ChronicleAreasService $chronicleAreasService
     * @return string[] The one area named, or none for every area
     * @throws BadRequestException An unknown area
     */
    protected function readArea(?string $area, ChronicleAreasService $chronicleAreasService): array
    {
        $area = strtoupper(trim((string)$area));
        if ($area === '') {
            return [];
        }
        $areaNames = $chronicleAreasService->getAreaNamesInWriteOrder();
        if (!in_array($area, $areaNames, true)) {
            throw new BadRequestException('unknown area "' . $area . '": one of ' . implode(', ', $areaNames));
        }
        return [$area];
    }

    /**
     * @param string|null $interval
     * @return string[] The one interval named, or none for every interval
     * @throws BadRequestException An unknown interval
     */
    protected function readInterval(?string $interval): array
    {
        $interval = strtoupper(trim((string)$interval));
        if ($interval === '') {
            return [];
        }
        if (!ChronicleNode::isInterval($interval)) {
            throw new BadRequestException('unknown interval "' . $interval . '": one of ' . implode(', ', ChronicleNode::INTERVALS));
        }
        return [$interval];
    }

    protected function describeAge(ChronicleNode $chronicleNode): string
    {
        $createdTime = $chronicleNode->changeHistory->createdTime ?? null;
        return $createdTime !== null ? ' · written ' . $createdTime->format('Y-m-d H:i') . ' UTC' : '';
    }
}
