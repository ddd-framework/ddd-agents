<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionChoiceRequiredException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Tests\Agents\Support\Connections\BoardAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\ConnectionResolvingTestMCPPackage;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The main connection of a capability in an agent space: a mark on the connection's release to that space (no table),
 * set and cleared by who may share the connection there; one per space and capability. Resolution order without a
 * named connection: the only one offering the capability, the space's main one, the older per-connection default.
 * And the levels as data ({@see AgentConnectionsService::buildCapabilityLevels()}).
 */
class AgentConnectionMainConnectionTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 4;
    protected const int MEMBER_ACCOUNT_ID = 5;
    protected const int SPACE_ID = 13;
    protected const int OTHER_SPACE_ID = 14;

    protected BoardAgentConnectionsService $agentConnectionsService;

    protected AgentConnection $firstConnection;

    protected AgentConnection $secondConnection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agentConnectionsService = new BoardAgentConnectionsService();
        $this->agentConnectionsService->shareableAgentSpaceIds = [self::SPACE_ID, self::OTHER_SPACE_ID];
        $this->agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = [self::SPACE_ID];
        $this->firstConnection = $this->createConnection(61, 'Team drive');
        $this->secondConnection = $this->createConnection(62, 'Archive drive');
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = 1;
        $agentConnectionPermission->capability = AgentConnectionPermission::CAPABILITY_FILES;
        $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL;
        $this->agentConnectionsService->permissions->add($agentConnectionPermission);
        $this->addRelease(161, $this->firstConnection, self::SPACE_ID, AgentConnectionPermission::LEVEL_READ);
        $this->addRelease(162, $this->secondConnection, self::SPACE_ID, AgentConnectionPermission::LEVEL_READ);
    }

    public function testResolutionNamedThenSingleThenTheSpacesMainThenTheOldDefault(): void
    {
        $both = $this->setOf($this->firstConnection, $this->secondConnection);
        $files = AgentConnectionPermission::CAPABILITY_FILES;

        try {
            $this->agentConnectionsService->resolveConnectionForCapability($both, $files, null, self::SPACE_ID);
            self::fail('two without a main one and without a default are refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('Several FILES connections', $refused->getMessage());
        }

        $this->agentConnectionsService->ownerMainConnectionIds[] = (int)$this->secondConnection->id;
        self::assertSame($this->secondConnection, $this->agentConnectionsService->resolveConnectionForCapability($both, $files, null, self::SPACE_ID), 'the old default when no main one');

        $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->firstConnection, self::SPACE_ID, $files, true, self::OWNER_ACCOUNT_ID);
        self::assertSame($this->firstConnection, $this->agentConnectionsService->resolveConnectionForCapability($both, $files, null, self::SPACE_ID), 'the space\'s main one before the old default');
        self::assertSame($this->secondConnection, $this->agentConnectionsService->resolveConnectionForCapability($both, $files, null, self::OTHER_SPACE_ID), 'another space has no main one');
        self::assertSame($this->secondConnection, $this->agentConnectionsService->resolveConnectionForCapability($both, $files, null), 'no space: the old default');
        self::assertSame($this->secondConnection, $this->agentConnectionsService->resolveConnectionForCapability($both, $files, 'Archive drive', self::SPACE_ID), 'a named connection wins');
        self::assertSame($this->secondConnection, $this->agentConnectionsService->resolveConnectionForCapability($this->setOf($this->secondConnection), $files, null, self::SPACE_ID), 'the only one wins');
        self::assertNull($this->agentConnectionsService->findMainConnectionOfAgentSpace(self::SPACE_ID, AgentConnectionPermission::CAPABILITY_MAIL, $this->firstConnection, $this->secondConnection), 'per capability');
    }

    public function testAToolCallInTheSpaceTakesItsMainConnectionBeforeAnyPicker(): void
    {
        $files = AgentConnectionPermission::CAPABILITY_FILES;
        $connectionPackage = new ConnectionResolvingTestMCPPackage($this->agentConnectionsService, $this->setOf($this->firstConnection, $this->secondConnection));
        $callProvenance = new AgentToolCallProvenance(conversationId: 7, scheduleId: 3, toolName: 'listDriveItems');
        $callProvenance->agentSpaceId = self::SPACE_ID;
        try {
            $connectionPackage->resolveConnectionOfCall($callProvenance, $files);
            self::fail('two without a main one and without a default are a choice');
        } catch (AgentConnectionChoiceRequiredException $choiceRequired) {
            self::assertSame([61, 62], array_keys($this->connectionsById($choiceRequired->candidateConnections)));
        }

        $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->secondConnection, self::SPACE_ID, $files, true, self::OWNER_ACCOUNT_ID);
        self::assertSame($this->secondConnection, $connectionPackage->resolveConnectionOfCall($callProvenance, $files), 'the call passes its space: the main one, no picker');
        $callProvenance->agentSpaceId = self::OTHER_SPACE_ID;
        $this->expectException(AgentConnectionChoiceRequiredException::class);
        $connectionPackage->resolveConnectionOfCall($callProvenance, $files);
    }

    public function testOneMainConnectionPerSpaceAndCapabilityAndClearingIt(): void
    {
        $files = AgentConnectionPermission::CAPABILITY_FILES;
        $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->firstConnection, self::SPACE_ID, $files, true, self::OWNER_ACCOUNT_ID);
        $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->secondConnection, self::SPACE_ID, 'files', true, self::OWNER_ACCOUNT_ID);

        self::assertFalse($this->releaseOf(161)->isMainForCapability($files), 'the former main one is cleared');
        self::assertTrue($this->releaseOf(162)->isMainForCapability($files));
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->releaseOf(162)->getCeilingOfCapability($files), 'the ceiling stays');
        self::assertSame([self::SPACE_ID], $this->agentConnectionsService->findMainMarksOfConnection($this->secondConnection, AgentConnectionReach::acrossMemberSpaces())->getAgentSpaceIdsOfCapability($files));
        self::assertSame([], $this->agentConnectionsService->findMainMarksOfConnection($this->secondConnection, AgentConnectionReach::inSpace(self::OTHER_SPACE_ID))->getAgentSpaceIdsOfCapability($files), 'a conversation sees its own space only');
        self::assertSame($this->releaseOf(162)->capabilityCeilings->fingerprintText(), AgentConnectionCapabilityCeilings::fromLevelsByCapability([$files => AgentConnectionPermission::LEVEL_READ])->fingerprintText(), 'the mark is no part of what a reader may see');

        $changeCount = count($this->agentConnectionsService->recordedSettingChanges);
        $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->secondConnection, self::SPACE_ID, $files, true, self::OWNER_ACCOUNT_ID);
        self::assertCount($changeCount, $this->agentConnectionsService->recordedSettingChanges, 'unchanged: nothing written');

        $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->secondConnection, self::SPACE_ID, $files, false, self::OWNER_ACCOUNT_ID);
        self::assertFalse($this->releaseOf(162)->isMainForCapability($files));
        self::assertNull($this->agentConnectionsService->findMainConnectionOfAgentSpace(self::SPACE_ID, $files, $this->firstConnection, $this->secondConnection));
        self::assertStringContainsString('no longer the main connection for FILES in space 13', end($this->agentConnectionsService->recordedSettingChanges));
    }

    public function testOnlyWhoMayShareTheConnectionThereSetsItsMainMark(): void
    {
        $files = AgentConnectionPermission::CAPABILITY_FILES;
        foreach ([self::MEMBER_ACCOUNT_ID, 99] as $otherAccountId) {
            try {
                $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->firstConnection, self::SPACE_ID, $files, true, $otherAccountId);
                self::fail('not the owner: refused');
            } catch (AgentConnectionRefusedException $refused) {
                self::assertStringContainsString('cannot change', $refused->getMessage());
            }
        }
        $this->agentConnectionsService->shareableAgentSpaceIds = [self::OTHER_SPACE_ID];
        try {
            $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->firstConnection, self::SPACE_ID, $files, true, self::OWNER_ACCOUNT_ID);
            self::fail('a space the owner may not share with: refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('cannot change', $refused->getMessage());
        }
        $this->agentConnectionsService->shareableAgentSpaceIds = [self::SPACE_ID, self::OTHER_SPACE_ID];
        try {
            $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->firstConnection, self::OTHER_SPACE_ID, $files, true, self::OWNER_ACCOUNT_ID);
            self::fail('not shared with the space: refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('share it first', $refused->getMessage());
        }
        try {
            $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->firstConnection, self::SPACE_ID, AgentConnectionPermission::CAPABILITY_MAIL, true, self::OWNER_ACCOUNT_ID);
            self::fail('a capability the space does not get: refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('share it first', $refused->getMessage());
        }
        try {
            $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->firstConnection, self::SPACE_ID, 'PHOTOS', true, self::OWNER_ACCOUNT_ID);
            self::fail('an unknown capability: refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringStartsWith('capability:', $refused->getMessage());
        }
        self::assertFalse($this->releaseOf(161)->isMainForCapability($files), 'nothing was marked');
        $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->firstConnection, self::OTHER_SPACE_ID, $files, false, self::OWNER_ACCOUNT_ID);
        self::assertSame([], $this->agentConnectionsService->recordedSettingChanges, 'clearing where nothing is shared is a no-op');
    }

    public function testAReleaseWrittenAgainKeepsTheMainMarkAndAnOldCeilingWithoutTheFlagReadsFalse(): void
    {
        $files = AgentConnectionPermission::CAPABILITY_FILES;
        $this->agentConnectionsService->setMainConnectionOfAgentSpace($this->firstConnection, self::SPACE_ID, $files, true, self::OWNER_ACCOUNT_ID);
        $carried = AgentConnectionCapabilityCeilings::fromLevelsByCapability([$files => AgentConnectionPermission::LEVEL_READ, AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_READ])
            ->withMainCapabilitiesOf($this->releaseOf(161)->capabilityCeilings);
        self::assertTrue($carried->isMainForCapability($files));
        self::assertFalse($carried->isMainForCapability(AgentConnectionPermission::CAPABILITY_MAIL));
        $dropped = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_READ])
            ->withMainCapabilitiesOf($this->releaseOf(161)->capabilityCeilings);
        self::assertSame([], $dropped->getMainCapabilities(), 'a capability no longer released loses its mark');
        self::assertFalse($carried->normalized()->isMainForCapability($files), 'the normal form drops the mark');

        $writtenAgain = $this->agentConnectionsService->releaseToAgentSpace($this->firstConnection, self::SPACE_ID, AgentConnectionCapabilityCeilings::fromLevelsByCapability([$files => AgentConnectionPermission::LEVEL_DRAFT]), self::OWNER_ACCOUNT_ID);
        self::assertTrue($writtenAgain->isMainForCapability($files), 'a share written again keeps the space\'s main connection');
        self::assertSame($this->firstConnection, $this->agentConnectionsService->findMainConnectionOfAgentSpace(self::SPACE_ID, $files, $this->secondConnection, $this->firstConnection));

        // a ceiling stored before 0.25.0: no flag in the JSON
        $storedCeilings = new AgentConnectionCapabilityCeilings();
        $storedJson = json_decode('{"elements":[{"capability":"FILES","level":"READ"}]}');
        $storedCeilings->setPropertiesFromObject($storedJson);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $storedCeilings->getLevelOf($files));
        self::assertFalse($storedCeilings->isMainForCapability($files));
        self::assertSame([], $storedCeilings->getMainCapabilities());
    }

    public function testTheLevelsAsDataCarryTheLevelAndItsCap(): void
    {
        $files = AgentConnectionPermission::CAPABILITY_FILES;
        $ownerLevels = $this->agentConnectionsService->buildCapabilityLevels($this->firstConnection, self::OWNER_ACCOUNT_ID, AgentConnectionReach::acrossMemberSpaces());
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $ownerLevels->findOfCapability($files)?->level);
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $ownerLevels->findOfCapability($files)?->ceiling, 'the owner: no share caps it');

        $memberLevels = $this->agentConnectionsService->buildCapabilityLevels($this->firstConnection, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_ID));
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $memberLevels->findOfCapability($files)?->level);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $memberLevels->findOfCapability($files)?->ceiling, 'the share caps it');

        $this->agentConnectionsService->capabilityLevelCeilings = [$files => AgentConnectionPermission::LEVEL_DRAFT];
        $ownerLevels = $this->agentConnectionsService->buildCapabilityLevels($this->firstConnection, self::OWNER_ACCOUNT_ID, AgentConnectionReach::acrossMemberSpaces());
        self::assertSame(AgentConnectionPermission::LEVEL_DRAFT, $ownerLevels->findOfCapability($files)?->ceiling, 'the application\'s limit caps it');

        $strangerLevels = $this->agentConnectionsService->buildCapabilityLevels($this->firstConnection, 99, AgentConnectionReach::inSpace(self::OTHER_SPACE_ID));
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $strangerLevels->findOfCapability($files)?->ceiling, 'no access: OFF');
        self::assertNull($strangerLevels->findOfCapability(AgentConnectionPermission::CAPABILITY_CHAT));
    }

    protected function createConnection(int $connectionId, string $displayName): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = $connectionId;
        $agentConnection->displayName = $displayName;
        $agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $this->agentConnectionsService->connectionsById[$connectionId] = $agentConnection;
        return $agentConnection;
    }

    protected function addRelease(int $releaseId, AgentConnection $agentConnection, int $agentSpaceId, string $filesLevel): void
    {
        $agentConnectionRelease = AgentConnectionRelease::newInstance();
        $agentConnectionRelease->id = $releaseId;
        $agentConnectionRelease->agentConnectionId = (int)$agentConnection->id;
        $agentConnectionRelease->targetType = AgentConnectionRelease::TARGET_AGENT_SPACE;
        $agentConnectionRelease->agentSpaceId = $agentSpaceId;
        $agentConnectionRelease->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => $filesLevel]);
        $this->agentConnectionsService->releases->add($agentConnectionRelease);
    }

    protected function releaseOf(int $releaseId): AgentConnectionRelease
    {
        foreach ($this->agentConnectionsService->releases->getElements() as $agentConnectionRelease) {
            if ((int)$agentConnectionRelease->id === $releaseId) {
                return $agentConnectionRelease;
            }
        }
        self::fail("no release $releaseId");
    }

    /** @return array<int, AgentConnection> */
    protected function connectionsById(?AgentConnections $agentConnections): array
    {
        $connectionsById = [];
        foreach ($agentConnections?->getElements() ?? [] as $agentConnection) {
            $connectionsById[(int)$agentConnection->id] = $agentConnection;
        }
        return $connectionsById;
    }

    protected function setOf(AgentConnection ...$agentConnections): AgentConnections
    {
        $connectionSet = new AgentConnections();
        foreach ($agentConnections as $agentConnection) {
            $connectionSet->add($agentConnection);
        }
        return $connectionSet;
    }
}
