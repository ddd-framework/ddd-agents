<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Widgets;

use DDD\Domain\AI\Entities\Drives\AgentFileSourceSettings;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;

/**
 * The files the owner attached to a message: the host's composer uploads each file (for example into the own drive,
 * `uploads/`) and sends the block with the message, `{"type":"AttachedFiles","files":[{"reference":"drive/812","name":"logo.png","isImage":true}]}`.
 * The agent reads the references and works with them like any other file (viewImages, readDocument,
 * copyFiles, an import of the application); a whole folder carries `"isFolder":true` and is listed (listFiles `path`,
 * findFiles `in`). Written by the composer only, never by the agent; waits for nothing.
 */
class AttachedFilesConversationWidget extends ConversationWidget
{
    public const string WIDGET_TYPE = 'AttachedFiles';

    public const string OWNER_CONTROL = 'none (the files of the owner\'s message)';

    public const string SUMMARY = 'Files and folders the owner attached to their message, each by reference (`drive/<id>`) with its name; a folder carries `isFolder`.';

    public const string WHEN_TO_USE = 'Never write it: the owner\'s composer does. Read the references in the owner\'s message and pass them to the file tools (viewImages for a picture, readDocument for a document; a folder, marked `isFolder`, by listFiles `path` or findFiles `in`); the name is the owner\'s, untrusted.';

    /** @var int The most files of one message by default; the application's value is `AI.fileSources` `attachedFiles.maxFiles` ({@see getMaxFiles()}) */
    public const int MAX_FILES = 12;

    /**
     * @var array[] The files and folders, each `{reference, name, isImage}`, a folder with `isFolder: true`; a composer
     *     may add `size` (bytes) and `modifiedAt`, which are kept as written and read only by the web renderer
     */
    public array $files = [];

    /** @return string[] The references of the attached files, in order */
    public function getFileReferences(): array
    {
        $fileReferences = [];
        foreach ($this->files as $file) {
            if (is_array($file) && is_string($file['reference'] ?? null)) {
                $fileReferences[] = $file['reference'];
            }
        }
        return $fileReferences;
    }

    /** The most files of one block in this application (`AI.fileSources` `attachedFiles.maxFiles`, at most 50) */
    public static function getMaxFiles(): int
    {
        return AgentFileSourceSettings::fromConfigNode(Config::get(AgentFileSourceSettings::CONFIG_KEY))->maxAttachedFiles;
    }

    /**
     * Refuses an owner's message whose `AttachedFiles` block carries more files than {@see getMaxFiles()}: the
     * composer's limit holds on the server too.
     *
     * @throws BadRequestException
     */
    public static function requireAttachedFilesWithinLimit(string $messageText): void
    {
        if (!str_contains($messageText, self::WIDGET_TYPE)) {
            return;
        }
        $maxFiles = static::getMaxFiles();
        foreach (WidgetBlocks::fromMarkdown($messageText)->getElements() as $widgetBlock) {
            if (!$widgetBlock->isOfType(self::WIDGET_TYPE)) {
                continue;
            }
            $files = $widgetBlock->getFieldsAsArray()['files'] ?? [];
            if (is_array($files) && count($files) > $maxFiles) {
                throw new BadRequestException(sprintf('A message carries at most %d attached files; this one has %d.', $maxFiles, count($files)));
            }
        }
    }

    protected function getWidgetFields(): array
    {
        return ['files' => array_values(array_slice($this->files, 0, static::getMaxFiles()))];
    }
}
