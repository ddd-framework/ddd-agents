<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\WebSearch\Routes;

use DDD\Domain\Base\Entities\ValueObject;
use stdClass;

/**
 * ONE ranked page of the search provider's answer, with the fields the web research client reads
 * ({@see \DDD\Domain\AI\Entities\WebSearch\WebSearchHit::fromSearchResultRow()}). The texts are foreign: the client marks
 * them as untrusted for the model.
 */
class WebSearchResultRow extends ValueObject
{
    /** @var string|null The page title */
    public ?string $title = null;

    /** @var string|null The page URL */
    public ?string $url = null;

    /** @var string|null The engine's query-relevant excerpts */
    public ?string $snippet = null;

    /** @var string|null The publication day as the engine sent it */
    public ?string $date = null;

    /** @var string|null The last crawl as the engine sent it (`last_updated` on the wire) */
    public ?string $lastUpdated = null;

    /**
     * @param object $providerRow A row of the provider's `results` (or of the route's cache)
     * @return static The row with every known field that is a text
     */
    public static function fromProviderRow(object $providerRow): static
    {
        $webSearchResultRow = new static();
        $webSearchResultRow->title = is_string($providerRow->title ?? null) ? $providerRow->title : null;
        $webSearchResultRow->url = is_string($providerRow->url ?? null) ? $providerRow->url : null;
        $webSearchResultRow->snippet = is_string($providerRow->snippet ?? null) ? $providerRow->snippet : null;
        $webSearchResultRow->date = is_string($providerRow->date ?? null) ? $providerRow->date : null;
        $webSearchResultRow->lastUpdated = is_string($providerRow->last_updated ?? null) ? $providerRow->last_updated : null;
        return $webSearchResultRow;
    }

    /**
     * @return stdClass The row on the wire: `{title, url, snippet, date, last_updated}` (the provider's names)
     */
    public function toAnswerObject(): stdClass
    {
        $answerObject = new stdClass();
        $answerObject->title = $this->title;
        $answerObject->url = $this->url;
        $answerObject->snippet = $this->snippet;
        $answerObject->date = $this->date;
        $answerObject->last_updated = $this->lastUpdated;
        return $answerObject;
    }
}
