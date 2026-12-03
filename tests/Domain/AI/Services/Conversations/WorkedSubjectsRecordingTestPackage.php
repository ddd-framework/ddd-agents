<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolEffect;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolWorksOnSubject;

/** @internal the declarations the test calls run with */
class WorkedSubjectsRecordingTestPackage
{
    #[MCPToolEffect(MCPToolEffect::WRITE)]
    #[MCPToolWorksOnSubject(WorkedSubjectsTestCase::class, argument: 'caseIds')]
    #[MCPToolWorksOnSubject(WorkedSubjectsTestCustomer::class, argument: 'customerId')]
    public function replyToCases(): void
    {
    }

    #[MCPToolEffect(MCPToolEffect::READ)]
    #[MCPToolWorksOnSubject(WorkedSubjectsTestCase::class, argument: 'caseIds')]
    public function listCases(): void
    {
    }

    #[MCPToolEffect(MCPToolEffect::WRITE)]
    #[MCPToolWorksOnSubject(WorkedSubjectsTestOrder::class, argument: 'orderId')]
    public function moveOrder(): void
    {
    }

    #[MCPToolEffect(MCPToolEffect::DELETE)]
    #[MCPToolWorksOnSubject(WorkedSubjectsTestOrder::class, argument: 'orderId')]
    public function cancelOrder(): void
    {
    }
}
