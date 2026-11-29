<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Trace;

use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationBatch;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * One delegation batch of a conversation as the delegation view shows it: the deadline row of a sub-agent's run, or a
 * fork-join batch of several sub-agents. Its times bound the window in which the parent waited.
 */
class AgentInspectDelegationBatch extends ValueObject
{
    /** @var int|null The id of the batch */
    public ?int $delegationBatchId = null;

    /** @var int|null The `delegate` call message that opened the batch */
    public ?int $spawnedByMessageId = null;

    /** @var int Sub-agents the batch expects */
    public int $expectedDelegationCount = 0;

    /** @var string When the parent resumes (`ALL`, `ANY`, `QUORUM`, `BACKGROUND`, …) */
    public string $delegateWakeCondition = '';

    /** @var int|null Successful sub-agents a quorum needs */
    public ?int $quorumSuccessThreshold = null;

    /** @var int Seconds the batch may run */
    public int $timeoutSeconds = 0;

    /** @var DateTime|null When the batch was opened */
    public ?DateTime $createdAt = null;

    /** @var DateTime|null When the batch times out */
    public ?DateTime $deadlineAt = null;

    /** @var DateTime|null When the batch was settled */
    public ?DateTime $settledAt = null;

    /** @var DateTime|null When the parent read the results */
    public ?DateTime $foldedAt = null;

    /**
     * @param AIConversationDelegationBatch $delegationBatch
     * @return static
     */
    public static function fromBatch(AIConversationDelegationBatch $delegationBatch): static
    {
        $agentInspectDelegationBatch = new static();
        $agentInspectDelegationBatch->delegationBatchId = $delegationBatch->id ?? null;
        $agentInspectDelegationBatch->spawnedByMessageId = $delegationBatch->spawnedByMessageId ?? null;
        $agentInspectDelegationBatch->expectedDelegationCount = (int)($delegationBatch->expectedDelegationCount ?? 0);
        $agentInspectDelegationBatch->delegateWakeCondition = (string)($delegationBatch->delegateWakeCondition ?? '');
        $agentInspectDelegationBatch->quorumSuccessThreshold = $delegationBatch->quorumSuccessThreshold ?? null;
        $agentInspectDelegationBatch->timeoutSeconds = (int)($delegationBatch->timeoutSeconds ?? 0);
        $agentInspectDelegationBatch->createdAt = $delegationBatch->getCreatedTime();
        $agentInspectDelegationBatch->deadlineAt = $delegationBatch->deadlineAt ?? null;
        $agentInspectDelegationBatch->settledAt = $delegationBatch->settledAt ?? null;
        $agentInspectDelegationBatch->foldedAt = $delegationBatch->foldedAt ?? null;
        return $agentInspectDelegationBatch;
    }
}
