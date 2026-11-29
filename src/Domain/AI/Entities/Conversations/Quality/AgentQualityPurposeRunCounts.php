<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Quality;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The purposed runs of a period over every registered purpose, and how many of them finished.
 *
 * @phpstan-consistent-constructor
 */
class AgentQualityPurposeRunCounts extends ValueObject
{
    /** @var int The root conversations started with a purpose */
    public int $runCount = 0;

    /** @var int Of these, the ones closed as completed */
    public int $finishedRunCount = 0;
}
