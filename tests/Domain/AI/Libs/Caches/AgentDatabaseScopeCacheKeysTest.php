<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Libs\Caches;

use DDD\Domain\AI\Libs\Caches\AgentDatabaseScopeCacheKeys;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use PHPUnit\Framework\TestCase;

/**
 * The scope part of the cache keys: empty without an active database scope (keys stay byte-identical), a distinct
 * hex-only part per scope, the same part for two generations of one scope.
 */
class AgentDatabaseScopeCacheKeysTest extends TestCase
{
    protected function tearDown(): void
    {
        EntityManagerFactory::setActiveScope(null);
        parent::tearDown();
    }

    public function testWithoutAScopeTheKeyStaysByteIdentical(): void
    {
        EntityManagerFactory::setActiveScope(null);
        static::assertSame('', AgentDatabaseScopeCacheKeys::buildScopeKeyPart());
        static::assertSame('agent.toolCallLivePhases.42', AgentDatabaseScopeCacheKeys::buildScopedKey('agent.toolCallLivePhases.42'));
    }

    public function testTwoScopesGiveDistinctKeys(): void
    {
        EntityManagerFactory::setActiveScope('tenant-a');
        $keyOfTenantA = AgentDatabaseScopeCacheKeys::buildScopedKey('agentModelSwitchContinuation_42');
        EntityManagerFactory::setActiveScope('tenant-b');
        $keyOfTenantB = AgentDatabaseScopeCacheKeys::buildScopedKey('agentModelSwitchContinuation_42');

        static::assertNotSame($keyOfTenantA, $keyOfTenantB);
        static::assertStringEndsWith('agentModelSwitchContinuation_42', $keyOfTenantA);
        static::assertStringEndsWith('agentModelSwitchContinuation_42', $keyOfTenantB);
    }

    public function testTheScopePartIsHexOnlyAndCarriesNoReservedCharacter(): void
    {
        EntityManagerFactory::setActiveScope('tenant-a', 'g7');
        $scopeKeyPart = AgentDatabaseScopeCacheKeys::buildScopeKeyPart();

        static::assertMatchesRegularExpression('/^scope-[0-9a-f]{16}\.$/', $scopeKeyPart);
        static::assertSame(AgentDatabaseScopeCacheKeys::SCOPE_KEY_PART_PREFIX . substr(sha1('tenant-a'), 0, 16) . '.', $scopeKeyPart);
    }

    public function testTwoGenerationsOfOneScopeShareTheirKeys(): void
    {
        EntityManagerFactory::setActiveScope('tenant-a', 'g7');
        $keyOfGeneration7 = AgentDatabaseScopeCacheKeys::buildScopedKey('agentConnectionTokenRefresh_5');
        EntityManagerFactory::setActiveScope('tenant-a', 'g8');

        static::assertSame($keyOfGeneration7, AgentDatabaseScopeCacheKeys::buildScopedKey('agentConnectionTokenRefresh_5'));
    }
}
