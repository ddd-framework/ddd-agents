<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationBatch;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationBatches;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectWaitingWindows;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSubAgents;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationResumeCondition;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectedConversation;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectWaitingWindow;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSubAgent;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSubAgentRun;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Support\UnitTestCase;
use Doctrine\DBAL\ArrayParameterType;
use ReflectionClass;

/**
 * The text excerpts of a list page (one statement for the page, no database here) and the windows in which a
 * conversation waited for its sub-agents, derived from its batches and from the runs that have no batch row.
 */
class AgentConversationInspectExcerptsAndWaitingWindowsTest extends UnitTestCase
{
    protected const string SECRET = 'sk-live-0123456789abcdefghij';

    public function testTheTextExcerptsOfAPageAreReadInOneStatementThatWalksEachConversationInPositionOrder(): void
    {
        $statement = $this->inspectService()->buildInspectedConversationsTextExcerptsStatement([31, 32, 32]);
        $conversationsTable = DBAIConversationModel::getTableName();
        $messagesTable = DBAIConversationMessageModel::getTableName();

        self::assertStringStartsWith('SELECT `c`.`id` AS `listedConversationId`,', $statement->sql);
        self::assertSame(2, substr_count($statement->sql, "FROM `{$messagesTable}` `m` WHERE `m`.`aiConversationId` = `c`.`id` AND `m`.`truncatedAt` IS NULL"), 'one correlated read per text, bound to its conversation');
        self::assertSame(2, substr_count($statement->sql, 'LEFT(`m`.`message`, ' . AgentInspectedConversation::TEXT_EXCERPT_SOURCE_CHARS . ')'), 'only the start of a text is read');
        self::assertStringContainsString('ORDER BY `m`.`indexInConversation` ASC LIMIT 1) AS `firstOwnerText`', $statement->sql);
        self::assertStringContainsString('ORDER BY `m`.`indexInConversation` DESC LIMIT 1) AS `lastAnswerText`', $statement->sql);
        self::assertStringEndsWith(
            "FROM `{$conversationsTable}` `c` WHERE `c`.`id` IN (:excerptConversationIds_4) AND NOT (" . DBAIConversations::buildIsContentPrivatePredicate('c') . ')',
            $statement->sql,
            'no excerpt of a private conversation'
        );
        self::assertStringNotContainsString('`message` <>', $statement->sql, 'no condition reads a text');
        self::assertStringNotContainsString('LIKE', $statement->sql);
        self::assertSame(
            [AIConversationMessage::MESSAGE_TEXT, AIConversationMessage::ROLE_USER, AIConversationMessage::MESSAGE_TEXT, AIConversationMessage::ROLE_ASSISTANT, [31, 32]],
            array_values($statement->parameters),
            'every value is bound; the ids of the page once'
        );
        self::assertSame(['excerptConversationIds_4' => ArrayParameterType::INTEGER], $statement->parameterTypes);
    }

    public function testAListExcerptLeavesWidgetBlocksOutCollapsesWhiteSpaceAndIsCut(): void
    {
        $inspectService = $this->inspectService();

        self::assertNull($inspectService->buildListTextExcerpt(null));
        self::assertNull($inspectService->buildListTextExcerpt("  \n "));
        self::assertSame('How many campaigns run right now?', $inspectService->buildListTextExcerpt("How many\n\ncampaigns   run right now?"));
        self::assertSame(
            'Here is the form. Fill it in.',
            $inspectService->buildListTextExcerpt("Here is the form.\n\n```widget\n{\"type\": \"OwnerForm\", \"title\": \"Address\"}\n```\n\nFill it in.")
        );
        self::assertSame(
            'Here is the form.',
            $inspectService->buildListTextExcerpt("Here is the form.\n\n```widget\n{\"type\": \"OwnerForm\", \"title\": \"Addr"),
            'a block the read cut in the middle is left out as well'
        );
        self::assertNull($inspectService->buildListTextExcerpt("```widget\n{\"type\": \"OwnerForm\"}\n```"), 'a text that is nothing but a widget block has no excerpt');
        self::assertSame('I look it up first.', $inspectService->buildListTextExcerpt(AIConversationMessage::PRE_CALL_MESSAGE_MARKER . ' I look it up first.'));
        self::assertStringNotContainsString(self::SECRET, (string)$inspectService->buildListTextExcerpt('Use api_key=' . self::SECRET . ' for it'));

        $longExcerpt = (string)$inspectService->buildListTextExcerpt(str_repeat('word ', 300));
        self::assertSame(AgentInspectedConversation::TEXT_EXCERPT_CHARS + 1, mb_strlen($longExcerpt));
        self::assertStringEndsWith('…', $longExcerpt);
    }

    public function testAConversationWhoseSubAgentsRanWithoutABatchRowWaitedForTheirRuns(): void
    {
        // four sub-agents one after the other, each run driven inline: no deadline row exists for any of them
        $windows = $this->buildWaitingWindowsOf([], [
            $this->buildSubAgent(96973, [$this->buildRun(DelegationSubAgentRun::STATUS_COMPLETED, 1_800_000_000, 1_800_000_008)]),
            $this->buildSubAgent(96994, [$this->buildRun(DelegationSubAgentRun::STATUS_COMPLETED, 1_800_000_008, 1_800_000_017)]),
            $this->buildSubAgent(97014, [$this->buildRun(DelegationSubAgentRun::STATUS_COMPLETED, 1_800_000_017, 1_800_000_026)]),
            $this->buildSubAgent(97037, [$this->buildRun(DelegationSubAgentRun::STATUS_COMPLETED, 1_800_000_100, 1_800_000_109)]),
        ]);

        self::assertCount(2, $windows, 'runs that touch are one window, a later run is its own');
        self::assertSame(AgentInspectWaitingWindow::SOURCE_SUB_AGENT_RUNS, $windows[0]->source);
        self::assertSame([], $windows[0]->delegationBatchIds);
        self::assertSame([96973, 96994, 97014], $windows[0]->delegateCallMessageIds);
        self::assertSame(1_800_000_000, $windows[0]->startedAt->getTimestamp());
        self::assertSame(1_800_000_026, $windows[0]->endedAt->getTimestamp());
        self::assertSame([97037], $windows[1]->delegateCallMessageIds);
        self::assertSame(1_800_000_109, $windows[1]->endedAt->getTimestamp());
    }

    public function testARunWithABatchRowIsCountedOnceAndRunsThatHoldNobodyAreNoWait(): void
    {
        $batchOfTheFirstCall = $this->buildBatch(1, AIConversationDelegationResumeCondition::ALL, 1_800_000_000, 1_800_000_050);
        $batchOfTheFirstCall->spawnedByMessageId = 500;
        $backgroundBatch = $this->buildBatch(2, AIConversationDelegationResumeCondition::BACKGROUND, 1_800_000_300, 1_800_000_900);
        $backgroundBatch->spawnedByMessageId = 503;
        $notifyingSubAgent = $this->buildSubAgent(504, [$this->buildRun(DelegationSubAgentRun::STATUS_COMPLETED, 1_800_000_400, 1_800_000_800)]);
        $notifyingSubAgent->notifiesParentWithoutResuming = true;
        $neverStartedRun = new AgentTraceSubAgentRun();
        $neverStartedRun->status = DelegationSubAgentRun::STATUS_NOT_RUN;
        $endedRunWithoutEndTime = $this->buildRun(DelegationSubAgentRun::STATUS_CANCELLED, 1_800_000_600, null);

        $windows = $this->buildWaitingWindowsOf([$batchOfTheFirstCall, $backgroundBatch], [
            // its deadline row is the wait: the run is not a second one
            $this->buildSubAgent(500, [$this->buildRun(DelegationSubAgentRun::STATUS_COMPLETED, 1_800_000_001, 1_800_000_049)]),
            // no batch row, overlaps the batch of the first call
            $this->buildSubAgent(501, [$this->buildRun(DelegationSubAgentRun::STATUS_COMPLETED, 1_800_000_040, 1_800_000_070)]),
            // a background sub-agent: its batch row holds nobody, and its run is not derived either
            $this->buildSubAgent(503, [$this->buildRun(DelegationSubAgentRun::STATUS_COMPLETED, 1_800_000_300, 1_800_000_900)]),
            $notifyingSubAgent,
            $this->buildSubAgent(505, [$neverStartedRun, $endedRunWithoutEndTime]),
            // still running: the window stays open
            $this->buildSubAgent(506, [$this->buildRun(DelegationSubAgentRun::STATUS_RUNNING, 1_800_001_000, null)]),
        ]);

        self::assertCount(2, $windows);
        self::assertSame(AgentInspectWaitingWindow::SOURCE_BOTH, $windows[0]->source, 'a batch and a run without a batch row overlap');
        self::assertSame([1], $windows[0]->delegationBatchIds);
        self::assertSame([501], $windows[0]->delegateCallMessageIds);
        self::assertSame(1_800_000_000, $windows[0]->startedAt->getTimestamp());
        self::assertSame(1_800_000_070, $windows[0]->endedAt->getTimestamp());
        self::assertSame(AgentInspectWaitingWindow::SOURCE_SUB_AGENT_RUNS, $windows[1]->source);
        self::assertSame([506], $windows[1]->delegateCallMessageIds);
        self::assertNull($windows[1]->endedAt, 'an unfinished run leaves the window open');
    }

    public function testBatchesAloneStillFormTheWindowsTheyFormedBefore(): void
    {
        $windows = $this->buildWaitingWindowsOf([
            // given newest first: the windows are formed in time order
            $this->buildBatch(4, AIConversationDelegationResumeCondition::ALL, 1_800_000_500, null),
            $this->buildBatch(1, AIConversationDelegationResumeCondition::ALL, 1_800_000_000, 1_800_000_100),
            $this->buildBatch(2, AIConversationDelegationResumeCondition::ANY, 1_800_000_050, 1_800_000_200),
        ]);

        self::assertCount(2, $windows);
        self::assertSame([1, 2], $windows[0]->delegationBatchIds);
        self::assertSame(AgentInspectWaitingWindow::SOURCE_DELEGATION_BATCHES, $windows[0]->source);
        self::assertSame([], $windows[0]->delegateCallMessageIds);
        self::assertSame(1_800_000_200, $windows[0]->endedAt->getTimestamp());
        self::assertSame([4], $windows[1]->delegationBatchIds);
        self::assertNull($windows[1]->endedAt);
    }

    /**
     * @param int $delegateCallMessageId
     * @param AgentTraceSubAgentRun[] $runs
     * @return AgentTraceSubAgent
     */
    protected function buildSubAgent(int $delegateCallMessageId, array $runs): AgentTraceSubAgent
    {
        $subAgent = new AgentTraceSubAgent();
        $subAgent->delegateCallMessageId = $delegateCallMessageId;
        $subAgent->runs->add(...$runs);
        return $subAgent;
    }

    protected function buildRun(string $status, int $startedTimestamp, ?int $finishedTimestamp): AgentTraceSubAgentRun
    {
        $subAgentRun = new AgentTraceSubAgentRun();
        $subAgentRun->status = $status;
        $subAgentRun->queuedAt = DateTime::fromTimestamp($startedTimestamp);
        $subAgentRun->startedAt = DateTime::fromTimestamp($startedTimestamp);
        $subAgentRun->finishedAt = $finishedTimestamp !== null ? DateTime::fromTimestamp($finishedTimestamp) : null;
        return $subAgentRun;
    }

    protected function buildBatch(int $id, string $wakeCondition, int $createdTimestamp, ?int $settledTimestamp): AIConversationDelegationBatch
    {
        $delegationBatch = new AIConversationDelegationBatch();
        $delegationBatch->id = $id;
        $delegationBatch->delegateWakeCondition = $wakeCondition;
        $delegationBatch->changeHistory = new ChangeHistory();
        $delegationBatch->changeHistory->createdTime = DateTime::fromTimestamp($createdTimestamp);
        $delegationBatch->settledAt = $settledTimestamp !== null ? DateTime::fromTimestamp($settledTimestamp) : null;
        return $delegationBatch;
    }

    protected function inspectService(): AgentConversationInspectService
    {
        return (new ReflectionClass(AgentConversationInspectService::class))->newInstanceWithoutConstructor();
    }

    /**
     * The waiting windows of batches and sub-agents given as lists.
     *
     * @param AIConversationDelegationBatch[] $delegationBatches
     * @param AgentTraceSubAgent[] $subAgents
     * @return AgentInspectWaitingWindows
     */
    protected function buildWaitingWindowsOf(array $delegationBatches, array $subAgents = []): AgentInspectWaitingWindows
    {
        $delegationBatchSet = new AIConversationDelegationBatches();
        $delegationBatchSet->add(...$delegationBatches);
        $subAgentSet = new AgentTraceSubAgents();
        $subAgentSet->add(...$subAgents);
        return $this->inspectService()->buildWaitingWindows($delegationBatchSet, $subAgentSet);
    }
}
