<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Evals\Runs;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * Why a run of an estimate cannot start here: a code a client branches on and the sentence it shows.
 *
 * @phpstan-consistent-constructor
 */
class AgentEvalRunEstimateBlocker extends ValueObject
{
    /** @var string The code: `nothing_to_run`, `usage_log_off`, `eval_run_schema_missing`, `unknown_model`, … */
    public string $code = '';

    /** @var string The sentence a person reads */
    public string $message = '';

    public static function withCodeAndMessage(string $code, string $message): static
    {
        $agentEvalRunEstimateBlocker = new static();
        $agentEvalRunEstimateBlocker->code = $code;
        $agentEvalRunEstimateBlocker->message = $message;
        return $agentEvalRunEstimateBlocker;
    }

    /** Content-keyed by its code: a reason is named once. */
    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->code);
    }
}
