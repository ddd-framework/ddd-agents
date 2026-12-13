<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Two folds of the current turn that go by STRETCH — the end of background work opens a new stretch inside the same
 * owner turn (a notification is no turn initiator), and a stretch ends at an accepted final text:
 * - the checked stop's bounce count ({@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnMessages::countTaskPlanOpenBouncesInCurrentChunk()}):
 *   at most one bounce per chunk AND stretch, so a bounce of the first stretch never uses up the check of the stretch a
 *   job end opens;
 * - the calls the platform refused for now that still stand
 *   ({@see \DDD\Domain\AI\Entities\Conversations\Messages\AIConversationTurnMessages::getToolNamesOfStandingTemporaryRefusals()}):
 *   a refusal without a later COMPLETED call of the same identity in the newest stretch.
 */
class AIConversationTurnMessagesStretchesTest extends UnitTestCase
{
    public function testABounceOfAnEarlierStretchDoesNotUseUpTheCheckOfTheStretchAJobEndOpens(): void
    {
        $firstStretch = [
            $this->ownerText('Start these three commands.', 0),
            $this->modelCall('shell', AIConversationMessage::STATUS_COMPLETED, 1, ['command' => 'sleep 120 && echo a']),
            $this->signal(AIConversationMessage::SIGNAL_SOURCE_TASK_PLAN_OPEN_BOUNCE, 2),
        ];
        self::assertSame(1, $this->messages(...$firstStretch)->buildCurrentTurn()->countTaskPlanOpenBouncesInCurrentChunk(), 'the bounce of this stretch counts');

        $answer = $this->answer('Command 1 runs as job #215.', 3);
        $jobEnd = $this->signal(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED, 4);
        $secondStretch = $this->messages(...$firstStretch, ...[$answer, $jobEnd])->buildCurrentTurn();
        self::assertSame(0, $secondStretch->countTaskPlanOpenBouncesInCurrentChunk(), 'the stretch the job end opened has its own check');
        self::assertTrue($secondStretch->readsBackgroundWorkResults());

        $bouncedSecondStretch = $this->messages(...$firstStretch, ...[$answer, $jobEnd, $this->signal(AIConversationMessage::SIGNAL_SOURCE_TASK_PLAN_OPEN_BOUNCE, 5)])->buildCurrentTurn();
        self::assertSame(1, $bouncedSecondStretch->countTaskPlanOpenBouncesInCurrentChunk(), 'one bounce per stretch');
    }

    public function testAChunkYieldStillResetsTheCountInsideAStretch(): void
    {
        $turn = $this->messages(
            $this->ownerText('Audit the listings.', 0),
            $this->signal(AIConversationMessage::SIGNAL_SOURCE_TASK_PLAN_OPEN_BOUNCE, 1),
            $this->modelCall('readListing', AIConversationMessage::STATUS_COMPLETED, 2, ['id' => 1]),
            $this->signal(AIConversationMessage::SIGNAL_SOURCE_TURN_CONTINUATION, 3)
        )->buildCurrentTurn();
        self::assertSame(0, $turn->countTaskPlanOpenBouncesInCurrentChunk());
    }

    public function testATemporaryRefusalStandsUntilTheSameCallCompletedInTheStretch(): void
    {
        $refusedCall = $this->modelCall('shell', AIConversationMessage::STATUS_FAILED, 1, ['command' => 'sleep 120 && echo c', 'background' => true]);
        $refusedCall->toolCall->wasRefusedTemporarily = true;
        $otherFailure = $this->modelCall('readFile', AIConversationMessage::STATUS_FAILED, 2, ['path' => 'a.md']);

        $standing = $this->messages($this->ownerText('Start these three commands.', 0), $refusedCall, $otherFailure)->buildCurrentTurn();
        self::assertSame(['shell'], $standing->getToolNamesOfStandingTemporaryRefusals(), 'only the temporary refusal, not a plain failure');

        $otherShellCall = $this->modelCall('shell', AIConversationMessage::STATUS_COMPLETED, 3, ['command' => 'ls']);
        self::assertSame(['shell'], $this->messages($this->ownerText('Start these three commands.', 0), $refusedCall, $otherShellCall)->buildCurrentTurn()->getToolNamesOfStandingTemporaryRefusals(), 'another call of the same tool clears nothing');

        $sameCallCompleted = $this->modelCall('shell', AIConversationMessage::STATUS_COMPLETED, 3, ['background' => true, 'command' => 'sleep 120 && echo c']);
        self::assertSame([], $this->messages($this->ownerText('Start these three commands.', 0), $refusedCall, $sameCallCompleted)->buildCurrentTurn()->getToolNamesOfStandingTemporaryRefusals());
    }

    public function testABusyServiceRefusalWithARetryTimeIsListedApart(): void
    {
        $shellRefusal = $this->modelCall('shell', AIConversationMessage::STATUS_FAILED, 1, ['command' => 'sleep 120 && echo c', 'background' => true]);
        $shellRefusal->toolCall->wasRefusedTemporarily = true;
        $busyServiceRefusal = $this->modelCall('editImage', AIConversationMessage::STATUS_FAILED, 2, ['page' => 3]);
        $busyServiceRefusal->toolCall->wasRefusedTemporarily = true;
        $busyServiceRefusal->toolCall->refusalRetryAfterSeconds = 24;

        $turn = $this->messages($this->ownerText('Make the PDF.', 0), $shellRefusal, $busyServiceRefusal)->buildCurrentTurn();
        self::assertSame(['shell', 'editImage'], $turn->getToolNamesOfStandingTemporaryRefusals());
        self::assertSame(['editImage'], $turn->getToolNamesOfStandingBusyServiceRefusals());
    }

    public function testARefusalOfAnEarlierStretchIsStale(): void
    {
        $refusedCall = $this->modelCall('shell', AIConversationMessage::STATUS_FAILED, 1, ['command' => 'sleep 120 && echo c', 'background' => true]);
        $refusedCall->toolCall->wasRefusedTemporarily = true;
        $turn = $this->messages(
            $this->ownerText('Start these three commands.', 0),
            $refusedCall,
            $this->answer('Command 3 waits for a free place.', 2),
            $this->signal(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED, 3)
        )->buildCurrentTurn();
        self::assertSame([], $turn->getToolNamesOfStandingTemporaryRefusals(), 'the work whose end opened this stretch may be what refused it');
    }

    /**
     * Inside one stretch (no answer in between): a job's end after the refusal frees what refused it — the plan note
     * said "do the item then", so the bounce does not tell the model to mark the item blocked any more.
     */
    public function testARefusalFollowedByAJobEndInTheSameStretchNoLongerStands(): void
    {
        $refusedCall = $this->modelCall('shell', AIConversationMessage::STATUS_FAILED, 1, ['command' => 'sleep 120 && echo c', 'background' => true]);
        $refusedCall->toolCall->wasRefusedTemporarily = true;
        $turn = $this->messages(
            $this->ownerText('Start these three commands.', 0),
            $refusedCall,
            $this->signal(AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED, 2)
        )->buildCurrentTurn();
        self::assertSame([], $turn->getToolNamesOfStandingTemporaryRefusals());
    }

    protected function ownerText(string $text, int $index): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->message = $text;
        $message->indexInConversation = $index;
        return $message;
    }

    protected function answer(string $text, int $index): AIConversationMessage
    {
        $message = $this->ownerText($text, $index);
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->inputTokens = 1200;
        return $message;
    }

    protected function signal(string $signalSource, int $index): AIConversationMessage
    {
        $message = $this->ownerText('[SIGNAL] ' . $signalSource, $index);
        $message->role = AIConversationMessage::ROLE_SYSTEM;
        $message->authorType = AIConversationMessage::AUTHOR_AGENT;
        $message->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $message->signalSource = $signalSource;
        return $message;
    }

    /** @param array<string, mixed> $arguments */
    protected function modelCall(string $toolName, string $status, int $index, array $arguments): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->message = '';
        $message->indexInConversation = $index;
        $message->inputTokens = 1000;
        /** @var ToolCall $toolCall */
        $toolCall = self::instantiateWithoutConstructor(ToolCall::class);
        $toolCall->name = $toolName;
        $toolCall->status = $status;
        $toolCall->arguments = $arguments;
        $message->toolCall = $toolCall;
        return $message;
    }

    protected function messages(AIConversationMessage ...$rows): AIConversationMessages
    {
        $messages = new AIConversationMessages();
        foreach ($rows as $row) {
            $messages->add($row);
        }
        return $messages;
    }
}
