<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Untrusted;

use DDD\Domain\AI\Entities\MCPPackages\MCPToolContentTrust;
use DDD\Domain\AI\Entities\MCPPackages\MCPToolReturnsTrustedContent;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\AgentModelInfoMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\AgentStorageMCPPackage;
use DDD\Presentation\Mcp\Client\Agents\AgentWebSearchMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsMailMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;
use ReflectionClass;

/**
 * A tool whose result holds only the platform's or the host's own text declares {@see MCPToolReturnsTrustedContent}
 * and is never screened for injections (its rules read like instructions: "keep …", "never …"); a tool that returns
 * foreign text (web pages, drive files and their names, mail) stays untrusted and is screened.
 */
class PlatformAuthoredToolResultsAreNotScreenedTest extends UnitTestCase
{
    public function testDescribeStorageIsNotScreened(): void
    {
        $storagePackage = new ReflectionClass(AgentStorageMCPPackage::class);
        $describeStorageMethod = $storagePackage->getMethod('describeStorage');
        self::assertNotSame([], $describeStorageMethod->getAttributes(MCPToolReturnsTrustedContent::class));
        self::assertFalse(MCPToolContentTrust::isUntrustedToolMethod($storagePackage, $describeStorageMethod));
        // the executor's view of the call (the verdict stored on the call, read by the tool-result screen)
        self::assertFalse(MCPToolContentTrust::isUntrustedToolInPackages('describeStorage', [AgentStorageMCPPackage::class]));
    }

    public function testTheModelNameIsNotScreened(): void
    {
        $modelInfoPackage = new ReflectionClass(AgentModelInfoMCPPackage::class);
        self::assertFalse(MCPToolContentTrust::isUntrustedToolMethod($modelInfoPackage, $modelInfoPackage->getMethod('getConversationModel')));
    }

    public function testToolsReturningForeignTextAreStillScreened(): void
    {
        self::assertTrue(MCPToolContentTrust::isUntrustedToolInPackages('getWebPageAsMarkdown', [AgentWebSearchMCPPackage::class]));
        self::assertTrue(MCPToolContentTrust::isUntrustedToolInPackages('findFiles', [AgentFilesMCPPackage::class]));
        self::assertTrue(MCPToolContentTrust::isUntrustedToolInPackages('listFiles', [AgentFilesMCPPackage::class]));
        self::assertTrue(MCPToolContentTrust::isUntrustedToolInPackages('readDocument', [AgentFilesMCPPackage::class]));
        self::assertTrue(MCPToolContentTrust::isUntrustedToolInPackages('searchMail', [AgentConnectionsMailMCPPackage::class]));
    }
}
