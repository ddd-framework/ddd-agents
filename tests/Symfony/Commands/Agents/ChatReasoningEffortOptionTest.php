<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Symfony\Commands\Agents;

use DDD\Symfony\Commands\Agents\AgentChatCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Exception\InvalidOptionException;

/** `app:agent:chat --reasoning-effort`: low, medium, high or inherit; nothing else */
class ChatReasoningEffortOptionTest extends TestCase
{
    public function testTheOptionTakesTheThreeEffortsAndInherit(): void
    {
        self::assertNull(AgentChatCommand::readFixedReasoningEffortOption(null));
        self::assertSame('low', AgentChatCommand::readFixedReasoningEffortOption(' Low '));
        self::assertSame('high', AgentChatCommand::readFixedReasoningEffortOption('high'));
        self::assertSame('inherit', AgentChatCommand::readFixedReasoningEffortOption('inherit'));
        $this->expectException(InvalidOptionException::class);
        AgentChatCommand::readFixedReasoningEffortOption('max');
    }
}
