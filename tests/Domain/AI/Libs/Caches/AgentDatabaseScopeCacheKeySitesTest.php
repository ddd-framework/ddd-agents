<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Libs\Caches;

use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentActivityTurnFeed;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Services\ClientTools\AgentClientPresenceService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentConversationModelSwitchContinuationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentToolCallLivePhasesService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentAdminReadCacheService;
use DDD\Domain\AI\Services\Conversations\Purposes\AIConversationPurposesService;
use DDD\Domain\AI\Services\Conversations\RuntimeSettings\AgentRuntimeSettingsService;
use DDD\Domain\AI\Services\SystemPrompts\AgentBaseSystemPromptCacheService;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Mcp\Client\Agents\AgentUIMCPPackage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * Key builders of database content: unchanged without a database scope, distinct for two scopes.
 */
class AgentDatabaseScopeCacheKeySitesTest extends TestCase
{
    protected function tearDown(): void
    {
        (new ReflectionProperty(AIConversationPurposesService::class, 'purposeNameByRootConversationId'))->setValue(null, []);
        EntityManagerFactory::setActiveScope(null);
        parent::tearDown();
    }

    /**
     * @return array<string, array{0: string, 1: string}> the site => the key builder's name, the key without a scope
     */
    public static function provideKeySites(): array
    {
        return [
            'admin read cache' => ['adminRead', 'agent.adminRead.1.inspect.metrics.be9ab2f2bbc17aa4953c94c008ba603e6fde48bd'],
            'activity turn feed' => ['turnFeed', 'agentActivity:turnFeed:42:3'],
            'activity current turn' => ['currentTurn', 'agentActivity:currentTurn:42'],
            'tool call live phases' => ['livePhases', 'agent.toolCallLivePhases.42'],
            'model switch continuation' => ['modelSwitch', 'agentModelSwitchContinuation_42'],
            'client presence' => ['presence', AgentClientPresenceService::CONVERSATION_KEY_PREFIX . '42'],
            'Agent.UI opened screens counter' => ['openedScreens', AgentUIMCPPackage::OPENED_SCREENS_KEY_PREFIX . '42'],
            'runtime settings' => ['runtimeSettings', AgentRuntimeSettingsService::SETTINGS_CACHE_KEY_PREFIX . 'prod'],
            'base system prompt inputs version' => ['inputsVersion', AgentBaseSystemPromptCacheService::INPUTS_VERSION_KEY_PREFIX . AgentBaseSystemPromptCacheService::INPUTS_VERSION_LEVEL_ACCOUNT . '.7'],
            'message index session lock' => ['messageIndexLock', 'ai-message-index-42'],
            'purpose name memo of a root conversation' => ['purposeMemo', '42'],
        ];
    }

    #[DataProvider('provideKeySites')]
    public function testWithoutAScopeTheKeyIsUnchanged(string $keySite, string $keyWithoutScope): void
    {
        EntityManagerFactory::setActiveScope(null);
        static::assertSame($keyWithoutScope, $this->buildKeyOfSite($keySite));
    }

    #[DataProvider('provideKeySites')]
    public function testTwoScopesGiveDistinctKeys(string $keySite, string $keyWithoutScope): void
    {
        EntityManagerFactory::setActiveScope('tenant-a');
        $keyOfTenantA = $this->buildKeyOfSite($keySite);
        EntityManagerFactory::setActiveScope('tenant-b');
        $keyOfTenantB = $this->buildKeyOfSite($keySite);

        static::assertNotSame($keyOfTenantA, $keyOfTenantB);
        static::assertNotSame($keyWithoutScope, $keyOfTenantA);
        static::assertStringContainsString($keyWithoutScope, $keyOfTenantA);
    }

    /**
     * The process memo of root purposes outlives a job: a worker that switched to another tenant never reads the
     * purpose of the other tenant's root with the same id (it would decide the child's tool surface).
     */
    public function testThePurposeMemoOfARootIsReadOnlyInItsOwnScope(): void
    {
        $aIConversationPurposesService = $this->getAIConversationPurposesService();
        $childConversation = new AIConversation();
        $childConversation->id = 43;
        $childConversation->rootConversationId = 42;

        EntityManagerFactory::setActiveScope('tenant-a');
        (new ReflectionProperty(AIConversationPurposesService::class, 'purposeNameByRootConversationId'))
            ->setValue(null, [AIConversationPurposesService::buildRootConversationMemoKey(42) => 'Tenant.A.Purpose']);
        static::assertSame('Tenant.A.Purpose', $aIConversationPurposesService->findRootPurposeNameOfDelegationChild($childConversation));

        EntityManagerFactory::setActiveScope(null);
        static::assertSame('42', AIConversationPurposesService::buildRootConversationMemoKey(42));
        EntityManagerFactory::setActiveScope('tenant-b');
        $memoBefore = (new ReflectionProperty(AIConversationPurposesService::class, 'purposeNameByRootConversationId'))->getValue();
        static::assertArrayNotHasKey(AIConversationPurposesService::buildRootConversationMemoKey(42), $memoBefore);
    }

    protected function getAIConversationPurposesService(): AIConversationPurposesService
    {
        /** @var AIConversationPurposesService $aIConversationPurposesService */
        $aIConversationPurposesService = DDDService::instance()->getService(AIConversationPurposesService::class);
        return $aIConversationPurposesService;
    }

    protected function buildKeyOfSite(string $keySite): string
    {
        return match ($keySite) {
            'adminRead' => AgentAdminReadCacheService::buildCacheKey('inspect.metrics', ['accountId' => 7]),
            'turnFeed' => AgentActivityTurnFeed::buildCacheKey(42, 3),
            'currentTurn' => AgentActivityTurnFeed::buildCurrentTurnPointerKey(42),
            'livePhases' => AgentToolCallLivePhasesService::buildLivePhasesKey(42),
            'modelSwitch' => AgentConversationModelSwitchContinuationsService::buildCacheKey(42),
            'presence' => AgentClientPresenceService::buildPresenceKey(AgentClientPresenceService::CONVERSATION_KEY_PREFIX, 42),
            'openedScreens' => AgentUIMCPPackage::buildCounterKeyOfUserTurn(AgentUIMCPPackage::OPENED_SCREENS_KEY_PREFIX, 42),
            'runtimeSettings' => AgentRuntimeSettingsService::buildSettingsCacheKey('prod'),
            'inputsVersion' => $this->getAgentBaseSystemPromptCacheService()->buildInputsVersionKey(AgentBaseSystemPromptCacheService::INPUTS_VERSION_LEVEL_ACCOUNT, 7),
            'messageIndexLock' => AIConversationMessagesService::buildMessageIndexServerLockName('ai-message-index-42'),
            'purposeMemo' => AIConversationPurposesService::buildRootConversationMemoKey(42),
        };
    }

    protected function getAgentBaseSystemPromptCacheService(): AgentBaseSystemPromptCacheService
    {
        /** @var AgentBaseSystemPromptCacheService $agentBaseSystemPromptCacheService */
        $agentBaseSystemPromptCacheService = DDDService::instance()->getService(AgentBaseSystemPromptCacheService::class);
        return $agentBaseSystemPromptCacheService;
    }
}
