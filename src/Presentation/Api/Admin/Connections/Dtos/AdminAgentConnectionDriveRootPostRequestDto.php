<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections\Dtos;

use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

class AdminAgentConnectionDriveRootPostRequestDto extends RequestDto
{
    /** @var string One item of the drive: a folder or shared drive (`itemId`) */
    public const string ROOT_KIND_FOLDER = 'FOLDER';

    /** @var string A rule: every shared drive the account sees, new ones automatically (no `itemId`) */
    public const string ROOT_KIND_ALL_SHARED_DRIVES = 'ALL_SHARED_DRIVES';

    /** @var string A rule: the account's own drive and every shared drive, only while the connection is its owner's alone (no `itemId`) */
    public const string ROOT_KIND_WHOLE_ACCOUNT = 'WHOLE_ACCOUNT';

    /**
     * @var string A rule: the account's whole own drive (My Drive), new folders in it included; only while the
     * connection is its owner's alone, unless the application allows it for a share (no `itemId`)
     */
    public const string ROOT_KIND_MY_DRIVE = 'MY_DRIVE';

    /** @var string[] The kinds that are rules, not items */
    public const array RULE_ROOT_KINDS = [self::ROOT_KIND_ALL_SHARED_DRIVES, self::ROOT_KIND_WHOLE_ACCOUNT, self::ROOT_KIND_MY_DRIVE];

    #[Parameter(in: Parameter::PATH, required: true)]
    public int $connectionId;

    /** @var string The folder, shared drive or file to add; required for the kind FOLDER, not sent for a rule */
    #[Parameter(in: Parameter::BODY, required: false)]
    public string $itemId = '';

    /** @var string PERSON_ROOT (picked on an own connection) or PICKER (a Picker-only connection) */
    #[Parameter(in: Parameter::BODY, required: false)]
    public string $releaseWay = 'PERSON_ROOT';

    /**
     * @var string|null FOLDER (default: the item `itemId`), or a rule without an item: ALL_SHARED_DRIVES,
     * WHOLE_ACCOUNT (only when the connection is visible to its owner alone), MY_DRIVE (only when the connection is
     * visible to its owner alone, unless the application allows it for its shares). A rule is refused unless the drive
     * answers name it in `supportedRootKinds`.
     */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $rootKind = null;

    /** Whether the request adds a rule instead of one item */
    public function isRuleRoot(): bool
    {
        return in_array($this->rootKind, self::RULE_ROOT_KINDS, true);
    }
}
