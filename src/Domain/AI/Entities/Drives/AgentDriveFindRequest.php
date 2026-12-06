<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\Date;

/**
 * What `findFiles` asks one mount: words of the name (an external drive also searches the content), a folder of the
 * mount below which to look, kinds, a change date and a page. One request object for every store
 * ({@see \DDD\Domain\AI\Services\Drives\AgentDriveFileFinder}); a store answers the filters it can and says which it
 * cannot.
 */
class AgentDriveFindRequest extends ValueObject
{
    public const string KIND_FILE = 'FILE';
    public const string KIND_FOLDER = 'FOLDER';
    public const string KIND_GOOGLE_DOC = 'GOOGLE_DOC';
    public const string KIND_GOOGLE_SHEET = 'GOOGLE_SHEET';
    public const string KIND_GOOGLE_SLIDES = 'GOOGLE_SLIDES';
    public const string KIND_PDF = 'PDF';
    public const string KIND_DOCUMENT = 'DOCUMENT';
    public const string KIND_SPREADSHEET = 'SPREADSHEET';
    public const string KIND_PRESENTATION = 'PRESENTATION';
    public const string KIND_IMAGE = 'IMAGE';
    public const string KIND_TEXT = 'TEXT';

    /** @var string[] Every kind a request may name */
    public const array KINDS = [
        self::KIND_FILE, self::KIND_FOLDER, self::KIND_GOOGLE_DOC, self::KIND_GOOGLE_SHEET, self::KIND_GOOGLE_SLIDES,
        self::KIND_PDF, self::KIND_DOCUMENT, self::KIND_SPREADSHEET, self::KIND_PRESENTATION, self::KIND_IMAGE, self::KIND_TEXT,
    ];

    /** @var string[] The kinds that are a file family (one at a time in a store of ours) */
    public const array FAMILY_KINDS = [self::KIND_PDF, self::KIND_DOCUMENT, self::KIND_SPREADSHEET, self::KIND_PRESENTATION, self::KIND_IMAGE, self::KIND_TEXT];

    /** @var string Words; empty = every item that passes the filters */
    public string $query = '';

    /**
     * @var string The folder below which to look; empty = the whole mount. Usually its path in the mount. When `in`
     *      named the folder by a REFERENCE, this is that reference (slashes normalised), not a path: `findFiles` passes
     *      `AgentDrivePath::$reference` when the resolved path has one ({@see \DDD\Domain\AI\Services\Drives\AgentDriveStoresService::resolveDrivePath()}),
     *      and a bare `drive/<id>` is given to the own drive's mount (else the first mount) without a lookup. A finder
     *      that supports `in` therefore checks for a reference first (`drive/<id>`, {@see AgentDrivePath::REFERENCE_PREFIX},
     *      or the reference form its own resolver answers) and resolves it to its folder itself; a reference it does not
     *      know is a filter it cannot apply (named in {@see AgentDriveFindResult::$unappliedFilters}, never a silent
     *      search of the whole mount).
     */
    public string $pathInMount = '';

    /** @var string[] Of KINDS; empty = every kind */
    public array $kinds = [];

    /** @var Date|null Changed on or after this day */
    public ?Date $changedSince = null;

    /** @var Date|null Changed on or before this day */
    public ?Date $changedUntil = null;

    /** @var int|null Files of at least this size (folders drop out) */
    public ?int $minSizeBytes = null;

    /** @var int|null Files of at most this size (folders drop out) */
    public ?int $maxSizeBytes = null;

    /** @var string[] Tags every hit carries (lower case, without `#`); a store without tags names it as not applied */
    public array $tags = [];

    public int $limit = 20;

    /** @var string|null The store's own continuation of the previous page of this mount */
    public ?string $continuation = null;

    public function hasFilters(): bool
    {
        return $this->kinds !== [] || $this->changedSince !== null || $this->pathInMount !== '' || $this->changedUntil !== null
            || $this->minSizeBytes !== null || $this->maxSizeBytes !== null || $this->tags !== [];
    }
}
