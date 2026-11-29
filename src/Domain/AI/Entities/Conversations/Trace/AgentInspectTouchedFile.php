<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One file a conversation touched, with the history of its changes, oldest first.
 */
class AgentInspectTouchedFile extends ValueObject
{
    /** @var string The path of the file in its mount (the newest path of a renamed file) */
    public string $path = '';

    /** @var int Changes of the file */
    public int $changeCount = 0;

    /** @var string|null The kind of the newest change */
    public ?string $lastChangeType = null;

    /** @var int Lines added over all changes */
    public int $linesAdded = 0;

    /** @var int Lines removed over all changes */
    public int $linesRemoved = 0;

    /** @var AgentTraceFileChanges The changes of the file, oldest first */
    public AgentTraceFileChanges $history;

    public function __construct()
    {
        parent::__construct();
        $this->history = new AgentTraceFileChanges();
    }
}
