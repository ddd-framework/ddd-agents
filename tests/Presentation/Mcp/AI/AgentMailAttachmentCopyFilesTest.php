<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Domain\AI\Services\Drives\AgentFileTransfersService;
use DDD\Domain\AI\Services\Drives\FileSourcesAgentDriveStoreService;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Common\Services\Files\FileFlowPolicyService;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\Dtos\AgentDriveFileSaveRequestDto;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\AudienceRuleFileFlowPolicyService;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\ImportingInMemoryAgentDriveStore;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\OwnDriveForPersonalFilesFileFlowPolicyService;
use DDD\Tests\Agents\Support\Connections\TestMailAttachmentFileSourceService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * copyFiles saves a mail attachment (`mail/<id>`) into a drive folder with no code of its own: the reference resolves
 * through Core's FileSourcesService, the drive's import asks the flow rule and reads the bytes through the mail
 * source's gate. Core's default rule lets the PERSONAL attachment into the own drive; a host on the audience rule
 * refuses it, and the documented one-method override lets it into the own container again.
 */
class AgentMailAttachmentCopyFilesTest extends IntegrationTestCase
{
    public const string INVOICE_PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";

    protected TestMailAttachmentFileSourceService $mailAttachmentSource;

    protected ImportingInMemoryAgentDriveStore $importingAgentDriveStore;

    protected AgentDriveStoresService $agentDriveStoresService;

    protected AgentToolCallProvenance $callProvenance;

    protected function setUp(): void
    {
        parent::setUp();
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
        FakeAgentConnectionAdapter::seed(['mails' => [
            ['messageId' => '1a2507381b23a44f', 'from' => 'billing@example.com', 'subject' => 'Your invoice', 'labels' => ['INBOX'],
                'attachments' => [
                    ['attachmentId' => '1', 'fileName' => 'Invoice-2026-12.pdf', 'mimeType' => 'application/pdf', 'content' => self::INVOICE_PDF],
                    // a provider that names the part only "attachment" (Gmail does so for parts without a name)
                    ['attachmentId' => '2', 'fileName' => 'attachment', 'mimeType' => 'application/octet-stream', 'content' => self::INVOICE_PDF],
                ]],
        ]]);
        $this->mailAttachmentSource = new TestMailAttachmentFileSourceService();
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 34;
        $agentConnection->displayName = 'Mailbox';
        $agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = 1;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $this->mailAttachmentSource->addConnection($agentConnection);
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = 1;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_MAIL;
        $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_READ;
        $this->mailAttachmentSource->gateOperationsService->boardConnectionsService->permissions->add($agentConnectionPermission);
        $fileSourcesService = new FileSourcesService();
        $fileSourcesService->setFileSources([$this->mailAttachmentSource]);
        $this->replaceService(FileSourcesService::class, $fileSourcesService);
        $this->importingAgentDriveStore = new ImportingInMemoryAgentDriveStore();
        $this->agentDriveStoresService = new AgentDriveStoresService();
        $this->agentDriveStoresService->setAgentDriveStores([$this->importingAgentDriveStore, new FileSourcesAgentDriveStoreService()]);
        $this->replaceService(AgentDriveStoresService::class, $this->agentDriveStoresService);
        $this->callProvenance = AgentToolCallProvenance::forEvalHarness(null);
        $this->callProvenance->toolName = 'copyFiles';
        $this->callProvenance->conversationOwnerAccountId = 1;
        $this->mailAttachmentSource->testToolCallScopeService->enterToolCall($this->callProvenance);
    }

    protected function onTearDown(): void
    {
        FakeAgentConnectionAdapter::reset();
    }

    protected function copyInvoiceIntoInvoices(string $mailAttachmentReference = 'mail/34-1a2507381b23a44f-1'): string
    {
        $saveRequestDto = new AgentDriveFileSaveRequestDto();
        $saveRequestDto->paths = [$mailAttachmentReference];
        $saveRequestDto->to = 'invoices';
        $ownerConsentsService = $this->createMock(OwnerConsentsService::class);
        $ownerConsentsService->expects(self::never())->method('requireOwnerConsentForStep');
        return (new AgentFilesMCPPackage())->copyFiles($saveRequestDto, $this->agentDriveStoresService, new AgentFileTransfersService(), $ownerConsentsService, $this->callProvenance)->toLlmMarkdown();
    }

    public function testCoresDefaultRuleCopiesThePersonalAttachmentIntoTheOwnDrive(): void
    {
        $this->importingAgentDriveStore->fileFlowPolicyService = new FileFlowPolicyService();
        $copyAnswer = $this->copyInvoiceIntoInvoices();
        self::assertStringStartsWith('Copied 1 file(s) into invoices.', $copyAnswer);
        self::assertSame(['invoices/Invoice-2026-12.pdf' => self::INVOICE_PDF], $this->importingAgentDriveStore->importedContentsByPath);
        self::assertSame(1, $this->mailAttachmentSource->countingMailAdapter->attachmentByteFetches, 'facts and copy share one read');
    }

    public function testAnAttachmentNamedOnlyAttachmentIsStoredUnderTheSubjectWithTheMeasuredExtension(): void
    {
        $this->importingAgentDriveStore->fileFlowPolicyService = new FileFlowPolicyService();
        self::assertStringStartsWith('Copied 1 file(s) into invoices.', $this->copyInvoiceIntoInvoices('mail/34-1a2507381b23a44f-2'));
        self::assertSame(['invoices/Your invoice.pdf' => self::INVOICE_PDF], $this->importingAgentDriveStore->importedContentsByPath);
    }

    public function testTheAudienceRuleRefusesItAndTheDocumentedOverrideAllowsTheOwnDrive(): void
    {
        $this->importingAgentDriveStore->fileFlowPolicyService = new AudienceRuleFileFlowPolicyService();
        $refusedAnswer = $this->copyInvoiceIntoInvoices();
        self::assertStringContainsString('mail/34-1a2507381b23a44f-1', $refusedAnswer);
        self::assertSame([], $this->importingAgentDriveStore->importedContentsByPath, 'a PERSONAL file is copied nowhere under the audience rule');

        $this->importingAgentDriveStore->fileFlowPolicyService = new OwnDriveForPersonalFilesFileFlowPolicyService();
        self::assertStringStartsWith('Copied 1 file(s) into invoices.', $this->copyInvoiceIntoInvoices());
        self::assertSame(['invoices/Invoice-2026-12.pdf' => self::INVOICE_PDF], $this->importingAgentDriveStore->importedContentsByPath);
    }
}
