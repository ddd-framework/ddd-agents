<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Eval;

use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Infrastructure\Exceptions\NotFoundException;
use Throwable;

/**
 * The step service with its steps in memory: a click is recorded with its arguments and leaves the step EXECUTED or
 * DISCARDED, or is refused with the test's exception.
 */
class AgentStepConfirmationsServiceRecordingClicksDouble extends AgentStepConfirmationsService
{
    /** @var array<int, AgentStepConfirmation> The stored steps by id */
    public array $stepsById = [];

    /** @var array<int, array{string, int, string, int, bool}> Each click: action, step, hash, account, resumes */
    public array $clicks = [];

    /** @var array<int, string|null> The list hash each run click sent, in click order */
    public array $bundleHashesOfRuns = [];

    /** @var array<int, int[]> The bundle members of a head by the head's id (each a step of {@see $stepsById}) */
    public array $bundleMemberIdsByHeadId = [];

    /** @var Throwable|null Thrown by the next click when set */
    public ?Throwable $refusal = null;

    public function requireStepOfOwner(int $aiConversationId, int $stepConfirmationId, int $accountId): AgentStepConfirmation
    {
        return $this->stepsById[$stepConfirmationId] ?? throw new NotFoundException('step #' . $stepConfirmationId . ' not found');
    }

    public function findIgnoringRights(int $stepConfirmationId): ?AgentStepConfirmation
    {
        return $this->stepsById[$stepConfirmationId] ?? null;
    }

    public function findStepsOfBundle(AgentStepConfirmation $agentStepConfirmation): AgentStepConfirmations
    {
        $bundleSteps = AgentStepConfirmations::newInstance();
        $bundleSteps->add($agentStepConfirmation);
        foreach ($this->bundleMemberIdsByHeadId[(int)$agentStepConfirmation->id] ?? [] as $memberId) {
            $memberStep = $this->stepsById[$memberId];
            $bundleSteps->add($memberStep);
        }
        return $bundleSteps;
    }

    public function execute(int $aiConversationId, int $stepConfirmationId, string $contentHash, int $clickingAccountId, bool $resumesConversation = true, ?string $bundleHash = null): AgentStepConfirmation
    {
        if ($this->refusal !== null) {
            throw $this->refusal;
        }
        $this->clicks[] = ['execute', $stepConfirmationId, $contentHash, $clickingAccountId, $resumesConversation];
        $this->bundleHashesOfRuns[] = $bundleHash;
        $this->stepsById[$stepConfirmationId]->status = AgentStepConfirmation::STATUS_EXECUTED;
        return $this->stepsById[$stepConfirmationId];
    }

    public function discard(int $aiConversationId, int $stepConfirmationId, int $clickingAccountId, bool $resumesConversation = true): AgentStepConfirmation
    {
        if ($this->refusal !== null) {
            throw $this->refusal;
        }
        $this->clicks[] = ['discard', $stepConfirmationId, '', $clickingAccountId, $resumesConversation];
        $this->stepsById[$stepConfirmationId]->status = AgentStepConfirmation::STATUS_DISCARDED;
        return $this->stepsById[$stepConfirmationId];
    }
}
