<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\Conversations\ControlPanel;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * The FROM and WHERE of a spend read of the budget meters, with the statement parameters they bind.
 *
 * @phpstan-consistent-constructor
 */
class AgentBudgetSpendSql extends ValueObject
{
    /** @var string The SQL from ` FROM` up to the end of the WHERE */
    public string $sql = '';

    /** @var array<string, string|int> The parameters the SQL binds (the period and the conversations it counts) */
    public array $parameters = [];
}
