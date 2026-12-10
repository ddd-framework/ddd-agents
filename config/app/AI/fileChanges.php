<?php

declare(strict_types=1);

/**
 * The file changes of tool calls — read by
 * {@see \DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService} and
 * {@see \DDD\Domain\AI\Services\Files\AgentTextDiffService} as `Config::get('AI.fileChanges')`
 * ({@see \DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChangeSettings}). An application replaces
 * this file whole with its own `config/app/AI/fileChanges.php`; a missing key keeps its default.
 *
 * Every file a tool call adds, changes, deletes or renames is recorded as one row (`AIConversationFileChanges`) with a
 * unified diff when both sides are text within the limits. Recording never fails or delays the call beyond the
 * limits below.
 *
 * - `enabled`: false switches the recording off (no row is written).
 * - `textMaxBytesPerSide`, `maxLines`: a side above either has no diff (`TOO_LARGE`).
 * - `previewMaxBytes`: the part of the diff kept on the row, cut at a line end.
 * - `objectStorageName`: the Core object store (`config/app/Common/ObjectStorage.php` + `PLATFORM_STORAGE_<STORE>_*`)
 *   that keeps a diff longer than the preview, key `<objectKeyPrefix><conversation id>/<file change id>.diff`. Null:
 *   only the preview is kept. The stored diffs of a conversation are erased with it.
 * - `maxDiffedFilesPerCall`: a call that changed more files records every one, but compares only this many.
 * - `diffTimeBudgetMilliseconds`: the time one call may spend reading the two sides of its changed files; the files
 *   after it are recorded without a diff (`UNAVAILABLE`).
 * - `retentionDays`: the age in days after which `app:agent:file-changes-purge` deletes a file change and its stored
 *   diff (the trace and the workspace view of an older conversation then name no file changes).
 */
return [
    'enabled' => true,
    'textMaxBytesPerSide' => 400_000,
    'maxLines' => 20_000,
    'previewMaxBytes' => 8_000,
    'objectStorageName' => null,
    'objectKeyPrefix' => 'agent-file-diffs/',
    'maxDiffedFilesPerCall' => 20,
    'diffTimeBudgetMilliseconds' => 1_500,
    'retentionDays' => 180,
];
