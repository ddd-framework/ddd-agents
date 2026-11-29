<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Symfony\Component\Validator\Constraints\Regex;

class AdminAgentConnectionDriveItemsSearchGetRequestDto extends RequestDto
{
    /** @var string Changed on or after this day */
    public const string FILTER_MODIFIED_FROM = 'modifiedFrom';

    /** @var string Changed on or before this day */
    public const string FILTER_MODIFIED_TO = 'modifiedTo';

    /** @var string Created on or after this day */
    public const string FILTER_CREATED_FROM = 'createdFrom';

    /** @var string Created on or before this day */
    public const string FILTER_CREATED_TO = 'createdTo';

    /** @var string Of one of these kinds */
    public const string FILTER_TYPES = 'types';

    /** @var string At least this many bytes */
    public const string FILTER_MIN_SIZE_BYTES = 'minSizeBytes';

    /** @var string At most this many bytes */
    public const string FILTER_MAX_SIZE_BYTES = 'maxSizeBytes';

    /** @var string Below this folder or shared drive */
    public const string FILTER_IN_FOLDER_ID = 'inFolderId';

    /** @var string[] Every filter the route knows; a server answers which of them it applies (`supportedSearchFilters`) */
    public const array FILTERS = [
        self::FILTER_MODIFIED_FROM,
        self::FILTER_MODIFIED_TO,
        self::FILTER_CREATED_FROM,
        self::FILTER_CREATED_TO,
        self::FILTER_TYPES,
        self::FILTER_MIN_SIZE_BYTES,
        self::FILTER_MAX_SIZE_BYTES,
        self::FILTER_IN_FOLDER_ID,
    ];

    /** @var string[] The kinds `types` names */
    public const array TYPES = ['FOLDER', 'SHARED_DRIVE', 'PDF', 'DOCUMENT', 'SPREADSHEET', 'PRESENTATION', 'IMAGE', 'TEXT', 'GOOGLE_DOC', 'GOOGLE_SHEET', 'GOOGLE_SLIDES'];

    protected const string DAY_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var string The name to look for among the folders and shared drives of the connection (at least 2 characters) */
    #[Parameter(in: Parameter::QUERY, required: true)]
    #[Length(min: 2, max: 200)]
    public string $query;

    /** @var string|null The nextPageToken of the previous page of the same search */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $pageToken = null;

    /** @var string|null Only items changed on or after this day (`Y-m-d`, UTC); refused unless listed in `supportedSearchFilters` */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Regex(pattern: self::DAY_PATTERN)]
    public ?string $modifiedFrom = null;

    /** @var string|null Only items changed on or before this day (`Y-m-d`, UTC, the whole day); refused unless supported */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Regex(pattern: self::DAY_PATTERN)]
    public ?string $modifiedTo = null;

    /** @var string|null Only items created on or after this day (`Y-m-d`, UTC); refused unless supported */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Regex(pattern: self::DAY_PATTERN)]
    public ?string $createdFrom = null;

    /** @var string|null Only items created on or before this day (`Y-m-d`, UTC, the whole day); refused unless supported */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Regex(pattern: self::DAY_PATTERN)]
    public ?string $createdTo = null;

    /**
     * @var string|null Only items of these kinds, comma separated: FOLDER, SHARED_DRIVE, PDF, DOCUMENT, SPREADSHEET,
     * PRESENTATION, IMAGE, TEXT, GOOGLE_DOC, GOOGLE_SHEET, GOOGLE_SLIDES; refused unless supported
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 300)]
    public ?string $types = null;

    /** @var int|null Only items of at least this many bytes; refused unless supported */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[PositiveOrZero]
    public ?int $minSizeBytes = null;

    /** @var int|null Only items of at most this many bytes; refused unless supported */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[PositiveOrZero]
    public ?int $maxSizeBytes = null;

    /** @var string|null Only items below this folder or shared drive, at any depth; refused unless supported */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Length(max: 200)]
    public ?string $inFolderId = null;

    /**
     * The filters this request names (a filter with an empty value is not named)
     *
     * @return string[]
     */
    public function getGivenFilterNames(): array
    {
        $givenFilterNames = [];
        foreach (self::FILTERS as $filterName) {
            $value = $this->$filterName;
            if ($value !== null && $value !== '') {
                $givenFilterNames[] = $filterName;
            }
        }
        return $givenFilterNames;
    }

    /**
     * The kinds `types` names, upper case, without empty entries
     *
     * @return string[]
     */
    public function getTypeNames(): array
    {
        if ($this->types === null) {
            return [];
        }
        $typeNames = [];
        foreach (explode(',', $this->types) as $typeName) {
            $typeName = strtoupper(trim($typeName));
            if ($typeName !== '') {
                $typeNames[] = $typeName;
            }
        }
        return array_values(array_unique($typeNames));
    }
}
