<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Services\Drives\AgentDriveFindService;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use PHPUnit\Framework\TestCase;

/** A source that names nothing is refused with the valid names; without a connected drive mounted the refusal says so */
class AgentDriveSourceRefusalTest extends TestCase
{
    public function testAConnectedDriveThatIsNotMountedIsNamedAsSuch(): void
    {
        $agentDriveMounts = $this->buildMountsWithoutConnectedDrive();
        try {
            (new AgentDriveFindService())->findMountsOfSources(new AgentDriveStoresService(), $agentDriveMounts, ['drivespaces/google-drive'], []);
            self::fail('a source that names nothing is refused');
        } catch (BadRequestException $refused) {
            self::assertSame(
                '"drivespaces/google-drive" names no place. No connected drive is mounted in this conversation (a connection may not be released to this space). Valid sources: own, all, drivespaces/sales, drivespaces/projects; a mounted connected drive also by its provider (google, gdrive, google drive) or its connection\'s name.',
                $refused->getMessage()
            );
        }
    }

    public function testWithAConnectedDriveMountedTheRefusalStaysTheResolversOwn(): void
    {
        $agentDriveMounts = AgentDriveSourceArgumentsNormalizationTest::buildMounts();
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('names no mounted space. Mounted:');
        (new AgentDriveFindService())->findMountsOfSources(new AgentDriveStoresService(), $agentDriveMounts, ['drivespaces/archive'], []);
    }

    public function testAFolderAsSourceKeepsItsOwnRefusal(): void
    {
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('put a folder into `in`');
        (new AgentDriveFindService())->findMountsOfSources(new AgentDriveStoresService(), $this->buildMountsWithoutConnectedDrive(), ['drivespaces/sales/Reports'], []);
    }

    protected function buildMountsWithoutConnectedDrive(): AgentDriveMounts
    {
        $agentDriveMounts = new AgentDriveMounts();
        foreach (AgentDriveSourceArgumentsNormalizationTest::buildMounts()->getElements() as $agentDriveMount) {
            if (!$agentDriveMount->isConnectedDrive) {
                $agentDriveMounts->add($agentDriveMount);
            }
        }
        return $agentDriveMounts;
    }
}
