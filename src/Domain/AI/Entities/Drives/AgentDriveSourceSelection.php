<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The `sources` and `spaces` of a `findFiles` call as the search reads them after
 * {@see \DDD\Domain\AI\Services\Drives\AgentDriveFindService::normalizeSourceArguments()}: context suffixes and quotes
 * stripped, a space of ours moved from `sources` to `spaces`, a list of every mounted place turned into `all`.
 */
class AgentDriveSourceSelection extends ValueObject
{
    /** @var string[] `own`, `all` and connected drives by path (`drivespaces/<name>`); an entry that names nothing mounted stays as given */
    public array $sources = [];

    /** @var string[] Spaces of ours: `own` (the own drive) or `drivespaces/<name>`; an entry that names nothing mounted stays as given */
    public array $spaces = [];

    /** The arguments as a `findFiles` call takes them (`sources` / `spaces` left out when empty) */
    public function toToolArguments(): array
    {
        return array_filter(['sources' => $this->sources, 'spaces' => $this->spaces], static fn (array $places): bool => $places !== []);
    }
}
