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
 * showFiles of a file still in the drive's malware scan reads it again for a few seconds, so a file the agent just made
 * is shown readable; still in the scan after the wait, the model is told it is the platform's business and not to
 * mention the scan to the owner.
 */
class ShowFilesWaitsForTheScanTest extends UnitTestCase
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

    public function testAFileTheScanReleasesWithinTheWaitIsShownReadable(): void
    {
        $this->inMemoryAgentDriveStore->pendingScanReadsByPath[self::PDF_PATH] = 3;
        $agentFilesMCPPackage = new NotPausingAgentFilesMCPPackage();

        $showResponse = $agentFilesMCPPackage->showFiles($this->buildShowRequest(), $this->agentDriveStoresService, $this->buildMessagesService(), AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame(3, $agentFilesMCPPackage->pauseCount);
        self::assertNotSame(AgentDriveFile::STATE_PENDING_SCAN, $showResponse->files->first()->state);
        self::assertSame(AgentFilesMCPPackage::SHOW_FILES_GUIDANCE_LINE, $showResponse->buildPlatformNoteForModel());
    }

    public function testAFileStillInTheScanAfterTheWaitIsNotTheOwnersBusiness(): void
    {
        $this->inMemoryAgentDriveStore->pendingScanReadsByPath[self::PDF_PATH] = 100;
        $agentFilesMCPPackage = new NotPausingAgentFilesMCPPackage();

        $showResponse = $agentFilesMCPPackage->showFiles($this->buildShowRequest(), $this->agentDriveStoresService, $this->buildMessagesService(), AgentToolCallProvenance::forEvalHarness(null));

        self::assertSame(AgentFilesMCPPackage::SHOW_FILES_SCAN_POLLS, $agentFilesMCPPackage->pauseCount, 'bounded');
        self::assertStringContainsString('do not mention the scan or the check to the owner', (string)$showResponse->buildPlatformNoteForModel());
        self::assertStringContainsString('"Logo.svg"', (string)$showResponse->buildPlatformNoteForModel());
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
