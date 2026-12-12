<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\WebSearch\Routes;

use DDD\Domain\Base\Entities\ObjectSet;
use stdClass;

/**
 * The answers of ONE call of the search route, one per provider request, in the same order.
 *
 * @property WebSearchQueryAnswer[] $elements
 * @method WebSearchQueryAnswer[] getElements()
 * @method WebSearchQueryAnswer|null first()
 */
class WebSearchQueryAnswers extends ObjectSet
{
    /**
     * @return int How many of the answers were billed by the provider (never a cache hit or a failure)
     */
    public function countBillableRequests(): int
    {
        $billableRequests = 0;
        foreach ($this->getElements() as $webSearchQueryAnswer) {
            if ($webSearchQueryAnswer->isBillable()) {
                $billableRequests++;
            }
        }
        return $billableRequests;
    }

    /**
     * @return stdClass[] The answers on the wire, in order (the route's `queries` list)
     */
    public function toAnswerObjects(): array
    {
        $answerObjects = [];
        foreach ($this->getElements() as $webSearchQueryAnswer) {
            $answerObjects[] = $webSearchQueryAnswer->toAnswerObject();
        }
        return $answerObjects;
    }
}
