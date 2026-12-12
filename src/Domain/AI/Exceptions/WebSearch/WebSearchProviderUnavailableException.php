<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\WebSearch;

use DDD\Infrastructure\Exceptions\Exception;
use Symfony\Component\HttpFoundation\Response;

/**
 * Service Unavailable (HTTP 503) of a host's search route: the request is fine, but the search provider cannot be
 * asked here (no provider key in the environment) or did not answer the only query of the call. The web research
 * client ({@see \DDD\Domain\AI\Repo\Argus\WebSearch\ArgusWebSearchHitList}) reads a non-2xx answer as an unanswered
 * query and never caches it. Core has no exception for 503; this one derives from Core's base exception, whose
 * `$defaultCode` the exception listener answers with.
 */
class WebSearchProviderUnavailableException extends Exception
{
    protected static int $defaultCode = Response::HTTP_SERVICE_UNAVAILABLE;
}
