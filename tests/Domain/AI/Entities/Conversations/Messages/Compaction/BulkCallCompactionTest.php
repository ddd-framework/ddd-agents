<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages\Compaction;

use DDD\Domain\AI\Entities\Conversations\Diagnostics\PromptCacheDiffReport;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolCompactedAfterTurn;
use DDD\Presentation\Mcp\Client\Agents\AgentImageGenerationMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionMethod;

/** A finished picture call of an earlier turn rides as one line of arguments and one line of result. */
class BulkCallCompactionTest extends UnitTestCase
{
    public function testEveryPictureToolIsCompactedAfterItsTurn(): void
    {
        foreach (['generateImages', 'generateImageSet', 'editImage', 'enhanceImage', 'removeBackground'] as $toolName) {
            self::assertCount(1, (new ReflectionMethod(AgentImageGenerationMCPPackage::class, $toolName))->getAttributes(MCPToolCompactedAfterTurn::class), $toolName);
        }
        self::assertCount(0, (new ReflectionMethod(AgentImageGenerationMCPPackage::class, 'listImageModels'))->getAttributes(MCPToolCompactedAfterTurn::class));
    }

    public function testTheCompactedCallIsOneLineOfArgumentsAndOneOfResult(): void
    {
        $message = $this->buildPictureCallRow();

        self::assertSame('{"compacted":true}', $message->toOpenAiToolCallEntryArray(false, true)['function']['arguments']);
        self::assertStringContainsString('A watercolour lion', $message->toOpenAiToolCallEntryArray()['function']['arguments'], 'the running turn keeps the call');
        $compactedResult = $message->toOpenAiToolResultArray(compacted: true);
        self::assertSame('[generateImages, an earlier turn: done — drive/812, drive/813, drive/700 (files in the drive)]', $compactedResult['content']);
        self::assertSame('call_1', $compactedResult['tool_call_id']);
        self::assertStringContainsString('Saved 2 pictures', (string)$message->toOpenAiToolResultArray()['content']);
    }

    public function testManyReferencesAreCountedAndTheCacheDiffNamesTheCause(): void
    {
        $toolCall = new ToolCall();
        $toolCall->name = 'generateImages';
        $toolCall->result = implode(' ', array_map(static fn (int $fileId): string => 'drive/' . $fileId, range(1, 15)));
        self::assertStringEndsWith(' and 3 more (files in the drive)]', $toolCall->buildCompactedResultLine());
        self::assertSame('bulkCallCompacted', PromptCacheDiffReport::CAUSE_BULK_CALL_COMPACTED);
    }

    protected function buildPictureCallRow(): AIConversationMessage
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_1';
        $toolCall->name = 'generateImages';
        $toolCall->arguments = ['prompt' => 'A watercolour lion cub sitting on a rock, soft pastel background, children\'s book style'];
        $toolCall->result = "Saved 2 pictures: drive/812 \"lion-1.png\", drive/813 \"lion-2.png\" in the folder drive/700.\nModel gpt-image, 1024×1024, medium.";
        $message = new AIConversationMessage();
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->toolCall = $toolCall;
        return $message;
    }

    public function testOnTheWireOnlyTheCallsOfEarlierTurnsAreCompacted(): void
    {
        $earlierCall = $this->buildPictureCallRow();
        $earlierCall->indexInConversation = 1;
        $currentCall = $this->buildPictureCallRow();
        $currentCall->toolCall->toolCallId = 'call_2';
        $currentCall->indexInConversation = 4;
        $rows = [$this->ownerRow(0), $earlierCall, $this->assistantRow(2), $this->ownerRow(3), $currentCall];
        /** @var ArgusAIAgentConversationWithPictureToolsDouble $argusAIAgentConversation */
        $argusAIAgentConversation = self::instantiateWithoutConstructor(ArgusAIAgentConversationWithPictureToolsDouble::class);
        $compactedIds = (new \ReflectionMethod($argusAIAgentConversation, 'findCompactedBulkCallObjectIds'))->invoke($argusAIAgentConversation, $rows, 3, null);
        self::assertSame([spl_object_id($earlierCall) => true], $compactedIds);
    }

    protected function ownerRow(int $index): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->indexInConversation = $index;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->message = 'Make pictures.';
        return $message;
    }

    protected function assistantRow(int $index): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->indexInConversation = $index;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->message = 'Done.';
        return $message;
    }
}
