<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Evals;

use DDD\Domain\AI\Entities\Evals\Runs\AgentEvalRunEstimate;
use DDD\Infrastructure\Exceptions\BadRequestException;
use Symfony\Component\HttpFoundation\Response;

/**
 * An eval run that cannot start (422): `refusalCode` names why for a client to branch on, the message is the sentence
 * it shows ({@see \DDD\Domain\AI\Exceptions\Evals\AgentEvalRunRefusalTexts}). A refusal that comes from the estimate
 * (`cap_below_estimate`, `estimate_changed`, `nothing_to_run`, a blocker) carries the fresh estimate.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalRunStartRefusedException extends BadRequestException
{
    public const string CODE_SCHEMA_MISSING = 'eval_run_schema_missing';
    public const string CODE_USAGE_LOG_OFF = 'usage_log_off';
    public const string CODE_CAP_MISSING = 'cap_missing';
    public const string CODE_CAP_BELOW_ESTIMATE = 'cap_below_estimate';
    public const string CODE_ESTIMATE_CHANGED = 'estimate_changed';
    /** The cap is above the highest cap allowed on this stage ({@see \DDD\Domain\AI\Services\Eval\AgentEvalRunEstimateService::getAdminStartMaxCapInUSD()}) */
    public const string CODE_CAP_ABOVE_MAXIMUM = 'cap_above_maximum';
    /** The amount a cap must cover is above the highest cap allowed: an estimate blocker, no cap can start the selection */
    public const string CODE_ESTIMATE_ABOVE_MAXIMUM_CAP = 'estimate_above_maximum_cap';
    public const string CODE_NOTHING_TO_RUN = 'nothing_to_run';
    public const string CODE_UNKNOWN_SUITE = 'unknown_suite';
    public const string CODE_UNKNOWN_MODEL = 'unknown_model';

    protected static int $defaultCode = Response::HTTP_UNPROCESSABLE_ENTITY;

    /** @var string Why the run cannot start (one of the `CODE_*` constants, or an estimate blocker's code) */
    public string $refusalCode = '';

    /** @var AgentEvalRunEstimate|null The fresh estimate of the selection, when the refusal comes from it */
    public ?AgentEvalRunEstimate $estimate = null;

    public static function withCode(string $refusalCode, string $message, ?AgentEvalRunEstimate $agentEvalRunEstimate = null): static
    {
        $agentEvalRunStartRefusedException = new static($message);
        $agentEvalRunStartRefusedException->refusalCode = $refusalCode;
        $agentEvalRunStartRefusedException->estimate = $agentEvalRunEstimate;
        return $agentEvalRunStartRefusedException;
    }
}
