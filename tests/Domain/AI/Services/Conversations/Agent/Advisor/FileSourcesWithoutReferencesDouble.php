<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent\Advisor;

use DDD\Domain\Common\Entities\Files\Sources\FileReference;
use DDD\Domain\Common\Services\Files\FileSourcesService;

/** File sources that know no reference: every argument is a path. */
class FileSourcesWithoutReferencesDouble extends FileSourcesService
{
    public function findFileReference(string $text): ?FileReference
    {
        return null;
    }
}
