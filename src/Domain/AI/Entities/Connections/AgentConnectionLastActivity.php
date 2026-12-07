<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Connections;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * When something last happened under one key of a connection: a channel id (a message received or posted there) or an
 * account id as text (a thread the account opened). Read from the stored threads and audit rows, never the provider.
 */
class AgentConnectionLastActivity extends ValueObject
{
    /** @var string The channel id, or the account id as text */
    public string $key = '';

    public ?DateTime $lastActiveAt = null;

    public static function of(string $key, ?DateTime $lastActiveAt): static
    {
        $agentConnectionLastActivity = static::newInstance();
        $agentConnectionLastActivity->key = $key;
        $agentConnectionLastActivity->lastActiveAt = $lastActiveAt;
        return $agentConnectionLastActivity;
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->key);
    }
}
