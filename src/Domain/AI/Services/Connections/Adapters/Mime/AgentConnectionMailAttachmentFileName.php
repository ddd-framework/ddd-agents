<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections\Adapters\Mime;

use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The file name of a mail attachment, for every sink of the file source `mail` (a drive copy, a document read, a
 * picture): the sender's words are foreign, the content type is the one measured from the bytes.
 *
 * 1. The adapters choose the declared name ({@see chooseDeclaredFileName()}): the part's `Content-Disposition`
 *    `filename` (RFC 2231 decoded), else the `Content-Type` `name` (RFC 2047 decoded), else the provider's own file
 *    name (Gmail's `filename`). A generic value (`attachment`, `noname`, `unknown`, `untitled`, empty; any case, any
 *    extension) counts as missing.
 * 2. The file source builds the final name ({@see buildFileNameForMeasuredContentType()}): no usable declared name →
 *    the mail's subject, cleaned and shortened; no subject → `attachment-<part>`.
 * 3. A name without an extension, or with one that does not fit the MEASURED type, gets the type's extension appended
 *    (`rechnung` + PDF → `rechnung.pdf`; `photo.pdf` + PNG → `photo.pdf.png`: the sender's extension stays visible, the
 *    last one is the true one). An unknown or `application/octet-stream` type, or a type outside
 *    {@see EXTENSIONS_BY_CONTENT_TYPE}, leaves the name as it is; `text/plain` keeps any extension it has.
 * 4. Clean: no path (the last segment only), no control or format characters (bidi overrides), no leading dots or
 *    spaces, at most {@see MAXIMUM_FILE_NAME_CHARACTERS} characters with the extension kept.
 */
#[Exclude]
class AgentConnectionMailAttachmentFileName
{
    /** @var string[] Names (without extension, lower case) that say nothing about the file */
    public const array GENERIC_FILE_NAME_STEMS = ['', 'attachment', 'noname', 'unknown', 'untitled'];

    /** @var int The most characters of a file name, extension included */
    public const int MAXIMUM_FILE_NAME_CHARACTERS = 200;

    /** @var int The most characters of a subject used as a name */
    public const int MAXIMUM_SUBJECT_CHARACTERS = 100;

    /** @var string The neutral name of an attachment of a mail without a subject (`%s` the part id, dots as dashes) */
    public const string PART_FILE_NAME = 'attachment-%s';

    /** @var string[] Measured types whose name is never changed */
    public const array UNKNOWN_CONTENT_TYPES = ['', 'unknown', 'empty', 'application/octet-stream'];

    /** @var string[] Measured types that cover many formats: an extension the name has is kept, none gets the first */
    public const array CONTENT_TYPES_KEEPING_ANY_EXTENSION = ['text/plain'];

    /** @var array<string, string[]> Measured type => the extensions that fit it, the first is appended */
    public const array EXTENSIONS_BY_CONTENT_TYPE = [
        'application/pdf' => ['pdf', 'ai'],
        'image/png' => ['png'],
        'image/jpeg' => ['jpg', 'jpeg', 'jpe', 'jfif'],
        'image/gif' => ['gif'],
        'image/webp' => ['webp'],
        'image/heic' => ['heic', 'heif'],
        'image/heif' => ['heif', 'heic'],
        'image/tiff' => ['tif', 'tiff'],
        'image/bmp' => ['bmp'],
        'image/svg+xml' => ['svg'],
        'text/plain' => ['txt'],
        'text/csv' => ['csv', 'tsv', 'txt'],
        'text/html' => ['html', 'htm', 'xhtml'],
        'text/calendar' => ['ics', 'ifb', 'vcs'],
        'text/vcard' => ['vcf'],
        'text/x-vcard' => ['vcf'],
        'text/rtf' => ['rtf'],
        'application/rtf' => ['rtf'],
        'application/json' => ['json', 'geojson'],
        'application/xml' => ['xml', 'gpx', 'kml', 'xsd', 'xsl', 'xslt', 'rss', 'atom', 'plist', 'svg', 'xbrl'],
        'text/xml' => ['xml', 'gpx', 'kml', 'xsd', 'xsl', 'xslt', 'rss', 'atom', 'plist', 'svg', 'xbrl'],
        'message/rfc822' => ['eml', 'mht', 'mhtml'],
        // a ZIP is also every Office Open XML, OpenDocument and EPUB file a byte sniffer does not look into
        'application/zip' => ['zip', 'docx', 'docm', 'dotx', 'xlsx', 'xlsm', 'xltx', 'pptx', 'pptm', 'ppsx', 'potx', 'odt', 'ods', 'odp', 'odg', 'epub', 'kmz'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx', 'docm', 'dotx', 'dotm'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx', 'xlsm', 'xltx', 'xltm'],
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['pptx', 'pptm', 'ppsx', 'potx'],
        // the legacy Office formats share one container: a sniffer often names one for another
        'application/msword' => ['doc', 'dot', 'xls', 'xlt', 'ppt', 'pps', 'msg'],
        'application/vnd.ms-excel' => ['xls', 'xlt', 'doc', 'dot', 'ppt', 'pps', 'msg'],
        'application/vnd.ms-powerpoint' => ['ppt', 'pps', 'pot', 'doc', 'xls', 'msg'],
        'application/vnd.oasis.opendocument.text' => ['odt'],
        'application/vnd.oasis.opendocument.spreadsheet' => ['ods'],
        'application/vnd.oasis.opendocument.presentation' => ['odp'],
        'application/gzip' => ['gz', 'tgz'],
        'video/mp4' => ['mp4', 'm4v'],
        'audio/mpeg' => ['mp3'],
    ];

    /**
     * The declared name of an attachment: the first candidate that is usable after cleaning, in the order given
     * (disposition `filename`, type `name`, the provider's name); when none is usable, the first non-empty one (a
     * listing keeps showing `attachment`, the file source replaces it); empty when every candidate is empty.
     */
    public static function chooseDeclaredFileName(?string ...$candidateFileNames): string
    {
        $firstNonEmptyFileName = '';
        foreach ($candidateFileNames as $candidateFileName) {
            $cleanFileName = static::cleanFileName((string)$candidateFileName);
            if ($cleanFileName === '') {
                continue;
            }
            if (!static::isGenericFileName($cleanFileName)) {
                return $cleanFileName;
            }
            if ($firstNonEmptyFileName === '') {
                $firstNonEmptyFileName = $cleanFileName;
            }
        }
        return $firstNonEmptyFileName;
    }

    /**
     * The declared name from a part's raw headers ({@see chooseDeclaredFileName()}): the `filename` of the
     * `Content-Disposition` value, the `name` of the `Content-Type` value ({@see AgentConnectionMimeHeaderParameters}),
     * then the provider's own name. Gmail's adapter passes the part's headers and its `filename`; the FAKE fixtures the
     * same keys.
     */
    public static function chooseDeclaredFileNameFromHeaders(?string $contentDispositionHeader, ?string $contentTypeHeader, ?string $providerFileName = null): string
    {
        return static::chooseDeclaredFileName(
            AgentConnectionMimeHeaderParameters::findDecodedParameter(AgentConnectionMimeHeaderParameters::parseHeaderValue((string)$contentDispositionHeader), 'filename'),
            AgentConnectionMimeHeaderParameters::findDecodedParameter(AgentConnectionMimeHeaderParameters::parseHeaderValue((string)$contentTypeHeader), 'name'),
            $providerFileName
        );
    }

    /** Whether a name says nothing about the file: empty, `attachment`, `noname`, `unknown`, `untitled`, with any extension */
    public static function isGenericFileName(string $fileName): bool
    {
        $cleanFileName = static::cleanFileName($fileName);
        $extension = static::findExtension($cleanFileName);
        $stem = $extension !== null ? mb_substr($cleanFileName, 0, mb_strlen($cleanFileName) - mb_strlen($extension) - 1) : $cleanFileName;
        return in_array(mb_strtolower(trim($stem)), static::GENERIC_FILE_NAME_STEMS, true);
    }

    /**
     * The name a sink stores: the declared name, else the subject, else `attachment-<part>`; the measured type's
     * extension appended where the name lacks a fitting one; cleaned and capped.
     */
    public static function buildFileNameForMeasuredContentType(string $declaredFileName, string $mailSubject, string $attachmentId, string $measuredContentType): string
    {
        $fileName = static::cleanFileName($declaredFileName);
        if (static::isGenericFileName($fileName)) {
            $fileName = static::buildNeutralFileName($mailSubject, $attachmentId);
        }
        return static::capFileNameKeepingExtension(static::appendExtensionOfMeasuredContentType($fileName, $measuredContentType), static::MAXIMUM_FILE_NAME_CHARACTERS);
    }

    /** The mail's subject as a file name (path separators as dashes, characters a file system refuses dropped), else `attachment-<part>` */
    public static function buildNeutralFileName(string $mailSubject, string $attachmentId): string
    {
        $subjectFileName = str_replace(['/', '\\'], '-', static::removeControlCharacters($mailSubject));
        $subjectFileName = (string)preg_replace('/[:*?"<>|]+/u', ' ', $subjectFileName);
        $subjectFileName = (string)preg_replace('/\s+/u', ' ', $subjectFileName);
        $subjectFileName = trim(ltrim(trim($subjectFileName), '.'));
        $subjectFileName = rtrim(trim(mb_substr($subjectFileName, 0, static::MAXIMUM_SUBJECT_CHARACTERS)), '.');
        if ($subjectFileName !== '' && !static::isGenericFileName($subjectFileName)) {
            return $subjectFileName;
        }
        $partId = (string)preg_replace('/[^A-Za-z0-9_-]+/', '-', $attachmentId);
        return sprintf(static::PART_FILE_NAME, trim($partId, '-') !== '' ? trim($partId, '-') : '1');
    }

    /**
     * `$fileName` with the extension of the measured type appended when it has none or one that does not fit
     * (`photo.pdf` + PNG → `photo.pdf.png`); unchanged for an unknown type or one outside {@see EXTENSIONS_BY_CONTENT_TYPE}.
     */
    public static function appendExtensionOfMeasuredContentType(string $fileName, string $measuredContentType): string
    {
        $normalizedContentType = strtolower(trim(explode(';', $measuredContentType)[0]));
        $fittingExtensions = static::EXTENSIONS_BY_CONTENT_TYPE[$normalizedContentType] ?? null;
        if (in_array($normalizedContentType, static::UNKNOWN_CONTENT_TYPES, true) || $fittingExtensions === null) {
            return $fileName;
        }
        $extension = static::findExtension($fileName);
        if ($extension !== null && (
            in_array(strtolower($extension), $fittingExtensions, true)
            || in_array($normalizedContentType, static::CONTENT_TYPES_KEEPING_ANY_EXTENSION, true)
        )) {
            return $fileName;
        }
        return rtrim($fileName, '.') . '.' . $fittingExtensions[0];
    }

    /** The extension of a name (1 to 8 letters or digits after the last dot, not the whole name); null otherwise */
    public static function findExtension(string $fileName): ?string
    {
        if (preg_match('/^.+\.([A-Za-z0-9]{1,8})$/su', $fileName, $matches) !== 1) {
            return null;
        }
        return $matches[1];
    }

    /** A plain file name: the last path segment, no control or format characters, no leading dots or spaces, capped */
    public static function cleanFileName(string $fileName): string
    {
        $cleanFileName = str_replace('\\', '/', static::removeControlCharacters($fileName));
        $lastSlashOffset = strrpos($cleanFileName, '/');
        if ($lastSlashOffset !== false) {
            $cleanFileName = substr($cleanFileName, $lastSlashOffset + 1);
        }
        $cleanFileName = (string)preg_replace('/\s+/u', ' ', $cleanFileName);
        $cleanFileName = trim(ltrim(trim($cleanFileName), '.'));
        return static::capFileNameKeepingExtension($cleanFileName, static::MAXIMUM_FILE_NAME_CHARACTERS);
    }

    /** A name cut to `$maximumCharacters`, the extension kept */
    public static function capFileNameKeepingExtension(string $fileName, int $maximumCharacters): string
    {
        if (mb_strlen($fileName) <= $maximumCharacters) {
            return $fileName;
        }
        $extension = static::findExtension($fileName);
        $suffix = $extension !== null ? '.' . $extension : '';
        return rtrim(mb_substr($fileName, 0, $maximumCharacters - mb_strlen($suffix)), ' .') . $suffix;
    }

    /**
     * Line breaks and tabs as spaces, every other control character (Cc) and format character (Cf: bidi overrides,
     * zero-width) removed; invalid UTF-8 replaced
     */
    protected static function removeControlCharacters(string $text): string
    {
        $validText = mb_check_encoding($text, 'UTF-8') ? $text : (string)mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        $spacedText = (string)preg_replace('/[\t\n\r\v\f]+/', ' ', $validText);
        return (string)preg_replace('/[\p{Cc}\p{Cf}]+/u', '', $spacedText);
    }
}
