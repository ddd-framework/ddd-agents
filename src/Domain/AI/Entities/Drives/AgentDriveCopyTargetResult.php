<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * What a `copyFiles` call with several targets did for ONE target: copied (files and empty folders made, some may be
 * refused), nothing copied, refused as a whole (an unknown or read-only target, too deep a folder), waiting for the
 * owner's yes, or failed. One target never stops the others.
 */
class AgentDriveCopyTargetResult extends ValueObject
{
    /** The target's files were copied (some may be refused, see `refusedLines`) */
    public const string STATUS_COPIED = 'COPIED';

    /** Nothing was copied into the target (every file refused, or nothing to copy) */
    public const string STATUS_NOTHING_COPIED = 'NOTHING_COPIED';

    /** The target was refused as a whole before anything was copied (see `note`) */
    public const string STATUS_REFUSED = 'REFUSED';

    /** The target needs the owner's yes and was not copied in this call (see `note`) */
    public const string STATUS_WAITING_FOR_OWNER = 'WAITING_FOR_OWNER';

    /** Copying into the target failed with an internal error (it was reported) */
    public const string STATUS_FAILED = 'FAILED';

    /** @var string The target is copied by a background job the call started; its result follows as a notification */
    public const string STATUS_IN_BACKGROUND = 'IN_BACKGROUND';

    public const array STATUSES = [self::STATUS_COPIED, self::STATUS_NOTHING_COPIED, self::STATUS_REFUSED, self::STATUS_WAITING_FOR_OWNER, self::STATUS_FAILED, self::STATUS_IN_BACKGROUND];

    /** @var string The target as the call named it (`to`) */
    public string $to = '';

    /** @var string|null The target folder's workspace path, when it was resolved */
    public ?string $targetPath = null;

    #[Choice(choices: self::STATUSES)]
    public string $status = self::STATUS_NOTHING_COPIED;

    /** @var int The files copied into the target */
    public int $copiedCount = 0;

    /** @var AgentDriveFiles|null The copied files */
    public ?AgentDriveFiles $files = null;

    /** @var string[] Files and folders that were not copied, with the reason */
    public array $refusedLines = [];

    /** @var string What happened for this target, for the model */
    public string $note = '';

    public static function forOrder(AgentDriveCopyOrder $agentDriveCopyOrder, string $status, string $note): static
    {
        $agentDriveCopyTargetResult = new static();
        $agentDriveCopyTargetResult->to = $agentDriveCopyOrder->to;
        $agentDriveCopyTargetResult->status = $status;
        $agentDriveCopyTargetResult->note = $note;
        return $agentDriveCopyTargetResult;
    }

    /** The target's lines for the model: the target, its status and note, its files and its refused entries */
    public function toLlmMarkdown(): string
    {
        $markdownLines = [sprintf('→ %s [%s]: %s', $this->targetPath ?? $this->to, $this->status, $this->note)];
        if ($this->files !== null && $this->files->count() > 0) {
            $markdownLines[] = $this->files->toLlmMarkdown();
        }
        foreach ($this->refusedLines as $refusedLine) {
            $markdownLines[] = 'not saved: ' . $refusedLine;
        }
        return implode("\n", $markdownLines);
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic((string)spl_object_id($this));
    }
}
