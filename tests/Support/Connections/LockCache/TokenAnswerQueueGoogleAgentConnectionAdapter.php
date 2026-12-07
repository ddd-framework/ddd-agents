<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections\LockCache;

use DDD\Domain\AI\Services\Connections\AgentConnectionCredentialSetsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionLockCacheService;
use DDD\Domain\AI\Services\Connections\AgentConnectionSecretPayload;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use DDD\Infrastructure\Cache\Cache;
use LogicException;

/**
 * The Google adapter's real refresh path (lock, probe, re-read of the stored refresh token, store) over a test cache
 * and in-memory secrets; the token endpoint answers from `$tokenAnswersByRefreshToken`. `$rotateStoredRefreshTokenTo`
 * plays another process that rotated the stored refresh token while this one sent the old one.
 */
class TokenAnswerQueueGoogleAgentConnectionAdapter extends GoogleAgentConnectionAdapter
{
    /** @var string[] The refresh tokens sent to the token endpoint, in order */
    public array $sentRefreshTokens = [];

    public int $lockWaits = 0;

    public ?string $rotateStoredRefreshTokenTo = null;

    /**
     * @param array<string, array<string, mixed>> $tokenAnswersByRefreshToken
     */
    public function __construct(
        public Cache $lockCache,
        public InMemoryAgentConnectionCredentialSetsService $credentialSetsService,
        public array $tokenAnswersByRefreshToken
    ) {
    }

    public function refreshTokenUnderLockForTest(): AgentConnectionSecretPayload
    {
        return $this->refreshAccessTokenUnderLock();
    }

    protected function fetchTokenAnswerWithRefreshToken(string $refreshToken): array
    {
        $this->sentRefreshTokens[] = $refreshToken;
        if ($this->rotateStoredRefreshTokenTo !== null) {
            $this->credentialSetsService->storedSecretPayload = $this->credentialSetsService->storedSecretPayload->with('refreshToken', $this->rotateStoredRefreshTokenTo);
            $this->rotateStoredRefreshTokenTo = null;
        }
        return $this->tokenAnswersByRefreshToken[$refreshToken] ?? throw new LogicException("No token answer for {$refreshToken}");
    }

    protected function getCredentialSetsService(): AgentConnectionCredentialSetsService
    {
        return $this->credentialSetsService;
    }

    protected function getRefreshLockCache(): Cache
    {
        return $this->lockCache;
    }

    protected function getAgentConnectionLockCacheService(): AgentConnectionLockCacheService
    {
        return new AgentConnectionLockCacheService();
    }

    protected function waitForRefreshLock(int $milliseconds): void
    {
        $this->lockWaits++;
    }
}
