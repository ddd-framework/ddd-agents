<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

use Throwable;

/**
 * The provider's HTTP status of a refusal or failure, as a typed field the adapters set where the provider answered
 * one (Google Drive: 403, 404 …): a caller decides by it (a folder gone, access withdrawn) instead of reading the
 * sentence. Null when no provider answer stands behind the exception (a guard, a limit, the network). Not part of an
 * error answer's JSON (protected).
 */
trait AgentConnectionProviderStatusTrait
{
    /** @var int|null The provider's HTTP status, null when none was answered */
    protected ?int $providerStatus = null;

    /** The exception with the provider's status */
    public static function withProviderStatus(string $message, ?int $providerStatus, ?Throwable $previous = null): static
    {
        $exception = new static($message, previous: $previous);
        $exception->providerStatus = $providerStatus;
        return $exception;
    }

    public function getProviderStatus(): ?int
    {
        return $this->providerStatus;
    }

    /**
     * The provider's status of a throwable or of the first exception before it that carries one (the connection gate
     * wraps a provider's failure into its own exception)
     */
    public static function findProviderStatusOf(Throwable $throwable): ?int
    {
        for ($current = $throwable; $current !== null; $current = $current->getPrevious()) {
            if (($current instanceof AgentConnectionRefusedException || $current instanceof AgentConnectionProviderException) && $current->getProviderStatus() !== null) {
                return $current->getProviderStatus();
            }
        }
        return null;
    }
}
