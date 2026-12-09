<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections\Adapters;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * One label of a mailbox (Gmail `users/me/labels`): its id (what a mail lists in its labels and a LABEL boundary
 * stores) and its name. Since the permissions release.
 */
class AgentConnectionMailLabel extends ValueObject
{
    public const string TYPE_SYSTEM = 'SYSTEM';
    public const string TYPE_USER = 'USER';

    public string $labelId = '';

    public string $name = '';

    /** @var string SYSTEM (INBOX, SENT …) or USER */
    public string $labelType = self::TYPE_USER;
}
