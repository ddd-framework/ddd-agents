<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Conversations;

use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobAdmission;
use RuntimeException;

/**
 * A background job was not started: its admission was refused
 * ({@see \DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService::startJob()}). Carries the
 * admission; the provider answers its call with {@see AgentBackgroundJobAdmission::$refusalText} (or runs the call as
 * before, where the provider has a foreground way). A plain RuntimeException: a refusal is no HTTP error.
 */
class AgentBackgroundJobRefusedException extends RuntimeException
{
    public function __construct(public readonly AgentBackgroundJobAdmission $agentBackgroundJobAdmission)
    {
        parent::__construct((string)($agentBackgroundJobAdmission->refusalText ?? $agentBackgroundJobAdmission->refusalReason ?? 'The background job was refused.'));
    }
}
