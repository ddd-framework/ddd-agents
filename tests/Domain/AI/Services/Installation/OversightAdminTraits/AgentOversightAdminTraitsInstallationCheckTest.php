<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

use DDD\Domain\AI\Entities\Installation\AgentInstallationFinding;
use DDD\Domain\AI\Services\Installation\AgentOversightAdminTraitsInstallationCheckService;
use DDD\Domain\Common\Entities\Roles\Role;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\AuthService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The check of the oversight admin traits: a mounted trait whose access hook lets a probe account through (the empty
 * default, a general gate, every admin, every agent user) or cannot be judged is a WARNING naming the access it needs;
 * a hook that refuses the probe accounts, and a trait mounted as it is that refuses by default, report nothing. Without
 * a probe account that may use the agent without the oversight right, one WARNING names the uncovered case. The
 * signed-in account is left as it was.
 */
class AgentOversightAdminTraitsInstallationCheckTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        Config::resetSettingOverridesForTest();
        parent::tearDown();
    }

    /** @return array<string, string> subject => message */
    protected function findMessagesBySubject(OversightAdminTraitsCheckWithFixtureControllersDouble $check, string ...$controllerClassNames): array
    {
        $check->controllerClassNames = $controllerClassNames;
        $messagesBySubject = [];
        foreach ($check->findInstallationFindings()->getElements() as $agentInstallationFinding) {
            self::assertSame(AgentOversightAdminTraitsInstallationCheckService::CHECK_NAME, $agentInstallationFinding->checkName);
            self::assertSame(AgentInstallationFinding::SEVERITY_WARNING, $agentInstallationFinding->severity);
            self::assertArrayNotHasKey($agentInstallationFinding->subject, $messagesBySubject, 'one finding per subject');
            $messagesBySubject[$agentInstallationFinding->subject] = $agentInstallationFinding->message;
        }
        return $messagesBySubject;
    }

    public function testAMountedTraitThatLetsAnAccountWithoutTheOversightRightThroughIsReported(): void
    {
        $accountBefore = AuthService::instance()->getAccount();
        $messagesBySubject = $this->findMessagesBySubject(
            new OversightAdminTraitsCheckWithFixtureControllersDouble(),
            OperatorScreenAsMountedFixtureController::class,
            OperatorScreenForAdminsFixtureController::class,
            OperatorScreenForSuperadminsFixtureController::class,
            QualityAsMountedFixtureController::class,
            QualityBehindTheAgentGateFixtureController::class,
            QualityForEveryAdminFixtureController::class,
            EvalsWithAServiceHookFixtureController::class,
            EvalsBehindTheAgentRoleFixtureController::class
        );

        self::assertSame([
            OperatorScreenAsMountedFixtureController::class . ' (OperatorScreenFixtureTrait)',
            OperatorScreenForAdminsFixtureController::class . ' (OperatorScreenFixtureTrait)',
            QualityBehindTheAgentGateFixtureController::class . ' (AdminAgentQualityTrait)',
            QualityForEveryAdminFixtureController::class . ' (AdminAgentQualityTrait)',
            EvalsWithAServiceHookFixtureController::class . ' (AdminAgentEvalsTrait)',
            AgentOversightAdminTraitsInstallationCheckService::SUBJECT_UNCOVERED_AGENT_USER_PROBE,
        ], array_keys($messagesBySubject), 'the superadmin hook, the quality trait as it is and the agent-role gate (no agent-user probe) report nothing');
        self::assertStringContainsString("only the role 'login' through (the trait's empty default", $messagesBySubject[OperatorScreenAsMountedFixtureController::class . ' (OperatorScreenFixtureTrait)']);
        self::assertStringContainsString("only the role 'admin' through.", $messagesBySubject[OperatorScreenForAdminsFixtureController::class . ' (OperatorScreenFixtureTrait)']);
        self::assertStringContainsString('needs the oversight role', $messagesBySubject[QualityBehindTheAgentGateFixtureController::class . ' (AdminAgentQualityTrait)']);
        self::assertStringContainsString("only the role 'admin' through.", $messagesBySubject[QualityForEveryAdminFixtureController::class . ' (AdminAgentQualityTrait)'], 'the quality and evals traits are probed with an admin too');
        self::assertStringContainsString('could not be determined', $messagesBySubject[EvalsWithAServiceHookFixtureController::class . ' (AdminAgentEvalsTrait)']);
        self::assertStringContainsString('did not include an account that may use the agent without the oversight right', $messagesBySubject[AgentOversightAdminTraitsInstallationCheckService::SUBJECT_UNCOVERED_AGENT_USER_PROBE]);
        self::assertSame($accountBefore, AuthService::instance()->getAccount(), 'the probe accounts are taken back');
    }

    public function testTheConfiguredAgentUserProbeFindsAHookBehindTheGeneralAgentGate(): void
    {
        Config::overrideSettingForTest(AgentOversightAdminTraitsInstallationCheckService::SETTING_AGENT_USER_PROBE_ROLE_NAMES, [Role::LOGIN, EvalsBehindTheAgentRoleFixtureController::AGENT_USER_ROLE]);
        $messagesBySubject = $this->findMessagesBySubject(
            new OversightAdminTraitsCheckWithFixtureControllersDouble(),
            OperatorScreenForSuperadminsFixtureController::class,
            QualityAsMountedFixtureController::class,
            EvalsBehindTheAgentRoleFixtureController::class
        );

        self::assertSame([EvalsBehindTheAgentRoleFixtureController::class . ' (AdminAgentEvalsTrait)'], array_keys($messagesBySubject), 'covered: no uncovered-case line');
        self::assertStringContainsString("lets an account that may use the agent without the oversight right (the roles 'login', 'agentUser') through", $messagesBySubject[EvalsBehindTheAgentRoleFixtureController::class . ' (AdminAgentEvalsTrait)']);
    }

    public function testAHostsOwnAgentUserProbeAccountFindsAHookBehindTheGeneralAgentGate(): void
    {
        $messagesBySubject = $this->findMessagesBySubject(
            new OversightAdminTraitsCheckWithAgentUserProbeDouble(),
            QualityAsMountedFixtureController::class,
            EvalsBehindTheAgentRoleFixtureController::class
        );

        self::assertSame([EvalsBehindTheAgentRoleFixtureController::class . ' (AdminAgentEvalsTrait)'], array_keys($messagesBySubject));
        self::assertStringContainsString('lets an agent user of the host through', $messagesBySubject[EvalsBehindTheAgentRoleFixtureController::class . ' (AdminAgentEvalsTrait)']);
    }

    public function testNoMountedTraitReportsNothing(): void
    {
        self::assertSame([], $this->findMessagesBySubject(new OversightAdminTraitsCheckWithFixtureControllersDouble(), OversightAdminTraitsCheckWithFixtureControllersDouble::class));
    }
}
