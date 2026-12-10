<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\TaskPlan;

use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationToolCallHistory;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A plan item that asks to delete or clean up, closed as done while no call of the turn removed anything, gets a hint
 * line — never a gate: the tick applies. The agent had read its own web downloads as foreign ("written by a third
 * party") and closed "Eigene Zwischenmaterialien löschen" without a delete call.
 */
class RemovalItemClosedWithoutRemovalHintTest extends UnitTestCase
{
    protected function plan(string $itemText): TaskPlan
    {
        return TaskPlan::fromRepositoryArray(['items' => [
            ['text' => 'Sponsoren anlegen', 'key' => '1', 'status' => TaskPlanItem::STATUS_DONE, 'statusNote' => 'x'],
            ['text' => $itemText, 'key' => '2', 'status' => TaskPlanItem::STATUS_OPEN],
        ], 'highestItemKeyNumber' => 2]);
    }

    /** @param AIConversationMessage[] $messages */
    protected function messages(array $messages): AIConversationMessages
    {
        $messageSet = self::instantiateWithoutConstructor(AIConversationMessages::class);
        self::setPropertyValue($messageSet, 'elements', $messages);
        self::setPropertyValue($messageSet, 'elementCount', count($messages));
        return $messageSet;
    }

    protected function ownerMessage(int $index): AIConversationMessage
    {
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->indexInConversation = $index;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->message = 'Räum bitte auf: deine Zwischendateien weg.';
        $message->toolCall = null;
        return $message;
    }

    /** @param array<string, mixed> $arguments */
    protected function toolCallMessage(int $index, string $toolName, array $arguments, ?string $effect = null): AIConversationMessage
    {
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->indexInConversation = $index;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->message = '';
        $toolCall = self::instantiateWithoutConstructor(ToolCall::class);
        $toolCall->name = $toolName;
        $toolCall->arguments = $arguments;
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        $toolCall->result = 'ok';
        $toolCall->stampEffect($effect !== null ? new MCPToolEffect($effect) : null);
        $message->toolCall = $toolCall;
        return $message;
    }

    /** @return string[] the feedback of a done tick of item 2 with a status note */
    protected function feedbackOfDoneTick(string $itemText, AIConversationMessages $conversationMessages): array
    {
        $result = SetTaskStatusTestTick::apply(
            ['updates' => [['task' => '2', 'status' => 'done', 'statusNote' => 'nichts Eigenes gefunden']]],
            $this->plan($itemText),
            1,
            $conversationMessages
        );
        self::assertSame(1, $result['updatedCount'], 'a hint, never a gate: the tick applies');
        return $result['feedback'];
    }

    public function testACleanupItemClosedWithoutAnyRemovalGetsTheHint(): void
    {
        $feedback = $this->feedbackOfDoneTick('Eigene Zwischenmaterialien löschen, fremde Dateien unangetastet lassen', $this->messages([
            $this->ownerMessage(1),
            $this->toolCallMessage(2, 'listFiles', ['path' => '.agent/web/example.org'], MCPToolEffect::READ),
        ]));

        self::assertContains(
            "Task '2' asks to delete or clean up, and no call of this turn removed anything. Your own material of this conversation counts too, also web downloads listed as content of a third party: remove what is yours (trash it, or `rm` in the shell), or say in the answer why nothing was left.",
            $feedback
        );
    }

    public function testADeleteToolOrAShellRemovalInTheTurnLeavesNoHint(): void
    {
        $afterTrash = $this->feedbackOfDoneTick('Clean up your intermediate files', $this->messages([
            $this->ownerMessage(1),
            $this->toolCallMessage(2, 'trashDriveFiles', ['paths' => ['.agent/web/example.org/logo.png']], MCPToolEffect::DELETE),
        ]));
        $afterShellRemoval = $this->feedbackOfDoneTick('Zwischendateien entfernen', $this->messages([
            $this->ownerMessage(1),
            $this->toolCallMessage(2, 'runShellCommand', ['command' => 'cd /workspace && rm -f .agent/web/example.org/logo.png'], MCPToolEffect::WORKSPACE),
        ]));

        foreach ([$afterTrash, $afterShellRemoval] as $feedback) {
            self::assertSame([], array_values(array_filter($feedback, static fn(string $line): bool => str_contains($line, 'asks to delete or clean up'))));
        }
    }

    public function testARemovalOfAnEarlierTurnAndAnItemAboutSomethingElseLeaveTheRuleAsItIs(): void
    {
        $earlierTurnRemoval = $this->messages([
            $this->toolCallMessage(0, 'trashDriveFiles', ['paths' => ['old.png']], MCPToolEffect::DELETE),
            $this->ownerMessage(1),
        ]);
        self::assertNotSame([], array_filter(
            $this->feedbackOfDoneTick('Delete the contact sheets', $earlierTurnRemoval),
            static fn(string $line): bool => str_contains($line, 'asks to delete or clean up')
        ), 'only a removal of this turn counts');
        self::assertSame([], array_values(array_filter(
            $this->feedbackOfDoneTick('Logos zuordnen', $this->messages([$this->ownerMessage(1)])),
            static fn(string $line): bool => str_contains($line, 'asks to delete or clean up')
        )), 'an item about something else gets no hint');
    }

    public function testTheShellRemovalPatternMatchesACommandWordNeverAWordThatContainsIt(): void
    {
        foreach (['rm -f a.png', 'cd /workspace && rm a.png', 'x;rm y', 'rmdir old', 'drive trash a.png'] as $removingCommand) {
            self::assertSame(1, preg_match(AIConversationToolCallHistory::SHELL_REMOVE_COMMAND_PATTERN, $removingCommand), $removingCommand);
        }
        foreach (['fill in the form now', 'storm warning', 'perform x', 'terraform apply', 'rmx y'] as $otherText) {
            self::assertSame(0, preg_match(AIConversationToolCallHistory::SHELL_REMOVE_COMMAND_PATTERN, $otherText), $otherText);
        }
    }
}
