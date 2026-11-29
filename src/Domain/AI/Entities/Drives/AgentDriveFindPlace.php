<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/** A word of a findFiles query that names exactly one mounted space: the query without it and that mount as `in` */
class AgentDriveFindPlace extends ValueObject
{
    /** @var string The query without the place word */
    public string $query = '';

    /** @var string The mount the word names, as an `in` argument (`drivespaces/<name>`) */
    public string $inArgument = '';
}
