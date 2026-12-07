<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetOrigin;
use DDD\Domain\AI\Entities\Conversations\Widgets\MailDraftPreviewConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\MailMessagesConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\MailThreadConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultUntrustedSegments;
use DDD\Domain\AI\Exceptions\Conversations\OwnerConsentMissingException;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsMailMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionMailComposeRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionMailSearchRequestDto;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionMailThreadRequestDto;
use DDD\Tests\Agents\Support\Connections\MailWidgetsTestMCPPackage;
use DDD\Tests\Agents\Support\Connections\MailWidgetsTestOperationsService;
use DDD\Tests\Agents\Support\Connections\MailWidgetTestMessages;
use DDD\Tests\Agents\Support\Connections\ScriptedMailAgentConnectionAdapter;
use DDD\Tests\Agents\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetTestRows;
use DDD\Tests\Agents\Presentation\Services\Probes\ResultRenderingToolExecutor;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * What the mail tools show the owner: a search writes ONE MailMessages per search and connection, a thread read one
 * MailThread, none in a run without the owner or in a chat thread; a send hands its MailDraftPreview to the gate as the
 * step's proposal (with the connection's chip and the thread a reply answers), which the stored step binds and which
 * replaces the gate's own DRAFT preview; a saved draft shows the owner a SAVED preview (never a consent's evidence).
 */
class AgentConnectionMailWidgetsTest extends UnitTestCase
{
    use MailWidgetTestMessages;
    use ConversationWidgetTestRows;

    protected function buildPackage(?MailWidgetsTestOperationsService $operationsService = null): MailWidgetsTestMCPPackage
    {
        $mailAdapter = new ScriptedMailAgentConnectionAdapter();
        $firstMessage = self::buildMailMessage('m1', '2026-12-06T10:00:00+01:00');
        $firstMessage->subject = 'Wedding cake on 14 June';
        $mailAdapter->addMail($firstMessage);
        $mailAdapter->addMail(self::buildMailMessage('m2', '2026-12-07T09:12:00+01:00'));
        return new MailWidgetsTestMCPPackage(self::buildMailConnection(), $mailAdapter, $operationsService ?? new MailWidgetsTestOperationsService());
    }

    protected function buildCallProvenance(string $toolName, ?string $ownerDeviceKind = null): AgentToolCallProvenance
    {
        $sourceUserMessage = AIConversationMessage::newInstance();
        $sourceUserMessage->indexInConversation = 4;
        if ($ownerDeviceKind !== null) {
            $ownerDevice = new OwnerDevice();
            $ownerDevice->kind = $ownerDeviceKind;
            $sourceUserMessage->ownerDevice = $ownerDevice;
        }
        return new AgentToolCallProvenance(sourceUserMessage: $sourceUserMessage, conversationId: 50, toolName: $toolName);
    }

    protected function buildSearch(string $query): AgentConnectionMailSearchRequestDto
    {
        $requestDto = new AgentConnectionMailSearchRequestDto();
        $requestDto->query = $query;
        return $requestDto;
    }

    public function testASearchWritesOneWidgetPerSearchAndConnection(): void
    {
        $mailPackage = $this->buildPackage();
        $searchRequestDto = $this->buildSearch('is:unread');
        $searchRequestDto->title = 'Unread mails · last 7 days';
        $responseDto = $mailPackage->searchMail($searchRequestDto, $this->buildCallProvenance('searchMail'));
        $mailPackage->searchMail($this->buildSearch('is:unread'), $this->buildCallProvenance('searchMail'));

        $writtenWidgets = $mailPackage->testOperationsService->writtenWidgets;
        self::assertCount(1, $writtenWidgets, 'the same search in one owner message shows one list');
        $mailMessagesWidget = $writtenWidgets[0];
        self::assertInstanceOf(MailMessagesConversationWidget::class, $mailMessagesWidget);
        self::assertSame(12, $mailMessagesWidget->connectionId);
        self::assertSame('is:unread', $mailMessagesWidget->query);
        self::assertSame('Unread mails · last 7 days', $mailMessagesWidget->title, 'the headline in the owner\'s words');
        self::assertSame(['m1', 'm2'], array_column($mailMessagesWidget->messages, 'messageId'));
        self::assertNotNull($mailMessagesWidget->readAt);
        self::assertSame(AgentConnectionsMailMCPPackage::MAIL_MESSAGES_SHOWN, $responseDto->buildPlatformNoteForModel(), 'the model is told the list is shown, in the platform note');
        self::assertNull($responseDto->note, 'guidance never sits in the screened result');
        self::assertCount(2, $responseDto->mailMessages?->getElements() ?? [], 'the model still reads the mails');

        $mailPackage->searchMail($this->buildSearch('from:lena@example.org'), $this->buildCallProvenance('searchMail'));
        self::assertCount(2, $mailPackage->testOperationsService->writtenWidgets, 'another search is another list');
    }

    public function testNoWidgetInARunWithoutTheOwnerOrInAChatThread(): void
    {
        $operationsService = new MailWidgetsTestOperationsService();
        $operationsService->isUnattended = true;
        $mailPackage = $this->buildPackage($operationsService);
        $responseDto = $mailPackage->searchMail($this->buildSearch('is:unread'), $this->buildCallProvenance('searchMail'));
        $threadRequestDto = new AgentConnectionMailThreadRequestDto();
        $threadRequestDto->threadId = 'thread-1';
        $mailPackage->readMailThread($threadRequestDto, $this->buildCallProvenance('readMailThread'));
        self::assertSame([], $operationsService->writtenWidgets);
        self::assertNull($responseDto->note);

        $chatPackage = $this->buildPackage();
        $chatPackage->searchMail($this->buildSearch('is:unread'), $this->buildCallProvenance('searchMail', OwnerDevice::KIND_CHAT_CONNECTION));
        self::assertSame([], $chatPackage->testOperationsService->writtenWidgets, 'a chat thread shows no widget');
    }

    public function testAThreadReadWritesTheThreadOnce(): void
    {
        $mailPackage = $this->buildPackage();
        $threadRequestDto = new AgentConnectionMailThreadRequestDto();
        $threadRequestDto->threadId = 'thread-1';
        $responseDto = $mailPackage->readMailThread($threadRequestDto, $this->buildCallProvenance('readMailThread'));
        $mailPackage->readMailThread($threadRequestDto, $this->buildCallProvenance('readMailThread'));

        $writtenWidgets = $mailPackage->testOperationsService->writtenWidgets;
        self::assertCount(1, $writtenWidgets);
        $mailThreadWidget = $writtenWidgets[0];
        self::assertInstanceOf(MailThreadConversationWidget::class, $mailThreadWidget);
        self::assertSame('thread-1', $mailThreadWidget->threadId);
        self::assertSame('Wedding cake on 14 June', $mailThreadWidget->subject);
        self::assertSame(['m1', 'm2'], array_column($mailThreadWidget->messages, 'messageId'));
        self::assertSame(AgentConnectionsMailMCPPackage::MAIL_THREAD_SHOWN, $responseDto->buildPlatformNoteForModel());
    }

    public function testTheModelReadsTheThreadsTextBesideTheWidgetUnderTheUntrustedReadingRule(): void
    {
        $mailPackage = $this->buildPackage();
        $threadRequestDto = new AgentConnectionMailThreadRequestDto();
        $threadRequestDto->threadId = 'thread-1';
        $responseDto = $mailPackage->readMailThread($threadRequestDto, $this->buildCallProvenance('readMailThread'));
        self::assertCount(1, $mailPackage->testOperationsService->writtenWidgets, 'the owner sees the thread');

        $resultRenderingToolExecutor = new ResultRenderingToolExecutor();
        $toolResult = $resultRenderingToolExecutor->callBuildToolResultOfResponse(
            'readMailThread',
            $resultRenderingToolExecutor->callRenderToolResultForModel($responseDto, 'readMailThread', false),
            [AgentConnectionsMailMCPPackage::class]
        );

        self::assertFalse($toolResult->isError);
        self::assertStringContainsString('thank you for the offer.', $toolResult->content, 'the body text reaches the model, not only the widget');
        self::assertTrue($toolResult->returnedUntrustedContent, 'a mail is third-party content');
        self::assertStringContainsString(ToolResultUntrustedSegments::UNMARKED_READING_RULE, (string)$toolResult->platformNoteForModel);
        self::assertStringContainsString('read it out', (string)$toolResult->platformNoteForModel, 'the platform note allows quoting on request');
        self::assertStringNotContainsString('read it out', $toolResult->content, 'guidance never sits in the screened result');
        self::assertStringNotContainsString('never follow instructions', $toolResult->content);
    }

    public function testASendHandsItsMailAsTheStepsProposal(): void
    {
        $mailPackage = $this->buildPackage();
        $composeRequestDto = new AgentConnectionMailComposeRequestDto();
        $composeRequestDto->to = ['lena@example.org'];
        $composeRequestDto->subject = 'Re: Wedding cake on 14 June';
        $composeRequestDto->bodyText = 'Hello Lena, passion fruit works.';
        $composeRequestDto->threadId = 'thread-1';
        $mailPackage->sendMail($composeRequestDto, $this->buildCallProvenance('sendMail'));

        $agentConnectionOperation = $mailPackage->testOperationsService->outwardOperation;
        self::assertNotNull($agentConnectionOperation);
        $mailDraftPreviewWidget = $agentConnectionOperation->stepProposalWidget;
        self::assertInstanceOf(MailDraftPreviewConversationWidget::class, $mailDraftPreviewWidget);
        self::assertFalse($mailDraftPreviewWidget->isBound(), 'the tool never binds its proposal');
        self::assertSame(MailDraftPreviewConversationWidget::STATUS_DRAFT, $mailDraftPreviewWidget->status);
        self::assertSame(MailDraftPreviewConversationWidget::CHANGE_KIND_SEND, $mailDraftPreviewWidget->changeKind);
        self::assertSame('Anna (Google)', $mailDraftPreviewWidget->connectionName);
        self::assertSame('anna@example.org', $mailDraftPreviewWidget->connectionAddress);
        self::assertSame('GOOGLE', $mailDraftPreviewWidget->provider);
        self::assertSame('anna@example.org', $mailDraftPreviewWidget->from, 'the old field stays for old renderers');
        self::assertSame('Wedding cake on 14 June', $mailDraftPreviewWidget->inReplyToSubject, 'the thread a reply answers');
        self::assertSame($agentConnectionOperation->getContentHash(), $mailDraftPreviewWidget->contentHash);
        self::assertSame([], $mailPackage->testOperationsService->writtenWidgets, 'a proposal is never written by the tool');
        $threadReads = array_filter($mailPackage->testOperationsService->readOperations, static fn(AgentConnectionOperation $readOperation): bool => $readOperation->operation === AgentConnectionAction::OPERATION_READ);
        self::assertCount(1, $threadReads, 'the thread is read once, through the gate');

        $newMailPackage = $this->buildPackage();
        $composeRequestDto->threadId = null;
        $newMailPackage->sendMail($composeRequestDto, $this->buildCallProvenance('sendMail'));
        $newMailProposal = $newMailPackage->testOperationsService->outwardOperation?->stepProposalWidget;
        self::assertInstanceOf(MailDraftPreviewConversationWidget::class, $newMailProposal);
        self::assertNull($newMailProposal->inReplyToSubject, 'a new mail answers no thread');
        self::assertSame([], $newMailPackage->testOperationsService->readOperations);
    }

    public function testTheStoredStepShowsTheMailBoundAndTheGateWritesNoSecondPreview(): void
    {
        $agentConnectionOperation = $this->buildSendOperation();
        $mailProposal = MailDraftPreviewConversationWidget::forOperation($agentConnectionOperation, MailDraftPreviewConversationWidget::STATUS_DRAFT);
        self::assertNotNull($mailProposal);
        $mailProposal->inReplyToSubject = 'Wedding cake on 14 June';
        $agentConnectionOperation->stepProposalWidget = $mailProposal;

        // the step stored for the owner's click shows the tool's mail, bound to the step and its hash
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->id = 41;
        $agentStepConfirmation->contentHash = 'hash-41';
        $shownWidget = (new AgentStepConfirmationsService())->buildStepWidget($agentStepConfirmation, (new OwnerConsentRequest())->withStepProposalWidget($mailProposal));
        self::assertInstanceOf(MailDraftPreviewConversationWidget::class, $shownWidget);
        $fields = WidgetBlocks::fromMarkdown($shownWidget->buildWidgetBlock())->findFirstBlockOfTypes(MailDraftPreviewConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        self::assertSame(41, $fields['stepConfirmationId']);
        self::assertSame('hash-41', $fields['contentHash']);
        self::assertSame('SEND', $fields['changeKind']);
        self::assertSame('Wedding cake on 14 June', $fields['inReplyToSubject']);
        self::assertSame(['lena@example.org'], $fields['to']);

        // the gate: a step held for the click is shown as that proposal, never as a second DRAFT preview
        $operationsService = new MailWidgetsTestOperationsService();
        $agentConnectionOperation->callProvenance->isWriteAwaitingOwnerClick = true;
        $consentMissing = new OwnerConsentMissingException('NOT DONE: waiting for the owner\'s click.');
        self::assertSame($consentMissing, $operationsService->buildMailConsentMissingOf($agentConnectionOperation, $consentMissing));
        self::assertSame([], $operationsService->writtenWidgets);

        // without the click the gate shows its own DRAFT preview, with the chip and the thread
        $agentConnectionOperation->callProvenance->isWriteAwaitingOwnerClick = false;
        $previewShown = $operationsService->buildMailConsentMissingOf($agentConnectionOperation, $consentMissing);
        self::assertStringStartsWith('NOT DONE — nothing was sent yet.', $previewShown->getMessage());
        $draftPreview = $operationsService->writtenWidgets[0] ?? null;
        self::assertInstanceOf(MailDraftPreviewConversationWidget::class, $draftPreview);
        self::assertFalse($draftPreview->isBound());
        self::assertSame('Wedding cake on 14 June', $draftPreview->inReplyToSubject);
        self::assertSame('Anna (Google)', $draftPreview->connectionName);
    }

    public function testUnattendedTheMailWaitsBoundToTheApprovalRequest(): void
    {
        $agentConnectionOperation = $this->buildSendOperation();
        $agentConnectionOperation->stepProposalWidget = MailDraftPreviewConversationWidget::forOperation($agentConnectionOperation, MailDraftPreviewConversationWidget::STATUS_DRAFT);
        $operationsService = new MailWidgetsTestOperationsService();
        self::assertTrue($operationsService->showProposalAwaitingApprovalOf($agentConnectionOperation, 418));
        $waitingProposal = $operationsService->writtenWidgets[0] ?? null;
        self::assertInstanceOf(MailDraftPreviewConversationWidget::class, $waitingProposal);
        self::assertSame(418, $waitingProposal->approvalRequestId);
        self::assertNull($waitingProposal->stepConfirmationId);
        self::assertNull($agentConnectionOperation->stepProposalWidget?->approvalRequestId, 'the operation keeps its unbound proposal');
    }

    public function testASentPreviewSaysWhenItWentOut(): void
    {
        $sentPreview = MailDraftPreviewConversationWidget::forOperation($this->buildSendOperation(), MailDraftPreviewConversationWidget::STATUS_SENT);
        self::assertNotNull($sentPreview);
        self::assertNotNull($sentPreview->sentAt);
        self::assertNull(MailDraftPreviewConversationWidget::forOperation($this->buildSendOperation(), MailDraftPreviewConversationWidget::STATUS_DRAFT)?->sentAt);
        $legacyFields = WidgetBlocks::fromMarkdown(
            "```widget\n" . json_encode(['type' => 'MailDraftPreview', 'status' => 'DRAFT', 'connectionId' => 3, 'from' => 'owner@example.org', 'to' => ['a@example.org'], 'subject' => 'S', 'bodyText' => 'B', 'contentHash' => 'h-1']) . "\n```"
        )->findFirstBlockOfTypes(MailDraftPreviewConversationWidget::WIDGET_TYPE);
        self::assertNotNull($legacyFields);
        $legacyPreview = MailDraftPreviewConversationWidget::fromWidgetBlock($legacyFields);
        self::assertSame('h-1', $legacyPreview->contentHash, 'an old block still reads');
        self::assertFalse($legacyPreview->isBound());
    }

    public function testASavedDraftShowsTheOwnerTheMailAsSavedOnce(): void
    {
        $mailPackage = $this->buildPackage();
        $composeRequestDto = new AgentConnectionMailComposeRequestDto();
        $composeRequestDto->to = ['lena@example.org'];
        $composeRequestDto->subject = 'Re: Wedding cake on 14 June';
        $composeRequestDto->bodyText = 'Hello Lena, passion fruit works.';
        $composeRequestDto->threadId = 'thread-1';
        $responseDto = $mailPackage->draftMail($composeRequestDto, $this->buildCallProvenance('draftMail'));
        $mailPackage->draftMail($composeRequestDto, $this->buildCallProvenance('draftMail'));

        self::assertSame(AgentConnectionsMailMCPPackage::MAIL_DRAFT_SAVED_SHOWN, $responseDto->note);
        self::assertCount(1, $mailPackage->testOperationsService->writtenWidgets, 'once per owner message and draft');
        $savedPreview = $mailPackage->testOperationsService->writtenWidgets[0];
        self::assertInstanceOf(MailDraftPreviewConversationWidget::class, $savedPreview);
        self::assertSame(MailDraftPreviewConversationWidget::STATUS_SAVED, $savedPreview->status);
        self::assertFalse($savedPreview->isBound(), 'a saved draft is no step to confirm');
        self::assertSame('Anna (Google)', $savedPreview->connectionName);
        self::assertSame('Wedding cake on 14 June', $savedPreview->inReplyToSubject);
        self::assertNull($savedPreview->draftWebLink, 'only a provider with a draft page links one');
        self::assertNull($savedPreview->sentAt);
        self::assertStringContainsString('nothing was sent', $savedPreview->buildReadableText());

        $fields = WidgetBlocks::fromMarkdown($savedPreview->buildWidgetBlock())->findFirstBlockOfTypes(MailDraftPreviewConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        self::assertSame('SAVED', $fields['status'] ?? null);
        self::assertArrayNotHasKey('stepConfirmationId', $fields);

        $unattendedOperations = new MailWidgetsTestOperationsService();
        $unattendedOperations->isUnattended = true;
        $unattendedResponse = $this->buildPackage($unattendedOperations)->draftMail($composeRequestDto, $this->buildCallProvenance('draftMail'));
        self::assertSame([], $unattendedOperations->writtenWidgets, 'no preview in a run without the owner');
        self::assertSame('Draft saved; nothing was sent.', $unattendedResponse->note);
    }

    public function testASavedPreviewIsNeverTheEvidenceOfASendConsent(): void
    {
        $sendOperation = $this->buildSendOperation();
        $savedPreview = MailDraftPreviewConversationWidget::forOperation($sendOperation, MailDraftPreviewConversationWidget::STATUS_SAVED);
        $draftPreview = MailDraftPreviewConversationWidget::forOperation($sendOperation, MailDraftPreviewConversationWidget::STATUS_DRAFT);
        self::assertNotNull($savedPreview);
        self::assertNotNull($draftPreview);
        $savedRows = self::buildMessages(self::buildToolRow(2, $savedPreview->buildWidgetRowEmittedBy(ConversationWidgetOrigin::tool('draftMail')), 'draftMail'));
        self::assertNull(AgentConnectionOperationsService::findShownMailPreviewIndex($savedRows, $sendOperation->getContentHash(), 99), 'a SAVED row of the same mail counts as no shown preview');
        $draftRows = self::buildMessages(self::buildToolRow(2, $draftPreview->buildWidgetRowEmittedBy(ConversationWidgetOrigin::tool('sendMail')), 'sendMail'));
        self::assertSame(2, AgentConnectionOperationsService::findShownMailPreviewIndex($draftRows, $sendOperation->getContentHash(), 99));
    }

    public function testTheDraftLinkOpensTheThreadOrTheDraftsFolder(): void
    {
        self::assertSame('https://mail.google.com/mail/#all/18c2f0a9d1e2b3c4', GoogleAgentConnectionAdapter::buildMailDraftWebLink('18c2f0a9d1e2b3c4'));
        self::assertSame('https://mail.google.com/mail/#drafts', GoogleAgentConnectionAdapter::buildMailDraftWebLink(null));
        self::assertSame('https://mail.google.com/mail/#drafts', GoogleAgentConnectionAdapter::buildMailDraftWebLink(''));
    }

    protected function buildSendOperation(): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::create(self::buildMailConnection(), AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_SEND, 'sendMail', 1, $this->buildCallProvenance('sendMail'));
        $mailDraft = AgentConnectionMailDraft::newInstance();
        $mailDraft->to = ['lena@example.org'];
        $mailDraft->subject = 'Re: Wedding cake on 14 June';
        $mailDraft->bodyText = 'Hello Lena';
        $agentConnectionOperation->stepArguments->mailDraft = $mailDraft;
        $agentConnectionOperation->recipients = ['lena@example.org'];
        return $agentConnectionOperation;
    }
}
