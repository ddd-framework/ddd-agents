<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Exceptions\Evals;

use InvalidArgumentException;

/**
 * A cost setting of an evaluation run that is no number: `--max-cost`, `AI.evalSuite.maxCostInUSD` or
 * `AI.evalSuite.unmeasuredCaseCostInUSD` holding a word (`none`, `off`), a flag (`true`), a decimal comma (`2,5`) or a
 * unit (`10$`, `20USD`). Refused instead of read as "no limit": a typo must never lift the limit.
 *
 * Thrown by {@see \DDD\Domain\AI\Services\Eval\AgentEvalRunCostsService::resolveMaxCostInUSD()}; the evaluation commands
 * answer it with their invalid-input exit code before anything runs.
 */
class AgentEvalInvalidCostSettingException extends InvalidArgumentException
{
}
