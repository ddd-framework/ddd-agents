<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

use Throwable;

/**
 * The provider answered that the caller sends too many requests (HTTP 429, Slack `ratelimited`), with the seconds it
 * asks to wait (`Retry-After`). A provider error like any other ({@see AgentConnectionProviderException}: counted
 * against the connection); a caller that repeats the call waits {@see getRetryAfterSeconds()} first.
 */
class AgentConnectionRateLimitedException extends AgentConnectionProviderException
{
    /** @var int The wait the provider asked for when it named none */
    public const int DEFAULT_RETRY_AFTER_SECONDS = 30;

    /** @var int The longest wait taken from a provider's answer (a broken header never blocks for hours) */
    public const int MAXIMUM_RETRY_AFTER_SECONDS = 3600;

    protected int $retryAfterSeconds = self::DEFAULT_RETRY_AFTER_SECONDS;

    public static function afterSeconds(string $message, ?int $retryAfterSeconds, ?Throwable $previous = null): static
    {
        $exception = static::withProviderStatus($message, 429, $previous);
        $exception->retryAfterSeconds = max(1, min(static::MAXIMUM_RETRY_AFTER_SECONDS, $retryAfterSeconds ?? static::DEFAULT_RETRY_AFTER_SECONDS));
        return $exception;
    }

    /** The seconds the provider asked to wait before the next call */
    public function getRetryAfterSeconds(): int
    {
        return $this->retryAfterSeconds;
    }
}
