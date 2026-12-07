<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Imap\ImapFetchResponseParser;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMailAttachmentFileName;
use DDD\Domain\AI\Services\Connections\Adapters\Mime\AgentConnectionMimeHeaderParameters;
use DDD\Tests\Agents\Support\UnitTestCase;
use Google\Service\Gmail as GoogleGmail;
use ReflectionMethod;

/**
 * The name of a mail attachment: the declared name chosen per adapter (disposition `filename`, type `name`, the
 * provider's name; generic names count as missing; RFC 2231 and RFC 2047 decoded), the subject or the part as a
 * neutral name, the measured type's extension appended, and the name cleaned.
 */
class AgentConnectionMailAttachmentFileNameTest extends UnitTestCase
{
    public function testGenericNamesCountAsMissing(): void
    {
        foreach (['', 'attachment', 'ATTACHMENT', 'noname', 'Unknown.dat', 'untitled.bin', 'attachment.pdf', '  .attachment '] as $genericFileName) {
            self::assertTrue(AgentConnectionMailAttachmentFileName::isGenericFileName($genericFileName), $genericFileName);
        }
        foreach (['rechnung', 'attachments.pdf', 'Invoice-12.pdf', 'noname-scan.png'] as $usableFileName) {
            self::assertFalse(AgentConnectionMailAttachmentFileName::isGenericFileName($usableFileName), $usableFileName);
        }
    }

    public function testTheDeclaredNameIsChosenInOrderAndAGenericOneOnlyAsTheLastResort(): void
    {
        self::assertSame('Invoice.pdf', AgentConnectionMailAttachmentFileName::chooseDeclaredFileName('Invoice.pdf', 'other.pdf', 'attachment'));
        self::assertSame('other.pdf', AgentConnectionMailAttachmentFileName::chooseDeclaredFileName(null, 'other.pdf', 'attachment'), 'the type\'s name when the disposition names none');
        self::assertSame('other.pdf', AgentConnectionMailAttachmentFileName::chooseDeclaredFileName('noname', 'other.pdf', 'attachment'), 'a generic disposition name is missing');
        self::assertSame('attachment', AgentConnectionMailAttachmentFileName::chooseDeclaredFileName(null, '', 'attachment'), 'the listing keeps the generic name');
        self::assertSame('', AgentConnectionMailAttachmentFileName::chooseDeclaredFileName(null, null, ''));
    }

    public function testAGenericNameWithPdfBytesBecomesTheSubjectWithItsExtension(): void
    {
        self::assertSame('Your receipt from OpenAI #2051-3349.pdf', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('attachment', 'Your receipt from OpenAI #2051-3349', '2', 'application/pdf'));
        self::assertSame('Invoice 12-2026 ACME.pdf', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('', "Invoice 12/2026: \u{202E}ACME\r\n", '2', 'application/pdf'), 'separators as dashes, control and bidi characters gone');
        self::assertSame('attachment-1-2.pdf', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('noname', '  ', '1.2', 'application/pdf'), 'no subject: the part');
        self::assertSame(AgentConnectionMailAttachmentFileName::MAXIMUM_SUBJECT_CHARACTERS + 4, mb_strlen(AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('attachment', str_repeat('Long subject ', 20), '2', 'application/pdf')));
    }

    public function testTheMeasuredTypeDecidesTheExtension(): void
    {
        self::assertSame('rechnung.pdf', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('rechnung', 'Subject', '2', 'application/pdf'));
        self::assertSame('Rechnung.PDF', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('Rechnung.PDF', 'Subject', '2', 'application/pdf'), 'a fitting extension stays, any case');
        self::assertSame('photo.pdf.png', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('photo.pdf', 'Subject', '2', 'image/png'), 'a wrong extension stays visible, the true one is appended');
        self::assertSame('photo.jpeg', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('photo.jpeg', 'Subject', '2', 'image/jpeg'));
        self::assertSame('report.docx', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('report.docx', 'Subject', '2', 'application/zip'), 'an Office file a sniffer calls ZIP');
        self::assertSame('notes.md', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('notes.md', 'Subject', '2', 'text/plain; charset=utf-8'), 'plain text keeps any extension');
        self::assertSame('Invoice v1.2.pdf', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('Invoice v1.2', 'Subject', '2', 'application/pdf'));
    }

    public function testAnUnknownTypeLeavesTheNameAsItIs(): void
    {
        self::assertSame('rechnung', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('rechnung', 'Subject', '2', 'application/octet-stream'));
        self::assertSame('data.xyz', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('data.xyz', 'Subject', '2', 'unknown'));
        self::assertSame('clip.mov', AgentConnectionMailAttachmentFileName::buildFileNameForMeasuredContentType('clip.mov', 'Subject', '2', 'video/quicktime'), 'a type outside the map');
    }

    public function testPathAndControlCharactersAreStripped(): void
    {
        self::assertSame('Invoice 2026.pdf', AgentConnectionMailAttachmentFileName::cleanFileName('../../etc/Invoice 2026.pdf'));
        self::assertSame('evil.pdf', AgentConnectionMailAttachmentFileName::cleanFileName('C:\\Temp\\..\\evil.pdf'));
        self::assertSame('a b.pdf', AgentConnectionMailAttachmentFileName::cleanFileName("a\x00\tb\u{200B}.pdf"));
        self::assertSame('hidden.pdf', AgentConnectionMailAttachmentFileName::cleanFileName('...hidden.pdf'));
        self::assertSame('gpj.exe', AgentConnectionMailAttachmentFileName::cleanFileName("\u{202E}gpj.exe"), 'a bidi override is removed');
        $cappedFileName = AgentConnectionMailAttachmentFileName::cleanFileName(str_repeat('x', 400) . '.pdf');
        self::assertSame(AgentConnectionMailAttachmentFileName::MAXIMUM_FILE_NAME_CHARACTERS, mb_strlen($cappedFileName));
        self::assertStringEndsWith('.pdf', $cappedFileName, 'the cap keeps the extension');
    }

    public function testHeaderParametersAreDecoded(): void
    {
        $rfc2231Parameters = AgentConnectionMimeHeaderParameters::parseHeaderValue("attachment; filename*=UTF-8''Rechnung%20M%C3%A4rz.pdf; size=1200");
        self::assertSame('Rechnung März.pdf', AgentConnectionMimeHeaderParameters::findDecodedParameter($rfc2231Parameters, 'filename'));
        $continuedParameters = AgentConnectionMimeHeaderParameters::parseHeaderValue("attachment; filename*0*=iso-8859-1'de'Gr%FC%DFe; filename*1=\" aus Berlin\"; filename*2*=%2Epdf");
        self::assertSame('Grüße aus Berlin.pdf', AgentConnectionMimeHeaderParameters::findDecodedParameter($continuedParameters, 'filename'), 'continuations joined, the charset converted');
        $encodedWordParameters = AgentConnectionMimeHeaderParameters::parseHeaderValue('application/pdf; name="=?UTF-8?B?U2tpenplLnBkZg==?="');
        self::assertSame('Skizze.pdf', AgentConnectionMimeHeaderParameters::findDecodedParameter($encodedWordParameters, 'name'));
        $quotedParameters = AgentConnectionMimeHeaderParameters::parseHeaderValue('attachment; filename="a;b \"c\".pdf"');
        self::assertSame('a;b "c".pdf', AgentConnectionMimeHeaderParameters::findDecodedParameter($quotedParameters, 'filename'), 'a semicolon in quotes is no separator');
        self::assertNull(AgentConnectionMimeHeaderParameters::findDecodedParameter($quotedParameters, 'name'));
    }

    public function testThePartHeadersAreReadBeforeTheProvidersName(): void
    {
        self::assertSame('attachment', AgentConnectionMailAttachmentFileName::chooseDeclaredFileNameFromHeaders('attachment', 'application/pdf', 'attachment'), 'nothing better: the generic name for the listing');
        self::assertSame('Invoice-2051.pdf', AgentConnectionMailAttachmentFileName::chooseDeclaredFileNameFromHeaders('attachment', 'application/pdf; name="Invoice-2051.pdf"', 'attachment'), 'only a Content-Type name');
        self::assertSame('Rechnung März.pdf', AgentConnectionMailAttachmentFileName::chooseDeclaredFileNameFromHeaders("attachment; filename*=UTF-8''Rechnung%20M%C3%A4rz.pdf", 'application/pdf; name="other.pdf"', 'attachment'), 'the RFC 2231 disposition name wins');
        self::assertSame('scan.pdf', AgentConnectionMailAttachmentFileName::chooseDeclaredFileNameFromHeaders(null, null, 'scan.pdf'), 'the provider\'s name when the headers name none');
    }

    public function testGmailTakesTheDispositionThenTheTypeNameThenItsOwnFileName(): void
    {
        if (!class_exists(\Google\Client::class)) {
            self::markTestSkipped('needs google/apiclient, which the package only suggests');
        }
        $chooseFileNameOfPart = new ReflectionMethod(GoogleAgentConnectionAdapter::class, 'chooseFileNameOfPart');
        self::assertSame('attachment', $chooseFileNameOfPart->invoke(null, $this->buildGmailPart('attachment', ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment'])), 'nothing better: Gmail\'s generic name for the listing');
        self::assertSame('Invoice-2051.pdf', $chooseFileNameOfPart->invoke(null, $this->buildGmailPart('attachment', ['Content-Type' => 'application/pdf; name="Invoice-2051.pdf"', 'Content-Disposition' => 'attachment'])), 'only a Content-Type name');
        self::assertSame('Rechnung März.pdf', $chooseFileNameOfPart->invoke(null, $this->buildGmailPart('attachment', ['Content-Type' => 'application/pdf; name="other.pdf"', 'Content-Disposition' => "attachment; filename*=UTF-8''Rechnung%20M%C3%A4rz.pdf"])), 'the RFC 2231 disposition name wins');
        self::assertSame('', $chooseFileNameOfPart->invoke(null, $this->buildGmailPart('', ['Content-Type' => 'text/plain'])), 'a body part is no attachment');
    }

    public function testImapDecodesRfc2231FileNamesOfTheBodyStructure(): void
    {
        $fetchResponse = '* 12 FETCH (UID 12 FLAGS () BODYSTRUCTURE (("TEXT" "PLAIN" ("CHARSET" "utf-8") NIL NIL "7BIT" 120 4 NIL NIL NIL NIL)'
            . '("APPLICATION" "PDF" ("NAME" "attachment") NIL NIL "BASE64" 400 NIL ("ATTACHMENT" ("FILENAME*" "UTF-8\'\'Rechnung%20M%C3%A4rz.pdf")) NIL NIL)'
            . '("APPLICATION" "PDF" ("NAME" "receipt.pdf") NIL NIL "BASE64" 400 NIL ("ATTACHMENT" ("FILENAME" "noname")) NIL NIL)'
            . ' "MIXED" ("BOUNDARY" "b1") NIL NIL NIL))';
        $mailAttachments = ImapFetchResponseParser::readAttachments($fetchResponse)->getElements();
        self::assertCount(2, $mailAttachments);
        self::assertSame('Rechnung März.pdf', $mailAttachments[0]->fileName);
        self::assertSame('receipt.pdf', $mailAttachments[1]->fileName, 'a generic disposition name gives way to the type\'s name');
    }

    /** @param array<string, string> $headerValuesByName */
    protected function buildGmailPart(string $gmailFileName, array $headerValuesByName): GoogleGmail\MessagePart
    {
        $messagePart = new GoogleGmail\MessagePart();
        $messagePart->setPartId('2');
        $messagePart->setFilename($gmailFileName);
        $headers = [];
        foreach ($headerValuesByName as $headerName => $headerValue) {
            $messagePartHeader = new GoogleGmail\MessagePartHeader();
            $messagePartHeader->setName($headerName);
            $messagePartHeader->setValue($headerValue);
            $headers[] = $messagePartHeader;
        }
        $messagePart->setHeaders($headers);
        return $messagePart;
    }
}
