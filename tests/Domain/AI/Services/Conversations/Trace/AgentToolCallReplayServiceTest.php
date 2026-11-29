<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCallEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffectCatalog;
use DDD\Domain\AI\Services\Conversations\Trace\AgentToolCallReplayService;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionProperty;

/**
 * Which stored tool calls may be run again: only a call whose stored effect is READ and whose tool declares READ
 * today. Everything else is refused, whatever the tool is called.
 */
class AgentToolCallReplayServiceTest extends UnitTestCase
{
    /** @var mixed The memo of the effect catalog before the test */
    protected mixed $effectsByToolNameBeforeTest = null;

    protected function setUp(): void
    {
        parent::setUp();
        $effectsMemo = new ReflectionProperty(MCPToolEffectCatalog::class, 'effectsByToolName');
        $this->effectsByToolNameBeforeTest = $effectsMemo->getValue();
        $effectsMemo->setValue(null, [
            'searchReports' => new MCPToolEffect(MCPToolEffect::READ),
            'getAndArchiveReport' => new MCPToolEffect(MCPToolEffect::WRITE),
            'listWorkspaceFiles' => new MCPToolEffect(MCPToolEffect::WORKSPACE),
        ]);
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(MCPToolEffectCatalog::class, 'effectsByToolName'))->setValue(null, $this->effectsByToolNameBeforeTest);
        parent::tearDown();
    }

    public function testAStoredReadOfAToolThatStillDeclaresReadIsReplayable(): void
    {
        self::assertTrue($this->buildService()->isReplayable($this->buildToolCall('searchReports', MCPToolEffect::READ)));
    }

    public function testACallStoredBeforeTheEffectStampIsRefused(): void
    {
        self::assertFalse($this->buildService()->isReplayable($this->buildToolCall('searchReports', null)));
    }

    public function testAStoredWriteDeleteWorkspaceOrUndeclaredEffectIsRefused(): void
    {
        foreach ([MCPToolEffect::WRITE, MCPToolEffect::DELETE, MCPToolEffect::WORKSPACE, ToolCallEffect::NONE] as $storedEffect) {
            self::assertFalse($this->buildService()->isReplayable($this->buildToolCall('searchReports', $storedEffect)), $storedEffect);
        }
    }

    public function testAStoredReadOfAToolThatDeclaresAnotherEffectTodayIsRefused(): void
    {
        self::assertFalse($this->buildService()->isReplayable($this->buildToolCall('getAndArchiveReport', MCPToolEffect::READ)), 'the tool writes today');
        self::assertFalse($this->buildService()->isReplayable($this->buildToolCall('listWorkspaceFiles', MCPToolEffect::READ)), 'the tool changes the workspace today');
    }

    public function testACallWithoutAToolNameIsRefused(): void
    {
        self::assertFalse($this->buildService()->isReplayable($this->buildToolCall('', MCPToolEffect::READ)));
    }

    protected function buildService(): AgentToolCallReplayService
    {
        return (new \ReflectionClass(AgentToolCallReplayService::class))->newInstanceWithoutConstructor();
    }

    protected function buildToolCall(string $toolName, ?string $storedEffect): ToolCall
    {
        $toolCall = new ToolCall();
        $toolCall->name = $toolName;
        if ($storedEffect !== null) {
            $toolCall->effect = new ToolCallEffect();
            $toolCall->effect->effect = $storedEffect;
        }
        return $toolCall;
    }
}
