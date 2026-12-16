<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Installation\AgentInstallationFinding;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionCredentialsUnavailableException;
use DDD\Domain\AI\Services\Connections\AgentConnectionCredentialSetsService;
use DDD\Domain\AI\Services\Connections\Installation\AgentConnectionSystemSecretsInstallationCheckService;
use DDD\Tests\Agents\Presentation\Api\Agents\Conversations\RecordingWarningsLoggerDouble;
use DDD\Tests\Agents\Support\Connections\FixedSystemConnectionsSecretsInstallationCheckService;
use DDD\Tests\Agents\Support\Connections\InMemorySystemSecretCredentialSetsService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * A system connection stores the name of the environment variable it was made with; after a rename of the variable the
 * stored name is stale. The secret is read through the adapter's configured variable first, then through the stored
 * (legacy) name, logged once; with neither set the read names both, the connection is not usable, and the installation
 * check reports it. A stale stored name with a working variable is a warning of the check only.
 */
class AgentConnectionSystemSecretVariableNameTest extends IntegrationTestCase
{
    protected const int CONNECTION_ID = 4711;
    protected const string LEGACY_VARIABLE = 'AGENT_CONNECTIONS_TEST_LEGACY_SLACK_BOT_TOKEN';
    protected const string CONFIGURED_VALUE = 'configured-test-token';
    protected const string LEGACY_VALUE = 'legacy-test-token';

    protected InMemorySystemSecretCredentialSetsService $credentialSetsService;

    protected RecordingWarningsLoggerDouble $logger;

    protected string $configuredVariable = '';

    /** @var array<string, string|false> the process environment before the test */
    protected array $processEnvironmentBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->configuredVariable = (string)AgentConnectionsConfiguration::current()->getAdapterSettings(AgentConnection::PROVIDER_SLACK)->getSystemSecretEnvironmentVariable();
        self::assertNotSame('', $this->configuredVariable, 'the package configures the Slack bot token variable');
        self::assertNotSame(self::LEGACY_VARIABLE, $this->configuredVariable);
        foreach ([$this->configuredVariable, self::LEGACY_VARIABLE] as $variableName) {
            $this->processEnvironmentBefore[$variableName] = getenv($variableName);
            putenv($variableName);
        }
        $this->credentialSetsService = new InMemorySystemSecretCredentialSetsService();
        $this->credentialSetsService->storeEnvironmentReference(self::CONNECTION_ID, self::LEGACY_VARIABLE);
        $this->replaceService(AgentConnectionCredentialSetsService::class, $this->credentialSetsService);
        $this->logger = new RecordingWarningsLoggerDouble();
        static::getContainer()->set('logger', $this->logger);
    }

    protected function onTearDown(): void
    {
        foreach ($this->processEnvironmentBefore as $variableName => $valueBefore) {
            putenv($valueBefore === false ? $variableName : $variableName . '=' . $valueBefore);
        }
    }

    public function testAStaleStoredNameReadsTheConfiguredVariable(): void
    {
        putenv($this->configuredVariable . '=' . self::CONFIGURED_VALUE);
        $systemConnection = $this->buildSystemConnection();

        self::assertSame(self::CONFIGURED_VALUE, $this->credentialSetsService->readSecrets($systemConnection)->get('token'));
        self::assertSame([], $this->logger->findMessages('warning', 'legacy variable name'), 'the configured name is no legacy read');
        self::assertTrue($systemConnection->isUsable());
        self::assertSame(1, $this->credentialSetsService->rowReadCount, 'the usable check reads no row while the configured variable is set');
    }

    public function testOnlyTheLegacyVariableIsReadAndLoggedOnce(): void
    {
        putenv(self::LEGACY_VARIABLE . '=' . self::LEGACY_VALUE);
        $systemConnection = $this->buildSystemConnection();

        self::assertSame(self::LEGACY_VALUE, $this->credentialSetsService->readSecrets($systemConnection)->get('token'));
        self::assertSame(self::LEGACY_VALUE, $this->credentialSetsService->readSecrets($systemConnection)->get('token'));
        $legacyWarnings = $this->logger->findMessages('warning', 'legacy variable name');
        self::assertCount(1, $legacyWarnings, 'logged once per process and connection');
        self::assertStringContainsString(self::LEGACY_VARIABLE, $legacyWarnings[0]);
        self::assertStringNotContainsString(self::LEGACY_VALUE, $legacyWarnings[0], 'never a secret value');
        self::assertTrue($systemConnection->isUsable());
    }

    public function testNeitherVariableNamesBothAndTheConnectionIsNotUsable(): void
    {
        $systemConnection = $this->buildSystemConnection();

        try {
            $this->credentialSetsService->readSecrets($systemConnection);
            self::fail('a read without either variable throws');
        } catch (AgentConnectionCredentialsUnavailableException $unavailableException) {
            self::assertStringContainsString($this->configuredVariable, $unavailableException->getMessage());
            self::assertStringContainsString(self::LEGACY_VARIABLE, $unavailableException->getMessage());
        }
        self::assertFalse($systemConnection->isUsable(), 'CONNECTED, but its secret cannot be read here');
        self::assertTrue($systemConnection->isSystemSecretUnreadable());
        self::assertNotNull($this->credentialSetsService->findSystemSecretUnreadableText($systemConnection));
    }

    public function testAConnectionOfAPersonIsNotAskedForASystemSecret(): void
    {
        $personalConnection = $this->buildSystemConnection();
        $personalConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;

        self::assertTrue($personalConnection->isUsable());
        self::assertSame(0, $this->credentialSetsService->rowReadCount);
    }

    public function testTheInstallationCheckReportsAStaleNameAsWarningAndAMissingSecretAsBlocking(): void
    {
        $installationCheck = new FixedSystemConnectionsSecretsInstallationCheckService($this->buildSystemConnections(), [AgentConnection::PROVIDER_SLACK]);

        putenv($this->configuredVariable . '=' . self::CONFIGURED_VALUE);
        $findings = $installationCheck->findInstallationFindings()->getElements();
        self::assertCount(1, $findings);
        self::assertSame(AgentInstallationFinding::SEVERITY_WARNING, $findings[0]->severity);
        self::assertSame(AgentConnectionSystemSecretsInstallationCheckService::CHECK_NAME, $findings[0]->checkName);
        self::assertStringContainsString(self::LEGACY_VARIABLE, $findings[0]->message);
        self::assertStringContainsString($this->configuredVariable, $findings[0]->message);
        self::assertStringNotContainsString(self::CONFIGURED_VALUE, $findings[0]->message . $findings[0]->hint);

        putenv($this->configuredVariable);
        $findings = $installationCheck->findInstallationFindings()->getElements();
        self::assertCount(1, $findings);
        self::assertSame(AgentInstallationFinding::SEVERITY_BLOCKING, $findings[0]->severity);
        self::assertStringContainsString($this->configuredVariable, $findings[0]->message);
        self::assertStringContainsString(self::LEGACY_VARIABLE, $findings[0]->message);

        self::assertCount(0, (new FixedSystemConnectionsSecretsInstallationCheckService($this->buildSystemConnections(), []))->findInstallationFindings()->getElements(), 'an adapter that is not enabled is not checked');
    }

    public function testAStoredNameEqualToTheConfiguredOneIsNoFinding(): void
    {
        $this->credentialSetsService->storeEnvironmentReference(self::CONNECTION_ID, $this->configuredVariable);
        putenv($this->configuredVariable . '=' . self::CONFIGURED_VALUE);
        $installationCheck = new FixedSystemConnectionsSecretsInstallationCheckService($this->buildSystemConnections(), [AgentConnection::PROVIDER_SLACK]);

        self::assertCount(0, $installationCheck->findInstallationFindings()->getElements());
    }

    protected function buildSystemConnections(): AgentConnections
    {
        $agentConnections = AgentConnections::newInstance();
        $systemConnection = $this->buildSystemConnection();
        $agentConnections->add($systemConnection);
        return $agentConnections;
    }

    protected function buildSystemConnection(): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = self::CONNECTION_ID;
        $agentConnection->provider = AgentConnection::PROVIDER_SLACK;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_AGENT_OWNED;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->displayName = 'Slack test workspace';
        return $agentConnection;
    }
}
