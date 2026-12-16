<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The hits of ONE place of a `findFiles` call: our drive (every space of ours, searched with one request) or one
 * connected root. Places are independent of each other: every place has its own heading, hits, count, "more" and
 * continuation; a continuation pages this place alone, never another one ({@see \DDD\Domain\AI\Services\Drives\AgentDriveFindService}).
 * The same shape is stored with the call for the file search widget ({@see AgentFileSearchResult::$resultSets}).
 */
class AgentDriveFindResultSet extends ValueObject
{
    /** @var string The place key of our drive: the own drive and every space of ours as one place */
    public const string PLACE_KEY_OWN = 'own';

    /** @var string The place was searched (its hits, possibly none) */
    public const string STATUS_SEARCHED = 'SEARCHED';

    /** @var string The place did not answer within the deadline: no hits, its continuation searches it again */
    public const string STATUS_TIMED_OUT = 'TIMED_OUT';

    /** @var string `own` for our drive, else the mount path of the connected root (`drivespaces/<name>`) */
    public string $placeKey = self::PLACE_KEY_OWN;

    /** @var string The place as people read it (the heading of the set): `own drive`, the connected root's title */
    public string $name = '';

    /** @var string The mount path (`drivespaces/<name>`); empty for our drive */
    public string $mountPath = '';

    /** @var string The store that holds the place ({@see AgentDriveFile::$storeName}); our drive's first store */
    public string $storeName = '';

    /** @var bool The place is a connected drive's root (another provider's drive) */
    public bool $isConnectedDrive = false;

    /** @var string The identity line of the place (drive, connection, account, root); empty when the store gave none */
    public string $placeLine = '';

    /** @var string {@see STATUS_SEARCHED} or {@see STATUS_TIMED_OUT} */
    public string $status = self::STATUS_SEARCHED;

    /** The hits of this place, best first */
    public AgentDriveFiles $hits;

    /** @var int The hits of this place in this answer */
    public int $hitCount = 0;

    /** @var int Weaker hits the stores left below their quality cut in this place (not among the hits) */
    public int $belowCutCount = 0;

    /**
     * @var int|null The hits of the whole place over every page, when its stores know it
     *     ({@see AgentDriveFindResult::$totalHitCount}, summed over the place's mounts); null: unknown
     */
    public ?int $totalHitCount = null;

    /** @var bool {@see $totalHitCount} is a lower bound (at least that many) */
    public bool $isTotalHitCountAtLeast = false;

    /** @var bool More hits of this place exist: {@see $continuation} reads them */
    public bool $hasMore = false;

    /** @var string|null Pass it as `continuation` (same words and filters) for the next page of THIS place only */
    public ?string $continuation = null;

    /** @var bool The place was not searched completely within the deadline (its hits are what was found until then) */
    public bool $isCutByDeadline = false;

    /**
     * @var string|null What the place's hits lack because it answered slowly (`AgentDriveFindResult::PARTIAL_REASONS`:
     *     PASSAGES_NOT_LOADED, NAMES_ONLY); null: complete
     */
    public ?string $partialReason = null;

    /** @var string[] What this place left out: filters not applied, the deadline, nothing worth showing */
    public array $notes = [];

    /** @var int Hits of this place the viewer may not open (left out on the widget's read); 0 in the stored search */
    public int $hiddenHitCount = 0;

    /** @var int Hits of this place left out of the stored search to keep it small */
    public int $hitsOmittedForSize = 0;

    /** @var string[] The place's lines for the model (identity lines of its mounts and the hits); never serialized */
    protected array $llmLines = [];

    public function __construct()
    {
        $this->hits = new AgentDriveFiles();
        parent::__construct();
    }

    public static function ofPlace(string $placeKey, string $name, string $mountPath, string $storeName, bool $isConnectedDrive): static
    {
        $agentDriveFindResultSet = new static();
        $agentDriveFindResultSet->placeKey = $placeKey;
        $agentDriveFindResultSet->name = $name;
        $agentDriveFindResultSet->mountPath = $mountPath;
        $agentDriveFindResultSet->storeName = $storeName;
        $agentDriveFindResultSet->isConnectedDrive = $isConnectedDrive;
        return $agentDriveFindResultSet;
    }

    /** @param string[] $llmLines */
    public function setLlmLines(array $llmLines): void
    {
        $this->llmLines = array_values(array_map('strval', $llmLines));
    }

    /** @return string[] */
    public function getLlmLines(): array
    {
        return $this->llmLines;
    }

    public function isTimedOut(): bool
    {
        return $this->status === self::STATUS_TIMED_OUT;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->placeKey);
    }
}
