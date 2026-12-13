<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals;

use DDD\Domain\AI\Entities\Models\Selection\ModelObjective;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * The goals a conversation can be optimised for. A conversation carries one or more of them in the order of priority
 * ({@see AgentOptimisationGoals}); they steer the delegation tier, the reasoning effort, how much the agent checks, the
 * picture quality and how much starts at once.
 *
 * @phpstan-consistent-constructor
 */
class AgentOptimisationGoal extends ValueObject
{
    /** Spend as little as the work allows. */
    public const string COST = 'COST';

    /** The best result, at the price and time it takes. */
    public const string QUALITY = 'QUALITY';

    /** The result as soon as possible. */
    public const string SPEED = 'SPEED';

    /**
     * @var string[] The objective of model selection of ddd-ai each goal stands for (`ModelObjective`): one vocabulary,
     *      QUALITY is its CAPABILITY. A goal written as an objective is read as its goal.
     */
    public const array MODEL_OBJECTIVE_BY_GOAL = [self::COST => ModelObjective::COST, self::QUALITY => ModelObjective::CAPABILITY, self::SPEED => ModelObjective::SPEED];

    /** @var string[] every goal */
    public const array GOALS = [self::COST, self::QUALITY, self::SPEED];

    /** The goal as written (trimmed, upper case); null for a blank, non-string or unknown value. */
    public static function normalizeGoalName(mixed $goalName): ?string
    {
        if (!is_string($goalName) || trim($goalName) === '') {
            return null;
        }
        $normalizedGoalName = strtoupper(trim($goalName));
        $goalOfObjective = array_search($normalizedGoalName, self::MODEL_OBJECTIVE_BY_GOAL, true);
        $normalizedGoalName = is_string($goalOfObjective) ? $goalOfObjective : $normalizedGoalName;
        return in_array($normalizedGoalName, self::GOALS, true) ? $normalizedGoalName : null;
    }
}
