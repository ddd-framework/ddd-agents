<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\WebSearch\Routes;

use DDD\Domain\Base\Entities\ObjectSet;

/**
 * The provider requests of ONE call of the search route, one per distinct query, in the order given.
 *
 * @property WebSearchProviderRequest[] $elements
 * @method WebSearchProviderRequest[] getElements()
 * @method WebSearchProviderRequest|null first()
 */
class WebSearchProviderRequests extends ObjectSet
{
}
