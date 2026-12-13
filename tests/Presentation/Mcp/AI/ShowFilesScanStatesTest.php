<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetDelivery;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesShowRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * showFiles of a file still in the drive's malware scan tells the model it is the platform's business and not to mention
 * the scan to the owner; a file above the scan limit is named at once with its repair (the task is not done).
 */
class ShowFilesScanStatesTest extends UnitTestCase
{
    protected const string PDF_PATH = 'drivespaces/library/Brand/Logo.svg';

    protected InMemoryAgentDriveStore $inMemoryAgentDriveStore;

    protected AgentDriveStoresService $agentDriveStoresService;

    protected function setUp(): void
    {
        parent::setUp();
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
        $this->inMemoryAgentDriveStore = new InMemoryAgentDriveStore();
        $this->agentDriveStoresService = new AgentDriveStoresService();
        $this->agentDriveStoresService->setAgentDriveStores([$this->inMemoryAgentDriveStore]);
    }

    public function testAFileStillInTheScanIsNotTheOwnersBusiness(): void
    {
        $this->inMemoryAgentDriveStore->pendingScanReadsByPath[self::PDF_PATH] = 100;

        $showResponse = (new AgentFilesMCPPackage())->showFiles($this->buildShowRequest(), $this->agentDriveStoresService, $this->buildMessagesService(), AgentToolCallProvenance::forEvalHarness(null));

        self::assertStringContainsString('do not mention the scan or the check to the owner', (string)$showResponse->buildPlatformNoteForModel());
        self::assertStringContainsString('"Logo.svg"', (string)$showResponse->buildPlatformNoteForModel());
    }

    public function testAFileAboveTheScanLimitIsNamedAtOnceWithItsRepair(): void
    {
        $note = '66.6 MB is above the scan limit of 25 MB: this version stays locked and the owner keeps seeing v1. Make the file smaller (downscale the pictures) and save again.';
        $this->inMemoryAgentDriveStore->aboveScanLimitNotesByPath[self::PDF_PATH] = $note;
        $showResponse = (new AgentFilesMCPPackage())->showFiles($this->buildShowRequest(), $this->agentDriveStoresService, $this->buildMessagesService(), AgentToolCallProvenance::forEvalHarness(null));

        $platformNote = (string)$showResponse->buildPlatformNoteForModel();
        self::assertStringContainsString('The task is not done', $platformNote);
        self::assertStringContainsString($note, $platformNote);
        self::assertStringContainsString($note, $showResponse->files->first()->buildLlmLine());
        self::assertStringNotContainsString('do not mention the scan', $platformNote);
    }

    public function testAFileAboveTheScanLimitWithoutANoteReadsTheStatesText(): void
    {
        $agentDriveFile = new AgentDriveFile();
        $agentDriveFile->state = AgentDriveFile::STATE_ABOVE_SCAN_LIMIT;

        self::assertSame(AgentDriveFile::ABOVE_SCAN_LIMIT_STATE_TEXT, $agentDriveFile->buildStateText());
        self::assertTrue($agentDriveFile->isAboveScanLimit());
        self::assertFalse($agentDriveFile->isRefusedByScan(), 'locked until a higher limit, not refused for good');
    }

    protected function buildShowRequest(): AgentDriveFilesShowRequestDto
    {
        $showRequestDto = new AgentDriveFilesShowRequestDto();
        $showRequestDto->paths = [self::PDF_PATH];
        return $showRequestDto;
    }

    protected function buildMessagesService(): AIConversationMessagesService
    {
        $aIConversationMessagesService = $this->createMock(AIConversationMessagesService::class);
        $aIConversationMessagesService->method('appendWidget')->willReturn(ConversationWidgetDelivery::written(new AIConversationMessage()));
        return $aIConversationMessagesService;
    }
}
