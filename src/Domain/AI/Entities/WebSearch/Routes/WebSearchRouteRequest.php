<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\WebSearch\Routes;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The body of ONE call of a host's search route (`POST …/web/perplexity/search`) as sent, before it is checked: the
 * shape the web research client sends ({@see \DDD\Domain\AI\Entities\WebSearch\WebSearchHitListFilters::buildSearchRequestBody()}),
 * with `queries` as a list instead of `query`. {@see \DDD\Domain\AI\Services\WebSearch\Routes\PerplexityWebSearchService::buildProviderRequests()}
 * checks and clamps it.
 */
class WebSearchRouteRequest extends ValueObject
{
    /** @var string[] The search texts as sent (one for `query`, several for `queries`) */
    public array $queries = [];

    /** @var bool Whether the call sent a list (`queries`): the answer is then a list too */
    public bool $isQueryList = false;

    /** @var int|null Hits per query as sent (`max_results`); null = the route's default */
    public ?int $maxHitsPerQuery = null;

    /** @var int|null Excerpt tokens per page as sent (`max_tokens_per_page`); null = the route's default */
    public ?int $maxTokensPerPage = null;

    /** @var string|null The search type as sent (`search_type`); null = `AI.webSearch.hits.defaultMode` */
    public ?string $searchType = null;

    /** @var string|null The two-letter country as sent (`country`); null = the route's default */
    public ?string $countryCode = null;

    /** @var string|null The recency window as sent (`search_recency_filter`) */
    public ?string $recencyWindow = null;

    /** @var string[] Domains to search in as sent (`search_domain_filter`) */
    public array $domains = [];

    /** @var string[] Language codes as sent (`search_language_filter`) */
    public array $languageCodes = [];
}
