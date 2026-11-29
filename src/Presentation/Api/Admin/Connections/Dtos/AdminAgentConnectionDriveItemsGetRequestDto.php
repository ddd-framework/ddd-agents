<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;
use Symfony\Component\Validator\Constraints\Choice;

class AdminAgentConnectionDriveItemsGetRequestDto extends RequestDto
{
    /** @var string The account's own drive: the top of it */
    public const string SECTION_MY_DRIVE = 'MY_DRIVE';

    /** @var string The shared drives the account is a member of, one item per drive */
    public const string SECTION_SHARED_DRIVES = 'SHARED_DRIVES';

    /** @var string The folders others shared with the account */
    public const string SECTION_SHARED_WITH_ME = 'SHARED_WITH_ME';

    /** @var string[] */
    public const array SECTIONS = [self::SECTION_MY_DRIVE, self::SECTION_SHARED_DRIVES, self::SECTION_SHARED_WITH_ME];

    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var string|null The folder or shared drive to list; omitted = the top of the section (to pick roots) */
    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $folderId = null;

    /**
     * @var string The part of the drive whose top is listed while no `folderId` is given: MY_DRIVE (the account's own
     * drive), SHARED_DRIVES (the shared drives themselves), SHARED_WITH_ME (the folders others shared). With a
     * `folderId` it is not read.
     */
    #[Parameter(in: Parameter::QUERY, required: false)]
    #[Choice(choices: self::SECTIONS)]
    public string $section = self::SECTION_MY_DRIVE;

    #[Parameter(in: Parameter::QUERY, required: false)]
    public ?string $pageToken = null;
}
