<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\Activity;

use DDD\Domain\AI\Entities\Conversations\Messages\Outcomes\ToolCallPhase;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The phase a running call of the read turn is in, for the live strip ("erfasst die Seite · 0:48 von höchstens 190 s,
 * danach im Hintergrund"): the call's row and tool, the phase the tool reported last and, for a background-job tool, the
 * detach window. Read from the cache of live phases, never from a row.
 *
 * @phpstan-consistent-constructor
 */
class AgentReaderLivePhase extends ValueObject
{
    public int $toolCallMessageId = 0;

    public ?string $toolName = null;

    public ?string $stepId = null;

    public ?ToolCallPhase $phase = null;

    /** @var int|null The detach window of a background-job tool in milliseconds */
    public ?int $detachWindowMs = null;

    /** @var string|null What the call works on as the view names it (an address as host and path, a path, a record) */
    public ?string $targetLabel = null;

    /** @var string|null When the call started (`Y-m-d H:i:s.v`, UTC) */
    public ?string $callStartedAt = null;
}
