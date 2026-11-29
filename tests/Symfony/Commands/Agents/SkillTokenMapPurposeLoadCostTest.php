<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents;

use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalog;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogEntry;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogPackage;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogTool;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogToolComponents;
use DDD\Domain\AI\Entities\Skills\Catalog\AISkillCatalogTotals;
use DDD\Symfony\Commands\Agents\SkillTokenMapCommand;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The load cost of the token map with the roots a purpose still offers
 * ({@see SkillTokenMapCommand::buildLoadCost()} with `$offeredRootSkillNames`, the base of `--purposes`): only the
 * named roots carry a catalog line, a purpose-bound skill among them counts, a sub-skill never; without the list
 * every root that is not purpose-bound counts, as `--base-load` always did.
 */
class SkillTokenMapPurposeLoadCostTest extends UnitTestCase
{
    public function testWithoutAListEveryGeneralRootCarriesItsCatalogLine(): void
    {
        $loadCost = (new SkillTokenMapCommand())->buildLoadCost($this->buildCatalog(), []);

        self::assertSame(2, $loadCost->catalogLineCount);
        self::assertSame(55, $loadCost->catalogLineTokens);
    }

    public function testThePurposeListBoundsTheCatalogLinesAndCountsAPurposeBoundRoot(): void
    {
        $loadCost = (new SkillTokenMapCommand())->buildLoadCost($this->buildCatalog(), ['Support.Tickets'], ['Challenges.Campaigns', 'Support.Act', 'Support.Sub']);

        self::assertSame(2, $loadCost->catalogLineCount, 'Challenges.Campaigns and the purpose-bound Support.Act; the sub-skill carries no line');
        self::assertSame(45, $loadCost->catalogLineTokens);
        self::assertSame(['Support.Tickets'], $loadCost->combinationSkillNames);
        self::assertSame(300, $loadCost->instructionTokens);
        self::assertSame(1, $loadCost->toolCount);
        self::assertSame(345 + 100, $loadCost->total);
    }

    protected function buildCatalog(): AISkillCatalog
    {
        $campaigns = AISkillCatalogEntry::make('Challenges.Campaigns', 700, 300, 400, 1, [$this->buildPackage('findCampaigns')], false, [], 25);
        $tickets = AISkillCatalogEntry::make('Support.Tickets', 700, 300, 400, 1, [$this->buildPackage('findTickets')], false, ['Support.Sub'], 30);
        $subSkill = AISkillCatalogEntry::make('Support.Sub', 300, 100, 200, 1, [$this->buildPackage('subTool')], true, [], 10);
        $purposeBound = AISkillCatalogEntry::make('Support.Act', 300, 100, 200, 1, [$this->buildPackage('actTool')], false, [], 20);
        $purposeBound->isPurposeBound = true;
        return AISkillCatalog::make(new AISkillCatalogTotals(), [$campaigns, $tickets, $subSkill, $purposeBound]);
    }

    protected function buildPackage(string $toolName): AISkillCatalogPackage
    {
        return AISkillCatalogPackage::make('TestPackage', 100, 1, [AISkillCatalogTool::make($toolName, 100, AISkillCatalogToolComponents::make(100, 20, [], [], 10))]);
    }
}
