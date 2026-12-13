<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\Agent\OptimisationGoals;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The goals one conversation is optimised for, the first the most important ({@see AgentOptimisationGoal}): e.g.
 * SPEED, then COST. Empty = no goal (today's behaviour: no fact for the model, no default chosen by a goal).
 *
 * @phpstan-consistent-constructor
 */
class AgentOptimisationGoals extends ValueObject
{
    /** The prefix of the fact line the model reads each call. */
    public const string FACT_LINE_PREFIX = '[SIGNAL:optimisation-goal] Optimise this conversation for: ';

    /** @var string[] the goals in the order of priority, each once */
    public array $goals = [];

    /** The goals of a list as written: unknown and repeated values are left out, the order is kept. */
    public static function fromList(mixed $goalNames): static
    {
        $agentOptimisationGoals = new static();
        foreach (is_array($goalNames) ? $goalNames : [] as $goalName) {
            $normalizedGoalName = AgentOptimisationGoal::normalizeGoalName($goalName);
            if ($normalizedGoalName !== null && !in_array($normalizedGoalName, $agentOptimisationGoals->goals, true)) {
                $agentOptimisationGoals->goals[] = $normalizedGoalName;
            }
        }
        return $agentOptimisationGoals;
    }

    /** @return string[] the values of a list that are no goal (for a 400 that names them) */
    public static function findUnknownGoalNames(array $goalNames): array
    {
        $unknownGoalNames = [];
        foreach ($goalNames as $goalName) {
            if (AgentOptimisationGoal::normalizeGoalName($goalName) === null) {
                $unknownGoalNames[] = is_scalar($goalName) ? (string)$goalName : gettype($goalName);
            }
        }
        return $unknownGoalNames;
    }

    public function isEmpty(): bool
    {
        return $this->goals === [];
    }

    /** "speed, then cost" — the goals in words, the first the most important; '' without goals. */
    public function describeInWords(): string
    {
        return implode(', then ', array_map('strtolower', $this->goals));
    }

    /** The fact line for the model ("… Optimise this conversation for: speed, then cost."); null without goals. */
    public function buildFactLine(): ?string
    {
        return $this->isEmpty() ? null : self::FACT_LINE_PREFIX . $this->describeInWords() . '.';
    }

    /**
     * The value a settings map (goal => value) names for the most important goal it covers; null when it covers none.
     *
     * @param array<string, mixed> $valuesByGoal
     */
    public function pickValueFromGoalMap(array $valuesByGoal): mixed
    {
        foreach ($this->goals as $goal) {
            if (array_key_exists($goal, $valuesByGoal) && $valuesByGoal[$goal] !== null) {
                return $valuesByGoal[$goal];
            }
        }
        return null;
    }
}
