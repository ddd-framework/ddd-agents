<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Drives\AgentDriveMountSearch;
use DDD\Domain\AI\Libs\Connections\ParallelSearches\AgentDriveFiberAwareHttpHandler;
use DDD\Domain\AI\Libs\Connections\ParallelSearches\AgentDriveFiberHttpRequest;
use DDD\Domain\AI\Repo\Argus\Drives\ArgusAgentDriveMountSearch;
use DDD\Domain\AI\Repo\Argus\Drives\ArgusAgentDriveMountSearches;
use DDD\Infrastructure\Services\Service;
use Fiber;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;
use WeakMap;

/**
 * The searches `findFiles` runs in this process (a connected drive walked over its provider's API) side by side: each
 * runs in a fiber; every HTTP request it sends through a client with {@see buildFiberAwareHandler()} (the Google Drive
 * client does) suspends the fiber, and the requests of all fibers go out together as ONE Argus round
 * ({@see ArgusAgentDriveMountSearches}). A search that needs several calls (the folder tree, the pages, the walk up the
 * parents) advances in lock-step with the others: one round per step over every search that still has work. Within
 * one search the steps stay in order (a page needs the previous page's token, a parent read needs the child). The
 * deadline bounds the whole run: a search still waiting for an answer at the deadline is timed out. A request outside
 * such a fiber goes out the client's usual way.
 */
class AgentDriveParallelSearchesService extends Service
{
    /** @var float Seconds a round keeps reading answers after the deadline (an answer already in the socket) */
    public const float ROUND_RECEIVE_GRACE_SECONDS = 0.2;

    /** @var WeakMap<Fiber, true>|null The fibers of the running searches (implementation state of one run, never serialized) */
    protected ?WeakMap $searchFibers = null;

    /** @var int Rounds of the last run (for tests and logs) */
    public int $lastRunRoundCount = 0;

    /** Whether the code runs in a fiber of a search run of this service */
    public function isInSearchFiber(): bool
    {
        $currentFiber = Fiber::getCurrent();
        return $currentFiber !== null && $this->searchFibers !== null && isset($this->searchFibers[$currentFiber]);
    }

    /**
     * A Guzzle handler that hands a request of a search fiber to the round and answers it with the round's response;
     * any other request goes to `$fallbackHandler` (the client's usual Guzzle handler, a callable)
     */
    public function buildFiberAwareHandler(mixed $fallbackHandler): AgentDriveFiberAwareHttpHandler
    {
        return new AgentDriveFiberAwareHttpHandler($this, $fallbackHandler);
    }

    /**
     * Runs the searches side by side until each ended or the deadline passed; after every round the Argus load
     * `$argusLoadToAdvance` (other calls of the same `findFiles`, in flight) is moved forward. Answers the keys of the
     * searches still waiting at the deadline.
     *
     * @param array<string, callable> $searchRunnersByKey method-local map of the caller: a search (an invokable) by its key
     * @return string[]
     * @throws Throwable what a search throws
     */
    public function runSideBySide(array $searchRunnersByKey, int $deadlineHr, ?ArgusAgentDriveMountSearches $argusLoadToAdvance = null): array
    {
        $searchFibersBefore = $this->searchFibers;
        $this->searchFibers = new WeakMap();
        $this->lastRunRoundCount = 0;
        $fibersByKey = [];
        $waitingRequestsByKey = [];
        $notStartedKeys = [];
        try {
            foreach ($searchRunnersByKey as $searchKey => $searchRunner) {
                if (hrtime(true) >= $deadlineHr) {
                    // a search in this process that blocks (no request through the round) used up the time: not started
                    $notStartedKeys[] = (string)$searchKey;
                    continue;
                }
                $searchFiber = new Fiber($searchRunner);
                $this->searchFibers[$searchFiber] = true;
                $fibersByKey[$searchKey] = $searchFiber;
                $suspendedValue = $searchFiber->start();
                if (!$searchFiber->isTerminated()) {
                    $waitingRequestsByKey[$searchKey] = $suspendedValue;
                }
            }
            while ($waitingRequestsByKey !== []) {
                if (hrtime(true) >= $deadlineHr) {
                    break;
                }
                $answersByKey = $this->sendRoundThroughArgus($waitingRequestsByKey, $deadlineHr);
                $this->lastRunRoundCount++;
                $argusLoadToAdvance?->advanceArgusLoadRequests();
                $nextWaitingRequestsByKey = [];
                foreach ($waitingRequestsByKey as $searchKey => $waitingRequest) {
                    $answer = $answersByKey[$searchKey] ?? null;
                    if ($answer === null) {
                        // no answer in time: the search waits beyond the deadline and is timed out
                        $nextWaitingRequestsByKey[$searchKey] = $waitingRequest;
                        continue;
                    }
                    $suspendedValue = $fibersByKey[$searchKey]->resume($answer);
                    if (!$fibersByKey[$searchKey]->isTerminated()) {
                        $nextWaitingRequestsByKey[$searchKey] = $suspendedValue;
                    }
                }
                $waitingRequestsByKey = $nextWaitingRequestsByKey;
            }
        } finally {
            $this->searchFibers = $searchFibersBefore;
        }
        return [...$notStartedKeys, ...array_map('strval', array_keys($waitingRequestsByKey))];
    }

    /**
     * One round: every waiting request as an Argus call, sent together and received until the deadline. Answers per
     * search key the response, a transport failure, or null (no answer by the deadline).
     *
     * @param array<string, mixed> $waitingRequestsByKey method-local map of {@see runSideBySide()}
     * @return array<string, ResponseInterface|Throwable|null>
     */
    protected function sendRoundThroughArgus(array $waitingRequestsByKey, int $deadlineHr): array
    {
        $argusAgentDriveMountSearches = ArgusAgentDriveMountSearches::newInstance();
        $argusAgentDriveMountSearches->getArgusSettings()->keepFulfilledCallsWhenOneIsRejected = true;
        $remainingSeconds = max(0.1, ($deadlineHr - hrtime(true)) / 1e9);
        $argusAgentDriveMountSearches->getArgusSettings()->timeout = $remainingSeconds;
        $answersByKey = [];
        foreach ($waitingRequestsByKey as $searchKey => $waitingRequest) {
            if (!$waitingRequest instanceof AgentDriveFiberHttpRequest) {
                $answersByKey[$searchKey] = new ConnectException('A search fiber waited for something that is no HTTP request.', new \GuzzleHttp\Psr7\Request('GET', 'about:blank'));
                continue;
            }
            $agentDriveMountSearch = new AgentDriveMountSearch();
            $agentDriveMountSearch->mountKey = (string)$searchKey;
            $agentDriveMountSearch->requestMethod = strtoupper($waitingRequest->request->getMethod());
            $agentDriveMountSearch->requestUrl = (string)$waitingRequest->request->getUri();
            $requestHeaders = [];
            foreach ($waitingRequest->request->getHeaders() as $headerName => $headerValues) {
                $requestHeaders[(string)$headerName] = implode(', ', $headerValues);
            }
            $agentDriveMountSearch->requestHeaders = $requestHeaders;
            $requestBody = (string)$waitingRequest->request->getBody();
            $agentDriveMountSearch->requestBody = $requestBody !== '' ? $requestBody : null;
            $agentDriveMountSearch->timeoutSeconds = $waitingRequest->timeoutSeconds > 0 ? min($waitingRequest->timeoutSeconds, $remainingSeconds) : $remainingSeconds;
            $argusAgentDriveMountSearch = ArgusAgentDriveMountSearch::fromMountSearch($agentDriveMountSearch);
            $argusAgentDriveMountSearch->applyPreparedRequest();
            $argusAgentDriveMountSearches->add($argusAgentDriveMountSearch);
        }
        if ($argusAgentDriveMountSearches->count() === 0) {
            return $answersByKey;
        }
        $argusAgentDriveMountSearches->setPropertiesToLoad(ArgusAgentDriveMountSearch::class);
        if ($argusAgentDriveMountSearches->sendArgusLoadRequests(false, false, false)) {
            $argusAgentDriveMountSearches->receiveArgusLoadResponses(max($deadlineHr, hrtime(true) + (int)round(static::ROUND_RECEIVE_GRACE_SECONDS * 1e9)));
        }
        foreach ($waitingRequestsByKey as $searchKey => $waitingRequest) {
            if (array_key_exists($searchKey, $answersByKey)) {
                continue;
            }
            $argusAgentDriveMountSearch = $argusAgentDriveMountSearches->findByMountKey((string)$searchKey);
            if ($argusAgentDriveMountSearch === null || !$argusAgentDriveMountSearch->isAnswered || $argusAgentDriveMountSearch->responseStatusCode === null) {
                $isPastDeadline = hrtime(true) >= $deadlineHr;
                $answersByKey[$searchKey] = $isPastDeadline ? null : new ConnectException(
                    'The provider did not answer: ' . ($argusAgentDriveMountSearch?->failureReason ?? 'no answer'),
                    $waitingRequest->request
                );
                continue;
            }
            $answersByKey[$searchKey] = new Response($argusAgentDriveMountSearch->responseStatusCode, $argusAgentDriveMountSearch->responseHeaders, (string)$argusAgentDriveMountSearch->responseBody);
        }
        return $answersByKey;
    }
}
