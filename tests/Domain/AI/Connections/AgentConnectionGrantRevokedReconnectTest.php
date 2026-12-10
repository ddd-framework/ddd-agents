<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionOAuthGrant;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Services\Connections\AgentConnectionConnectsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionSecretPayload;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Libs\Encrypt;
use DDD\Infrastructure\Libs\JWTPayload;
use DDD\Tests\Agents\Support\Connections\FixedAdapterAgentConnectionAdaptersService;
use DDD\Tests\Agents\Support\Connections\GrantingGoogleAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\LockCache\InMemoryAgentConnectionCredentialSetsService;
use DDD\Tests\Agents\Support\Connections\ReconnectAgentConnectionConnectsService;
use DDD\Tests\Agents\Support\Connections\ReconnectAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\RecordingAgentConnectionActionsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A connection whose grant the provider revoked (GRANT_REVOKED) is CONNECTED again after its owner consents anew: by a
 * reconsent of the row, and by a new connect of the same external account, which continues the revoked row.
 */
class AgentConnectionGrantRevokedReconnectTest extends UnitTestCase
{
    protected const int REVOKED_CONNECTION_ID = 81;
    protected const int PENDING_CONNECTION_ID = 82;
    protected const int OWNER_ACCOUNT_ID = 4;
    protected const string BROWSER_NONCE = 'the-starting-browser';
    protected const string CREDENTIALS_KEY = 'a-test-credentials-key-0123456789';

    /** @var array<string, string|false> the process environment before the test */
    protected array $processEnvironmentBefore = [];

    /** @var array<string, mixed> the signing key before the test (the hash method is a setting of the test kernel) */
    protected array $environmentBefore = [];

    protected ReconnectAgentConnectionConnectsService $connectsService;

    protected ReconnectAgentConnectionsService $agentConnectionsService;

    protected InMemoryAgentConnectionCredentialSetsService $credentialSetsService;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([JWTPayload::ENV_HASH_KEY => 'a-test-signing-key-of-sufficient-length-0123456789'] as $variableName => $testValue) {
            $this->environmentBefore[$variableName] = $_ENV[$variableName] ?? null;
            $_ENV[$variableName] = $testValue;
        }
        $credentialsKeyVariable = AgentConnectionsConfiguration::current()->getCredentialsKeyEnvironmentVariable();
        $this->processEnvironmentBefore[$credentialsKeyVariable] = getenv($credentialsKeyVariable);
        putenv($credentialsKeyVariable . '=' . self::CREDENTIALS_KEY);

        $oAuthGrant = new AgentConnectionOAuthGrant();
        $oAuthGrant->accessToken = 'access-new';
        $oAuthGrant->refreshToken = 'refresh-new';
        $oAuthGrant->expiresAtUnixTime = time() + 3600;
        $oAuthGrant->grantedScopes = ['https://www.googleapis.com/auth/gmail.readonly'];
        $oAuthGrant->externalAccountId = 'google-account-1';
        $oAuthGrant->emailAddress = 'owner@example.com';

        $this->agentConnectionsService = new ReconnectAgentConnectionsService();
        $this->credentialSetsService = new InMemoryAgentConnectionCredentialSetsService(new AgentConnectionSecretPayload(['accessToken' => 'access-old', 'refreshToken' => 'refresh-refused']), null);
        $this->connectsService = new ReconnectAgentConnectionConnectsService(
            $this->agentConnectionsService,
            new FixedAdapterAgentConnectionAdaptersService(new GrantingGoogleAgentConnectionAdapter($oAuthGrant)),
            $this->credentialSetsService,
            new RecordingAgentConnectionActionsService()
        );
        $revokedConnection = $this->buildConnection(self::REVOKED_CONNECTION_ID, AgentConnection::STATUS_GRANT_REVOKED);
        $revokedConnection->externalAccountId = 'google-account-1';
        $revokedConnection->consecutiveErrorCount = 2;
        $revokedConnection->lastErrorText = 'Google refused the refresh (invalid_grant).';
        $this->agentConnectionsService->connectionsById[self::REVOKED_CONNECTION_ID] = $revokedConnection;
    }

    protected function tearDown(): void
    {
        foreach ($this->environmentBefore as $variableName => $valueBefore) {
            if ($valueBefore === null) {
                unset($_ENV[$variableName]);
                continue;
            }
            $_ENV[$variableName] = $valueBefore;
        }
        foreach ($this->processEnvironmentBefore as $variableName => $valueBefore) {
            putenv($valueBefore === false ? $variableName : $variableName . '=' . $valueBefore);
        }
        parent::tearDown();
    }

    public function testAReconsentOfARevokedGrantConnectsTheRowAgain(): void
    {
        $agentConnection = $this->connectsService->completeOAuthConnect('GOOGLE', $this->buildState(self::REVOKED_CONNECTION_ID, true), 'code', self::BROWSER_NONCE);

        self::assertSame(self::REVOKED_CONNECTION_ID, (int)$agentConnection->id);
        self::assertSame(AgentConnection::STATUS_CONNECTED, $agentConnection->status);
        self::assertFalse($agentConnection->needsReconnect());
        self::assertSame(0, $agentConnection->consecutiveErrorCount);
        self::assertNull($agentConnection->lastErrorText);
        self::assertSame('refresh-new', $this->credentialSetsService->storedSecretPayload->get('refreshToken'), 'the new grant replaces the refused one');
        self::assertSame([AgentConnectionPermission::CAPABILITY_MAIL], $this->agentConnectionsService->ensuredCapabilities);
    }

    public function testANewConnectOfTheSameAccountContinuesTheRevokedRowConnected(): void
    {
        $this->agentConnectionsService->connectionsById[self::PENDING_CONNECTION_ID] = $this->buildConnection(self::PENDING_CONNECTION_ID, AgentConnection::STATUS_IN_PROGRESS);

        $agentConnection = $this->connectsService->completeOAuthConnect('GOOGLE', $this->buildState(self::PENDING_CONNECTION_ID, false), 'code', self::BROWSER_NONCE);

        self::assertSame(self::REVOKED_CONNECTION_ID, (int)$agentConnection->id, 'the revoked row is continued (levels, name, audit)');
        self::assertSame(AgentConnection::STATUS_CONNECTED, $agentConnection->status);
        self::assertSame(AgentConnection::STATUS_REVOKED, $this->agentConnectionsService->connectionsById[self::PENDING_CONNECTION_ID]->status, 'the pending row was merged into it');
        self::assertSame('refresh-new', $this->credentialSetsService->storedSecretPayload->get('refreshToken'));
    }

    protected function buildConnection(int $agentConnectionId, string $status): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = $agentConnectionId;
        $agentConnection->displayName = 'Work mail';
        $agentConnection->provider = AgentConnection::PROVIDER_GOOGLE;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $agentConnection->status = $status;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        return $agentConnection;
    }

    protected function buildState(int $agentConnectionId, bool $isReconsent): string
    {
        return JWTPayload::createJWTFromParameters([
            'agentConnectionId' => $agentConnectionId,
            'accountId' => self::OWNER_ACCOUNT_ID,
            'provider' => 'GOOGLE',
            'stage' => AgentConnectionsConfiguration::current()->getCurrentStage(),
            'browserNonceHash' => hash('sha256', self::BROWSER_NONCE),
            'encryptedCodeVerifier' => (string)Encrypt::encrypt('a-code-verifier', self::CREDENTIALS_KEY),
            'reconsent' => $isReconsent,
        ], expiresAt: DateTime::fromTimestamp(time() + 600), purpose: AgentConnectionConnectsService::STATE_JWT_PURPOSE);
    }
}
