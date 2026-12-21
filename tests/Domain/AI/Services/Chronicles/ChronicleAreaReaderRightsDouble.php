<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Chronicles;

use DDD\Domain\AI\Services\Conversations\Rights\AgentAccountRightsService;
use DDD\Domain\Common\Entities\Accounts\Account;

/** Account rights of a test: the account reads exactly the named chronicle areas. */
class ChronicleAreaReaderRightsDouble extends AgentAccountRightsService
{
    /**
     * @param string[] $readableAreaNames
     */
    public function __construct(public array $readableAreaNames)
    {
    }

    public function isAccountReaderOfChronicleArea(Account $account, string $area): bool
    {
        return in_array($area, $this->readableAreaNames, true);
    }
}
