<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent\EchoedToolCalls;

use DDD\Domain\AI\Entities\Conversations\Agent\EchoedToolCalls\AgentEchoedToolCall;
use DDD\Domain\AI\Entities\Conversations\Agent\EchoedToolCalls\AgentEchoedToolCallText;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCalls;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceDecision;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which tool calls written as text leave the stored text ({@see AgentEchoedToolCallText}): an echo of a real call of
 * the same response (name and arguments as decoded JSON) goes, with its fence or its attached commentary; an echo
 * without a matching call stays and is reported; prose around an echo stays; a text without an echo stays byte for byte.
 */
class AgentEchoedToolCallTextTest extends TestCase
{
    protected const string SAVE_ASSETS_ECHO = '{"name":"saveAssets","arguments":{"assetIds":[11,12],"names":["a.png","b.png"],"folder":"Pictures"}}';

    /** @var array<string, mixed> the arguments of the real call, in another key order than the echo */
    protected const array SAVE_ASSETS_ARGUMENTS = ['folder' => 'Pictures', 'names' => ['a.png', 'b.png'], 'assetIds' => [11, 12]];

    /**
     * @return array<string, array{0: string, 1: string, 2: string[]}> the model's text, the stored text, the outcome of each echo
     */
    public static function provideEchoRows(): array
    {
        $echo = self::SAVE_ASSETS_ECHO;
        return [
            'bare echo with attached commentary: both go, nothing is left' => [
                $echo . ' Hm tool status line not required for write; commentary tool call invoked.',
                '',
                [AgentEchoedToolCall::OUTCOME_REMOVED],
            ],
            'bare echo after a prose paragraph: the paragraph stays, the commentary of the echo goes' => [
                "I save both pictures now.\n\n" . $echo . " commentary: call invoked.",
                'I save both pictures now.',
                [AgentEchoedToolCall::OUTCOME_REMOVED],
            ],
            'echo in a json fence with commentary inside the fence: the whole fence goes, the prose after it stays' => [
                "Saving.\n```json\n" . $echo . "\ncommentary inside the block\n```\nThe pictures are on their way.",
                "Saving.\nThe pictures are on their way.",
                [AgentEchoedToolCall::OUTCOME_REMOVED],
            ],
            'echo in a plain fence' => [
                "```\n" . $echo . "\n```",
                '',
                [AgentEchoedToolCall::OUTCOME_REMOVED],
            ],
            'echo in the middle of prose: only the JSON goes, the prose on both sides stays' => [
                'I call ' . $echo . ' to save them, then I report back.',
                'I call to save them, then I report back.',
                [AgentEchoedToolCall::OUTCOME_REMOVED],
            ],
            'the next paragraph after an echo is no commentary of it' => [
                $echo . "\n\nBoth pictures are saved in Pictures.",
                'Both pictures are saved in Pictures.',
                [AgentEchoedToolCall::OUTCOME_REMOVED],
            ],
            'a following line of the paragraph is prose of its own: only the rest of the echo line goes' => [
                $echo . " commentary: call invoked.\nAfterwards I send you the list.",
                'Afterwards I send you the list.',
                [AgentEchoedToolCall::OUTCOME_REMOVED],
            ],
            'the Messages form (input) and arguments as a JSON string' => [
                "{\"type\":\"tool_use\",\"name\":\"saveAssets\",\"input\":{\"folder\":\"Pictures\",\"names\":[\"a.png\",\"b.png\"],\"assetIds\":[11,12]}}\n\n"
                    . '{"name":"saveAssets","arguments":"{\"assetIds\":[11,12],\"names\":[\"a.png\",\"b.png\"],\"folder\":\"Pictures\"}"}',
                '',
                [AgentEchoedToolCall::OUTCOME_REMOVED, AgentEchoedToolCall::OUTCOME_REMOVED],
            ],
            'a call_tool echo stands for the call it wraps' => [
                'Done so far. {"name":"call_tool","arguments":{"name":"saveAssets","arguments":{"folder":"Pictures","names":["a.png","b.png"],"assetIds":[11,12]}}}',
                'Done so far.',
                [AgentEchoedToolCall::OUTCOME_REMOVED],
            ],
            'other arguments: kept, warned' => [
                'Saving. {"name":"saveAssets","arguments":{"assetIds":[11],"names":["a.png"],"folder":"Pictures"}}',
                'Saving. {"name":"saveAssets","arguments":{"assetIds":[11],"names":["a.png"],"folder":"Pictures"}}',
                [AgentEchoedToolCall::OUTCOME_KEPT_ARGUMENTS_DIFFER],
            ],
            'list order counts: kept, warned' => [
                '{"name":"saveAssets","arguments":{"assetIds":[12,11],"names":["a.png","b.png"],"folder":"Pictures"}}',
                '{"name":"saveAssets","arguments":{"assetIds":[12,11],"names":["a.png","b.png"],"folder":"Pictures"}}',
                [AgentEchoedToolCall::OUTCOME_KEPT_ARGUMENTS_DIFFER],
            ],
            'a tool the response did not call: kept, warned' => [
                '{"name":"deleteAssets","arguments":{"assetIds":[11,12]}} commentary',
                '{"name":"deleteAssets","arguments":{"assetIds":[11,12]}} commentary',
                [AgentEchoedToolCall::OUTCOME_KEPT_NOT_CALLED],
            ],
            'several echoes: the matching ones go, the other stays' => [
                $echo . "\n\nThen:\n\n" . '{"name":"deleteAssets","arguments":{"assetIds":[1]}}' . "\n\n" . $echo,
                "Then:\n\n" . '{"name":"deleteAssets","arguments":{"assetIds":[1]}}',
                [AgentEchoedToolCall::OUTCOME_REMOVED, AgentEchoedToolCall::OUTCOME_KEPT_NOT_CALLED, AgentEchoedToolCall::OUTCOME_REMOVED],
            ],
            'another key shape is no echo' => [
                '{"tool":"saveAssets","input":{"folder":"Pictures"}}',
                '{"tool":"saveAssets","input":{"folder":"Pictures"}}',
                [],
            ],
            'an object with further keys is no echo' => [
                '{"name":"saveAssets","arguments":{"folder":"Pictures"},"result":"ok"}',
                '{"name":"saveAssets","arguments":{"folder":"Pictures"},"result":"ok"}',
                [],
            ],
            'a call form nested in a widget block is no candidate' => [
                "```widget\n{\"type\":\"Example\",\"step\":{\"name\":\"saveAssets\",\"arguments\":{\"folder\":\"Pictures\",\"names\":[\"a.png\",\"b.png\"],\"assetIds\":[11,12]}}}\n```",
                "```widget\n{\"type\":\"Example\",\"step\":{\"name\":\"saveAssets\",\"arguments\":{\"folder\":\"Pictures\",\"names\":[\"a.png\",\"b.png\"],\"assetIds\":[11,12]}}}\n```",
                [],
            ],
        ];
    }

    /** @param string[] $expectedOutcomes */
    #[DataProvider('provideEchoRows')]
    public function testTheStoredTextAndTheOutcomeOfEachEcho(string $modelText, string $expectedText, array $expectedOutcomes): void
    {
        $agentEchoedToolCallText = AgentEchoedToolCallText::fromModelText($modelText, self::buildRealCalls());

        self::assertSame($expectedText, $agentEchoedToolCallText->text);
        $outcomes = [];
        foreach ($agentEchoedToolCallText->echoedToolCalls->getElements() as $agentEchoedToolCall) {
            $outcomes[] = $agentEchoedToolCall->outcome;
        }
        self::assertSame($expectedOutcomes, $outcomes);
        self::assertSame(mb_strlen($modelText) - mb_strlen($expectedText), $agentEchoedToolCallText->removedCharacterCount);
    }

    public function testATextWithoutAnEchoStaysByteForByte(): void
    {
        $modelText = "  Here is the JSON you asked for:\n\n```json\n{\"name\": \"Pictures\", \"count\": 2}\n```\n\n";

        $agentEchoedToolCallText = AgentEchoedToolCallText::fromModelText($modelText, self::buildRealCalls());

        self::assertSame($modelText, $agentEchoedToolCallText->text);
        self::assertFalse($agentEchoedToolCallText->hasEchoes());
    }

    public function testAResponseWithoutCallsKeepsEveryEchoAndWarns(): void
    {
        $agentEchoedToolCallText = AgentEchoedToolCallText::fromModelText(self::SAVE_ASSETS_ECHO, null);

        self::assertSame(self::SAVE_ASSETS_ECHO, $agentEchoedToolCallText->text);
        self::assertSame(['saveAssets'], $agentEchoedToolCallText->echoedToolCalls->getToolNames());
        self::assertSame(['removedCharacterCount' => 0, 'textEmptied' => false, 'warning' => true, 'echoes' => [[
            'toolName' => 'saveAssets', 'outcome' => AgentEchoedToolCall::OUTCOME_KEPT_NOT_CALLED, 'removedCharacterCount' => 0,
            'removedWithFence' => false, 'removedWithCommentary' => false,
        ]]], $agentEchoedToolCallText->toTurnEventPayload());
    }

    public function testThePayloadNamesTheToolAndTheRemovedCharacters(): void
    {
        $commentary = ' Hm tool status line not required for write; commentary tool call invoked.';

        $agentEchoedToolCallText = AgentEchoedToolCallText::fromModelText(self::SAVE_ASSETS_ECHO . $commentary, self::buildRealCalls());

        $removedCharacterCount = mb_strlen(self::SAVE_ASSETS_ECHO . $commentary);
        self::assertSame(['removedCharacterCount' => $removedCharacterCount, 'textEmptied' => true, 'warning' => false, 'echoes' => [[
            'toolName' => 'saveAssets', 'outcome' => AgentEchoedToolCall::OUTCOME_REMOVED, 'removedCharacterCount' => $removedCharacterCount,
            'removedWithFence' => false, 'removedWithCommentary' => true,
        ]]], $agentEchoedToolCallText->toTurnEventPayload());
    }

    /** The DEBUG decision step of the turn trace tells each echo: removed with its characters, kept as a warning. */
    public function testTheTraceStepTellsTheRemovedAndTheKeptEchoes(): void
    {
        $agentEchoedToolCallText = AgentEchoedToolCallText::fromModelText(
            self::SAVE_ASSETS_ECHO . "\n\n" . '{"name":"deleteAssets","arguments":{"assetIds":[1]}}',
            self::buildRealCalls()
        );
        $turnEvent = new AIConversationTurnEvent();
        $turnEvent->kind = AIConversationTurnEvent::KIND_ECHOED_TOOL_CALL_TEXT;
        $turnEvent->subject = 'step:1:sync';
        $turnEvent->setPayloadArray($agentEchoedToolCallText->toTurnEventPayload());

        $agentTraceDecision = AgentTraceDecision::fromTurnEvent($turnEvent);

        self::assertSame('Echoed tool call', $agentTraceDecision->siteLabel);
        self::assertSame(
            'removed echo of saveAssets (' . mb_strlen(self::SAVE_ASSETS_ECHO) . ' characters); warning: kept echo of deleteAssets (not called in the response)',
            $agentTraceDecision->resultSummary
        );
    }

    /**
     * The brace matching reads at most {@see AgentEchoedToolCallText::MAX_SCANNED_BYTES} per text: a long text of
     * braces that never close costs a bounded scan, and what stands after the budget stays as written.
     */
    public function testTheScanStopsAfterItsByteBudget(): void
    {
        $unclosedBraceCount = intdiv(AgentEchoedToolCallText::MAX_SCANNED_BYTES, AgentEchoedToolCallText::MAX_ECHO_BYTES) + 2;
        $modelText = str_repeat('{' . str_repeat('a', AgentEchoedToolCallText::MAX_ECHO_BYTES), $unclosedBraceCount) . "\n\n" . self::SAVE_ASSETS_ECHO;

        $agentEchoedToolCallText = AgentEchoedToolCallText::fromModelText($modelText, self::buildRealCalls());

        self::assertSame($modelText, $agentEchoedToolCallText->text);
        self::assertFalse($agentEchoedToolCallText->hasEchoes());
    }

    protected static function buildRealCalls(): ToolCalls
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call-1';
        $toolCall->name = 'saveAssets';
        $toolCall->arguments = self::SAVE_ASSETS_ARGUMENTS;
        $toolCalls = new ToolCalls();
        $toolCalls->add($toolCall);
        return $toolCalls;
    }
}
