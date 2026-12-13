<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Documents;

use DDD\Domain\AI\Entities\Documents\AgentDocumentText;
use DDD\Domain\AI\Entities\Drives\AgentDriveFileContent;
use DDD\Infrastructure\Services\DocumentTextExtractionService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Where Core has DocumentTextExtractionService, every document but a mail is read by it with the limits of
 * `AI.documents`, and the result is the one of the own readers; a host can switch the delegation off, and without the
 * Core service the own readers run.
 */
class AgentDocumentTextCoreDelegationTest extends UnitTestCase
{
    public function testWithoutTheCoreServiceTheOwnReadersRun(): void
    {
        $extractionService = new CoreDelegatingAgentDocumentTextExtractionServiceDouble();

        $agentDocumentText = $extractionService->extractDocumentText(AgentDriveFileContent::fromBytes(AgentDocumentFixtures::buildPptx(['Own']), 'Deck.pptx'));

        self::assertSame(['Own'], $agentDocumentText->pageTexts);
        self::assertSame(0, $extractionService->documentsReadByCore);
    }

    public function testCoreReadsTheDocumentWithTheAgentLimitsAndTheResultIsTheSame(): void
    {
        $this->skipWithoutCoreService();
        $delegatingService = new CoreDelegatingAgentDocumentTextExtractionServiceDouble();
        $delegatingService->coreDocumentTextExtractionService = new DocumentTextExtractionService();
        $delegatingService->documentsConfigNode = ['maxExtractedPages' => 1];
        $ownService = new CoreDelegatingAgentDocumentTextExtractionServiceDouble();
        $ownService->documentsConfigNode = ['maxExtractedPages' => 1];
        $workbookContent = AgentDriveFileContent::fromBytes(AgentDocumentFixtures::buildXlsx(), 'Plan.xlsx');

        $byCore = $delegatingService->extractDocumentText($workbookContent);
        $byOwnReaders = $ownService->extractDocumentText($workbookContent);

        self::assertSame(1, $delegatingService->documentsReadByCore);
        self::assertInstanceOf(AgentDocumentText::class, $byCore);
        self::assertSame($byOwnReaders->toObject(), $byCore->toObject());
        self::assertSame(["1\tTask\tOwner\n2\tLaunch\t\t42"], $byCore->pageTexts);
        self::assertSame(2, $byCore->totalPageCount);
        self::assertCount(1, $delegatingService->cacheGroup->valuesByKey, 'kept once, under the key of ddd-agents');
    }

    public function testAMailIsStillReadByTheOwnReaderAndAHostCanSwitchTheDelegationOff(): void
    {
        $this->skipWithoutCoreService();
        $mailService = new CoreDelegatingAgentDocumentTextExtractionServiceDouble();
        $mailService->coreDocumentTextExtractionService = new DocumentTextExtractionService();
        $switchedOffService = new CoreDelegatingAgentDocumentTextExtractionServiceDouble();
        $switchedOffService->coreDocumentTextExtractionService = new DocumentTextExtractionService();
        $switchedOffService->coreDocumentTextExtractionUsed = false;

        $mailText = $mailService->extractDocumentText(AgentDriveFileContent::fromBytes("Subject: Hello\r\nFrom: a@example.com\r\n\r\nBody line", 'Hello.eml'));
        $wordText = $switchedOffService->extractDocumentText(AgentDriveFileContent::fromBytes(AgentDocumentFixtures::buildDocx(['Own reader']), 'Notes.docx'));

        self::assertSame(0, $mailService->documentsReadByCore);
        self::assertStringContainsString('Body line', implode("\n", $mailText->pageTexts));
        self::assertSame(0, $switchedOffService->documentsReadByCore);
        self::assertStringContainsString('Own reader', $wordText->pageTexts[0]);
    }

    protected function skipWithoutCoreService(): void
    {
        if (!class_exists(DocumentTextExtractionService::class)) {
            self::markTestSkipped('the installed mgamadeus/ddd has no DocumentTextExtractionService (4.5 on)');
        }
    }
}
