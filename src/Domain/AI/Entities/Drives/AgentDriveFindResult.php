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

    public function __construct()
    {
        $this->agentDriveFiles = new AgentDriveFiles();
        parent::__construct();
    }
}
