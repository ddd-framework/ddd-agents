<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Connections;

/**
 * The provider refused a call because the app was installed without a scope it needs (Slack `missing_scope`). Still a
 * provider error for every caller that does not catch it ({@see AgentConnectionProviderException}); the admin reads of
 * the workspace ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionSlackWorkspaceService}) degrade on it and do
 * not count it against the connection: the app has to be installed again with the scope.
 */
class AgentConnectionMissingScopeException extends AgentConnectionProviderException
{
    /** @var string[] The scopes the provider named as missing (Slack's `needed`), empty when it named none */
    protected array $neededScopes = [];

    /** @param string[] $neededScopes */
    public static function forNeededScopes(string $message, array $neededScopes): static
    {
        $exception = static::withProviderStatus($message, 200);
        $exception->neededScopes = array_values(array_filter(array_map('trim', $neededScopes), static fn (string $scope): bool => $scope !== ''));
        return $exception;
    }

    /** @return string[] */
    public function getNeededScopes(): array
    {
        return $this->neededScopes;
    }
}
