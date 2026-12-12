<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\WebSearch\Routes;

use DDD\Domain\Base\Entities\ObjectSet;
use stdClass;

/**
 * The ranked pages of ONE query, in the provider's order.
 *
 * @property WebSearchResultRow[] $elements
 * @method WebSearchResultRow[] getElements()
 */
class WebSearchResultRows extends ObjectSet
{
    /**
     * @param mixed $providerRows The provider's `results` (a list of objects; anything else is skipped)
     * @return static The rows
     */
    public static function fromProviderRows(mixed $providerRows): static
    {
        $webSearchResultRows = new static();
        foreach (is_array($providerRows) ? $providerRows : [] as $providerRow) {
            if (is_object($providerRow)) {
                $webSearchResultRow = WebSearchResultRow::fromProviderRow($providerRow);
                $webSearchResultRows->add($webSearchResultRow);
            }
        }
        return $webSearchResultRows;
    }

    /**
     * @return stdClass[] The rows on the wire, in order
     */
    public function toAnswerObjects(): array
    {
        $answerObjects = [];
        foreach ($this->getElements() as $webSearchResultRow) {
            $answerObjects[] = $webSearchResultRow->toAnswerObject();
        }
        return $answerObjects;
    }
}
