<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\FileChanges\AgentConversationFileState;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * One file of a conversation in the tab "Arbeitsbereich": the recorded
 * change (or, for a file only a call's outcome names, its path and role), the round, step and job it belongs to, its
 * folder, the drive's state for the reader and the marks "shown" (a widget of the conversation shows it) and "posted"
 * (a chat post carried it). Name, size and source are visible to every reader of the conversation;
 * state, preview and download only with the reader's own drive rights ({@see $isVisibleToReader}).
 *
 * @phpstan-consistent-constructor
 */
class AgentInspectConversationFile extends ValueObject
{
    /** The file has a recorded change row */
    public const string ORIGIN_FILE_CHANGE = 'FILE_CHANGE';

    /** The file is named only by a call's outcome (a tool that records no change rows) */
    public const string ORIGIN_OUTCOME = 'OUTCOME';

    #[Choice(choices: [self::ORIGIN_FILE_CHANGE, self::ORIGIN_OUTCOME])]
    public string $origin = self::ORIGIN_FILE_CHANGE;

    /** @var AgentTraceFileChange The file as the trace shows a change (for an outcome file: path, role, size, type) */
    public AgentTraceFileChange $file;

    public ?int $turnNumber = null;

    /** @var string|null The step of the call that stored the file (`m<messageId>.call`) */
    public ?string $stepId = null;

    /** @var string|null The folder of the file (its path without the name) */
    public ?string $folder = null;

    /** @var string|null The drive's state for the reader ({@see AgentConversationFileState}::STATE_*); null when unknown or not visible */
    public ?string $state = null;

    /**
     * @var bool Whether the reader may see state, preview and download: the drive's answer for a drive file; true for
     *      a file the drive gave no answer on (a sandbox file, a mount without a state provider), whose preview runs
     *      through the file-change routes and their own rights
     */
    public bool $isVisibleToReader = true;

    public ?string $refusalReason = null;

    public bool $isShown = false;

    public bool $isPosted = false;

    public function __construct()
    {
        parent::__construct();
        $this->file = new AgentTraceFileChange();
    }
}
