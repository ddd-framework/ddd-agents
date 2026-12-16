<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Drives;

/**
 * A grouped loader of the store `memory` that also searches a continued page of several mounts with ONE request: the
 * continuations it gives a grouped page start with `x` (the same for every mount of the group)
 */
class ContinuationGroupingDriveMountSearchLoader extends GroupedRecordingDriveMountSearchLoader
{
    public function isGroupableContinuation(string $continuation): bool
    {
        return str_starts_with($continuation, 'x');
    }
}
