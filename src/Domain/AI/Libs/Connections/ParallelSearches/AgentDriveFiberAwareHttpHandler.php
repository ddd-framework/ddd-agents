<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Libs\Connections\ParallelSearches;

use DDD\Domain\AI\Services\Drives\AgentDriveParallelSearchesService;
use Fiber;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Throwable;

/**
 * The Guzzle handler of a provider client whose requests may run side by side
 * ({@see AgentDriveParallelSearchesService::buildFiberAwareHandler()}): inside a search fiber of the service a request
 * suspends the fiber and is answered by the run's Argus round; any other request goes to the client's usual transport
 */
#[Exclude]
class AgentDriveFiberAwareHttpHandler
{
    /** @param callable $fallbackHandler the client's usual Guzzle handler */
    public function __construct(
        protected AgentDriveParallelSearchesService $agentDriveParallelSearchesService,
        protected mixed $fallbackHandler
    ) {
    }

    /** @param array<string, mixed> $options the Guzzle request options */
    public function __invoke(RequestInterface $request, array $options): PromiseInterface
    {
        if (!$this->agentDriveParallelSearchesService->isInSearchFiber()) {
            return ($this->fallbackHandler)($request, $options);
        }
        $answer = Fiber::suspend(new AgentDriveFiberHttpRequest($request, (float)($options['timeout'] ?? 0)));
        if ($answer instanceof Throwable) {
            return Create::rejectionFor($answer);
        }
        return Create::promiseFor($answer);
    }
}
