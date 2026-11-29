<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Drives;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Services\Drives\AgentDriveReferenceResolver;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Tests\Agents\Domain\AI\Services\Drives\Fixtures\InMemoryAgentDriveStore;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A reference of a resolver (`external/<id>`) goes to the call's mount that holds the item: one grammar for every file
 * tool. An item of a space the call has not mounted is refused, and the prefix is reserved in the own drive.
 */
class AgentDriveReferenceResolverTest extends UnitTestCase
{
    public function testAReferenceOfAMountedSpaceResolvesToThatMount(): void
    {
        $agentDriveStoresService = $this->createAgentDriveStoresService();
        $agentDriveMounts = $this->buildMountsWithExternalSpace();

        $agentDrivePath = $agentDriveStoresService->resolveDrivePath($agentDriveMounts, 'external/77');

        self::assertSame('external/77', $agentDrivePath->reference);
        self::assertSame('external/8228', $agentDrivePath->agentDriveMount->spaceKey);
        self::assertSame('', $agentDrivePath->pathInMount);
    }

    public function testAReferenceOfASpaceTheCallHasNotMountedIsRefused(): void
    {
        $agentDriveStoresService = $this->createAgentDriveStoresService();

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('"external/78" lies in no drive of this conversation.');
        // item 78 lies in space 9999, which this call does not mount
        $agentDriveStoresService->resolveDrivePath($this->buildMountsWithExternalSpace(), 'external/78');
    }

    public function testThePrefixIsReservedInTheOwnDrive(): void
    {
        $agentDriveStoresService = $this->createAgentDriveStoresService();

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('external/<id> is a reference');
        $agentDriveStoresService->resolveDrivePath($this->buildMountsWithExternalSpace(), 'external/notes.md');
    }

    public function testOtherReferencesAndPathsStayAsTheyWere(): void
    {
        $agentDriveStoresService = $this->createAgentDriveStoresService();
        $agentDriveMounts = $this->buildMountsWithExternalSpace();

        self::assertTrue($agentDriveStoresService->resolveDrivePath($agentDriveMounts, 'drive/812')->agentDriveMount->isOwnDrive);
        self::assertSame('externals/a.md', $agentDriveStoresService->resolveDrivePath($agentDriveMounts, 'externals/a.md')->pathInMount);
    }

    protected function buildMountsWithExternalSpace(): AgentDriveMounts
    {
        $agentDriveMounts = $this->createAgentDriveStoresService()->findMountsOfCall(AgentToolCallProvenance::forEvalHarness(null));
        $externalMount = new AgentDriveMount();
        $externalMount->storeName = 'clouddrive';
        $externalMount->mountName = 'vertrieb';
        $externalMount->spaceKey = 'external/8228';
        $agentDriveMounts->add($externalMount);
        return $agentDriveMounts;
    }

    protected function createAgentDriveStoresService(): AgentDriveStoresService
    {
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveStores([new InMemoryAgentDriveStore()]);
        $agentDriveStoresService->setAgentDriveReferenceResolvers([new class () implements AgentDriveReferenceResolver {
            /** @var array<int, int> mirror item → its space */
            protected array $spaceIdsByItemId = [77 => 8228, 78 => 9999];

            public function getReferencePrefix(): string
            {
                return 'external/';
            }

            public function findMountOfReference(AgentDriveMounts $agentDriveMounts, int $itemId): ?AgentDriveMount
            {
                foreach ($agentDriveMounts->getElements() as $agentDriveMount) {
                    if (isset($this->spaceIdsByItemId[$itemId]) && $agentDriveMount->spaceKey === 'external/' . $this->spaceIdsByItemId[$itemId]) {
                        return $agentDriveMount;
                    }
                }
                return null;
            }
        }]);
        return $agentDriveStoresService;
    }
}
