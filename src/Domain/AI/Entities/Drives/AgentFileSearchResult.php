<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One `findFiles` search as the file search widget shows it (`FileSearchResults`): the words, where it searched and
 * what it left out (each with its reason), how long it took and when it ran, and the hits with their reasons
 * (rank class, passage, page / slide / sheet / line, marked ranges), one result set per place ({@see $resultSets}:
 * our drive, each connected root), each with its count, "more" and its own continuation. A search stored before the
 * sets (a flat list of hits) still reads: its hits are mapped to sets by each hit's place
 * ({@see withResultSetsOfFlatHits()}). Stored with the call (the result's structured
 * shape); the widget reads it through the conversation route under the VIEWER's rights: a hit the viewer may not open
 * is left out and counted ({@see \DDD\Domain\AI\Services\Drives\AgentFileSearchResultsService}).
 */
class AgentFileSearchResult extends ValueObject
{
    /** @var int The longest passage a stored hit keeps (characters); the store's passages are short already */
    public const int MAX_STORED_PASSAGE_CHARACTERS = 400;

    /** @var int The most bytes the stored search may take as JSON (the call's structured shape holds 64 KB in all) */
    public const int MAX_STORED_BYTES = 30000;

    /** @var string The words searched for (may be empty for a search by filters only) */
    public string $query = '';

    /** The call's arguments: "Search again" runs them fresh */
    public AgentFileSearchArguments $searchArguments;

    /** @var DateTime|null When the search ran (UTC) */
    public ?DateTime $searchedAt = null;

    /** @var int How long it took, in milliseconds */
    public int $durationMilliseconds = 0;

    /**
     * @var string|null Where the time of the call went, `stage;dur=<ms>` joined by `, `
     *     ({@see AgentDriveFindAnswer::$searchTimings}); null for a search stored before 2.27.1
     */
    public ?string $searchTimings = null;

    /** @var int The hits of the search (before the viewer's rights) */
    public int $hitCount = 0;

    /** @var int Weaker hits below the stores' quality cut (not among the hits) */
    public int $belowCutCount = 0;

    /** @var bool More hits exist than the search returned (its limit cut it) */
    public bool $isCut = false;

    /** @var int Hits left out of {@see $hits} to keep the stored search small (the widget says so; "Search again" reads them) */
    public int $hitsOmittedForSize = 0;

    /** The places searched, each with its counts */
    public AgentDriveSearchedPlaces $searchedPlaces;

    /** The places not searched, each with its reason */
    public AgentDriveSkippedPlaces $skippedPlaces;

    /**
     * The hits of every set, set after set. Stored empty since the sets (the hits are in {@see $resultSets}); the
     * widget's read fills it from the sets for readers of the flat list. A search stored before the sets holds its
     * hits here only.
     */
    public AgentDriveFiles $hits;

    /** One result set per place, in order: its heading, hits, count, "more" and continuation (no merged list) */
    public AgentDriveFindResultSets $resultSets;

    /**
     * @var int Hits of the search the viewer may not open: left out of {@see $hits} on the read for the widget; 0 in the
     *      stored search
     */
    public int $hiddenHitCount = 0;

    public function __construct()
    {
        $this->searchArguments = new AgentFileSearchArguments();
        $this->searchedPlaces = new AgentDriveSearchedPlaces();
        $this->skippedPlaces = new AgentDriveSkippedPlaces();
        $this->hits = new AgentDriveFiles();
        $this->resultSets = new AgentDriveFindResultSets();
        parent::__construct();
    }

    /** The search of a merged `findFiles` answer with the call's arguments */
    public static function fromFindAnswer(AgentDriveFindAnswer $agentDriveFindAnswer, AgentFileSearchArguments $agentFileSearchArguments): static
    {
        $agentFileSearchResult = new static();
        $agentFileSearchResult->query = (string)$agentFileSearchArguments->query;
        $agentFileSearchResult->searchArguments = $agentFileSearchArguments;
        $agentFileSearchResult->searchedAt = $agentDriveFindAnswer->searchedAt;
        $agentFileSearchResult->durationMilliseconds = $agentDriveFindAnswer->durationMilliseconds;
        $agentFileSearchResult->searchTimings = $agentDriveFindAnswer->searchTimings;
        $agentFileSearchResult->hitCount = $agentDriveFindAnswer->hitCount;
        $agentFileSearchResult->belowCutCount = $agentDriveFindAnswer->belowCutCount;
        $agentFileSearchResult->isCut = $agentDriveFindAnswer->continuation !== null || $agentDriveFindAnswer->resultSets->hasMore();
        $agentFileSearchResult->searchedPlaces = $agentDriveFindAnswer->searchedPlaces;
        $agentFileSearchResult->skippedPlaces = $agentDriveFindAnswer->skippedPlaces;
        foreach ($agentDriveFindAnswer->resultSets->getElements() as $agentDriveFindResultSet) {
            $storedResultSet = static::buildStoredResultSet($agentDriveFindResultSet);
            $agentFileSearchResult->resultSets->add($storedResultSet);
        }
        if ($agentDriveFindAnswer->resultSets->isEmpty()) {
            // an answer without sets (an override of the merge): the flat list as before
            foreach ($agentDriveFindAnswer->hits->getElements() as $agentDriveFile) {
                $storedHit = static::buildStoredHit($agentDriveFile);
                $agentFileSearchResult->hits->add($storedHit);
            }
        }
        $agentFileSearchResult->fitIntoStoredBytes();
        return $agentFileSearchResult;
    }

    /**
     * The hit as the search keeps it: the passage cut to {@see MAX_STORED_PASSAGE_CHARACTERS}, without the facts the
     * viewer's read answers anew (state, note, open link) and those the widget does not show (description, tags,
     * version, child count), so more hits fit into {@see MAX_STORED_BYTES}.
     */
    public static function buildStoredHit(AgentDriveFile $agentDriveFile): AgentDriveFile
    {
        $storedHit = clone $agentDriveFile;
        if ($storedHit->matchedPassage !== null && mb_strlen($storedHit->matchedPassage) > static::MAX_STORED_PASSAGE_CHARACTERS) {
            $storedHit->matchedPassage = rtrim(mb_substr($storedHit->matchedPassage, 0, static::MAX_STORED_PASSAGE_CHARACTERS - 1)) . '…';
        }
        $storedHit->state = null;
        $storedHit->stateNote = null;
        $storedHit->openLink = null;
        $storedHit->description = null;
        $storedHit->tags = [];
        $storedHit->versionNumber = null;
        $storedHit->childCount = null;
        return $storedHit;
    }

    /** The set as the search keeps it: its hits as {@see buildStoredHit()} keeps them, no lines for the model */
    public static function buildStoredResultSet(AgentDriveFindResultSet $agentDriveFindResultSet): AgentDriveFindResultSet
    {
        $storedResultSet = AgentDriveFindResultSet::ofPlace($agentDriveFindResultSet->placeKey, $agentDriveFindResultSet->name, $agentDriveFindResultSet->mountPath, $agentDriveFindResultSet->storeName, $agentDriveFindResultSet->isConnectedDrive);
        $storedResultSet->placeLine = $agentDriveFindResultSet->placeLine;
        $storedResultSet->status = $agentDriveFindResultSet->status;
        $storedResultSet->hitCount = $agentDriveFindResultSet->hitCount;
        $storedResultSet->belowCutCount = $agentDriveFindResultSet->belowCutCount;
        $storedResultSet->hasMore = $agentDriveFindResultSet->hasMore;
        $storedResultSet->continuation = $agentDriveFindResultSet->continuation;
        $storedResultSet->isCutByDeadline = $agentDriveFindResultSet->isCutByDeadline;
        $storedResultSet->partialReason = $agentDriveFindResultSet->partialReason;
        $storedResultSet->notes = $agentDriveFindResultSet->notes;
        foreach ($agentDriveFindResultSet->hits->getElements() as $agentDriveFile) {
            $storedHit = static::buildStoredHit($agentDriveFile);
            $storedResultSet->hits->add($storedHit);
        }
        return $storedResultSet;
    }

    /**
     * Drops hits until the search fits {@see MAX_STORED_BYTES} as JSON, counting them: the last hit of the largest set
     * each time (every place keeps its best hits), the flat list of an answer without sets from its end
     */
    public function fitIntoStoredBytes(): void
    {
        while ($this->measureBytes() > static::MAX_STORED_BYTES) {
            $largestResultSet = null;
            foreach ($this->resultSets->getElements() as $agentDriveFindResultSet) {
                if ($agentDriveFindResultSet->hits->count() > 0 && ($largestResultSet === null || $agentDriveFindResultSet->hits->count() > $largestResultSet->hits->count())) {
                    $largestResultSet = $agentDriveFindResultSet;
                }
            }
            $droppedFrom = $largestResultSet?->hits ?? $this->hits;
            if ($droppedFrom->isEmpty()) {
                return;
            }
            $elements = $droppedFrom->getElements();
            $lastHit = end($elements);
            $droppedFrom->remove($lastHit);
            if ($largestResultSet !== null) {
                $largestResultSet->hitsOmittedForSize++;
            }
            $this->hitsOmittedForSize++;
        }
    }

    /**
     * The result sets of a search stored before the sets (a flat list of hits): every hit goes to the place it lies in
     * (the searched place whose mount path starts its path, else our drive), in the order of the searched places. A
     * search that has sets is left as it is; the flat list is emptied (the sets hold the hits).
     */
    public function withResultSetsOfFlatHits(): static
    {
        if (!$this->resultSets->isEmpty() || $this->hits->isEmpty()) {
            return $this;
        }
        $resultSetsByPlaceKey = [];
        $placesByPlaceKey = [];
        foreach ($this->searchedPlaces->getElements() as $agentDriveSearchedPlace) {
            $placeKey = $agentDriveSearchedPlace->placeKey !== '' ? $agentDriveSearchedPlace->placeKey : ($agentDriveSearchedPlace->mountPath !== '' ? $agentDriveSearchedPlace->mountPath : AgentDriveFindResultSet::PLACE_KEY_OWN);
            $placesByPlaceKey[$placeKey] ??= $agentDriveSearchedPlace;
        }
        foreach ($this->hits->getElements() as $agentDriveFile) {
            $hitPlaceKey = AgentDriveFindResultSet::PLACE_KEY_OWN;
            foreach ($placesByPlaceKey as $placeKey => $agentDriveSearchedPlace) {
                if ($agentDriveSearchedPlace->mountPath !== '' && str_starts_with($agentDriveFile->path, $agentDriveSearchedPlace->mountPath . '/')) {
                    $hitPlaceKey = (string)$placeKey;
                    break;
                }
            }
            if (!isset($resultSetsByPlaceKey[$hitPlaceKey])) {
                $hitPlace = $placesByPlaceKey[$hitPlaceKey] ?? null;
                $resultSetsByPlaceKey[$hitPlaceKey] = AgentDriveFindResultSet::ofPlace(
                    $hitPlaceKey,
                    $hitPlace?->name ?? 'own drive',
                    $hitPlace?->mountPath ?? '',
                    $hitPlace?->storeName ?? $agentDriveFile->storeName,
                    $hitPlace?->isConnectedDrive ?? false
                );
            }
            $resultSetsByPlaceKey[$hitPlaceKey]->hits->add($agentDriveFile);
            $resultSetsByPlaceKey[$hitPlaceKey]->hitCount++;
        }
        // in the order of the searched places (our drive first where it was searched)
        foreach (array_keys($placesByPlaceKey) as $placeKey) {
            if (isset($resultSetsByPlaceKey[$placeKey])) {
                $this->resultSets->add($resultSetsByPlaceKey[$placeKey]);
                unset($resultSetsByPlaceKey[$placeKey]);
            }
        }
        foreach ($resultSetsByPlaceKey as $remainingResultSet) {
            $this->resultSets->add($remainingResultSet);
        }
        $this->hits = new AgentDriveFiles();
        return $this;
    }

    protected function measureBytes(): int
    {
        return strlen((string)json_encode($this->toObject(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Places a call does not mount (the owner set them "Only for me" in a conversation others read), connected drives
     * the gate refused: added as skipped places with the line the store or the gate wrote.
     *
     * @param string[] $notMountedNotes
     */
    public function addSkippedPlacesOfNotes(array $notMountedNotes, AgentDriveSkippedConnectionDrives $agentDriveSkippedConnectionDrives): void
    {
        foreach ($notMountedNotes as $notMountedNote) {
            $agentDriveSkippedPlace = AgentDriveSkippedPlace::of('', $notMountedNote, AgentDriveSkippedPlace::REASON_KIND_NOT_MOUNTED);
            $this->skippedPlaces->add($agentDriveSkippedPlace);
        }
        foreach ($agentDriveSkippedConnectionDrives->getElements() as $agentDriveSkippedConnectionDrive) {
            $agentDriveSkippedPlace = AgentDriveSkippedPlace::of(
                $agentDriveSkippedConnectionDrive->connectionLabel,
                $agentDriveSkippedConnectionDrive->reason,
                AgentDriveSkippedPlace::REASON_KIND_CONNECTION_REFUSED
            );
            $this->skippedPlaces->add($agentDriveSkippedPlace);
        }
    }
}
