<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One mount's answer to `findFiles`: the hits (paths and references of the call's workspace), the identity of the
 * place (which drive, connection and account), the store's continuation when more hits exist, and the filters it
 * could not apply (named in the answer, never dropped silently).
 */
class AgentDriveFindResult extends ValueObject
{
    public ?AgentDriveMount $agentDriveMount = null;

    public AgentDriveFiles $agentDriveFiles;

    /** @var string The identity card of the place: drive, connection, account, root (an external mount) or the space */
    public string $placeLine = '';

    /** @var string|null Pass it back for the next page of this mount; null when this was the last */
    public ?string $continuation = null;

    /** @var string[] Filter names this store did not apply */
    public array $unappliedFilters = [];

    public function __construct()
    {
        $this->agentDriveFiles = new AgentDriveFiles();
        parent::__construct();
    }
}
