<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionExpiredException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionGrantRevokedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionSecretPayload;
use DDD\Infrastructure\Libs\Http\OAuth\OauthTokenRefreshFailedException;
use DDD\Infrastructure\Libs\Http\OAuth\OauthTokenRefreshRefusedException;
use DDD\Tests\Agents\Support\Connections\LockCache\InMemoryAgentConnectionCredentialSetsService;
use DDD\Tests\Agents\Support\Connections\LockCache\InMemoryLockAndCounterCacheDouble;
use DDD\Tests\Agents\Support\Connections\LockCache\TokenAnswerQueueGoogleAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\ProviderCallAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;
use RuntimeException;
use Throwable;

/**
 * A refused refresh of the grant (OAuth `invalid_grant`, Core's {@see OauthTokenRefreshRefusedException}) is
 * GRANT_REVOKED, distinct from EXPIRED (no refresh token) and from a transient failure (network, 5xx: the error count,
 * the status stays). Rows stored as EXPIRED before read as before.
 */
class AgentConnectionGrantRevokedTest extends UnitTestCase
{
    protected const int CONNECTION_ID = 71;

    protected ProviderCallAgentConnectionOperationsService $operationsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operationsService = new ProviderCallAgentConnectionOperationsService();
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = self::CONNECTION_ID;
        $this->agentConnection->displayName = 'Work mail';
        $this->agentConnection->provider = AgentConnection::PROVIDER_GOOGLE;
        $this->agentConnection->accountId = 4;
        $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $this->operationsService->boardConnectionsService->connectionsById[self::CONNECTION_ID] = $this->agentConnection;
    }

    public function testARefusalOfTheRefreshMarksTheGrantRevokedAndRefusesWithItsOwnText(): void
    {
        foreach ([new AgentConnectionGrantRevokedException('Google refused the refresh (invalid_grant): connect again.'), new OauthTokenRefreshRefusedException('refused (400)', 400)] as $refusal) {
            $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
            $refusedText = $this->callProviderFailingWith($refusal);
            self::assertSame(AgentConnection::STATUS_GRANT_REVOKED, $this->agentConnection->status, get_class($refusal));
            self::assertTrue($this->agentConnection->needsReconnect());
            self::assertSame(AgentConnectionOperationsService::buildGrantRevokedText($this->agentConnection), $refusedText);
            self::assertStringContainsString('revoked at the provider', $refusedText);
            self::assertSame('grant revoked', $this->operationsService->recordingActionsService->lastRecordedAction()?->outcomeText);
            self::assertSame(AgentConnectionAction::OUTCOME_FAILED, $this->operationsService->recordingActionsService->lastRecordedAction()?->outcome);
        }
    }

    public function testAMissingRefreshTokenStaysExpired(): void
    {
        $refusedText = $this->callProviderFailingWith(new AgentConnectionExpiredException('No refresh token: connect again.'));
        self::assertSame(AgentConnection::STATUS_EXPIRED, $this->agentConnection->status);
        self::assertStringContainsString('has expired', $refusedText);
        self::assertTrue($this->agentConnection->needsReconnect());
    }

    public function testATransientFailureOfTheRefreshKeepsTheStatus(): void
    {
        $failures = [
            [new OauthTokenRefreshFailedException('failed (503)', 503), 'answered with an error'],
            [new AgentConnectionProviderException('Google token refresh failed: timeout'), 'failed before an answer'],
            [new RuntimeException('network'), 'failed before an answer'],
        ];
        foreach ($failures as [$failure, $expectedText]) {
            try {
                $this->operationsService->callProviderForTest($this->createOperation(), static fn() => throw $failure);
                self::fail('a failure reaches the tool');
            } catch (AgentConnectionProviderException $providerFailure) {
                self::assertStringContainsString($expectedText, $providerFailure->getMessage());
            }
            self::assertSame(AgentConnection::STATUS_CONNECTED, $this->agentConnection->status, get_class($failure));
        }
        self::assertSame(1, $this->agentConnection->consecutiveErrorCount, 'only the answered refresh failure counts');
        self::assertFalse($this->agentConnection->needsReconnect());
    }

    public function testADisconnectedConnectionStaysDisconnectedAndAnExpiredOneBecomesRevoked(): void
    {
        $this->agentConnection->status = AgentConnection::STATUS_REVOKED;
        $this->callProviderFailingWith(new AgentConnectionGrantRevokedException('refused'));
        self::assertSame(AgentConnection::STATUS_REVOKED, $this->agentConnection->status);

        $this->agentConnection->status = AgentConnection::STATUS_EXPIRED;
        $this->callProviderFailingWith(new AgentConnectionGrantRevokedException('refused'));
        self::assertSame(AgentConnection::STATUS_GRANT_REVOKED, $this->agentConnection->status);
    }

    public function testTheGateRefusesARevokedGrantAndAnExpiredOneEachWithItsText(): void
    {
        $this->agentConnection->status = AgentConnection::STATUS_GRANT_REVOKED;
        try {
            $this->operationsService->requireUsableConnectionForTest($this->createOperation());
            self::fail('a revoked grant is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame(AgentConnectionOperationsService::buildGrantRevokedText($this->agentConnection), $refused->getMessage());
        }
        // a row stored as EXPIRED before 0.25.0 (also a refused refresh then) reads as before
        $this->agentConnection->status = AgentConnection::STATUS_EXPIRED;
        try {
            $this->operationsService->requireUsableConnectionForTest($this->createOperation());
            self::fail('an expired grant is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame('The connection "Work mail" has expired: its owner must connect it again in the connection settings.', $refused->getMessage());
        }
        self::assertContains(AgentConnection::STATUS_EXPIRED, AgentConnection::STATUSES);
        self::assertContains(AgentConnection::STATUS_GRANT_REVOKED, AgentConnection::STATUSES);
        self::assertSame([AgentConnection::STATUS_EXPIRED, AgentConnection::STATUS_GRANT_REVOKED], AgentConnection::RECONNECT_NEEDED_STATUSES);
    }

    public function testARevokedGrantIsStillAnExpiredOneForExistingCatches(): void
    {
        self::assertInstanceOf(AgentConnectionExpiredException::class, new AgentConnectionGrantRevokedException('refused'));
    }

    public function testGoogleTellsARefusedRefreshFromAFailedOne(): void
    {
        $refusedAdapter = $this->createGoogleAdapterAnswering(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.']);
        try {
            $refusedAdapter->refreshAccessToken(new AgentConnectionSecretPayload(['refreshToken' => 'refresh-1']));
            self::fail('invalid_grant is a refusal');
        } catch (AgentConnectionGrantRevokedException $refused) {
            self::assertStringContainsString('invalid_grant', $refused->getMessage());
        }
        $failedAdapter = $this->createGoogleAdapterAnswering(['error' => 'temporarily_unavailable']);
        try {
            $failedAdapter->refreshAccessToken(new AgentConnectionSecretPayload(['refreshToken' => 'refresh-1']));
            self::fail('another error is a failure');
        } catch (AgentConnectionGrantRevokedException) {
            self::fail('only a refusal revokes');
        } catch (AgentConnectionProviderException $failure) {
            self::assertStringContainsString('temporarily_unavailable', $failure->getMessage());
        }
        try {
            $refusedAdapter->refreshAccessToken(new AgentConnectionSecretPayload([]));
            self::fail('no refresh token expires');
        } catch (AgentConnectionGrantRevokedException) {
            self::fail('a missing refresh token is no refusal');
        } catch (AgentConnectionExpiredException $expired) {
            self::assertStringContainsString('No refresh token', $expired->getMessage());
        }
    }

    public function testARefusedRefreshOnACacheThatRefusesLocksMarksTheGrantRevoked(): void
    {
        foreach ([true, false] as $cacheRefusesLocks) {
            $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
            $lockCache = new InMemoryLockAndCounterCacheDouble();
            $lockCache->refusesEveryLockAndCounter = $cacheRefusesLocks;
            $googleAdapter = $this->createRefreshingGoogleAdapter($lockCache, ['refresh-1' => ['error' => 'invalid_grant']]);

            $refusedText = $this->callProviderFailingWith($this->captureRefreshFailure($googleAdapter));

            self::assertSame(AgentConnection::STATUS_GRANT_REVOKED, $this->agentConnection->status, $cacheRefusesLocks ? 'without the lock' : 'under the lock');
            self::assertSame(AgentConnectionOperationsService::buildGrantRevokedText($this->agentConnection), $refusedText);
            self::assertSame(['refresh-1'], $googleAdapter->sentRefreshTokens, 'the stored refresh token was re-read and is the refused one');
            self::assertSame(0, $googleAdapter->lockWaits, 'no wait for a lock nobody holds');
            self::assertSame(0, $googleAdapter->credentialSetsService->storeCount);
            self::assertSame([], $lockCache->lockTokensByKey, 'no lock left behind');
        }
    }

    public function testATransientRefreshFailureOnACacheThatRefusesLocksKeepsTheStatus(): void
    {
        $lockCache = new InMemoryLockAndCounterCacheDouble();
        $lockCache->refusesEveryLockAndCounter = true;
        $googleAdapter = $this->createRefreshingGoogleAdapter($lockCache, ['refresh-1' => ['error' => 'temporarily_unavailable']]);
        $refreshFailure = $this->captureRefreshFailure($googleAdapter);
        self::assertNotInstanceOf(AgentConnectionGrantRevokedException::class, $refreshFailure);

        try {
            $this->operationsService->callProviderForTest($this->createOperation(), static fn() => throw $refreshFailure);
            self::fail('a failure reaches the tool');
        } catch (AgentConnectionRefusedException) {
            self::fail('a transient failure refuses nothing');
        } catch (AgentConnectionProviderException $providerFailure) {
            self::assertStringContainsString('answered with an error', $providerFailure->getMessage());
        }
        self::assertSame(AgentConnection::STATUS_CONNECTED, $this->agentConnection->status);
        self::assertSame(1, $this->agentConnection->consecutiveErrorCount);
        self::assertSame(['refresh-1'], $googleAdapter->sentRefreshTokens, 'a failure re-reads nothing');
    }

    public function testARefreshTokenRotatedMeanwhileIsUsedWithoutTheLockInsteadOfRevokingTheGrant(): void
    {
        $lockCache = new InMemoryLockAndCounterCacheDouble();
        $lockCache->refusesEveryLockAndCounter = true;
        $googleAdapter = $this->createRefreshingGoogleAdapter($lockCache, [
            'refresh-1' => ['error' => 'invalid_grant'],
            'refresh-2' => ['access_token' => 'access-2', 'expires_in' => 3600],
        ]);
        $googleAdapter->rotateStoredRefreshTokenTo = 'refresh-2';

        $secretPayload = $googleAdapter->refreshTokenUnderLockForTest();

        self::assertSame('access-2', $secretPayload->get('accessToken'));
        self::assertSame('refresh-2', $secretPayload->get('refreshToken'));
        self::assertSame(['refresh-1', 'refresh-2'], $googleAdapter->sentRefreshTokens);
        self::assertSame(1, $googleAdapter->credentialSetsService->storeCount);
        self::assertSame(AgentConnection::STATUS_CONNECTED, $this->agentConnection->status);
    }

    /**
     * A Google adapter bound to the test's connection whose stored token is due (refresh token `refresh-1`), its lock in
     * `$lockCache`, its token endpoint answering `$tokenAnswersByRefreshToken`
     *
     * @param array<string, array<string, mixed>> $tokenAnswersByRefreshToken
     */
    protected function createRefreshingGoogleAdapter(InMemoryLockAndCounterCacheDouble $lockCache, array $tokenAnswersByRefreshToken): TokenAnswerQueueGoogleAgentConnectionAdapter
    {
        $credentialSetsService = new InMemoryAgentConnectionCredentialSetsService(
            new AgentConnectionSecretPayload(['accessToken' => 'access-1', 'refreshToken' => 'refresh-1']),
            time() - 60
        );
        return (new TokenAnswerQueueGoogleAgentConnectionAdapter($lockCache, $credentialSetsService, $tokenAnswersByRefreshToken))
            ->forConnection($this->agentConnection);
    }

    /** The failure of the adapter's token refresh */
    protected function captureRefreshFailure(TokenAnswerQueueGoogleAgentConnectionAdapter $googleAdapter): Throwable
    {
        try {
            $googleAdapter->refreshTokenUnderLockForTest();
        } catch (Throwable $refreshFailure) {
            return $refreshFailure;
        }
        self::fail('the refresh fails');
    }

    /** Calls the provider through the gate with a failing call; returns the refusal's text */
    protected function callProviderFailingWith(Throwable $failure): string
    {
        try {
            $this->operationsService->callProviderForTest($this->createOperation(), static fn() => throw $failure);
        } catch (AgentConnectionRefusedException $refused) {
            return $refused->getMessage();
        }
        self::fail('the gate refuses');
    }

    protected function createOperation(): AgentConnectionOperation
    {
        return AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, 'READ', 'searchMail', 4, null);
    }

    /** A Google adapter whose token endpoint answers `$tokenAnswer` */
    protected function createGoogleAdapterAnswering(array $tokenAnswer): GoogleAgentConnectionAdapter
    {
        return new class ($tokenAnswer) extends GoogleAgentConnectionAdapter {
            public function __construct(protected array $tokenAnswer)
            {
            }

            protected function fetchTokenAnswerWithRefreshToken(string $refreshToken): array
            {
                return $this->tokenAnswer;
            }
        };
    }
}
