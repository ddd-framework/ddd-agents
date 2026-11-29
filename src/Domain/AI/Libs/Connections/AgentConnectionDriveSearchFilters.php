<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Libs\Connections;

use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The one filter set of every drive search (the root picker, the file manager, `findFiles`): changed / created date
 * range (days, `Y-m-d`, both ends inclusive), document types, size range, a folder the search stays below. Each place
 * applies what it can and names that in `supportedSearchFilters`; a filter it cannot apply is refused, never ignored.
 * Google: dates and types become `q` operators ({@see toGoogleQueryClauses()}); `orderBy` is never sent with a
 * fullText term (the provider answers 403); size has no `q` operator and is applied to the answer
 * ({@see matchesSize()}); the folder becomes `'<id>' in parents` over the folder tree below it.
 */
#[Exclude]
class AgentConnectionDriveSearchFilters
{
    public const string FILTER_MODIFIED_FROM = 'modifiedFrom';

    public const string FILTER_MODIFIED_TO = 'modifiedTo';

    public const string FILTER_CREATED_FROM = 'createdFrom';

    public const string FILTER_CREATED_TO = 'createdTo';

    public const string FILTER_TYPES = 'types';

    public const string FILTER_MIN_SIZE_BYTES = 'minSizeBytes';

    public const string FILTER_MAX_SIZE_BYTES = 'maxSizeBytes';

    public const string FILTER_IN_FOLDER_ID = 'inFolderId';

    public const array FILTERS = [
        self::FILTER_MODIFIED_FROM, self::FILTER_MODIFIED_TO, self::FILTER_CREATED_FROM, self::FILTER_CREATED_TO,
        self::FILTER_TYPES, self::FILTER_MIN_SIZE_BYTES, self::FILTER_MAX_SIZE_BYTES, self::FILTER_IN_FOLDER_ID,
    ];

    /** @var string[] what the folder search of the root picker applies (folders have no size of theirs) */
    public const array FOLDER_SEARCH_FILTERS = [
        self::FILTER_MODIFIED_FROM, self::FILTER_MODIFIED_TO, self::FILTER_CREATED_FROM, self::FILTER_CREATED_TO,
        self::FILTER_TYPES, self::FILTER_IN_FOLDER_ID,
    ];

    /** @var string[] what the item search (file manager, `findFiles`) of a provider applies: all of them */
    public const array ITEM_SEARCH_FILTERS = self::FILTERS;

    /** @var int a search below a folder reads the folder tree under it up to this many folders (else it is refused) */
    public const int MAXIMUM_FOLDERS_BELOW = 60;

    public const string TYPE_FOLDER = 'FOLDER';

    public const string TYPE_SHARED_DRIVE = 'SHARED_DRIVE';

    public const array TYPES = ['FOLDER', 'SHARED_DRIVE', 'PDF', 'DOCUMENT', 'SPREADSHEET', 'PRESENTATION', 'IMAGE', 'TEXT', 'GOOGLE_DOC', 'GOOGLE_SHEET', 'GOOGLE_SLIDES'];

    /** @var array<string, string[]> exact MIME types per type (IMAGE and TEXT go by prefix) */
    public const array MIME_TYPES_BY_TYPE = [
        'FOLDER' => ['application/vnd.google-apps.folder'],
        'PDF' => ['application/pdf'],
        'DOCUMENT' => ['application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.oasis.opendocument.text', 'application/rtf'],
        'SPREADSHEET' => ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/vnd.oasis.opendocument.spreadsheet', 'text/csv'],
        'PRESENTATION' => ['application/vnd.ms-powerpoint', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/vnd.oasis.opendocument.presentation'],
        'GOOGLE_DOC' => ['application/vnd.google-apps.document'],
        'GOOGLE_SHEET' => ['application/vnd.google-apps.spreadsheet'],
        'GOOGLE_SLIDES' => ['application/vnd.google-apps.presentation'],
    ];

    /** @var array<string, string> MIME type prefixes per type */
    public const array MIME_PREFIXES_BY_TYPE = ['IMAGE' => 'image/', 'TEXT' => 'text/'];

    protected const string DAY_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

    /**
     * @param string[] $types
     * @throws AgentConnectionRefusedException on a day that is no `Y-m-d`, an unknown type or a negative size
     */
    public function __construct(
        public ?string $modifiedFrom = null,
        public ?string $modifiedTo = null,
        public ?string $createdFrom = null,
        public ?string $createdTo = null,
        public array $types = [],
        public ?int $minSizeBytes = null,
        public ?int $maxSizeBytes = null,
        public ?string $inFolderId = null
    ) {
        foreach ([$modifiedFrom, $modifiedTo, $createdFrom, $createdTo] as $day) {
            if ($day !== null && (preg_match(static::DAY_PATTERN, $day) !== 1 || \DateTimeImmutable::createFromFormat('!Y-m-d', $day) === false)) {
                throw new AgentConnectionRefusedException(sprintf('"%s" is no day (Y-m-d).', $day));
            }
        }
        $unknownTypes = array_values(array_diff($types, static::TYPES));
        if ($unknownTypes !== []) {
            throw new AgentConnectionRefusedException(sprintf('Unknown document type: %s.', implode(', ', $unknownTypes)));
        }
        if (($minSizeBytes ?? 0) < 0 || ($maxSizeBytes ?? 0) < 0) {
            throw new AgentConnectionRefusedException('A size is 0 or more.');
        }
        $this->types = array_values(array_unique($types));
        $this->inFolderId = $inFolderId !== null && trim($inFolderId) !== '' ? trim($inFolderId) : null;
    }

    /** @return string[] the names of the filters that carry a value */
    public function getGivenFilterNames(): array
    {
        $values = [
            static::FILTER_MODIFIED_FROM => $this->modifiedFrom, static::FILTER_MODIFIED_TO => $this->modifiedTo,
            static::FILTER_CREATED_FROM => $this->createdFrom, static::FILTER_CREATED_TO => $this->createdTo,
            static::FILTER_TYPES => $this->types === [] ? null : $this->types,
            static::FILTER_MIN_SIZE_BYTES => $this->minSizeBytes, static::FILTER_MAX_SIZE_BYTES => $this->maxSizeBytes,
            static::FILTER_IN_FOLDER_ID => $this->inFolderId,
        ];
        return array_keys(array_filter($values, static fn(mixed $value): bool => $value !== null));
    }

    public function isEmpty(): bool
    {
        return $this->getGivenFilterNames() === [];
    }

    public function hasDateRange(): bool
    {
        return $this->modifiedFrom !== null || $this->modifiedTo !== null || $this->createdFrom !== null || $this->createdTo !== null;
    }

    /**
     * @param string[] $supportedFilterNames
     * @throws AgentConnectionRefusedException when a given filter is not among them
     */
    public function requireSupported(array $supportedFilterNames): void
    {
        $unsupportedFilterNames = array_values(array_diff($this->getGivenFilterNames(), $supportedFilterNames));
        if ($unsupportedFilterNames !== []) {
            throw new AgentConnectionRefusedException(implode(', ', $unsupportedFilterNames) . ': not supported by the search of this connection.');
        }
    }

    /** Whether shared drives themselves may be answered (they have no parent and no dates of theirs in the answer) */
    public function allowsSharedDrives(): bool
    {
        return ($this->types === [] || in_array(static::TYPE_SHARED_DRIVE, $this->types, true))
            && !$this->hasDateRange() && $this->inFolderId === null && $this->minSizeBytes === null && $this->maxSizeBytes === null;
    }

    /**
     * The `q` clauses of Google Drive for the dates and the types (size and folder are not here). The types other than
     * SHARED_DRIVE become one OR group; SHARED_DRIVE alone adds no clause (drives are listed apart).
     *
     * @return string[]
     */
    public function toGoogleQueryClauses(): array
    {
        $clauses = [];
        foreach ([['modifiedTime', $this->modifiedFrom, $this->modifiedTo], ['createdTime', $this->createdFrom, $this->createdTo]] as [$field, $fromDay, $toDay]) {
            if ($fromDay !== null) {
                $clauses[] = sprintf("%s >= '%sT00:00:00'", $field, $fromDay);
            }
            if ($toDay !== null) {
                $clauses[] = sprintf("%s < '%sT00:00:00'", $field, static::nextDayOf($toDay));
            }
        }
        $typeClauses = [];
        foreach ($this->types as $type) {
            foreach (static::MIME_TYPES_BY_TYPE[$type] ?? [] as $mimeType) {
                $typeClauses[] = sprintf("mimeType = '%s'", $mimeType);
            }
            if (isset(static::MIME_PREFIXES_BY_TYPE[$type])) {
                $typeClauses[] = sprintf("mimeType contains '%s'", static::MIME_PREFIXES_BY_TYPE[$type]);
            }
        }
        if ($typeClauses !== []) {
            $clauses[] = '(' . implode(' or ', $typeClauses) . ')';
        }
        return $clauses;
    }

    /** Whether an item passes the type filter (by its MIME type) */
    public function matchesType(string $mimeType, bool $isSharedDrive): bool
    {
        if ($this->types === []) {
            return true;
        }
        if ($isSharedDrive) {
            return in_array(static::TYPE_SHARED_DRIVE, $this->types, true);
        }
        foreach ($this->types as $type) {
            if (in_array($mimeType, static::MIME_TYPES_BY_TYPE[$type] ?? [], true)) {
                return true;
            }
            if (isset(static::MIME_PREFIXES_BY_TYPE[$type]) && str_starts_with($mimeType, static::MIME_PREFIXES_BY_TYPE[$type])) {
                return true;
            }
        }
        return false;
    }

    /** Whether a moment (ISO 8601 of the provider, null = unknown) lies inside a day range; unknown fails a set range */
    public static function matchesDayRange(?string $moment, ?string $fromDay, ?string $toDay): bool
    {
        if ($fromDay === null && $toDay === null) {
            return true;
        }
        if ($moment === null || $moment === '') {
            return false;
        }
        $day = substr(gmdate('Y-m-d', (int)strtotime($moment)), 0, 10);
        return ($fromDay === null || $day >= $fromDay) && ($toDay === null || $day <= $toDay);
    }

    /** Whether a size passes the size range; a native document without bytes (null) fails a set range */
    public function matchesSize(?int $sizeBytes): bool
    {
        if ($this->minSizeBytes === null && $this->maxSizeBytes === null) {
            return true;
        }
        if ($sizeBytes === null) {
            return false;
        }
        return ($this->minSizeBytes === null || $sizeBytes >= $this->minSizeBytes) && ($this->maxSizeBytes === null || $sizeBytes <= $this->maxSizeBytes);
    }

    protected static function nextDayOf(string $day): string
    {
        return (new \DateTimeImmutable($day . 'T00:00:00Z'))->modify('+1 day')->format('Y-m-d');
    }
}
