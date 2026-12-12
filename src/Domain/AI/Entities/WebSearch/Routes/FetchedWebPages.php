<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\WebSearch\Routes;

use DDD\Domain\Base\Entities\ObjectSet;
use stdClass;

/**
 * The pages of ONE call of the page route, one {@see FetchedWebPage} per URL in the order asked; a page that could not
 * be read is an element with its reason, never missing.
 *
 * @property FetchedWebPage[] $elements
 * @method FetchedWebPage[] getElements()
 * @method FetchedWebPage|null first()
 */
class FetchedWebPages extends ObjectSet
{
    /**
     * @return stdClass[] The pages on the wire, in order (the route's `pages` list)
     */
    public function toAnswerObjects(): array
    {
        $answerObjects = [];
        foreach ($this->getElements() as $fetchedWebPage) {
            $answerObjects[] = $fetchedWebPage->toAnswerObject();
        }
        return $answerObjects;
    }
}
