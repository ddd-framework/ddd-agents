<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One mount's answer to `findFiles`: the hits (paths and references of the call's workspace), the identity of the
 * place (which drive, connection and account), the store's continuation when more hits exist, and the filters it
 * could not apply (named in the answer, never dropped silently).
 */
class AgentDriveFindResult extends ValueObject
{
    /** @var string The store searched one folder with its subfolders */
    public const string SCOPE_FOLDER = 'FOLDER';

    /** @var string The store searched one space */
    public const string SCOPE_SPACE = 'SPACE';

    /** @var string The store searched every space it holds for the caller */
    public const string SCOPE_ALL_SPACES = 'ALL_SPACES';

    /** @var string The store searched a connected drive (another provider's drive) */
    public const string SCOPE_CONNECTED_DRIVE = 'CONNECTED_DRIVE';

    /** @var string The hits came in time, some of their matched passages did not (the store answered slowly) */
    public const string PARTIAL_REASON_PASSAGES_NOT_LOADED = 'PASSAGES_NOT_LOADED';

    /** @var string The content search did not answer in time; the hits were found by their names only */
    public const string PARTIAL_REASON_NAMES_ONLY = 'NAMES_ONLY';

    /** @var string[] */
    public const array PARTIAL_REASONS = [self::PARTIAL_REASON_PASSAGES_NOT_LOADED, self::PARTIAL_REASON_NAMES_ONLY];

    public ?AgentDriveMount $agentDriveMount = null;

    public AgentDriveFiles $agentDriveFiles;

    /** @var string The identity card of the place: drive, connection, account, root (an external mount) or the space */
    public string $placeLine = '';

    /** @var string|null Pass it back for the next page of this mount; null when this was the last */
    public ?string $continuation = null;

    /** @var string[] Filter names this store did not apply */
    public array $unappliedFilters = [];

    /** @var int Weaker hits the store left below its quality cut in this place (not in the answer); 0: none or not told */
    public int $belowCutCount = 0;

    /**
     * @var string|null What the store searched in this place: {@see AgentDriveFindResult::SCOPE_FOLDER},
     *      {@see SCOPE_SPACE}, {@see SCOPE_ALL_SPACES}, {@see SCOPE_CONNECTED_DRIVE}; null: not told
     */
    public ?string $scope = null;

    /**
     * @var bool The store stopped at {@see AgentDriveFindRequest::$searchDeadlineHr} before it searched the place to
     *     the end: the hits are what it found until then, {@see $continuation} goes on from there, the answer names the
     *     place as not searched completely
     */
    public bool $isCutByDeadline = false;

    /**
     * @var string|null Why a place searched without a hit found nothing worth showing (e.g. `3 weak hits left out`):
     *     `findFiles` names the place as searched with "nothing found (…)", never as refused
     */
    public ?string $nothingFoundNote = null;

    /**
     * @var string|null What this result lacks because the place answered slowly ({@see PARTIAL_REASONS}); null: complete.
     *     Searching the place again the same way does not help (its service is slow, not unreachable): the answer
     *     names the missing part instead of offering the continuation as a remedy
     */
    public ?string $partialReason = null;

    /**
     * @var string|null The store's own stages of this search, `stage;dur=<ms>` joined by `, ` (e.g.
     *     `search;dur=1003, rerank;dur=1205, files;dur=180`): `findFiles` adds them to the answer's
     *     {@see AgentDriveFindAnswer::$searchTimings}, prefixed with the place. Null: the store measures none.
     */
    public ?string $searchTimings = null;

    /**
     * @var int|null How many hits the whole place holds for this search (every page, not only this one), when the
     *     store knows it cheaply (e.g. a drive service's count of the place); null: the store cannot tell (a connected
     *     provider without a total). `findFiles` states it in the place's heading, so the model never pages to count.
     */
    public ?int $totalHitCount = null;

    /** @var bool {@see $totalHitCount} is a lower bound: the place holds at least that many hits */
    public bool $isTotalHitCountAtLeast = false;

    public function __construct()
    {
        $this->agentDriveFiles = new AgentDriveFiles();
        parent::__construct();
    }
}
