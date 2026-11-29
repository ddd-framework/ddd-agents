<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\ControlPanel;

use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentAdminReadCacheService;
use DDD\Domain\AI\Services\Conversations\ControlPanel\AgentConversationPopulationService;
use DDD\Domain\AI\Services\Skills\AISkillCatalogDocService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The short-lived cache of the admin reads ({@see AgentAdminReadCacheService}): how a key is built from everything an
 * answer depends on (figures, the population scope, the skill catalog), what is stored and read back, and that a
 * cache that cannot be reached leaves the read running.
 */
class AgentAdminReadCacheServiceTest extends IntegrationTestCase
{
    public function testAKeyNamesTheReadTheFormatVersionAndAHashOfTheInputs(): void
    {
        $cacheKey = AgentAdminReadCacheService::buildCacheKey('controlPanel.statistics', ['from' => '2026-11-01', 'to' => '2026-11-28']);

        self::assertMatchesRegularExpression(
            '/^' . preg_quote(AgentAdminReadCacheService::CACHE_KEY_PREFIX . AgentAdminReadCacheService::FORMAT_VERSION . '.controlPanel.statistics.', '/') . '[0-9a-f]{40}$/',
            $cacheKey
        );
        self::assertSame('agent.adminRead.' . AgentAdminReadCacheService::FORMAT_VERSION . '.a-read-with-other-signs.', substr(AgentAdminReadCacheService::buildCacheKey('a read/with other:signs', []), 0, -40));
    }

    public function testTheOrderTheInputsAreNamedInDoesNotMatter(): void
    {
        self::assertSame(
            AgentAdminReadCacheService::buildCacheKey('quality.summary', ['from' => '2026-11-01', 'to' => '2026-11-28', 'filters' => ['b' => 1, 'a' => 2]]),
            AgentAdminReadCacheService::buildCacheKey('quality.summary', ['filters' => ['a' => 2, 'b' => 1], 'to' => '2026-11-28', 'from' => '2026-11-01'])
        );
        self::assertNotSame(
            AgentAdminReadCacheService::buildCacheKey('inspect.metrics', ['accountIds' => [5, 6]]),
            AgentAdminReadCacheService::buildCacheKey('inspect.metrics', ['accountIds' => [6, 5]]),
            'a list keeps its order: it is not a map'
        );
    }

    /** @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}> */
    public static function inputsThatMustNotShareAKey(): array
    {
        return [
            'another period' => [['from' => '2026-11-01'], ['from' => '2026-11-02']],
            'false and zero' => [['excludeTestUsers' => false], ['excludeTestUsers' => 0]],
            'false and missing' => [['excludeTestUsers' => false], ['excludeTestUsers' => null]],
            'zero and the empty text' => [['limit' => 0], ['limit' => '']],
            'a number and its text' => [['accountId' => 5], ['accountId' => '5']],
            'another population' => [['population' => 'prod'], ['population' => 'prod+eval']],
            'another account' => [['accountId' => 5], ['accountId' => 6]],
            'an input more' => [['from' => '2026-11-01'], ['from' => '2026-11-01', 'granularity' => 'WEEK']],
        ];
    }

    /**
     * @param array<string, mixed> $inputs
     * @param array<string, mixed> $otherInputs
     */
    #[DataProvider('inputsThatMustNotShareAKey')]
    public function testTwoReadsShareAKeyOnlyWhenEveryInputIsEqual(array $inputs, array $otherInputs): void
    {
        self::assertNotSame(AgentAdminReadCacheService::buildCacheKey('read', $inputs), AgentAdminReadCacheService::buildCacheKey('read', $otherInputs));
        self::assertSame(AgentAdminReadCacheService::buildCacheKey('read', $inputs), AgentAdminReadCacheService::buildCacheKey('read', $inputs));
        self::assertNotSame(AgentAdminReadCacheService::buildCacheKey('read', $inputs), AgentAdminReadCacheService::buildCacheKey('otherRead', $inputs), 'two reads never share a key');
    }

    public function testTheKeyOfAPopulationScopeNamesThePopulationAndBothMomentsOfTheWindow(): void
    {
        $population = AgentConversationPopulation::of('prod');
        $windowFrom = new DateTime('2026-11-01 00:00:00');
        $windowTo = new DateTime('2026-11-28 23:59:59');
        $scopeCacheKey = AgentConversationPopulationService::buildScopeCacheKey($population, $windowFrom, $windowTo);

        self::assertSame($scopeCacheKey, AgentConversationPopulationService::buildScopeCacheKey(AgentConversationPopulation::of('prod'), new DateTime('2026-11-01 00:00:00'), new DateTime('2026-11-28 23:59:59')));
        self::assertStringStartsWith(AgentAdminReadCacheService::CACHE_KEY_PREFIX . AgentAdminReadCacheService::FORMAT_VERSION . '.populationScope.', $scopeCacheKey);
        $otherScopeCacheKeys = [
            AgentConversationPopulationService::buildScopeCacheKey(AgentConversationPopulation::of('prod', true), $windowFrom, $windowTo),
            AgentConversationPopulationService::buildScopeCacheKey(AgentConversationPopulation::of('staging'), $windowFrom, $windowTo),
            AgentConversationPopulationService::buildScopeCacheKey($population, new DateTime('2026-11-02 00:00:00'), $windowTo),
            AgentConversationPopulationService::buildScopeCacheKey($population, $windowFrom, new DateTime('2026-11-28 23:59:58')),
        ];
        self::assertNotContains($scopeCacheKey, $otherScopeCacheKeys);
        self::assertCount(4, array_unique($otherScopeCacheKeys));
    }

    public function testTheKeyOfTheSkillCatalogFollowsEverythingTheCatalogIsBuiltFrom(): void
    {
        $surfaceParts = [
            'Reports' => ['packages' => ['App.Reports'], 'file' => 'aaa'],
            'Drive' => ['packages' => ['Agent.Drive'], 'file' => 'bbb'],
        ];
        $fingerprint = AISkillCatalogDocService::buildSurfaceFingerprintFromParts($surfaceParts, 'schema-1', ['Agent' => ['Agent.']], true, false);

        self::assertSame(
            $fingerprint,
            AISkillCatalogDocService::buildSurfaceFingerprintFromParts(array_reverse($surfaceParts, true), 'schema-1', ['Agent' => ['Agent.']], true, false),
            'the order the skills are registered in does not matter'
        );
        $changedSkillFile = $surfaceParts;
        $changedSkillFile['Reports']['file'] = 'ccc';
        $changedBinding = $surfaceParts;
        $changedBinding['Reports']['packages'] = ['App.Reports', 'App.Exports'];
        $otherFingerprints = [
            'a changed skill file' => AISkillCatalogDocService::buildSurfaceFingerprintFromParts($changedSkillFile, 'schema-1', ['Agent' => ['Agent.']], true, false),
            'a changed binding' => AISkillCatalogDocService::buildSurfaceFingerprintFromParts($changedBinding, 'schema-1', ['Agent' => ['Agent.']], true, false),
            'a skill less' => AISkillCatalogDocService::buildSurfaceFingerprintFromParts(['Drive' => $surfaceParts['Drive']], 'schema-1', ['Agent' => ['Agent.']], true, false),
            'a changed tool overlay' => AISkillCatalogDocService::buildSurfaceFingerprintFromParts($surfaceParts, 'schema-2', ['Agent' => ['Agent.']], true, false),
            'changed namespace groups' => AISkillCatalogDocService::buildSurfaceFingerprintFromParts($surfaceParts, 'schema-1', [], true, false),
            'a discovery switch' => AISkillCatalogDocService::buildSurfaceFingerprintFromParts($surfaceParts, 'schema-1', ['Agent' => ['Agent.']], false, false),
            'the other discovery switch' => AISkillCatalogDocService::buildSurfaceFingerprintFromParts($surfaceParts, 'schema-1', ['Agent' => ['Agent.']], true, true),
        ];
        self::assertNotContains($fingerprint, $otherFingerprints);
        self::assertCount(count($otherFingerprints), array_unique($otherFingerprints));

        $catalogCacheKey = AISkillCatalogDocService::buildSurfaceCacheKey('skillCatalog.catalog', $fingerprint);
        self::assertNotSame($catalogCacheKey, AISkillCatalogDocService::buildSurfaceCacheKey('skillCatalog.catalog', $otherFingerprints['a changed skill file']), 'a changed surface is never answered from the old catalog');
        self::assertNotSame($catalogCacheKey, AISkillCatalogDocService::buildSurfaceCacheKey('skillCatalog.sharedBlocks', $fingerprint));
        self::assertNotSame(
            AISkillCatalogDocService::buildSurfaceCacheKey('skillCatalog.tool', $fingerprint, 'readRecord'),
            AISkillCatalogDocService::buildSurfaceCacheKey('skillCatalog.tool', $fingerprint, 'listRecords'),
            'each tool has its own entry'
        );
    }

    public function testAStoredAnswerIsReadBackAndAMissIsNull(): void
    {
        $cacheService = new AdminReadCacheServiceOnACacheDouble();
        $cacheKey = AgentAdminReadCacheService::buildCacheKey('read', ['a' => 1]);

        self::assertNull($cacheService->read($cacheKey), "the framework's cache answers a miss with false; the read answers null");
        $cacheService->write($cacheKey, ['figure' => 3]);
        self::assertSame(['figure' => 3], $cacheService->read($cacheKey));
        self::assertSame(AgentAdminReadCacheService::FIGURES_TTL_SECONDS, $cacheService->cacheDouble->ttlSecondsByKey[$cacheKey] ?? null);

        $catalogCacheKey = AgentAdminReadCacheService::buildCacheKey('catalog', []);
        $cacheService->write($catalogCacheKey, 'a catalog', AgentAdminReadCacheService::CATALOG_TTL_SECONDS);
        self::assertSame(300, $cacheService->cacheDouble->ttlSecondsByKey[$catalogCacheKey] ?? null);
        self::assertGreaterThanOrEqual(60, AgentAdminReadCacheService::FIGURES_TTL_SECONDS);
        self::assertLessThanOrEqual(120, AgentAdminReadCacheService::FIGURES_TTL_SECONDS);
    }

    public function testAnAnswerThatCouldNotBeToldFromAMissIsNotStored(): void
    {
        $cacheService = new AdminReadCacheServiceOnACacheDouble();

        $cacheService->write('agent.adminRead.null', null);
        $cacheService->write('agent.adminRead.false', false);
        $cacheService->write('agent.adminRead.noLifetime', ['figure' => 3], 0);

        self::assertSame([], $cacheService->cacheDouble->valuesByKey);
    }

    public function testACacheThatCannotBeReachedLeavesTheReadRunningAndIsLoggedOnce(): void
    {
        $cacheService = new AdminReadCacheServiceOnACacheDouble();
        $cacheService->cacheDouble->failsEveryCall = true;

        self::assertNull($cacheService->read('agent.adminRead.any'));
        $cacheService->write('agent.adminRead.any', ['figure' => 3]);
        self::assertNull($cacheService->read('agent.adminRead.any'));

        self::assertSame(1, $cacheService->loggedCacheFailures);
    }
}
