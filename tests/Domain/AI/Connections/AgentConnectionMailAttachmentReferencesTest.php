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
 * never builds one; an attachment whose part id has another form gets none.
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
        $mailPackage = new MailWidgetsTestMCPPackage(self::buildMailConnection(), $mailAdapter, new MailWidgetsTestOperationsService());
        $threadRequestDto = new AgentConnectionMailThreadRequestDto();
        $threadRequestDto->threadId = 'thread-1';
        $sourceUserMessage = AIConversationMessage::newInstance();
        $sourceUserMessage->indexInConversation = 4;

        $responseDto = $mailPackage->readMailThread($threadRequestDto, new AgentToolCallProvenance(sourceUserMessage: $sourceUserMessage, conversationId: 50, toolName: 'readMailThread'));

        $fileReferences = [];
        foreach ($responseDto->mailMessages?->first()?->attachments->getElements() ?? [] as $mailAttachment) {
            /** @var AgentConnectionMailAttachment $mailAttachment */
            $fileReferences[$mailAttachment->fileName] = $mailAttachment->fileReference;
        }
        self::assertSame([
            'invoice.pdf' => 'mail/12-1a2507381b23a44f-1',
            'receipt.pdf' => 'mail/12-1a2507381b23a44f-1_2',
            'named-by-file-name.pdf' => null,
        ], $fileReferences);
        self::assertSame(
            AgentConnectionsMailMCPPackage::MAIL_THREAD_SHOWN . "\n" . AgentConnectionsMailMCPPackage::MAIL_ATTACHMENT_REFERENCES_NOTE,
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
