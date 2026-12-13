<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages\Metrics;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Metrics\ToolCallMetric;
use DDD\Domain\AI\Entities\Conversations\Messages\Metrics\ToolCallMetrics;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Symfony\Commands\Agents\AgentInspectConversationCommand;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionProperty;

/**
 * A tool reports measured facts of its call through its call context; the call stores them, keeps them through its
 * persisted form and an adopted outcome, a turn sums them per key, and the inspector prints them per turn.
 */
class ToolCallMetricsTest extends UnitTestCase
{
    public function testReportedMetricsLandOnTheCallAndALaterReportReplacesTheValue(): void
    {
        $agentToolCallProvenance = new AgentToolCallProvenance();
        $agentToolCallProvenance->reportMetric('demo.loadMs', 120);
        $agentToolCallProvenance->reportMetric('demo.loadMs', 150);
        $agentToolCallProvenance->reportMetric('demo.cached', 1);
        $agentToolCallProvenance->reportMetric('not a valid key!', 3);

        $toolCall = $this->buildToolCall('demoTool');
        $toolCall->applyReportedMetrics($agentToolCallProvenance->reportedMetrics);

        self::assertSame(150, $toolCall->metrics?->findValueOfMetric('demo.loadMs'));
        self::assertSame(1, $toolCall->metrics?->findValueOfMetric('demo.cached'));
        self::assertSame(2, $toolCall->metrics?->count(), 'an invalid key is dropped');
    }

    public function testAKeyNeedsAPackagePrefixALookupTrimsAndANegativeValueIsDropped(): void
    {
        $agentToolCallProvenance = new AgentToolCallProvenance();
        $agentToolCallProvenance->reportMetric('claimMs', 5);
        $agentToolCallProvenance->reportMetric('demo.', 5);
        $agentToolCallProvenance->reportMetric('.claimMs', 5);
        $agentToolCallProvenance->reportMetric('demo.negativeMs', -1);
        $agentToolCallProvenance->reportMetric('  demo.claimMs  ', 7);

        self::assertSame(1, $agentToolCallProvenance->reportedMetrics?->count(), 'only the prefixed key with a value of zero or more');
        self::assertSame(7, $agentToolCallProvenance->reportedMetrics?->findValueOfMetric(' demo.claimMs '), 'a lookup trims like a report');
        self::assertNull($agentToolCallProvenance->reportedMetrics?->findValueOfMetric('claimMs'));
        self::assertNull(ToolCallMetric::of('demo.claimMs', -3));
    }

    public function testACallsOwnRowStoresNoCallCountAndAnOlderRowWithOneReadsTheSame(): void
    {
        $toolCall = $this->buildToolCall('demoTool');
        $agentToolCallProvenance = new AgentToolCallProvenance();
        $agentToolCallProvenance->reportMetric('demo.loadMs', 840);
        $toolCall->applyReportedMetrics($agentToolCallProvenance->reportedMetrics);

        $storedJson = (string)json_encode($toolCall->toObject(forPersistence: true));
        self::assertStringContainsString('demo.loadMs', $storedJson);
        self::assertStringNotContainsString('callCount', $storedJson);

        $olderStoredObject = json_decode($storedJson);
        foreach ($olderStoredObject->metrics->elements ?? [] as $storedMetric) {
            $storedMetric->callCount = 1;
        }
        $olderToolCall = new ToolCall();
        $olderToolCall->setPropertiesFromObject($olderStoredObject);
        self::assertSame(1, $olderToolCall->metrics?->findMetric('demo.loadMs')?->getCallCount());
        self::assertSame('demo.loadMs 840', $olderToolCall->metrics?->buildSummaryLine());
    }

    public function testNoReportedMetricsLeaveTheCallWithout(): void
    {
        $toolCall = $this->buildToolCall('demoTool');
        $toolCall->applyReportedMetrics(null);
        $toolCall->applyReportedMetrics(new ToolCallMetrics());

        self::assertNull($toolCall->metrics);
    }

    public function testACallKeepsAtMostTheCapOfKeys(): void
    {
        $toolCallMetrics = new ToolCallMetrics();
        for ($metricNumber = 0; $metricNumber < ToolCallMetrics::MAX_METRICS + 3; $metricNumber++) {
            $toolCallMetrics->setMetric(ToolCallMetric::of('demo.metric' . $metricNumber, $metricNumber));
        }

        self::assertSame(ToolCallMetrics::MAX_METRICS, $toolCallMetrics->count());
    }

    public function testTheMetricsSurviveThePersistedFormAndAnAdoptedOutcome(): void
    {
        $toolCall = $this->buildToolCall('demoTool');
        $agentToolCallProvenance = new AgentToolCallProvenance();
        $agentToolCallProvenance->reportMetric('demo.loadMs', 840);
        $agentToolCallProvenance->reportMetric('demo.cached', 0);
        $toolCall->applyReportedMetrics($agentToolCallProvenance->reportedMetrics);

        $storedObject = json_decode((string)json_encode($toolCall->toObject(forPersistence: true)));
        $rehydratedToolCall = new ToolCall();
        $rehydratedToolCall->setPropertiesFromObject($storedObject);

        self::assertSame(840, $rehydratedToolCall->metrics?->findValueOfMetric('demo.loadMs'));
        self::assertSame(0, $rehydratedToolCall->metrics?->findValueOfMetric('demo.cached'));

        $parentToolCall = $this->buildToolCall('demoTool');
        $parentToolCall->adoptOutcomeOf($rehydratedToolCall);
        self::assertSame(840, $parentToolCall->metrics?->findValueOfMetric('demo.loadMs'), 'a forked child\'s metrics reach the turn\'s row');
    }

    public function testATurnSumsItsCallsPerKeyAndTheEventPayloadAndLineNameTheCalls(): void
    {
        $messages = $this->buildMessages(
            $this->buildOwnerRow(1),
            $this->buildToolCallRow(2, 'shell', ['demo.claimedSession' => 1, 'demo.claimMs' => 700]),
            $this->buildToolCallRow(3, 'shell', ['demo.claimedSession' => 0, 'demo.claimMs' => 0]),
            $this->buildToolCallRow(4, 'readFile', []),
            $this->buildToolCallRow(5, 'shell', ['demo.claimedSession' => 1, 'demo.claimMs' => 300]),
        );

        $summedMetrics = $messages->buildCurrentTurn()->sumToolCallMetrics();

        self::assertSame(
            ['demo.claimMs' => ['value' => 1000, 'calls' => 3], 'demo.claimedSession' => ['value' => 2, 'calls' => 3]],
            $summedMetrics->toEventPayload()
        );
        self::assertSame('demo.claimMs 1000 (3 calls), demo.claimedSession 2 (3 calls)', $summedMetrics->buildSummaryLine());
        self::assertNull((new ToolCallMetrics())->toEventPayload());
    }

    public function testTheInspectorPrintsTheSumsPerTurnAndOneLinePerReportingCall(): void
    {
        $messages = $this->buildMessages(
            $this->buildOwnerRow(1),
            $this->buildToolCallRow(2, 'shell', ['demo.claimedSession' => 1, 'demo.claimMs' => 700]),
            $this->buildToolCallRow(3, 'shell', ['demo.claimedSession' => 0, 'demo.claimMs' => 0]),
            $this->buildOwnerRow(4),
            $this->buildToolCallRow(5, 'readFile', []),
            $this->buildOwnerRow(6),
            $this->buildToolCallRow(7, 'shell', ['demo.claimedSession' => 1, 'demo.claimMs' => 250]),
        );

        self::assertSame([
            'turn @1: demo.claimMs 700 (2 calls), demo.claimedSession 1 (2 calls)',
            '  #2 shell: demo.claimMs 700, demo.claimedSession 1',
            '  #3 shell: demo.claimMs 0, demo.claimedSession 0',
            'turn @6: demo.claimMs 250, demo.claimedSession 1',
            '  #7 shell: demo.claimMs 250, demo.claimedSession 1',
        ], AgentInspectConversationCommand::buildToolCallMetricLines($messages));
    }

    protected function buildToolCall(string $toolName): ToolCall
    {
        $toolCall = new ToolCall();
        $toolCall->toolCallId = 'call_' . $toolName;
        $toolCall->name = $toolName;
        $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
        return $toolCall;
    }

    /** @param array<string, int> $metricValuesByKey */
    protected function buildToolCallRow(int $indexInConversation, string $toolName, array $metricValuesByKey): AIConversationMessage
    {
        $toolCall = $this->buildToolCall($toolName);
        $agentToolCallProvenance = new AgentToolCallProvenance();
        foreach ($metricValuesByKey as $metricKey => $value) {
            $agentToolCallProvenance->reportMetric($metricKey, $value);
        }
        $toolCall->applyReportedMetrics($agentToolCallProvenance->reportedMetrics);
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $message->role = AIConversationMessage::ROLE_ASSISTANT;
        $message->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $message->indexInConversation = $indexInConversation;
        $message->toolCall = $toolCall;
        return $message;
    }

    protected function buildOwnerRow(int $indexInConversation): AIConversationMessage
    {
        /** @var AIConversationMessage $message */
        $message = self::instantiateWithoutConstructor(AIConversationMessage::class);
        $message->messageType = AIConversationMessage::MESSAGE_TEXT;
        $message->role = AIConversationMessage::ROLE_USER;
        $message->authorType = AIConversationMessage::AUTHOR_USER;
        $message->indexInConversation = $indexInConversation;
        return $message;
    }

    protected function buildMessages(AIConversationMessage ...$rows): AIConversationMessages
    {
        /** @var AIConversationMessages $messages */
        $messages = self::instantiateWithoutConstructor(AIConversationMessages::class);
        (new ReflectionProperty($messages, 'addAsChild'))->setValue($messages, false);
        foreach ($rows as $row) {
            $messages->add($row);
        }
        return $messages;
    }
}
