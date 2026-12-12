<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\WebSearch\Routes\Fixtures;

use DDD\Domain\AI\Services\WebSearch\Routes\PerplexityWebSearchService;
use DDD\Infrastructure\Cache\Cache;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;

/**
 * The search route service on Guzzle's mock handler: the provider answers the test queued, every request is recorded
 * ({@see $recordedRequests}), no answer cache. The key is {@see $apiKey} ('' = none set).
 */
class PerplexityWebSearchServiceWithMockProvider extends PerplexityWebSearchService
{
    public MockHandler $mockHandler;

    /** @var array<int, array<string, mixed>> Guzzle's history entries (`request`, `response`) */
    public array $recordedRequests = [];

    public string $apiKey = 'test-key';

    public function __construct()
    {
        $this->mockHandler = new MockHandler();
    }

    protected function createHttpClient(): Client
    {
        $handlerStack = HandlerStack::create($this->mockHandler);
        $handlerStack->push(Middleware::history($this->recordedRequests));
        return new Client(['handler' => $handlerStack]);
    }

    protected function getApiKey(): string
    {
        return $this->apiKey;
    }

    protected function getAnswerCache(): ?Cache
    {
        return null;
    }
}
