<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\OutboundCalls;

use DDD\Domain\AI\Services\Conversations\OutboundCalls\AgentProcessReadCachesInvalidator;
use RuntimeException;

/** An invalidator that records the reasons it was called with, or fails */
class RecordingAgentProcessReadCachesInvalidator implements AgentProcessReadCachesInvalidator
{
    /** @var string[] */
    public array $reasons = [];

    public bool $fails = false;

    public function forgetProcessReadCaches(string $reason): void
    {
        if ($this->fails) {
            throw new RuntimeException('cannot forget');
        }
        $this->reasons[] = $reason;
    }
}
