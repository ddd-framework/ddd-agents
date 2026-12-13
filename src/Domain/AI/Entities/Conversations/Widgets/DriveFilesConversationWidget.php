<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;

/**
 * The file card: files of a drive store shown in the chat (name, type, size, date, open and download). The block
 * carries only the store and the file references (`drive/<id>`); the component hydrates them through the store's
 * reads under the viewer's rights ({@see \DDD\Domain\AI\Services\Drives\AgentDriveStoresService::findFileCards()}),
 * so a card never holds a URL and a viewer without the right sees no file. Written by `showFiles`.
 */
class DriveFilesConversationWidget extends ConversationWidget
{
    public const string WIDGET_TYPE = 'DriveFiles';

    public const string SUMMARY = 'Files of the drive in a file widget in the chat (name, type, size, date; open and download for people with the right).';

    public const string WHEN_TO_USE = 'The owner should open or download files you made or found: call showFiles with their paths; never paste a link or the content instead.';

    public const string OWNER_CONTROL = 'open and download per file';

    public const bool READS_WIDGET_SELF_HYDRATION_KEY = true;

    /**
     * @var int The most files of one card whatever the setting says (the web renderer reads as many); `showFiles` takes
     *      the host setting `AI.drives.showFiles.maxFilesPerCard` (default {@see DEFAULT_MAX_FILES_PER_CARD}) below it
     */
    public const int MAX_FILES = 100;

    /** @var int The files of one `showFiles` card when the setting is not set */
    public const int DEFAULT_MAX_FILES_PER_CARD = 50;

    /** The files one `showFiles` card takes: the setting `AI.drives.showFiles.maxFilesPerCard`, at most {@see MAX_FILES} */
    public static function getMaxFilesPerCard(): int
    {
        return AgentLimitSettings::readInt(AgentLimitSettings::SHOW_FILES_MAX_FILES_PER_CARD, static::DEFAULT_MAX_FILES_PER_CARD, 1, static::MAX_FILES);
    }

    /** @var string The drive store that holds the files */
    public string $store = '';

    /** @var string[] The file references, e.g. `drive/812`, at most {@see MAX_FILES} */
    public array $references = [];

    /** @var string|null A headline above the files (at most 160 characters) */
    public ?string $title = null;

    protected function getWidgetFields(): array
    {
        return static::withoutNullWidgetFields([
            'store' => $this->store,
            'references' => array_values(array_slice($this->references, 0, self::MAX_FILES)),
            'title' => $this->title,
        ]);
    }
}
