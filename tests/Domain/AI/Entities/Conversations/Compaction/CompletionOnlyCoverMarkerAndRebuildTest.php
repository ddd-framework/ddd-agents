<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Compaction;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionCoverMarker;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNode;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNodes;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Tests\Agents\Domain\AI\Services\Conversations\Compaction\CompactionCharacterization\CompactionContainerTestCase;

/**
 * The completion-only cover marker and the point-in-time rebuild of a call that read raw rows under it: the marker
 * round-trips through its working-state slice, a conversation without it reads by its finalize stamp, and a call that
 * recorded a lower cover edge than the tree had at its time is rebuilt on the cover it read.
 */
class CompletionOnlyCoverMarkerAndRebuildTest extends CompactionContainerTestCase
{
    public function testTheMarkerRoundTripsThroughTheWorkingStateSlice(): void
    {
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->compactionCoverMarker = AIConversationCompactionCoverMarker::completionOnly(3, 9);

        $storedSlice = $agentWorkingState->buildSlice('compactionCoverMarker');
        $readWorkingState = new AgentWorkingState();
        $readWorkingState->mapFromRepository(json_decode((string)json_encode($storedSlice), true));

        $readMarker = $readWorkingState->compactionCoverMarker;
        self::assertTrue($readMarker?->isCompletionOnly());
        self::assertSame(3, $readMarker->regularCoveredUpToIndex);
        self::assertSame(9, $readMarker->coveredUpToIndex);
        self::assertNull(AIConversationCompactionCoverMarker::fromRepositoryArray(['kind' => 'SOMETHING']), 'an unknown kind reads as no marker');
        $readWorkingState->mapFromRepository([]);
        self::assertNull($readWorkingState->compactionCoverMarker);
    }

    public function testTheRegularEdgeOfACompletionOnlyCover(): void
    {
        $conversation = new AIConversation();
        self::assertNull($conversation->getCompletionOnlyCoverRegularEdgeIndex(), 'never finalized: regular');

        $conversation->finalizeCompactedAt = new DateTime();
        self::assertSame(-1, $conversation->getCompletionOnlyCoverRegularEdgeIndex(), 'finalized before the marker: completion-only, nothing regular');

        $conversation->getOrCreateAgentWorkingState()->compactionCoverMarker = AIConversationCompactionCoverMarker::completionOnly(4, 12);
        self::assertSame(4, $conversation->getCompletionOnlyCoverRegularEdgeIndex());

        $conversation->getOrCreateAgentWorkingState()->compactionCoverMarker = AIConversationCompactionCoverMarker::regular(12);
        self::assertNull($conversation->getCompletionOnlyCoverRegularEdgeIndex(), 'promoted');
    }

    public function testACallThatReadRawRowsIsRebuiltOnTheCoverItRead(): void
    {
        $conversation = new AIConversation();
        $earlier = (new DateTime())->modify('-1 hour');
        $nodes = new AIConversationCompactionNodes();
        foreach ([[0, 0, 3], [0, 4, 9], [1, 0, 9]] as [$level, $fromIndex, $toIndex]) {
            $node = $this->buildNode($level, $fromIndex, $toIndex, $earlier);
            $nodes->add($node);
        }
        $conversation->compactionNodes = $nodes;
        $message = new AIConversationMessage();
        $message->requestSnapshot = new RequestSnapshot();
        $message->requestSnapshot->sentAt = new DateTime();
        $message->requestSnapshot->compactionCoveredUpToIndex = 3;

        $nodesBeforeNarrowing = $conversation->narrowCompactionNodesToCoverSeenBy($message);

        self::assertSame($nodes, $nodesBeforeNarrowing);
        self::assertSame(3, $conversation->getCompactionCoveredUpToIndex($message->requestSnapshot->sentAt), 'the regular cover the call read');
        $conversation->compactionNodes = $nodesBeforeNarrowing;
        self::assertSame(9, $conversation->getCompactionCoveredUpToIndex());

        $message->requestSnapshot->compactionCoveredUpToIndex = -1;
        $nodesBeforeNarrowing = $conversation->narrowCompactionNodesToCoverSeenBy($message);
        self::assertNull($conversation->getCompactionCoveredUpToIndex(), 'a call that read every row raw');
        $conversation->compactionNodes = $nodesBeforeNarrowing;

        $message->requestSnapshot->compactionCoveredUpToIndex = null;
        self::assertNull($conversation->narrowCompactionNodesToCoverSeenBy($message), 'not recorded (an older call): the point-in-time cover');
        $message->requestSnapshot->compactionCoveredUpToIndex = 9;
        self::assertNull($conversation->narrowCompactionNodesToCoverSeenBy($message), 'the call read the whole cover');
    }

    protected function buildNode(int $level, int $fromIndex, int $toIndex, DateTime $createdTime): AIConversationCompactionNode
    {
        $node = new AIConversationCompactionNode();
        $node->level = $level;
        $node->coveredFromMessageIndex = $fromIndex;
        $node->coveredToMessageIndex = $toIndex;
        $node->summaryText = "L$level [$fromIndex-$toIndex]";
        $node->changeHistory = new ChangeHistory();
        $node->changeHistory->createdTime = $createdTime;
        return $node;
    }
}
