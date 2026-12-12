<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Evals;

use DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReason;
use RuntimeException;

/**
 * A preparation step of an evaluation case (`restore.setup`) answered an error, or did not answer what the case names
 * as its premise, so the state the case is about does not exist: the record to change was not created, the setting to
 * switch was not put to its start value. The agent is not run — what it does without that state says nothing about
 * the case — and the case counts as not applicable, neither a pass nor a fail
 * ({@see \DDD\Domain\AI\Entities\Evals\AgentEvalNotApplicableReason::buildPreconditionNotEstablishedReason()}).
 *
 * The case's drift check ({@see \DDD\Domain\AI\Entities\Evals\AgentEvalDriftCheck}) throws it too, built by
 * {@see forSourceDrift()}: the outside source the gold describes changed, the reason is
 * {@see AgentEvalNotApplicableReason::REASON_SOURCE_DRIFTED}; the write gate of the runner throws it built by
 * {@see forWriteCasesNotAllowed()} ({@see AgentEvalNotApplicableReason::REASON_WRITE_CASES_NOT_ALLOWED}). A caller turns
 * each into a not-applicable (or skipped) case with {@see buildNotApplicableReason()}.
 *
 * The module throws this class itself (never a subclass), so a caller that turns it into a not-applicable case catches
 * this class.
 */
class AgentEvalPreconditionNotEstablishedException extends RuntimeException
{
    /** @var bool Whether the source of the case's gold drifted (else a preparation step failed) */
    protected bool $isSourceDrift = false;

    /**
     * The source the case's gold was measured on changed: the case is skipped for drift.
     *
     * @param string $detail what changed, as the operator reads it
     */
    public static function forSourceDrift(string $detail): static
    {
        $exception = new static(AgentEvalNotApplicableReason::SOURCE_DRIFTED_PREFIX . $detail);
        $exception->isSourceDrift = true;
        return $exception;
    }

    /** @var bool Whether the case writes and write cases are not allowed in this environment */
    protected bool $isWriteCasesNotAllowed = false;

    /**
     * The case writes and write cases are not allowed here (the setting is off for the stage, or the host refused):
     * the case is skipped before anything of it touches the agent space.
     *
     * @param string $detail why, as the operator reads it
     */
    public static function forWriteCasesNotAllowed(string $detail): static
    {
        $exception = new static(AgentEvalNotApplicableReason::WRITE_CASES_NOT_ALLOWED_PREFIX . $detail);
        $exception->isWriteCasesNotAllowed = true;
        return $exception;
    }

    /** Whether the case is skipped because its source drifted. */
    public function isSourceDrift(): bool
    {
        return $this->isSourceDrift;
    }

    /** Whether the case is skipped because write cases are not allowed here. */
    public function isWriteCasesNotAllowed(): bool
    {
        return $this->isWriteCasesNotAllowed;
    }

    /** The not-applicable reason of the case: drift, write cases not allowed, or a precondition that was not established. */
    public function buildNotApplicableReason(): AgentEvalNotApplicableReason
    {
        return match (true) {
            $this->isSourceDrift => AgentEvalNotApplicableReason::buildSourceDriftedReason($this->getMessage()),
            $this->isWriteCasesNotAllowed => AgentEvalNotApplicableReason::buildWriteCasesNotAllowedReason($this->getMessage()),
            default => AgentEvalNotApplicableReason::buildPreconditionNotEstablishedReason($this->getMessage()),
        };
    }
}
