<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\CostSummaries\AIConversationCostRows;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\CostSummaries\AIConversationCostRow;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Purposes\AIConversationPurpose;
use DDD\Domain\AI\Entities\Conversations\Purposes\BackgroundMechanicalOperationPurpose;
use DDD\Domain\AI\Entities\UsageLogs\AIUsageBookedCosts;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationHeader;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceStep;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSubAgent;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The model label reads the catalog's display name; the header counts each conversation's overhead once and splits
 * its cost into model calls, tool executions, overhead and sub-agents; an answer carries its widgets; a background
 * job's own trace shows the job as a tool call.
 */
class AgentConversationTraceCostWidgetsAndBackgroundJobsTest extends UnitTestCase
{
    protected const int START_TIMESTAMP = 1_800_000_000;

    public function testTheModelLabelIsTheDisplayNameOfTheCatalogAndTheNameInWordsWithoutOne(): void
    {
        $traceService = new class extends AgentConversationTraceServiceWithFixtureReads {
            protected function readModelsConfig(): array
            {
                return ['openai.gpt6_luna' => ['agentCustomerSelection' => ['displayName' => 'GPT-6 Luna']], 'openai.gpt6_sol' => ['agentCustomerSelection' => []]];
            }
        };
        self::assertSame('GPT-6 Luna', $traceService->describeModelNameInWords('openai.gpt6_luna'));
        self::assertSame('gpt6 sol', $traceService->describeModelNameInWords('openai.gpt6_sol'));
        self::assertNull($traceService->describeModelNameInWords(''));
    }

    public function testTheHeaderCountsOverheadOnceAndTheTotalIsTheSumOfItsParts(): void
    {
        $rootCostRow = new AIConversationCostRow();
        $rootCostRow->conversationId = 31064;
        // messages 0.089054 + tool executions 0.060304, plus the overhead 0.009533: the row holds all three
        $rootCostRow->costInUSD = 0.158891;
        $rootCostRow->overheadCostsInUSD = 0.009533;
        $childCostRow = new AIConversationCostRow();
        $childCostRow->conversationId = 31065;
        $childCostRow->costInUSD = 0.04;
        $childCostRow->overheadCostsInUSD = 0.01;
        $toolCall = new ToolCall();
        $toolCall->name = 'searchTheWeb';
        $toolCall->executionCosts = new AIUsageBookedCosts();
        $toolCall->executionCosts->totalCostInUSD = 0.060304;
        $toolCallMessage = new AIConversationMessage();
        $toolCallMessage->toolCall = $toolCall;

        $inspectService = new AgentConversationInspectService();
        $header = new AgentInspectConversationHeader();
        $treeCostRows = new AIConversationCostRows();
        $treeCostRows->add($rootCostRow, $childCostRow);
        $rowsOfConversation = new AIConversationMessages();
        $rowsOfConversation->add($toolCallMessage);
        $inspectService->applyCostSplit($header, $treeCostRows, $rowsOfConversation, 31064, true);

        self::assertSame(0.089054, $header->modelCallsCostInUSD);
        self::assertSame(0.060304, $header->toolExecutionCostInUSD);
        self::assertSame(0.009533, $header->overheadCostInUSD);
        self::assertSame(0.04, $header->subAgentsCostInUSD, 'a sub-agent counts with its overhead, once');
        self::assertSame(0.198891, $header->treeCostInUSD);

        $subAgentHeader = new AgentInspectConversationHeader();
        $inspectService->applyCostSplit($subAgentHeader, $treeCostRows, new AIConversationMessages(), 31065, false);
        self::assertSame(0.03, $subAgentHeader->modelCallsCostInUSD);
        self::assertSame(0.01, $subAgentHeader->overheadCostInUSD);
        self::assertSame(0.0, $subAgentHeader->subAgentsCostInUSD);
        self::assertSame(0.04, $subAgentHeader->treeCostInUSD);
    }

    public function testAnAnswerCarriesItsWidgetsWithThePayloadOnlyAtDebug(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $traceService->fixtureMessages = [
            $this->buildMessage(1, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'Show my ride'),
            $this->buildMessage(2, 1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT,
                "Here it is\n\n```widget\n{\"type\":\"RideCard\",\"title\":\"Morning ride\",\"summary\":\"42 km\",\"rideId\":12}\n```", 100),
        ];
        $conversation = $this->buildConversation();

        $stepsAnswer = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS))->getElements()[0]->answerMessages[0];
        self::assertCount(1, $stepsAnswer->widgets);
        self::assertSame('RideCard', $stepsAnswer->widgets[0]->type);
        self::assertSame('Morning ride', $stepsAnswer->widgets[0]->title);
        self::assertSame(2, $stepsAnswer->widgets[0]->messageId);
        self::assertNull($stepsAnswer->widgets[0]->payloadJson);

        $debugAnswer = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))->getElements()[0]->answerMessages[0];
        self::assertStringContainsString('"rideId":12', (string)$debugAnswer->widgets[0]->payloadJson);
    }

    public function testABackgroundJobIsAToolCallStepInTheTraceOfItsOwnConversation(): void
    {
        $traceService = new AgentConversationTraceServiceWithFixtureReads();
        $seedText = BackgroundMechanicalOperationPurpose::buildOperationSeedText(BackgroundMechanicalOperationPurpose::OPERATION_EXECUTE_TOOL, 'countRows', ['table' => 'worlds']);
        $toolResponse = json_encode(['content' => [['type' => 'text', 'text' => '12 worlds']], 'isError' => false]);
        $traceService->fixtureMessages = [
            $this->buildMessage(41, 0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, $seedText),
            $this->buildMessage(42, 1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, (string)$toolResponse),
        ];
        $conversation = $this->buildConversation();
        $conversation->delegatedFromMessageId = 30;
        $conversation->rootConversationId = 6;
        $conversation->purposeName = AIConversationPurpose::BACKGROUND_MECHANICAL_OPERATION;
        self::assertTrue($conversation->isToolRunDelegationChild());

        $stepsTurn = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_STEPS))->getElements()[0];
        $jobStep = $stepsTurn->steps[0];
        self::assertSame(AgentTraceStep::KIND_TOOL_CALL, $jobStep->kind);
        self::assertSame('m41.call', $jobStep->stepId);
        self::assertSame('countRows', $jobStep->toolName);
        self::assertSame(BackgroundMechanicalOperationPurpose::OPERATION_EXECUTE_TOOL, $jobStep->backgroundOperationName);
        self::assertSame('executeTool:countRows', $jobStep->backgroundJobKey);
        self::assertSame(AIConversationMessage::STATUS_COMPLETED, $jobStep->status);
        self::assertNull($jobStep->result, 'the result is DEBUG');
        self::assertSame(1, $stepsTurn->toolCallCount);

        $debugStep = $traceService->buildTurnTraces($conversation, AgentTraceOptions::of(AgentTraceOptions::DETAIL_LEVEL_DEBUG))->getElements()[0]->steps[0];
        self::assertSame('m41.call', $debugStep->stepId);
        self::assertSame('12 worlds', $debugStep->result, 'the text of the tool response, never its JSON');
        self::assertSame('{"table":"worlds"}', $debugStep->argumentsJson);
    }

    public function testTheBackgroundJobKeyNamesTheOperationAndTheTool(): void
    {
        self::assertSame('executeTool:countRows', AgentTraceSubAgent::buildBackgroundJobKey('executeTool', 'countRows'));
        self::assertSame('refreshIndex', AgentTraceSubAgent::buildBackgroundJobKey('refreshIndex', null));
        self::assertNull(AgentTraceSubAgent::buildBackgroundJobKey(null, 'countRows'));
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = AIConversation::newInstance();
        $conversation->id = 7;
        $conversation->runState = AIConversationRunState::IDLE;
        return $conversation;
    }

    protected function buildMessage(int $id, int $index, string $role, string $authorType, string $text, int $inputTokens = 0): AIConversationMessage
    {
        $message = new AIConversationMessage();
        $message->id = $id;
        $message->indexInConversation = $index;
        $message->role = $role;
        $message->authorType = $authorType;
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->status = AIConversationMessage::STATUS_COMPLETED;
        $message->message = $text;
        if ($inputTokens > 0) {
            $message->inputTokens = $inputTokens;
            $message->outputTokens = 20;
        }
        $message->changeHistory = new ChangeHistory();
        $message->changeHistory->createdTime = DateTime::fromTimestamp(self::START_TIMESTAMP + $index);
        return $message;
    }
}
