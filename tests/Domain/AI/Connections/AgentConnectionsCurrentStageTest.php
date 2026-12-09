<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The stage the connections are matched against is read like Core's stage: the process environment, the env files,
 * then the server variables. A web process whose stage variable is only in `$_SERVER` (PHP-FPM, Symfony's runtime)
 * matched no connection of its stage before: every Events API delivery was NO_SYSTEM_CONNECTION.
 */
class AgentConnectionsCurrentStageTest extends UnitTestCase
{
    public const string STAGE_VARIABLE = 'AGENTS_TEST_CONNECTIONS_STAGE';

    protected function tearDown(): void
    {
        unset($_SERVER[self::STAGE_VARIABLE]);
        putenv(self::STAGE_VARIABLE);
        parent::tearDown();
    }

    public function testAStageOnlyInTheServerVariablesIsTheStage(): void
    {
        $_SERVER[self::STAGE_VARIABLE] = 'prod';
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::fromArray(['stageEnvironmentVariable' => self::STAGE_VARIABLE]);

        self::assertSame('prod', $agentConnectionsConfiguration->getCurrentStage());
        self::assertTrue($agentConnectionsConfiguration->isProductionStage());
    }

    public function testTheProcessEnvironmentWinsOverTheServerVariables(): void
    {
        $_SERVER[self::STAGE_VARIABLE] = 'prod';
        putenv(self::STAGE_VARIABLE . '=dev');

        self::assertSame('dev', AgentConnectionsConfiguration::fromArray(['stageEnvironmentVariable' => self::STAGE_VARIABLE])->getCurrentStage());
    }

    public function testWithoutAnyValueTheStageIsLocal(): void
    {
        self::assertSame(AgentConnectionsConfiguration::DEFAULT_STAGE, AgentConnectionsConfiguration::fromArray(['stageEnvironmentVariable' => self::STAGE_VARIABLE])->getCurrentStage());
        self::assertSame(AgentConnectionsConfiguration::DEFAULT_STAGE, AgentConnectionsConfiguration::fromArray(['stageEnvironmentVariable' => ''])->getCurrentStage());
    }
}
