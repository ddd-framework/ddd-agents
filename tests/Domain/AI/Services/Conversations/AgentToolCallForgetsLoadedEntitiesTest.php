<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Before every tool call the loop forgets what earlier calls of the turn loaded
 * ({@see AIConversationAgentService::forgetLoadedEntitiesBeforeToolCall()}): a later find() of a row reads it as stored
 * instead of the copy an earlier call registered, and no tool saves that copy back. The loop stamps the cost under
 * `forgetLoaded` in the tool call's loopOverheadMs.
 */
class AgentToolCallForgetsLoadedEntitiesTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        DoctrineEntityRegistry::clear();
        parent::tearDown();
    }

    public function testTheRegistryEntriesOfEarlierCallsAreGone(): void
    {
        $loadedRow = new ToolCallLoadedProbeRow();
        $loadedRow->id = 42;
        DoctrineEntityRegistry::getInstance()->add($loadedRow, DBToolCallLoadedProbeRow::class, 'findQueryHash');
        self::assertNotFalse(DoctrineEntityRegistry::getInstance()->get(DBToolCallLoadedProbeRow::class, 'findQueryHash'));

        $forgetMethod = new ReflectionMethod(AIConversationAgentService::class, 'forgetLoadedEntitiesBeforeToolCall');
        $forgetMethod->invoke((new ReflectionClass(AIConversationAgentService::class))->newInstanceWithoutConstructor());

        self::assertFalse(DoctrineEntityRegistry::getInstance()->get(DBToolCallLoadedProbeRow::class, 'findQueryHash'));
        self::assertSame([], (new ReflectionProperty(DoctrineEntityRegistry::class, 'entityRegistry'))->getValue());
    }

    public function testTheLoopStampsTheCostOfTheReset(): void
    {
        $loopSource = (string)file_get_contents((new ReflectionClass(AIConversationAgentService::class))->getFileName());
        self::assertStringContainsString('$this->forgetLoadedEntitiesBeforeToolCall();', $loopSource);
        self::assertStringContainsString("\$loopOverheadMs['forgetLoaded']", $loopSource);
    }
}
