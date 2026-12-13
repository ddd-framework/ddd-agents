<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Repo\Argus\Conversations\Wire;

use DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentContextSegment;
use DDD\Domain\AI\Entities\Conversations\Agent\Context\AgentContextSegmentType;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentPreviousReasoningCut;
use DDD\Domain\AI\Entities\Conversations\Agent\Wire\AgentWireConfiguration;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\ContextRetentionSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\Messages\RunSettings;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Repo\Argus\Conversations\ArgusAIAgentConversation;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentMessagesRequestComposer;
use DDD\Domain\AI\Repo\Argus\Conversations\Wire\AgentWireRequestParameters;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Prefix stability of the Anthropic Messages wire across a picture set: one owner turn starts a set of tool runs,
 * parks with `wait_for_sub_agents`, their ends arrive as signal rows, and later steps run `shell` calls that fail or
 * run long while further ends land. Ends that land while a model call runs are written by another process at the next
 * free index — between the rows of the running step or right after them — and the loop's view never holds them: the
 * hand-over writes ONE replay row at the tail. A process that loads the rows later (a resumed or continued turn) must
 * send exactly the history the earlier calls sent; otherwise the call reads only the system prefix from the cache and
 * the provider drops the thinking blocks after the change.
 *
 * Each call is composed as the egress composes it (rows → Chat form → markers → Messages body) and compared with the
 * call before it: every message up to the block the previous call marked is byte-identical, and the call carries a
 * cache marker on exactly that block (the entry the previous call wrote).
 */
class MessagesWirePrefixStabilityAcrossAPictureSetTest extends UnitTestCase
{
    /** The ends that landed while call 13 ran its `shell`, and the one that landed between the two calls of step 21 */
    protected const array ENDS_THAT_LANDED_DURING_A_CALL = [15, 16, 17, 22, 23];

    public function testAReloadedProcessSendsTheHistoryTheLoopSentWhenEndsLandedDuringACall(): void
    {
        foreach ([19, 20, 21, 26] as $newestRowIndexOfTheCall) {
            $inTheLoopsView = $this->composeCallOverRows($this->buildRowsSeenByTheLoop($newestRowIndexOfTheCall));
            $afterAReload = $this->composeCallOverRows($this->buildStoredRows($newestRowIndexOfTheCall, AIConversationMessage::STATUS_REPLAYED));
            self::assertSame(
                json_encode($inTheLoopsView['messages']),
                json_encode($afterAReload['messages']),
                'call after row ' . $newestRowIndexOfTheCall . ': the reloaded rows render the history the loop sent'
            );
        }
    }

    public function testBeforeTheFixTheReloadedEndsChangedTheSentHistory(): void
    {
        // the rows as stored before the hand-over marked its replayed ends: read COMPLETED, rendered at their own index
        $inTheLoopsView = $this->composeCallOverRows($this->buildRowsSeenByTheLoop(26));
        $afterAReload = $this->composeCallOverRows($this->buildStoredRows(26, AIConversationMessage::STATUS_COMPLETED));

        $firstDifferentPosition = self::findFirstDifferentMessagePosition($inTheLoopsView['messages'], $afterAReload['messages']);
        self::assertNotNull($firstDifferentPosition);
        // the first change sits right after the results of step 13 — before the thinking of every later step
        self::assertStringContainsString('toolu_14', (string)json_encode($inTheLoopsView['messages'][$firstDifferentPosition - 1]));
    }

    public function testEachCallRepeatsThePreviousCallsHistoryAndReadsItsEntry(): void
    {
        $previousBody = null;
        foreach ([12, 18, 19, 20, 26] as $newestRowIndexOfTheCall) {
            // every call of a new process: the rows as stored
            $body = $this->composeCallOverRows($this->buildStoredRows($newestRowIndexOfTheCall, AIConversationMessage::STATUS_REPLAYED));
            if ($previousBody !== null) {
                $previousMarkedBlock = self::findNewestMarkedHistoryBlock($previousBody['messages']);
                self::assertNotNull($previousMarkedBlock);
                [$markedMessagePosition, $markedBlockPosition] = $previousMarkedBlock;
                self::assertSame(
                    json_encode(self::withoutCacheMarkers(array_slice($previousBody['messages'], 0, $markedMessagePosition))),
                    json_encode(self::withoutCacheMarkers(array_slice($body['messages'], 0, $markedMessagePosition))),
                    'call after row ' . $newestRowIndexOfTheCall . ' repeats the previous call\'s history'
                );
                self::assertSame(
                    json_encode(self::withoutCacheMarkers(array_slice($previousBody['messages'][$markedMessagePosition]['content'], 0, $markedBlockPosition + 1))),
                    json_encode(self::withoutCacheMarkers(array_slice($body['messages'][$markedMessagePosition]['content'], 0, $markedBlockPosition + 1)))
                );
                self::assertArrayHasKey(
                    'cache_control',
                    $body['messages'][$markedMessagePosition]['content'][$markedBlockPosition],
                    'call after row ' . $newestRowIndexOfTheCall . ' marks the block the previous call wrote'
                );
            }
            $previousBody = $body;
        }
    }

    public function testAfterAFailedToolStepAndAResumeTheNextCallOnlyAppends(): void
    {
        // the call after the failed `shell` (row 19) and the call a resumed process makes after it: the history of the
        // first is the start of the second, the set end at row 12 is sent once and stays in place
        $callBeforeTheResume = $this->composeCallOverRows($this->buildRowsSeenByTheLoop(19));
        $callAfterTheResume = $this->composeCallOverRows($this->buildStoredRows(20, AIConversationMessage::STATUS_REPLAYED));

        $historyBeforeTheResume = self::withoutCacheMarkers($callBeforeTheResume['messages']);
        array_pop($historyBeforeTheResume);
        $lastSentMessage = array_pop($historyBeforeTheResume);
        $historyAfterTheResume = self::withoutCacheMarkers($callAfterTheResume['messages']);
        self::assertSame(json_encode($historyBeforeTheResume), json_encode(array_slice($historyAfterTheResume, 0, count($historyBeforeTheResume))));
        self::assertStringStartsWith(
            rtrim((string)json_encode(array_slice($lastSentMessage['content'], 0, -1)), ']'),
            (string)json_encode($historyAfterTheResume[count($historyBeforeTheResume)]['content']),
            'the message the failed result sits in grows only at its end'
        );
        self::assertSame(1, substr_count((string)json_encode($callAfterTheResume['messages']), 'Set of 3 ended'), 'the set end once');
    }

    public function testEndsThatLandedDuringAnInterimReplyReachTheNextTurnOnceEach(): void
    {
        // two sub-agent ends and a background job's end land while the call that writes an interim owner reply runs;
        // the release path replays them after the reply and marks the originals; the next turn sends each end once
        $rowsAfterTheReply = [
            $this->ownerTextRow(0, 'make a PDF of picture cards'),
            $this->callRow(1, 'delegate', '{"label":"head"}', '#1 «head» started (running).', true),
            $this->callRow(2, 'delegate', '{"label":"face"}', '#2 «face» started (running).', false),
            $this->signalRow(3, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED, 'Sub-agent #1 «head» COMPLETED', AIConversationMessage::STATUS_REPLAYED),
            $this->signalRow(4, AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED, 'Background job build SUCCEEDED (ran 51 s)', AIConversationMessage::STATUS_REPLAYED),
            $this->signalRow(5, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED, 'Sub-agent #2 «face» COMPLETED', AIConversationMessage::STATUS_REPLAYED),
            $this->assistantTextRow(6, 'Both pictures are being drawn; I build the PDF once they are in.'),
            $this->signalRow(7, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_REPLAY, 'Sub-agent #1 «head» COMPLETED', null),
            $this->signalRow(8, AIConversationMessage::SIGNAL_SOURCE_BACKGROUND_JOB_ENDED_REPLAY, 'Background job build SUCCEEDED (ran 51 s)', null),
            $this->signalRow(9, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_REPLAY, 'Sub-agent #2 «face» COMPLETED', null),
        ];

        $sentHistory = (string)json_encode($this->composeCallOverRows($rowsAfterTheReply)['messages'], JSON_UNESCAPED_UNICODE);

        foreach (['Sub-agent #1 «head» COMPLETED', 'Sub-agent #2 «face» COMPLETED', 'Background job build SUCCEEDED (ran 51 s)'] as $endText) {
            self::assertSame(1, substr_count($sentHistory, $endText), $endText . ' is sent once');
        }
        // before the release path marked the originals, each end went out twice: at its index and as its replay
        foreach ([3, 4, 5] as $originalPosition) {
            $rowsAfterTheReply[$originalPosition]->status = AIConversationMessage::STATUS_COMPLETED;
        }
        $historyWithTheOldMarks = (string)json_encode($this->composeCallOverRows($rowsAfterTheReply)['messages'], JSON_UNESCAPED_UNICODE);
        self::assertSame(2, substr_count($historyWithTheOldMarks, 'Background job build SUCCEEDED (ran 51 s)'));
    }

    public function testAStepWhoseCallsAnEndLandedBetweenStaysOneStepWithItsStoredAnswer(): void
    {
        $body = $this->composeCallOverRows($this->buildStoredRows(26, AIConversationMessage::STATUS_REPLAYED));

        $stepTwentyOne = null;
        foreach ($body['messages'] as $message) {
            if ($message['role'] === 'assistant' && str_contains((string)json_encode($message), 'toolu_21')) {
                $stepTwentyOne = $message;
            }
        }
        self::assertNotNull($stepTwentyOne);
        self::assertStringContainsString('toolu_24', (string)json_encode($stepTwentyOne), 'both calls of the step in one assistant message');
        self::assertStringContainsString('"thinking"', (string)json_encode($stepTwentyOne), 'the stored answer with its thinking');
    }

    /**
     * The rows the loop's view holds before the call that follows row `$newestRowIndexOfTheCall`: every row this
     * process wrote or loaded — never an end another process wrote while a model call ran.
     *
     * @return AIConversationMessage[]
     */
    protected function buildRowsSeenByTheLoop(int $newestRowIndexOfTheCall): array
    {
        return array_values(array_filter(
            $this->buildStoredRows($newestRowIndexOfTheCall, AIConversationMessage::STATUS_REPLAYED),
            static fn (AIConversationMessage $row): bool => !in_array($row->indexInConversation, self::ENDS_THAT_LANDED_DURING_A_CALL, true)
        ));
    }

    /**
     * The stored rows up to `$newestRowIndexOfTheCall`, as a new process loads them. `$statusOfReplayedEnds`: the status
     * the hand-over left on the ends it replayed.
     *
     * @return AIConversationMessage[]
     */
    protected function buildStoredRows(int $newestRowIndexOfTheCall, string $statusOfReplayedEnds): array
    {
        $rows = [
            $this->ownerTextRow(0, 'make a PDF of picture cards'),
            $this->callRow(1, 'update_task_plan', '{}', 'Task plan updated', true),
            $this->callRow(2, 'load_skills', '{}', 'Loaded', false),
            $this->callRow(3, 'set_task_status', '{"updates":"[]"}', 'Tool error: updates must be a list', true, AIConversationMessage::STATUS_FAILED),
            $this->callRow(4, 'generateImageSet', '{"items":[]}', 'Set of 3 started', false),
            $this->callRow(5, 'delegate', '{"label":"head"}', '#1 «head» started (running).', false),
            $this->callRow(6, 'delegate', '{"label":"face"}', '#2 «face» started (running).', false),
            $this->callRow(7, 'delegate', '{"label":"hand"}', '#3 «hand» started (running).', false),
            $this->callRow(8, 'wait_for_sub_agents', '{}', 'Waiting for #1, #2, #3', false),
            $this->signalRow(9, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME, '#1 «head» done (22 s): drive/1', AIConversationMessage::STATUS_COMPLETED),
            $this->signalRow(10, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME, '#2 «face» done (23 s): drive/2', AIConversationMessage::STATUS_COMPLETED),
            $this->signalRow(11, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME, '#3 «hand» done (25 s): drive/3', AIConversationMessage::STATUS_COMPLETED),
            $this->signalRow(12, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED, 'Set of 3 ended: 3 made', AIConversationMessage::STATUS_COMPLETED),
            // step 13: a plan tick and a `shell` that fails after a long run; three ends of a second set land meanwhile
            $this->callRow(13, 'set_task_status', '{"updates":[]}', 'Updated', true),
            $this->callRow(14, 'shell', '{"command":"ls"}', 'Execution failed for Tool \'shell\': an internal error occurred', false, AIConversationMessage::STATUS_FAILED),
            $this->signalRow(15, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME, '#4 «fear» done (51 s): drive/4', $statusOfReplayedEnds),
            $this->signalRow(16, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME, '#5 «joy» done (52 s): drive/5', $statusOfReplayedEnds),
            $this->signalRow(17, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME, '#6 «calm» done (53 s): drive/6', $statusOfReplayedEnds),
            // the hand-over before the next call: the three ends as ONE replay row
            $this->signalRow(18, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME_REPLAY, "#4 «fear» done (51 s): drive/4\n\n#5 «joy» done (52 s): drive/5\n\n#6 «calm» done (53 s): drive/6", null),
            $this->callRow(19, 'shell', '{"command":"echo ok"}', 'Execution failed for Tool \'shell\': an internal error occurred', true, AIConversationMessage::STATUS_FAILED),
            $this->callRow(20, 'shell', '{"command":"pwd"}', '/workspace', true),
            // step 21: two calls; an end and the set's end land between them (the second call row is written after)
            $this->callRow(21, 'viewImages', '{"references":["drive/4"]}', 'one picture', true),
            $this->signalRow(22, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME, '#7 «shy» done (1 min): drive/7', $statusOfReplayedEnds),
            $this->signalRow(23, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED, 'Set of 4 ended: 4 made', $statusOfReplayedEnds),
            $this->callRow(24, 'shell', '{"command":"typst compile cards.typ"}', 'compiled', false),
            $this->signalRow(25, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_WITHOUT_RESUME_REPLAY, '#7 «shy» done (1 min): drive/7', null),
            $this->signalRow(26, AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED_REPLAY, 'Set of 4 ended: 4 made', null),
        ];
        $rows[1]->requestSnapshot->messagesWireFrozenFromMessageIndex = 0;
        $rowsOfTheCall = array_values(array_filter($rows, static fn (AIConversationMessage $row): bool => $row->indexInConversation <= $newestRowIndexOfTheCall));
        // the stored answer of each step names exactly the calls of its rows
        foreach ($rowsOfTheCall as $position => $row) {
            if (($row->inputTokens ?? 0) <= 0) {
                continue;
            }
            $toolUseIds = [];
            for ($laterPosition = $position; $laterPosition < count($rowsOfTheCall); $laterPosition++) {
                $laterRow = $rowsOfTheCall[$laterPosition];
                if ($laterPosition > $position && ($laterRow->inputTokens ?? 0) > 0) {
                    break;
                }
                if ($laterRow->messageType === AIConversationMessage::MESSAGE_TOOL_CALL && in_array($laterRow->toolCall->name, ['delegate', 'wait_for_sub_agents'], true) === false) {
                    $toolUseIds[] = $laterRow->toolCall->toolCallId;
                }
            }
            $row->requestSnapshot->wireReasoningItemsJson = self::buildStoredAnswerJson($row->indexInConversation, $toolUseIds, $rowsOfTheCall);
        }
        return $rowsOfTheCall;
    }

    /**
     * The Messages body of the call over `$rows`: the egress folds them, appends the call's note, sets the markers and
     * the composer converts the result.
     *
     * @param AIConversationMessage[] $rows
     * @return array<string, mixed>
     */
    protected function composeCallOverRows(array $rows): array
    {
        $egress = $this->buildEgress();
        $wireMessages = $egress->buildOpenAiChatMessagesArray($rows);
        $egress->stableWireMessageCount = count($wireMessages);
        $wireMessages[] = ArgusAIAgentConversation::buildMessagesWireNoteEntry(['note of the call after row ' . end($rows)->indexInConversation]);
        $agentWireRequestParameters = new AgentWireRequestParameters();
        $agentWireRequestParameters->modelId = 'anthropic/probe';
        $agentWireRequestParameters->chatCompletionsMessages = $egress->addSystemMessageAndPromptCacheMarkers($wireMessages, ArgusAIAgentConversation::PROMPT_CACHE_MARKERS_ANTHROPIC_CACHE_CONTROL);
        return AgentMessagesRequestComposer::composeBody($agentWireRequestParameters);
    }

    protected function buildEgress(): ArgusAIAgentConversation
    {
        /** @var ArgusAIAgentConversation $egress */
        $egress = self::instantiateWithoutConstructor(ArgusAIAgentConversation::class);
        $agentWireConfiguration = new AgentWireConfiguration();
        $agentWireConfiguration->wireApi = RunSettings::AGENT_WIRE_API_MESSAGES;
        $agentWireConfiguration->skillLoadingStrategy = ContextRetentionSettings::SKILL_LOADING_STRATEGY_CONVERSATION_APPEND;
        $agentWireConfiguration->previousReasoningCarryOver = RunSettings::PREVIOUS_REASONING_CARRY_OVER_ALL;
        $agentWireConfiguration->previousReasoningCapTokens = 4000;
        $egress->agentWireConfiguration = $agentWireConfiguration;
        $egress->lastSystemSegments = [
            self::segment(AgentContextSegmentType::BASE_PROMPT, 'persona and rules '),
            self::segment(AgentContextSegmentType::LOADED_SKILLS, 'loaded skills'),
        ];
        $egress->lastPreviousReasoningCut = new AgentPreviousReasoningCut();
        return $egress;
    }

    protected static function segment(AgentContextSegmentType $type, string $text): AgentContextSegment
    {
        $agentContextSegment = new AgentContextSegment();
        $agentContextSegment->type = $type;
        $agentContextSegment->text = $text;
        return $agentContextSegment;
    }

    /**
     * @param string[] $toolUseIds
     * @param AIConversationMessage[] $rows
     */
    protected static function buildStoredAnswerJson(int $stepMarkerMessageIndex, array $toolUseIds, array $rows): string
    {
        $blocks = [['type' => 'thinking', 'thinking' => 'step ' . $stepMarkerMessageIndex, 'signature' => 'sig-' . $stepMarkerMessageIndex]];
        foreach ($rows as $row) {
            if ($row->messageType === AIConversationMessage::MESSAGE_TOOL_CALL && in_array($row->toolCall->toolCallId, $toolUseIds, true)) {
                $blocks[] = ['type' => 'tool_use', 'id' => $row->toolCall->toolCallId, 'name' => $row->toolCall->name, 'input' => json_decode(json_encode($row->toolCall->arguments))];
            }
        }
        return (string)json_encode($blocks);
    }

    protected function ownerTextRow(int $messageIndex, string $text): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->message = $text;
        $message->indexInConversation = $messageIndex;
        return $message;
    }

    protected function callRow(int $messageIndex, string $toolName, string $argumentsJson, string $result, bool $isStepMarker, string $status = AIConversationMessage::STATUS_COMPLETED): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->indexInConversation = $messageIndex;
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'toolu_' . $messageIndex;
        $toolCall->name = $toolName;
        $toolCall->arguments = (array)json_decode($argumentsJson, true);
        $toolCall->result = $result;
        $toolCall->status = $status;
        $message->toolCall = $toolCall;
        if ($isStepMarker) {
            $message->inputTokens = 1000 + $messageIndex;
            $requestSnapshot = new RequestSnapshot();
            $requestSnapshot->modelName = 'ANTHROPIC.TEST';
            $requestSnapshot->wireReasoningApi = RunSettings::AGENT_WIRE_API_MESSAGES;
            $requestSnapshot->wireReasoningTokens = 200;
            $requestSnapshot->messagesWireTailJson = (string)json_encode(['note of the call after row ' . ($messageIndex - 1)]);
            $message->requestSnapshot = $requestSnapshot;
        }
        return $message;
    }

    protected function assistantTextRow(int $messageIndex, string $text): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->message = $text;
        $message->indexInConversation = $messageIndex;
        $message->inputTokens = 1000 + $messageIndex;
        $requestSnapshot = new RequestSnapshot();
        $requestSnapshot->modelName = 'ANTHROPIC.TEST';
        $message->requestSnapshot = $requestSnapshot;
        return $message;
    }

    protected function signalRow(int $messageIndex, string $signalSource, string $text, ?string $status): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $message->role = AIConversationMessage::ROLE_SYSTEM;
        $message->authorType = AIConversationMessage::AUTHOR_AGENT;
        $message->signalSource = $signalSource;
        $message->message = $text;
        $message->status = $status;
        $message->indexInConversation = $messageIndex;
        return $message;
    }

    /**
     * The position of the first message two bodies differ in (markers ignored); null when one is the start of the other.
     *
     * @param array<int, array<string, mixed>> $earlierMessages
     * @param array<int, array<string, mixed>> $laterMessages
     */
    protected static function findFirstDifferentMessagePosition(array $earlierMessages, array $laterMessages): ?int
    {
        $earlierMessages = self::withoutCacheMarkers($earlierMessages);
        $laterMessages = self::withoutCacheMarkers($laterMessages);
        for ($position = 0; $position < min(count($earlierMessages), count($laterMessages)); $position++) {
            if (json_encode($earlierMessages[$position]) !== json_encode($laterMessages[$position])) {
                return $position;
            }
        }
        return null;
    }

    /**
     * The message and block position of the newest history marker of a body (the system blocks are not part of it).
     *
     * @param array<int, array<string, mixed>> $messages
     * @return array{0: int, 1: int}|null
     */
    protected static function findNewestMarkedHistoryBlock(array $messages): ?array
    {
        $newestMarkedBlock = null;
        foreach ($messages as $messagePosition => $message) {
            foreach ((array)($message['content'] ?? []) as $blockPosition => $block) {
                if (is_array($block) && isset($block['cache_control'])) {
                    $newestMarkedBlock = [$messagePosition, $blockPosition];
                }
            }
        }
        return $newestMarkedBlock;
    }

    protected static function withoutCacheMarkers(mixed $value): mixed
    {
        if (is_object($value)) {
            $value = json_decode((string)json_encode($value), true);
        }
        if (!is_array($value)) {
            return $value;
        }
        unset($value['cache_control']);
        foreach ($value as $key => $innerValue) {
            $value[$key] = self::withoutCacheMarkers($innerValue);
        }
        return $value;
    }
}
