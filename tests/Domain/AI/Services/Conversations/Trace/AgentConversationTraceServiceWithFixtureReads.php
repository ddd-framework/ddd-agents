<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNode;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNodes;
use DDD\Domain\AI\Entities\Conversations\CostSummaries\AIConversationCostRow;
use DDD\Domain\AI\Entities\Conversations\CostSummaries\AIConversationCostRows;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChanges;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\RunReports\AIConversationRunReportTaskPlanSnapshots;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvents;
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

    /** @var AgentBackgroundJob[] The background jobs the tool calls started (the job read answers those of the asked rows) */
    public array $fixtureBackgroundJobs = [];

    /** @var int[] The tool-call message ids the background-job read was asked for */
    public array $askedBackgroundJobMessageIds = [];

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

    protected function findMessagesInOrder(AIConversation $conversation, bool $includeTruncated): AIConversationMessages
    {
        $this->readCalls['messages'] = ($this->readCalls['messages'] ?? 0) + 1;
        $messages = new AIConversationMessages();
        $messages->setAddAsChild(false);
        $messages->add(...array_values($this->fixtureMessages));
        return $messages;
    }

    protected function findTurnEventsOfIndexRange(AIConversation $conversation, int $fromMessageIndex, int $toMessageIndex, AgentTraceOptions $options): AIConversationTurnEvents
    {
        $this->readCalls['turnEvents'] = ($this->readCalls['turnEvents'] ?? 0) + 1;
        $turnEvents = new AIConversationTurnEvents();
        $turnEvents->setAddAsChild(false);
        $turnEvents->add(...array_values($this->fixtureTurnEvents));
        return $turnEvents;
    }

    protected function findFileChangesOfToolCallMessageIds(array $toolCallMessageIds): AIConversationFileChanges
    {
        $this->readCalls['fileChanges'] = ($this->readCalls['fileChanges'] ?? 0) + 1;
        $this->askedFileChangeMessageIds = $toolCallMessageIds;
        $fileChanges = new AIConversationFileChanges();
        $fileChanges->setAddAsChild(false);
        $fileChanges->add(...array_values($this->fixtureFileChanges));
        return $fileChanges;
    }

    protected function findFileChangesOfConversation(AIConversation $conversation): AIConversationFileChanges
    {
        $this->readCalls['conversationFileChanges'] = ($this->readCalls['conversationFileChanges'] ?? 0) + 1;
        $fileChanges = new AIConversationFileChanges();
        $fileChanges->setAddAsChild(false);
        $fileChanges->add(...array_values($this->fixtureFileChanges));
        return $fileChanges;
    }

    protected function findBackgroundJobsOfToolCallMessageIds(array $toolCallMessageIds): AgentBackgroundJobs
    {
        $this->readCalls['backgroundJobs'] = ($this->readCalls['backgroundJobs'] ?? 0) + 1;
        $this->askedBackgroundJobMessageIds = $toolCallMessageIds;
        $agentBackgroundJobs = AgentBackgroundJobs::newInstance();
        $agentBackgroundJobs->setAddAsChild(false);
        foreach ($this->fixtureBackgroundJobs as $agentBackgroundJob) {
            if (in_array($agentBackgroundJob->toolCallMessageId ?? null, $toolCallMessageIds, true)) {
                $agentBackgroundJobs->add($agentBackgroundJob);
            }
        }
        return $agentBackgroundJobs;
    }

    protected function findTaskPlanSnapshotsByMessageIndex(AIConversation $conversation): AIConversationRunReportTaskPlanSnapshots
    {
        $this->readCalls['taskPlanSnapshots'] = ($this->readCalls['taskPlanSnapshots'] ?? 0) + 1;
        return new AIConversationRunReportTaskPlanSnapshots();
    }

    protected function findTaskPlanOfMessageIndex(AIConversationRunReportTaskPlanSnapshots $taskPlanSnapshots, int $messageIndex): ?TaskPlan
    {
        return $this->fixtureTaskPlansByMessageIndex[$messageIndex] ?? null;
    }

    protected function findCompactionNodes(AIConversation $conversation): AIConversationCompactionNodes
    {
        $this->readCalls['compactionNodes'] = ($this->readCalls['compactionNodes'] ?? 0) + 1;
        $compactionNodes = new AIConversationCompactionNodes();
        $compactionNodes->setAddAsChild(false);
        $compactionNodes->add(...array_values($this->fixtureCompactionNodes));
        return $compactionNodes;
    }

    public function findChildRunStatesOfDelegateCalls(array $delegateCallMessageIds): array
    {
        $this->readCalls['childRunStates'] = ($this->readCalls['childRunStates'] ?? 0) + 1;
        return $this->fixtureChildRunStateByConversationId;
    }

    public function findCostRowsOfTree(AIConversation $conversation): AIConversationCostRows
    {
        $this->readCalls['costRows'] = ($this->readCalls['costRows'] ?? 0) + 1;
        $costRows = new AIConversationCostRows();
        $costRows->add(...array_values($this->fixtureCostRowByConversationId));
        return $costRows;
    }
}
