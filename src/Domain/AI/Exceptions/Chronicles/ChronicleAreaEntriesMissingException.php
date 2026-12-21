<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Chronicles;

use DDD\Infrastructure\Exceptions\BadRequestException;

/**
 * The OVERALL fact sheet of a period cannot be built because no area entry of that period exists yet: the OVERALL
 * entry is written from the area entries. Normal for an empty chronicle (a first installation); a dry run names it as
 * a notice, not a failure.
 */
class ChronicleAreaEntriesMissingException extends BadRequestException
{
}
