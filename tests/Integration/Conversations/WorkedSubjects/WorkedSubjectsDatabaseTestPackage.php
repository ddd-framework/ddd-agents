<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\WorkedSubjects;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolWorksOnSubject;
use DDD\Domain\Common\Entities\Accounts\Account;

/** @internal the declaration the calls run with */
class WorkedSubjectsDatabaseTestPackage
{
    #[MCPToolEffect(MCPToolEffect::WRITE)]
    #[MCPToolWorksOnSubject(Account::class, argument: 'customerId')]
    public function setCustomerNewsletter(): void
    {
    }
}
