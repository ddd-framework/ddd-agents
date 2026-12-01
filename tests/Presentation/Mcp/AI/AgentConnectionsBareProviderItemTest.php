<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Presentation\Mcp\AI;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Drives\AgentConnectionItemReference;
use DDD\Domain\AI\Entities\Drives\AgentConnectionItemReferences;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Entities\Drives\AgentDriveMounts;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Drives\AgentConnectionProviderItemResolver;
use DDD\Domain\AI\Services\Drives\AgentConnectionItemReferenceResolver;
use DDD\Domain\AI\Services\Drives\AgentDriveReferenceResolver;
use DDD\Domain\AI\Services\Drives\AgentDriveStoresService;
use DDD\Presentation\Mcp\Client\Connections\AgentConnectionsDocumentsMCPPackage;
use DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionSheetRangeRequestDto;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A bare provider id (the sheet id describeSpreadsheet answers) without `connection`: the one connection whose drive
 * knows it is taken; known in several connections, the call is refused and names each reference; two spaces of one
 * connection are no ambiguity; a named connection or an unknown id stays as it was.
 */
class AgentConnectionsBareProviderItemTest extends UnitTestCase
{
    public function testAnIdOneConnectionKnowsTakesThatConnection(): void
    {
        $requestDto = $this->resolve('sheet-pipeline', null);
        self::assertSame('6', $requestDto->connection);
        self::assertSame('sheet-pipeline', $requestDto->itemId, 'the provider id stays: the connection is what was missing');
    }

    public function testTwoSpacesOfOneConnectionAreNoAmbiguity(): void
    {
        self::assertSame('6', $this->resolve('sheet-shared-in-one-connection', null)->connection);
    }

    public function testAnIdSeveralConnectionsKnowIsRefusedWithTheirReferences(): void
    {
        $this->expectException(AgentConnectionRefusedException::class);
        $this->expectExceptionMessage('"sheet-twice" is in several connected drives; pass the reference of the one you mean as itemId: external/18 (connection 6), external/41 (connection 7).');
        $this->resolve('sheet-twice', null);
    }

    public function testANamedConnectionOrAnUnknownIdStaysAsItWas(): void
    {
        self::assertSame('7', $this->resolve('sheet-twice', '7')->connection);
        self::assertNull($this->resolve('sheet-nobody-knows', null)->connection);
    }

    public function testTheReferencePrefixBeforeAProviderIdIsThatBareId(): void
    {
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveReferenceResolvers([new class () implements AgentDriveReferenceResolver, AgentConnectionItemReferenceResolver {
            public function getReferencePrefix(): string
            {
                return 'external/';
            }

            public function findMountOfReference(AgentDriveMounts $agentDriveMounts, int $itemId): ?AgentDriveMount
            {
                return null;
            }

            public function resolveConnectionItemReference(string $reference, AgentToolCallProvenance $callProvenance): ?AgentConnectionItemReference
            {
                return null;
            }
        }]);
        self::assertSame('0ATeamDriveId', $agentDriveStoresService->findProviderItemIdBehindReferencePrefix('external/0ATeamDriveId'), 'the agent wrote the prefix before the root\'s provider id');
        self::assertNull($agentDriveStoresService->findProviderItemIdBehindReferencePrefix('external/412'), 'a real reference stays a reference');
        self::assertNull($agentDriveStoresService->findProviderItemIdBehindReferencePrefix('drivespaces/Vertrieb/Archiv'), 'a path stays a path');
        self::assertNull($agentDriveStoresService->findProviderItemIdBehindReferencePrefix('0ATeamDriveId'), 'a bare id needs nothing');
        self::assertNull($agentDriveStoresService->findProviderItemIdBehindReferencePrefix('external/a/b'), 'no path behind the prefix');
    }

    protected function resolve(string $itemId, ?string $connection): AgentConnectionSheetRangeRequestDto
    {
        $requestDto = new AgentConnectionSheetRangeRequestDto();
        $requestDto->itemId = $itemId;
        $requestDto->connection = $connection;
        $requestDto->range = 'Sheet1!A1:C3';
        $documentsPackage = new class () extends AgentConnectionsDocumentsMCPPackage {
            public function resolveConnectionOfProviderItemForTest(object $requestDto, AgentDriveStoresService $agentDriveStoresService): void
            {
                $this->resolveConnectionOfProviderItem($requestDto, (string)$requestDto->itemId, $agentDriveStoresService, AgentToolCallProvenance::forEvalHarness(null));
            }
        };
        $documentsPackage->resolveConnectionOfProviderItemForTest($requestDto, $this->createAgentDriveStoresService());
        return $requestDto;
    }

    protected function createAgentDriveStoresService(): AgentDriveStoresService
    {
        $agentDriveStoresService = new AgentDriveStoresService();
        $agentDriveStoresService->setAgentDriveReferenceResolvers([new class () implements AgentDriveReferenceResolver, AgentConnectionProviderItemResolver {
            /** @var array<string, array<int, array{0: string, 1: int}>> provider id → its references and connections */
            protected array $referencesByProviderItemId = [
                'sheet-pipeline' => [['external/18', 6]],
                'sheet-shared-in-one-connection' => [['external/18', 6], ['external/25', 6]],
                'sheet-twice' => [['external/18', 6], ['external/41', 7]],
            ];

            public function getReferencePrefix(): string
            {
                return 'external/';
            }

            public function findMountOfReference(AgentDriveMounts $agentDriveMounts, int $itemId): ?AgentDriveMount
            {
                return null;
            }

            public function findConnectionItemsOfProviderItem(string $providerItemId, AgentToolCallProvenance $callProvenance): AgentConnectionItemReferences
            {
                $agentConnectionItemReferences = new AgentConnectionItemReferences();
                foreach ($this->referencesByProviderItemId[$providerItemId] ?? [] as [$reference, $agentConnectionId]) {
                    $agentConnectionItemReference = new AgentConnectionItemReference();
                    $agentConnectionItemReference->reference = $reference;
                    $agentConnectionItemReference->agentConnectionId = $agentConnectionId;
                    $agentConnectionItemReference->providerItemId = $providerItemId;
                    $agentConnectionItemReferences->add($agentConnectionItemReference);
                }
                return $agentConnectionItemReferences;
            }
        }]);
        return $agentDriveStoresService;
    }
}
