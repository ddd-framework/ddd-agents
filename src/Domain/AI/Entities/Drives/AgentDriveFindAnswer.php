<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/** The merged answer of `findFiles` over the mounts of a call ({@see \DDD\Domain\AI\Services\Drives\AgentDriveFindService}) */
class AgentDriveFindAnswer extends ValueObject
{
    /** @var string[] Per place its identity line (`## …`) and its hits, one line each */
    public array $lines = [];

    /** @var int The hits of every place */
    public int $hitCount = 0;

    /**
     * @var string|null The continuation of the answer's ONE place when it has more; null when the answer has several
     *     places (each set carries its own continuation: {@see $resultSets}) or none has more
     */
    public ?string $continuation = null;

    /** One result set per place (our drive, each connected root), in order; no merged list across them */
    public AgentDriveFindResultSets $resultSets;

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

    /** The places searched, each with its hits and weaker hits below the cut (the file search widget's head) */
    public AgentDriveSearchedPlaces $searchedPlaces;

    /** The places not searched, each with its reason (also the places the call does not mount) */
    public AgentDriveSkippedPlaces $skippedPlaces;

    /** @var int Weaker hits below the stores' quality cut over every place (not in the answer) */
    public int $belowCutCount = 0;

    /** @var int How long the search over every place took, in milliseconds */
    public int $durationMilliseconds = 0;

    /** @var DateTime|null When the search ran (UTC): the widget's "as of" */
    public ?DateTime $searchedAt = null;

    /**
     * @var string|null Where the time of the call went, `stage;dur=<ms>` joined by `, ` in the order the stages ran
     *     (`mounts`, `places`, `search` and its own stages, which add up to it: `search-continuation`, `search-prepare`,
     *     `search-send`, `search-inProcess`, `search-wait`, `search-answers`, `search-complete`, `search-merge`,
     *     `search-shortContinuations`; the stores' stages per searched mount `search-place<n>-…` as details inside them;
     *     then `actionLines`, `skippedDrives`, `fileSearch`, `total`): kept with the call ({@see AgentFileSearchResult::$searchTimings}) and logged with the setting
     *     `AI.drives.findFiles.logTimings`
     */
    public ?string $searchTimings = null;

    /**
     * Adds a stage to {@see $searchTimings}: its milliseconds since `$startedAtHr` (an `hrtime(true)` value); answers
     * the `hrtime(true)` of now, the start of the next stage
     */
    public function addSearchTiming(string $stageName, int $startedAtHr): int
    {
        $nowHr = hrtime(true);
        $this->addSearchTimingMilliseconds($stageName, (int)round(($nowHr - $startedAtHr) / 1_000_000));
        return $nowHr;
    }

    /** Adds a stage of known milliseconds to {@see $searchTimings} */
    public function addSearchTimingMilliseconds(string $stageName, int $milliseconds): void
    {
        $searchTiming = $stageName . ';dur=' . max(0, $milliseconds);
        $this->searchTimings = $this->searchTimings !== null && $this->searchTimings !== '' ? $this->searchTimings . ', ' . $searchTiming : $searchTiming;
    }

    /** Adds the stages a store measured (`stage;dur=<ms>, …`), each prefixed with `$prefix` */
    public function addStoreSearchTimings(string $prefix, ?string $storeSearchTimings): void
    {
        foreach (array_filter(array_map('trim', explode(',', (string)$storeSearchTimings))) as $storeSearchTiming) {
            $this->searchTimings = $this->searchTimings !== null && $this->searchTimings !== '' ? $this->searchTimings . ', ' . $prefix . $storeSearchTiming : $prefix . $storeSearchTiming;
        }
    }

    public function __construct()
    {
        $this->hits = new AgentDriveFiles();
        $this->placeLines = new AgentDrivePlaceLines();
        $this->searchedPlaces = new AgentDriveSearchedPlaces();
        $this->skippedPlaces = new AgentDriveSkippedPlaces();
        $this->resultSets = new AgentDriveFindResultSets();
        parent::__construct();
    }
}
