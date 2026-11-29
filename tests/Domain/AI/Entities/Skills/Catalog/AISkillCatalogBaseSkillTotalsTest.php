<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Skills\Catalog;

use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogEntry;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogPackage;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogTool;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogToolComponents;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogTotals;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A base skill is pinned into every conversation: it has no catalog line, so the catalog cost of a fresh conversation
 * leaves it out, and its whole footprint is counted as base load.
 */
class AISkillCatalogBaseSkillTotalsTest extends UnitTestCase
{
    public function testABaseSkillIsLeftOutOfTheCatalogCostAndCountedAsBaseLoad(): void
    {
        $baseSkill = AISkillCatalogEntry::make('Agent.Files', 900, 400, 500, 2, [$this->package('readFile', 'writeFile')], false, [], 30, [], [], true);
        $generalSkill = AISkillCatalogEntry::make('Admin.Finder', 700, 300, 400, 1, [$this->package('findCampaigns')], false, [], 25);
        $totals = AISkillCatalogTotals::make(2, 2, 2, 3, 3, 1600, 700, 900, 2, 0, 55);

        $totals->applyPurposeSplit([$baseSkill, $generalSkill], 0);

        self::assertSame(25, $totals->rootCatalogTokens, 'only the general skill has a catalog line');
        self::assertSame(1, $totals->baseSkillCount);
        self::assertSame(900, $totals->baseSkillTokens, 'instruction block and tools of the base skill');
        self::assertSame(2, $totals->baseToolCount);
        self::assertSame(400, $totals->baseInstructionTokens);
        self::assertSame(2, $totals->generalRootSkillCount, 'a base skill stays a general skill');
        self::assertSame(1600, $totals->generalSumOfSkillTotals);
    }

    public function testWithoutBaseSkillsTheCatalogCostIsEveryGeneralRootLine(): void
    {
        $totals = AISkillCatalogTotals::make(1, 1, 1, 1, 1, 700, 300, 400, 1, 0, 25);
        $totals->applyPurposeSplit([AISkillCatalogEntry::make('Admin.Finder', 700, 300, 400, 1, [$this->package('findCampaigns')], false, [], 25)], 0);

        self::assertSame(25, $totals->rootCatalogTokens);
        self::assertSame(0, $totals->baseSkillCount);
        self::assertSame(0, $totals->baseSkillTokens);
    }

    protected function package(string ...$toolNames): AISkillCatalogPackage
    {
        $tools = array_map(static fn (string $toolName): AISkillCatalogTool => AISkillCatalogTool::make($toolName, 100, AISkillCatalogToolComponents::make(100, 20, [], [], 10)), $toolNames);
        return AISkillCatalogPackage::make('TestPackage', 100 * count($tools), count($tools), $tools);
    }
}
