<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\ModelResponse;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentTransientMessageIds;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSpeaker;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationTurnSignalsService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A render report of the running turn reaches the model before its final text stands: the chat reported that a widget
 * of this turn showed nothing (an empty file card) while the model wrote "found and shown here"; the candidate is
 * discarded and the model answers again with the report in front of it. Reports of earlier turns, clean reports and
 * reports already handed over do not bounce.
 */
class WidgetRenderReportInTurnTest extends UnitTestCase
{
    protected const int LOOP_START_INDEX = 10;

    protected const string EMPTY_CARD_REPORT = "Widget render report for message 812:\n- widget 1 (DriveFiles #1): empty NO_DATA — The DriveFiles card shows no file: none of its references is readable for the viewer.\nThe owner did not see these widgets as intended.";

    /** @var string[] The texts of the bounces appended, in order */
    protected array $appendedBounceTexts = [];

    public function testAReportOfTheTurnBouncesTheCandidateTextOnce(): void
    {
        $turnSignalsService = $this->buildTurnSignalsService([
            $this->message(800, 5, AIConversationMessage::MESSAGE_TEXT, null, 'earlier answer'),
            $this->message(812, 12, AIConversationMessage::MESSAGE_TOOL_MESSAGE, null, '{"type":"DriveFiles"}'),
            $this->message(813, 13, AIConversationMessage::MESSAGE_SIGNAL, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_RENDER_REPORT, self::EMPTY_CARD_REPORT),
        ]);

        $isRetried = $turnSignalsService->retryCandidateTextOnRenderReportOfTheTurn(new AgentRun(), $this->conversation(), AgentTransientMessageIds::startingAt(900), self::LOOP_START_INDEX, new ModelResponse('Found and shown here.'), null, null, false);

        self::assertTrue($isRetried);
        self::assertCount(1, $this->appendedBounceTexts);
        self::assertStringStartsWith(AIConversationTurnSignalsService::WIDGET_RENDER_REPORT_IN_TURN_LEAD, $this->appendedBounceTexts[0]);
        self::assertStringContainsString(self::EMPTY_CARD_REPORT, $this->appendedBounceTexts[0]);
    }

    public function testCleanReportsReportsOfEarlierTurnsAndHandedOverReportsDoNotBounce(): void
    {
        $mountedWithNote = "Widget render report for message 812:\n- widget 1 (StatsCard #1): mounted INLINE_VALUE_WITHOUT_SOURCE\nThe widgets marked mounted were shown.";
        $ofAnEarlierTurn = str_replace('message 812', 'message 800', self::EMPTY_CARD_REPORT);
        $turnSignalsService = $this->buildTurnSignalsService([
            $this->message(800, 5, AIConversationMessage::MESSAGE_TEXT, null, 'earlier answer'),
            $this->message(801, 6, AIConversationMessage::MESSAGE_SIGNAL, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_RENDER_REPORT, self::EMPTY_CARD_REPORT),
            $this->message(812, 12, AIConversationMessage::MESSAGE_TOOL_MESSAGE, null, '{"type":"DriveFiles"}'),
            $this->message(813, 13, AIConversationMessage::MESSAGE_SIGNAL, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_RENDER_REPORT, $mountedWithNote),
            $this->message(814, 14, AIConversationMessage::MESSAGE_SIGNAL, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_RENDER_REPORT, $ofAnEarlierTurn),
        ]);

        self::assertSame(0, $turnSignalsService->findRenderReportsOfTheTurnNotSeenBeforeFinalText($this->conversation(), self::LOOP_START_INDEX)->count(), 'before the loop, mounted with a note, about an earlier message');

        $handedOver = $this->buildTurnSignalsService([
            $this->message(812, 12, AIConversationMessage::MESSAGE_TOOL_MESSAGE, null, '{"type":"DriveFiles"}'),
            $this->message(813, 13, AIConversationMessage::MESSAGE_SIGNAL, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_RENDER_REPORT, self::EMPTY_CARD_REPORT),
            $this->message(814, 14, AIConversationMessage::MESSAGE_SIGNAL, AIConversationMessage::SIGNAL_SOURCE_WIDGET_RENDER_REPORT_IN_TURN, AIConversationTurnSignalsService::WIDGET_RENDER_REPORT_IN_TURN_LEAD . "\n" . self::EMPTY_CARD_REPORT),
        ]);
        self::assertFalse($handedOver->retryCandidateTextOnRenderReportOfTheTurn(new AgentRun(), $this->conversation(), AgentTransientMessageIds::startingAt(900), self::LOOP_START_INDEX, new ModelResponse('Text.'), null, null, false));
        self::assertSame([], $this->appendedBounceTexts);
    }

    public function testTheBounceIsTheLoopsOwnRowAndTheChunkCountsIt(): void
    {
        self::assertSame(ConversationSignalSpeaker::LOOP, AIConversationSignalSource::WIDGET_RENDER_REPORT_IN_TURN->getSpeaker());
        self::assertFalse(AIConversationSignalSource::WIDGET_RENDER_REPORT_IN_TURN->isPostedByTheClient());
        self::assertFalse(AIConversationSignalSource::WIDGET_RENDER_REPORT_IN_TURN->startsATurn());
        $messages = AIConversationMessages::newInstance();
        foreach ([
            $this->message(1, 1, AIConversationMessage::MESSAGE_SIGNAL, AIConversationMessage::SIGNAL_SOURCE_WIDGET_RENDER_REPORT_IN_TURN, 'x'),
            $this->message(2, 2, AIConversationMessage::MESSAGE_SIGNAL, AIConversationMessage::SIGNAL_SOURCE_TURN_CONTINUATION, 'continue'),
            $this->message(3, 3, AIConversationMessage::MESSAGE_SIGNAL, AIConversationMessage::SIGNAL_SOURCE_WIDGET_RENDER_REPORT_IN_TURN, 'y'),
        ] as $message) {
            $messages->add($message);
        }
        self::assertSame(1, $messages->buildCurrentTurn()->countWidgetRenderReportBouncesInCurrentChunk(), 'a continuation starts a new chunk');
    }

    /** @param AIConversationMessage[] $freshMessages */
    protected function buildTurnSignalsService(array $freshMessages): AIConversationTurnSignalsService
    {
        $freshMessageSet = AIConversationMessages::newInstance();
        foreach ($freshMessages as $freshMessage) {
            $freshMessageSet->add($freshMessage);
        }
        $aIConversationMessagesService = $this->createMock(AIConversationMessagesService::class);
        $aIConversationMessagesService->method('findContextTailMessages')->willReturn($freshMessageSet);
        $aIConversationMessagesService->method('appendLoopSignalWithStepUsage')->willReturnCallback(function (mixed ...$arguments): void {
            $this->appendedBounceTexts[] = (string)$arguments[3];
            self::assertSame(AIConversationMessage::SIGNAL_SOURCE_WIDGET_RENDER_REPORT_IN_TURN, $arguments[4]);
        });
        return new class ($aIConversationMessagesService) extends AIConversationTurnSignalsService {
            public function __construct(protected AIConversationMessagesService $testMessagesService)
            {
            }

            protected function messagesService(): AIConversationMessagesService
            {
                return $this->testMessagesService;
            }
        };
    }

    protected function conversation(): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->id = 1;
        $conversation->messages = AIConversationMessages::newInstance();
        return $conversation;
    }

    protected function message(int $id, int $index, string $messageType, ?string $signalSource, string $text): AIConversationMessage
    {
        $message = AIConversationMessage::newInstance();
        $message->id = $id;
        $message->indexInConversation = $index;
        $message->messageType = $messageType;
        $message->signalSource = $signalSource;
        $message->message = $text;
        return $message;
    }
}
