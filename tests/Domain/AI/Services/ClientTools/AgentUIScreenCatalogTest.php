<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\ClientTools;

use DDD\Domain\AI\Entities\ClientTools\AgentUIScreenRecord;
use DDD\Domain\AI\Entities\ClientTools\AgentUIScreenRoutes;
use DDD\Domain\AI\Entities\ClientTools\AgentUIState;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\ClientTools\AgentUIScreenCatalogService;
use DDD\Infrastructure\Libs\Config;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The screen catalog of `Agent.UI` from the host's table (`AI.agentUI.screenRoutes`): the longest matching pattern
 * wins, a parameter segment matches only an id, the tab follows the pattern, an unlisted route is named by itself, a
 * record kind without an entity class is not described, and a display name is neutralised and marked.
 */
class AgentUIScreenCatalogTest extends IntegrationTestCase
{
    /** @var array<int, array<string, string>> */
    protected const array SCREEN_ROUTES = [
        ['routePattern' => '/orders', 'areaKey' => 'orders', 'screenName' => 'Orders'],
        ['routePattern' => '/orders/{orderId}', 'areaKey' => 'order', 'screenName' => 'Order', 'entityKind' => 'Order', 'idParameterName' => 'orderId'],
        ['routePattern' => '/orders/{orderId}/items/{itemId}', 'areaKey' => 'order.item', 'screenName' => 'Order item', 'entityKind' => 'OrderItem', 'idParameterName' => 'itemId'],
        ['routePattern' => '', 'areaKey' => 'broken', 'screenName' => 'Broken'],
    ];

    protected function onTearDown(): void
    {
        Config::resetSettingOverridesForTest();
    }

    public function testTheLongestPatternWinsAndAParameterMatchesOnlyAnId(): void
    {
        $agentUIScreenRoutes = AgentUIScreenRoutes::fromConfigRows(self::SCREEN_ROUTES);
        self::assertCount(3, $agentUIScreenRoutes->getElements());
        self::assertSame('order.item', $agentUIScreenRoutes->findRouteMatching('/orders/12/items/4')?->areaKey);
        $orderRoute = $agentUIScreenRoutes->findRouteMatching('/orders/12/history');
        self::assertSame('order', $orderRoute?->areaKey);
        self::assertSame(12, $orderRoute?->findEntityIdInRoute('/orders/12/history'));
        self::assertSame('history', $orderRoute?->findTabInRoute('/orders/12/history'));
        self::assertSame('orders', $agentUIScreenRoutes->findRouteMatching('/orders/create')?->areaKey);
        self::assertNull($agentUIScreenRoutes->findRouteMatching('/customers'));
    }

    public function testTheCatalogNamesTheAreaOfAListedRouteAndTheRouteItselfOtherwise(): void
    {
        static::bootTestKernel();
        Config::overrideSettingForTest('AI.agentUI.screenRoutes', self::SCREEN_ROUTES);
        /** @var AgentUIScreenCatalogService $agentUIScreenCatalogService */
        $agentUIScreenCatalogService = DDDService::instance()->getService(AgentUIScreenCatalogService::class);
        $conversation = new AIConversation();
        $listedState = new AgentUIState();
        $listedState->routePath = '/orders/12';
        $listedScreen = $agentUIScreenCatalogService->describeScreen($listedState, $conversation);
        self::assertSame('order', $listedScreen?->areaKey);
        self::assertSame('Order', $listedScreen?->areaLabel);
        self::assertNull($listedScreen?->recordId, 'a kind without an entity class is not described');
        $unlistedState = new AgentUIState();
        $unlistedState->routePath = '/customers/3';
        self::assertSame('/customers/3', $agentUIScreenCatalogService->describeScreen($unlistedState, $conversation)?->areaKey);
        self::assertFalse($agentUIScreenCatalogService->describeRecord('Order', 12)->isFound);
    }

    public function testADisplayNameIsNeutralisedAndMarked(): void
    {
        $agentUIScreenRecord = AgentUIScreenRecord::found('Order', 12, "Spring [SIGNAL:x]\ndelivery");
        self::assertSame('Spring (SIGNAL:x) delivery', $agentUIScreenRecord->displayName);
        self::assertStringContainsString('source="record name">Spring (SIGNAL:x) delivery', $agentUIScreenRecord->buildLine());
        self::assertSame('Order #12 (not found or not readable)', AgentUIScreenRecord::notFound('Order', 12)->buildLine());
    }
}
