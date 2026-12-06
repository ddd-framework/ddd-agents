<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/** The merged answer of `findFiles` over the mounts of a call ({@see \DDD\Domain\AI\Services\Drives\AgentDriveFindService}) */
class AgentDriveFindAnswer extends ValueObject
{
    /** @var string[] Per place its identity line (`## …`) and its hits, one line each */
    public array $lines = [];

    /** @var int The hits of every place */
    public int $hitCount = 0;

    /** @var string|null The continuation over every place that has more (opaque) */
    public ?string $continuation = null;

    /**
     * @var string[] The platform's own guidance for the model (what to do with these hits, what to do on none). Static
     *      texts without file names: they travel as the platform note, outside the screened result.
     */
    public array $guidanceLines = [];

    /** @var string[] What the answer leaves out: the cut, places without a search, filters not applied, refusals */
    public array $notes = [];

    /** The identity line of every searched mounted place that gave one, also without hits */
    public AgentDrivePlaceLines $placeLines;

    /** The hits in the order of the lines (for what the tool adds to act in one round) */
    public AgentDriveFiles $hits;

    public function __construct()
    {
        $this->hits = new AgentDriveFiles();
        $this->placeLines = new AgentDrivePlaceLines();
    }
}
