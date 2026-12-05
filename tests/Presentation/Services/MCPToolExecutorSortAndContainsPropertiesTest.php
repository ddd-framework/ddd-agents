<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services;

use DDD\Domain\AI\Entities\MCPPackages\MCPPackageDocumentation;
use DDD\Domain\AI\Entities\MCPPackages\MCPTool;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeConversationListMCPPackage;
use DDD\Tests\Agents\Presentation\Services\Probes\TargetAgentSpaceObservingToolExecutor;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * A list tool that lets the agent sort on a property it does not filter on (#[MCPExposedSortProperties]) and search a
 * part of a text property (#[MCPContainsFilterProperties]): the schema documents both, the executor takes the sort-only
 * property in `orderBy` only and refuses a `*` wildcard on every other property, naming the allowed ones.
 */
class MCPToolExecutorSortAndContainsPropertiesTest extends UnitTestCase
{
    protected const string TOOL_NAME = 'probeListConversationsSortedAndSearched';

    protected ?Account $accountBeforeTest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accountBeforeTest = AuthService::instance()->getAccount();
        static::authenticate(null);
        ProbeConversationListMCPPackage::forgetRuns();
    }

    protected function tearDown(): void
    {
        ProbeConversationListMCPPackage::forgetRuns();
        static::authenticate($this->accountBeforeTest);
        parent::tearDown();
    }

    public function testASortOnlyPropertySortsButDoesNotFilter(): void
    {
        $sortResponse = $this->callTool(['filters' => "runState eq 'IDLE'", 'orderBy' => 'created desc, id asc']);
        self::assertFalse($sortResponse->isError, json_encode($sortResponse->content, JSON_THROW_ON_ERROR));
        self::assertSame([self::TOOL_NAME], ProbeConversationListMCPPackage::$toolNamesOfRuns);

        $filterResponse = $this->callTool(['filters' => "created ge '2026-12-01'"]);
        self::assertTrue($filterResponse->isError);
        self::assertSame(
            "Tool 'probeListConversationsSortedAndSearched' does not filter or sort on created as asked — filter on: runState, purposeName; sort on: runState, purposeName, created, id.",
            $filterResponse->content[0]['text']
        );
    }

    public function testAContainsSearchRunsOnlyOnTheOpenedProperty(): void
    {
        $containsResponse = $this->callTool(['filters' => "purposeName eq '*Report*'"]);
        self::assertFalse($containsResponse->isError, json_encode($containsResponse->content, JSON_THROW_ON_ERROR));

        $refusedResponse = $this->callTool(['filters' => "purposeName eq '*Report*' and runState in ['ID*','RUNNING']"]);
        self::assertTrue($refusedResponse->isError);
        self::assertSame(
            "Tool 'probeListConversationsSortedAndSearched' searches for a part of a value (`*`) only on purposeName — compare runState with its whole value, without `*`.",
            $refusedResponse->content[0]['text']
        );
        self::assertSame([self::TOOL_NAME], ProbeConversationListMCPPackage::$toolNamesOfRuns, 'the refused call did not run');
    }

    public function testTheSchemaDocumentsTheContainsFormAndTheSortableProperties(): void
    {
        $mcpPackageDocumentation = new MCPPackageDocumentation();
        $mcpPackageDocumentation->name = 'probe';
        $mcpTool = MCPTool::createFromReflectionMethod(
            $mcpPackageDocumentation,
            new ReflectionClass(ProbeConversationListMCPPackage::class),
            new ReflectionMethod(ProbeConversationListMCPPackage::class, self::TOOL_NAME)
        );

        $filtersDescription = (string)$mcpTool->inputSchema->properties['filters']->description;
        self::assertStringContainsString("- `purposeName` - contains: `purposeName eq '*text*'`", $filtersDescription);
        self::assertStringNotContainsString('`created`', $filtersDescription, 'a sort-only property is no filter');
        self::assertStringEndsWith(
            'Sortable properties: `runState`, `purposeName`, `created`.',
            (string)$mcpTool->inputSchema->properties['orderBy']->description
        );
    }

    /**
     * @param array<string, mixed> $arguments
     */
    protected function callTool(array $arguments): MCPToolResponse
    {
        $executor = new TargetAgentSpaceObservingToolExecutor();
        $executor->answersWithStubbedTargetAgentSpace = true;
        return $executor->callDispatchTool(self::TOOL_NAME, $arguments, [ProbeConversationListMCPPackage::class], null);
    }

    protected static function authenticate(?Account $account): void
    {
        (new ReflectionProperty(AuthService::class, 'account'))->setValue(null, $account);
    }
}
