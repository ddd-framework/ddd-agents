<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveFile;
use DDD\Domain\AI\Entities\Drives\AgentDrivePath;
use DDD\Domain\AI\Entities\Drives\AgentFileSourceSettings;
use DDD\Domain\AI\Entities\Drives\AgentPictureFileKinds;
use DDD\Domain\AI\Entities\MCPPackages\ToolCallImageReference;
use DDD\Domain\AI\Entities\MCPPackages\ToolResultImage;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallImageStoreService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallScopeService;
use DDD\Domain\Common\Entities\Files\Sources\FileAudience;
use DDD\Domain\Common\Entities\Files\Sources\FileContent;
use DDD\Domain\Common\Entities\Files\Sources\FileFacts;
use DDD\Domain\Common\Entities\Files\Sources\FileFamily;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowDecision;
use DDD\Domain\Common\Entities\Files\Sources\FileFlowTarget;
use DDD\Domain\Common\Entities\Files\Sources\FileImagePreview;
use DDD\Domain\Common\Entities\Files\Sources\FileReference;
use DDD\Domain\Common\Services\Files\FileFlowPolicyService;
use DDD\Domain\Common\Services\Files\FileSourcesService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\RasterImageDecoder;
use DDD\Infrastructure\Untrusted\SvgRasterizer;
use Imagick;
use ImagickPixel;
use InvalidArgumentException;
use Throwable;

/**
 * Pictures of files for the model: the generic tool picture store `files`. A picture of any file source
 * ({@see \DDD\Domain\Common\Services\Files\FileSource}) is rendered by the server (pinned decoder, upright, without
 * metadata, scaled), brought to the wire profile and kept by {@see AgentToolCallImageStoreService} in its tiers; the
 * tool call persists only the reference `<source>/<id>:<edge>:<fingerprint>` (never bytes).
 *
 * Every read — the first and each later model call — checks the caller's rights on the source and the application's
 * flow rule first, then reads the tiers, and renders from the source again on a miss. The fingerprint (the start of
 * the sha256 of the source bytes) pins the picture: a file whose bytes changed since is no longer this picture. A
 * picture the flow rule forbids to keep durably (a person's own file) lives in the caches only, never in the object
 * store.
 *
 * A file of a drive store that is no file source (a connected drive's `external/<id>`, read through an
 * {@see AgentDriveReferenceResolver}) is read through the store's {@see AgentDriveFileContentReader}, the reader of
 * `readDocument`, under the call's rights (for a connected drive: the connection's reach and its FILES level, READ or
 * higher), within `maxViewedImageSourceBytes` (checked against the size the listing names before the reader is
 * called, and against the bytes after it); its facts are measured from the bytes, the pixel cap is checked before
 * the decode, the flow rule is asked with the target MODEL ({@see readDriveFilePictureContent()}). Such a picture is
 * not kept in this service's tiers: a later model call shows it again only inside a tool call, read again through
 * the store ({@see resolvePicture()}); otherwise it leaves the context and is looked at again with `viewImages`. The
 * store's reader may keep a copy of its own: a connected drive of `mgamadeus/ddd-clouddrive` keeps the downloaded
 * bytes in its blob store (`readForAgent()`), like for `readDocument`.
 *
 * An SVG picture is foreign markup: it reaches the model only as a PNG that Core's `SvgRasterizer` drew (sanitised
 * first, rendered by `rsvg-convert` as an isolated process under a memory cap, no remote or local reference followed),
 * fitted into `svgMaxEdgePixels` ({@see rasterizeSvgPictureForModel()}). Where Core has no rasteriser (older than
 * 3.64.0) or it cannot run here (no `rsvg-convert`, no `prlimit`), the SVG is refused before a byte of it is read,
 * with the reason ({@see findSvgRasterizerUnavailabilityReason()}). Override points: {@see rasterizeSvgToPng()},
 * {@see findSvgRasterizerUnavailabilityReason()}.
 */
class AgentFilePicturesService extends Service
{
    /** @var string The background a transparent light drawing is shown to the model on */
    public const string LIGHT_DRAWING_BACKGROUND = '#202124';

    /** @var string The background any other transparent picture is shown to the model on */
    public const string DARK_DRAWING_BACKGROUND = '#ffffff';

    /** @var float From this mean luminance (0–1) of its visible pixels a transparent picture is a light drawing */
    public const float LIGHT_DRAWING_MINIMUM_LUMINANCE = 0.7;

    /** @var float Below this share of visible (or of transparent) pixels a picture is shown as it is */
    public const float MINIMUM_VISIBLE_ALPHA_SHARE = 0.005;

    /** @var int The composed pictures whose background is remembered for their result line */
    public const int MAX_REMEMBERED_SHOWN_BACKGROUNDS = 64;

    /** @var array<string, string> The background each composed picture was laid on, by its picture id (the wire profile may re-encode the bytes) */
    protected array $shownBackgroundsByPictureId = [];

    /** @var string The store name of the pictures this service serves */
    public const string STORE_NAME = 'files';

    /** @var string The refusal of a picture over `maxViewedImageSourceBytes` (`%1$s` the file, `%2$s` its size, `%3$s` the cap) */
    public const string PICTURE_SOURCE_TOO_LARGE = '%1$s has %2$s; pictures are looked at up to %3$s.';

    /** @var string The type of an SVG picture */
    public const string SVG_CONTENT_TYPE = 'image/svg+xml';

    /** @var string[] The extensions of an SVG picture (lower case) */
    public const array SVG_FILE_EXTENSIONS = ['svg', 'svgz'];

    /** @var string The refusal of an SVG picture (`%1$s` the file, `%2$s` the reason) */
    public const string SVG_NOT_RASTERISED_TEXT = '%1$s: cannot rasterise SVG here: %2$s. Show it to the owner with showFiles.';

    /**
     * @var string Why an SVG is not rasterised when the installed Core has no `SvgRasterizer` (older than 3.64.0): the
     *      agent never builds its own rasteriser
     */
    public const string SVG_RASTERISER_UNAVAILABLE_REASON = 'no safe SVG rasteriser is available on this server';

    /** @var string Why an SVG the rasteriser could run on gave no picture: the sanitiser refused it or the renderer failed */
    public const string SVG_RASTERISATION_FAILED_REASON = 'the SVG was refused by the sanitiser or could not be drawn safely';

    /** @var int The length of the fingerprint of the source bytes in a picture id */
    public const int FINGERPRINT_LENGTH = 12;

    /** @var string `<source>/<id>:<edge>` with an optional `:<fingerprint>` */
    public const string PICTURE_ID_PATTERN = '#^(' . FileReference::SOURCE_NAME_PATTERN . '/' . FileReference::ID_PATTERN . '):([1-9][0-9]{1,4})(?::([0-9a-f]{12}))?$#';

    /**
     * Renders the picture of a file for the model and keeps it in the tiers.
     *
     * @throws NotFoundException When there is no such file for the caller
     * @throws ForbiddenException When the flow rule keeps the file from the model
     * @throws BadRequestException When the file is no raster picture, or over the limits
     */
    public function renderPictureForModel(FileReference $fileReference, int $maxEdgePixels): ToolResultImage
    {
        $fileFacts = $this->getFileSourcesService()->requireFileFacts($fileReference);
        $fileFlowDecision = $this->requireFlowToModel($fileFacts);
        // an SVG the rasteriser cannot draw here is refused before a byte is read: its markup never reaches a parser
        $isSvgByFacts = $this->requireSvgPictureRasterisable($fileReference->toString(), $fileFacts->contentType, $fileFacts->name);
        if (!$isSvgByFacts && !$fileFacts->isImage()) {
            throw new BadRequestException(static::buildNoPictureText($fileReference->toString(), $fileFacts->contentType ?? strtolower($fileFacts->family), $fileFacts->name));
        }
        $settings = $this->getSettings();
        if (!$isSvgByFacts) {
            $this->requireSourcePixelsWithinCap($fileFacts, $settings);
        }
        $fileContent = $this->getFileSourcesService()->readFileContent($fileReference, $settings->maxViewedImageSourceBytes);
        // a source whose facts named another type: the bytes decide (measured by libmagic only, never parsed)
        $this->requireSvgPictureRasterisable($fileReference->toString(), RasterImageDecoder::describeContentType($fileContent->getContent()), $fileFacts->name);
        return $this->renderAndKeepPicture($fileContent, $maxEdgePixels, $fileFlowDecision, $settings);
    }

    /**
     * The picture of a file for an image MODEL's input (a reference of a new image, the image an edit changes, a mask):
     * the same checks as for the model's eyes ({@see renderPictureForModel()}: the caller's rights on the source, the
     * flow rule with the target MODEL, a raster picture, the byte and pixel caps), rendered by Core's pinned decoder
     * (first frame, upright, without metadata) with its longest edge at most `$maxEdgePixels` (never enlarged; Core
     * caps it at 2048), as PNG when it has transparency, else JPEG. Not kept in the picture tiers. An SVG is refused
     * (an image model takes raster pictures).
     *
     * @throws NotFoundException When there is no such file for the caller
     * @throws ForbiddenException When the flow rule keeps the file from the model
     * @throws BadRequestException When the file is no raster picture, or over the limits
     */
    public function renderPictureForImageModel(FileReference $fileReference, int $maxEdgePixels): FileImagePreview
    {
        $fileFacts = $this->getFileSourcesService()->requireFileFacts($fileReference);
        $this->requireFlowToModel($fileFacts);
        $isSvgByFacts = strtolower((string)$fileFacts->contentType) === self::SVG_CONTENT_TYPE
            || in_array(strtolower((string)pathinfo($fileFacts->name, PATHINFO_EXTENSION)), self::SVG_FILE_EXTENSIONS, true);
        if ($isSvgByFacts) {
            throw new BadRequestException(sprintf('%s is an SVG drawing; image models take raster pictures (PNG, JPEG, WebP).', $fileReference->toString()));
        }
        if (!$fileFacts->isImage()) {
            throw new BadRequestException(static::buildNoPictureText($fileReference->toString(), $fileFacts->contentType ?? strtolower($fileFacts->family), $fileFacts->name));
        }
        $settings = $this->getSettings();
        $this->requireSourcePixelsWithinCap($fileFacts, $settings);
        $fileContent = $this->getFileSourcesService()->readFileContent($fileReference, $settings->maxViewedImageSourceBytes);
        if (static::isSvgContent($fileContent)) {
            throw new BadRequestException(sprintf('%s is an SVG drawing; image models take raster pictures (PNG, JPEG, WebP).', $fileReference->toString()));
        }
        return $this->getFileSourcesService()->renderImagePreviewOfContent($fileContent, $maxEdgePixels, $settings->maxViewedImageSourcePixels);
    }

    /**
     * Refuses a picture whose facts already name more pixels than `maxViewedImageSourcePixels`, before a byte is read,
     * for every file source; the decoder checks the measured size again after the read (facts without a size pass here).
     *
     * @throws BadRequestException
     */
    protected function requireSourcePixelsWithinCap(FileFacts $fileFacts, AgentFileSourceSettings $settings): void
    {
        if ($fileFacts->width === null || $fileFacts->height === null || $fileFacts->width <= 0 || $fileFacts->height <= 0) {
            return;
        }
        if ($fileFacts->width * $fileFacts->height > $settings->maxViewedImageSourcePixels) {
            throw new BadRequestException(sprintf(
                '%s is too large to look at (%d × %d pixels, at most %d megapixels).',
                $fileFacts->fileReference->toString(),
                $fileFacts->width,
                $fileFacts->height,
                intdiv($settings->maxViewedImageSourcePixels, 1_000_000)
            ));
        }
    }

    /**
     * The picture behind a persisted reference of the store `files`, or null when the file is gone, is no longer
     * readable for the caller, must not go to the model any more, or holds other bytes than when it was shown.
     */
    public function resolvePicture(ToolCallImageReference $toolCallImageReference): ?ToolResultImage
    {
        if ($toolCallImageReference->sourceStore !== self::STORE_NAME
            || preg_match(self::PICTURE_ID_PATTERN, $toolCallImageReference->sourceImageId, $pictureIdMatches) !== 1
        ) {
            return null;
        }
        $fileReference = $this->getFileSourcesService()->findFileReference($pictureIdMatches[1]);
        $maxEdgePixels = (int)$pictureIdMatches[2];
        $fingerprint = $pictureIdMatches[3] ?? null;
        if ($fileReference === null) {
            // a file of a drive store that is no file source: read again through its store, only inside a tool call
            return $this->resolveDriveFilePicture($pictureIdMatches[1], $maxEdgePixels, $fingerprint);
        }
        try {
            // rights and the flow rule first: the tiers are keyed by the bytes and know no caller
            $fileFacts = $this->getFileSourcesService()->requireFileFacts($fileReference);
            $fileFlowDecision = $this->requireFlowToModel($fileFacts);
            if ($fingerprint !== null && $fileFacts->sha256 !== null && !str_starts_with($fileFacts->sha256, $fingerprint)) {
                return null;
            }
            $keptPicture = $this->getAgentToolCallImageStoreService()->readSourcePicture($toolCallImageReference, $fileFlowDecision->isDurableCopyAllowed);
            if ($keptPicture !== null) {
                return $keptPicture;
            }
            $settings = $this->getSettings();
            // an SVG is read again only where the rasteriser runs (a worker without it refuses it unread)
            if (!$this->requireSvgPictureRasterisable($fileReference->toString(), $fileFacts->contentType, $fileFacts->name)) {
                $this->requireSourcePixelsWithinCap($fileFacts, $settings);
            }
            $fileContent = $this->getFileSourcesService()->readFileContent($fileReference, $settings->maxViewedImageSourceBytes);
            if ($fingerprint !== null && $this->buildFingerprint($fileContent) !== $fingerprint) {
                return null;
            }
            return $this->renderAndKeepPicture($fileContent, $maxEdgePixels, $fileFlowDecision, $settings);
        } catch (NotFoundException|ForbiddenException|BadRequestException) {
            return null;
        }
    }

    /**
     * The bytes and measured facts of a picture of a drive store that is no file source (a connected drive's
     * `external/<id>`): a file whose store names another type than a picture, or a size over
     * `maxViewedImageSourceBytes`, is refused before a byte is read; the bytes come from the store's content reader
     * (the one `readDocument` uses: rights, reach, level, scan) within `maxViewedImageSourceBytes`, checked again on
     * the bytes ({@see buildPictureSourceTooLargeText()}, one text for both checks); type, size, sha256 and pixel size are measured from the bytes; a picture over
     * `maxViewedImageSourcePixels` is refused before it is decoded; the flow rule decides with the target MODEL.
     *
     * @throws NotFoundException When the file is no file for the caller, or a folder
     * @throws ForbiddenException When the store hands out no contents, the caller may not read it, or the flow rule keeps it from the model
     * @throws BadRequestException When it is no raster picture, or over the limits
     */
    public function readDriveFilePictureContent(AgentToolCallProvenance $callProvenance, AgentDrivePath $agentDrivePath, AgentDriveFile $agentDriveFile): FileContent
    {
        $referenceText = $agentDriveFile->reference !== '' ? $agentDriveFile->reference : $agentDrivePath->getWorkspacePath();
        if ($agentDriveFile->isFolder) {
            throw new NotFoundException(sprintf('%s is a folder: list its pictures with listFiles.', $referenceText));
        }
        // an SVG by the listing's type or name that cannot be rasterised here is refused before the store's reader
        // downloads a byte
        $this->requireSvgPictureRasterisable($referenceText, $agentDriveFile->contentType, $agentDriveFile->name);
        if ($agentDriveFile->contentType !== null && $agentDriveFile->contentType !== '' && !str_starts_with(strtolower($agentDriveFile->contentType), 'image/')) {
            throw new BadRequestException(static::buildNoPictureText($referenceText, $agentDriveFile->contentType, $agentDriveFile->name));
        }
        $settings = $this->getSettings();
        // the size the listing names, before the store's reader downloads a byte; the same check again on the bytes
        if ($agentDriveFile->sizeBytes !== null && $agentDriveFile->sizeBytes > $settings->maxViewedImageSourceBytes) {
            throw new BadRequestException(static::buildPictureSourceTooLargeText($referenceText, $agentDriveFile->sizeBytes, $settings->maxViewedImageSourceBytes));
        }
        $agentDriveStore = $this->getAgentDriveStoresService()->requireDriveStoreOfPath($agentDrivePath);
        if (!$agentDriveStore instanceof AgentDriveFileContentReader) {
            throw new ForbiddenException(sprintf('The drive of %s hands no file contents to the agent: its pictures cannot be looked at here.', $referenceText));
        }
        $agentDriveFileContent = $agentDriveStore->readDriveFileContent($callProvenance, $agentDrivePath, $settings->maxViewedImageSourceBytes);
        $bytes = $agentDriveFileContent->getBytes();
        if (strlen($bytes) > $settings->maxViewedImageSourceBytes) {
            throw new BadRequestException(static::buildPictureSourceTooLargeText($referenceText, strlen($bytes), $settings->maxViewedImageSourceBytes));
        }
        $fileFacts = $this->buildMeasuredFactsOfDriveFile($referenceText, $agentDrivePath, $agentDriveFile, $bytes);
        // the bytes are an SVG though the listing said nothing: measured by libmagic only, never parsed or decoded
        $isSvg = $this->requireSvgPictureRasterisable($referenceText, $fileFacts->contentType, $agentDriveFile->name)
            && !RasterImageDecoder::isAllowed($bytes);
        if (!$isSvg && !$fileFacts->isImage()) {
            throw new BadRequestException(static::buildNoPictureText($referenceText, $fileFacts->contentType, $agentDriveFile->name));
        }
        if (!$isSvg) {
            $this->requireSourcePixelsWithinCap($fileFacts, $settings);
        }
        $this->requireFlowToModel($fileFacts);
        return FileContent::fromFactsAndContent($fileFacts, $bytes);
    }

    /**
     * The refusal of a picture over `maxViewedImageSourceBytes` ({@see PICTURE_SOURCE_TOO_LARGE}): the same text before
     * the read (the size the listing names) and after it (the bytes the store's reader handed over)
     */
    public static function buildPictureSourceTooLargeText(string $referenceText, int $sizeBytes, int $maxBytes): string
    {
        return sprintf(static::PICTURE_SOURCE_TOO_LARGE, $referenceText, AgentDriveFile::formatSize($sizeBytes), AgentDriveFile::formatSize($maxBytes));
    }

    /**
     * The picture for the model of bytes {@see readDriveFilePictureContent()} read: rendered like every picture of the
     * store (pinned decoder, first frame, upright, without metadata, a HEIC picture as JPEG), not kept in this service's
     * tiers (the store's reader may keep its own copy, see the class description).
     *
     * @throws BadRequestException When the bytes are no raster picture the model can be shown
     */
    public function renderDriveFilePictureForModel(FileContent $fileContent, int $maxEdgePixels): ToolResultImage
    {
        $settings = $this->getSettings();
        if (static::isSvgContent($fileContent)) {
            return $this->rasterizeSvgPictureForModel($fileContent, $maxEdgePixels, $settings);
        }
        $fileImagePreview = $this->getFileSourcesService()->renderImagePreviewOfContent($fileContent, $maxEdgePixels, $settings->maxViewedImageSourcePixels);
        $pictureId = $this->buildPictureId($fileContent->fileFacts->fileReference, $maxEdgePixels, $this->buildFingerprint($fileContent));
        $toolResultImage = ToolResultImage::fromMcpImageContentPart([
            'type' => 'image',
            'data' => base64_encode($this->composeTransparentPictureForModel($fileImagePreview->getContent(), $fileImagePreview->contentType, $pictureId)),
            'mimeType' => $fileImagePreview->contentType,
            'sourceStore' => self::STORE_NAME,
            'sourceImageId' => $pictureId,
        ]);
        if ($toolResultImage === null) {
            throw new BadRequestException(sprintf('%s could not be prepared as a picture for the model.', $fileContent->fileFacts->fileReference->toString()));
        }
        return $toolResultImage;
    }

    /**
     * The picture of a drive-store file behind a persisted id, read again through its store with every check of the
     * first read; only inside a tool call (its rights and reach come from the running call), null outside one, for a
     * file that is gone, no longer readable or holds other bytes.
     */
    protected function resolveDriveFilePicture(string $referenceText, int $maxEdgePixels, ?string $fingerprint): ?ToolResultImage
    {
        /** @var AgentToolCallScopeService $agentToolCallScopeService */
        $agentToolCallScopeService = DDDService::instance()->getService(AgentToolCallScopeService::class);
        $callProvenance = $agentToolCallScopeService->findRunningToolCallProvenance();
        if ($callProvenance === null) {
            return null;
        }
        try {
            $agentDriveStoresService = $this->getAgentDriveStoresService();
            $agentDrivePath = $agentDriveStoresService->resolveDrivePath($agentDriveStoresService->findMountsOfCall($callProvenance), $referenceText, $callProvenance);
            $agentDriveFile = $agentDriveStoresService->requireDriveStoreOfPath($agentDrivePath)->findDriveFiles($callProvenance, [$agentDrivePath])->first();
            if (!$agentDriveFile instanceof AgentDriveFile || $agentDriveFile->reference !== $referenceText) {
                return null;
            }
            $fileContent = $this->readDriveFilePictureContent($callProvenance, $agentDrivePath, $agentDriveFile);
            if ($fingerprint !== null && $this->buildFingerprint($fileContent) !== $fingerprint) {
                return null;
            }
            return $this->renderDriveFilePictureForModel($fileContent, $maxEdgePixels);
        } catch (NotFoundException|ForbiddenException|BadRequestException) {
            return null;
        }
    }

    /**
     * The facts of a drive-store file, measured from its bytes (type by magic bytes, size, sha256, pixel size of a
     * picture); the name is the store's, the place the mount's title, the content untrusted.
     */
    protected function buildMeasuredFactsOfDriveFile(string $referenceText, AgentDrivePath $agentDrivePath, AgentDriveFile $agentDriveFile, string $bytes): FileFacts
    {
        $fileFacts = new FileFacts();
        $fileFacts->fileReference = FileReference::tryFromString($referenceText) ?? new FileReference('drive-file', substr(hash('sha256', $referenceText), 0, 32));
        $fileFacts->name = $agentDriveFile->name !== '' ? $agentDriveFile->name : basename($agentDrivePath->getWorkspacePath());
        $measuredContentType = RasterImageDecoder::describeContentType($bytes);
        $fileFacts->contentType = in_array($measuredContentType, ['unknown', 'empty'], true) ? 'application/octet-stream' : $measuredContentType;
        $fileFacts->sizeBytes = strlen($bytes);
        $fileFacts->sha256 = hash('sha256', $bytes);
        if (RasterImageDecoder::isAllowed($bytes)) {
            try {
                $rasterImageInfo = RasterImageDecoder::probe($bytes);
                $fileFacts->contentType = $rasterImageInfo->mimeType;
                $fileFacts->width = $rasterImageInfo->width;
                $fileFacts->height = $rasterImageInfo->height;
            } catch (Throwable) {
                // the decoder refuses it: no picture size; the render refuses it again
            }
        }
        $fileFacts->family = FileFamily::fromContentType($fileFacts->contentType, $fileFacts->name);
        $fileFacts->audience = $this->findAudienceOfDriveFile($agentDrivePath, $agentDriveFile);
        $fileFacts->isContentUntrusted = true;
        $fileFacts->containerLabel = $agentDrivePath->agentDriveMount?->title;
        return $fileFacts;
    }

    /**
     * Who sees a drive-store file where it lies, for the flow rule: PERSONAL by default (a connected drive is a
     * person's own data unless the host knows better), so Core's rule lets it reach the model without a durable copy.
     * A host with its own answer overrides this method at the same path.
     */
    protected function findAudienceOfDriveFile(AgentDrivePath $agentDrivePath, AgentDriveFile $agentDriveFile): string
    {
        return FileAudience::PERSONAL;
    }

    /**
     * Whether a file is an SVG picture ({@see isSvgPicture()}); an SVG the rasteriser cannot draw here is refused with
     * {@see SVG_NOT_RASTERISED_TEXT} and the reason ({@see findSvgRasterizerUnavailabilityReason()}): the model is told
     * why it cannot look at it, not that it is no picture. An SVG is foreign markup (scripts, external references,
     * entity expansion): it reaches the model only as the PNG Core's rasteriser draws.
     *
     * @return bool true for an SVG the rasteriser can draw here, false for any other file
     * @throws BadRequestException for an SVG while no rasteriser runs here
     */
    protected function requireSvgPictureRasterisable(string $referenceText, ?string $contentType, string $fileName): bool
    {
        if (!static::isSvgPicture($contentType, $fileName)) {
            return false;
        }
        $unavailabilityReason = $this->findSvgRasterizerUnavailabilityReason();
        if ($unavailabilityReason !== null) {
            throw new BadRequestException(static::buildSvgNotRasterisedText($referenceText, $unavailabilityReason));
        }
        return true;
    }

    /**
     * Why no SVG is rasterised here, or null when Core's `SvgRasterizer` can draw one: the class is missing (Core older
     * than 3.64.0, {@see SVG_RASTERISER_UNAVAILABLE_REASON}), else Core's own reason (no `rsvg-convert`, `resvg`
     * configured, no memory cap through `prlimit`) with its install hint.
     */
    public function findSvgRasterizerUnavailabilityReason(): ?string
    {
        if (!class_exists(SvgRasterizer::class)) {
            return static::SVG_RASTERISER_UNAVAILABLE_REASON;
        }
        $unavailabilityReason = SvgRasterizer::findUnavailabilityReason();
        return $unavailabilityReason !== null ? rtrim($unavailabilityReason, '. ') : null;
    }

    /**
     * The PNG of SVG bytes, fitted into a square of `$maxEdgePixels`, drawn by Core's `SvgRasterizer` (it sanitises the
     * bytes first and renders the clean copy only); null when it refuses the SVG, rendering is off or the render
     * failed. The only place the package hands SVG bytes on.
     */
    protected function rasterizeSvgToPng(string $svgBytes, int $maxEdgePixels): ?string
    {
        if (!class_exists(SvgRasterizer::class)) {
            return null;
        }
        try {
            return SvgRasterizer::rasterizeToPng($svgBytes, $maxEdgePixels)?->pngBytes;
        } catch (InvalidArgumentException) {
            // an edge above Core's `Common.SvgRasterizer.maxEdgePixels`
            return null;
        }
    }

    /**
     * The picture for the model of an SVG: rasterised to a PNG whose long edge is at most the smaller of
     * `$maxEdgePixels` and `svgMaxEdgePixels`; the picture id keeps `$maxEdgePixels` (a later read draws it again
     * the same way).
     *
     * @throws BadRequestException When no rasteriser runs here, or it gives no picture of these bytes
     */
    protected function rasterizeSvgPictureForModel(FileContent $fileContent, int $maxEdgePixels, AgentFileSourceSettings $settings): ToolResultImage
    {
        $fileReference = $fileContent->fileFacts->fileReference;
        $unavailabilityReason = $this->findSvgRasterizerUnavailabilityReason();
        if ($unavailabilityReason !== null) {
            throw new BadRequestException(static::buildSvgNotRasterisedText($fileReference->toString(), $unavailabilityReason));
        }
        $pngBytes = $this->rasterizeSvgToPng($fileContent->getContent(), max(1, min($maxEdgePixels, $settings->svgMaxEdgePixels)));
        $pictureId = $this->buildPictureId($fileReference, $maxEdgePixels, $this->buildFingerprint($fileContent));
        $toolResultImage = $pngBytes !== null && $pngBytes !== ''
            ? ToolResultImage::fromMcpImageContentPart([
                'type' => 'image',
                'data' => base64_encode($this->composeTransparentPictureForModel($pngBytes, 'image/png', $pictureId)),
                'mimeType' => 'image/png',
                'sourceStore' => self::STORE_NAME,
                'sourceImageId' => $pictureId,
            ])
            : null;
        if ($toolResultImage === null) {
            throw new BadRequestException(static::buildSvgNotRasterisedText($fileReference->toString(), static::SVG_RASTERISATION_FAILED_REASON));
        }
        return $toolResultImage;
    }

    /**
     * Whether read bytes are an SVG picture: the type or the name says SVG and the bytes are no raster picture the
     * decoder takes (an SVG-named PNG is shown as the PNG)
     */
    public static function isSvgContent(FileContent $fileContent): bool
    {
        $bytes = $fileContent->getContent();
        if (RasterImageDecoder::isAllowed($bytes)) {
            return false;
        }
        return static::isSvgPicture(RasterImageDecoder::describeContentType($bytes), $fileContent->fileFacts->name)
            || static::isSvgPicture($fileContent->fileFacts->contentType, $fileContent->fileFacts->name);
    }

    /** Whether a file is an SVG picture: by its type (`image/svg+xml`, parameters ignored) or by its extension (`.svg`, `.svgz`) */
    public static function isSvgPicture(?string $contentType, string $fileName): bool
    {
        if ($contentType !== null && strtolower(trim(explode(';', $contentType, 2)[0])) === self::SVG_CONTENT_TYPE) {
            return true;
        }
        return in_array(strtolower((string)pathinfo($fileName, PATHINFO_EXTENSION)), self::SVG_FILE_EXTENSIONS, true);
    }

    /** "cannot rasterise SVG here: <reason>" ({@see SVG_NOT_RASTERISED_TEXT}); without a reason {@see SVG_RASTERISER_UNAVAILABLE_REASON} */
    public static function buildSvgNotRasterisedText(string $referenceText, ?string $reason = null): string
    {
        return sprintf(static::SVG_NOT_RASTERISED_TEXT, $referenceText, $reason ?? static::SVG_RASTERISER_UNAVAILABLE_REASON);
    }

    /** "is no picture": names the type, and says so plainly for an edit file of a photo app (`.xmp`, `.aae`) */
    public static function buildNoPictureText(string $referenceText, ?string $contentType, string $fileName): string
    {
        if (AgentPictureFileKinds::isSidecarFileName($fileName)) {
            return sprintf('%s is an edit file of a photo app (%s), no picture.', $referenceText, strtolower((string)pathinfo($fileName, PATHINFO_EXTENSION)));
        }
        return sprintf('%s is no picture (%s). Read a document with readDocument.', $referenceText, $contentType ?? 'unknown type');
    }

    /** The id of a file's picture in the store: `<source>/<id>:<edge>:<fingerprint of the source bytes>` */
    public function buildPictureId(FileReference $fileReference, int $maxEdgePixels, string $fingerprint): string
    {
        return $fileReference->toString() . ':' . $maxEdgePixels . ':' . $fingerprint;
    }

    public function getSettings(): AgentFileSourceSettings
    {
        return AgentFileSourceSettings::fromConfigNode(Config::get(AgentFileSourceSettings::CONFIG_KEY));
    }

    /**
     * @throws ForbiddenException When the flow rule keeps the file from the model
     */
    protected function requireFlowToModel(FileFacts $fileFacts): FileFlowDecision
    {
        $fileFlowDecision = $this->getFileFlowPolicyService()->decideFileFlow($fileFacts, FileFlowTarget::forModel());
        if (!$fileFlowDecision->isAllowed) {
            throw new ForbiddenException($fileFlowDecision->refusalReason ?? sprintf('%s must not be shown here.', $fileFacts->fileReference->toString()));
        }
        return $fileFlowDecision;
    }

    /**
     * @throws BadRequestException When the bytes are no raster picture the model can be shown
     */
    protected function renderAndKeepPicture(
        FileContent $fileContent,
        int $maxEdgePixels,
        FileFlowDecision $fileFlowDecision,
        AgentFileSourceSettings $settings
    ): ToolResultImage {
        $fileReference = $fileContent->fileFacts->fileReference;
        if (static::isSvgContent($fileContent)) {
            $toolResultImage = $this->rasterizeSvgPictureForModel($fileContent, $maxEdgePixels, $settings);
            $this->getAgentToolCallImageStoreService()->writeSourcePicture($toolResultImage, $fileFlowDecision->isDurableCopyAllowed);
            return $toolResultImage;
        }
        $fileImagePreview = $this->getFileSourcesService()->renderImagePreviewOfContent($fileContent, $maxEdgePixels, $settings->maxViewedImageSourcePixels);
        $pictureId = $this->buildPictureId($fileReference, $maxEdgePixels, $this->buildFingerprint($fileContent));
        $toolResultImage = ToolResultImage::fromMcpImageContentPart([
            'type' => 'image',
            'data' => base64_encode($this->composeTransparentPictureForModel($fileImagePreview->getContent(), $fileImagePreview->contentType, $pictureId)),
            'mimeType' => $fileImagePreview->contentType,
            'sourceStore' => self::STORE_NAME,
            'sourceImageId' => $pictureId,
        ]);
        if ($toolResultImage === null) {
            throw new BadRequestException(sprintf('%s could not be prepared as a picture for the model.', $fileReference->toString()));
        }
        $this->getAgentToolCallImageStoreService()->writeSourcePicture($toolResultImage, $fileFlowDecision->isDurableCopyAllowed);
        return $toolResultImage;
    }

    /**
     * A transparent PNG laid on a background the model can see it on: a light drawing (the mean luminance of its
     * visible pixels at least {@see LIGHT_DRAWING_MINIMUM_LUMINANCE}, e.g. a white logo made for a dark page header) on
     * {@see LIGHT_DRAWING_BACKGROUND}, anything else on {@see DARK_DRAWING_BACKGROUND}. A model shows transparent pixels
     * in a colour of its own, so a white logo on transparency reads as empty or as scattered blocks. Only the picture
     * for the model changes; the file stays as it is. Other types, pictures without visible pixels and a picture the
     * decoder refuses pass unchanged.
     */
    protected function composeTransparentPictureForModel(string $pictureBytes, ?string $contentType, string $pictureId): string
    {
        if ($contentType !== 'image/png' || $pictureBytes === '' || !class_exists(Imagick::class)) {
            return $pictureBytes;
        }
        try {
            $picture = RasterImageDecoder::readBlob($pictureBytes);
        } catch (Throwable) {
            // a picture the decoder refuses is shown as it is
            return $pictureBytes;
        }
        try {
            if (!$picture->getImageAlphaChannel()) {
                return $pictureBytes;
            }
            $meanOnBlack = $this->measureMeanLuminanceOnBackground($picture, 'black');
            $meanOnWhite = $this->measureMeanLuminanceOnBackground($picture, 'white');
            // on black a pixel shows luminance × alpha, on white luminance × alpha + (1 − alpha): the difference is 1 − alpha
            $meanAlpha = 1.0 - ($meanOnWhite - $meanOnBlack);
            if ($meanAlpha < static::MINIMUM_VISIBLE_ALPHA_SHARE || $meanAlpha > 1.0 - static::MINIMUM_VISIBLE_ALPHA_SHARE) {
                return $pictureBytes;
            }
            $visibleLuminance = $meanOnBlack / $meanAlpha;
            $background = $visibleLuminance >= static::LIGHT_DRAWING_MINIMUM_LUMINANCE ? static::LIGHT_DRAWING_BACKGROUND : static::DARK_DRAWING_BACKGROUND;
            $composed = clone $picture;
            $composed->setImageBackgroundColor(new ImagickPixel($background));
            $flattened = $composed->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
            // upper-case coder name: an allow-list policy.xml may match names case-sensitively
            RasterImageDecoder::setOutputFormat($flattened, RasterImageDecoder::FORMAT_PNG);
            $composedBytes = $flattened->getImageBlob();
            $flattened->clear();
            $composed->clear();
            if ($composedBytes === '') {
                return $pictureBytes;
            }
            if (count($this->shownBackgroundsByPictureId) >= static::MAX_REMEMBERED_SHOWN_BACKGROUNDS) {
                // a long-lived worker: only the pictures of the current call are asked for
                $this->shownBackgroundsByPictureId = [];
            }
            $this->shownBackgroundsByPictureId[$pictureId] = $background;
            return $composedBytes;
        } finally {
            $picture->clear();
        }
    }

    /**
     * The line part that says a transparent picture was laid on a background for the model (so the model does not take
     * the background for the picture's own); null for a picture shown as it is.
     */
    public function describeShownBackground(ToolResultImage $toolResultImage): ?string
    {
        $background = $this->shownBackgroundsByPictureId[$toolResultImage->sourceImageId] ?? null;
        if ($background === null) {
            return null;
        }
        return $background === static::LIGHT_DRAWING_BACKGROUND
            ? 'transparent, shown on a dark background (a light drawing; the file has no background)'
            : 'transparent, shown on white (the file has no background)';
    }

    /** The mean luminance (0–1) of the picture flattened onto a background colour */
    protected function measureMeanLuminanceOnBackground(Imagick $picture, string $background): float
    {
        $composed = clone $picture;
        $composed->setImageBackgroundColor(new ImagickPixel($background));
        $flattened = $composed->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
        $flattened->transformImageColorspace(Imagick::COLORSPACE_GRAY);
        $mean = $flattened->getImageChannelMean(Imagick::CHANNEL_GRAY)['mean'] / Imagick::getQuantum();
        $flattened->clear();
        $composed->clear();
        return (float)$mean;
    }

    protected function buildFingerprint(FileContent $fileContent): string
    {
        return substr(hash('sha256', $fileContent->getContent()), 0, self::FINGERPRINT_LENGTH);
    }

    protected function getFileSourcesService(): FileSourcesService
    {
        /** @var FileSourcesService $fileSourcesService */
        $fileSourcesService = DDDService::instance()->getService(FileSourcesService::class);
        return $fileSourcesService;
    }

    protected function getFileFlowPolicyService(): FileFlowPolicyService
    {
        /** @var FileFlowPolicyService $fileFlowPolicyService */
        $fileFlowPolicyService = DDDService::instance()->getService(FileFlowPolicyService::class);
        return $fileFlowPolicyService;
    }

    protected function getAgentDriveStoresService(): AgentDriveStoresService
    {
        /** @var AgentDriveStoresService $agentDriveStoresService */
        $agentDriveStoresService = DDDService::instance()->getService(AgentDriveStoresService::class);
        return $agentDriveStoresService;
    }

    protected function getAgentToolCallImageStoreService(): AgentToolCallImageStoreService
    {
        /** @var AgentToolCallImageStoreService $agentToolCallImageStoreService */
        $agentToolCallImageStoreService = DDDService::instance()->getService(AgentToolCallImageStoreService::class);
        return $agentToolCallImageStoreService;
    }
}
