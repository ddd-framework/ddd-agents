<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionStatusConversationWidget;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderAnsweredException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Infrastructure\Libs\Http\OAuth\OauthTokenRefreshFailedException;
use DDD\Tests\Agents\Support\Connections\StatusRecordingProviderCallOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Only what the provider answered counts toward the error counter and the auto-pause: an HTTP error response, a
 * provider's error answer, a token refresh the endpoint answered. A failure of our own (a lock held by another call, a
 * cache without locks, our own exception, a connect timeout) leaves counter and status alone. A connection paused by
 * its provider's errors is refused with that reason and the last error, and points to the settings.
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
            $failureText = $this->callProviderFailingWith(new AgentConnectionProviderException('Another call is refreshing the Google token of this connection; try again in a moment.'));
            self::assertStringContainsString('failed before an answer', $failureText);
        }
        self::assertSame(0, $this->agentConnection->consecutiveErrorCount, 'a lock of our own is no provider error');
        self::assertSame(AgentConnection::STATUS_CONNECTED, $this->agentConnection->status);
        self::assertNull($this->agentConnection->lastErrorText);
        self::assertSame([], $this->operationsService->boardConnectionsService->executedUpdates, 'the row is not touched');
    }

    public function testFailuresOfOurOwnAreNotCountedWhateverTheirType(): void
    {
        $connectTimeout = new ConnectException('Connection timed out', new Request('GET', 'https://provider.example/api'));
        $ownFailures = [
            new RuntimeException('APCu is switched off: no locks'),
            new LogicException('a bug of our own'),
            $connectTimeout,
            new OauthTokenRefreshFailedException('OAuth token refresh failed without an answer', null, $connectTimeout),
            new AgentConnectionProviderException('The drive provider did not answer: timeout', previous: $connectTimeout),
        ];
        foreach ($ownFailures as $ownFailure) {
            $this->callProviderFailingWith($ownFailure);
        }
        self::assertSame(0, $this->agentConnection->consecutiveErrorCount);
        self::assertSame(AgentConnection::STATUS_CONNECTED, $this->agentConnection->status);
    }

    public function testAProviderErrorFiveTimesPausesAsBefore(): void
    {
        $pauseLimit = $this->operationsService->boardConnectionsService->getPauseAfterConsecutiveErrors();
        self::assertSame(5, $pauseLimit);
        $providerAnswers = [
            new AgentConnectionProviderAnsweredException('IMAP SELECT failed: A3 NO Mailbox unavailable'),
            new ClientException('429 Too Many Requests', new Request('GET', 'https://slack.example/api'), new Response(429)),
            AgentConnectionProviderException::withProviderStatus('The drive provider failed (503): Backend Error', 503),
            new OauthTokenRefreshFailedException('failed (503)', 503),
            new AgentConnectionProviderException('Slack chat.postMessage failed', previous: new ClientException('500', new Request('POST', 'https://slack.example/api'), new Response(500))),
        ];
        foreach ($providerAnswers as $attempt => $providerAnswer) {
            $failureText = $this->callProviderFailingWith($providerAnswer);
            self::assertStringContainsString('answered with an error', $failureText, get_class($providerAnswer));
            self::assertSame($attempt + 1, $this->agentConnection->consecutiveErrorCount);
        }
        self::assertSame(AgentConnection::STATUS_PAUSED, $this->agentConnection->status, 'paused at the limit');
        self::assertTrue($this->operationsService->boardConnectionsService->isPausedAfterProviderErrors($this->agentConnection));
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

    public function testTheCallersOutsideTheGateCountOnlyProviderAnswers(): void
    {
        $agentConnectionsService = $this->operationsService->boardConnectionsService;
        self::assertFalse($agentConnectionsService->recordProviderCallFailure($this->agentConnection, new RuntimeException('lock busy'), 'trigger poll'));
        self::assertSame(0, $this->agentConnection->consecutiveErrorCount);
        self::assertTrue($agentConnectionsService->recordProviderCallFailure($this->agentConnection, new AgentConnectionProviderAnsweredException('Slack chat.postMessage answered channel_not_found.'), 'thread reply'));
        self::assertSame(1, $this->agentConnection->consecutiveErrorCount);
        self::assertSame('thread reply: Slack chat.postMessage answered channel_not_found.', $this->agentConnection->lastErrorText);
        self::assertInstanceOf(AgentConnectionsService::class, $agentConnectionsService);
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
