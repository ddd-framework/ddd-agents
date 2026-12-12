<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\WebSearch\Routes;

use DDD\Domain\AI\Entities\WebSearch\Routes\WebSearchRouteRequest;
use DDD\Domain\AI\Exceptions\WebSearch\WebSearchProviderUnavailableException;
use DDD\Domain\AI\Services\WebSearch\Routes\PerplexityWebSearchService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Tests\Agents\Domain\AI\Services\WebSearch\Routes\Fixtures\PerplexityWebSearchServiceWithMockProvider;
use DDD\Tests\Agents\Domain\AI\Services\WebSearch\Routes\Fixtures\PerplexityWebSearchServiceWithoutProviderCalls;
use DDD\Tests\Agents\Support\UnitTestCase;
use GuzzleHttp\Psr7\Response;

/**
 * The search route service: without the key it answers 503 and asks nothing; the provider requests are clamped and
 * capped; every query is one provider request, a failed one keeps its reason beside the answered ones; the fee counts
 * only answered requests.
 */
class PerplexityWebSearchServiceTest extends UnitTestCase
{
    protected ?string $apiKeyBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->apiKeyBefore = $_ENV[PerplexityWebSearchService::ENV_API_KEY] ?? null;
        unset($_ENV[PerplexityWebSearchService::ENV_API_KEY]);
    }

    protected function tearDown(): void
    {
        if ($this->apiKeyBefore !== null) {
            $_ENV[PerplexityWebSearchService::ENV_API_KEY] = $this->apiKeyBefore;
        }
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    protected static function buildRouteRequest(string ...$queries): WebSearchRouteRequest
    {
        $webSearchRouteRequest = new WebSearchRouteRequest();
        $webSearchRouteRequest->queries = $queries;
        $webSearchRouteRequest->isQueryList = count($queries) > 1;
        return $webSearchRouteRequest;
    }

    public function testWithoutTheKeyTheSearchAnswers503AndAsksNothing(): void
    {
        $perplexityWebSearchService = new PerplexityWebSearchServiceWithoutProviderCalls();
        $this->assertFalse($perplexityWebSearchService->isConfigured());
        $webSearchProviderRequests = $perplexityWebSearchService->buildProviderRequests(static::buildRouteRequest('opening hours'));

        try {
            $perplexityWebSearchService->searchQueries($webSearchProviderRequests);
            $this->fail('The search ran without a key.');
        } catch (WebSearchProviderUnavailableException $webSearchProviderUnavailableException) {
            $this->assertSame(503, $webSearchProviderUnavailableException->getCode());
            $this->assertSame(503, WebSearchProviderUnavailableException::getErrorCode());
            $this->assertStringContainsString(PerplexityWebSearchService::ENV_API_KEY, $webSearchProviderUnavailableException->getMessage());
        }
    }

    public function testAnUnresolvedSecretReferenceCountsAsNoKey(): void
    {
        $_ENV[PerplexityWebSearchService::ENV_API_KEY] = 'op://vault/item/field';
        $this->assertFalse((new PerplexityWebSearchServiceWithoutProviderCalls())->isConfigured());
        $_ENV[PerplexityWebSearchService::ENV_API_KEY] = 'pplx-real';
        $this->assertTrue((new PerplexityWebSearchServiceWithoutProviderCalls())->isConfigured());
    }

    public function testTheProviderRequestsAreClampedAndTheQueryCapRefuses(): void
    {
        $perplexityWebSearchService = new PerplexityWebSearchServiceWithMockProvider();
        $webSearchRouteRequest = static::buildRouteRequest('pizza berlin', ' pizza berlin ', 'pasta');
        $webSearchRouteRequest->maxHitsPerQuery = 500;
        $webSearchRouteRequest->countryCode = 'de';
        $webSearchRouteRequest->domains = ['Example.COM', 'example.com', ' '];

        $webSearchProviderRequests = $perplexityWebSearchService->buildProviderRequests($webSearchRouteRequest);

        $this->assertCount(2, $webSearchProviderRequests->getElements(), 'a repeated query is asked once');
        $firstProviderRequestBody = $webSearchProviderRequests->first()->buildProviderRequestBody();
        $this->assertSame(PerplexityWebSearchService::MAX_HITS_PER_QUERY, $firstProviderRequestBody['max_results']);
        $this->assertSame('DE', $firstProviderRequestBody['country']);
        $this->assertSame(['example.com'], $firstProviderRequestBody['search_domain_filter']);
        $this->assertSame('fast', $firstProviderRequestBody['search_type']);

        Config::overrideSettingForTest('AI.webSearch.routes.search.maxQueriesPerCall', 1);
        $this->expectException(BadRequestException::class);
        $perplexityWebSearchService->buildProviderRequests(static::buildRouteRequest('one', 'two'));
    }

    public function testAnyShapeOfProviderErrorIsOneFailedQueryWithoutTheProvidersTextAndARedirectIsNotFollowed(): void
    {
        $perplexityWebSearchService = new PerplexityWebSearchServiceWithMockProvider();
        $perplexityWebSearchService->mockHandler->append(
            new Response(401, [], (string)json_encode(['error' => ['message' => ['detail' => 'bad key test-key']]])),
            new Response(429, [], (string)json_encode(['error' => ['message' => 'Rate limit for key test-key']])),
            new Response(302, ['Location' => 'https://elsewhere.example/'], '')
        );
        $webSearchProviderRequests = $perplexityWebSearchService->buildProviderRequests(static::buildRouteRequest('one', 'two', 'three'));

        $webSearchQueryAnswerList = array_values($perplexityWebSearchService->searchQueries($webSearchProviderRequests)->getElements());

        $this->assertSame('search engine answered HTTP 401', $webSearchQueryAnswerList[0]->failureReason);
        $this->assertSame('search engine answered HTTP 429', $webSearchQueryAnswerList[1]->failureReason);
        $this->assertSame('search engine answered HTTP 302', $webSearchQueryAnswerList[2]->failureReason);
        $this->assertCount(3, $perplexityWebSearchService->recordedRequests, 'the redirect was not followed');
        $this->assertStringNotContainsString('test-key', (string)json_encode($webSearchQueryAnswerList[1]->toAnswerObject()));
    }

    public function testTheTokensPerPageAreClampedAtTheCeiling(): void
    {
        $webSearchRouteRequest = static::buildRouteRequest('pizza');
        $webSearchRouteRequest->maxTokensPerPage = 2000000000;

        $providerRequestBody = (new PerplexityWebSearchServiceWithMockProvider())->buildProviderRequests($webSearchRouteRequest)->first()->buildProviderRequestBody();

        $this->assertSame((int)Config::getSetting('AI.webSearch.routes.search.maxTokensPerPageCeiling'), $providerRequestBody['max_tokens_per_page']);
    }

    public function testAnUnknownSearchTypeIsRefused(): void
    {
        $webSearchRouteRequest = static::buildRouteRequest('pizza');
        $webSearchRouteRequest->searchType = 'deep';

        $this->expectException(BadRequestException::class);
        (new PerplexityWebSearchServiceWithMockProvider())->buildProviderRequests($webSearchRouteRequest);
    }

    public function testEveryQueryIsOneRequestAndAFailedOneKeepsItsReason(): void
    {
        $perplexityWebSearchService = new PerplexityWebSearchServiceWithMockProvider();
        $perplexityWebSearchService->mockHandler->append(
            new Response(200, [], (string)json_encode(['id' => 'search-1', 'results' => [
                ['title' => 'Pizza place', 'url' => 'https://pizza.example/', 'snippet' => 'Best pizza', 'date' => '2026-12-01', 'last_updated' => '2026-12-10', 'extra' => 'dropped'],
            ]])),
            new Response(500, [], (string)json_encode(['error' => ['message' => 'engine down']]))
        );
        $webSearchProviderRequests = $perplexityWebSearchService->buildProviderRequests(static::buildRouteRequest('pizza', 'pasta'));

        $webSearchQueryAnswers = $perplexityWebSearchService->searchQueries($webSearchProviderRequests);

        $this->assertCount(2, $perplexityWebSearchService->recordedRequests);
        $this->assertSame('Bearer test-key', $perplexityWebSearchService->recordedRequests[0]['request']->getHeaderLine('Authorization'));
        $this->assertSame(Config::getSetting('AI.webSearch.routes.search.providerApiUrl'), (string)$perplexityWebSearchService->recordedRequests[0]['request']->getUri());
        $webSearchQueryAnswerList = array_values($webSearchQueryAnswers->getElements());
        $this->assertTrue($webSearchQueryAnswerList[0]->isAnswered());
        $this->assertSame('search-1', $webSearchQueryAnswerList[0]->searchId);
        $resultAnswerObject = $webSearchQueryAnswerList[0]->toAnswerObject()->results[0];
        $this->assertSame('https://pizza.example/', $resultAnswerObject->url);
        $this->assertSame('2026-12-10', $resultAnswerObject->last_updated);
        $this->assertObjectNotHasProperty('extra', $resultAnswerObject);
        $this->assertFalse($webSearchQueryAnswerList[1]->isAnswered());
        $this->assertSame(500, $webSearchQueryAnswerList[1]->providerStatusCode);
        $this->assertSame('search engine answered HTTP 500', $webSearchQueryAnswerList[1]->failureReason, 'a reason of our own, never the provider\'s text');
        $this->assertFalse($perplexityWebSearchService->recordedRequests[0]['options']['allow_redirects'], 'the key never follows a redirect');
        $this->assertSame(1, $webSearchQueryAnswers->countBillableRequests());
        $feeUsdPerRequest = (float)Config::get('AI.webSearch.hits.feeUsdPerRequestByMode')['fast'];
        $this->assertSame(round($feeUsdPerRequest, 6), $perplexityWebSearchService->calculateFeeUsd($webSearchQueryAnswers, 'fast'));
    }
}
