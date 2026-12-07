<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionStatusConversationWidget;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionCredentialsUnavailableException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionExpiredException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionInternalFailureException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionMailAttachmentTooLargeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionResponseTooLargeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Cache\CacheCapabilityUnavailableException;
use DDD\Infrastructure\Libs\Http\OAuth\OauthTokenRefreshFailedException;
use DDD\Tests\Agents\Support\Connections\StatusRecordingProviderCallOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use LogicException;
use Throwable;
use TypeError;

/**
 * Every failure towards the provider counts toward the error counter and the auto-pause (error answers, rate limits,
 * connect refused or timed out, DNS, a closed socket); a failure on our side (the refresh lock held by another call, a
 * cache that cannot hold locks, our own bugs and refusals) leaves counter and status alone. A connection paused by its
 * provider's errors is refused with that reason and the last error, and points to the settings.
 */
class AgentConnectionProviderErrorPauseTest extends UnitTestCase
{
    protected const int CONNECTION_ID = 72;

    protected StatusRecordingProviderCallOperationsService $operationsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operationsService = new StatusRecordingProviderCallOperationsService();
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = self::CONNECTION_ID;
        $this->agentConnection->displayName = 'Team mail';
        $this->agentConnection->provider = AgentConnection::PROVIDER_GOOGLE;
        $this->agentConnection->accountId = 4;
        $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $this->operationsService->boardConnectionsService->connectionsById[self::CONNECTION_ID] = $this->agentConnection;
    }

    public function testAnInternalLockErrorFiveTimesNeitherCountsNorPauses(): void
    {
        $pauseLimit = $this->operationsService->boardConnectionsService->getPauseAfterConsecutiveErrors();
        for ($attempt = 0; $attempt < $pauseLimit; $attempt++) {
            $failureText = $this->callProviderFailingWith(new AgentConnectionInternalFailureException('Another call is refreshing the Google token of this connection; try again in a moment.'));
            self::assertStringContainsString('failed on our side', $failureText);
        }
        self::assertSame(0, $this->agentConnection->consecutiveErrorCount, 'a lock of our own is no provider error');
        self::assertSame(AgentConnection::STATUS_CONNECTED, $this->agentConnection->status);
        self::assertNull($this->agentConnection->lastErrorText);
        self::assertSame([], $this->operationsService->boardConnectionsService->executedUpdates, 'the row is not touched');
    }

    public function testFailuresOnOurSideAreNotCountedWhateverWrapsThem(): void
    {
        $ownFailures = [
            new LogicException('a bug of our own'),
            new TypeError('a bug of our own'),
            new AgentConnectionResponseTooLargeException('The IMAP answer is larger than 1000 bytes.'),
            new AgentConnectionProviderException('Google token refresh failed', previous: new AgentConnectionInternalFailureException('lock busy')),
            new AgentConnectionInternalFailureException('The IMAP answer is larger than 1000 bytes.'),
        ];
        if (class_exists(CacheCapabilityUnavailableException::class)) {   // Core 3.61.0 and later
            $ownFailures[] = new CacheCapabilityUnavailableException('Apc', 'locks', 'acquireLock', 'APCu is switched off');
            $ownFailures[] = new AgentConnectionProviderException('Google token refresh failed', previous: new CacheCapabilityUnavailableException('Apc', 'locks', 'acquireLock', 'no locks'));
        }
        foreach ($ownFailures as $ownFailure) {
            self::assertStringContainsString('failed on our side', $this->callProviderFailingWith($ownFailure), get_class($ownFailure));
        }
        self::assertSame(0, $this->agentConnection->consecutiveErrorCount);
        self::assertSame(AgentConnection::STATUS_CONNECTED, $this->agentConnection->status);
        // refusals of ours outside the gate (inside it every refusal is an audited guard refusal)
        $agentConnectionsService = $this->operationsService->boardConnectionsService;
        foreach ([new AgentConnectionCredentialsUnavailableException('This connection has no credentials. Connect it again.'),
                     new AgentConnectionMailAttachmentTooLargeException('The attachment "scan.tiff" is larger than 1000 bytes.')] as $ownRefusal) {
            self::assertSame(AgentConnectionsService::FAILURE_OUTCOME_NOT_COUNTED, $agentConnectionsService->recordProviderCallFailure($this->agentConnection, $ownRefusal), get_class($ownRefusal));
        }
        self::assertSame(0, $this->agentConnection->consecutiveErrorCount);
    }

    public function testAnImapConnectFailureFiveTimesPauses(): void
    {
        $pauseLimit = $this->operationsService->boardConnectionsService->getPauseAfterConsecutiveErrors();
        self::assertSame(5, $pauseLimit);
        for ($attempt = 1; $attempt <= $pauseLimit; $attempt++) {
            $failureText = $this->callProviderFailingWith(new AgentConnectionProviderException('IMAP connection to imap.example.org:993 failed: Connection refused'));
            self::assertStringContainsString('answered with an error', $failureText);
            self::assertSame($attempt, $this->agentConnection->consecutiveErrorCount);
        }
        self::assertSame(AgentConnection::STATUS_PAUSED, $this->agentConnection->status, 'a dead server pauses the connection');
        self::assertTrue($this->operationsService->boardConnectionsService->isPausedAfterProviderErrors($this->agentConnection));
    }

    public function testNetworkAndProviderFailuresCountAndPauseAsBefore(): void
    {
        $providerFailures = [
            new ConnectException('Could not resolve host: provider.example', new Request('GET', 'https://provider.example/api')),
            new ClientException('429 Too Many Requests', new Request('GET', 'https://slack.example/api'), new Response(429)),
            AgentConnectionProviderException::withProviderStatus('The drive provider failed (503): Backend Error', 503),
            new OauthTokenRefreshFailedException('OAuth token refresh failed without an answer', null),
            new AgentConnectionProviderException('IMAP connection closed.'),
        ];
        foreach ($providerFailures as $attempt => $providerFailure) {
            self::assertStringContainsString('answered with an error', $this->callProviderFailingWith($providerFailure), get_class($providerFailure));
            self::assertSame($attempt + 1, $this->agentConnection->consecutiveErrorCount);
        }
        self::assertSame(AgentConnection::STATUS_PAUSED, $this->agentConnection->status, 'paused at the limit');
    }

    public function testAConnectionPausedByItsProviderIsRefusedWithThatReasonAndTheSettings(): void
    {
        $this->agentConnection->status = AgentConnection::STATUS_PAUSED;
        $this->agentConnection->consecutiveErrorCount = 5;
        $this->agentConnection->lastErrorText = 'IMAP SELECT failed: A3 NO Mailbox unavailable';
        try {
            $this->operationsService->requireUsableConnectionForTest($this->createOperation());
            self::fail('a paused connection is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame(
                AgentConnectionOperationsService::buildPausedAfterProviderErrorsText($this->agentConnection) . ' ' . AgentConnectionOperationsService::CONNECTION_STATUS_SHOWN,
                $refused->getMessage()
            );
            self::assertStringContainsString('was paused after repeated errors of its provider (last: IMAP SELECT failed: A3 NO Mailbox unavailable)', $refused->getMessage());
            self::assertStringContainsString('resumes it in the connection settings', $refused->getMessage());
        }
        self::assertSame([ConnectionStatusConversationWidget::REASON_ERROR], $this->operationsService->shownStatusReasons, 'the owner sees the last error and Settings');
    }

    public function testAConnectionAPersonPausedKeepsItsRefusal(): void
    {
        $this->agentConnection->status = AgentConnection::STATUS_PAUSED;
        $this->agentConnection->consecutiveErrorCount = 0;
        try {
            $this->operationsService->requireUsableConnectionForTest($this->createOperation());
            self::fail('a paused connection is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringStartsWith('The connection "Team mail" is PAUSED and cannot be used now.', $refused->getMessage());
        }
        self::assertSame([ConnectionStatusConversationWidget::REASON_PAUSED], $this->operationsService->shownStatusReasons);
    }

    public function testTheSharedRuleCountsProviderRefusalsAndSetsTheStatusOfAnEndedGrant(): void
    {
        $agentConnectionsService = $this->operationsService->boardConnectionsService;
        self::assertSame(AgentConnectionsService::FAILURE_OUTCOME_NOT_COUNTED, $agentConnectionsService->recordProviderCallFailure($this->agentConnection, new AgentConnectionInternalFailureException('lock busy'), 'trigger poll'));
        self::assertSame(0, $this->agentConnection->consecutiveErrorCount);
        self::assertSame(AgentConnectionsService::FAILURE_OUTCOME_COUNTED, $agentConnectionsService->recordProviderCallFailure($this->agentConnection, new AgentConnectionRefusedException('The IMAP server refused the login.'), 'trigger poll'));
        self::assertSame(1, $this->agentConnection->consecutiveErrorCount, 'a refused login is the provider\'s answer');
        self::assertSame('trigger poll: The IMAP server refused the login.', $this->agentConnection->lastErrorText);
        self::assertFalse($agentConnectionsService->isInternalProviderCallFailure(new AgentConnectionRefusedException('Mail host not found')));
        self::assertFalse($agentConnectionsService->isInternalProviderCallFailure(new AgentConnectionExpiredException('expired')));
    }

    protected function callProviderFailingWith(Throwable $failure): string
    {
        try {
            $this->operationsService->callProviderForTest($this->createOperation(), static fn() => throw $failure);
        } catch (AgentConnectionProviderException $providerFailure) {
            return $providerFailure->getMessage();
        }
        self::fail('the failure reaches the tool');
    }

    protected function createOperation(): AgentConnectionOperation
    {
        return AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, 'READ', 'searchMail', 4, null);
    }
}
