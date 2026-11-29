<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/** One file of a transfer: the source and the folder (in the target mount) it lands in, the folder structure kept */
class AgentFileTransferPart extends ValueObject
{
    public ?AgentDrivePath $sourcePath = null;

    /** @var string The target folder inside the target mount: the `to` folder, plus the subfolders below an expanded folder */
    public string $targetFolderPath = '';
}
