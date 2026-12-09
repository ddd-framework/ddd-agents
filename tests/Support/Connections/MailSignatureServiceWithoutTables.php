<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Services\Connections\AgentConnectionMailSignatureService;

/** The signature service of a database without the two signature tables (a deploy before the DDL) */
class MailSignatureServiceWithoutTables extends AgentConnectionMailSignatureService
{
    protected function findMissingSignatureTablesReason(): ?string
    {
        return 'table AgentConnectionMailSignatures is missing';
    }
}
