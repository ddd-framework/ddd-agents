<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Fixtures\ToolLimits;

use Throwable;

/**
 * A tool body that copies target after target and catches every error of ONE target (the shape that kept a copy running
 * for minutes after its abort): each target works `$secondsPerTarget`; a throw ends that target only.
 */
class TargetLoopSwallowingTheAbort
{
    /** @var string[] One line per target: `copied` or `failed: <message>` */
    public array $targetLines = [];

    public function copyTargets(int $targetCount, float $secondsPerTarget): string
    {
        for ($targetNumber = 1; $targetNumber <= $targetCount; $targetNumber++) {
            try {
                $endsAt = microtime(true) + $secondsPerTarget;
                while (microtime(true) < $endsAt) {
                    usleep(10_000);
                }
                $this->targetLines[] = 'target ' . $targetNumber . ' copied';
            } catch (Throwable $targetFailure) {
                $this->targetLines[] = 'target ' . $targetNumber . ' failed: ' . $targetFailure->getMessage();
            }
        }
        return implode("\n", $this->targetLines);
    }
}
