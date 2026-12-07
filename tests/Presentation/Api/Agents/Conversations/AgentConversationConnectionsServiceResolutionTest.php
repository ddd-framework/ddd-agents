<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Api\Agents\Conversations;

use DDD\DDDBundle;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\Base\Entities\StaticRegistry;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Api\Agents\Conversations\Controller\AgentConversationConnectionsTrait;
use DDD\Presentation\Api\Agents\Conversations\Dtos\Connections\AIConversationConnectionsGetRequestDto;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * The live connections read of the `ConnectionStatus` widget (`GET /{aiConversationId}/connections`) asks the
 * application's connections service: the one the container holds for the package's class (a same-path subclass or an
 * alias), never the package's class injected by type, which bypassed the application's share rules (a connection
 * shared "only for me" read as Off in a personal space).
 */
class AgentConversationConnectionsServiceResolutionTest extends IntegrationTestCase
{
    /** @var array<string, string> */
    protected array $frameworkToAppClassNamesBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        static::bootTestKernel();
        $this->frameworkToAppClassNamesBefore = StaticRegistry::$frameworkToAppClassNames;
    }

    protected function onTearDown(): void
    {
        StaticRegistry::$frameworkToAppClassNames = $this->frameworkToAppClassNamesBefore;
    }

    public function testTheRouteTakesNoConnectionsServiceByType(): void
    {
        $routeMethod = new ReflectionMethod(AgentConversationConnectionsTrait::class, 'getConversationConnections');
        foreach ($routeMethod->getParameters() as $parameter) {
            $parameterType = $parameter->getType();
            self::assertFalse(
                $parameterType instanceof ReflectionNamedType && is_a($parameterType->getName(), AgentConnectionsService::class, true),
                'a typed action parameter receives the package class and bypasses the application\'s subclass'
            );
        }
    }

    public function testTheRouteAsksTheApplicationsSubclassOfTheConnectionsService(): void
    {
        $applicationAgentConnectionsService = new ApplicationShareRulesAgentConnectionsService();
        DDDBundle::getContainer()->set(ApplicationShareRulesAgentConnectionsService::class, $applicationAgentConnectionsService);
        StaticRegistry::$frameworkToAppClassNames[AgentConnectionsService::class] = ApplicationShareRulesAgentConnectionsService::class;
        $conversationsService = new BackgroundJobsConversationsServiceDouble();
        $conversation = new AIConversation();
        $conversation->id = 7;
        $conversation->agentSpaceId = 31;
        $conversationsService->visibleConversationsById[7] = $conversation;
        $account = new Account();
        $account->id = 5;
        AuthService::instance()->setAccount($account);
        $requestDto = new AIConversationConnectionsGetRequestDto();
        $requestDto->aiConversationId = 7;
        $requestDto->connectionIds = '12,15';

        $responseDto = (new AgentConversationConnectionsFixtureController())->getConversationConnections($requestDto, $conversationsService);

        self::assertSame(['12,15|5|31|7'], $applicationAgentConnectionsService->statusViewCalls);
        self::assertSame([12, 15], array_map(fn($view) => $view->connectionId, $responseDto->connections->getElements()));
        self::assertSame(AgentConnectionsService::VISIBILITY_OWNER_ONLY, $responseDto->connections->first()?->visibility);
    }
}
