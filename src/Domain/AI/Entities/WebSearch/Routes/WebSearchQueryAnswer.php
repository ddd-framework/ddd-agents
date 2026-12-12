<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\WebSearch\Routes;

use DDD\Domain\Base\Entities\ValueObject;
use stdClass;

/**
 * The search provider's answer to ONE query of a host's search route (`POST …/web/perplexity/search`): the ranked
 * pages, or why the query was not answered. Whether the answer came from the route's own cache (no request, no fee) is
 * part of it.
 */
class WebSearchQueryAnswer extends ValueObject
{
    /** @var WebSearchProviderRequest The request that was sent (or answered from the cache) */
    public WebSearchProviderRequest $providerRequest;

    /** @var string|null The provider's id of the search */
    public ?string $searchId = null;

    /** @var WebSearchResultRows The ranked pages; empty for a failed query */
    public WebSearchResultRows $resultRows;

    /** @var string|null Why the query was not answered; null when it was (possibly without hits) */
    public ?string $failureReason = null;

    /** @var int|null The HTTP status the provider answered a failed query with; null without an answer */
    public ?int $providerStatusCode = null;

    /** @var bool Whether the answer came from the route's own cache */
    public bool $cached = false;

    /**
     * @param WebSearchProviderRequest $providerRequest The request the answer belongs to
     * @return static An answer without rows yet
     */
    public static function forProviderRequest(WebSearchProviderRequest $providerRequest): static
    {
        $webSearchQueryAnswer = new static();
        $webSearchQueryAnswer->providerRequest = $providerRequest;
        $webSearchQueryAnswer->resultRows = new WebSearchResultRows();
        return $webSearchQueryAnswer;
    }

    /**
     * @return bool Whether the provider answered
     */
    public function isAnswered(): bool
    {
        return $this->failureReason === null;
    }

    /**
     * @return bool Whether this answer is a billed request: it went to the provider and the provider answered
     */
    public function isBillable(): bool
    {
        return $this->isAnswered() && !$this->cached;
    }

    /**
     * @return stdClass The answer of one query on the wire: `{query, id, results, failureReason, cached}`
     */
    public function toAnswerObject(): stdClass
    {
        $answerObject = new stdClass();
        $answerObject->query = $this->providerRequest->query;
        $answerObject->id = $this->searchId;
        $answerObject->results = $this->resultRows->toAnswerObjects();
        $answerObject->failureReason = $this->failureReason;
        $answerObject->cached = $this->cached;
        return $answerObject;
    }
}
