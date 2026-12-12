<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\WebSearch\Routes\Fixtures;

use DDD\Domain\AI\Entities\WebSearch\Routes\WebSearchQueryAnswers;
use DDD\Domain\AI\Entities\WebSearch\Routes\WebSearchProviderRequests;
use DDD\Domain\AI\Services\WebSearch\Routes\PerplexityWebSearchService;
use GuzzleHttp\Client;
use LogicException;

/**
 * The search route service with its real key lookup (the environment), whose HTTP client must never be built: a
 * request to the provider fails the test.
 */
class PerplexityWebSearchServiceWithoutProviderCalls extends PerplexityWebSearchService
{
    /** @var int How often the service was asked to search */
    public int $searchQueriesCallCount = 0;

    public function searchQueries(WebSearchProviderRequests $webSearchProviderRequests, bool $useCache = true): WebSearchQueryAnswers
    {
        $this->searchQueriesCallCount++;
        return parent::searchQueries($webSearchProviderRequests, $useCache);
    }

    protected function createHttpClient(): Client
    {
        throw new LogicException('The provider was asked although no key is set.');
    }
}
