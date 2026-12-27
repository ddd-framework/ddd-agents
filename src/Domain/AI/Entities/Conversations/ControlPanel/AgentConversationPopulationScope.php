<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\AI\Services\Conversations\Privacy\AIConversationContentCodecService;
use DDD\Domain\Base\Entities\ValueObject;
use DDD\Infrastructure\Base\DateTime\DateTime;

/**
 * The conversations of a population ({@see AgentConversationPopulation}) that were active in one window, resolved
 * once and handed to every aggregate of a read, so the marks of the population are read once per conversation and
 * not once per statement.
 *
 * An aggregate restricts its rows with {@see self::buildMembershipConditionSql()} and binds
 * {@see self::getSqlParameters()}. The scope is one of three forms, and the aggregate does not need to know which:
 * - no restriction (the population leaves nothing out): the condition is `1 = 1`;
 * - the ids of the members, written into the condition as a list of integers;
 * - for a window with more members than a list carries, the statement that selects them, as a sub-select.
 *
 * A scope is valid for every statement whose own period lies inside its window: it holds every conversation with a
 * row, an event or a start in the window.
 *
 * @phpstan-consistent-constructor
 */
class AgentConversationPopulationScope extends ValueObject
{
    /** @var AgentConversationPopulation The population the scope was resolved for */
    public AgentConversationPopulation $population;

    /** @var DateTime|null The start of the window; null on a scope without a restriction */
    public ?DateTime $windowFrom = null;

    /** @var DateTime|null The end of the window; null on a scope without a restriction */
    public ?DateTime $windowTo = null;

    /** @var int[]|null The ids of the member conversations (roots, sub-agents and supervisor conversations); null = not resolved to a list */
    public ?array $conversationIds = null;

    /** @var string|null The statement that selects the member ids, used while {@see self::$conversationIds} is null */
    public ?string $memberConversationIdsSql = null;

    /** @var array<string, mixed> The values {@see self::$memberConversationIdsSql} binds */
    public array $memberConversationIdsSqlParameters = [];

    /**
     * The scope of a population that leaves nothing out.
     *
     * @param AgentConversationPopulation|null $population
     * @return static
     */
    public static function unrestricted(?AgentConversationPopulation $population = null): static
    {
        $agentConversationPopulationScope = new static();
        $agentConversationPopulationScope->population = $population ?? AgentConversationPopulation::everyConversation();
        return $agentConversationPopulationScope;
    }

    /**
     * The scope of the resolved members of a window.
     *
     * @param AgentConversationPopulation $population
     * @param DateTime $windowFrom
     * @param DateTime $windowTo
     * @param int[] $conversationIds
     * @return static
     */
    public static function ofConversationIds(AgentConversationPopulation $population, DateTime $windowFrom, DateTime $windowTo, array $conversationIds): static
    {
        $agentConversationPopulationScope = new static();
        $agentConversationPopulationScope->population = $population;
        $agentConversationPopulationScope->windowFrom = $windowFrom;
        $agentConversationPopulationScope->windowTo = $windowTo;
        $agentConversationPopulationScope->conversationIds = array_values(array_unique(array_map('intval', $conversationIds)));
        return $agentConversationPopulationScope;
    }

    /**
     * The scope of a window whose members are selected inside each statement.
     *
     * @param AgentConversationPopulation $population
     * @param DateTime $windowFrom
     * @param DateTime $windowTo
     * @param string $memberConversationIdsSql a statement with one column: the id of a member
     * @param array<string, mixed> $memberConversationIdsSqlParameters
     * @return static
     */
    public static function ofMemberConversationIdsSql(
        AgentConversationPopulation $population,
        DateTime $windowFrom,
        DateTime $windowTo,
        string $memberConversationIdsSql,
        array $memberConversationIdsSqlParameters
    ): static {
        $agentConversationPopulationScope = new static();
        $agentConversationPopulationScope->population = $population;
        $agentConversationPopulationScope->windowFrom = $windowFrom;
        $agentConversationPopulationScope->windowTo = $windowTo;
        $agentConversationPopulationScope->memberConversationIdsSql = $memberConversationIdsSql;
        $agentConversationPopulationScope->memberConversationIdsSqlParameters = $memberConversationIdsSqlParameters;
        return $agentConversationPopulationScope;
    }

    /** @return bool Whether the scope leaves no conversation out */
    public function isUnrestricted(): bool
    {
        return $this->conversationIds === null && $this->memberConversationIdsSql === null;
    }

    /** @return bool Whether the scope is resolved and holds no conversation: an aggregate over it answers nothing */
    public function isEmpty(): bool
    {
        return $this->conversationIds === [];
    }

    /**
     * Whether a period lies inside the window the scope was resolved for.
     *
     * @param DateTime $from
     * @param DateTime $to
     * @return bool
     */
    public function coversPeriod(DateTime $from, DateTime $to): bool
    {
        if ($this->isUnrestricted()) {
            return true;
        }
        return $this->windowFrom !== null && $this->windowTo !== null && $from >= $this->windowFrom && $to <= $this->windowTo;
    }

    /**
     * The condition that keeps the rows of a statement to the members of the scope.
     *
     * @param string $conversationIdColumnSql the column that holds the id of a row's conversation, as the statement
     *                                        writes it (`` `message`.`aiConversationId` ``, `` `conversation`.`id` ``)
     * @param bool $excludesPrivateConversations true for a report that shows texts of its rows (quality findings):
     *                                           a private conversation is no member of it; counts, costs and usage keep
     *                                           every conversation
     * @return string
     */
    public function buildMembershipConditionSql(string $conversationIdColumnSql, bool $excludesPrivateConversations = false): string
    {
        $notPrivateConditionSql = $excludesPrivateConversations
            ? AIConversationContentCodecService::buildConversationIsNotContentPrivateSqlPredicate($conversationIdColumnSql)
            : null;
        if ($this->isUnrestricted()) {
            return $notPrivateConditionSql ?? '1 = 1';
        }
        if ($this->conversationIds !== null) {
            // integers only (see ofConversationIds): written into the statement, so a long list needs no placeholders
            if ($this->conversationIds === []) {
                return '1 = 0';
            }
            $memberConditionSql = "{$conversationIdColumnSql} IN (" . implode(',', $this->conversationIds) . ')';
        } else {
            $memberConditionSql = "{$conversationIdColumnSql} IN ({$this->memberConversationIdsSql})";
        }
        return $notPrivateConditionSql !== null ? "{$memberConditionSql} AND {$notPrivateConditionSql}" : $memberConditionSql;
    }

    /**
     * The values {@see self::buildMembershipConditionSql()} binds: none for a list of ids.
     *
     * @return array<string, mixed>
     */
    public function getSqlParameters(): array
    {
        return $this->conversationIds === null && $this->memberConversationIdsSql !== null ? $this->memberConversationIdsSqlParameters : [];
    }
}
