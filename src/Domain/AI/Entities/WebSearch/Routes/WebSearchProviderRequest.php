<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\WebSearch\Routes;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * ONE checked request to the search provider: one query with the settings of its call, every value within what the
 * provider accepts. It is the cache key of the route's answer cache.
 */
class WebSearchProviderRequest extends ValueObject
{
    /** @var string The search text */
    public string $query = '';

    /** @var int Hits asked for */
    public int $maxHitsPerQuery = 1;

    /** @var int Excerpt tokens per page */
    public int $maxTokensPerPage = 1;

    /** @var string The search type (`fast`, `web`, `people`) */
    public string $searchType = 'fast';

    /** @var string|null Two upper-case letters, null = no country filter */
    public ?string $countryCode = null;

    /** @var string|null The recency window, null = none */
    public ?string $recencyWindow = null;

    /** @var string[] Lower-cased domains, at most the provider's limit */
    public array $domains = [];

    /** @var string[] Lower-cased language codes, at most the provider's limit */
    public array $languageCodes = [];

    /**
     * The provider's JSON body (its field names); built only to be sent or hashed.
     *
     * @return array<string, mixed>
     */
    public function buildProviderRequestBody(): array
    {
        $providerRequestBody = [
            'query' => $this->query,
            'max_results' => $this->maxHitsPerQuery,
            'max_tokens_per_page' => $this->maxTokensPerPage,
            'search_type' => $this->searchType,
        ];
        if ($this->countryCode !== null) {
            $providerRequestBody['country'] = $this->countryCode;
        }
        if ($this->recencyWindow !== null) {
            $providerRequestBody['search_recency_filter'] = $this->recencyWindow;
        }
        if ($this->domains !== []) {
            $providerRequestBody['search_domain_filter'] = $this->domains;
        }
        if ($this->languageCodes !== []) {
            $providerRequestBody['search_language_filter'] = $this->languageCodes;
        }
        return $providerRequestBody;
    }

    /**
     * @return string The key of the answer cache: the provider body with the query folded (case, white space)
     */
    public function buildCacheKeyPart(): string
    {
        $normalizedBody = $this->buildProviderRequestBody();
        $normalizedBody['query'] = mb_strtolower((string)preg_replace('/\s+/u', ' ', trim($this->query)));
        ksort($normalizedBody);
        return md5((string)json_encode($normalizedBody, JSON_UNESCAPED_UNICODE));
    }
}
