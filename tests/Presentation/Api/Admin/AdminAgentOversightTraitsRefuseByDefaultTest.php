<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Admin;

use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Presentation\Api\Admin\ControlPanel\AdminAgentControlPanelTrait;
use DDD\Presentation\Api\Admin\Mandates\AdminAgentMandatesTrait;
use DDD\Presentation\Api\Admin\Quality\AdminAgentEvalsTrait;
use DDD\Presentation\Api\Admin\Quality\AdminAgentQualityTrait;
use DDD\Presentation\Api\Admin\Schedules\AdminAgentSchedulesTrait;
use DDD\Presentation\Api\Admin\SkillCatalog\AdminAgentSkillCatalogTrait;
use DDD\Presentation\Base\Router\Routes\Route;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The admin endpoint traits of the control panel, the skill catalog, the schedules, the mandates, the quality view and the
 * eval runs answer no
 * account until the application says who may: every route of a controller that mounts a trait without overriding its
 * access hook refuses, before anything is read.
 */
class AdminAgentOversightTraitsRefuseByDefaultTest extends IntegrationTestCase
{
    /** @return array<string, array{0: object, 1: string[]}> the controller and the paths its trait serves */
    public static function controllersThatMountATraitAsItIs(): array
    {
        return [
            'control panel' => [
                new class {
                    use AdminAgentControlPanelTrait;
                },
                ['/statistics', '/statistics/toolResponseSamples', '/settings', '/settings', '/spaces', '/budgets'],
            ],
            'skill catalog' => [
                new class {
                    use AdminAgentSkillCatalogTrait;
                },
                ['/skills', '/tools/{toolName}', '/sharedBlocks', '/purposes', '/skillLoadCounts', '/skillLoadSources'],
            ],
            'schedules' => [
                new class {
                    use AdminAgentSchedulesTrait;
                },
                [
                    '/list', '/{scheduleId}/runs', '/{scheduleId}/pause', '/{scheduleId}/resume', '/{scheduleId}/runNow', '/{scheduleId}/update',
                    '/create', '/{scheduleId}/draft', '/{scheduleId}/draftOrder', '/{scheduleId}/approve', '/{scheduleId}',
                    '/runPurposes',
                ],
            ],
            'mandates' => [
                new class {
                    use AdminAgentMandatesTrait;
                },
                ['/list', '/{mandateId}/revoke'],
            ],
            'quality' => [
                new class {
                    use AdminAgentQualityTrait;
                },
                ['/summary', '/failures', '/evalRuns', '/evalRuns/{evalRunId}', '/evalCases'],
            ],
            'eval runs' => [
                new class {
                    use AdminAgentEvalsTrait;
                },
                [
                    '/suites', '/estimates', '/runs', '/runs/active', '/runs/{evalRunId}/progress', '/runs/{evalRunId}/stop',
                    '/runs/{evalRunId}/followUpSelection', '/cases/{evalCaseId}/followUpSelection',
                ],
            ],
        ];
    }

    /** @param string[] $expectedPaths */
    #[DataProvider('controllersThatMountATraitAsItIs')]
    public function testEveryRouteRefusesUntilTheApplicationAllowsIt(object $controller, array $expectedPaths): void
    {
        $servedPaths = [];
        foreach ((new ReflectionClass($controller))->getMethods(ReflectionMethod::IS_PUBLIC) as $routeMethod) {
            $routeAttributes = $routeMethod->getAttributes(Route::class, ReflectionAttribute::IS_INSTANCEOF);
            if ($routeAttributes === []) {
                continue;
            }
            $servedPaths[] = (string)$routeAttributes[0]->getArguments()[0];
            $routeArguments = [];
            foreach ($routeMethod->getParameters() as $routeParameter) {
                $parameterType = $routeParameter->getType();
                self::assertInstanceOf(ReflectionNamedType::class, $parameterType);
                // the request DTO as the router would hand it over; the route must refuse before it reads a field
                $routeArguments[] = (new ReflectionClass($parameterType->getName()))->newInstanceWithoutConstructor();
            }
            // a by-reference parameter (a request DTO with query options) needs a reference in the argument list
            $routeArgumentReferences = [];
            foreach (array_keys($routeArguments) as $routeArgumentIndex) {
                $routeArgumentReferences[$routeArgumentIndex] = &$routeArguments[$routeArgumentIndex];
            }
            $hasRefused = false;
            try {
                $routeMethod->invokeArgs($controller, $routeArgumentReferences);
            } catch (ForbiddenException) {
                $hasRefused = true;
            }
            self::assertTrue($hasRefused, $routeMethod->getName() . ' answered without the application allowing it');
        }
        sort($servedPaths);
        sort($expectedPaths);
        self::assertSame($expectedPaths, $servedPaths);
    }
}
