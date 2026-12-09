<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailAttachment;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraftAttachment;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailMessages;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailUpload;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailUploads;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignature;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureChange;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureDesign;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureDesigns;
use DDD\Domain\AI\Entities\Conversations\Widgets\MailSignatureChangeConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\MailSignatureDesignConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\MailSignatureProposalConversationWidget;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMailSignatureVersion;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Imap\MimeTextExtractor;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMimeMessageBuilder;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailFilesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionMailSignatureService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Tests\Agents\Support\Connections\InMemoryMailSignatureService;
use DDD\Tests\Agents\Support\Connections\MailSignatureServiceWithoutTables;
use DDD\Tests\Agents\Support\Connections\MailWidgetTestMessages;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Since 0.43.0: files on outgoing mails (MIME nesting, names, inline pictures, refused without bytes), the parts of
 * read mails (inline pictures, a mail in the mail), and signatures (closing block of a sent mail, variants, layouts and
 * contrast, appended once, never twice).
 */
class AgentConnectionMailAttachmentsAndSignaturesTest extends UnitTestCase
{
    use MailWidgetTestMessages;

    protected function buildDraft(): AgentConnectionMailDraft
    {
        $mailDraft = AgentConnectionMailDraft::newInstance();
        $mailDraft->to = ['anna@example.org'];
        $mailDraft->subject = 'Angebot';
        $mailDraft->bodyText = "Hallo Anna,\n\nanbei das Angebot.";
        return $mailDraft;
    }

    public function testAMailWithFilesAndALogoIsMixedAroundRelatedAroundAlternative(): void
    {
        $mailDraft = $this->buildDraft();
        $mailDraft->signatureText = "Anna Beispiel\nExample";
        $mailDraft->signatureHtml = '<p>Anna Beispiel<br>Example</p><img src="cid:signature-logo">';
        $mailUploads = new AgentConnectionMailUploads();
        $offerUpload = AgentConnectionMailUpload::fromNameContentAndType('Angebot März.pdf', '%PDF-1.4 offer', 'application/pdf');
        $logoUpload = AgentConnectionMailUpload::fromNameContentAndType('logo.png', "\x89PNG logo", 'image/png', 'signature-logo');
        // ObjectSet::add() takes its elements by reference: variables, never a call's result
        $mailUploads->add($offerUpload, $logoUpload);
        $mailDraft->setUploads($mailUploads);

        $rawMessage = AgentConnectionMimeMessageBuilder::build($mailDraft, 'anna@example.org');

        self::assertStringContainsString('Content-Type: multipart/mixed;', $rawMessage);
        self::assertStringContainsString('Content-Type: multipart/related; type="multipart/alternative";', $rawMessage);
        self::assertStringContainsString('Content-Type: multipart/alternative;', $rawMessage);
        self::assertLessThan(strpos($rawMessage, 'multipart/related'), strpos($rawMessage, 'multipart/mixed'), 'mixed is the outer level');
        self::assertStringContainsString('Content-ID: <signature-logo>', $rawMessage);
        self::assertStringContainsString('Content-Disposition: inline; filename="logo.png"', $rawMessage);
        self::assertStringContainsString('filename="Angebot M_rz.pdf"; filename*=UTF-8\'\'Angebot%20M%C3%A4rz.pdf', $rawMessage, 'ASCII fallback and RFC 2231 name');
        self::assertStringContainsString(AgentConnectionMimeMessageBuilder::COMPOSED_BY_AGENT_HEADER . ': yes', $rawMessage);
        self::assertSame('%PDF-1.4 offer', MimeTextExtractor::findDecodedPart($rawMessage, '2'), 'the attachment is the second part of the outer level');
        $plainText = MimeTextExtractor::extractPlainText($rawMessage);
        self::assertSame(1, substr_count($plainText, 'Anna Beispiel'), 'the signature once in the text part');
        self::assertStringContainsString("\n-- \n", $plainText);
    }

    public function testAMailWithoutFilesStaysAlternative(): void
    {
        $rawMessage = AgentConnectionMimeMessageBuilder::build($this->buildDraft(), 'anna@example.org');

        self::assertStringNotContainsString('multipart/mixed', $rawMessage);
        self::assertStringNotContainsString('multipart/related', $rawMessage);
        self::assertStringContainsString('Content-Type: multipart/alternative;', $rawMessage);
    }

    public function testAMailThatNamesFilesWhoseBytesWereNotReadIsRefused(): void
    {
        $mailDraft = $this->buildDraft();
        $mailDraft->attachments = new \DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraftAttachments();
        $draftAttachment = new \DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraftAttachment();
        $draftAttachment->fileReference = 'drive/7';
        $draftAttachment->fileName = 'Angebot.pdf';
        $mailDraft->attachments->add($draftAttachment);

        $this->expectException(AgentConnectionRefusedException::class);
        AgentConnectionMimeMessageBuilder::build($mailDraft, 'anna@example.org');
    }

    public function testTheSendAsAddressOfTheDraftIsTheSender(): void
    {
        $mailDraft = $this->buildDraft();
        $mailDraft->fromAddress = 'team@example.org';

        self::assertStringContainsString("From: team@example.org\r\n", AgentConnectionMimeMessageBuilder::build($mailDraft, 'anna@example.org'));
    }

    public function testInlinePartsAndMailsInTheMailAreTold(): void
    {
        self::assertTrue(AgentConnectionMailAttachment::isInlinePart('inline', 'image/png', 'logo@x'));
        self::assertTrue(AgentConnectionMailAttachment::isInlinePart(null, 'image/png', 'logo@x'), 'a picture with a Content-ID and no disposition');
        self::assertFalse(AgentConnectionMailAttachment::isInlinePart('attachment', 'image/png', 'logo@x'));
        self::assertFalse(AgentConnectionMailAttachment::isInlinePart('inline', 'application/pdf', null), 'only pictures are pictures in the text');
        self::assertSame('image-1.2.png', AgentConnectionMailAttachment::buildGeneratedFileName('1.2', 'image/png', null));
        self::assertSame('Rechnung Dezember.eml', AgentConnectionMailAttachment::buildGeneratedFileName('2', 'message/rfc822', 'Rechnung Dezember'));
    }

    public function testAMailInTheMailIsDescribedAndItsPartsFound(): void
    {
        $innerMail = "From: shop@example.org\r\nSubject: Rechnung\r\nContent-Type: multipart/mixed; boundary=\"in\"\r\n\r\n--in\r\nContent-Type: text/plain\r\n\r\nIhre Rechnung.\r\n--in\r\nContent-Type: application/pdf; name=\"rechnung.pdf\"\r\nContent-Disposition: attachment; filename=\"rechnung.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode('%PDF') . "\r\n--in--\r\n";

        $description = MimeTextExtractor::describeMessage($innerMail);

        self::assertStringContainsString('shop@example.org', $description);
        self::assertStringContainsString('Rechnung', $description);
        self::assertStringContainsString('Ihre Rechnung.', $description);
        self::assertStringContainsString('rechnung.pdf', $description, 'its own files are named');
        self::assertSame(['rechnung.pdf'], MimeTextExtractor::findAttachmentNames($innerMail));
    }

    public function testTheClosingBlockFollowsTheSignatureDelimiterOrTheClosingLine(): void
    {
        self::assertSame(['Anna Beispiel', 'Example GmbH', '+49 89 123'], AgentConnectionMailSignatureService::extractClosingBlock("Hallo,\n\nok.\n\n-- \nAnna Beispiel\nExample GmbH\n+49 89 123\n"));
        self::assertSame(['Anna', '', 'Example GmbH'], AgentConnectionMailSignatureService::extractClosingBlock("Hallo,\n\npasst.\n\nViele Grüße\nAnna\n\n\nExample GmbH\n\nAm 3. Dez. 2026 schrieb Ben <ben@example.org>:\n> Frage\n-- \nBens Signatur"), 'the quoted part is cut first');
        self::assertNull(AgentConnectionMailSignatureService::extractClosingBlock("Hallo,\n\nkurz: ja."), 'no closing line, no block');
    }

    public function testTheVariantsOfTheSentMailsProposeTheNewestOneCarriedTwice(): void
    {
        $sentMails = new AgentConnectionMailMessages();
        $newest = self::buildMailMessage('s1', '2026-12-08T10:00:00+01:00');
        $newest->bodyText = "ok\n\nBeste Grüße\nAnna\nExample GmbH";
        $sentMails->add($newest);
        foreach (['s2' => '2026-12-05T10:00:00+01:00', 's3' => '2026-12-04T10:00:00+01:00'] as $messageId => $sentAt) {
            $sentMail = self::buildMailMessage($messageId, $sentAt);
            $sentMail->bodyText = "ok\n\nViele Grüße\nAnna Beispiel\nExample GmbH\n+49 89 123";
            $sentMails->add($sentMail);
        }
        $composedByAgent = self::buildMailMessage('s4', '2026-12-09T10:00:00+01:00');
        $composedByAgent->bodyText = "ok\n\n-- \nAgent";
        $composedByAgent->isComposedByAgent = true;
        $sentMails->add($composedByAgent);

        $variants = AgentConnectionMailSignatureService::deriveVariants($sentMails);

        self::assertSame(2, $variants->count(), 'the agent\'s own mail is left out');
        $proposedVariants = [];
        foreach ($variants->getElements() as $variant) {
            if ($variant->isProposed) {
                $proposedVariants[] = $variant;
            }
        }
        self::assertCount(1, $proposedVariants);
        self::assertSame(['Anna Beispiel', 'Example GmbH', '+49 89 123'], $variants->findProposed()?->lines, 'carried by two mails');
    }

    public function testALayoutKeepsItsAccentReadableAndEscapesTheLines(): void
    {
        $design = AgentConnectionMailSignatureService::buildDesign(AgentConnectionMailSignatureDesign::LAYOUT_COLOR_BAR, ['Anna <Beispiel>', 'Example GmbH'], '#ffffff');

        self::assertStringContainsString('Anna &lt;Beispiel&gt;', $design->html);
        self::assertStringNotContainsString('color:#ffffff', $design->html, 'white never colours the name: it reads on no light background');
        self::assertStringContainsString('border-left:3px solid #ffffff', $design->html, 'the bar keeps it');
        self::assertCount(1, $design->notes, 'and the design says so');
        self::assertSame("Anna <Beispiel>\nExample GmbH", $design->text);
        self::assertGreaterThan(20.0, AgentConnectionMailSignatureService::computeContrastRatio('#000000', '#ffffff'));
    }

    public function testForeignHtmlLosesScriptsAndHandlers(): void
    {
        $html = AgentConnectionMailSignatureService::sanitizeForeignHtml('<p onclick="x()">Anna</p><script>alert(1)</script><a href="javascript:alert(1)">x</a>');

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringContainsString('Anna', $html);
    }

    public function testForeignSignatureHtmlLosesTrackingPixelsAndKeepsItsLogo(): void
    {
        $html = AgentConnectionMailSignatureService::sanitizeForeignHtml(
            '<p>Anna</p><img src="https://example.org/logo.png" width="64" alt="Logo">'
            . '<img src="https://tracker.example/open.gif" width="1" height="1">'
            . '<img src="https://tracker.example/hidden.gif" style="display:none">'
            . '<img src="https://tracker.example/styled.gif" style="width: 0px">'
        );

        self::assertStringContainsString('https://example.org/logo.png', $html);
        self::assertStringNotContainsString('tracker.example', $html);
        self::assertStringContainsString('Anna', $html);
        self::assertSame('<p>Anna</p>', AgentConnectionMailSignatureService::sanitizeForeignHtml('<p>Anna</p>'), 'HTML without a picture comes back as the sanitiser gives it');
    }

    public function testForeignSignatureHtmlOverTheCapIsRefused(): void
    {
        $this->expectException(AgentConnectionRefusedException::class);
        AgentConnectionMailSignatureService::sanitizeForeignHtml(str_repeat('a', AgentConnectionMailSignatureService::MAXIMUM_SIGNATURE_HTML_BYTES + 1));
    }

    public function testBeforeTheTablesExistNoSignatureIsReadAndEveryWriteIsRefused(): void
    {
        $agentConnection = self::buildMailConnection();
        $signatureService = new MailSignatureServiceWithoutTables();

        self::assertFalse($signatureService->hasSignatureTables());
        self::assertNull($signatureService->applyToDraft($agentConnection, $this->buildDraft()), 'a mail goes out without a signature');
        self::assertSame(0, $signatureService->findSignaturesOfConnection($agentConnection)->count());
        self::assertNull($signatureService->findVersion(1));
        self::assertNull($signatureService->syncFromProvider($agentConnection, 'anna@example.org'), 'nothing kept of the provider\'s signature');
        try {
            $signatureService->setAutoAppend($agentConnection, 'anna@example.org', false);
            self::fail('a write before the tables exist is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('AgentConnectionMailSignatures is missing', $refused->getMessage());
        }
    }

    public function testTheSendReadsTheContentTheOwnerSaidYesTo(): void
    {
        $draftAttachment = new AgentConnectionMailDraftAttachment();
        $draftAttachment->fileName = 'offer.pdf';
        $draftAttachment->sizeBytes = 3;
        $draftAttachment->contentHash = hash('sha256', 'abc');

        self::assertTrue(AgentConnectionMailFilesService::isContentAsDrafted($draftAttachment, hash('sha256', 'abc'), 3));
        self::assertFalse(AgentConnectionMailFilesService::isContentAsDrafted($draftAttachment, hash('sha256', 'abd'), 3), 'other bytes');
        self::assertFalse(AgentConnectionMailFilesService::isContentAsDrafted($draftAttachment, null, 3), 'a hash the draft knew must be read again');

        $draftAttachment->contentHash = null;
        self::assertTrue(AgentConnectionMailFilesService::isContentAsDrafted($draftAttachment, hash('sha256', 'abc'), 3), 'no hash at the draft: the size');
        self::assertFalse(AgentConnectionMailFilesService::isContentAsDrafted($draftAttachment, hash('sha256', 'abcd'), 4));
    }

    public function testTheNameOfAMailInTheMailCarriesNoPathAndNoTextDirectionCharacter(): void
    {
        self::assertSame('Re Invoice 2 3 fdp.exe.eml', AgentConnectionMailAttachment::buildGeneratedFileName('2', 'message/rfc822', "Re: Invoice 2/3 \u{202E}fdp.exe"));
        self::assertSame('message-2.eml', AgentConnectionMailAttachment::buildGeneratedFileName('2', 'message/rfc822', "\u{202E}"));
    }

    public function testAFileNameOfAPartIsOneHeaderLineInBothForms(): void
    {
        self::assertSame('Angebot _Mai_ _.pdf', AgentConnectionMimeMessageBuilder::buildAsciiFileName("Angebot \"Mai\" \u{00FC}.pdf"));
        self::assertStringNotContainsString("\n", AgentConnectionMimeMessageBuilder::buildAsciiFileName("a\r\nBcc: x@example.org.pdf"));
        self::assertSame("UTF-8''a%20b%C3%BC.pdf", AgentConnectionMimeMessageBuilder::buildRfc2231FileName("a b\u{00FC}.pdf"));
        self::assertSame('attachment', AgentConnectionMimeMessageBuilder::buildAsciiFileName("\r\n"));
    }

    public function testALongFileNameIsFoldedIntoRfc2231SectionsNeverCutInsideAnEscape(): void
    {
        $longName = str_repeat("\u{6587}\u{4EF6}", 120) . '.pdf';
        $mailDraft = $this->buildDraft();
        $mailUploads = new AgentConnectionMailUploads();
        $longNameUpload = AgentConnectionMailUpload::fromNameContentAndType($longName, '%PDF-1.4', 'application/pdf');
        $mailUploads->add($longNameUpload);
        $mailDraft->setUploads($mailUploads);

        $rawMessage = AgentConnectionMimeMessageBuilder::build($mailDraft, 'anna@example.org');

        foreach (explode("\r\n", $rawMessage) as $line) {
            self::assertLessThanOrEqual(998, strlen($line), 'no line above the RFC 5322 limit');
        }
        $sections = AgentConnectionMimeMessageBuilder::buildRfc2231FileNameSections($longName);
        self::assertGreaterThan(1, count($sections));
        self::assertStringStartsWith("filename*0*=UTF-8''", $sections[0]);
        $joinedName = '';
        foreach ($sections as $sectionIndex => $section) {
            $encodedPart = (string)preg_replace('/^filename\*' . $sectionIndex . '\*=(UTF-8\'\')?/', '', $section);
            self::assertSame(0, preg_match('/%[0-9A-F]?$/', $encodedPart), 'no section ends inside a %XX');
            $joinedName .= $encodedPart;
        }
        self::assertSame($longName, rawurldecode($joinedName));
        self::assertStringContainsString("filename*1*=", $rawMessage);
    }

    public function testOnlyOneWellFormedAddressOfAnInternalDomainCountsAsInternal(): void
    {
        $internalDomains = ['team.example'];
        self::assertTrue(AgentConnectionOperationsService::isInternalRecipientAddress('Bob@Team.example', 'owner@team.example', $internalDomains));
        self::assertTrue(AgentConnectionOperationsService::isInternalRecipientAddress('owner@team.example', 'owner@team.example', []));
        self::assertFalse(AgentConnectionOperationsService::isInternalRecipientAddress('anna@outside.example, bob@team.example', 'owner@team.example', $internalDomains), 'a list in one value is outside');
        self::assertFalse(AgentConnectionOperationsService::isInternalRecipientAddress('Anna <anna@team.example>', 'owner@team.example', $internalDomains));
        self::assertFalse(AgentConnectionOperationsService::isInternalRecipientAddress('anna@outside.example', 'owner@team.example', $internalDomains));
        self::assertFalse(AgentConnectionOperationsService::isInternalRecipientAddress('', '', $internalDomains));
    }

    public function testTheSignatureIsAppendedOnceAndOnlyWhileOneIsSet(): void
    {
        $agentConnection = self::buildMailConnection();
        $signatureService = new InMemoryMailSignatureService();
        $mailDraft = $this->buildDraft();
        self::assertNull($signatureService->applyToDraft($agentConnection, $mailDraft), 'no signature set: nothing appended');

        $this->storeSignature($signatureService, (int)$agentConnection->id, (string)$agentConnection->externalAddress, "Anna Beispiel\nExample");
        self::assertNotNull($signatureService->applyToDraft($agentConnection, $mailDraft));
        self::assertSame("Anna Beispiel\nExample", $mailDraft->signatureText);
        self::assertSame(1, substr_count($mailDraft->buildTextBody(), 'Anna Beispiel'));

        $handSigned = $this->buildDraft();
        $handSigned->bodyText .= "\n\nAnna Beispiel\nExample";
        self::assertNull($signatureService->applyToDraft($agentConnection, $handSigned), 'a body that already ends with it gets it not twice');
        self::assertNull($signatureService->applyToDraft($agentConnection, $this->buildDraft(), true), 'withoutSignature');
    }

    public function testTheSignatureWidgetsCarryTheProposalTheVariantsAndTheStep(): void
    {
        $agentConnection = self::buildMailConnection();
        $sentMails = new AgentConnectionMailMessages();
        foreach (['s1' => '2026-12-05T10:00:00+01:00', 's2' => '2026-12-04T10:00:00+01:00'] as $messageId => $sentAt) {
            $sentMail = self::buildMailMessage($messageId, $sentAt);
            $sentMail->bodyText = "ok\n\nViele Grüße\nAnna Beispiel\nExample GmbH";
            $sentMails->add($sentMail);
        }
        $variants = AgentConnectionMailSignatureService::deriveVariants($sentMails);
        $proposalFields = self::readBlockFields(MailSignatureProposalConversationWidget::forDerivation($agentConnection, 'anna@example.org', $variants, ['phone'], null, null)->buildWidgetBlock());
        self::assertSame('MailSignatureProposal', $proposalFields['type']);
        self::assertSame(['Anna Beispiel', 'Example GmbH'], $proposalFields['variants'][0]['lines']);
        self::assertTrue($proposalFields['variants'][0]['isProposed']);
        self::assertSame(['phone'], $proposalFields['notFound']);
        self::assertArrayHasKey('readAt', $proposalFields);

        $design = AgentConnectionMailSignatureService::buildDesign(AgentConnectionMailSignatureDesign::LAYOUT_PLAIN, ['Anna <B>'], null);
        $designFields = self::readBlockFields(MailSignatureDesignConversationWidget::forDesigns($agentConnection, 'anna@example.org', self::buildDesigns($design))->buildWidgetBlock());
        self::assertSame('A', $designFields['designs'][0]['label']);
        self::assertStringContainsString('Anna &lt;B&gt;', $designFields['designs'][0]['html']);

        $signatureChange = new AgentConnectionMailSignatureChange();
        $signatureChange->address = 'anna@example.org';
        $signatureChange->text = "Anna Beispiel\nExample GmbH";
        $signatureChange->html = $design->html;
        $signatureChange->previousText = '  ';
        $changeWidget = MailSignatureChangeConversationWidget::forChange($agentConnection, $signatureChange)->bindToStep(77, 'hash-77');
        $changeFields = self::readBlockFields($changeWidget->buildWidgetBlock());
        self::assertSame('SET', $changeFields['changeKind']);
        self::assertSame(77, $changeFields['stepConfirmationId']);
        self::assertSame('MANAGED', $changeFields['source']);
        self::assertArrayNotHasKey('beforeText', $changeFields, 'a blank previous signature is none');
        self::assertTrue($changeWidget->hasKnownChangeKind());
        $signatureChange->revertToVersionId = 3;
        self::assertSame('REVERT', MailSignatureChangeConversationWidget::forChange($agentConnection, $signatureChange)->changeKind);
    }

    /** The JSON fields of a widget fence block. */
    protected static function buildDesigns(AgentConnectionMailSignatureDesign $design): AgentConnectionMailSignatureDesigns
    {
        $designs = new AgentConnectionMailSignatureDesigns();
        $designs->add($design);
        return $designs;
    }

    protected static function readBlockFields(string $widgetBlock): array
    {
        $json = trim(preg_replace('/^```widget\s*|```\s*$/', '', trim($widgetBlock)));
        return json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    }

    protected function storeSignature(InMemoryMailSignatureService $signatureService, int $agentConnectionId, string $address, string $text): void
    {
        $agentConnectionMailSignature = AgentConnectionMailSignature::newInstance();
        $agentConnectionMailSignature->id = 1;
        $agentConnectionMailSignature->agentConnectionId = $agentConnectionId;
        $agentConnectionMailSignature->address = mb_strtolower($address);
        $agentConnectionMailSignature->source = AgentConnectionMailSignature::SOURCE_MANAGED;
        $agentConnectionMailSignature->isAutoAppendEnabled = true;
        $agentConnectionMailSignature->currentVersionId = 2;
        $signatureService->signatures[1] = $agentConnectionMailSignature;
        $version = AgentConnectionMailSignatureVersion::newInstance();
        $version->id = 2;
        $version->agentConnectionMailSignatureId = 1;
        $version->versionNumber = 1;
        $version->text = $text;
        $version->html = nl2br($text);
        $signatureService->versions[2] = $version;
    }
}
