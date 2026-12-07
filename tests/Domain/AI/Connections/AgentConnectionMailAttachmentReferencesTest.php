<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsMailMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionMailThreadRequestDto;
use DDD\Tests\Agents\Support\Connections\MailWidgetsTestMCPPackage;
use DDD\Tests\Agents\Support\Connections\MailWidgetsTestOperationsService;
use DDD\Tests\Agents\Support\Connections\MailWidgetTestMessages;
use DDD\Tests\Agents\Support\Connections\ScriptedMailAgentConnectionAdapter;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The model-facing result of readMailThread names each attachment by its file reference (`mail/<id>`), so the model
 * never builds one; a message id of any form round-trips; an attachment whose part id has another form gets none and
 * says why (its reason, the count in the platform note).
 */
class AgentConnectionMailAttachmentReferencesTest extends UnitTestCase
{
    use MailWidgetTestMessages;

    public function testTheThreadResultCarriesTheReferenceOfEachAttachment(): void
    {
        $mailAdapter = new ScriptedMailAgentConnectionAdapter();
        $invoiceMail = self::buildMailMessage('1a2507381b23a44f');
        $invoiceMail->addAttachment(self::buildAttachment('1', 'invoice.pdf'));
        $invoiceMail->addAttachment(self::buildAttachment('1.2', 'receipt.pdf'));
        $invoiceMail->addAttachment(self::buildAttachment('invoice.pdf', 'named-by-file-name.pdf'));
        $mailAdapter->addMail($invoiceMail);
        $fixtureMail = self::buildMailMessage('fixture-mail-1');
        $fixtureMail->addAttachment(self::buildAttachment('1', 'fixture.pdf'));
        $mailAdapter->addMail($fixtureMail);
        $mailPackage = new MailWidgetsTestMCPPackage(self::buildMailConnection(), $mailAdapter, new MailWidgetsTestOperationsService());
        $threadRequestDto = new AgentConnectionMailThreadRequestDto();
        $threadRequestDto->threadId = 'thread-1';
        $sourceUserMessage = AIConversationMessage::newInstance();
        $sourceUserMessage->indexInConversation = 4;

        $responseDto = $mailPackage->readMailThread($threadRequestDto, new AgentToolCallProvenance(sourceUserMessage: $sourceUserMessage, conversationId: 50, toolName: 'readMailThread'));

        $fileReferences = [];
        $unavailableReasons = [];
        foreach ($responseDto->mailMessages?->getElements() ?? [] as $mailMessage) {
            foreach ($mailMessage->attachments->getElements() as $mailAttachment) {
                /** @var AgentConnectionMailAttachment $mailAttachment */
                $fileReferences[$mailAttachment->fileName] = $mailAttachment->fileReference;
                $unavailableReasons[$mailAttachment->fileName] = $mailAttachment->fileReferenceUnavailableReason;
            }
        }
        self::assertSame([
            'invoice.pdf' => 'mail/12-1a2507381b23a44f-1',
            'receipt.pdf' => 'mail/12-1a2507381b23a44f-1_2',
            'named-by-file-name.pdf' => null,
            'fixture.pdf' => 'mail/12-fixture_2Dmail_2D1-1',
        ], $fileReferences, 'a message id with hyphens gets its reference too');
        self::assertSame(AgentConnectionMailAttachment::FILE_REFERENCE_UNAVAILABLE_FORM, $unavailableReasons['named-by-file-name.pdf'], 'an attachment without a reference says why');
        self::assertNull($unavailableReasons['invoice.pdf']);
        self::assertSame(
            AgentConnectionsMailMCPPackage::MAIL_THREAD_SHOWN . "\n" . AgentConnectionsMailMCPPackage::MAIL_ATTACHMENT_REFERENCES_NOTE
            . "\n" . sprintf(AgentConnectionsMailMCPPackage::ATTACHMENTS_WITHOUT_REFERENCE_NOTE, 1),
            $responseDto->buildPlatformNoteForModel(),
            'the guidance goes to the platform note'
        );
        self::assertNull($responseDto->note, 'never into the screened result');
        self::assertStringNotContainsString('platformNoteLines', (string)json_encode($responseDto->toObject()));
        self::assertStringContainsString('"fileReference":"mail\/12-1a2507381b23a44f-1"', (string)json_encode($responseDto->toObject()), 'the model reads it in the result');
    }

    public function testAResultWithoutAttachmentsGetsNoReferenceNote(): void
    {
        $mailAdapter = new ScriptedMailAgentConnectionAdapter();
        $mailAdapter->addMail(self::buildMailMessage('m1'));
        $mailPackage = new MailWidgetsTestMCPPackage(self::buildMailConnection(), $mailAdapter, new MailWidgetsTestOperationsService());
        $mailPackage->testOperationsService->isUnattended = true;
        $threadRequestDto = new AgentConnectionMailThreadRequestDto();
        $threadRequestDto->threadId = 'thread-1';
        $responseDto = $mailPackage->readMailThread($threadRequestDto, new AgentToolCallProvenance(conversationId: 50, toolName: 'readMailThread'));
        self::assertNull($responseDto->buildPlatformNoteForModel());
    }
}
