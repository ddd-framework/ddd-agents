<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The settings `AI.fileSources` (`config/app/AI/fileSources.php`): how the agent's drive tools treat files of the
 * application's file sources.
 */
class AgentFileSourceSettings extends ValueObject
{
    public const string CONFIG_KEY = 'AI.fileSources';

    /**
     * @var int The most pictures one viewImages call shows, whatever the configuration says: the executor's flood guard
     *      of pictures in one result ({@see \DDD\Presentation\Mcp\Services\MCPToolExecutorService::MAX_IMAGES_PER_TOOL_CALL_CEILING}, the same
     *      number; a contract test keeps both equal)
     */
    public const int MAX_VIEWED_IMAGES_CEILING = 12;

    /** @var int The pictures one viewImages call shows when the setting `viewImages.maxPerCall` is not set */
    public const int DEFAULT_MAX_VIEWED_IMAGES_PER_CALL = 8;

    /** @var int viewImages shows more pictures than this as one contact sheet when `viewImages.contactSheetAbove` is not set */
    public const int DEFAULT_CONTACT_SHEET_ABOVE = 6;

    /** @var int The most pictures of one contact sheet when `viewImages.maxPerContactSheet` is not set */
    public const int DEFAULT_MAX_PER_CONTACT_SHEET = 36;

    /** @var int The most pictures of one contact sheet, whatever the configuration says */
    public const int MAX_PER_CONTACT_SHEET_CEILING = 64;

    /** @var int The long edge of the PNG an SVG is rasterised to when `viewImages.svgMaxEdgePixels` is not set */
    public const int DEFAULT_SVG_MAX_EDGE_PIXELS = 1024;

    /** @var array<string, string> The tool that finds or lists the files of a source, by source name */
    public array $findToolsBySourceName = [];

    /** @var int The most pictures one viewImages call shows (`viewImages.maxPerCall`) */
    public int $maxViewedImagesPerCall = self::DEFAULT_MAX_VIEWED_IMAGES_PER_CALL;

    /** @var int More pictures than this go on ONE contact sheet (`viewImages.contactSheetAbove`) */
    public int $contactSheetAbove = self::DEFAULT_CONTACT_SHEET_ABOVE;

    /** @var int The most pictures of one contact sheet (`viewImages.maxPerContactSheet`) */
    public int $maxPerContactSheet = self::DEFAULT_MAX_PER_CONTACT_SHEET;

    /** @var int The long edge of the PNG an SVG picture is rasterised to for the model (`viewImages.svgMaxEdgePixels`) */
    public int $svgMaxEdgePixels = self::DEFAULT_SVG_MAX_EDGE_PIXELS;

    /** @var int The largest source picture viewImages renders */
    public int $maxViewedImageSourceBytes = 20_971_520;

    /** @var int The most pixels of a source picture viewImages renders */
    public int $maxViewedImageSourcePixels = 50_000_000;

    /** @var int The most files one AttachedFiles block of an owner's message may carry, whatever the configuration says */
    public const int MAX_ATTACHED_FILES_CEILING = 50;

    /** @var int The most files one AttachedFiles block of an owner's message carries (`attachedFiles.maxFiles`) */
    public int $maxAttachedFiles = 12;

    public static function fromConfigNode(mixed $configNode): AgentFileSourceSettings
    {
        $settings = new static();
        // read per key: a host's fileSources.php without the key keeps the package default
        $settings->maxViewedImagesPerCall = AgentLimitSettings::readInt(AgentLimitSettings::VIEW_IMAGES_MAX_PER_CALL, static::DEFAULT_MAX_VIEWED_IMAGES_PER_CALL, 1, static::MAX_VIEWED_IMAGES_CEILING);
        $settings->contactSheetAbove = AgentLimitSettings::readInt(AgentLimitSettings::VIEW_IMAGES_CONTACT_SHEET_ABOVE, static::DEFAULT_CONTACT_SHEET_ABOVE, 1, static::MAX_VIEWED_IMAGES_CEILING);
        $settings->maxPerContactSheet = AgentLimitSettings::readInt(AgentLimitSettings::VIEW_IMAGES_MAX_PER_CONTACT_SHEET, static::DEFAULT_MAX_PER_CONTACT_SHEET, 2, static::MAX_PER_CONTACT_SHEET_CEILING);
        $settings->svgMaxEdgePixels = AgentLimitSettings::readInt(AgentLimitSettings::VIEW_IMAGES_SVG_MAX_EDGE_PIXELS, static::DEFAULT_SVG_MAX_EDGE_PIXELS, 16, 4096);
        if (!is_array($configNode)) {
            return $settings;
        }
        foreach (is_array($configNode['findTools'] ?? null) ? $configNode['findTools'] : [] as $sourceName => $toolName) {
            if (is_string($sourceName) && is_string($toolName) && $toolName !== '') {
                $settings->findToolsBySourceName[$sourceName] = $toolName;
            }
        }
        $viewImagesNode = is_array($configNode['viewImages'] ?? null) ? $configNode['viewImages'] : [];
        if (is_int($viewImagesNode['maxPerCall'] ?? null)) {
            $settings->maxViewedImagesPerCall = max(1, min(static::MAX_VIEWED_IMAGES_CEILING, $viewImagesNode['maxPerCall']));
        }
        if (is_int($viewImagesNode['maxSourceBytes'] ?? null) && $viewImagesNode['maxSourceBytes'] > 0) {
            $settings->maxViewedImageSourceBytes = $viewImagesNode['maxSourceBytes'];
        }
        if (is_int($viewImagesNode['maxSourcePixels'] ?? null) && $viewImagesNode['maxSourcePixels'] > 0) {
            $settings->maxViewedImageSourcePixels = $viewImagesNode['maxSourcePixels'];
        }
        $attachedFilesNode = is_array($configNode['attachedFiles'] ?? null) ? $configNode['attachedFiles'] : [];
        if (is_int($attachedFilesNode['maxFiles'] ?? null) && $attachedFilesNode['maxFiles'] > 0) {
            $settings->maxAttachedFiles = min(static::MAX_ATTACHED_FILES_CEILING, $attachedFilesNode['maxFiles']);
        }
        return $settings;
    }
}
