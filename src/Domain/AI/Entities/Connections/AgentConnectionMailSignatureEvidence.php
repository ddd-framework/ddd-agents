<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * What a signature derived from sent mails rests on: how many sent mails were read, how many carry this variant, when
 * it was first and last used, and up to three example mails (their subjects and ids). Since 0.41.0.
 */
class AgentConnectionMailSignatureEvidence extends ValueObject
{
    /** @var int The sent mails the owner wrote that were read */
    public int $mailsRead = 0;

    /** @var int The mails that carry this variant */
    public int $mailsCarryingIt = 0;

    public ?DateTime $firstUsedAt = null;

    public ?DateTime $lastUsedAt = null;

    /** @var string[] Up to three message ids of mails that carry it */
    public array $exampleMessageIds = [];

    /** @var string[] Up to three subjects of mails that carry it (the owner's own words) */
    public array $exampleSubjects = [];
}
