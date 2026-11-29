<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadCounts;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadSource;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogSkillLoadSources;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogTurnEventRows;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/**
 * The skill loads by source: the applied preload decisions (first pass and follow-up passes), the preload outcomes of
 * the turns, and the chat model's own calls of the skill-loading tool, read from stored rows.
 */
class AISkillCatalogSkillLoadSourcesTest extends IntegrationTestCase
{
    public function testAppliedDecisionsCountPerPassAndUnappliedOnesNot(): void
    {
        $skillLoadSources = AISkillCatalogSkillLoadSources::fromTurnEventRowsAndModelLoadCounts(self::rowsOf([
            ['kind' => 'decision', 'payload' => '{"pass":1,"applied":true,"admittedSkillNames":["Support.Tickets"]}'],
            ['kind' => 'decision', 'payload' => '{"pass":1,"applied":true,"admittedSkillNames":["Support.Tickets","Support.Tickets"]}'],
            ['kind' => 'decision', 'payload' => '{"pass":2,"applied":true,"unlockedByRootSkillName":"Agent.Web.Search","admittedSkillNames":["Agent.Web.Downloads"]}'],
            ['kind' => 'decision', 'payload' => '{"pass":1,"applied":false,"admittedSkillNames":["Records.Finder"]}'],
            ['kind' => 'decision', 'payload' => '{"pass":2,"applied":true,"admittedSkillNames":[]}'],
        ]), new AISkillCatalogSkillLoadCounts());

        self::assertSame([['Support.Tickets', 2, 0], ['Agent.Web.Downloads', 0, 1]], self::countsOf($skillLoadSources, ['preloadCount', 'subPassPreloadCount']));
        self::assertSame(5, $skillLoadSources->countedEventCount);
    }

    public function testThePreloadOutcomesCountPerTurnAndPerSkill(): void
    {
        $skillLoadSources = AISkillCatalogSkillLoadSources::fromTurnEventRowsAndModelLoadCounts(self::rowsOf([
            ['kind' => 'preloadOutcome', 'payload' => '{"outcome":"used","preloadedSkillNames":["Support.Tickets"],"pass":2}'],
            ['kind' => 'preloadOutcome', 'payload' => '{"outcome":"used","preloadedSkillNames":["Support.Tickets","Agent.Web.Search"]}'],
            ['kind' => 'preloadOutcome', 'payload' => '{"outcome":"unused","preloadedSkillNames":["Agent.Web.Search"]}'],
            ['kind' => 'preloadOutcome', 'payload' => '{"outcome":"skipped","preloadedSkillNames":["Agent.Web.Search"]}'],
            ['kind' => 'preloadOutcome', 'payload' => 'not json'],
        ]), new AISkillCatalogSkillLoadCounts());

        self::assertSame(2, $skillLoadSources->preloadUsedTurnCount);
        self::assertSame(1, $skillLoadSources->preloadUnusedTurnCount);
        self::assertEqualsWithDelta(2 / 3, $skillLoadSources->preloadUsedShare, 0.0001);
        self::assertSame(
            [['Agent.Web.Search', 1, 1], ['Support.Tickets', 2, 0]],
            self::countsOf($skillLoadSources, ['preloadUsedCount', 'preloadUnusedCount'])
        );
    }

    public function testTheChatModelsLoadsComeFirstAndAPreloadCandidateShows(): void
    {
        $modelLoadCounts = AISkillCatalogSkillLoadCounts::fromArgumentTexts([
            '{"skill_names":["Accounts.Profiles"]}',
            '{"skill_names":["Accounts.Profiles","Support.Tickets"]}',
        ]);
        $skillLoadSources = AISkillCatalogSkillLoadSources::fromTurnEventRowsAndModelLoadCounts(self::rowsOf([
            ['kind' => 'decision', 'payload' => '{"pass":1,"applied":true,"admittedSkillNames":["Support.Tickets"]}'],
            ['kind' => 'decision', 'payload' => '{"pass":1,"applied":true,"admittedSkillNames":["Chronicle.Review"]}'],
        ]), $modelLoadCounts);

        self::assertSame(
            [['Accounts.Profiles', 2, 0], ['Support.Tickets', 1, 1], ['Chronicle.Review', 0, 1]],
            self::countsOf($skillLoadSources, ['modelLoadCount', 'preloadCount'])
        );
        self::assertSame(2, $skillLoadSources->getByUniqueKey(AISkillCatalogSkillLoadSource::uniqueKeyStatic('Support.Tickets'))?->getTotalLoadCount());
        self::assertTrue($skillLoadSources->isModelLoadCountAvailable);
        self::assertNull($skillLoadSources->preloadUsedShare, 'no preloading turn: no share');
    }

    public function testWithoutTheChatModelsLoadsThePreloadFiguresStay(): void
    {
        $skillLoadSources = AISkillCatalogSkillLoadSources::fromTurnEventRowsAndModelLoadCounts(self::rowsOf([
            ['kind' => 'decision', 'payload' => ['pass' => 1, 'applied' => true, 'admittedSkillNames' => ['Support.Tickets']]],
            ['kind' => 'decision', 'payload' => json_encode('{"pass":3,"applied":true,"admittedSkillNames":["Support.Knowledge"]}')],
        ]), null);

        self::assertFalse($skillLoadSources->isModelLoadCountAvailable);
        self::assertSame([['Support.Knowledge', 0, 1], ['Support.Tickets', 1, 0]], self::countsOf($skillLoadSources, ['preloadCount', 'subPassPreloadCount']), 'equal preload totals by name');
    }

    public function testTheSourcesAreASetOnTheWire(): void
    {
        $skillLoadSources = AISkillCatalogSkillLoadSources::fromTurnEventRowsAndModelLoadCounts(self::rowsOf([
            ['kind' => 'preloadOutcome', 'payload' => '{"outcome":"used","preloadedSkillNames":["Support.Tickets"]}'],
        ]), AISkillCatalogSkillLoadCounts::fromArgumentTexts(['{"skill_names":["Support.Tickets"]}']));
        $serialized = json_decode((string)json_encode($skillLoadSources->toObject(forPersistence: false)), true);

        self::assertSame('Support.Tickets', $serialized['elements'][0]['skillName'] ?? null);
        self::assertSame(1, $serialized['elements'][0]['modelLoadCount'] ?? null);
        self::assertSame(1, $serialized['elements'][0]['preloadUsedCount'] ?? null);
        self::assertSame(1, $serialized['preloadUsedTurnCount'] ?? null);
        self::assertEquals(1, $serialized['preloadUsedShare'] ?? null);
    }

    /**
     * The set of stored events: each `kind` with its stored `payload`.
     *
     * @param array<int, array<string, mixed>> $storedEvents
     */
    protected static function rowsOf(array $storedEvents): AISkillCatalogTurnEventRows
    {
        $turnEventRows = new AISkillCatalogTurnEventRows();
        foreach ($storedEvents as $storedEvent) {
            $turnEventRows->addStoredEvent((string)$storedEvent['kind'], $storedEvent['payload'] ?? null);
        }
        return $turnEventRows;
    }

    /**
     * @param string[] $propertyNames
     * @return array<int, array<int, string|int>>
     */
    protected static function countsOf(AISkillCatalogSkillLoadSources $skillLoadSources, array $propertyNames): array
    {
        return array_map(
            static fn (AISkillCatalogSkillLoadSource $skillLoadSource): array => [$skillLoadSource->skillName, ...array_map(static fn (string $propertyName): int => $skillLoadSource->{$propertyName}, $propertyNames)],
            $skillLoadSources->getElements()
        );
    }
}
