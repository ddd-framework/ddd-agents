<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * What a turn's pictures add up to so far — how many and what they cost — read from the turn's own bookkeeping
 * ({@see AIConversationTurnMessages::buildPictureTotalsOfToolNames()}: the booked costs of the picture calls and of the
 * runs of sub-agents that made pictures), never kept as a counter of its own. The picture results name it, so the
 * model reports a figure the platform stated instead of adding single costs up.
 */
class AIConversationTurnPictureTotals extends ValueObject
{
    /** The pictures the turn's picture calls and runs made (a picture that could not be saved counts: it was paid). */
    public int $pictureCount = 0;

    /** What they cost, in USD. */
    public float $costInUSD = 0.0;

    public static function of(int $pictureCount, float $costInUSD): static
    {
        $aIConversationTurnPictureTotals = new static();
        $aIConversationTurnPictureTotals->pictureCount = max(0, $pictureCount);
        $aIConversationTurnPictureTotals->costInUSD = round(max(0.0, $costInUSD), 6);
        return $aIConversationTurnPictureTotals;
    }

    /** The totals with one more call's pictures (a call whose row does not carry its outcome yet). */
    public function withCall(int $pictureCount, float $costInUSD): static
    {
        return static::of($this->pictureCount + $pictureCount, $this->costInUSD + $costInUSD);
    }

    public function hasPictures(): bool
    {
        return $this->pictureCount > 0 || $this->costInUSD > 0.0;
    }
}
