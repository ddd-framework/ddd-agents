<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionOAuthGrant;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLevelRequests;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionConnectsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionSecretPayload;
use DDD\Infrastructure\Libs\JWTPayload;
use DDD\Tests\Agents\Support\Connections\FixedAdapterAgentConnectionAdaptersService;
use DDD\Tests\Agents\Support\Connections\LevelsAtConnectAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\LevelsAtConnectGoogleAgentConnectionAdapter;
use DDD\Tests\Agents\Support\Connections\LockCache\InMemoryAgentConnectionCredentialSetsService;
use DDD\Tests\Agents\Support\Connections\ReconnectAgentConnectionConnectsService;
use DDD\Tests\Agents\Support\Connections\RecordingAgentConnectionActionsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Levels chosen at an OAuth connect: the one consent asks for their scopes, the completion sets them capped at what the
 * provider granted and names each shortfall; a level above the application's ceiling refuses the start; a reconnect
 * merged into an existing row takes the chosen levels in both directions; without levels nothing changes.
 */
class AgentConnectionLevelsAtConnectTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 4;
    protected const string CREDENTIALS_KEY = 'a-test-credentials-key-0123456789';
    protected const string GMAIL_READ = 'https://www.googleapis.com/auth/gmail.readonly';
    protected const string GMAIL_COMPOSE = 'https://www.googleapis.com/auth/gmail.compose';
    protected const string GMAIL_SEND = 'https://www.googleapis.com/auth/gmail.send';
    protected const string CALENDAR_READ = 'https://www.googleapis.com/auth/calendar.readonly';
    protected const string CALENDAR_EVENTS = 'https://www.googleapis.com/auth/calendar.events';
    protected const string DRIVE_READ = 'https://www.googleapis.com/auth/drive.readonly';

    /** @var array<string, string|false> the process environment before the test */
    protected array $processEnvironmentBefore = [];

    /** @var array<string, mixed> the signing key before the test */
    protected array $environmentBefore = [];

    protected LevelsAtConnectAgentConnectionsService $agentConnectionsService;

    protected LevelsAtConnectGoogleAgentConnectionAdapter $googleAdapter;

    protected ReconnectAgentConnectionConnectsService $connectsService;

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
        $oAuthGrant->grantedScopes = [];
        $oAuthGrant->externalAccountId = 'google-account-1';
        $oAuthGrant->emailAddress = 'owner@example.com';
        $this->googleAdapter = new LevelsAtConnectGoogleAgentConnectionAdapter($oAuthGrant);
        $this->agentConnectionsService = new LevelsAtConnectAgentConnectionsService();
        $this->agentConnectionsService->oAuthAdapter = $this->googleAdapter;
        $this->connectsService = new ReconnectAgentConnectionConnectsService(
            $this->agentConnectionsService,
            new FixedAdapterAgentConnectionAdaptersService($this->googleAdapter),
            new InMemoryAgentConnectionCredentialSetsService(new AgentConnectionSecretPayload(['accessToken' => 'access-old', 'refreshToken' => 'refresh-old']), null),
            new RecordingAgentConnectionActionsService()
        );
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

    public function testTheConsentAsksForTheUnionOfTheScopesOfTheLevelsAndTheReadCapabilities(): void
    {
        $this->connectsService->startOAuthConnectWithLevels('GOOGLE', AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, self::OWNER_ACCOUNT_ID, [AgentConnectionPermission::CAPABILITY_FILES], $this->buildLevelRequests([
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
        ]), 'Work', null);

        $requestedScopes = $this->googleAdapter->requestedScopes;
        sort($requestedScopes);
        $expectedScopes = [self::GMAIL_READ, self::GMAIL_COMPOSE, self::GMAIL_SEND, self::CALENDAR_READ, self::CALENDAR_EVENTS, self::DRIVE_READ];
        sort($expectedScopes);
        self::assertSame($expectedScopes, $requestedScopes, 'every scope once: FILES to read, MAIL and CALENDAR at their levels');
        $stateParameters = JWTPayload::getParametersFromJWT($this->googleAdapter->lastState, AgentConnectionConnectsService::STATE_JWT_PURPOSE);
        self::assertSame(['MAIL' => 'SEND_WITH_APPROVAL', 'CALENDAR' => 'WRITE_WITH_APPROVAL'], (array)$stateParameters['requestedLevels'], 'the levels travel in the signed state');
    }

    public function testLevelsWithoutCapabilitiesAskOnlyForTheCapabilitiesTheyName(): void
    {
        $this->connectsService->startOAuthConnectWithLevels('GOOGLE', AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, self::OWNER_ACCOUNT_ID, [], $this->buildLevelRequests([
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_DRAFT,
        ]), null, null);

        self::assertSame([self::GMAIL_READ, self::GMAIL_COMPOSE], $this->googleAdapter->requestedScopes);
    }

    public function testACompleteGrantSetsEveryChosenLevel(): void
    {
        $this->googleAdapter->oAuthGrant->grantedScopes = [self::GMAIL_READ, self::GMAIL_COMPOSE, self::GMAIL_SEND, self::CALENDAR_READ, self::CALENDAR_EVENTS];
        $agentConnectionOAuthStart = $this->connectsService->startOAuthConnectWithLevels('GOOGLE', AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, self::OWNER_ACCOUNT_ID, [], $this->buildLevelRequests([
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
        ]), null, null);

        $agentConnectionOAuthCompletion = $this->connectsService->completeOAuthConnectWithLevelShortfalls('GOOGLE', $this->googleAdapter->lastState, 'code', $agentConnectionOAuthStart->browserNonce);

        self::assertFalse($agentConnectionOAuthCompletion->hasLevelShortfalls());
        self::assertFalse($agentConnectionOAuthCompletion->isReconsent);
        self::assertSame(AgentConnection::STATUS_CONNECTED, $agentConnectionOAuthCompletion->agentConnection->status);
        self::assertSame(['CALENDAR' => 'WRITE_WITH_APPROVAL', 'MAIL' => 'SEND_WITH_APPROVAL'], $this->agentConnectionsService->findLevelsByCapability((int)$agentConnectionOAuthCompletion->agentConnection->id));
    }

    public function testAPartialGrantConnectsAtWhatWasGrantedAndNamesEachShortfall(): void
    {
        // the person unticked "send" and the whole drive: MAIL keeps the highest step the compose scope covers
        $this->googleAdapter->oAuthGrant->grantedScopes = [self::GMAIL_READ, self::GMAIL_COMPOSE];
        $agentConnectionOAuthStart = $this->connectsService->startOAuthConnectWithLevels('GOOGLE', AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, self::OWNER_ACCOUNT_ID, [], $this->buildLevelRequests([
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
        ]), null, null);

        $agentConnectionOAuthCompletion = $this->connectsService->completeOAuthConnectWithLevelShortfalls('GOOGLE', $this->googleAdapter->lastState, 'code', $agentConnectionOAuthStart->browserNonce);

        self::assertSame(AgentConnection::STATUS_CONNECTED, $agentConnectionOAuthCompletion->agentConnection->status, 'connected at what was granted');
        self::assertSame(['MAIL' => 'DELETE_WITH_APPROVAL'], $this->agentConnectionsService->findLevelsByCapability((int)$agentConnectionOAuthCompletion->agentConnection->id));
        $levelShortfalls = $agentConnectionOAuthCompletion->levelShortfalls;
        self::assertSame(2, $levelShortfalls->count());
        $mailShortfall = $levelShortfalls->findOfCapability(AgentConnectionPermission::CAPABILITY_MAIL);
        self::assertSame([AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL, AgentConnectionPermission::LEVEL_DELETE_WITH_APPROVAL], [$mailShortfall?->requestedLevel, $mailShortfall?->grantedLevel]);
        $filesShortfall = $levelShortfalls->findOfCapability(AgentConnectionPermission::CAPABILITY_FILES);
        self::assertSame([AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, AgentConnectionPermission::LEVEL_OFF], [$filesShortfall?->requestedLevel, $filesShortfall?->grantedLevel]);
        self::assertSame('MAIL:SEND_WITH_APPROVAL:DELETE_WITH_APPROVAL,FILES:WRITE_WITH_APPROVAL:OFF', $levelShortfalls->toQueryParameterValue());
        // the old entry point answers the connection, not a refusal: only a reconsent was ever refused
        self::assertSame($agentConnectionOAuthCompletion->agentConnection->id, $agentConnectionOAuthStart->agentConnection->id);
    }

    public function testALevelAboveTheApplicationsCeilingRefusesTheStart(): void
    {
        $this->agentConnectionsService->capabilityLevelCeilings = [AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_DRAFT];

        try {
            $this->connectsService->startOAuthConnectWithLevels('GOOGLE', AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, self::OWNER_ACCOUNT_ID, [], $this->buildLevelRequests([
                AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL,
            ]), null, null);
            self::fail('a level above the ceiling must refuse the start');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame('This application allows MAIL at most at DRAFT.', $refused->getMessage());
        }
        self::assertSame([], $this->agentConnectionsService->connectionsById, 'no pending row, no consent');
        self::assertSame([], $this->googleAdapter->requestedScopes);
    }

    public function testAnUnknownLevelRefusesTheStart(): void
    {
        $this->expectException(AgentConnectionRefusedException::class);
        $this->expectExceptionMessage('Unknown capability or level: MAIL EVERYTHING.');
        $this->connectsService->startOAuthConnectWithLevels('GOOGLE', AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, self::OWNER_ACCOUNT_ID, [], $this->buildLevelRequests(['MAIL' => 'EVERYTHING']), null, null);
    }

    public function testAReconnectMergedIntoAnExistingRowTakesTheChosenLevelsInBothDirectionsCappedAtTheGrant(): void
    {
        $existingConnection = $this->buildConnection(81, AgentConnection::STATUS_CONNECTED);
        $existingConnection->externalAccountId = 'google-account-1';
        $this->agentConnectionsService->connectionsById[81] = $existingConnection;
        $this->agentConnectionsService->addPermission(81, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $this->agentConnectionsService->addPermission(81, AgentConnectionPermission::CAPABILITY_CALENDAR, AgentConnectionPermission::LEVEL_READ);
        $this->agentConnectionsService->addPermission(81, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::LEVEL_READ);
        // Google includes the scopes granted before (send); the drive stays read-only
        $this->googleAdapter->oAuthGrant->grantedScopes = [self::GMAIL_READ, self::GMAIL_COMPOSE, self::GMAIL_SEND, self::CALENDAR_READ, self::CALENDAR_EVENTS, self::DRIVE_READ];
        $agentConnectionOAuthStart = $this->connectsService->startOAuthConnectWithLevels('GOOGLE', AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, self::OWNER_ACCOUNT_ID, [], $this->buildLevelRequests([
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_READ,
            AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
        ]), null, null);

        $agentConnectionOAuthCompletion = $this->connectsService->completeOAuthConnectWithLevelShortfalls('GOOGLE', $this->googleAdapter->lastState, 'code', $agentConnectionOAuthStart->browserNonce);

        self::assertSame(81, (int)$agentConnectionOAuthCompletion->agentConnection->id, 'the consent continues the existing row');
        self::assertSame(AgentConnection::STATUS_REVOKED, $this->agentConnectionsService->connectionsById[(int)$agentConnectionOAuthStart->agentConnection->id]->status);
        self::assertSame(
            ['CALENDAR' => 'WRITE_WITH_APPROVAL', 'FILES' => 'READ', 'MAIL' => 'READ'],
            $this->agentConnectionsService->findLevelsByCapability(81),
            'MAIL lowered, CALENDAR raised, FILES capped at the grant'
        );
        self::assertSame('FILES:WRITE_WITH_APPROVAL:READ', $agentConnectionOAuthCompletion->levelShortfalls->toQueryParameterValue());
    }

    public function testWithoutLevelsTheConnectIsAsBefore(): void
    {
        $this->googleAdapter->oAuthGrant->grantedScopes = [self::GMAIL_READ, self::GMAIL_COMPOSE, self::DRIVE_READ];
        $agentConnectionOAuthStart = $this->connectsService->startOAuthConnect('GOOGLE', AgentConnection::OWNERSHIP_ACCOUNT_GRANTED, self::OWNER_ACCOUNT_ID, [AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_FILES], null, null);

        self::assertSame([self::GMAIL_READ, self::DRIVE_READ], $this->googleAdapter->requestedScopes, 'only what reading needs');
        $agentConnection = $this->connectsService->completeOAuthConnect('GOOGLE', $this->googleAdapter->lastState, 'code', $agentConnectionOAuthStart->browserNonce);

        self::assertSame(['FILES' => 'READ', 'MAIL' => 'READ'], $this->agentConnectionsService->findLevelsByCapability((int)$agentConnection->id));
        self::assertSame([], $this->agentConnectionsService->levelsSet, 'no level set beyond the initial READ');
    }

    public function testAReconsentNotGrantedInFullIsStillRefusedAndAnsweredAsDataByTheNewEntryPoint(): void
    {
        $agentConnection = $this->buildConnection(81, AgentConnection::STATUS_CONNECTED);
        $agentConnection->externalAccountId = 'google-account-1';
        $agentConnection->externalAddress = 'owner@example.com';
        $this->agentConnectionsService->connectionsById[81] = $agentConnection;
        $this->agentConnectionsService->addPermission(81, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_READ);
        $this->agentConnectionsService->addPermission(81, AgentConnectionPermission::CAPABILITY_CALENDAR, AgentConnectionPermission::LEVEL_READ);
        $this->googleAdapter->oAuthGrant->grantedScopes = [self::GMAIL_READ, self::GMAIL_COMPOSE, self::CALENDAR_READ, self::CALENDAR_EVENTS];
        $levelRequests = $this->buildLevelRequests([
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
        ]);

        $agentConnectionOAuthStart = $this->connectsService->startOAuthReconsent($agentConnection, self::OWNER_ACCOUNT_ID, $levelRequests);
        try {
            $this->connectsService->completeOAuthConnect('GOOGLE', $this->googleAdapter->lastState, 'code', $agentConnectionOAuthStart->browserNonce);
            self::fail('a reconsent not granted in full stays refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame('The provider did not grant everything for MAIL SEND_WITH_APPROVAL (a permission was unticked). The other levels are set; consent again to raise these.', $refused->getMessage());
        }
        self::assertSame(['CALENDAR' => 'WRITE_WITH_APPROVAL', 'MAIL' => 'READ'], $this->agentConnectionsService->findLevelsByCapability(81), 'MAIL stays as it was');

        $agentConnectionOAuthStart = $this->connectsService->startOAuthReconsent($agentConnection, self::OWNER_ACCOUNT_ID, $levelRequests);
        $agentConnectionOAuthCompletion = $this->connectsService->completeOAuthConnectWithLevelShortfalls('GOOGLE', $this->googleAdapter->lastState, 'code', $agentConnectionOAuthStart->browserNonce);
        self::assertTrue($agentConnectionOAuthCompletion->isReconsent);
        self::assertSame('MAIL:SEND_WITH_APPROVAL:DELETE_WITH_APPROVAL', $agentConnectionOAuthCompletion->levelShortfalls->toQueryParameterValue());
    }

    /** @param array<string, string> $levelsByCapability */
    protected function buildLevelRequests(array $levelsByCapability): AgentConnectionLevelRequests
    {
        return AgentConnectionLevelRequests::fromLevelsByCapability($levelsByCapability);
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
}
