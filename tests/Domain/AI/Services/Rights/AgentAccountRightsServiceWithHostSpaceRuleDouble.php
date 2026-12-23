<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Rights;

use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineQueryBuilder;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Services\AuthService;

/**
 * An application's rights service whose space read rule and per-table predicates a test chooses: the space rule of the
 * repository as it is, a rule that adds the owner condition but returns false, or a rule that adds nothing; the readers
 * of every space and of every memory narrowed apart from the readers of every row.
 */
class AgentAccountRightsServiceWithHostSpaceRuleDouble extends AgentAccountRightsServiceWithChosenReadersOfAllRowsDouble
{
    public const string SPACE_RULE_OF_REPOSITORY = 'repository';

    public const string SPACE_RULE_CONDITIONS_RETURNING_FALSE = 'conditionsReturningFalse';

    public const string SPACE_RULE_WITHOUT_CONDITION = 'withoutCondition';

    public string $agentSpaceRule = self::SPACE_RULE_OF_REPOSITORY;

    /** @var int[]|null The accounts that read every space; null = the readers of every row */
    public ?array $readerOfAllAgentSpacesAccountIds = null;

    /** @var int[]|null The accounts that read every memory; null = the readers of every row */
    public ?array $readerOfAllAgentMemoriesAccountIds = null;

    public function isAccountReaderOfAllAgentSpaces(Account $account): bool
    {
        if ($this->readerOfAllAgentSpacesAccountIds === null) {
            return parent::isAccountReaderOfAllAgentSpaces($account);
        }
        return in_array((int)($account->id ?? 0), $this->readerOfAllAgentSpacesAccountIds, true);
    }

    public function isAccountReaderOfAllAgentMemories(Account $account): bool
    {
        if ($this->readerOfAllAgentMemoriesAccountIds === null) {
            return parent::isAccountReaderOfAllAgentMemories($account);
        }
        return in_array((int)($account->id ?? 0), $this->readerOfAllAgentMemoriesAccountIds, true);
    }

    protected function applyReadRightsOfAgentSpaceRepository(DoctrineQueryBuilder &$agentSpaceQueryBuilder): bool
    {
        if ($this->agentSpaceRule === self::SPACE_RULE_WITHOUT_CONDITION) {
            return false;
        }
        if ($this->agentSpaceRule === self::SPACE_RULE_CONDITIONS_RETURNING_FALSE) {
            $alias = AgentSpace::getRepoClassInstance()::getBaseModelAlias();
            $agentSpaceQueryBuilder->andWhere("$alias.accountId = :hostSpaceRuleAccountId")
                ->setParameter('hostSpaceRuleAccountId', (int)(AuthService::instance()->getAccount()?->id ?? 0));
            return false;
        }
        return parent::applyReadRightsOfAgentSpaceRepository($agentSpaceQueryBuilder);
    }
}
