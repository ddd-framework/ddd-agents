<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Documents;

use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The settings of the agent's document reading (`AI.documents`, `config/app/AI/documents.php`): how large a document
 * may be, how much text one read returns, where the extracted text is kept, and the page images a read may ask for.
 * Read by {@see \DDD\Domain\AI\Services\Documents\AgentDocumentTextExtractionService::getSettings()}.
 *
 * @phpstan-consistent-constructor
 */
class AgentDocumentSettings extends ValueObject
{
    /** @var bool Whether documents are read at all (off = the read tools refuse) */
    public bool $enabled = true;

    /** @var int The largest document read, in bytes */
    public int $maxDocumentBytes = 26_214_400;

    /** @var int The most pages (sheets, slides) of one document whose text is extracted */
    public int $maxExtractedPages = 500;

    /** @var int The most characters one read returns (the next pages are named for a further read) */
    public int $maxCharactersPerRead = 40_000;

    /** @var int The most documents one readDocuments call reads (they share maxCharactersPerRead) */
    public int $maxDocumentsPerRead = 20;

    /** @var bool Whether a PDF without a text layer is read by OCR (tesseract) */
    public bool $ocrEnabled = true;

    /** @var int The pages OCR reads when `maxOcrPages` is not set */
    public const int DEFAULT_MAX_OCR_PAGES = 50;

    /** @var string[] The extensions read as plain text when `textFileExtensions` is not set */
    public const array DEFAULT_TEXT_FILE_EXTENSIONS = ['txt', 'text', 'md', 'markdown', 'csv', 'tsv', 'json', 'xml', 'html', 'htm', 'log', 'yaml', 'yml', 'ini', 'rtf', 'tex', 'srt', 'vtt'];

    /** @var int The most PDF pages the OCR fallback reads (`maxOcrPages`; never more than {@see $maxExtractedPages}) */
    public int $maxOcrPages = self::DEFAULT_MAX_OCR_PAGES;

    /**
     * @var string[] File extensions (lower case, without the dot) whose bytes are read as plain text when they are valid
     *      UTF-8 without a NUL byte (`textFileExtensions`); a type `text/*` is read as text whatever the extension
     */
    public array $textFileExtensions = self::DEFAULT_TEXT_FILE_EXTENSIONS;

    /**
     * @var string[] The tesseract languages OCR reads with (`ocrLanguages`, e.g. `['deu', 'eng']` → `-l deu+eng`); each
     *     must be installed in the worker image. Empty = tesseract's default (English).
     */
    public array $ocrLanguages = [];

    /** @var string|null The cache group of the extracted text; null = Core's default group */
    public ?string $cacheGroup = null;

    /** @var int The TTL of the extracted text in the cache, in seconds */
    public int $cacheTtlSeconds = 86_400;

    /** @var bool Whether page images may be asked for (PDF) */
    public bool $pageImagesEnabled = true;

    /** @var int The most page images of one call */
    public int $maxPageImagesPerCall = 4;

    /** @var int The resolution page images are rendered at, in DPI */
    public int $pageImageResolutionDpi = 110;

    /**
     * The settings of a config node (`AI.documents`); a missing or invalid key keeps its default.
     *
     * @param mixed $configNode
     * @return static
     */
    public static function fromConfigNode(mixed $configNode): static
    {
        $settings = new static();
        $configNode = is_array($configNode) ? $configNode : [];
        $settings->enabled = static::readBool($configNode, 'enabled', $settings->enabled);
        $settings->maxDocumentBytes = static::readPositiveInt($configNode, 'maxDocumentBytes', $settings->maxDocumentBytes);
        $settings->maxExtractedPages = static::readPositiveInt($configNode, 'maxExtractedPages', $settings->maxExtractedPages);
        $settings->maxCharactersPerRead = static::readPositiveInt($configNode, 'maxCharactersPerRead', $settings->maxCharactersPerRead);
        $settings->maxDocumentsPerRead = static::readPositiveInt($configNode, 'maxDocumentsPerRead', $settings->maxDocumentsPerRead);
        $settings->ocrEnabled = static::readBool($configNode, 'ocr', $settings->ocrEnabled);
        $settings->ocrLanguages = static::readOcrLanguages($configNode['ocrLanguages'] ?? null);
        // a host file without these keys keeps the package default: read per key as settings
        $settings->maxOcrPages = min(
            $settings->maxExtractedPages,
            static::readPositiveInt($configNode, 'maxOcrPages', AgentLimitSettings::readInt(AgentLimitSettings::DOCUMENTS_MAX_OCR_PAGES, static::DEFAULT_MAX_OCR_PAGES))
        );
        $settings->textFileExtensions = static::readTextFileExtensions(
            $configNode['textFileExtensions'] ?? AgentLimitSettings::readStringList(AgentLimitSettings::DOCUMENTS_TEXT_FILE_EXTENSIONS, static::DEFAULT_TEXT_FILE_EXTENSIONS)
        );
        $settings->cacheGroup = is_string($configNode['cacheGroup'] ?? null) && trim($configNode['cacheGroup']) !== '' ? trim($configNode['cacheGroup']) : null;
        $settings->cacheTtlSeconds = static::readPositiveInt($configNode, 'cacheTtlSeconds', $settings->cacheTtlSeconds);
        $pageImages = is_array($configNode['pageImages'] ?? null) ? $configNode['pageImages'] : [];
        $settings->pageImagesEnabled = static::readBool($pageImages, 'enabled', $settings->pageImagesEnabled);
        $settings->maxPageImagesPerCall = min(12, static::readPositiveInt($pageImages, 'maxPerCall', $settings->maxPageImagesPerCall));
        $settings->pageImageResolutionDpi = max(36, min(300, static::readPositiveInt($pageImages, 'resolutionDpi', $settings->pageImageResolutionDpi)));
        return $settings;
    }

    /**
     * The configured tesseract language codes (`deu`, `eng`, `chi_sim`); anything else is left out, so no value can
     * become another argument.
     *
     * @return string[]
     */
    protected static function readOcrLanguages(mixed $ocrLanguages): array
    {
        if (!is_array($ocrLanguages)) {
            return [];
        }
        $languageCodes = [];
        foreach ($ocrLanguages as $ocrLanguage) {
            if (is_string($ocrLanguage) && preg_match('/^[a-z]{3}(_[a-z]{3,4})?$/', $ocrLanguage) === 1) {
                $languageCodes[] = $ocrLanguage;
            }
        }
        return array_values(array_unique($languageCodes));
    }

    /**
     * The configured plain-text extensions: lower case, without a leading dot, letters and digits only (at most 16
     * characters); a list that keeps none is the default list.
     *
     * @return string[]
     */
    protected static function readTextFileExtensions(mixed $textFileExtensions): array
    {
        if (!is_array($textFileExtensions)) {
            return static::DEFAULT_TEXT_FILE_EXTENSIONS;
        }
        $extensions = [];
        foreach ($textFileExtensions as $textFileExtension) {
            $extension = is_string($textFileExtension) ? strtolower(ltrim(trim($textFileExtension), '.')) : '';
            if (preg_match('/^[a-z0-9]{1,16}$/', $extension) === 1) {
                $extensions[$extension] = $extension;
            }
        }
        return $extensions !== [] ? array_values($extensions) : static::DEFAULT_TEXT_FILE_EXTENSIONS;
    }

    /** @param array<string, mixed> $node */
    protected static function readBool(array $node, string $key, bool $default): bool
    {
        return is_bool($node[$key] ?? null) ? $node[$key] : $default;
    }

    /** @param array<string, mixed> $node */
    protected static function readPositiveInt(array $node, string $key, int $default): int
    {
        return is_int($node[$key] ?? null) && $node[$key] > 0 ? $node[$key] : $default;
    }
}
