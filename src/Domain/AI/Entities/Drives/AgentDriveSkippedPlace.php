<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A place a `findFiles` call did NOT search, with the reason: a drive not mounted in this conversation (a connection
 * set "Only for me" in a conversation others read: the `Not mounted here` line as data), a connected drive the gate
 * refused, a place whose store has no search, a place that refused the call. The file search widget shows it ("Google
 * Drive is not part of this conversation") instead of an empty result that hides it.
 */
class AgentDriveSkippedPlace extends ValueObject
{
    /** @var string A place not mounted in this call (the store's omission note) */
    public const string REASON_KIND_NOT_MOUNTED = 'NOT_MOUNTED';

    /** @var string A connected drive the connection gate refused for this call */
    public const string REASON_KIND_CONNECTION_REFUSED = 'CONNECTION_REFUSED';

    /** @var string A mounted place whose store has no search (it can be listed) */
    public const string REASON_KIND_NOT_SEARCHABLE = 'NOT_SEARCHABLE';

    /** @var string A mounted place that refused the search (a filter it refuses, a place no longer reachable) */
    public const string REASON_KIND_REFUSED = 'REFUSED';

    /** @var string A place whose search did not answer within the deadline of a search over several places */
    public const string REASON_KIND_TIMED_OUT = 'TIMED_OUT';

    /** @var string The place as people read it; may be empty when the note names it only in its reason */
    public string $name = '';

    /** @var string Why it was not searched, one sentence (the store's or the gate's own words) */
    public string $reason = '';

    /** @var string One of the `REASON_KIND_*` constants */
    public string $reasonKind = self::REASON_KIND_NOT_MOUNTED;

    public static function of(string $name, string $reason, string $reasonKind): static
    {
        $agentDriveSkippedPlace = new static();
        $agentDriveSkippedPlace->name = $name;
        $agentDriveSkippedPlace->reason = $reason;
        $agentDriveSkippedPlace->reasonKind = $reasonKind;
        return $agentDriveSkippedPlace;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->reasonKind . ':' . $this->name . ':' . $this->reason);
    }
}
