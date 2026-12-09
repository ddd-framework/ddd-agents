<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\Client\Agents\Dtos;

use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcome;
use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallOutcomeTarget;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDriveFiles;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesMcpResponseDto;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A writing file tool reports its outcome through the answer it returns: the stored files (folders not counted), each
 * entry left out as an issue, the status from both; a read reports none; the model's text stays as it was.
 */
class AgentDriveFilesMcpResponseOutcomeTest extends UnitTestCase
{
    public function testAReadReportsNoOutcome(): void
    {
        $responseDto = new AgentDriveFilesMcpResponseDto();
        $responseDto->files = $this->buildFiles();
        self::assertNull($responseDto->buildToolCallOutcome());
    }

    public function testACopyWithALeftOutEntryIsPartialAndNamesItsFiles(): void
    {
        $responseDto = new AgentDriveFilesMcpResponseDto();
        $responseDto->files = $this->buildFiles();
        $responseDto->refusedLines = ['reports/Secret.pdf: no right to read it'];
        $textBefore = $responseDto->toLlmMarkdown();
        $responseDto->reportOutcomeAs('files.copied', ToolCallOutcomeTarget::of(ToolCallOutcomeTarget::KIND_FOLDER, 'drivespaces/team/Reports'));

        $toolCallOutcome = $responseDto->buildToolCallOutcome();

        self::assertSame($textBefore, $responseDto->toLlmMarkdown());
        self::assertSame('files.copied', $toolCallOutcome->actionKey);
        self::assertSame(ToolCallOutcome::STATUS_PARTIAL, $toolCallOutcome->status);
        self::assertSame(1, $toolCallOutcome->findCountOfUnit('files'), 'a folder is no stored file');
        self::assertSame('reports/Secret.pdf', $toolCallOutcome->issues->first()?->subjectLabel);
        self::assertSame(AgentDriveFilesMcpResponseDto::OUTCOME_REASON_NOT_SAVED, $toolCallOutcome->issues->first()?->reasonCode);
        $fileReference = $toolCallOutcome->fileReferences->first();
        self::assertSame('Reports/Plan.pdf', $fileReference->path);
        self::assertSame(812, $fileReference->driveNodeId);
        self::assertSame('team', $fileReference->mountName);
    }

    public function testNothingStoredAndEverythingRefusedIsFailed(): void
    {
        $responseDto = new AgentDriveFilesMcpResponseDto();
        $responseDto->files = new AgentDriveFiles();
        $responseDto->refusedLines = ['a.pdf: blocked by the scan'];
        $responseDto->reportOutcomeAs('files.copied');
        self::assertSame(ToolCallOutcome::STATUS_FAILED, $responseDto->buildToolCallOutcome()->status);

        $emptyResponseDto = new AgentDriveFilesMcpResponseDto();
        $emptyResponseDto->reportOutcomeAs('files.copied');
        self::assertSame(ToolCallOutcome::STATUS_NOTHING, $emptyResponseDto->buildToolCallOutcome()->status);
    }

    protected function buildFiles(): AgentDriveFiles
    {
        $agentDriveFiles = new AgentDriveFiles();
        $storedFile = new AgentDriveFile();
        $storedFile->storeName = 'team';
        $storedFile->reference = 'drive/812';
        $storedFile->path = 'Reports/Plan.pdf';
        $storedFile->name = 'Plan.pdf';
        $storedFile->sizeBytes = 2048;
        $storedFile->contentType = 'application/pdf';
        $folder = new AgentDriveFile();
        $folder->storeName = 'team';
        $folder->reference = 'drive/813';
        $folder->path = 'Reports';
        $folder->name = 'Reports';
        $folder->isFolder = true;
        $agentDriveFiles->add($storedFile, $folder);
        return $agentDriveFiles;
    }
}
