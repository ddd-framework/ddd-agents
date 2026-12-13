<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Drives;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The marked parts of one text of a hit, in the order the store answered them.
 *
 * @property AgentDriveTextRange[] $elements
 * @method AgentDriveTextRange[] getElements()
 */
class AgentDriveTextRanges extends ObjectSet
{
    /**
     * The ranges of a list of `{start, length}` objects or maps (a store's answer); entries without both numbers are left
     * out, as are empty ranges.
     *
     * @param iterable<mixed> $ranges
     */
    public static function fromRanges(iterable $ranges): static
    {
        $agentDriveTextRanges = new static();
        foreach ($ranges as $range) {
            $start = is_array($range) ? ($range['start'] ?? null) : (is_object($range) ? ($range->start ?? null) : null);
            $length = is_array($range) ? ($range['length'] ?? null) : (is_object($range) ? ($range->length ?? null) : null);
            if (!is_numeric($start) || !is_numeric($length) || (int)$length <= 0) {
                continue;
            }
            $agentDriveTextRange = AgentDriveTextRange::create((int)$start, (int)$length);
            $agentDriveTextRanges->add($agentDriveTextRange);
        }
        return $agentDriveTextRanges;
    }
}
