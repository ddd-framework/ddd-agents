<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\WebSearch\Routes;

use DDD\Domain\AI\Entities\WebSearch\Routes\WebSearchProviderRequest;
use DDD\Domain\AI\Entities\WebSearch\Routes\WebSearchProviderRequests;
use DDD\Domain\AI\Entities\WebSearch\Routes\WebSearchQueryAnswer;
use DDD\Domain\AI\Entities\WebSearch\Routes\WebSearchQueryAnswers;
use DDD\Domain\AI\Entities\WebSearch\Routes\WebSearchResultRows;
use DDD\Domain\AI\Entities\WebSearch\Routes\WebSearchRouteRequest;
use DDD\Domain\AI\Entities\WebSearch\WebSearchConfiguration;
use DDD\Domain\AI\Exceptions\WebSearch\WebSearchProviderUnavailableException;
use DDD\Infrastructure\Cache\Cache;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\Service;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Promise\Utils;
use Psr\Http\Message\ResponseInterface;
use stdClass;

/**
 * The Perplexity Search API (`AI.webSearch.routes.search.providerApiUrl`) behind a host's search route
 * (`POST …/web/perplexity/search`, {@see \DDD\Presentation\Api\Agents\WebSearch\Controller\WebResearchRoutesTrait}):
 * ranked pages with the engine's query-relevant excerpts, no answer text, no model in between.
 *
 * One provider request per query, all queries of a call at once (the provider's own multi-query form answers ONE
 * merged list and does not say which query found which page). An answered query is cached for `cacheTtlSeconds` by its
 * provider body; a failed one never. The cache is APCu of the process pool; without APCu (the console) nothing is
 * cached. Without the key ({@see self::ENV_API_KEY}, a secret, env only) the search is off: {@see searchQueries()}
 * throws a 503 and asks nothing.
 *
 * Settings: `AI.webSearch.routes.search.*`, read per key ({@see Config::getSetting()}); the mode default and the fee
 * per request are `AI.webSearch.hits.defaultMode` and `hits.feeUsdPerRequestByMode`.
 */
class PerplexityWebSearchService extends Service
{
    /** @var string The settings node of the search route */
    public const string SETTINGS_PATH = 'AI.webSearch.routes.search';

    /** @var string The environment variable of the provider key (a secret, env only); empty = the search is off */
    public const string ENV_API_KEY = 'AI_WEB_SEARCH_PERPLEXITY_API_KEY';

    /** @var string Prefix of the cache keys of answered queries */
    public const string CACHE_KEY_PREFIX = 'webSearch.routes.perplexity.';

    /** @var string[] The provider's search types */
    public const array SEARCH_TYPES = ['fast', 'web', 'people'];

    /** @var string[] The provider's recency windows */
    public const array RECENCY_WINDOWS = ['hour', 'day', 'week', 'month', 'year'];

    /** @var int The provider's limit of the domain and language lists */
    public const int MAX_LIST_ENTRIES = 20;

    /** @var int The most hits per query the provider returns */
    public const int MAX_HITS_PER_QUERY = 20;

    /** @var string The failure reason of a query the provider answered with an error status; `%d` is the status */
    public const string FAILURE_REASON_PROVIDER_STATUS = 'search engine answered HTTP %d';

    /** @var string The failure reason of a query whose request never got an answer (timeout, connection error) */
    public const string FAILURE_REASON_NOT_REACHED = 'search engine not reached';

    /** @var string The refusal of a search while no key is set */
    public const string SEARCH_OFF_MESSAGE = 'Web search is switched off on this server: no ' . self::ENV_API_KEY . ' is set. Nothing was searched.';

    /**
     * @return bool Whether a key is set (an `op://` reference that was not resolved counts as none)
     */
    public function isConfigured(): bool
    {
        return $this->getApiKey() !== '';
    }

    /**
     * The provider requests of one call of the route, one per distinct query, every value clamped to what the provider
     * accepts. Pure apart from the settings.
     *
     * @param WebSearchRouteRequest $webSearchRouteRequest The route's request body
     * @return WebSearchProviderRequests One request per distinct query, in the order given
     * @throws BadRequestException when there is no query, more than `maxQueriesPerCall`, or an unknown mode or window
     */
    public function buildProviderRequests(WebSearchRouteRequest $webSearchRouteRequest): WebSearchProviderRequests
    {
        $queries = [];
        foreach ($webSearchRouteRequest->queries as $rawQuery) {
            $query = is_scalar($rawQuery) ? trim((string)$rawQuery) : '';
            if ($query !== '' && !in_array($query, $queries, true)) {
                $queries[] = $query;
            }
        }
        if ($queries === []) {
            throw new BadRequestException('Pass `query` (one search text) or `queries` (a list of search texts).');
        }
        $maxQueriesPerCall = (int)$this->findSetting('maxQueriesPerCall');
        if (count($queries) > $maxQueriesPerCall) {
            throw new BadRequestException('At most ' . $maxQueriesPerCall . ' queries per call, this call has ' . count($queries) . '.');
        }
        $searchType = strtolower(trim((string)($webSearchRouteRequest->searchType ?? WebSearchConfiguration::findValue('hits.defaultMode', 'fast'))));
        if (!in_array($searchType, static::SEARCH_TYPES, true)) {
            throw new BadRequestException('Unknown search_type `' . $searchType . '`: use one of ' . implode(', ', static::SEARCH_TYPES) . '.');
        }
        $recencyWindow = strtolower(trim((string)($webSearchRouteRequest->recencyWindow ?? '')));
        if ($recencyWindow !== '' && !in_array($recencyWindow, static::RECENCY_WINDOWS, true)) {
            throw new BadRequestException('Unknown search_recency_filter `' . $recencyWindow . '`: use one of ' . implode(', ', static::RECENCY_WINDOWS) . '.');
        }
        $countryCode = strtoupper(trim((string)($webSearchRouteRequest->countryCode ?? $this->findSetting('defaultCountryCode') ?? '')));
        $maxHitsPerQuery = $webSearchRouteRequest->maxHitsPerQuery ?? (int)$this->findSetting('defaultMaxHitsPerQuery');
        $maxTokensPerPage = $webSearchRouteRequest->maxTokensPerPage ?? (int)$this->findSetting('defaultMaxTokensPerPage');
        $maxTokensPerPageCeiling = max(1, (int)$this->findSetting('maxTokensPerPageCeiling'));
        $domains = $this->buildCleanLowerCaseList($webSearchRouteRequest->domains);
        $languageCodes = $this->buildCleanLowerCaseList($webSearchRouteRequest->languageCodes);
        $webSearchProviderRequests = new WebSearchProviderRequests();
        foreach ($queries as $query) {
            $webSearchProviderRequest = new WebSearchProviderRequest();
            $webSearchProviderRequest->query = $query;
            $webSearchProviderRequest->maxHitsPerQuery = max(1, min(static::MAX_HITS_PER_QUERY, $maxHitsPerQuery));
            $webSearchProviderRequest->maxTokensPerPage = max(1, min($maxTokensPerPageCeiling, $maxTokensPerPage));
            $webSearchProviderRequest->searchType = $searchType;
            $webSearchProviderRequest->countryCode = preg_match('/^[A-Z]{2}$/', $countryCode) === 1 ? $countryCode : null;
            $webSearchProviderRequest->recencyWindow = $recencyWindow !== '' ? $recencyWindow : null;
            $webSearchProviderRequest->domains = $domains;
            $webSearchProviderRequest->languageCodes = $languageCodes;
            $webSearchProviderRequests->add($webSearchProviderRequest);
        }
        return $webSearchProviderRequests;
    }

    /**
     * Runs the queries at once: a cached answer is taken from the cache, every other query is one provider request,
     * all sent before the first answer is awaited. A query the provider did not answer carries its reason; the others
     * are kept.
     *
     * @param WebSearchProviderRequests $webSearchProviderRequests From {@see buildProviderRequests()}
     * @param bool $useCache False asks the provider again and rewrites the cache entry
     * @return WebSearchQueryAnswers One answer per request, in the same order
     * @throws WebSearchProviderUnavailableException when no key is set
     */
    public function searchQueries(WebSearchProviderRequests $webSearchProviderRequests, bool $useCache = true): WebSearchQueryAnswers
    {
        if (!$this->isConfigured()) {
            throw new WebSearchProviderUnavailableException(static::SEARCH_OFF_MESSAGE);
        }
        $httpClient = $this->createHttpClient();
        /** @var WebSearchQueryAnswer[] $webSearchQueryAnswersByPosition */
        $webSearchQueryAnswersByPosition = [];
        $pendingRequests = [];
        foreach (array_values($webSearchProviderRequests->getElements()) as $position => $webSearchProviderRequest) {
            $webSearchQueryAnswer = WebSearchQueryAnswer::forProviderRequest($webSearchProviderRequest);
            $webSearchQueryAnswersByPosition[$position] = $webSearchQueryAnswer;
            if ($useCache && $this->applyCachedAnswer($webSearchQueryAnswer)) {
                continue;
            }
            $pendingRequests[$position] = $httpClient->postAsync((string)$this->findSetting('providerApiUrl'), [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Authorization' => 'Bearer ' . $this->getApiKey(),
                ],
                'json' => $webSearchProviderRequest->buildProviderRequestBody(),
                // the key goes to the configured address only: a redirect is a failed request, never followed
                'allow_redirects' => false,
            ]);
        }
        foreach (Utils::settle($pendingRequests)->wait() as $position => $settledRequest) {
            if ($settledRequest['state'] === 'fulfilled') {
                $this->applyProviderResponse($webSearchQueryAnswersByPosition[$position], $settledRequest['value']);
                continue;
            }
            $this->applyProviderFailure($webSearchQueryAnswersByPosition[$position], $settledRequest['reason']);
        }
        $webSearchQueryAnswers = new WebSearchQueryAnswers();
        foreach ($webSearchQueryAnswersByPosition as $webSearchQueryAnswer) {
            $webSearchQueryAnswers->add($webSearchQueryAnswer);
        }
        return $webSearchQueryAnswers;
    }

    /**
     * @param WebSearchQueryAnswers $webSearchQueryAnswers The answers of one call
     * @param string $searchType The mode the call searched with
     * @return float The fee of the requests that really went to the provider and were answered (never a cache hit or
     *               a failure), at `AI.webSearch.hits.feeUsdPerRequestByMode`
     */
    public function calculateFeeUsd(WebSearchQueryAnswers $webSearchQueryAnswers, string $searchType): float
    {
        $feeUsdPerRequestByMode = (array)(WebSearchConfiguration::findValue('hits.feeUsdPerRequestByMode') ?? []);
        $feeUsdPerRequest = (float)($feeUsdPerRequestByMode[$searchType] ?? 0.0);
        return round($webSearchQueryAnswers->countBillableRequests() * $feeUsdPerRequest, 6);
    }

    /**
     * @param WebSearchQueryAnswer $webSearchQueryAnswer The answer to fill
     * @return bool Whether the cache held an answer for its provider request
     */
    protected function applyCachedAnswer(WebSearchQueryAnswer $webSearchQueryAnswer): bool
    {
        $cachedAnswerJson = $this->getAnswerCache()?->get($this->buildCacheKey($webSearchQueryAnswer->providerRequest));
        $cachedAnswer = is_string($cachedAnswerJson) ? json_decode($cachedAnswerJson) : null;
        if (!$cachedAnswer instanceof stdClass || !is_array($cachedAnswer->results ?? null)) {
            return false;
        }
        $webSearchQueryAnswer->searchId = is_string($cachedAnswer->id ?? null) ? $cachedAnswer->id : null;
        $webSearchQueryAnswer->resultRows = WebSearchResultRows::fromProviderRows($cachedAnswer->results);
        $webSearchQueryAnswer->failureReason = null;
        $webSearchQueryAnswer->cached = true;
        return true;
    }

    /**
     * @param WebSearchQueryAnswer $webSearchQueryAnswer The answer to fill
     * @param ResponseInterface $response The provider's answer (2xx, or a 3xx not followed; Guzzle rejects 4xx and 5xx)
     * @return void
     */
    protected function applyProviderResponse(WebSearchQueryAnswer $webSearchQueryAnswer, ResponseInterface $response): void
    {
        if ($response->getStatusCode() >= 300) {
            // a redirect (not followed) or another answer that is not a result
            $webSearchQueryAnswer->providerStatusCode = $response->getStatusCode();
            $webSearchQueryAnswer->failureReason = sprintf(static::FAILURE_REASON_PROVIDER_STATUS, $response->getStatusCode());
            return;
        }
        $providerAnswer = json_decode((string)$response->getBody());
        if (!$providerAnswer instanceof stdClass || !is_array($providerAnswer->results ?? null)) {
            $webSearchQueryAnswer->failureReason = 'the search engine sent no result list';
            $webSearchQueryAnswer->providerStatusCode = $response->getStatusCode();
            return;
        }
        $webSearchQueryAnswer->searchId = isset($providerAnswer->id) && is_scalar($providerAnswer->id) ? (string)$providerAnswer->id : null;
        $webSearchQueryAnswer->resultRows = WebSearchResultRows::fromProviderRows($providerAnswer->results);
        $webSearchQueryAnswer->failureReason = null;
        $cachedAnswer = new stdClass();
        $cachedAnswer->id = $webSearchQueryAnswer->searchId;
        $cachedAnswer->results = $webSearchQueryAnswer->resultRows->toAnswerObjects();
        $this->getAnswerCache()?->set(
            $this->buildCacheKey($webSearchQueryAnswer->providerRequest),
            (string)json_encode($cachedAnswer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            (int)$this->findSetting('cacheTtlSeconds')
        );
    }

    /**
     * A query the provider did not answer gets a reason of our own: the status ({@see FAILURE_REASON_PROVIDER_STATUS})
     * or {@see FAILURE_REASON_NOT_REACHED}. The provider's body and the client's error message are never passed on (they
     * may hold anything, the request's key included), whatever shape they have.
     *
     * @param WebSearchQueryAnswer $webSearchQueryAnswer The answer to fill
     * @param mixed $failure The rejection of the request (an HTTP error answer, a timeout, a connection error)
     * @return void
     */
    protected function applyProviderFailure(WebSearchQueryAnswer $webSearchQueryAnswer, mixed $failure): void
    {
        if ($failure instanceof RequestException && $failure->hasResponse()) {
            $webSearchQueryAnswer->providerStatusCode = $failure->getResponse()->getStatusCode();
            $webSearchQueryAnswer->failureReason = sprintf(static::FAILURE_REASON_PROVIDER_STATUS, $webSearchQueryAnswer->providerStatusCode);
            return;
        }
        $webSearchQueryAnswer->failureReason = static::FAILURE_REASON_NOT_REACHED;
    }

    /**
     * @return Cache|null The cache of answered queries (APCu of the process pool), null where APCu is off (the console)
     */
    protected function getAnswerCache(): ?Cache
    {
        if (!function_exists('apcu_enabled') || !apcu_enabled()) {
            return null;
        }
        return Cache::instance(Cache::CACHE_GROUP_APC);
    }

    /**
     * @param WebSearchProviderRequest $webSearchProviderRequest A provider request
     * @return string Its cache key
     */
    protected function buildCacheKey(WebSearchProviderRequest $webSearchProviderRequest): string
    {
        return static::CACHE_KEY_PREFIX . $webSearchProviderRequest->buildCacheKeyPart();
    }

    /**
     * @param string[] $entries Raw list entries
     * @return string[] Trimmed, lower-cased, non-empty, first occurrence kept, at most {@see MAX_LIST_ENTRIES}
     */
    protected function buildCleanLowerCaseList(array $entries): array
    {
        $cleanedEntries = [];
        foreach ($entries as $entry) {
            $cleanedEntry = is_scalar($entry) ? strtolower(trim((string)$entry)) : '';
            if ($cleanedEntry !== '' && !in_array($cleanedEntry, $cleanedEntries, true)) {
                $cleanedEntries[] = $cleanedEntry;
            }
        }
        return array_slice($cleanedEntries, 0, static::MAX_LIST_ENTRIES);
    }

    /**
     * @return string The key, '' when none is set
     */
    protected function getApiKey(): string
    {
        $apiKey = trim((string)(Config::getEnv(static::ENV_API_KEY) ?? ''));
        return str_starts_with($apiKey, 'op://') ? '' : $apiKey;
    }

    /**
     * @param string $settingName A key below `AI.webSearch.routes.search`
     * @return mixed The host's value, else the package default (per key: a host file sets only what it changes)
     */
    protected function findSetting(string $settingName): mixed
    {
        return Config::getSetting(static::SETTINGS_PATH . '.' . $settingName);
    }

    /**
     * @return Client The HTTP client of the provider calls (the provider URL of the committed config only)
     */
    protected function createHttpClient(): Client
    {
        return new Client([
            'timeout' => (float)$this->findSetting('timeoutSeconds'),
            'connect_timeout' => (float)$this->findSetting('connectTimeoutSeconds'),
        ]);
    }
}
