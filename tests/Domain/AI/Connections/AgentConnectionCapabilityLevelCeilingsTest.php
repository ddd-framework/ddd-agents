<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\DriveRootSpacesAgentConnectionsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The application's highest level per capability (`capabilityLevelCeilings`) holds on every way a level is reached:
 * set, released, shared, and read for a level stored before the limit; a release or share that names nothing
 * releases nothing.
 */
class AgentConnectionCapabilityLevelCeilingsTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 4;
    protected const int MEMBER_ACCOUNT_ID = 5;
    protected const int SPACE_ID = 13;

    protected DriveRootSpacesAgentConnectionsService $agentConnectionsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        $this->agentConnectionsService = new DriveRootSpacesAgentConnectionsService();
        $this->agentConnectionsService->shareableAgentSpaceIds = [self::SPACE_ID];
        $this->agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = [self::SPACE_ID];
        $this->agentConnectionsService->capabilityLevelCeilings = [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ, AgentConnectionPermission::CAPABILITY_CONTACTS => AgentConnectionPermission::LEVEL_OFF];
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 51;
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $this->agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $this->addPermission(AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        $this->addPermission(AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_DRAFT);
    }

    public function testTheConfigurationNamesTheHighestLevelPerCapabilityAndFailsClosedOnAnUnknownValue(): void
    {
        $configuration = AgentConnectionsConfiguration::fromArray(['capabilityLevelCeilings' => ['FILES' => 'read', 'MAIL' => 'EVERYTHING']]);

        self::assertSame(AgentConnectionPermission::LEVEL_READ, $configuration->getCapabilityLevelCeiling(AgentConnectionPermission::CAPABILITY_FILES));
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $configuration->getCapabilityLevelCeiling(AgentConnectionPermission::CAPABILITY_MAIL), 'an unknown level counts as OFF');
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $configuration->getCapabilityLevelCeiling(AgentConnectionPermission::CAPABILITY_CALENDAR), 'not named = no limit');
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, AgentConnectionsConfiguration::fromArray([])->getCapabilityLevelCeiling(AgentConnectionPermission::CAPABILITY_FILES));

        $configuration = AgentConnectionsConfiguration::fromArray([
            'capabilityLevelCeilings' => ['MAIL' => 'DRAFT'],
            'adapters' => ['GOOGLE' => ['capabilityLevelCeilings' => ['FILES' => 'READ', 'MAIL' => 'SEND_BY_RULE']]],
        ]);
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $configuration->getCapabilityLevelCeiling(AgentConnectionPermission::CAPABILITY_FILES, 'GOOGLE'), 'the adapter lowers');
        self::assertSame(AgentConnectionPermission::LEVEL_DRAFT, $configuration->getCapabilityLevelCeiling(AgentConnectionPermission::CAPABILITY_MAIL, 'GOOGLE'), 'the adapter never raises the application limit');
        self::assertSame(AgentConnectionPermission::LEVEL_SEND_BY_RULE, $configuration->getCapabilityLevelCeiling(AgentConnectionPermission::CAPABILITY_FILES, 'IMAP'), 'another adapter keeps its own');
    }

    public function testNoLevelAboveTheLimitCanBeSet(): void
    {
        try {
            $this->agentConnectionsService->setLevel($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::LEVEL_DRAFT, self::OWNER_ACCOUNT_ID);
            self::fail('FILES above READ is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame('This application allows FILES at most at READ.', $refused->getMessage());
        }
        try {
            $this->agentConnectionsService->requireLevelAllowed($this->agentConnection, AgentConnectionPermission::CAPABILITY_CONTACTS, AgentConnectionPermission::LEVEL_READ);
            self::fail('a capability that is not offered takes no level');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertSame('CONTACTS is not offered in this application.', $refused->getMessage());
        }
        $this->agentConnectionsService->requireLevelAllowed($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::LEVEL_OFF);
        $this->agentConnectionsService->requireLevelAllowed($this->agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_SEND_BY_RULE);
        self::assertTrue(true, 'OFF and a capability without a limit pass');
    }

    public function testALevelStoredBeforeTheLimitCountsAsTheLimit(): void
    {
        $ownerReach = AgentConnectionReach::inSpace(self::SPACE_ID);

        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->agentConnectionsService->getEffectiveLevel($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, self::OWNER_ACCOUNT_ID, $ownerReach), 'WRITE_WITH_APPROVAL stored, READ allowed');
        self::assertSame(AgentConnectionPermission::LEVEL_DRAFT, $this->agentConnectionsService->getEffectiveLevel($this->agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, self::OWNER_ACCOUNT_ID, $ownerReach), 'no limit on MAIL');
        self::assertSame(
            'FILES is WRITE_WITH_APPROVAL in the connection settings but READ here: this application allows FILES at most READ. Tell the owner exactly this; no setting of the connection raises it.',
            $this->agentConnectionsService->explainLowerLevel($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, self::OWNER_ACCOUNT_ID, $ownerReach)
        );
    }

    public function testAReleaseIsLoweredToTheLimitAndNamesOnlyWhatTheSpaceGets(): void
    {
        $this->agentConnectionsService->releaseToAgentSpace($this->agentConnection, self::SPACE_ID, AgentConnectionCapabilityCeilings::fromLevelsByCapability([
            AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_CONTACTS => AgentConnectionPermission::LEVEL_READ,
        ]), self::OWNER_ACCOUNT_ID);

        $agentConnectionRelease = $this->agentConnectionsService->findActiveReleaseToAgentSpace(self::SPACE_ID);
        self::assertSame('FILES:READ', $agentConnectionRelease?->capabilityCeilings->fingerprintText(), 'FILES lowered to READ, CONTACTS not offered, MAIL not named');
        self::assertSame(AgentConnectionPermission::LEVEL_OFF, $this->effectiveLevelOfMember(AgentConnectionPermission::CAPABILITY_MAIL));
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->effectiveLevelOfMember(AgentConnectionPermission::CAPABILITY_FILES));
    }

    public function testAReleaseOrShareThatNamesNothingReleasesNothing(): void
    {
        foreach ([null, AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_CONTACTS => AgentConnectionPermission::LEVEL_READ])] as $capabilityCeilings) {
            try {
                $this->agentConnectionsService->releaseToAgentSpace($this->agentConnection, self::SPACE_ID, $capabilityCeilings, self::OWNER_ACCOUNT_ID);
                self::fail('a release without a capability above OFF is refused');
            } catch (AgentConnectionRefusedException $refused) {
                self::assertStringContainsString('capabilityCeilings', $refused->getMessage());
            }
        }
        try {
            $this->agentConnectionsService->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_AGENT_SPACE, self::OWNER_ACCOUNT_ID, self::SPACE_ID);
            self::fail('a share without sharedCapabilities is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('sharedCapabilities', $refused->getMessage());
        }
        self::assertNull($this->agentConnectionsService->findActiveReleaseToAgentSpace(self::SPACE_ID), 'nothing was released');
        self::assertSame(AgentConnectionsService::VISIBILITY_OWNER_ONLY, $this->agentConnectionsService->getVisibility($this->agentConnection));
    }

    public function testAShareReleasesTheNamedCapabilitiesAtMostReadAndNeverAboveTheLimit(): void
    {
        $this->agentConnectionsService->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_AGENT_SPACE, self::OWNER_ACCOUNT_ID, self::SPACE_ID, [AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::CAPABILITY_MAIL]);

        self::assertSame("FILES:READ\nMAIL:READ", $this->agentConnectionsService->findActiveReleaseToAgentSpace(self::SPACE_ID)?->capabilityCeilings->fingerprintText());
        try {
            $this->agentConnectionsService->buildReadCeilingsOfCapabilities($this->agentConnection, [AgentConnectionPermission::CAPABILITY_CONTACTS]);
            self::fail('a capability that is not offered is not shared');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('CONTACTS', $refused->getMessage());
        }
    }

    protected function addPermission(string $capability, string $level): void
    {
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = count($this->agentConnectionsService->permissions->getElements()) + 1;
        $agentConnectionPermission->agentConnectionId = (int)$this->agentConnection->id;
        $agentConnectionPermission->capability = $capability;
        $agentConnectionPermission->level = $level;
        $this->agentConnectionsService->permissions->add($agentConnectionPermission);
    }

    protected function effectiveLevelOfMember(string $capability): string
    {
        return $this->agentConnectionsService->getEffectiveLevel($this->agentConnection, $capability, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_ID));
    }
}
