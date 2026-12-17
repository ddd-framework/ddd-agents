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
use DDD\Domain\AI\Entities\Conversations\Widgets\Syntax\WidgetBlockJsonScanner;
use DDD\Domain\AI\Entities\Conversations\Widgets\Syntax\WidgetBlockJsonSyntaxError;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationTurnSignalsService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A widget block whose JSON does not parse renders as "could not be shown": before the final text stands, the model gets
 * ONE repair signal naming the widget, the parse error and its place, and answers again. Once the repair is spent in the
 * chunk, a block still broken is accepted as written (and logged); valid blocks and texts without blocks never bounce.
 */
class WidgetJsonRepairInTurnTest extends UnitTestCase
{
    /** The shape of the reported block: a missing comma between two fields of a `ComposedView` tree. */
    protected const string BROKEN_COMPOSED_VIEW_ANSWER = "Here are the signals near you.\n\n```widget\n{\"type\":\"ComposedView\",\n \"root\":{\"type\":\"Stack\" \"children\":[]}}\n```";

    /** @var string[] The texts of the repair signals appended, in order */
    protected array $appendedRepairTexts = [];

    /** @var int How often the still-broken log was written */
    protected int $stillBrokenLogCount = 0;

    public function testABrokenBlockBouncesOnceWithItsWidgetErrorAndPlace(): void
    {
        $isRetried = $this->buildTurnSignalsService()->bounceCandidateTextOnBrokenWidgetJson(new AgentRun(), $this->conversation(), AgentTransientMessageIds::startingAt(900), new ModelResponse(self::BROKEN_COMPOSED_VIEW_ANSWER), null, false, null, false);

        self::assertTrue($isRetried);
        self::assertCount(1, $this->appendedRepairTexts);
        self::assertSame(
            AIConversationTurnSignalsService::WIDGET_JSON_REPAIR_LEAD . "\n"
            . "- block 1, widget `ComposedView`: Expecting ',' delimiter: line 2 column 25 (char 48)\n"
            . AIConversationTurnSignalsService::WIDGET_JSON_REPAIR_ORDER,
            $this->appendedRepairTexts[0]
        );
        self::assertSame(0, $this->stillBrokenLogCount);
    }

    public function testAfterTheRepairABlockStillBrokenIsAcceptedAndLogged(): void
    {
        $isRetried = $this->buildTurnSignalsService()->bounceCandidateTextOnBrokenWidgetJson(new AgentRun(), $this->conversation(), AgentTransientMessageIds::startingAt(900), new ModelResponse(self::BROKEN_COMPOSED_VIEW_ANSWER), null, true, null, false);

        self::assertFalse($isRetried);
        self::assertSame([], $this->appendedRepairTexts);
        self::assertSame(1, $this->stillBrokenLogCount);
    }

    public function testValidBlocksOrdinaryCodeAndPlainTextNeverBounce(): void
    {
        $turnSignalsService = $this->buildTurnSignalsService();
        foreach ([
            "Here it is.\n\n```widget\n{\"type\":\"ComposedView\",\"root\":{\"type\":\"Stack\",\"children\":[]}}\n```",
            // one surplus closer: read like the chat reads it
            "Here it is.\n\n```widget\n{\"type\":\"Clock\"}}\n```",
            "A sample:\n\n```json\n{\"broken\" 1}\n```",
            'No block, only words about a widget.',
        ] as $candidateText) {
            self::assertFalse($turnSignalsService->bounceCandidateTextOnBrokenWidgetJson(new AgentRun(), $this->conversation(), AgentTransientMessageIds::startingAt(900), new ModelResponse($candidateText), null, false, null, false), $candidateText);
        }
        self::assertSame([], $this->appendedRepairTexts);
        self::assertSame(0, $this->stillBrokenLogCount);
    }

    public function testTheRepairIsTheLoopsOwnRowAndTheChunkCountsIt(): void
    {
        self::assertSame(ConversationSignalSpeaker::LOOP, AIConversationSignalSource::WIDGET_JSON_REPAIR->getSpeaker());
        self::assertFalse(AIConversationSignalSource::WIDGET_JSON_REPAIR->isPostedByTheClient());
        self::assertFalse(AIConversationSignalSource::WIDGET_JSON_REPAIR->startsATurn());
        $messages = AIConversationMessages::newInstance();
        foreach ([
            $this->signal(1, AIConversationMessage::SIGNAL_SOURCE_WIDGET_JSON_REPAIR),
            $this->signal(2, AIConversationMessage::SIGNAL_SOURCE_TURN_CONTINUATION),
            $this->signal(3, AIConversationMessage::SIGNAL_SOURCE_WIDGET_JSON_REPAIR),
        ] as $message) {
            $messages->add($message);
        }
        self::assertSame(1, $messages->buildCurrentTurn()->countWidgetJsonRepairsInCurrentChunk(), 'a continuation starts a new chunk');
    }

    public function testTheScannerNamesTheFirstProblemAndItsPlace(): void
    {
        $cases = [
            '{"type":"Clock" "zone":"UTC"}' => "Expecting ',' delimiter: line 1 column 17 (char 16)",
            '{"type":"Clock",}' => 'Expecting property name enclosed in double quotes: line 1 column 17 (char 16)',
            "{'type':'Clock'}" => 'Expecting property name enclosed in double quotes: line 1 column 2 (char 1)',
            '{"type" "Clock"}' => "Expecting ':' delimiter: line 1 column 9 (char 8)",
            '{"type":"Clock","items":[1,2' => "Expecting ',' delimiter: line 1 column 29 (char 28)",
            '{"type":"Clock","label":"Über' => 'Unterminated string: line 1 column 25 (char 24)',
            '{"type":"Clock","value":tru}' => 'Expecting value: line 1 column 25 (char 24)',
            '{"type":"Clock"} trailing' => 'Extra data: line 1 column 18 (char 17)',
            '{"type":"Clock","path":"a\\qb"}' => 'Invalid \\escape: line 1 column 26 (char 25)',
            '[1,2]' => WidgetBlockJsonSyntaxError::PROBLEM_NOT_AN_OBJECT,
            '{"title":"no type"}' => WidgetBlockJsonSyntaxError::PROBLEM_NO_TYPE,
        ];
        foreach ($cases as $blockJson => $expectedDescription) {
            self::assertSame($expectedDescription, WidgetBlockJsonScanner::findSyntaxErrorOfBlockJson($blockJson)?->describe(), $blockJson);
        }
        self::assertNull(WidgetBlockJsonScanner::findSyntaxErrorOfBlockJson('{"type":"Clock","n":-1.5e3,"ok":true,"none":null,"u":"\\u00e9"}'));
        self::assertSame(WidgetBlockJsonSyntaxError::PROBLEM_TOO_DEEP, WidgetBlockJsonScanner::findSyntaxErrorOfBlockJson('{"type":"Clock","a":' . str_repeat('[', 40) . str_repeat(']', 40) . '}')?->describe());
    }

    public function testTheBrokenBlocksOfATextKeepTheirTypeAndOrdinal(): void
    {
        $text = "```widget\n{\"type\":\"Clock\"}\n```\n\n```widget\n{\"type\":\"WeatherForecast\" \"days\":3}\n```";

        $blocksWithBrokenJson = WidgetBlocks::fromMarkdown($text)->findBlocksWithBrokenJson();

        self::assertSame(1, $blocksWithBrokenJson->count());
        self::assertSame(1, $blocksWithBrokenJson->first()->ordinal);
        self::assertSame('WeatherForecast', $blocksWithBrokenJson->first()->findWrittenWidgetTypeOfBrokenJson());
    }

    protected function buildTurnSignalsService(): AIConversationTurnSignalsService
    {
        $aIConversationMessagesService = $this->createMock(AIConversationMessagesService::class);
        $aIConversationMessagesService->method('appendLoopSignalWithStepUsage')->willReturnCallback(function (mixed ...$arguments): void {
            $this->appendedRepairTexts[] = (string)$arguments[3];
            self::assertSame(AIConversationMessage::SIGNAL_SOURCE_WIDGET_JSON_REPAIR, $arguments[4]);
        });
        $stillBrokenLogCount = function (): void {
            $this->stillBrokenLogCount++;
        };
        return new class ($aIConversationMessagesService, $stillBrokenLogCount) extends AIConversationTurnSignalsService {
            /** @param \Closure(): void $onStillBrokenLog */
            public function __construct(protected AIConversationMessagesService $testMessagesService, protected \Closure $onStillBrokenLog)
            {
            }

            protected function messagesService(): AIConversationMessagesService
            {
                return $this->testMessagesService;
            }

            protected function logWidgetBlocksStillBrokenAfterRepair(AIConversation $conversation, WidgetBlocks $blocksWithBrokenJson): void
            {
                ($this->onStillBrokenLog)();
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

    protected function signal(int $index, string $signalSource): AIConversationMessage
    {
        $message = AIConversationMessage::newInstance();
        $message->id = $index;
        $message->indexInConversation = $index;
        $message->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $message->signalSource = $signalSource;
        $message->message = 'x';
        return $message;
    }
}
