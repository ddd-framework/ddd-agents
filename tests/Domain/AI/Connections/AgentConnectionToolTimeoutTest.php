<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionProviderException;
use DDD\Domain\AI\Exceptions\Conversations\AgentRunClaimLostException;
use DDD\Domain\AI\Exceptions\Conversations\AgentToolExecutionTimeoutException;
use DDD\Domain\AI\Services\Connections\Adapters\Google\GoogleAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionSecretPayload;
use DDD\Infrastructure\Logging\IssuesFingerprintBuilder;
use DDD\Tests\Agents\Presentation\Services\IssueIdStubbedToolExecutor;
use DDD\Tests\Agents\Support\Connections\ProviderCallAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use RuntimeException;
use Throwable;

/**
 * The tool's time limit inside a provider call: the connection gate and the adapters let
 * {@see AgentToolExecutionTimeoutException} pass as itself (also when an adapter wrapped it), so the model reads the
 * timeout text, never "an internal error occurred"; the timeout is neither counted against the connection nor logged as
 * a provider error. A provider error that is logged keeps its causes apart in the issues group.
 */
class AgentConnectionToolTimeoutTest extends UnitTestCase
{
    protected const int CONNECTION_ID = 72;

    protected ProviderCallAgentConnectionOperationsService $operationsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operationsService = new ProviderCallAgentConnectionOperationsService();
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = self::CONNECTION_ID;
        $this->agentConnection->displayName = 'Team drive';
        $this->agentConnection->provider = AgentConnection::PROVIDER_GOOGLE;
        $this->agentConnection->accountId = 4;
        $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $this->operationsService->boardConnectionsService->connectionsById[self::CONNECTION_ID] = $this->agentConnection;
    }

    public function testATimeoutInsideTheProviderCallReachesTheModelAsTheTimeoutText(): void
    {
        $executionTimeout = new AgentToolExecutionTimeoutException('findFiles', 60);

        $thrown = $this->callProviderCatching(static fn() => throw $executionTimeout);

        self::assertSame($executionTimeout, $thrown, 'the timeout itself, not wrapped as a provider error');
        $toolExecutor = new IssueIdStubbedToolExecutor();
        self::assertSame(
            "Execution failed for Tool 'findFiles': tool 'findFiles' exceeded the 60s execution timeout and was aborted — the underlying call (likely a stuck external API) did not return.",
            $toolExecutor->callBuildToolFailureText('findFiles', $thrown)
        );
        self::assertSame([], $toolExecutor->loggedMessages, 'a timeout is no issue');
        self::assertSame(0, (int)($this->agentConnection->consecutiveErrorCount ?? 0), 'never counted against the connection');
        self::assertSame(AgentConnection::STATUS_CONNECTED, $this->agentConnection->status);
        $recordedAction = $this->operationsService->recordingActionsService->lastRecordedAction();
        self::assertSame(AgentConnectionAction::OUTCOME_FAILED, $recordedAction?->outcome);
        self::assertStringStartsWith('aborted by the time limit: ', (string)$recordedAction?->outcomeText);
    }

    public function testATimeoutAnAdapterWrappedIsUnwrapped(): void
    {
        $executionTimeout = new AgentToolExecutionTimeoutException('findFiles', 60);
        $adapterWrapping = new AgentConnectionProviderException('The drive provider failed: ' . $executionTimeout->getMessage(), previous: $executionTimeout);

        self::assertSame($executionTimeout, $this->callProviderCatching(static fn() => throw $adapterWrapping));
        self::assertSame(0, (int)($this->agentConnection->consecutiveErrorCount ?? 0));
    }

    public function testALostRunClaimPassesAsItself(): void
    {
        $claimLost = new AgentRunClaimLostException('claim lost');

        self::assertSame($claimLost, $this->callProviderCatching(static fn() => throw $claimLost));
        self::assertSame(0, (int)($this->agentConnection->consecutiveErrorCount ?? 0));
    }

    public function testAProviderErrorIsStillWrappedAndCounted(): void
    {
        $thrown = $this->callProviderCatching(static fn() => throw new RuntimeException('connection reset'));

        self::assertInstanceOf(AgentConnectionProviderException::class, $thrown);
        self::assertStringContainsString('answered with an error: connection reset', $thrown->getMessage());
        self::assertSame(1, $this->agentConnection->consecutiveErrorCount);
    }

    public function testTheGoogleRefreshLetsTheTimeoutPass(): void
    {
        $executionTimeout = new AgentToolExecutionTimeoutException('findFiles', 60);
        $googleAdapter = new class ($executionTimeout) extends GoogleAgentConnectionAdapter {
            public function __construct(protected Throwable $refreshFailure)
            {
            }

            protected function fetchTokenAnswerWithRefreshToken(string $refreshToken): array
            {
                throw $this->refreshFailure;
            }
        };
        try {
            $googleAdapter->refreshAccessToken(new AgentConnectionSecretPayload(['refreshToken' => 'refresh-1']));
            self::fail('the timeout reaches the caller');
        } catch (AgentToolExecutionTimeoutException $passedTimeout) {
            self::assertSame($executionTimeout, $passedTimeout);
        }
    }

    public function testFindInChainFindsTheTimeoutBehindWrappersOnly(): void
    {
        $executionTimeout = new AgentToolExecutionTimeoutException('findFiles', 60);
        self::assertSame($executionTimeout, AgentToolExecutionTimeoutException::findInChain($executionTimeout));
        self::assertSame($executionTimeout, AgentToolExecutionTimeoutException::findInChain(new RuntimeException('outer', 0, new RuntimeException('middle', 0, $executionTimeout))));
        self::assertNull(AgentToolExecutionTimeoutException::findInChain(new RuntimeException('no timeout')));
    }

    public function testTheIssuesGroupOfAProviderErrorKeepsItsCausesApart(): void
    {
        $fingerprintBuilder = new IssuesFingerprintBuilder(dirname(__DIR__, 4));
        $networkFailure = $this->wrapLikeTheGate(new ConnectException('cURL error 28', new Request('GET', 'https://provider.invalid/files')), 'cURL error 28');
        $parseFailure = $this->wrapLikeTheGate(new RuntimeException('Syntax error'), 'Syntax error');
        $otherNetworkFailure = $this->wrapLikeTheGate(new ConnectException('cURL error 7', new Request('GET', 'https://provider.invalid/other')), 'cURL error 7');
        $providerRefusal = $this->wrapLikeTheGate(AgentConnectionProviderException::withProviderStatus('The drive provider failed (503)', 503), 'The drive provider failed (503)');

        self::assertNotSame($fingerprintBuilder->getDiscriminator($networkFailure), $fingerprintBuilder->getDiscriminator($parseFailure), 'two causes, two groups');
        self::assertSame($fingerprintBuilder->getDiscriminator($networkFailure), $fingerprintBuilder->getDiscriminator($otherNetworkFailure), 'the message never splits a group');
        self::assertStringContainsString('providerStatus:503', $fingerprintBuilder->getDiscriminator($providerRefusal));
        self::assertStringContainsString(ConnectException::class, $fingerprintBuilder->getDiscriminator($networkFailure));
    }

    /** The exception the gate throws for a provider failure ({@see \DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService::callProvider()}) */
    protected function wrapLikeTheGate(Throwable $providerFailure, string $message): AgentConnectionProviderException
    {
        return new AgentConnectionProviderException('The provider of "Team drive" answered with an error: ' . $message, previous: $providerFailure);
    }

    /** What the gate throws for a provider call that throws */
    protected function callProviderCatching(callable $providerCall): Throwable
    {
        try {
            $this->operationsService->callProviderForTest($this->createOperation(), $providerCall);
        } catch (Throwable $thrown) {
            return $thrown;
        }
        self::fail('the provider call throws');
    }

    protected function createOperation(): AgentConnectionOperation
    {
        return AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, 'READ', 'findFiles', 4, null);
    }
}
