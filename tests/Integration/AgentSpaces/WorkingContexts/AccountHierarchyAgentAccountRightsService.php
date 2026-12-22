<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\AgentSpaces\WorkingContexts;

use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Tests\Agents\Domain\AI\Services\Rights\AgentAccountRightsServiceWithChosenReadersOfAllRowsDouble;

/**
 * An application whose read rule is wider than the owner rule: an account reads the rows of every account of its
 * group (a team lead reads the team's conversations). The personal conversations of others must stay out anyway.
 */
class AccountHierarchyAgentAccountRightsService extends AgentAccountRightsServiceWithChosenReadersOfAllRowsDouble
{
    /** @var int[] The accounts of one group: each reads the rows of all of them */
    public array $groupAccountIds = [];

    protected function applyNonAdminAccountCondition(DoctrineQueryBuilder &$queryBuilder, Account $authAccount, string $accountIdExpression): void
    {
        if (!in_array((int)$authAccount->id, $this->groupAccountIds, true)) {
            parent::applyNonAdminAccountCondition($queryBuilder, $authAccount, $accountIdExpression);
            return;
        }
        $queryBuilder->andWhere("$accountIdExpression IN (:rights_group_account_ids)")
            ->setParameter('rights_group_account_ids', $this->groupAccountIds);
    }
}
