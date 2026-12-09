<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One recorded file change of a tool call as the trace shows it: the projection of
 * {@see AIConversationFileChange} without the key of the stored diff. The diff preview is set at the DEBUG level and
 * by the reads of one file change; the whole diff is a read of its own.
 */
class AgentTraceFileChange extends ValueObject
{
    /** @var int|null The id of the recorded file change */
    public ?int $fileChangeId = null;

    /** @var int|null The conversation whose tool call changed the file */
    public ?int $aiConversationId = null;

    /** @var int|null The tool-call message */
    public ?int $aiConversationMessageId = null;

    /** @var string|null The provider's id of the tool call */
    public ?string $toolCallId = null;

    /** @var string|null The tool that changed the file */
    public ?string $toolName = null;

    /** @var string|null Where the change happened ({@see AIConversationFileChange::SOURCES}) */
    public ?string $source = null;

    /** @var string|null The kind of the mount ({@see AIConversationFileChange::MOUNT_KINDS}) */
    public ?string $mountKind = null;

    /** @var string|null The name of the mount; the application labels it */
    public ?string $mountName = null;

    /** @var int|null The drive space of the mount */
    public ?int $driveSpaceId = null;

    /** @var string|null The path of the file in its mount */
    public ?string $path = null;

    /** @var string|null The path before a rename */
    public ?string $previousPath = null;

    /** @var string|null What happened ({@see AIConversationFileChange::CHANGE_TYPES}) */
    public ?string $changeType = null;

    /** @var int|null Bytes before the change */
    public ?int $sizeBefore = null;

    /** @var int|null Bytes after the change */
    public ?int $sizeAfter = null;

    /** @var string|null The sha256 of the content before the change; null for a new file and where it was not read */
    public ?string $sha256Before = null;

    /** @var string|null The sha256 of the content after the change; null for a deleted file and where it was not read */
    public ?string $sha256After = null;

    /** @var string|null The media type of the file */
    public ?string $contentType = null;

    /** @var bool Whether the file is no text */
    public bool $isBinary = false;

    /** @var int|null Lines added */
    public ?int $linesAdded = null;

    /** @var int|null Lines removed */
    public ?int $linesRemoved = null;

    /** @var string|null Whether a diff exists and where ({@see AIConversationFileChange::DIFF_STATES}) */
    public ?string $diffState = null;

    /** @var bool Whether the whole diff is longer than the preview and read on its own */
    public bool $hasStoredDiff = false;

    /** @var string|null DEBUG and single reads: the start of the diff */
    public ?string $diffPreview = null;

    /** @var int|null The drive node of the file */
    public ?int $driveNodeId = null;

    /** @var int|null The drive version the change created */
    public ?int $driveFileVersionId = null;

    /** @var int|null The drive version before the change */
    public ?int $previousDriveFileVersionId = null;

    /** @var string|null The id of the file at an external provider */
    public ?string $externalItemId = null;

    /** @var string|null The provider's revision after the change */
    public ?string $externalRevisionId = null;

    /** @var string|null The provider's revision before the change */
    public ?string $previousExternalRevisionId = null;

    /** @var DateTime|null When the change was recorded */
    public ?DateTime $changedAt = null;

    /** @var string|null Where a downloaded file came from: host and path */
    public ?string $sourceUrl = null;

    /** @var int|null The background job whose slice stored the file */
    public ?int $agentBackgroundJobId = null;

    /** @var string|null The browser's role of a downloaded file */
    public ?string $fileRole = null;

    /**
     * Removes what only a reader with drive rights on the file may see: the drive node, space and versions (they open
     * preview and download) and the diff preview. Name, path, source and counts stay: the conversation already shows
     * them.
     */
    public function removeDriveFactsBeyondReaderRights(): void
    {
        $this->driveNodeId = null;
        $this->driveSpaceId = null;
        $this->driveFileVersionId = null;
        $this->previousDriveFileVersionId = null;
        $this->diffPreview = null;
        $this->hasStoredDiff = false;
    }

    /**
     * The projection of a recorded file change.
     *
     * @param AIConversationFileChange $fileChange
     * @param string|null $diffPreview the preview to show (already shortened); null leaves it out
     * @return static
     */
    public static function fromFileChange(AIConversationFileChange $fileChange, ?string $diffPreview = null): static
    {
        $agentTraceFileChange = new static();
        $agentTraceFileChange->fileChangeId = $fileChange->id ?? null;
        $agentTraceFileChange->aiConversationId = $fileChange->aiConversationId ?? null;
        $agentTraceFileChange->aiConversationMessageId = $fileChange->aiConversationMessageId ?? null;
        $agentTraceFileChange->toolCallId = $fileChange->toolCallId ?? null;
        $agentTraceFileChange->toolName = $fileChange->toolName ?? null;
        $agentTraceFileChange->source = $fileChange->source ?? null;
        $agentTraceFileChange->mountKind = $fileChange->mountKind ?? null;
        $agentTraceFileChange->mountName = $fileChange->mountName ?? null;
        $agentTraceFileChange->driveSpaceId = $fileChange->driveSpaceId ?? null;
        $agentTraceFileChange->path = $fileChange->path ?? null;
        $agentTraceFileChange->previousPath = $fileChange->previousPath ?? null;
        $agentTraceFileChange->changeType = $fileChange->changeType ?? null;
        $agentTraceFileChange->sizeBefore = $fileChange->sizeBefore ?? null;
        $agentTraceFileChange->sizeAfter = $fileChange->sizeAfter ?? null;
        $agentTraceFileChange->sha256Before = $fileChange->sha256Before ?? null;
        $agentTraceFileChange->sha256After = $fileChange->sha256After ?? null;
        $agentTraceFileChange->contentType = $fileChange->contentType ?? null;
        $agentTraceFileChange->isBinary = (bool)($fileChange->isBinary ?? false);
        $agentTraceFileChange->linesAdded = $fileChange->linesAdded ?? null;
        $agentTraceFileChange->linesRemoved = $fileChange->linesRemoved ?? null;
        $agentTraceFileChange->diffState = $fileChange->diffState ?? null;
        $agentTraceFileChange->hasStoredDiff = $fileChange->hasStoredDiff();
        $agentTraceFileChange->diffPreview = $diffPreview;
        $agentTraceFileChange->driveNodeId = $fileChange->driveNodeId ?? null;
        $agentTraceFileChange->driveFileVersionId = $fileChange->driveFileVersionId ?? null;
        $agentTraceFileChange->previousDriveFileVersionId = $fileChange->previousDriveFileVersionId ?? null;
        $agentTraceFileChange->externalItemId = $fileChange->externalItemId ?? null;
        $agentTraceFileChange->externalRevisionId = $fileChange->externalRevisionId ?? null;
        $agentTraceFileChange->previousExternalRevisionId = $fileChange->previousExternalRevisionId ?? null;
        $agentTraceFileChange->changedAt = $fileChange->getCreatedTime();
        $agentTraceFileChange->sourceUrl = $fileChange->sourceUrl ?? null;
        $agentTraceFileChange->agentBackgroundJobId = $fileChange->agentBackgroundJobId ?? null;
        $agentTraceFileChange->fileRole = $fileChange->fileRole ?? null;
        return $agentTraceFileChange;
    }
}
