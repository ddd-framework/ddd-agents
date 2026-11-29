<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\Base\Entities\ValueObject;

/**
 * Whose conversations an admin figure counts: the ONE population the control panel statistics, the list of spaces, the
 * budget meters, the quality reads and the inspection share, so that two screens asked for the same period answer
 * with the same conversations.
 *
 * By default a figure counts the conversations of the environment of the process and leaves out evaluation runs
 * ({@see \DDD\Domain\AI\Entities\Conversations\Messages\RunSettings::$evalRun}). Both are read on the ROOT of a
 * conversation's tree: a sub-agent's conversation carries no evaluation mark of its own, and it belongs to the
 * population exactly when its root does.
 *
 * @phpstan-consistent-constructor
 */
class AgentConversationPopulation extends ValueObject
{
    /** @var string The name of the statement parameter the environment is bound under */
    public const string ENVIRONMENT_PARAMETER_NAME = 'environment';

    /** @var string|null Only the conversations of this environment; null = every environment */
    public ?string $environment = null;

    /** @var bool Whether evaluation runs count */
    public bool $includesEvalRuns = false;

    /**
     * The population of the environment of the process.
     *
     * @param bool $includesEvalRuns
     * @return static
     */
    public static function ofCurrentEnvironment(bool $includesEvalRuns = false): static
    {
        return static::of(AIConversationsService::currentEnvironment(), $includesEvalRuns);
    }

    /**
     * A population.
     *
     * @param string|null $environment null = every environment
     * @param bool $includesEvalRuns
     * @return static
     */
    public static function of(?string $environment, bool $includesEvalRuns = false): static
    {
        $agentConversationPopulation = new static();
        $agentConversationPopulation->environment = $environment !== null && trim($environment) !== '' ? trim($environment) : null;
        $agentConversationPopulation->includesEvalRuns = $includesEvalRuns;
        return $agentConversationPopulation;
    }

    /**
     * Every conversation: every environment, evaluation runs included.
     *
     * @return static
     */
    public static function everyConversation(): static
    {
        return static::of(null, true);
    }

    /** @return bool Whether the population leaves any conversation out */
    public function isRestricted(): bool
    {
        return $this->environment !== null || !$this->includesEvalRuns;
    }

    /**
     * The condition that keeps a conversation row to the population, read on that row (alias of the conversations
     * table, written in backticks by the statement). `1 = 1` for a population without a restriction.
     *
     * Both marks are plain columns (`evalRun`, `environment`; the environment falls back to its JSON stamp for a row
     * the backfill has not reached), so the condition is a plain conjunction an index can enter through `evalRun`. Binds {@see self::ENVIRONMENT_PARAMETER_NAME} when an environment is set
     * ({@see self::getSqlParameters()}).
     *
     * @param string $conversationAlias the alias of the row the marks are read on: the root of a tree for a figure
     *                                  that counts whole trees
     * @return string
     */
    public function buildConversationConditionSql(string $conversationAlias): string
    {
        $notAnEvalRunSql = $this->includesEvalRuns ? null : DBAIConversations::buildNotAnEvalRunPredicate($conversationAlias);
        $environmentSql = $this->environment === null ? null : DBAIConversations::buildEnvironmentPredicate($conversationAlias, $this->environment);
        if ($notAnEvalRunSql === null && $environmentSql === null) {
            return '1 = 1';
        }
        if ($notAnEvalRunSql === null) {
            return (string)$environmentSql;
        }
        if ($environmentSql === null) {
            return $notAnEvalRunSql;
        }
        return "({$notAnEvalRunSql} AND ({$environmentSql}))";
    }

    /**
     * The values {@see self::buildConversationConditionSql()} binds.
     *
     * @return array<string, string>
     */
    public function getSqlParameters(): array
    {
        return $this->environment === null ? [] : [static::ENVIRONMENT_PARAMETER_NAME => $this->environment];
    }

    /** @return string The part of a cache key that tells two populations apart */
    public function buildCacheKeyPart(): string
    {
        return ($this->environment ?? '*') . ($this->includesEvalRuns ? '+eval' : '');
    }
}
