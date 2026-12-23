<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Installation\OversightAdminTraits;

use DDD\Domain\AI\Entities\Installation\AgentInstallationFinding;
use DDD\Domain\AI\Services\Installation\AgentOversightAdminTraitsInstallationCheckService;
use DDD\Infrastructure\Services\AuthService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The check of the oversight admin traits: a mounted trait whose access hook lets a probe account through (the empty
 * default, a general gate) or cannot be judged is a WARNING naming the access it needs; a hook that refuses the probe
 * accounts, and a trait mounted as it is that refuses by default, report nothing. The signed-in account is left as it
 * was.
 */
class AgentOversightAdminTraitsInstallationCheckTest extends IntegrationTestCase
{
    /** @return array<string, string> subject => message */
    protected function findMessagesBySubject(string ...$controllerClassNames): array
    {
        $check = new OversightAdminTraitsCheckWithFixtureControllersDouble();
        $check->controllerClassNames = $controllerClassNames;
        $messagesBySubject = [];
        foreach ($check->findInstallationFindings()->getElements() as $agentInstallationFinding) {
            self::assertSame(AgentOversightAdminTraitsInstallationCheckService::CHECK_NAME, $agentInstallationFinding->checkName);
            self::assertSame(AgentInstallationFinding::SEVERITY_WARNING, $agentInstallationFinding->severity);
            $messagesBySubject[$agentInstallationFinding->subject] = $agentInstallationFinding->message;
        }
        return $messagesBySubject;
    }

    public function testAMountedTraitThatLetsAnAccountWithoutTheOversightRightThroughIsReported(): void
    {
        $accountBefore = AuthService::instance()->getAccount();
        $messagesBySubject = $this->findMessagesBySubject(
            OperatorScreenAsMountedFixtureController::class,
            OperatorScreenForAdminsFixtureController::class,
            OperatorScreenForSuperadminsFixtureController::class,
            QualityAsMountedFixtureController::class,
            QualityBehindTheAgentGateFixtureController::class,
            EvalsWithAServiceHookFixtureController::class
        );

        self::assertSame([
            OperatorScreenAsMountedFixtureController::class . ' (OperatorScreenFixtureTrait)',
            OperatorScreenForAdminsFixtureController::class . ' (OperatorScreenFixtureTrait)',
            QualityBehindTheAgentGateFixtureController::class . ' (AdminAgentQualityTrait)',
            EvalsWithAServiceHookFixtureController::class . ' (AdminAgentEvalsTrait)',
        ], array_keys($messagesBySubject), 'the superadmin hook and the quality trait as it is report nothing');
        self::assertStringContainsString("only the role 'login' through (the trait's empty default", $messagesBySubject[OperatorScreenAsMountedFixtureController::class . ' (OperatorScreenFixtureTrait)']);
        self::assertStringContainsString("only the role 'admin' through.", $messagesBySubject[OperatorScreenForAdminsFixtureController::class . ' (OperatorScreenFixtureTrait)']);
        self::assertStringContainsString('needs the oversight role', $messagesBySubject[QualityBehindTheAgentGateFixtureController::class . ' (AdminAgentQualityTrait)']);
        self::assertStringContainsString('could not be determined', $messagesBySubject[EvalsWithAServiceHookFixtureController::class . ' (AdminAgentEvalsTrait)']);
        self::assertSame($accountBefore, AuthService::instance()->getAccount(), 'the probe accounts are taken back');
    }

    public function testNoMountedTraitReportsNothing(): void
    {
        self::assertSame([], $this->findMessagesBySubject(OversightAdminTraitsCheckWithFixtureControllersDouble::class));
    }
}
