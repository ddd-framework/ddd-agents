<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The settings of the file-change recording (`AI.fileChanges`): the limits of the diff, where a long diff is kept and
 * what one tool call may spend on reading the sides of its changed files. A missing or malformed key keeps its
 * default.
 */
class AIConversationFileChangeSettings extends ValueObject
{
    public const int DEFAULT_TEXT_MAX_BYTES_PER_SIDE = 400_000;
    public const int DEFAULT_MAX_LINES = 20_000;
    public const int DEFAULT_PREVIEW_MAX_BYTES = 8_000;
    public const string DEFAULT_OBJECT_KEY_PREFIX = 'agent-file-diffs/';
    public const int DEFAULT_MAX_DIFFED_FILES_PER_CALL = 20;
    public const int DEFAULT_DIFF_TIME_BUDGET_MILLISECONDS = 1_500;
    public const int DEFAULT_RETENTION_DAYS = 180;

    /** @var bool False: no file change is recorded. */
    public bool $enabled = true;

    /** @var int A side longer than this has no diff. */
    public int $textMaxBytesPerSide = self::DEFAULT_TEXT_MAX_BYTES_PER_SIDE;

    /** @var int A side with more lines than this has no diff. */
    public int $maxLines = self::DEFAULT_MAX_LINES;

    /** @var int The bytes of a diff kept on the row. */
    public int $previewMaxBytes = self::DEFAULT_PREVIEW_MAX_BYTES;

    /** @var string|null The object store of the diffs longer than the preview; null = the preview only. */
    public ?string $objectStorageName = null;

    /** @var string The key prefix of the stored diffs. */
    public string $objectKeyPrefix = self::DEFAULT_OBJECT_KEY_PREFIX;

    /** @var int The files of one call whose sides are read and compared. */
    public int $maxDiffedFilesPerCall = self::DEFAULT_MAX_DIFFED_FILES_PER_CALL;

    /** @var int The time one call may spend reading the sides of its changed files, in milliseconds. */
    public int $diffTimeBudgetMilliseconds = self::DEFAULT_DIFF_TIME_BUDGET_MILLISECONDS;

    /** @var int The days a file change is kept before the retention purge (`app:agent:file-changes-purge`) deletes it. */
    public int $retentionDays = self::DEFAULT_RETENTION_DAYS;

    /**
     * The settings of a configuration node (anything but an array = the defaults).
     *
     * @param mixed $configNode
     * @return static
     */
    public static function fromConfigNode(mixed $configNode): static
    {
        $settings = new static();
        if (!is_array($configNode)) {
            return $settings;
        }
        if (is_bool($configNode['enabled'] ?? null)) {
            $settings->enabled = $configNode['enabled'];
        }
        foreach (['textMaxBytesPerSide', 'maxLines', 'previewMaxBytes', 'maxDiffedFilesPerCall', 'diffTimeBudgetMilliseconds'] as $integerKey) {
            if (is_int($configNode[$integerKey] ?? null) && $configNode[$integerKey] >= 0) {
                $settings->$integerKey = $configNode[$integerKey];
            }
        }
        if (is_int($configNode['retentionDays'] ?? null) && $configNode['retentionDays'] >= 1) {
            $settings->retentionDays = $configNode['retentionDays'];
        }
        if (is_string($configNode['objectStorageName'] ?? null) && $configNode['objectStorageName'] !== '') {
            $settings->objectStorageName = $configNode['objectStorageName'];
        }
        if (is_string($configNode['objectKeyPrefix'] ?? null) && $configNode['objectKeyPrefix'] !== '') {
            $settings->objectKeyPrefix = rtrim($configNode['objectKeyPrefix'], '/') . '/';
        }
        return $settings;
    }

    /** Whether a text of this many bytes is within the diff limit of one side. */
    public function isWithinTextByteLimit(?int $sizeInBytes): bool
    {
        return $sizeInBytes !== null && $sizeInBytes <= $this->textMaxBytesPerSide;
    }
}
