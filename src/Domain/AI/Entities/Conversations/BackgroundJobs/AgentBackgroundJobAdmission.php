<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\BackgroundJobs;

use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Validation\Constraints\Choice;

/**
 * Whether a call may start a background job or be detached into one
 * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService::decideAdmission()}). A
 * refusal carries its reason (checked in the order of {@see self::REFUSAL_REASONS}) and the text the caller answers with.
 *
 * @phpstan-consistent-constructor
 */
class AgentBackgroundJobAdmission extends ValueObject
{
    /** @var string No stored conversation: no provenance, a direct call without the agent, the evaluation harness, no id */
    public const string REFUSAL_REASON_NO_STORED_CONVERSATION = 'NO_STORED_CONVERSATION';

    /** @var string A scheduled run that started `AI.backgroundJobs.scheduledRun.maxJobsPerRun` jobs already */
    public const string REFUSAL_REASON_SCHEDULE_RUN = 'SCHEDULE_RUN';

    /** @var string Detaching inside a sub-agent (an explicit start is admitted and belongs to the root) */
    public const string REFUSAL_REASON_DELEGATION_CHILD = 'DELEGATION_CHILD';

    /** @var string Detaching on a synchronous drive: no run token in this process (an explicit start is admitted) */
    public const string REFUSAL_REASON_SYNCHRONOUS_DRIVE = 'SYNCHRONOUS_DRIVE';

    /** @var string No provider for the kind */
    public const string REFUSAL_REASON_PROVIDER_MISSING = 'PROVIDER_MISSING';

    /** @var string The root holds `AI.backgroundJobs.maxUnreportedJobsPerConversation` unreported jobs already */
    public const string REFUSAL_REASON_TOO_MANY_JOBS = 'TOO_MANY_JOBS';

    /**
     * @var string The root started `AI.backgroundJobs.maxJobsPerOwnerTurn` jobs (every kind, wake-ups included) since the
     * owner's newest message: a chain of job ends has no other bound in an interactive conversation
     */
    public const string REFUSAL_REASON_OWNER_TURN_JOBS = 'OWNER_TURN_JOBS';

    /** @var string[] Every refusal reason, in the order they are checked */
    public const array REFUSAL_REASONS = [
        self::REFUSAL_REASON_NO_STORED_CONVERSATION,
        self::REFUSAL_REASON_SCHEDULE_RUN,
        self::REFUSAL_REASON_OWNER_TURN_JOBS,
        self::REFUSAL_REASON_DELEGATION_CHILD,
        self::REFUSAL_REASON_SYNCHRONOUS_DRIVE,
        self::REFUSAL_REASON_PROVIDER_MISSING,
        self::REFUSAL_REASON_TOO_MANY_JOBS,
    ];

    /**
     * @var string[] The refusals of a limit the conversation reached: the caller runs nothing in the background in any
     *     other way either (a plain runner job would start the work without a notification and around the limit)
     */
    public const array LIMIT_REFUSAL_REASONS = [
        self::REFUSAL_REASON_SCHEDULE_RUN,
        self::REFUSAL_REASON_OWNER_TURN_JOBS,
        self::REFUSAL_REASON_TOO_MANY_JOBS,
    ];

    public bool $isAdmitted = false;

    /** @var string|null {@see self::REFUSAL_REASONS}; null when admitted */
    #[Choice(choices: self::REFUSAL_REASONS)]
    public ?string $refusalReason = null;

    /** @var string|null What the caller answers with; null when admitted */
    public ?string $refusalText = null;

    /** Whether a limit of the conversation refused it ({@see self::LIMIT_REFUSAL_REASONS}). */
    public function isRefusedByALimit(): bool
    {
        return !$this->isAdmitted && in_array($this->refusalReason, self::LIMIT_REFUSAL_REASONS, true);
    }

    public static function admitted(): static
    {
        $agentBackgroundJobAdmission = new static();
        $agentBackgroundJobAdmission->isAdmitted = true;
        return $agentBackgroundJobAdmission;
    }

    /**
     * @param string $refusalReason One of {@see self::REFUSAL_REASONS}
     * @param string $refusalText What the caller answers with
     */
    public static function refused(string $refusalReason, string $refusalText): static
    {
        $agentBackgroundJobAdmission = new static();
        $agentBackgroundJobAdmission->isAdmitted = false;
        $agentBackgroundJobAdmission->refusalReason = $refusalReason;
        $agentBackgroundJobAdmission->refusalText = $refusalText;
        return $agentBackgroundJobAdmission;
    }
}
