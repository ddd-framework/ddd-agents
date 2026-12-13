<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Files\Images;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Libs\Config;

/**
 * The settings of the agent's image tools (`AI.agentImageGeneration`, config/app/AI/agentImageGeneration.php).
 */
class AgentImageGenerationSettings extends ValueObject
{
    /** @var string The config path */
    public const string SETTINGS_PATH = 'AI.agentImageGeneration';

    /** @var string The folder when the config names none */
    public const string DEFAULT_FOLDER_NAME = 'AI images';

    /** @var int The most pixels of an input picture's longest edge (Core renders previews up to 2048) */
    public const int MAX_INPUT_EDGE_PIXELS = 2048;

    /** @var bool The skill is offered (with a configured provider, a file sink and the right) */
    public bool $enabled = true;

    /** @var string The visible folder of the own drive that takes every result */
    public string $folderName = self::DEFAULT_FOLDER_NAME;

    /** @var int Seconds a tool waits for the malware scan of a result */
    public int $scanWaitSeconds = 30;

    /** @var int The longest edge an input picture is sent with */
    public int $inputMaxEdgePixels = self::MAX_INPUT_EDGE_PIXELS;

    /**
     * @var bool Each picture run of a `generateImageSet` wave wakes the model when it ends (false, the default: ONE wake
     *      when the whole set ended; the runs' progress stays on their records and in the chat's sub-agent view)
     */
    public bool $wakesModelPerPictureOfSet = false;

    /**
     * @var bool At a set's end the parent's turn starts with ONE contact sheet of the set's pictures (a platform
     *      `viewImages` row): the model sees them without a call of its own (true, the default)
     */
    public bool $showsContactSheetAtSetEnd = true;

    /**
     * The settings of the live configuration, read per key ({@see Config::getSetting()}: the application's value, else
     * the package default); a missing key keeps its default
     */
    public static function fromConfig(): static
    {
        $agentImageGenerationSettings = new static();
        $agentImageGenerationSettings->enabled = (bool)(Config::getSetting(static::SETTINGS_PATH . '.enabled') ?? true);
        $folderName = trim(trim((string)(Config::getSetting(static::SETTINGS_PATH . '.folderName') ?? '')), '/');
        $agentImageGenerationSettings->folderName = $folderName !== '' ? $folderName : static::DEFAULT_FOLDER_NAME;
        $agentImageGenerationSettings->scanWaitSeconds = max(0, min(60, (int)(Config::getSetting(static::SETTINGS_PATH . '.scanWaitSeconds') ?? 30)));
        $agentImageGenerationSettings->inputMaxEdgePixels = max(256, min(static::MAX_INPUT_EDGE_PIXELS, (int)(Config::getSetting(static::SETTINGS_PATH . '.inputMaxEdgePixels') ?? static::MAX_INPUT_EDGE_PIXELS)));
        $agentImageGenerationSettings->wakesModelPerPictureOfSet = (bool)(Config::getSetting(static::SETTINGS_PATH . '.wakesModelPerPictureOfSet') ?? false);
        $agentImageGenerationSettings->showsContactSheetAtSetEnd = (bool)(Config::getSetting(static::SETTINGS_PATH . '.showsContactSheetAtSetEnd') ?? true);
        return $agentImageGenerationSettings;
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->folderName);
    }
}
