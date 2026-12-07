<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissions;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\InMemoryPermissionsAgentConnectionConnectsService;
use DDD\Tests\Agents\Support\Connections\LiftedShareCeilingsAgentConnectionsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The ceiling of each capability a share of the whole connection gives a space comes from one hook
 * (`AgentConnectionsService::buildShareCeilingsOfCapabilities()`): READ by default, a host lifts chosen capabilities,
 * and the result is always lowered to the connection's own level. The share in the settings and the share chosen at
 * connect time both go through it.
 */
class AgentConnectionShareCeilingsHookTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 4;
    protected const int MEMBER_ACCOUNT_ID = 5;
    protected const int SPACE_ID = 13;

    protected LiftedShareCeilingsAgentConnectionsService $agentConnectionsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        $this->agentConnectionsService = new LiftedShareCeilingsAgentConnectionsService();
        $this->agentConnectionsService->shareableAgentSpaceIds = [self::SPACE_ID];
        $this->agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = [self::SPACE_ID];
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 51;
        $this->agentConnection->displayName = 'Team mailbox';
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $this->agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $this->agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $this->agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        $this->addPermission(AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $this->addPermission(AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        $this->addPermission(AgentConnectionPermission::CAPABILITY_CHAT, AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
    }

    public function testByDefaultEverySharedCapabilityIsRead(): void
    {
        $this->shareInSettings([AgentConnectionPermission::CAPABILITY_MAIL, 'files', AgentConnectionPermission::CAPABILITY_CHAT]);

        self::assertSame("CHAT:READ\nFILES:READ\nMAIL:READ", $this->agentConnectionsService->findActiveReleaseToAgentSpace(self::SPACE_ID)?->capabilityCeilings->fingerprintText());
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->effectiveLevelOfMember(AgentConnectionPermission::CAPABILITY_MAIL));
        self::assertSame(['13|4|MAIL,FILES,CHAT'], $this->agentConnectionsService->shareHookCalls, 'the hook gets the space, the sharing account and the named capabilities in upper case');
    }

    public function testAHostLiftsMailToWriteWithApprovalAndKeepsChatAtRead(): void
    {
        $this->agentConnectionsService->liftedLevelsByCapability = [
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_CHAT => AgentConnectionPermission::LEVEL_READ,
        ];
        $this->shareInSettings([AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::CAPABILITY_CHAT]);

        self::assertSame("CHAT:READ\nFILES:WRITE_WITH_APPROVAL\nMAIL:WRITE_WITH_APPROVAL", $this->agentConnectionsService->findActiveReleaseToAgentSpace(self::SPACE_ID)?->capabilityCeilings->fingerprintText());
        self::assertSame(AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL, $this->effectiveLevelOfMember(AgentConnectionPermission::CAPABILITY_MAIL));
        self::assertSame(AgentConnectionPermission::LEVEL_READ, $this->effectiveLevelOfMember(AgentConnectionPermission::CAPABILITY_CHAT));
        self::assertStringContainsString('MAIL:WRITE_WITH_APPROVAL', (string)end($this->agentConnectionsService->recordedSettingChanges), 'the audit names the actual ceilings');
    }

    public function testTheLiftedLevelIsLoweredToTheConnectionsOwnLevelAndTheApplicationsLimit(): void
    {
        $this->agentConnectionsService->permissions = new AgentConnectionPermissions();
        $this->addPermission(AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_DRAFT);
        $this->addPermission(AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL);
        $this->agentConnectionsService->liftedLevelsByCapability = [
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_SEND_BY_RULE,
            AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_SEND_BY_RULE,
        ];
        $this->agentConnectionsService->capabilityLevelCeilings = [AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_READ];
        $this->shareInSettings([AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_FILES]);

        self::assertSame("FILES:READ\nMAIL:DRAFT", $this->agentConnectionsService->findActiveReleaseToAgentSpace(self::SPACE_ID)?->capabilityCeilings->fingerprintText(), 'never above the connection’s level, never above the application’s limit');
    }

    public function testACapabilityTheHookLeavesOutOrAddsIsNotSharedAndNothingLeftIsRefused(): void
    {
        $this->agentConnectionsService->liftedLevelsByCapability = [
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
        ];
        $this->shareInSettings([AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_CHAT]);
        self::assertSame('MAIL:WRITE_WITH_APPROVAL', $this->agentConnectionsService->findActiveReleaseToAgentSpace(self::SPACE_ID)?->capabilityCeilings->fingerprintText(), 'CHAT left out by the hook, FILES not named by the owner');

        try {
            $this->shareInSettings([AgentConnectionPermission::CAPABILITY_CHAT]);
            self::fail('a share the hook leaves without any capability is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringContainsString('sharedCapabilities', $refused->getMessage());
        }
    }

    public function testTheShareChosenAtConnectGoesThroughTheSameHookAndClamp(): void
    {
        $this->agentConnectionsService->liftedLevelsByCapability = [
            AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
            AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL,
        ];
        $connectsService = new InMemoryPermissionsAgentConnectionConnectsService($this->agentConnectionsService);
        $stateParameters = ['shareTargetAgentSpaceId' => self::SPACE_ID, 'sharedCapabilities' => [AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_CHAT]];
        $connectsService->shareConnectionChosenAtConnectForTest($this->agentConnection, $stateParameters, [AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_FILES], self::OWNER_ACCOUNT_ID);

        self::assertSame('MAIL:WRITE_WITH_APPROVAL', $this->agentConnectionsService->findActiveReleaseToAgentSpace(self::SPACE_ID)?->capabilityCeilings->fingerprintText(), 'picked and covered: MAIL; CHAT is not covered by the grant');
        self::assertSame(['13|4|MAIL'], $this->agentConnectionsService->shareHookCalls);

        // a new connection starts at READ: the clamp keeps the lifted share at READ until the owner raises the level
        $this->agentConnectionsService->permissions = new AgentConnectionPermissions();
        $this->addPermission(AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_READ);
        $connectsService->shareConnectionChosenAtConnectForTest($this->agentConnection, $stateParameters, [AgentConnectionPermission::CAPABILITY_MAIL], self::OWNER_ACCOUNT_ID);
        self::assertSame('MAIL:READ', $this->agentConnectionsService->findActiveReleaseToAgentSpace(self::SPACE_ID)?->capabilityCeilings->fingerprintText());
    }

    public function testTheShareAtConnectKeepsReadByDefaultAndNamesARefusal(): void
    {
        $connectsService = new InMemoryPermissionsAgentConnectionConnectsService($this->agentConnectionsService);
        $connectsService->shareConnectionChosenAtConnectForTest($this->agentConnection, ['shareTargetAgentSpaceId' => self::SPACE_ID], [AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_FILES], self::OWNER_ACCOUNT_ID);
        self::assertSame("FILES:READ\nMAIL:READ", $this->agentConnectionsService->findActiveReleaseToAgentSpace(self::SPACE_ID)?->capabilityCeilings->fingerprintText(), 'a state without a list shares what the grant covers, at READ');

        $this->agentConnectionsService->liftedLevelsByCapability = [AgentConnectionPermission::CAPABILITY_CALENDAR => AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL];
        try {
            $connectsService->shareConnectionChosenAtConnectForTest($this->agentConnection, ['shareTargetAgentSpaceId' => self::SPACE_ID], [AgentConnectionPermission::CAPABILITY_MAIL], self::OWNER_ACCOUNT_ID);
            self::fail('a hook that shares nothing of the named capabilities is refused');
        } catch (AgentConnectionRefusedException $refused) {
            self::assertStringStartsWith('Connected as "Team mailbox", but not shared:', $refused->getMessage());
        }
    }

    /** @param string[] $sharedCapabilities */
    protected function shareInSettings(array $sharedCapabilities): void
    {
        $this->agentConnectionsService->setVisibility($this->agentConnection, AgentConnectionsService::VISIBILITY_AGENT_SPACE, self::OWNER_ACCOUNT_ID, self::SPACE_ID, $sharedCapabilities);
    }

    protected function addPermission(string $capability, string $level): void
    {
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = count($this->agentConnectionsService->permissions->getElements()) + 1;
        $agentConnectionPermission->capability = $capability;
        $agentConnectionPermission->level = $level;
        $this->agentConnectionsService->permissions->add($agentConnectionPermission);
    }

    protected function effectiveLevelOfMember(string $capability): string
    {
        return $this->agentConnectionsService->getEffectiveLevel($this->agentConnection, $capability, self::MEMBER_ACCOUNT_ID, AgentConnectionReach::inSpace(self::SPACE_ID));
    }
}
