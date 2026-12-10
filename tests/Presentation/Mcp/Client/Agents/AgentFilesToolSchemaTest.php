<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\Client\Agents;

use DDD\Domain\AI\Entities\MCPPackages\MCPPackageDocumentation;
use DDD\Domain\Base\Entities\LazyLoad\LazyLoadRepo;
use DDD\Infrastructure\Libs\Config;
use DDD\Presentation\Mcp\Client\Agents\AgentFilesMCPPackage;
use DDD\Tests\Agents\Support\IntegrationTestCase;

/** The tool schema of agent.files builds for every tool; copyFiles takes `paths` as a list of strings and `to` */
class AgentFilesToolSchemaTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (Config::getSetting('Base.LazyLoad.defaultRepoType') === null) {
            LazyLoadRepo::setDafaultRepoType(LazyLoadRepo::DB);
        }
    }

    public function testTheSchemaOfEveryToolBuildsAndCopyFilesTakesAListOfPathsAndATarget(): void
    {
        $packageDocumentation = MCPPackageDocumentation::createFromClassName(AgentFilesMCPPackage::class);
        self::assertSame('agent.files', $packageDocumentation->name);
        $copyFilesSchema = null;
        foreach ($packageDocumentation->functions as $toolDocumentation) {
            self::assertNotSame('', trim((string)$toolDocumentation->description), $toolDocumentation->name);
            if ($toolDocumentation->name === 'copyFiles') {
                $copyFilesSchema = json_decode((string)json_encode($toolDocumentation->inputSchema->toObject(forPersistence: false)), true);
            }
        }
        self::assertStringNotContainsString('array<', (string)json_encode($packageDocumentation->toObject(forPersistence: false)));
        self::assertIsArray($copyFilesSchema, 'copyFiles is documented');
        self::assertSame('array', $copyFilesSchema['properties']['paths']['type'] ?? null);
        self::assertSame('string', $copyFilesSchema['properties']['paths']['items']['type'] ?? null);
        self::assertSame('string', $copyFilesSchema['properties']['to']['type'] ?? null);
    }
}
