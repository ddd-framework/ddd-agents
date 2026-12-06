<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Evals;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Evals\AgentEvalApplicabilityFacts;
use DDD\Domain\AI\Entities\Evals\AgentEvalCase;
use DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReason;
use DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReasons;
use DDD\Domain\AI\Entities\Evals\AgentEvalScope;
use DDD\Domain\AI\Services\Eval\AgentEvalRunnerService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;

/**
 * `requires: ["usableAgentConnection"]`: a case that needs a connection its owner can use in the case's agent space is
 * not applicable without one (named reason `connectionNotAvailable`) instead of failing; with one, or without the
 * requirement, nothing changes.
 */
class AgentEvalUsableConnectionRequirementTest extends UnitTestCase
{
    public function testACaseRequiringAConnectionIsNotApplicableWithoutOne(): void
    {
        $agentEvalCase = AgentEvalCase::fromArray(['id' => 'drive-read', 'requires' => [AgentEvalCase::REQUIREMENT_USABLE_AGENT_CONNECTION]]);
        self::assertTrue($agentEvalCase->requiresUsableAgentConnection());

        $unmetRequirementReasons = $this->buildRunnerWithUsableConnections(new AgentConnections())->findUnmetRequirementReasons($this->buildScope(), $agentEvalCase);

        $agentEvalApplicabilityFacts = AgentEvalApplicabilityFacts::forCase($agentEvalCase);
        $agentEvalApplicabilityFacts->unmetRequirementReasons = $unmetRequirementReasons;
        $notApplicableReason = $agentEvalApplicabilityFacts->findNotApplicableReason();
        self::assertNotNull($notApplicableReason);
        self::assertSame(AgentEvalNotApplicableReason::REASON_CONNECTION_NOT_AVAILABLE, $notApplicableReason->getReason());
        self::assertSame(AgentEvalCase::REQUIREMENT_USABLE_AGENT_CONNECTION, $notApplicableReason->getRequirementName());
        self::assertStringContainsString('requires a usable connection', $notApplicableReason->getDetail());
    }

    public function testACaseRequiringAConnectionAppliesWithOne(): void
    {
        $usableConnections = new AgentConnections();
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 7;
        $usableConnections->add($agentConnection);
        $agentEvalCase = AgentEvalCase::fromArray(['id' => 'drive-read', 'requires' => [AgentEvalCase::REQUIREMENT_USABLE_AGENT_CONNECTION]]);

        self::assertSame(0, $this->buildRunnerWithUsableConnections($usableConnections)->findUnmetRequirementReasons($this->buildScope(), $agentEvalCase)->count());
    }

    public function testACaseWithoutTheRequirementIsNotAsked(): void
    {
        $runner = $this->buildRunnerWithUsableConnections(new AgentConnections());

        self::assertFalse(AgentEvalCase::fromArray(['id' => 'plain', 'requires' => ['someApplicationRequirement']])->requiresUsableAgentConnection());
        self::assertSame(0, $runner->findUnmetRequirementReasons($this->buildScope(), AgentEvalCase::fromArray(['id' => 'plain']))->count());
        self::assertSame(0, $runner->readCount, 'the connections are not read for a case that does not require one');
    }

    protected function buildRunnerWithUsableConnections(AgentConnections $usableConnections): object
    {
        return new class ($usableConnections) extends AgentEvalRunnerService {
            public int $readCount = 0;

            public function __construct(protected AgentConnections $usableConnections)
            {
            }

            public function findUnmetRequirementReasons(AgentEvalScope $agentEvalScope, AgentEvalCase $agentEvalCase): AgentEvalNotApplicableReasons
            {
                return $this->findUnmetModuleRequirementReasons($agentEvalScope, $agentEvalCase);
            }

            protected function findUsableAgentConnectionsOfScope(AgentEvalScope $agentEvalScope): AgentConnections
            {
                $this->readCount++;
                return $this->usableConnections;
            }
        };
    }

    protected function buildScope(): AgentEvalScope
    {
        $ownerAccount = (new ReflectionClass(Account::class))->newInstanceWithoutConstructor();
        $ownerAccount->id = 5;
        return AgentEvalScope::forAgentSpace(null, $ownerAccount);
    }
}
