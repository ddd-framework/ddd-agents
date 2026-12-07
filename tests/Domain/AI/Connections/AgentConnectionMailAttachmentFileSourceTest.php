<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailAttachmentReference;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment;
use DDD\Domain\Common\Entities\Files\Sources\FileReference;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailAttachmentFileSourceService;
use DDD\Domain\Common\Entities\Files\Sources\FileAudience;
use DDD\Domain\Common\Entities\Files\Sources\FileFamily;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Tests\Agents\Support\Connections\TestMailAttachmentFileSourceService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Mail attachments as the file source `mail`: read through the FAKE mailbox behind the real connection gate (usable,
 * audience, level READ, audit), facts measured from the bytes, the cap checked before the bytes are fetched, malformed
 * ids and calls outside a tool call never looked up, the audience PERSONAL for a connection only its owner uses and
 * INTERNAL for one shared with a space.
 */
class AgentConnectionMailAttachmentFileSourceTest extends UnitTestCase
{
    public const string INVOICE_PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    /** @var string A 1x1 PNG */
    public const string PIXEL_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected TestMailAttachmentFileSourceService $mailAttachmentSource;

    protected AgentToolCallProvenance $callProvenance;

    protected function setUp(): void
    {
        parent::setUp();
        FakeAgentConnectionAdapter::seed(['mails' => [
            ['messageId' => '1a2507381b23a44f', 'threadId' => '1a2507381b23a44f', 'from' => 'billing@example.com', 'subject' => 'Your invoice',
                'bodyText' => 'Your invoice PDF is attached.', 'labels' => ['INBOX'],
                'attachments' => [
                    // the declared type and size are the sender's words and wrong on purpose
                    ['attachmentId' => '1', 'fileName' => '../Invoice 2026-12.pdf', 'mimeType' => 'image/png', 'sizeBytes' => 70, 'content' => self::INVOICE_PDF],
                    ['attachmentId' => '2', 'fileName' => 'scan.tiff', 'sizeBytes' => 5_000_000, 'content' => str_repeat('x', 64)],
                ]],
            ['messageId' => '1a2507381b23a450', 'threadId' => '1a2507381b23a450', 'from' => 'billing@example.com', 'subject' => 'Your receipt from ACME #2051',
                'bodyText' => 'Receipts attached.', 'labels' => ['INBOX'],
                'attachments' => [
                    // the provider names the part "attachment" and declares a type the bytes do not have
                    ['attachmentId' => '1', 'fileName' => 'attachment', 'mimeType' => 'application/octet-stream', 'content' => self::INVOICE_PDF],
                    ['attachmentId' => '2', 'fileName' => 'attachment', 'contentTypeHeader' => 'application/pdf; name="Invoice-2051.pdf"', 'content' => self::INVOICE_PDF],
                    ['attachmentId' => '3', 'fileName' => 'attachment', 'contentDispositionHeader' => "attachment; filename*=UTF-8''Rechnung%20M%C3%A4rz.pdf", 'content' => self::INVOICE_PDF],
                    ['attachmentId' => '4', 'fileName' => 'rechnung', 'content' => self::INVOICE_PDF],
                    ['attachmentId' => '5', 'fileName' => 'photo.pdf', 'contentBase64' => self::PIXEL_PNG_BASE64],
                    ['attachmentId' => '6', 'fileName' => "..\\..\\evil\u{0007}\u{202E}.pdf", 'content' => self::INVOICE_PDF],
                    ['attachmentId' => '7', 'fileName' => 'data', 'contentBase64' => base64_encode("\x00\x9F\x13\xEE\x01\x02\xFA\x7Frandom")],
                ]],
            // a fixture id with hyphens, as the FAKE provider accepts them
            ['messageId' => 'fixture-mail-1', 'threadId' => 'fixture-mail-1', 'from' => 'billing@example.com', 'subject' => 'Fixture invoice',
                'bodyText' => 'Attached.', 'labels' => ['INBOX'],
                'attachments' => [
                    ['attachmentId' => '1', 'fileName' => 'fixture.pdf', 'content' => self::INVOICE_PDF],
                ]],
        ]]);
        $this->mailAttachmentSource = new TestMailAttachmentFileSourceService();
        $this->mailAttachmentSource->addConnection($this->buildConnection(34, 1));
        $this->mailAttachmentSource->addConnection($this->buildConnection(35, 2));
        $this->setMailLevel(AgentConnectionPermission::LEVEL_READ);
        $this->callProvenance = new AgentToolCallProvenance(conversationId: 50, toolName: 'copyFiles');
        $this->callProvenance->conversationOwnerAccountId = 1;
        $this->mailAttachmentSource->testToolCallScopeService->enterToolCall($this->callProvenance);
    }

    protected function tearDown(): void
    {
        FakeAgentConnectionAdapter::reset();
        parent::tearDown();
    }

    public function testAnAttachmentIsReadThroughTheGateWithFactsMeasuredFromItsBytes(): void
    {
        $fileFactsSet = $this->mailAttachmentSource->findFilesFacts(['34-1a2507381b23a44f-1']);
        $fileFacts = $fileFactsSet->first();
        self::assertNotNull($fileFacts);
        self::assertSame('mail/34-1a2507381b23a44f-1', $fileFacts->fileReference->toString());
        self::assertSame('Invoice 2026-12.pdf', $fileFacts->name, 'the sender\'s name cut to a plain file name');
        self::assertSame('application/pdf', $fileFacts->contentType, 'measured from the bytes, not the declared image/png');
        self::assertSame(FileFamily::PDF, $fileFacts->family);
        self::assertSame(strlen(self::INVOICE_PDF), $fileFacts->sizeBytes, 'measured, not the declared 70');
        self::assertSame(hash('sha256', self::INVOICE_PDF), $fileFacts->sha256);
        self::assertTrue($fileFacts->isContentUntrusted);
        self::assertSame(FileAudience::PERSONAL, $fileFacts->audience, 'a connection only its owner uses');

        $fileContent = $this->mailAttachmentSource->readFileContent('34-1a2507381b23a44f-1', 1_000_000);
        self::assertSame(self::INVOICE_PDF, $fileContent->getContent());
        self::assertSame(1, $this->mailAttachmentSource->countingMailAdapter->attachmentByteFetches, 'the facts\' bytes serve the read of the same call');

        $recordedAction = $this->mailAttachmentSource->gateOperationsService->recordingActionsService->lastRecordedAction();
        self::assertSame(AgentConnectionAction::OPERATION_READ, $recordedAction?->operation);
        self::assertSame(AgentConnectionAction::OUTCOME_DONE, $recordedAction?->outcome);
        self::assertSame('copyFiles', $recordedAction?->toolName, 'audited under the tool that read it');
    }

    public function testEverySinkGetsANameThatFitsTheMeasuredType(): void
    {
        $expectedNamesById = [
            '34-1a2507381b23a450-1' => 'Your receipt from ACME #2051.pdf',
            '34-1a2507381b23a450-2' => 'Invoice-2051.pdf',
            '34-1a2507381b23a450-3' => 'Rechnung März.pdf',
            '34-1a2507381b23a450-4' => 'rechnung.pdf',
            '34-1a2507381b23a450-5' => 'photo.pdf.png',
            '34-1a2507381b23a450-6' => 'evil.pdf',
            '34-1a2507381b23a450-7' => 'data',
        ];
        $fileFactsSet = $this->mailAttachmentSource->findFilesFacts(array_keys($expectedNamesById));
        foreach ($expectedNamesById as $id => $expectedName) {
            $fileFacts = $fileFactsSet->findByFileReference(AgentConnectionMailAttachmentReference::tryFromId($id)->toFileReference());
            self::assertSame($expectedName, $fileFacts?->name, $id);
            self::assertSame($expectedName, $this->mailAttachmentSource->readFileContent($id, 1_000_000)->fileFacts->name, 'the read names it like the facts: ' . $id);
        }
        self::assertSame('image/png', $fileFactsSet->findByFileReference(AgentConnectionMailAttachmentReference::tryFromId('34-1a2507381b23a450-5')->toFileReference())?->contentType);
    }

    public function testLevelOffRefusesBeforeTheMailboxIsAsked(): void
    {
        $this->setMailLevel(AgentConnectionPermission::LEVEL_OFF);
        try {
            $this->mailAttachmentSource->findFilesFacts(['34-1a2507381b23a44f-1']);
            self::fail('level OFF must refuse');
        } catch (BadRequestException $refused) {
            self::assertStringContainsString('allows MAIL only at level OFF', $refused->getMessage());
        }
        self::assertSame([], $this->mailAttachmentSource->countingMailAdapter->attachmentLookups);
    }

    public function testAConversationOthersReadGetsNoAttachmentOfAConnectionOnlyForTheOwner(): void
    {
        $this->mailAttachmentSource->gateOperationsService->boardConnectionsService->conversationIdsReadByOthers = [50];
        try {
            $this->mailAttachmentSource->readFileContent('34-1a2507381b23a44f-1', 1_000_000);
            self::fail('the audience gate must refuse');
        } catch (BadRequestException $refused) {
            self::assertStringContainsString('"only for me"', $refused->getMessage());
        }
        self::assertSame([], $this->mailAttachmentSource->countingMailAdapter->attachmentLookups);
    }

    public function testTheCapRefusesBeforeTheBytesAreFetched(): void
    {
        $this->mailAttachmentSource->maxAttachmentBytes = 1_000;
        try {
            $this->mailAttachmentSource->findFilesFacts(['34-1a2507381b23a44f-2']);
            self::fail('an attachment over the cap must be refused');
        } catch (BadRequestException $refused) {
            self::assertStringContainsString('larger than 1000 bytes', $refused->getMessage());
        }
        self::assertSame(0, $this->mailAttachmentSource->countingMailAdapter->attachmentByteFetches, 'refused from the stated size, nothing fetched');

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('larger than 20 bytes');
        $this->mailAttachmentSource->readFileContent('34-1a2507381b23a44f-1', 20);
    }

    public function testMalformedIdsAndCallsOutsideAToolCallAreNeverLookedUp(): void
    {
        $malformedIds = ['../1', '34-1a2507381b23a44f', '0-1a2507381b23a44f-1', '34-1a25!7381b23a44f-1', '34-1a2507381b23a44f-1.2',
            '34-' . str_repeat('a', 65) . '-1', '34-1a2507381b23a44f-1_2_3_4_5_6_7_8_9', ''];
        self::assertSame(0, $this->mailAttachmentSource->findFilesFacts($malformedIds)->count());
        foreach ($malformedIds as $malformedId) {
            self::assertNull(AgentConnectionMailAttachmentReference::tryFromId($malformedId), $malformedId);
        }
        self::assertSame(0, $this->mailAttachmentSource->findFilesFacts(['35-1a2507381b23a44f-1'])->count(), 'a connection of another account does not exist here');
        self::assertSame([], $this->mailAttachmentSource->countingMailAdapter->attachmentLookups);

        $this->mailAttachmentSource->testToolCallScopeService->leaveToolCall(null);
        self::assertSame(0, $this->mailAttachmentSource->findFilesFacts(['34-1a2507381b23a44f-1'])->count(), 'outside a tool call no attachment exists');
        self::assertSame([], $this->mailAttachmentSource->countingMailAdapter->attachmentLookups);
        $this->expectException(NotFoundException::class);
        $this->mailAttachmentSource->readFileContent('34-1a2507381b23a44f-1', 1_000_000);
    }

    public function testAnUnknownMailAndAMissingPartGetTheSameNotFound(): void
    {
        self::assertSame(0, $this->mailAttachmentSource->findFilesFacts(['34-1a2507381b23a44f-9', '34-ffff-1'])->count());
        $notFoundTexts = [];
        foreach (['34-1a2507381b23a44f-9' => 'a missing part', '34-ffff-1' => 'an unknown mail'] as $referenceId => $case) {
            try {
                $this->mailAttachmentSource->readFileContent($referenceId, 1_000_000);
                self::fail($case . ' is not found');
            } catch (NotFoundException $notFound) {
                $notFoundTexts[] = str_replace($referenceId, '<id>', $notFound->getMessage());
            }
        }
        self::assertSame($notFoundTexts[0], $notFoundTexts[1], 'the answer does not tell a missing part from an unknown mail');
        self::assertSame(AgentConnectionAction::OUTCOME_DONE, $this->mailAttachmentSource->gateOperationsService->recordingActionsService->lastRecordedAction()?->outcome, 'no provider error');
    }

    public function testAMailboxSharedWithASpaceForMailGivesInternalFiles(): void
    {
        $this->addRelease(901, AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_READ]));
        $fileFacts = $this->mailAttachmentSource->findFilesFacts(['34-1a2507381b23a44f-1'])->first();
        self::assertSame(FileAudience::INTERNAL, $fileFacts?->audience);
    }

    public function testAConnectionSharedOnlyForItsCalendarOrDriveKeepsPersonalFiles(): void
    {
        $this->addRelease(902, AgentConnectionCapabilityCeilings::fromLevelsByCapability([
            AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_READ,
            AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ,
        ]));
        $fileFacts = $this->mailAttachmentSource->findFilesFacts(['34-1a2507381b23a44f-1'])->first();
        self::assertSame(FileAudience::PERSONAL, $fileFacts?->audience, 'MAIL is OFF for every space: the mails stay the owner\'s');
    }

    protected function addRelease(int $releaseId, AgentConnectionCapabilityCeilings $capabilityCeilings): void
    {
        $agentConnectionRelease = AgentConnectionRelease::newInstance();
        $agentConnectionRelease->id = $releaseId;
        $agentConnectionRelease->agentConnectionId = 34;
        $agentConnectionRelease->agentSpaceId = 7;
        $agentConnectionRelease->capabilityCeilings = $capabilityCeilings;
        $this->mailAttachmentSource->gateOperationsService->boardConnectionsService->releases->add($agentConnectionRelease);
    }

    public function testTheReferenceKeepsItsPartAndStaysShort(): void
    {
        $mailAttachmentReference = AgentConnectionMailAttachmentReference::fromParts(34, '1a2507381b23a44f', '1.2');
        self::assertSame('mail/34-1a2507381b23a44f-1_2', $mailAttachmentReference?->toString());
        $readBackReference = AgentConnectionMailAttachmentReference::tryFromId('34-1a2507381b23a44f-1_2');
        self::assertSame('1.2', $readBackReference?->attachmentId);
        self::assertSame('1a2507381b23a44f', $readBackReference?->messageId);
        self::assertNull(AgentConnectionMailAttachmentReference::fromParts(34, '1a2507381b23a44f', 'ANGjdJ8' . str_repeat('x', 200)), 'a provider attachment id is never a part');
        self::assertSame(AgentConnectionMailAttachmentFileSourceService::SOURCE_NAME, $mailAttachmentReference?->toFileReference()->sourceName);
    }

    public function testAMessageIdWithHyphensRoundTripsAndItsAttachmentIsRead(): void
    {
        $mailAttachmentReference = AgentConnectionMailAttachmentReference::fromParts(34, 'fixture-mail-1', '1');
        self::assertSame('mail/34-fixture_2Dmail_2D1-1', $mailAttachmentReference?->toString(), 'every byte but a letter or digit is escaped');
        $readBackReference = AgentConnectionMailAttachmentReference::tryFromId('34-fixture_2Dmail_2D1-1');
        self::assertSame(['fixture-mail-1', '1'], [$readBackReference?->messageId, $readBackReference?->attachmentId]);

        $fileFacts = $this->mailAttachmentSource->findFilesFacts(['34-fixture_2Dmail_2D1-1'])->first();
        self::assertSame('mail/34-fixture_2Dmail_2D1-1', $fileFacts?->fileReference->toString());
        self::assertSame(self::INVOICE_PDF, $this->mailAttachmentSource->readFileContent('34-fixture_2Dmail_2D1-1', 1_000_000)->getContent());
    }

    public function testEveryProviderIdRoundTripsAndReferencesOfEarlierVersionsKeepTheirForm(): void
    {
        foreach (['1a2507381b23a44f', '4211', 'ABCdef09'] as $literalMessageId) {
            self::assertSame('34-' . $literalMessageId . '-2_1', AgentConnectionMailAttachmentReference::fromParts(34, $literalMessageId, '2.1')?->toId(), 'Gmail hex ids and IMAP UIDs are written as before');
        }
        foreach (['a_b', 'x.y@host', '<id+1/2=>', "tab\tnew\nline", 'ünï'] as $providerMessageId) {
            $referenceId = (string)AgentConnectionMailAttachmentReference::fromParts(34, $providerMessageId, '1')?->toId();
            self::assertMatchesRegularExpression('/^' . FileReference::ID_PATTERN . '$/', $referenceId, $providerMessageId);
            self::assertSame($providerMessageId, AgentConnectionMailAttachmentReference::tryFromId($referenceId)?->messageId, $providerMessageId);
        }
        foreach (['34-fixture_2dmail-1' => 'lower-case hex', '34-_41bc-1' => 'an escaped letter', '34-ab_2-1' => 'a cut escape', '34-ab_ZZ-1' => 'no hex'] as $nonCanonicalId => $case) {
            self::assertNull(AgentConnectionMailAttachmentReference::tryFromId($nonCanonicalId), $case);
        }
    }

    public function testIdsAReferenceCannotCarryNameTheirReason(): void
    {
        self::assertNull(AgentConnectionMailAttachmentReference::findReasonWithoutReference(34, 'fixture-mail-1', '1'));
        self::assertSame(AgentConnectionMailAttachment::FILE_REFERENCE_UNAVAILABLE_FORM, AgentConnectionMailAttachmentReference::findReasonWithoutReference(34, 'fixture-mail-1', 'invoice.pdf'));
        self::assertSame(AgentConnectionMailAttachment::FILE_REFERENCE_UNAVAILABLE_TOO_LONG, AgentConnectionMailAttachmentReference::findReasonWithoutReference(34, str_repeat('a', 65), '1'));
        self::assertSame(AgentConnectionMailAttachment::FILE_REFERENCE_UNAVAILABLE_TOO_LONG, AgentConnectionMailAttachmentReference::findReasonWithoutReference(34, str_repeat('-', 60), '1'), 'escaped beyond 128 characters');
    }

    protected function setMailLevel(string $level): void
    {
        $permissions = $this->mailAttachmentSource->gateOperationsService->boardConnectionsService->permissions;
        foreach ($permissions->getElements() as $agentConnectionPermission) {
            $permissions->remove($agentConnectionPermission);
        }
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = 1;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_MAIL;
        $agentConnectionPermission->level = $level;
        $permissions->add($agentConnectionPermission);
    }

    protected function buildConnection(int $connectionId, int $accountId): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = $connectionId;
        $agentConnection->displayName = 'Mailbox ' . $connectionId;
        $agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = $accountId;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        return $agentConnection;
    }
}
