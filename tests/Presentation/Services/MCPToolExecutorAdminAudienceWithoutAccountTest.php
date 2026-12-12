<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Services;

use DDD\Infrastructure\Services\AuthService;
use DDD\Presentation\Mcp\Dtos\MCPToolResponse;
use DDD\Presentation\Mcp\Services\MCPToolExecutorService;
use DDD\Tests\Agents\Presentation\Services\Probes\ProbeAdminAudienceMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;
use ErrorException;

/**
 * A tool of the admin audience called without a signed-in account is refused by the admin gate, cleanly: the usage
 * envelope of the call is opened without an account instead of reading the id of a missing account (which logged
 * "Attempt to read property id on null" on every such call).
 */
class MCPToolExecutorAdminAudienceWithoutAccountTest extends UnitTestCase
{
    public function testACallWithoutAnAccountIsRefusedByTheAdminGateWithoutAWarning(): void
    {
        $authService = AuthService::instance();
        $previousAccount = $authService->getAccount();
        $noAccount = null;
        $authService->setAccount($noAccount);
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            throw new ErrorException($message, 0, $severity, $file, $line);
        });
        try {
            $response = (new MCPToolExecutorService())->callTool('probeListAccountsOfThePlatform', [], [ProbeAdminAudienceMCPPackage::class]);
        } finally {
            restore_error_handler();
            $authService->setAccount($previousAccount);
        }

        self::assertSame(MCPToolResponse::REFUSAL_ADMIN_ACCESS_REQUIRED, $response->refusalKind);
    }
}
