<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceChatOrigin;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceChatOrigins;
use DDD\Tests\Agents\Support\UnitTestCase;

/** The origins of the rounds in a chat channel: one per round, found by its turn number. */
class AgentTraceChatOriginsTest extends UnitTestCase
{
    public function testAnOriginIsFoundByItsTurnNumberAndARoundWithoutOneAnswersNull(): void
    {
        $agentTraceChatOrigins = new AgentTraceChatOrigins();
        $firstOrigin = AgentTraceChatOrigin::of(1, 'Jana', '#support', 'SLACK');
        $thirdOrigin = AgentTraceChatOrigin::of(3, null, '#support', 'SLACK');
        $duplicateOrigin = AgentTraceChatOrigin::of(1, 'Duplicate', '#other', 'SLACK');
        $agentTraceChatOrigins->add($firstOrigin, $thirdOrigin, $duplicateOrigin);

        self::assertSame(2, $agentTraceChatOrigins->count(), 'one origin per round');
        self::assertSame('Jana', $agentTraceChatOrigins->findOfTurnNumber(1)?->authorName);
        self::assertSame('#support', $agentTraceChatOrigins->findOfTurnNumber(3)?->place);
        self::assertNull($agentTraceChatOrigins->findOfTurnNumber(2));
    }
}
