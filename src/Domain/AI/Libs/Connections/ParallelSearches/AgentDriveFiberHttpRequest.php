<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Libs\Connections\ParallelSearches;

use Psr\Http\Message\RequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * An HTTP request a search running in a fiber of {@see \DDD\Domain\AI\Services\Drives\AgentDriveParallelSearchesService}
 * hands to the round (the fiber waits for its answer): the PSR-7 request as the client's middlewares built it (the
 * provider's OAuth header included) and the seconds it may take
 */
#[Exclude]
class AgentDriveFiberHttpRequest
{
    public function __construct(
        public RequestInterface $request,
        public float $timeoutSeconds = 0.0
    ) {
    }
}
