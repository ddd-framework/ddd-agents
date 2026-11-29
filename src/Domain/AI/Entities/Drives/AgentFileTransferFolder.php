<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/** One target folder of a planned transfer and the sources that land in it (one store call) */
class AgentFileTransferFolder extends ValueObject
{
    /** @var string The folder inside the target mount */
    public string $targetFolderPath = '';

    public AgentDrivePaths $sourcePaths;

    public function __construct()
    {
        $this->sourcePaths = new AgentDrivePaths();
    }

    public function uniqueKey(): string
    {
        return self::uniqueKeyStatic($this->targetFolderPath);
    }
}
