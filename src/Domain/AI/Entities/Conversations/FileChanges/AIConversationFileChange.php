<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\FileChanges;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Repo\DB\Conversations\FileChanges\DBAIConversationFileChange;
use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistoryTrait;
use DDD\Domain\Base\Entities\Entity;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoad;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsTrait;
use DDD\Domain\Base\Repo\DB\Database\DatabaseColumn;
use DDD\Domain\Base\Repo\DB\Database\DatabaseForeignKey;
use DDD\Domain\Base\Repo\DB\Database\DatabaseIndex;
use DDD\Infrastructure\Validation\Constraints\Choice;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotNull;

/**
 * ONE file operation of ONE tool call: a file a sandbox command, a drive tool or an edit of an external document
 * added, changed, deleted, renamed, or a folder it created. The row carries what the file was before and after
 * (size, sha256), where it lives (the mount), a short unified diff for display ({@see $diffPreview}) and the key of
 * the full diff in the object store ({@see $diffStorageKey}) when one is kept.
 *
 * Append-only and written beside the tool call, never inside it: recording must not fail or slow the call that
 * already changed the file ({@see AIConversationFileChangesService::recordFileChange()} is fail-open). The row belongs
 * to its conversation (ON DELETE CASCADE), is deleted after `AI.fileChanges.retentionDays` by
 * {@see AIConversationFileChangesService::purgeOlderThanDays()} and is read with the conversation's rights. Never loaded
 * into the model context.
 *
 * The version ids of a sandbox change ({@see $driveNodeId}, {@see $driveFileVersionId},
 * {@see $previousDriveFileVersionId}) are unknown while the file sits uncommitted in the workspace; the commit of the
 * working copy fills them in ({@see AIConversationFileChangesService::completeDriveVersionsOfCommittedFile()}).
 *
 * @method static AIConversationFileChangesService getService()
 * @method static DBAIConversationFileChange getRepoClassInstance(string $repoType = null)
 */
// The reads: the changes of a conversation in order (aiConversationId, id), the changes of a set of tool-call rows
// (aiConversationMessageId), the changes of a delegation tree (rootConversationId) and the commit's completion
// (aiConversationId + sha256After).
#[DatabaseIndex(DatabaseIndex::TYPE_INDEX, ['aiConversationId', 'id'])]
#[LazyLoadRepo(LazyLoadRepo::DB, DBAIConversationFileChange::class)]
class AIConversationFileChange extends Entity
{
    use ChangeHistoryTrait, QueryOptionsTrait;

    /** A command, a file write or a file edit in the agent's sandbox workspace. */
    public const string SOURCE_SANDBOX = 'SANDBOX';

    /** A drive tool that wrote, moved, trashed or restored a file of a drive directly. */
    public const string SOURCE_CLOUDDRIVE = 'CLOUDDRIVE';

    /** An edit of a document in a connected external drive (a provider's native document). */
    public const string SOURCE_EXTERNAL_DRIVE = 'EXTERNAL_DRIVE';

    /** A file fetched from the web (a page download, an exported asset of the browser) into a drive. */
    public const string SOURCE_WEB = 'WEB';

    /** @var string[] */
    public const array SOURCES = [self::SOURCE_SANDBOX, self::SOURCE_CLOUDDRIVE, self::SOURCE_EXTERNAL_DRIVE, self::SOURCE_WEB];

    /** The drive of the space (or account) the conversation works for. */
    public const string MOUNT_KIND_OWN_DRIVE = 'OWN_DRIVE';

    /** A drive of another space, mounted into this one under a name ({@see $mountName}, {@see $driveSpaceId}). */
    public const string MOUNT_KIND_SHARED_DRIVE = 'SHARED_DRIVE';

    /** A drive of an external provider reached through a connection. */
    public const string MOUNT_KIND_EXTERNAL_DRIVE = 'EXTERNAL_DRIVE';

    /** A workspace that belongs to no drive: its files live only as long as the workspace. */
    public const string MOUNT_KIND_SCRATCH = 'SCRATCH';

    /** @var string[] */
    public const array MOUNT_KINDS = [
        self::MOUNT_KIND_OWN_DRIVE, self::MOUNT_KIND_SHARED_DRIVE, self::MOUNT_KIND_EXTERNAL_DRIVE, self::MOUNT_KIND_SCRATCH,
    ];

    public const string CHANGE_ADDED = 'ADDED';
    public const string CHANGE_MODIFIED = 'MODIFIED';
    public const string CHANGE_DELETED = 'DELETED';
    public const string CHANGE_RENAMED = 'RENAMED';

    /** A folder that did not exist before: created by a tool, or new to the drive with the first file put into it. */
    public const string CHANGE_DIRECTORY_CREATED = 'DIRECTORY_CREATED';

    /** A file fetched from outside (the web) and stored: {@see $sourceUrl} names where it came from. */
    public const string CHANGE_DOWNLOADED = 'DOWNLOADED';

    /** @var string[] */
    public const array CHANGE_TYPES = [
        self::CHANGE_ADDED, self::CHANGE_MODIFIED, self::CHANGE_DELETED, self::CHANGE_RENAMED, self::CHANGE_DIRECTORY_CREATED,
        self::CHANGE_DOWNLOADED,
    ];

    /** The longest role key kept ({@see $fileRole}). */
    public const int FILE_ROLE_MAX_CHARS = 32;

    /** The change has no text to compare (a folder, a move, a trash) or both sides are identical. */
    public const string DIFF_STATE_NONE = 'NONE';

    /** The whole diff is in {@see $diffPreview}. */
    public const string DIFF_STATE_INLINE = 'INLINE';

    /** {@see $diffPreview} holds the first lines, the whole diff is in the object store ({@see $diffStorageKey}). */
    public const string DIFF_STATE_STORED = 'STORED';

    /** One side is no text: only sizes and hashes are known. */
    public const string DIFF_STATE_BINARY = 'BINARY';

    /** One side is larger than the diff limits: only sizes and hashes are known. */
    public const string DIFF_STATE_TOO_LARGE = 'TOO_LARGE';

    /** The texts could not be read when the call ran (time budget, cap of files per call, bytes gone). */
    public const string DIFF_STATE_UNAVAILABLE = 'UNAVAILABLE';

    /** @var string[] */
    public const array DIFF_STATES = [
        self::DIFF_STATE_NONE, self::DIFF_STATE_INLINE, self::DIFF_STATE_STORED, self::DIFF_STATE_BINARY,
        self::DIFF_STATE_TOO_LARGE, self::DIFF_STATE_UNAVAILABLE,
    ];

    /** @var int|null The conversation whose tool call changed the file (a delegation child keeps its own id here). */
    #[NotNull]
    public ?int $aiConversationId;

    /** @var AIConversation|null The conversation: the owner of the row and the anchor of its read rights. */
    #[DatabaseForeignKey(onDeleteAction: DatabaseForeignKey::ACTION_CASCADE, onUpdateAction: DatabaseForeignKey::ACTION_CASCADE)]
    #[LazyLoad(repoType: LazyLoadRepo::DB, addAsParent: true)]
    public ?AIConversation $aiConversation;

    /** @var int|null The root of the delegation tree the conversation belongs to (its own id for a root). */
    public ?int $rootConversationId;

    /** @var int|null The tool-call row of the call that changed the file. */
    public ?int $aiConversationMessageId;

    /** @var string|null The provider's id of the tool call. */
    #[Length(max: 191)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $toolCallId;

    /** @var string|null The name of the tool that changed the file. */
    #[Length(max: 191)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $toolName;

    /** @var int|null The account that owns the conversation. */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $accountId;

    /** @var int|null The space the conversation works for; null at account level; indexed for reads by space (purges). */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_INDEX)]
    public ?int $agentSpaceId;

    /** @var string|null One of the SOURCE_* constants. */
    #[NotNull]
    #[Choice(choices: self::SOURCES)]
    #[Length(max: 32)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $source;

    /** @var string|null One of the MOUNT_KIND_* constants. */
    #[Choice(choices: self::MOUNT_KINDS)]
    #[Length(max: 32)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $mountKind;

    /** @var string|null The name a shared or external drive is mounted under; null for the own drive. */
    #[Length(max: 191)]
    // a private conversation stores it encoded: TEXT holds the stored form
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $mountName;

    /** @var int|null The space whose drive holds the file, when the drive belongs to a space. */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $driveSpaceId;

    /** @var string|null The path of the file inside its mount, after the change (before it for a deletion). */
    #[NotNull]
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $path;

    /** @var string|null The path before a rename or a move. */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $previousPath;

    /** @var string|null One of the CHANGE_* constants. */
    #[NotNull]
    #[Choice(choices: self::CHANGE_TYPES)]
    #[Length(max: 32)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $changeType;

    /** @var int|null The size in bytes before the change; null for a new file or when unknown. */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_BIGINT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $sizeBefore;

    /** @var int|null The size in bytes after the change; null for a deleted file or when unknown. */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_BIGINT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $sizeAfter;

    /** @var string|null The sha256 of the content before the change. */
    #[Length(max: 64)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $sha256Before;

    /** @var string|null The sha256 of the content after the change (what a later commit of the file is matched by). */
    #[Length(max: 64)]
    public ?string $sha256After;

    /** @var string|null The content type of the file after the change, when known. */
    #[Length(max: 191)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $contentType;

    /** @var bool True when one side of the change is no text. */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public bool $isBinary = false;

    /** @var int|null The lines the change added; null without a diff. */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $linesAdded;

    /** @var int|null The lines the change removed; null without a diff. */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $linesRemoved;

    /** @var string|null One of the DIFF_STATE_* constants. */
    #[NotNull]
    #[Choice(choices: self::DIFF_STATES)]
    #[Length(max: 32)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $diffState = self::DIFF_STATE_NONE;

    /** @var string|null The unified diff, or its first lines when the whole diff is stored ({@see DIFF_STATE_STORED}). */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $diffPreview;

    /** @var string|null The key of the whole diff in the object store; null when only the preview exists. */
    #[Length(max: 255)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $diffStorageKey;

    /** @var int|null The drive node of the file, once it is known. */
    public ?int $driveNodeId;

    /** @var int|null The drive version the change produced. */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $driveFileVersionId;

    /** @var int|null The drive version the change replaced. */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?int $previousDriveFileVersionId;

    /** @var string|null The provider's id of an external document. */
    #[Length(max: 255)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $externalItemId;

    /** @var string|null The provider's revision the change produced. */
    #[Length(max: 255)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $externalRevisionId;

    /** @var string|null The provider's revision the change was applied to. */
    #[Length(max: 255)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $previousExternalRevisionId;

    /**
     * @var string|null Where a downloaded file came from: host and path, never the query string. Null for every other change.
     */
    #[DatabaseColumn(sqlType: DatabaseColumn::SQL_TYPE_TEXT)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $sourceUrl;

    /** @var int|null The background job whose slice stored the file; null for a file the step stored itself. */
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_INDEX)]
    public ?int $agentBackgroundJobId;

    /** @var string|null The browser's role of a downloaded file: `image`, `stylesheet`, `manifest`, `pageText`, `logo` … */
    #[Length(max: self::FILE_ROLE_MAX_CHARS)]
    #[DatabaseIndex(indexType: DatabaseIndex::TYPE_NONE)]
    public ?string $fileRole;

    /** Whether the row has text to show: the whole diff inline, or a preview of a stored one. */
    public function hasDiff(): bool
    {
        return in_array($this->diffState ?? self::DIFF_STATE_NONE, [self::DIFF_STATE_INLINE, self::DIFF_STATE_STORED], true);
    }

    /** Whether the whole diff is longer than {@see $diffPreview} and kept in the object store. */
    public function hasStoredDiff(): bool
    {
        return ($this->diffState ?? null) === self::DIFF_STATE_STORED && ($this->diffStorageKey ?? '') !== '';
    }

    /**
     * The whole diff: the stored one when it exists, else the preview; null without any
     * ({@see AIConversationFileChangesService::readFullDiff()}).
     */
    public function readFullDiff(): ?string
    {
        return self::getService()->readFullDiff($this);
    }
}
