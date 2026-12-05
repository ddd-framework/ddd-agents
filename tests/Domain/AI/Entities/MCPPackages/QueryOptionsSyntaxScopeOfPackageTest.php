<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\MCPPackages;

use DDD\Domain\AI\Entities\MCPPackages\MCPPackageDocumentation;
use DDD\Domain\Base\Entities\QueryOptions\QueryOptionsSyntax;
use DDD\Presentation\Mcp\Client\Agents\AgentTasksMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The QueryOptions grammar a package's tools need: the task tools hide expand and select and offer plain filter
 * properties without a fulltext index, so their block carries filters and orderBy only, without `ft` and dot-notation.
 */
class QueryOptionsSyntaxScopeOfPackageTest extends UnitTestCase
{
    public function testThePackageOwesOnlyTheFamiliesAndFeaturesItsToolsShow(): void
    {
        $queryOptionsSyntaxScope = MCPPackageDocumentation::findQueryOptionsSyntaxScopeOfPackage(AgentTasksMCPPackage::class);
        $this->assertNotNull($queryOptionsSyntaxScope);
        $this->assertTrue($queryOptionsSyntaxScope->showsFilters);
        $this->assertTrue($queryOptionsSyntaxScope->showsOrderBy);
        $this->assertFalse($queryOptionsSyntaxScope->showsExpand, 'hidden by #[MCPHiddenQueryOptions]');
        $this->assertFalse($queryOptionsSyntaxScope->showsSelect, 'hidden by #[MCPHiddenQueryOptions]');
        $this->assertFalse($queryOptionsSyntaxScope->showsFulltext, 'no offered filter property has a FULLTEXT index');
        $this->assertFalse($queryOptionsSyntaxScope->showsDottedPaths);

        $documentation = QueryOptionsSyntax::getSyntaxDocumentation($queryOptionsSyntaxScope);
        $this->assertStringContainsString('### filters', $documentation);
        $this->assertStringNotContainsString('### expand', $documentation);
        $this->assertStringNotContainsString(' ft ', $documentation);
        $this->assertLessThan(strlen(QueryOptionsSyntax::getSyntaxDocumentation()) / 2, strlen($documentation));
    }
}
