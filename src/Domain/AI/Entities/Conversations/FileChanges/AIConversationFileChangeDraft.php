<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Traits\Serializer\Attributes\HideProperty;

/**
 * What a recorder knows about ONE file operation of a tool call: the descriptive fields of
 * {@see AIConversationFileChange} plus, when it holds them, the two texts to compare. The conversation, the tool-call
 * row, the account and the space are NOT part of it: {@see \DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService::recordFileChange()}
 * takes them from the call's provenance.
 *
 * The texts are transient: they are compared once and never stored. A draft that names a {@see $diffState} of its own
 * (the recorder already knows there is nothing to compare, or could not read the bytes) keeps it; otherwise the
 * service derives the state from the texts.
 */
class AIConversationFileChangeDraft extends ValueObject
{
    /** @var string One of the AIConversationFileChange::SOURCE_* constants. */
    public string $source = AIConversationFileChange::SOURCE_SANDBOX;

    /** @var string|null One of the AIConversationFileChange::MOUNT_KIND_* constants. */
    public ?string $mountKind = null;

    /** @var string|null The name a shared or external drive is mounted under. */
    public ?string $mountName = null;

    /** @var int|null The space whose drive holds the file. */
    public ?int $driveSpaceId = null;

    /** @var string The path of the file inside its mount, after the change (before it for a deletion). */
    public string $path = '';

    /** @var string|null The path before a rename or a move. */
    public ?string $previousPath = null;

    /** @var string One of the AIConversationFileChange::CHANGE_* constants. */
    public string $changeType = AIConversationFileChange::CHANGE_MODIFIED;

    /** @var int|null The size in bytes before the change. */
    public ?int $sizeBefore = null;

    /** @var int|null The size in bytes after the change. */
    public ?int $sizeAfter = null;

    /** @var string|null The sha256 of the content before the change. */
    public ?string $sha256Before = null;

    /** @var string|null The sha256 of the content after the change. */
    public ?string $sha256After = null;

    /** @var string|null The content type of the file after the change. */
    public ?string $contentType = null;

    /** @var bool|null Whether one side is no text; null = derived from the texts. */
    public ?bool $isBinary = null;

    /** @var int|null The lines added, when the recorder counted them itself; null = derived from the texts. */
    public ?int $linesAdded = null;

    /** @var int|null The lines removed, when the recorder counted them itself; null = derived from the texts. */
    public ?int $linesRemoved = null;

    /**
     * @var string|null One of the AIConversationFileChange::DIFF_STATE_* constants the recorder decided itself
     * (BINARY, TOO_LARGE, UNAVAILABLE, NONE); null = derived from the texts.
     */
    public ?string $diffState = null;

    /** @var int|null The drive node of the file. */
    public ?int $driveNodeId = null;

    /** @var int|null The drive version the change produced. */
    public ?int $driveFileVersionId = null;

    /** @var int|null The drive version the change replaced. */
    public ?int $previousDriveFileVersionId = null;

    /** @var string|null The provider's id of an external document. */
    public ?string $externalItemId = null;

    /** @var string|null The provider's revision the change produced. */
    public ?string $externalRevisionId = null;

    /** @var string|null The provider's revision the change was applied to. */
    public ?string $previousExternalRevisionId = null;

    /** @var string|null Where a downloaded file came from (host and path, shortened when the row is built) */
    public ?string $sourceUrl = null;

    /** @var int|null The background job whose slice stored the file */
    public ?int $agentBackgroundJobId = null;

    /** @var string|null The browser's role of a downloaded file */
    public ?string $fileRole = null;

    /** @var string|null The text before the change (transient, never persisted); '' for a file that did not exist. */
    #[HideProperty]
    public ?string $textBefore = null;

    /** @var string|null The text after the change (transient, never persisted); '' for a file that is gone. */
    #[HideProperty]
    public ?string $textAfter = null;

    /**
     * A draft of one change with the fields every recorder knows.
     *
     * @param string $source one of the AIConversationFileChange::SOURCE_* constants
     * @param string $changeType one of the AIConversationFileChange::CHANGE_* constants
     * @param string $path the path inside the mount
     * @param string|null $mountKind one of the AIConversationFileChange::MOUNT_KIND_* constants
     * @return static
     */
    public static function forChange(string $source, string $changeType, string $path, ?string $mountKind = null): static
    {
        $fileChangeDraft = new static();
        $fileChangeDraft->source = $source;
        $fileChangeDraft->changeType = $changeType;
        $fileChangeDraft->path = $path;
        $fileChangeDraft->mountKind = $mountKind;
        return $fileChangeDraft;
    }

    /** Whether the recorder handed over both texts, so a diff can be computed. */
    public function hasBothTexts(): bool
    {
        return $this->textBefore !== null && $this->textAfter !== null;
    }
}
