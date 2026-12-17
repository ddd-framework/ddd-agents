<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetDelivery;
use DDD\Domain\AI\Entities\Conversations\Widgets\DriveFilesConversationWidget;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesMcpResponseDto;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFilesShowRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * showFiles reads each file's card as the owner's chat will read it before it writes a file widget: a file the chat
 * cannot show (a connected drive's file the store's cards do not answer, a file the owner may not read) is named with
 * its open link and never claimed as shown; with no showable file no widget is written at all. Open links are named for
 * where they open: a connected drive's file "open in Google Drive", never "the application's drive screen".
 */
class ShowFilesCardCheckTest extends UnitTestCase
{
    protected const string CERTIFICATE_PATH = 'drivespaces/gdrive/Certificate.pdf';
    protected const string CERTIFICATE_LINK = 'https://drive.example/file/d/29/view';
    protected const string PLAN_PATH = 'reports/Plan.md';

    protected InMemoryAgentDriveStore $inMemoryAgentDriveStore;

    protected AgentDriveStoresService $agentDriveStoresService;

    /** @var DriveFilesConversationWidget[] the widgets written into the chat */
    protected array $writtenWidgets = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
        $this->inMemoryAgentDriveStore = new InMemoryAgentDriveStore();
        $this->inMemoryAgentDriveStore->mountsConnectedDrive = true;
        $this->inMemoryAgentDriveStore->referencesByPath[self::CERTIFICATE_PATH] = 'external/29';
        $this->inMemoryAgentDriveStore->openLinksByPath[self::CERTIFICATE_PATH] = self::CERTIFICATE_LINK;
        $this->inMemoryAgentDriveStore->openLinksByPath[self::PLAN_PATH] = '/admin/drive?file=1';
        $this->agentDriveStoresService = new AgentDriveStoresService();
        $this->agentDriveStoresService->setAgentDriveStores([$this->inMemoryAgentDriveStore]);
    }

    public function testNoWidgetAndNoClaimWhenTheChatCanShowNoneOfTheFiles(): void
    {
        $this->inMemoryAgentDriveStore->referencesWithoutCard = ['external/29'];

        $showResponse = $this->showFiles([self::CERTIFICATE_PATH]);

        self::assertSame([], $this->writtenWidgets, 'no empty file widget');
        self::assertSame(AgentFilesMCPPackage::SHOW_FILES_NONE_SHOWN_LINE, $showResponse->note);
        self::assertStringNotContainsString(AgentFilesMCPPackage::SHOW_FILES_SHOWN_LINE, (string)$showResponse->note);
        self::assertCount(1, $showResponse->refusedLines);
        self::assertStringContainsString('"Certificate.pdf" (external/29): not shown', $showResponse->refusedLines[0]);
        self::assertStringContainsString('open in Google Drive: [Certificate.pdf](' . self::CERTIFICATE_LINK . ')', $showResponse->refusedLines[0]);
        self::assertStringContainsString('Never say the files are shown', (string)$showResponse->buildPlatformNoteForModel());
        self::assertSame([null], $this->inMemoryAgentDriveStore->cardHydrationKeysAsked, 'the card read runs with the conversation\'s space (none here)');
    }

    public function testTheWidgetShowsOnlyTheShowableFilesAndNamesTheOthers(): void
    {
        $this->inMemoryAgentDriveStore->referencesWithoutCard = ['external/29'];

        $showResponse = $this->showFiles([self::PLAN_PATH, self::CERTIFICATE_PATH]);

        self::assertCount(1, $this->writtenWidgets);
        self::assertSame(['drive/1'], $this->writtenWidgets[0]->references);
        self::assertSame(['drive/1'], array_values(array_map(static fn ($shownFile): string => $shownFile->reference, $showResponse->files->getElements())));
        self::assertStringStartsWith(AgentFilesMCPPackage::SHOW_FILES_SHOWN_LINE, (string)$showResponse->note);
        self::assertStringContainsString("Open links (the application's drive screen):\n- [Plan.md](/admin/drive?file=1)", (string)$showResponse->note);
        self::assertStringContainsString('external/29): not shown', $showResponse->refusedLines[0] ?? '');
        self::assertStringContainsString('the files of the lines are NOT shown', (string)$showResponse->buildPlatformNoteForModel());
    }

    public function testAConnectedDrivesShownFileIsLinkedAsOpenInItsProvider(): void
    {
        $showResponse = $this->showFiles([self::CERTIFICATE_PATH]);

        self::assertCount(1, $this->writtenWidgets);
        self::assertStringContainsString("Open links (open in Google Drive):\n- [Certificate.pdf](" . self::CERTIFICATE_LINK . ')', (string)$showResponse->note);
        self::assertStringNotContainsString("application's drive screen", (string)$showResponse->note);
    }

    public function testAFailedCardReadKeepsTheWidgetButClaimsNoCheck(): void
    {
        $this->inMemoryAgentDriveStore->failsCardRead = true;

        $showResponse = $this->showFiles([self::PLAN_PATH]);

        self::assertCount(1, $this->writtenWidgets, 'nothing is known: the widget is written as before');
        self::assertStringContainsString(AgentFilesMCPPackage::SHOW_FILES_NOT_CHECKED_LINE, (string)$showResponse->note);
        self::assertSame([], $showResponse->refusedLines);
    }

    public function testTheTargetOfAnOpenLinkWithoutAMount(): void
    {
        self::assertSame(AgentFilesMCPPackage::OPEN_LINK_TARGET_APPLICATION_SCREEN, AgentFilesMCPPackage::buildOpenLinkTarget('/admin/drive?file=1', null));
        self::assertSame('open in the connected drive', AgentFilesMCPPackage::buildOpenLinkTarget(self::CERTIFICATE_LINK, null));
    }

    /** @param string[] $paths */
    protected function showFiles(array $paths): AgentDriveFilesMcpResponseDto
    {
        $showRequestDto = new AgentDriveFilesShowRequestDto();
        $showRequestDto->paths = $paths;
        $aIConversationMessagesService = $this->createMock(AIConversationMessagesService::class);
        $aIConversationMessagesService->method('appendWidget')->willReturnCallback(function (AgentToolCallProvenance $callProvenance, DriveFilesConversationWidget $driveFilesWidget): ConversationWidgetDelivery {
            $this->writtenWidgets[] = $driveFilesWidget;
            return ConversationWidgetDelivery::written(new AIConversationMessage());
        });
        return (new AgentFilesMCPPackage())->showFiles($showRequestDto, $this->agentDriveStoresService, $aIConversationMessagesService, AgentToolCallProvenance::forEvalHarness(null));
    }
}
