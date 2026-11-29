<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The files a conversation touched in one mount (its own drive, a shared drive, an external drive, the scratch area).
 */
class AgentInspectTouchedMount extends ValueObject
{
    /** @var string|null The kind of the mount */
    public ?string $mountKind = null;

    /** @var string|null The name of the mount; the application labels it */
    public ?string $mountName = null;

    /** @var int|null The drive space of the mount */
    public ?int $driveSpaceId = null;

    /** @var AgentInspectTouchedFiles The touched files, by path */
    public AgentInspectTouchedFiles $files;

    public function __construct()
    {
        parent::__construct();
        $this->files = new AgentInspectTouchedFiles();
    }
}
