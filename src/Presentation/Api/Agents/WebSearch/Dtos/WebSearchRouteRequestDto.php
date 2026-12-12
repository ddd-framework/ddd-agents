<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Agents\WebSearch\Dtos;

use DDD\Domain\AI\Entities\WebSearch\Routes\WebSearchRouteRequest;
use DDD\Presentation\Base\Dtos\RequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Parameter;

/**
 * A web search on a host's search route: the body the web research client sends
 * ({@see \DDD\Domain\AI\Entities\WebSearch\WebSearchHitListFilters::buildSearchRequestBody()}; the field names are the
 * provider's), and `queries` as a list instead of `query`.
 */
class WebSearchRouteRequestDto extends RequestDto
{
    /** @var string|null One search text */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $query = null;

    /** @var string[]|null Several search texts; the answer is then `queries` instead of one `results` list */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $queries = null;

    /** @var int|null Hits per query, 1 to 20 */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $max_results = null;

    /** @var int|null Excerpt tokens per page */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?int $max_tokens_per_page = null;

    /** @var string|null The search type: fast, web or people */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $search_type = null;

    /** @var string|null Two-letter country code of the results */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $country = null;

    /** @var string|null The recency window: hour, day, week, month or year */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?string $search_recency_filter = null;

    /** @var string[]|null Domains to search in, at most 20 */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $search_domain_filter = null;

    /** @var string[]|null Language codes of the results, at most 20 */
    #[Parameter(in: Parameter::BODY, required: false)]
    public ?array $search_language_filter = null;

    /**
     * @return WebSearchRouteRequest The body as the search service reads it (checked and clamped there)
     */
    public function toWebSearchRouteRequest(): WebSearchRouteRequest
    {
        $webSearchRouteRequest = new WebSearchRouteRequest();
        $webSearchRouteRequest->isQueryList = $this->queries !== null;
        $webSearchRouteRequest->queries = array_values(array_filter(
            $this->queries ?? [$this->query],
            static fn (mixed $query): bool => is_string($query)
        ));
        $webSearchRouteRequest->maxHitsPerQuery = $this->max_results;
        $webSearchRouteRequest->maxTokensPerPage = $this->max_tokens_per_page;
        $webSearchRouteRequest->searchType = $this->search_type;
        $webSearchRouteRequest->countryCode = $this->country;
        $webSearchRouteRequest->recencyWindow = $this->search_recency_filter;
        $webSearchRouteRequest->domains = array_values(array_filter($this->search_domain_filter ?? [], 'is_string'));
        $webSearchRouteRequest->languageCodes = array_values(array_filter($this->search_language_filter ?? [], 'is_string'));
        return $webSearchRouteRequest;
    }
}
