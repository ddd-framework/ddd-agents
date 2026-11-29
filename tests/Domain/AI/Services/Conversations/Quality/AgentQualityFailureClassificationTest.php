<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Quality;

use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityFailureGroup;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityFailureKind;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualityPeriodFigures;
use DDD\Domain\AI\Entities\Conversations\Quality\AgentQualitySummary;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Services\Conversations\Quality\AgentQualityService;
use DDD\Tests\Agents\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * How a stored fact becomes a failure of a kind ({@see AgentQualityFailureKind}) and how the failures of a period are
 * grouped ({@see AgentQualityService::buildFailureGroupsFromFacts()}): pure functions over row facts.
 */
class AgentQualityFailureClassificationTest extends IntegrationTestCase
{
    /** @return array<string, array{0: array<string, mixed>, 1: string|null}> */
    public static function toolCallRows(): array
    {
        return [
            'a completed call is no failure' => [['toolStatus' => 'COMPLETED', 'resultHead' => '{"records":[]}'], null],
            'a call that ran into its time limit' => [['toolStatus' => 'FAILED', 'resultHead' => "Execution failed for Tool 'listRecords': the call exceeded the 60s execution timeout"], AgentQualityFailureKind::TOOL_TIMEOUT],
            'arguments the tool refused' => [['toolStatus' => 'FAILED', 'resultHead' => "Execution failed for Tool 'setStatus': status must be one of OPEN, DONE"], AgentQualityFailureKind::INVALID_ARGUMENTS],
            'a missing argument' => [['toolStatus' => 'FAILED', 'resultHead' => 'recordId is required'], AgentQualityFailureKind::INVALID_ARGUMENTS],
            'the gate flag' => [['toolStatus' => 'COMPLETED', 'gateRefused' => 1, 'refusedFlag' => 1, 'resultHead' => 'anything'], AgentQualityFailureKind::REFUSED_BY_GATE],
            'the gate flag as the database returns it' => [['toolStatus' => 'FAILED', 'gateRefused' => '1', 'refusedFlag' => '1'], AgentQualityFailureKind::REFUSED_BY_GATE],
            'a repeated call the loop refused' => [['toolStatus' => 'COMPLETED', 'dupRefused' => 1, 'refusedFlag' => 1], AgentQualityFailureKind::REPEATED_CALL],
            'an exception in the tool' => [['toolStatus' => 'FAILED', 'resultHead' => "Execution failed for Tool 'readRecord': Call to a member function on null"], AgentQualityFailureKind::TOOL_ERROR],
            'a failed call without a known text' => [['toolStatus' => 'FAILED', 'resultHead' => ''], AgentQualityFailureKind::TOOL_ERROR],
        ];
    }

    /** @param array<string, mixed> $toolCallRow */
    #[DataProvider('toolCallRows')]
    public function testAToolCallRowIsClassifiedByItsFlagsAndItsResult(array $toolCallRow, ?string $expectedKind): void
    {
        self::assertSame($expectedKind, AgentQualityFailureKind::ofToolCallRow($toolCallRow));
    }

    /** @return array<string, array{0: string|null, 1: string|null, 2: string, 3: string|null}> */
    public static function errorRows(): array
    {
        return [
            'a provider status' => [null, 'Model call failed — provider error: 429 Too Many Requests', AgentQualityFailureKind::MODEL_ERROR, '429'],
            'a provider status in a body' => [null, 'Model call failed — provider error: {"error":{"code":400,"status":"INVALID_ARGUMENT"}}', AgentQualityFailureKind::MODEL_ERROR, '400'],
            'only a status word' => [null, 'Model call failed — provider error: RESOURCE_EXHAUSTED quota', AgentQualityFailureKind::MODEL_ERROR, 'RESOURCE_EXHAUSTED'],
            'a number that is no status' => [null, 'Model call failed — provider error: timeout after 4500 ms on 10.0.500.1', AgentQualityFailureKind::MODEL_ERROR, null],
            'no code at all' => [null, 'Model call failed — provider error: connection reset', AgentQualityFailureKind::MODEL_ERROR, null],
            'a stored stop code' => ['AI_BUDGET_REACHED', 'AI budget reached — the monthly budget is used up', AgentQualityFailureKind::RUN_ERROR, 'AI_BUDGET_REACHED'],
            'a stored code wins over the text' => ['PROVIDER_DOWN', 'Model call failed — provider error: 503', AgentQualityFailureKind::MODEL_ERROR, 'PROVIDER_DOWN'],
            'a run error without a code' => ['', 'The step budget of this turn is used up. 404 things were tried.', AgentQualityFailureKind::RUN_ERROR, null],
            'an empty row' => [null, null, AgentQualityFailureKind::RUN_ERROR, null],
        ];
    }

    #[DataProvider('errorRows')]
    public function testAnErrorRowIsAModelErrorWithItsCodeOrARunError(?string $storedErrorCode, ?string $textHead, string $expectedKind, ?string $expectedErrorCode): void
    {
        self::assertSame($expectedKind, AgentQualityFailureKind::ofErrorRow($textHead));
        self::assertSame($expectedErrorCode, AgentQualityFailureKind::findErrorCodeOfErrorRow($storedErrorCode, $textHead));
    }

    /** @return array<string, array{0: string|null, 1: string|null}> */
    public static function turnEndOutcomes(): array
    {
        return [
            'given up' => [AIConversationTurnEvent::OUTCOME_GAVE_UP, AgentQualityFailureKind::TURN_GAVE_UP],
            'failed' => [AIConversationTurnEvent::OUTCOME_FAILED, AgentQualityFailureKind::TURN_FAILED],
            'expired' => [AIConversationTurnEvent::OUTCOME_EXPIRED, AgentQualityFailureKind::TURN_EXPIRED],
            'answered' => [AIConversationTurnEvent::OUTCOME_ANSWERED, null],
            'cancelled by its owner' => [AIConversationTurnEvent::OUTCOME_CANCELLED, null],
            'superseded' => [AIConversationTurnEvent::OUTCOME_SUPERSEDED, null],
            'waiting for sub-agents' => [AIConversationTurnEvent::OUTCOME_WAITING_FOR_SUB_AGENTS, null],
            'no outcome' => [null, null],
        ];
    }

    #[DataProvider('turnEndOutcomes')]
    public function testOnlyATurnThatEndedWithoutAnAnswerOfItsOwnIsAFailure(?string $outcome, ?string $expectedKind): void
    {
        self::assertSame($expectedKind, AgentQualityFailureKind::ofTurnEndOutcome($outcome));
    }

    public function testEveryKindAClassificationReturnsIsListed(): void
    {
        $returnedKinds = array_filter(array_merge(
            array_column(self::toolCallRows(), 1),
            array_column(self::errorRows(), 2),
            array_column(self::turnEndOutcomes(), 1),
            [AgentQualityFailureKind::RUN_STUCK]
        ));

        self::assertSame([], array_values(array_diff($returnedKinds, AgentQualityFailureKind::KINDS)));
        self::assertSame(count(AgentQualityFailureKind::KINDS), count(array_unique(AgentQualityFailureKind::KINDS)));
    }

    public function testTheFailuresAreGroupedByKindAndToolOrModelWithTheirNewestConversation(): void
    {
        $timeoutResult = "Execution failed for Tool 'listRecords': the call exceeded the 60s execution timeout";
        $failureGroups = AgentQualityService::buildFailureGroupsFromFacts(
            [
                ['conversationId' => 11, 'occurredAt' => '2026-11-27 09:00:00', 'tool' => 'listRecords', 'toolStatus' => 'FAILED', 'resultHead' => $timeoutResult],
                ['conversationId' => 14, 'occurredAt' => '2026-11-28 08:30:00.123456', 'tool' => 'listRecords', 'toolStatus' => 'FAILED', 'resultHead' => $timeoutResult],
                ['conversationId' => 12, 'occurredAt' => '2026-11-26 10:00:00', 'tool' => 'listRecords', 'toolStatus' => 'FAILED', 'resultHead' => $timeoutResult],
                ['conversationId' => 12, 'occurredAt' => '2026-11-26 10:01:00', 'tool' => 'setStatus', 'toolStatus' => 'FAILED', 'resultHead' => 'status must be one of OPEN, DONE'],
                // selected by the read, but no failure after classification: not counted
                ['conversationId' => 12, 'occurredAt' => '2026-11-26 10:02:00', 'tool' => 'readRecord', 'toolStatus' => 'COMPLETED', 'resultHead' => '{}'],
            ],
            [
                ['conversationId' => 21, 'occurredAt' => '2026-11-27 12:00:00', 'errorCode' => null, 'modelName' => 'model-large', 'textHead' => 'Model call failed — provider error: 429 Too Many Requests'],
                ['conversationId' => 22, 'occurredAt' => '2026-11-27 13:00:00', 'errorCode' => null, 'modelName' => 'model-large', 'textHead' => 'Model call failed — provider error: 429 again'],
                ['conversationId' => 23, 'occurredAt' => '2026-11-27 14:00:00', 'errorCode' => null, 'modelName' => 'model-small', 'textHead' => 'Model call failed — provider error: 429'],
                ['conversationId' => 24, 'occurredAt' => '2026-11-27 15:00:00', 'errorCode' => 'AI_BUDGET_REACHED', 'modelName' => null, 'textHead' => 'AI budget reached'],
            ],
            [
                ['conversationId' => 31, 'occurredAt' => '2026-11-25 07:00:00', 'outcome' => AIConversationTurnEvent::OUTCOME_GAVE_UP],
                ['conversationId' => 32, 'occurredAt' => '2026-11-25 08:00:00', 'outcome' => AIConversationTurnEvent::OUTCOME_ANSWERED],
            ],
            [
                ['conversationId' => 41, 'occurredAt' => '2026-11-28 06:00:00'],
            ]
        );
        $failureGroups->applyConversationTitles([14 => 'Check the records', 41 => 'Yearly report draft']);

        $groupLines = array_map(
            static fn(AgentQualityFailureGroup $group): array => [$group->kind, $group->toolName, $group->modelName, $group->errorCode, $group->count, $group->latestConversationId],
            $failureGroups->getElements()
        );
        self::assertSame(
            [
                [AgentQualityFailureKind::TOOL_TIMEOUT, 'listRecords', null, null, 3, 14],
                [AgentQualityFailureKind::MODEL_ERROR, null, 'model-large', '429', 2, 22],
                [AgentQualityFailureKind::INVALID_ARGUMENTS, 'setStatus', null, null, 1, 12],
                [AgentQualityFailureKind::MODEL_ERROR, null, 'model-small', '429', 1, 23],
                [AgentQualityFailureKind::RUN_STUCK, null, null, null, 1, 41],
                [AgentQualityFailureKind::TURN_GAVE_UP, null, null, null, 1, 31],
                [AgentQualityFailureKind::RUN_ERROR, null, null, 'AI_BUDGET_REACHED', 1, 24],
            ],
            $groupLines,
            'the most frequent first, equal counts in the order of the kinds'
        );
        self::assertSame('Check the records', $failureGroups->getElements()[0]->latestConversationTitle);
        self::assertSame('2026-11-28 08:30:00', $failureGroups->getElements()[0]->latestAt?->format('Y-m-d H:i:s'));
        self::assertNull($failureGroups->getElements()[1]->latestConversationTitle, 'a conversation without a title');
        self::assertSame(3, $failureGroups->countOfKind(AgentQualityFailureKind::TOOL_TIMEOUT));
        self::assertSame(3, $failureGroups->countOfKind(AgentQualityFailureKind::MODEL_ERROR));
        self::assertSame(0, $failureGroups->countOfKind(AgentQualityFailureKind::TURN_EXPIRED));
        self::assertSame([14, 22, 12, 23, 41, 31, 24], $failureGroups->getLatestConversationIds());
    }

    public function testNoFactsGiveNoGroups(): void
    {
        $failureGroups = AgentQualityService::buildFailureGroupsFromFacts([], [], [], []);

        self::assertSame([], $failureGroups->getElements());
        self::assertFalse($failureGroups->isTruncated);
    }

    public function testTheTurnFiguresComeFromTheTerminalRecordsPerOutcome(): void
    {
        $figures = new AgentQualityPeriodFigures();
        $figures->applyTurnCountsByOutcome([
            AIConversationTurnEvent::OUTCOME_ANSWERED => 30,
            AIConversationTurnEvent::OUTCOME_FAILED => 2,
            AIConversationTurnEvent::OUTCOME_GAVE_UP => 1,
            AIConversationTurnEvent::OUTCOME_CANCELLED => 3,
            AIConversationTurnEvent::OUTCOME_EXPIRED => 4,
        ]);

        self::assertSame(40, $figures->turnCount);
        self::assertSame(30, $figures->answeredTurnCount);
        self::assertSame(6, $figures->abortedTurnCount, 'failed, given up and cancelled');
        self::assertSame(4, $figures->expiredTurnCount);
        self::assertNull($figures->toolTimeoutCount, 'a figure that was not read stays null');
    }

    public function testTheSummaryCapturesNoRatingAndRatesTheFinishedPurposeRuns(): void
    {
        $summary = new AgentQualitySummary();
        self::assertFalse($summary->isSatisfactionCaptured);
        self::assertNull($summary->thumbsDownCount);
        self::assertNull($summary->purposeFinishRate);

        $summary->applyPurposeRunCounts(11, 10);
        self::assertSame([11, 10, 0.9091], [$summary->purposeRunCount, $summary->finishedPurposeRunCount, $summary->purposeFinishRate]);

        $summary->applyPurposeRunCounts(0, 0);
        self::assertNull($summary->purposeFinishRate, 'no run, no rate');
    }
}
