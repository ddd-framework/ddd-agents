<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters\Mime;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailUpload;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Datafilter;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Builds the RFC 5322 text of a mail (UTF-8, quoted-printable) for Gmail's raw upload, IMAP APPEND and SMTP: the body
 * as written (plain text) and, as its alternative, the body's markdown rendered to HTML (safe mode: no raw HTML from model
 * text), so a list or a small table reads as one in the recipient's mail program. Header values are stripped of line breaks (no header injection from model text). Bcc recipients never appear
 * in a message that travels by SMTP: SMTP delivers to them by RCPT TO. The header is written only where the provider
 * itself removes it before delivery (Gmail's send API reads Bcc from the raw message and strips it) or where the text
 * stays in the owner's own mailbox (a draft): `$withBccHeader`.
 */
#[Exclude]
class AgentConnectionMimeMessageBuilder
{
    /** @var string The header that marks a mail the package composed (a signature derivation leaves such mails out) */
    public const string COMPOSED_BY_AGENT_HEADER = 'X-Agent-Composed';

    /** @var int The longest header line written in one piece (RFC 5322 allows 998 characters); a longer one is folded */
    public const int MAXIMUM_HEADER_LINE_LENGTH = 900;

    /** @var int The most encoded characters of one RFC 2231 section of a long file name */
    public const int RFC2231_SECTION_LENGTH = 600;

    /** @var int The line length of base64 bodies */
    public const int BASE64_LINE_LENGTH = 76;

    /**
     * Since 0.43.0 the body is nested as `multipart/mixed` (attachments) › `multipart/related` (pictures in the text,
     * referenced by `cid:`) › `multipart/alternative` (text, HTML); a level without parts is left out, so a mail without
     * files stays `multipart/alternative`. The text part carries the body, the signature once (`-- `) and a forwarded
     * mail ({@see AgentConnectionMailDraft::buildTextBody()}); the HTML part the same. The bytes come from
     * {@see AgentConnectionMailDraft::getUploads()}: a draft with files whose bytes were not read is refused, never sent
     * without them. A send-as address of the draft (`fromAddress`) replaces `$fromAddress`.
     *
     * @throws AgentConnectionRefusedException files named, bytes not read
     */
    public static function build(AgentConnectionMailDraft $mailDraft, string $fromAddress, ?string $messageIdDomain = null, bool $withBccHeader = false): string
    {
        $headers = [];
        if ($mailDraft->fromAddress !== null && trim($mailDraft->fromAddress) !== '') {
            $fromAddress = $mailDraft->fromAddress;
        }
        if ($fromAddress !== '') {
            $headers[] = 'From: ' . static::cleanHeaderValue($fromAddress);
        }
        $headers[] = 'To: ' . static::cleanHeaderValue(implode(', ', $mailDraft->to));
        if ($mailDraft->cc !== []) {
            $headers[] = 'Cc: ' . static::cleanHeaderValue(implode(', ', $mailDraft->cc));
        }
        if ($withBccHeader && $mailDraft->bcc !== []) {
            $headers[] = 'Bcc: ' . static::cleanHeaderValue(implode(', ', $mailDraft->bcc));
        }
        $headers[] = 'Subject: ' . mb_encode_mimeheader(static::cleanHeaderValue($mailDraft->subject), 'UTF-8', 'Q');
        $headers[] = 'Date: ' . (new DateTime())->format(DATE_RFC2822);
        $domain = $messageIdDomain ?? (substr((string)strrchr($fromAddress, '@'), 1) ?: 'localhost');
        $headers[] = 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . static::cleanHeaderValue(trim($domain, '<> ')) . '>';
        if ($mailDraft->inReplyToInternetMessageId !== null && $mailDraft->inReplyToInternetMessageId !== '') {
            $headers[] = 'In-Reply-To: ' . static::cleanHeaderValue($mailDraft->inReplyToInternetMessageId);
            $headers[] = 'References: ' . static::cleanHeaderValue($mailDraft->inReplyToInternetMessageId);
        }
        $headers[] = static::COMPOSED_BY_AGENT_HEADER . ': yes';
        $headers[] = 'MIME-Version: 1.0';
        $mailUploads = $mailDraft->getUploads();
        if ($mailDraft->hasAttachments() && ($mailUploads === null || $mailUploads->count() === 0)) {
            throw new AgentConnectionRefusedException('The files of this mail were not read; nothing was sent.');
        }
        $inlineUploads = [];
        $attachedUploads = [];
        foreach ($mailUploads?->getElements() ?? [] as $mailUpload) {
            if ($mailUpload->isInlinePicture()) {
                $inlineUploads[] = $mailUpload;
            } else {
                $attachedUploads[] = $mailUpload;
            }
        }
        $bodyText = str_replace(["\r\n", "\r"], "\n", $mailDraft->buildTextBody());
        $alternativeBoundary = 'alt-' . bin2hex(random_bytes(12));
        $bodyEntity = [
            'Content-Type: multipart/alternative; boundary="' . $alternativeBoundary . '"',
            "--$alternativeBoundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . quoted_printable_encode($bodyText)
            . "\r\n--$alternativeBoundary\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . quoted_printable_encode(static::buildHtmlDocument($mailDraft))
            . "\r\n--$alternativeBoundary--",
        ];
        if ($inlineUploads !== []) {
            $bodyEntity = static::wrapInMultipart('related', $bodyEntity, $inlineUploads, true);
        }
        if ($attachedUploads !== []) {
            $bodyEntity = static::wrapInMultipart('mixed', $bodyEntity, $attachedUploads, false);
        }
        $headers[] = $bodyEntity[0];
        return implode("\r\n", $headers) . "\r\n\r\n" . $bodyEntity[1] . "\r\n";
    }

    /**
     * One multipart level around `$innerEntity` (its Content-Type header line and its body) with the files after it
     *
     * @param array{0: string, 1: string} $innerEntity
     * @param AgentConnectionMailUpload[] $mailUploads
     * @return array{0: string, 1: string}
     */
    protected static function wrapInMultipart(string $subtype, array $innerEntity, array $mailUploads, bool $isInline): array
    {
        $boundary = $subtype . '-' . bin2hex(random_bytes(12));
        $body = "--$boundary\r\n" . $innerEntity[0] . "\r\n\r\n" . $innerEntity[1];
        foreach ($mailUploads as $mailUpload) {
            $body .= "\r\n--$boundary\r\n" . static::buildFilePart($mailUpload, $isInline);
        }
        $body .= "\r\n--$boundary--";
        $typeParameters = $subtype === 'related' ? '; type="multipart/alternative"' : '';
        return ['Content-Type: multipart/' . $subtype . $typeParameters . '; boundary="' . $boundary . '"', $body];
    }

    /** The headers and the base64 body of one file: its name in ASCII and RFC 2231 form, its Content-ID when inline */
    protected static function buildFilePart(AgentConnectionMailUpload $mailUpload, bool $isInline): string
    {
        $contentType = preg_match('#^[a-z0-9][a-z0-9!\#$&^_.+-]*/[a-z0-9][a-z0-9!\#$&^_.+-]*$#i', $mailUpload->contentType) === 1
            ? strtolower($mailUpload->contentType)
            : 'application/octet-stream';
        $asciiFileName = static::buildAsciiFileName($mailUpload->fileName);
        $dispositionLine = 'Content-Disposition: ' . ($isInline ? 'inline' : 'attachment') . '; filename="' . $asciiFileName . '"; filename*=' . static::buildRfc2231FileName($mailUpload->fileName);
        if (strlen($dispositionLine) > static::MAXIMUM_HEADER_LINE_LENGTH) {
            // a long name (many non-ASCII characters) is folded: one parameter per line, the RFC 2231 form in sections
            $dispositionLine = 'Content-Disposition: ' . ($isInline ? 'inline' : 'attachment') . ";\r\n filename=\"" . $asciiFileName . "\";\r\n "
                . implode(";\r\n ", static::buildRfc2231FileNameSections($mailUpload->fileName));
        }
        $lines = [
            'Content-Type: ' . $contentType . '; name="' . $asciiFileName . '"',
            'Content-Transfer-Encoding: base64',
            $dispositionLine,
        ];
        if ($isInline && $mailUpload->contentId !== null) {
            $lines[] = 'Content-ID: <' . static::cleanHeaderValue(trim($mailUpload->contentId, '<> ')) . '>';
        }
        return implode("\r\n", $lines) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($mailUpload->getContent()), static::BASE64_LINE_LENGTH, "\r\n"), "\r\n");
    }

    /**
     * A file name as the quoted ASCII fallback of a header parameter (`name="…"`, `filename="…"`): non-ASCII, quotes,
     * backslashes and controls as `_`. Pure.
     */
    public static function buildAsciiFileName(string $fileName): string
    {
        return (string)preg_replace('/[^\x20-\x7E]|["\\\\]/u', '_', static::cleanFileNameForHeader($fileName));
    }

    /** A file name in the RFC 2231 form of a header parameter (`UTF-8''…`, percent-encoded; `filename*=`). Pure. */
    public static function buildRfc2231FileName(string $fileName): string
    {
        return "UTF-8''" . rawurlencode(static::cleanFileNameForHeader($fileName));
    }

    /**
     * A file name in RFC 2231 sections (`filename*0*=UTF-8''…`, `filename*1*=…`), each at most
     * {@see RFC2231_SECTION_LENGTH} encoded characters, never cut inside a `%XX`. Pure. Since 0.43.0
     *
     * @return string[] the parameters, one per header line
     */
    public static function buildRfc2231FileNameSections(string $fileName): array
    {
        $encodedName = rawurlencode(static::cleanFileNameForHeader($fileName));
        $sections = [];
        $offset = 0;
        $encodedLength = strlen($encodedName);
        while ($offset < $encodedLength) {
            $sectionLength = min(static::RFC2231_SECTION_LENGTH, $encodedLength - $offset);
            // step back before a `%` that would be cut from its two hex digits
            $percentPosition = strrpos(substr($encodedName, $offset, $sectionLength), '%');
            if ($offset + $sectionLength < $encodedLength && $percentPosition !== false && $percentPosition > $sectionLength - 3) {
                $sectionLength = $percentPosition;
            }
            $sections[] = substr($encodedName, $offset, $sectionLength);
            $offset += $sectionLength;
        }
        $parameters = [];
        foreach ($sections as $sectionIndex => $section) {
            $parameters[] = 'filename*' . $sectionIndex . '*=' . ($sectionIndex === 0 ? "UTF-8''" : '') . $section;
        }
        return $parameters;
    }

    /** The name a header carries: one line, `attachment` when nothing is left */
    protected static function cleanFileNameForHeader(string $fileName): string
    {
        $fileName = static::cleanHeaderValue($fileName);
        return $fileName !== '' ? $fileName : 'attachment';
    }

    /**
     * The HTML part: the body's markdown ({@see buildHtmlBody()}), then the signature's HTML form (built and sanitised
     * by the package, never model text), then the forwarded mail as an escaped quote.
     */
    public static function buildHtmlDocument(AgentConnectionMailDraft $mailDraft): string
    {
        $htmlDocument = static::buildHtmlBody(str_replace(["\r\n", "\r"], "\n", $mailDraft->bodyText));
        $appendedHtml = '';
        if ($mailDraft->signatureHtml !== null && trim($mailDraft->signatureHtml) !== '') {
            $appendedHtml .= '<div class="signature" style="margin-top:16px">' . $mailDraft->signatureHtml . '</div>';
        } elseif ($mailDraft->signatureText !== null && trim($mailDraft->signatureText) !== '') {
            $appendedHtml .= '<div class="signature" style="margin-top:16px">-- <br>' . nl2br(htmlspecialchars(trim($mailDraft->signatureText), ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</div>';
        }
        if ($mailDraft->quotedText !== null && trim($mailDraft->quotedText) !== '') {
            $appendedHtml .= '<blockquote style="margin:16px 0 0 0;padding-left:12px;border-left:3px solid #ccc;color:#555">'
                . nl2br(htmlspecialchars($mailDraft->quotedText, ENT_QUOTES | ENT_HTML5, 'UTF-8')) . '</blockquote>';
        }
        return $appendedHtml === '' ? $htmlDocument : str_replace('</body></html>', $appendedHtml . '</body></html>', $htmlDocument);
    }

    /** The body's markdown as a small HTML document (safe mode, line breaks kept, tables with borders, no images, sanitised) */
    public static function buildHtmlBody(string $bodyText): string
    {
        $bodyHtml = (new AgentConnectionMailMarkdown())->text($bodyText);
        $bodyHtml = str_replace(
            ['<table>', '<th>', '<td>'],
            ['<table style="border-collapse:collapse">', '<th style="border:1px solid #ccc;padding:4px 8px;text-align:left">', '<td style="border:1px solid #ccc;padding:4px 8px">'],
            $bodyHtml
        );
        // no image of any origin reaches the recipient (a remote image is a tracking pixel); the markdown already drops them
        $bodyHtml = preg_replace('/<img\b[^>]*>/i', '', $bodyHtml) ?? '';
        // the body is model text: sanitised once, as the last step (nothing edits it afterwards)
        $safeBodyHtml = Datafilter::sanitizeHtml($bodyHtml);
        return '<!DOCTYPE html><html><body style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.4">' . $safeBodyHtml . '</body></html>';
    }

    /** One header line: line breaks and every other control character as a space (no header injection, no NUL) */
    public static function cleanHeaderValue(string $value): string
    {
        return trim((string)preg_replace('/[\x00-\x1F\x7F]/', ' ', $value));
    }
}
