<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The sandbox view of one conversation from what is stored: its shell commands and file changes in time order, and the
 * touched files grouped by mount with the history of each. The live events of a sandbox session and its resource
 * figures are no part of it: the sandbox's own administration serves them while the session exists.
 */
class AgentInspectSandboxChronicle extends ValueObject
{
    /** @var int|null The conversation */
    public ?int $aiConversationId = null;

    /** @var AgentInspectSandboxChronicleEntries Commands and file changes, oldest first */
    public AgentInspectSandboxChronicleEntries $entries;

    /** @var AgentInspectTouchedMounts The touched files by mount */
    public AgentInspectTouchedMounts $mounts;

    /** @var int Shell commands */
    public int $commandCount = 0;

    /** @var int File changes */
    public int $fileChangeCount = 0;

    /** @var int Lines added over all file changes */
    public int $linesAdded = 0;

    /** @var int Lines removed over all file changes */
    public int $linesRemoved = 0;

    public function __construct()
    {
        parent::__construct();
        $this->entries = new AgentInspectSandboxChronicleEntries();
        $this->mounts = new AgentInspectTouchedMounts();
    }
}
