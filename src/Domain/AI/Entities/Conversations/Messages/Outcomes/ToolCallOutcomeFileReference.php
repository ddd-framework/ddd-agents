<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages\Outcomes;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One file a tool call stored, changed or posted ({@see ToolCallOutcome::$fileReferences}): its path in the mount, the
 * mount's name for a shared or external drive, the drive node when known, its role (the browser's `image`,
 * `stylesheet`, `manifest`, `pageText`; a chat post's `posted`), size and type. The file's scan state is never stored
 * here: the drive owns it and the view reads it at display time.
 *
 * @phpstan-consistent-constructor
 */
class ToolCallOutcomeFileReference extends ValueObject
{
    public const int PATH_MAX_CHARS = 512;

    public string $path = '';

    public ?string $mountName = null;

    public ?int $driveNodeId = null;

    /** A key: `image`, `stylesheet`, `manifest`, `pageText`, `logo`, `posted` */
    public ?string $role = null;

    public ?int $sizeBytes = null;

    public ?string $contentType = null;

    /** Removes the drive node, which only a reader with drive rights on the file may see (it opens preview and download) */
    public function removeDriveFactsBeyondReaderRights(): void
    {
        $this->driveNodeId = null;
    }

    public static function of(string $path, ?string $role = null, ?int $sizeBytes = null, ?string $contentType = null, ?int $driveNodeId = null, ?string $mountName = null): static
    {
        $toolCallOutcomeFileReference = new static();
        $toolCallOutcomeFileReference->path = (string)ToolCallOutcomeText::shorten($path, self::PATH_MAX_CHARS);
        $toolCallOutcomeFileReference->role = ToolCallOutcomeText::normalizeKey($role);
        $toolCallOutcomeFileReference->sizeBytes = $sizeBytes;
        $toolCallOutcomeFileReference->contentType = ToolCallOutcomeText::shorten($contentType, 100);
        $toolCallOutcomeFileReference->driveNodeId = $driveNodeId;
        $toolCallOutcomeFileReference->mountName = ToolCallOutcomeText::shorten($mountName);
        return $toolCallOutcomeFileReference;
    }
}
