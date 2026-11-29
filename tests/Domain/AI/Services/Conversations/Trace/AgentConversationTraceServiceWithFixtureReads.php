<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNode;
use DDD\Domain\AI\Entities\Conversations\CostSummaries\AIConversationCostRow;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationTraceService;

/**
 * The trace service with its reads answered from fixtures: the building of the trace runs as it does on stored rows,
 * no database is read. Each read counts its calls, so a test can prove that a level leaves a read out.
 */
class AgentConversationTraceServiceWithFixtureReads extends AgentConversationTraceService
{
    /** @var AIConversationMessage[] */
    public array $fixtureMessages = [];

    /** @var AIConversationTurnEvent[] */
    public array $fixtureTurnEvents = [];

    /** @var AIConversationFileChange[] */
    public array $fixtureFileChanges = [];

    /** @var AIConversationCompactionNode[] */
    public array $fixtureCompactionNodes = [];

    /** @var string[] */
    public array $fixtureChildRunStateByConversationId = [];

    /** @var AIConversationCostRow[] */
    public array $fixtureCostRowByConversationId = [];

    /** @var TaskPlan[] The plans the plan-tool rows stamped, by message index (the column the message read leaves out) */
    public array $fixtureTaskPlansByMessageIndex = [];

    /** @var int[] The calls of each read, by its name */
    public array $readCalls = [];

    /** @var int[] The tool-call message ids the file-change read was asked for */
    public array $askedFileChangeMessageIds = [];

    public function __construct()
    {
    }

    protected function findMessagesInOrder(AIConversation $conversation, bool $includeTruncated): array
    {
        $this->readCalls['messages'] = ($this->readCalls['messages'] ?? 0) + 1;
        return $this->fixtureMessages;
    }

    protected function findTurnEventsOfIndexRange(AIConversation $conversation, int $fromMessageIndex, int $toMessageIndex, AgentTraceOptions $options): array
    {
        $this->readCalls['turnEvents'] = ($this->readCalls['turnEvents'] ?? 0) + 1;
        return $this->fixtureTurnEvents;
    }

    protected function findFileChangesOfToolCallMessageIds(array $toolCallMessageIds): array
    {
        $this->readCalls['fileChanges'] = ($this->readCalls['fileChanges'] ?? 0) + 1;
        $this->askedFileChangeMessageIds = $toolCallMessageIds;
        return $this->fixtureFileChanges;
    }

    protected function findTaskPlanSnapshotsByMessageIndex(AIConversation $conversation): array
    {
        $this->readCalls['taskPlanSnapshots'] = ($this->readCalls['taskPlanSnapshots'] ?? 0) + 1;
        return $this->fixtureTaskPlansByMessageIndex;
    }

    protected function findCompactionNodes(AIConversation $conversation): array
    {
        $this->readCalls['compactionNodes'] = ($this->readCalls['compactionNodes'] ?? 0) + 1;
        return $this->fixtureCompactionNodes;
    }

    public function findChildRunStatesOfDelegateCalls(array $delegateCallMessageIds): array
    {
        $this->readCalls['childRunStates'] = ($this->readCalls['childRunStates'] ?? 0) + 1;
        return $this->fixtureChildRunStateByConversationId;
    }

    public function findCostRowsOfTree(AIConversation $conversation): array
    {
        $this->readCalls['costRows'] = ($this->readCalls['costRows'] ?? 0) + 1;
        return $this->fixtureCostRowByConversationId;
    }
}
