<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\LoopExits;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentReply;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\Agent\Turns\AgentTransientMessageIds;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Models\AIModel;
use DDD\Domain\AI\Services\Conversations\AIConversationAgentService;

/**
 * The REAL agent loop of the package, entered the way a worker invocation enters it: only the edges around it
 * (the model call, the tool execution, the row writes, the claims) are the container doubles of the test.
 */
class LoopExitAgentServiceDouble extends AIConversationAgentService
{
    /** @var float|null The worst case of the next step the loop reads at every step head (null = no estimate, as without a priced call) */
    public ?float $worstCaseStepCostInUsd = null;

    /** @var AIModel|null The priced model of the package's own estimate; with it (and no fixed estimate above) the loop runs the real estimate */
    public ?AIModel $stepCostEstimateModel = null;

    /** @var int|null The current time of the estimate, Unix seconds (null = now) */
    public ?int $stepCostEstimateNowUnixSeconds = null;

    /** @var bool|null Whether a picture step cut is due on the next call (null = the package's answer over the rows) */
    public ?bool $pictureStepCutDue = null;

    public function __construct()
    {
        // The parent service is container-managed and holds no constructor state.
    }

    public function runLoop(AIConversation $conversation, ?string $runToken, bool $asyncDelegations): AgentReply
    {
        return $this->runConversationLoop(
            AgentRun::forTurnEntry(),
            $conversation,
            true,
            AgentTransientMessageIds::startingAt($conversation->messages->getHighestMessageId()),
            null,
            null,
            false,
            $asyncDelegations,
            $runToken
        );
    }

    protected function findWorstCaseCostOfNextStepInUsd(AIConversation $conversation, ?string $modelNameOverride): ?float
    {
        if ($this->worstCaseStepCostInUsd !== null || $this->stepCostEstimateModel === null) {
            return $this->worstCaseStepCostInUsd;
        }
        return parent::findWorstCaseCostOfNextStepInUsd($conversation, $modelNameOverride);
    }

    protected function findAIModelForStepCostEstimate(string $modelName): ?AIModel
    {
        return $this->stepCostEstimateModel;
    }

    protected function findCurrentUnixSecondsForStepCostEstimate(): int
    {
        return $this->stepCostEstimateNowUnixSeconds ?? parent::findCurrentUnixSecondsForStepCostEstimate();
    }

    protected function isPictureStepCutDueOnNextCall(AIConversation $conversation): bool
    {
        return $this->pictureStepCutDue ?? parent::isPictureStepCutDueOnNextCall($conversation);
    }
}
