<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Compaction;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Compaction\CompactionCharacterization\CompactionCharacterizationFixtures;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * {@see AIConversation::buildLeafCompactionInput()} over a space move's timeline line: the summarizer reads the
 * readable line, never the line's data block (`<!-- agentSpaceMove {…} -->`). Container-free.
 */
class LeafCompactionInputWithoutSpaceMoveDataBlockTest extends UnitTestCase
{
    use CompactionCharacterizationFixtures;

    public function testTheSummarizerReadsTheMoveLineWithoutItsDataBlock(): void
    {
        $moveLineMessage = self::fixtureInstantiate(AIConversationMessage::class);
        $moveLineMessage->indexInConversation = 1;
        $moveLineMessage->messageType = AIConversationMessage::MESSAGE_TOOL_MESSAGE;
        $moveLineMessage->role = AIConversationMessage::ROLE_ASSISTANT;
        $moveLineMessage->toolCall = null;
        $moveLineMessage->message = "Conversation moved from \"Personal\" to \"Team\".\n"
            . '<!-- agentSpaceMove {"from":{"kind":"PERSONAL","id":12,"key":12,"name":"Personal"},"to":{"kind":"SHARED","id":34,"key":9034,"name":"Team"}} -->';
        $conversation = self::fixtureConversation(7);
        $conversation->messages = self::fixtureMessageSet([self::fixtureAssistantMessage(0), $moveLineMessage, self::fixtureAssistantMessage(2)]);

        $leafCompactionInput = $conversation->buildLeafCompactionInput(0, 2);

        self::assertStringContainsString('Conversation moved from "Personal" to "Team".', $leafCompactionInput);
        self::assertStringNotContainsString('agentSpaceMove', $leafCompactionInput);
        self::assertStringNotContainsString('<!--', $leafCompactionInput);
        self::assertStringContainsString('reply 2', $leafCompactionInput);
    }
}
