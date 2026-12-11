<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatStepCardsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsCalendarMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsMailMCPPackage;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * "View in the admin" of the owner's direct message card opens the cell of the step: the connection the step
 * names by id, display name or address among the owner's connections, the capability its tool declares, the thread's
 * place, and the editor of that cell (`cell=edit`); no link where the name fits none or several.
 */
class AgentConnectionOwnerRequestAdminLinkTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 31;
    protected const int AGENT_SPACE_ID = 7;

    public function testTheLinkOpensTheEditorOfTheStepsCellForAConnectionNamedByItsDisplayName(): void
    {
        $link = $this->buildService($this->buildConnection(12, 'Work mail'))->buildAdminLinkOf($this->buildStep('Work mail', AgentConnectionsMailMCPPackage::class, 'sendMail'), $this->buildThread());

        self::assertNotNull($link);
        self::assertStringEndsWith('/12/rights', (string)parse_url($link, PHP_URL_PATH), 'the account page, tab rights');
        parse_str((string)parse_url($link, PHP_URL_QUERY), $linkParameters);
        self::assertSame(['capability' => 'MAIL', 'place' => 'space-7', 'cell' => 'edit'], $linkParameters);
    }

    public function testTheCapabilityIsTheOneTheStepsToolDeclares(): void
    {
        $link = $this->buildService($this->buildConnection(12, 'Anna (Google)'))->buildAdminLinkOf($this->buildStep('12', AgentConnectionsCalendarMCPPackage::class, 'createCalendarEvent'), $this->buildThread());

        parse_str((string)parse_url((string)$link, PHP_URL_QUERY), $linkParameters);
        self::assertSame('CALENDAR', $linkParameters['capability'] ?? null);
    }

    public function testNoLinkWhereTheNameFitsNoneOrSeveral(): void
    {
        $service = $this->buildService($this->buildConnection(12, 'Mail'), $this->buildConnection(13, 'Mail'));

        self::assertNull($service->buildAdminLinkOf($this->buildStep('Mail', AgentConnectionsMailMCPPackage::class, 'sendMail'), $this->buildThread()), 'several are named so');
        self::assertNull($service->buildAdminLinkOf($this->buildStep('Elsewhere', AgentConnectionsMailMCPPackage::class, 'sendMail'), $this->buildThread()), 'none is named so');
        self::assertNull($service->buildAdminLinkOf($this->buildStep('', AgentConnectionsMailMCPPackage::class, 'sendMail'), $this->buildThread()), 'the step names none');
    }

    protected function buildService(AgentConnection ...$ownerConnections): AgentConnectionChatStepCardsService
    {
        $agentConnectionsService = new class (...$ownerConnections) extends InMemoryAgentConnectionsService {
            /** @var AgentConnection[] */
            public array $ownerConnections;

            public function __construct(AgentConnection ...$ownerConnections)
            {
                parent::__construct();
                $this->ownerConnections = $ownerConnections;
            }

            public function findListedConnectionsOfAccount(int $accountId, AgentConnectionReach $agentConnectionReach): AgentConnections
            {
                $agentConnections = AgentConnections::newInstance();
                foreach ($this->ownerConnections as $ownerConnection) {
                    if ((int)$ownerConnection->accountId === $accountId) {
                        $agentConnections->add($ownerConnection);
                    }
                }
                return $agentConnections;
            }
        };
        return new class ($agentConnectionsService) extends AgentConnectionChatStepCardsService {
            public function __construct(public AgentConnectionsService $testAgentConnectionsService)
            {
            }

            public function buildAdminLinkOf(AgentStepConfirmation $agentStepConfirmation, AgentConnectionThread $agentConnectionThread): ?string
            {
                return $this->buildOwnerRequestAdminLink($agentStepConfirmation, $agentConnectionThread);
            }

            protected function getAgentConnectionsService(): AgentConnectionsService
            {
                return $this->testAgentConnectionsService;
            }
        };
    }

    protected function buildConnection(int $connectionId, string $displayName): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = $connectionId;
        $agentConnection->displayName = $displayName;
        $agentConnection->externalAddress = "anna-$connectionId@example.com";
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        return $agentConnection;
    }

    protected function buildStep(string $connectionReference, string $toolPackageClass, string $toolName): AgentStepConfirmation
    {
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->accountId = self::OWNER_ACCOUNT_ID;
        $agentStepConfirmation->toolPackageClass = $toolPackageClass;
        $agentStepConfirmation->toolName = $toolName;
        $agentStepConfirmation->toolArgumentsJson = json_encode(['connection' => $connectionReference, 'to' => ['a.huber@example.com']]);
        return $agentStepConfirmation;
    }

    protected function buildThread(): AgentConnectionThread
    {
        $agentConnectionThread = AgentConnectionThread::newInstance();
        $agentConnectionThread->agentSpaceId = self::AGENT_SPACE_ID;
        return $agentConnectionThread;
    }
}
