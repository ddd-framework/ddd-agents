<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Messages\Delegation;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRecord;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRunTokens;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The tokens a sub-agent's run carries: stamped with its cost at the run's end, the run's own share of a continued
 * child's tokens, and no stamp where the share cannot be known.
 */
class DelegationSubAgentRunTokensTest extends UnitTestCase
{
    public function testARunEndCarriesItsTokensAndAStoredRunReadsThemBack(): void
    {
        $endedRun = DelegationSubAgentRun::ended(1, DelegationSubAgentRun::STATUS_COMPLETED, DateTime::fromString('2026-10-22 10:01:00'), 'done', null, null, 0.0125, DelegationSubAgentRunTokens::of(1200, 340, 800));

        self::assertTrue($endedRun->hasTokens());
        $storedRun = $endedRun->mapToRepository();
        self::assertSame([1200, 340, 800], [$storedRun['inputTokens'], $storedRun['outputTokens'], $storedRun['cachedInputTokens']]);
        $readRun = DelegationSubAgentRun::fromStoredArray($storedRun);
        self::assertSame([1200, 340, 800], [$readRun->inputTokens, $readRun->outputTokens, $readRun->cachedInputTokens]);
        self::assertSame($storedRun, $readRun->mapToRepository());
    }

    public function testARunWithoutTheStampStoresNoTokenFields(): void
    {
        $endedRun = DelegationSubAgentRun::ended(1, DelegationSubAgentRun::STATUS_TIMED_OUT, DateTime::fromString('2026-10-22 10:01:00'), null, DelegationSubAgentRun::FAILURE_REASON_TIMED_OUT, null, null);
        $storedRun = ['runNumber' => 1, 'status' => 'COMPLETED', 'finishedAt' => '2026-10-22 10:00:40', 'verdict' => '# Example', 'costInUsd' => 0.25];

        self::assertFalse($endedRun->hasTokens());
        self::assertSame(['runNumber', 'status', 'finishedAt', 'failureReason'], array_keys($endedRun->mapToRepository()));
        self::assertFalse(DelegationSubAgentRun::fromStoredArray($storedRun)->hasTokens(), 'a run stored before runs were stamped');
        self::assertSame($storedRun, DelegationSubAgentRun::fromStoredArray($storedRun)->mapToRepository(), 'its stored form stays what it was');
    }

    public function testTheFirstRunCarriesTheChildsWholeTokens(): void
    {
        $delegationSubAgentRecord = $this->buildRecord(1, [1 => ['runNumber' => 1, 'status' => 'RUNNING']]);

        $runTokens = $delegationSubAgentRecord->buildTokensOfCurrentRun(DelegationSubAgentRunTokens::of(1200, 340, 800));

        self::assertNotNull($runTokens);
        self::assertSame([1200, 340, 800], [$runTokens->inputTokens, $runTokens->outputTokens, $runTokens->cachedInputTokens]);
        $recordWithRunEnded = $delegationSubAgentRecord->withRunEnded(DelegationSubAgentRun::STATUS_COMPLETED, 'done', null, null, 0.01, DateTime::fromString('2026-10-22 10:01:00'), $runTokens);
        self::assertSame(1200, $recordWithRunEnded->getCurrentRun()?->inputTokens);
        self::assertNull($delegationSubAgentRecord->getCurrentRun()?->inputTokens, 'the record itself stays unchanged');
    }

    public function testAContinuationCarriesOnlyItsOwnShareOfTheChildsTokens(): void
    {
        $delegationSubAgentRecord = $this->buildRecord(3, [
            1 => ['runNumber' => 1, 'status' => 'COMPLETED', 'costInUsd' => 0.01, 'inputTokens' => 1000, 'outputTokens' => 300, 'cachedInputTokens' => 0],
            // a run that timed out carries neither a cost nor tokens: the next run that ends holds its work, as with the cost
            2 => ['runNumber' => 2, 'status' => 'TIMED_OUT', 'failureReason' => 'timedOut'],
            3 => ['runNumber' => 3, 'status' => 'RUNNING', 'continuedBy' => 'parent'],
        ]);

        $runTokens = $delegationSubAgentRecord->buildTokensOfCurrentRun(DelegationSubAgentRunTokens::of(4500, 900, 2000));
        self::assertNotNull($runTokens);
        self::assertSame([3500, 600, 2000], [$runTokens->inputTokens, $runTokens->outputTokens, $runTokens->cachedInputTokens]);

        $neverBelowZero = $delegationSubAgentRecord->buildTokensOfCurrentRun(DelegationSubAgentRunTokens::of(400, 100, 0));
        self::assertNotNull($neverBelowZero);
        self::assertSame([0, 0, 0], [$neverBelowZero->inputTokens, $neverBelowZero->outputTokens, $neverBelowZero->cachedInputTokens]);
    }

    public function testAContinuationOfARunThatEndedBeforeTheStampGetsNone(): void
    {
        $delegationSubAgentRecord = $this->buildRecord(2, [
            1 => ['runNumber' => 1, 'status' => 'COMPLETED', 'costInUsd' => 0.25],
            2 => ['runNumber' => 2, 'status' => 'RUNNING', 'continuedBy' => 'admin'],
        ]);

        self::assertNull(
            $delegationSubAgentRecord->buildTokensOfCurrentRun(DelegationSubAgentRunTokens::of(9000, 1500, 0)),
            'the earlier run\'s share of the child\'s tokens is unknown: no count that would hold its work'
        );
        $recordWithRunEnded = $delegationSubAgentRecord->withRunEnded(DelegationSubAgentRun::STATUS_COMPLETED, 'done', null, null, 0.05, DateTime::fromString('2026-10-22 10:09:00'), null);
        self::assertFalse((bool)$recordWithRunEnded->getCurrentRun()?->hasTokens());
        self::assertArrayNotHasKey('inputTokens', $recordWithRunEnded->mapToRepository()['runs'][2]);
    }

    public function testTheTokensOfAConversationThatWasNeverStoredAreThoseOfItsLoadedRows(): void
    {
        $messages = AIConversationMessages::newInstance();
        foreach ([[100, 20, 60], [250, 40, null], [null, null, null]] as [$inputTokens, $outputTokens, $cachedInputTokens]) {
            $message = AIConversationMessage::newInstance();
            if ($inputTokens !== null) {
                $message->inputTokens = $inputTokens;
                $message->outputTokens = $outputTokens;
            }
            if ($cachedInputTokens !== null) {
                $message->cachedInputTokens = $cachedInputTokens;
            }
            $messages->add($message);
        }

        $tokens = DelegationSubAgentRunTokens::ofLoadedMessages($messages);
        self::assertSame([350, 60, 60], [$tokens->inputTokens, $tokens->outputTokens, $tokens->cachedInputTokens]);
        $none = DelegationSubAgentRunTokens::ofLoadedMessages(null);
        self::assertSame([0, 0, 0], [$none->inputTokens, $none->outputTokens, $none->cachedInputTokens]);
    }

    /**
     * @param int $currentRunNumber
     * @param array<int, array<string, mixed>> $storedRuns
     * @return DelegationSubAgentRecord
     */
    protected function buildRecord(int $currentRunNumber, array $storedRuns): DelegationSubAgentRecord
    {
        return DelegationSubAgentRecord::fromStoredArray([
            'number' => 5,
            'label' => 'Prices page',
            'task' => ['kind' => 'agent', 'taskText' => 'Read the prices page.', 'skillNames' => ['Agent.Web.Search']],
            'childConversationId' => 812347,
            'requestedBy' => 'MODEL',
            'currentRunNumber' => $currentRunNumber,
            'runs' => $storedRuns,
        ]);
    }
}
