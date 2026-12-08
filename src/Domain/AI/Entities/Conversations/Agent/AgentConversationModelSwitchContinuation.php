<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The rest of a request that came together with a model switch, waiting for the run on the new model
 * ({@see \DDD\Domain\AI\Services\Conversations\Agent\AgentConversationModelSwitchContinuationsService}).
 */
class AgentConversationModelSwitchContinuation extends ValueObject
{
    /** @var string The display name of the model the conversation switched to */
    public string $modelDisplayName = '';

    /** @var string The rest of the request, as the agent passed it along at the switch (model text, capped) */
    public string $restOfRequest = '';

    /** @var int[] The chat threads (Slack) that wait for the answer of the continuation */
    public array $chatThreadIds = [];

    /**
     * @param int[] $chatThreadIds
     */
    public static function create(string $modelDisplayName, string $restOfRequest, array $chatThreadIds): static
    {
        $continuation = new static();
        $continuation->modelDisplayName = $modelDisplayName;
        $continuation->restOfRequest = $restOfRequest;
        $continuation->chatThreadIds = array_values(array_map('intval', $chatThreadIds));
        return $continuation;
    }

    /** The form kept in the cache (a plain array: the cache marshaller of another process reads it without classes) */
    public function toCacheValue(): array
    {
        return ['model' => $this->modelDisplayName, 'rest' => $this->restOfRequest, 'threadIds' => $this->chatThreadIds];
    }

    /** The continuation a cache value holds; null for a miss or another value */
    public static function fromCacheValue(mixed $cacheValue): ?static
    {
        if (!is_array($cacheValue) || trim((string)($cacheValue['rest'] ?? '')) === '') {
            return null;
        }
        return static::create((string)($cacheValue['model'] ?? ''), (string)$cacheValue['rest'], is_array($cacheValue['threadIds'] ?? null) ? $cacheValue['threadIds'] : []);
    }
}
