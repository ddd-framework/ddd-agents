<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Evals;

use DDD\Domain\AI\Entities\Evals\AgentEvalFixture;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteDefinition;
use DDD\Domain\AI\Entities\Evals\AgentEvalSuiteDefinitions;
use DDD\Domain\AI\Services\Eval\AgentEvalSuitePlanService;

/**
 * The planning of a host that configures one suite: `tools`, the six write cases of the command's fixture, flavor call;
 * the host registers the fixture's skill.
 */
class AgentEvalSuitePlanServiceWithToolsSuiteDouble extends AgentEvalSuitePlanService
{
    /** @var string The fixture folder of the suite */
    public const string SUITE_FIXTURE_FOLDER = __DIR__ . '/../../Symfony/Commands/Agents/Eval/Fixtures/SuiteRun/Catalog';

    public function getSuiteDefinitions(): AgentEvalSuiteDefinitions
    {
        $agentEvalSuiteDefinitions = AgentEvalSuiteDefinitions::newInstance();
        $toolsSuiteDefinition = AgentEvalSuiteDefinition::forSuite('tools', static::SUITE_FIXTURE_FOLDER, 'toolsCase', true, ['call']);
        $agentEvalSuiteDefinitions->add($toolsSuiteDefinition);
        return $agentEvalSuiteDefinitions;
    }

    public function isSkillOfFixtureRegistered(AgentEvalFixture $agentEvalFixture): bool
    {
        return true;
    }
}
