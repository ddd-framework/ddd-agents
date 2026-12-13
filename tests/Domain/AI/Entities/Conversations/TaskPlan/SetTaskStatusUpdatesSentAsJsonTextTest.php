<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\TaskPlan;

use DDD\Domain\AI\Entities\Conversations\Agent\Tools\SetTaskStatusArguments;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A model that encodes the `updates` argument twice sends the TEXT of the list: the tick reads it as the list.
 */
class SetTaskStatusUpdatesSentAsJsonTextTest extends UnitTestCase
{
    public function testUpdatesSentAsTheTextOfAListAreReadAsTheList(): void
    {
        $setTaskStatusArguments = SetTaskStatusArguments::fromToolArguments(['updates' => ' [{"task":"1","status":"DONE"},{"task":"2","status":"DONE"}]']);

        self::assertTrue($setTaskStatusArguments->hasUpdatesList);
        self::assertSame(2, $setTaskStatusArguments->countUpdates());
        self::assertTrue($setTaskStatusArguments->hasUpdateNamingTaskAddress('2'));
    }

    public function testAnotherTextStaysNoList(): void
    {
        self::assertFalse(SetTaskStatusArguments::fromToolArguments(['updates' => 'task 1 done'])->hasUpdatesList);
        self::assertFalse(SetTaskStatusArguments::fromToolArguments(['updates' => '[not json'])->hasUpdatesList);
        self::assertFalse(SetTaskStatusArguments::fromToolArguments(['updates' => '"[]"'])->hasUpdatesList);
    }
}
