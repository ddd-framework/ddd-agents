<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootRulesService;
use DDD\Tests\Agents\Support\UnitTestCase;

/** Rule roots on the FAKE drive: ALL_SHARED_DRIVES = every shared drive now, WHOLE_ACCOUNT = My Drive and all of them */
class DriveRootRulesTest extends UnitTestCase
{
    protected const string FOLDER_MIME_TYPE = 'application/vnd.google-apps.folder';

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'root', 'name' => 'Meine Ablage', 'mimeType' => self::FOLDER_MIME_TYPE, 'version' => '1'],
            ['id' => 'folder-1', 'name' => 'Offers', 'mimeType' => self::FOLDER_MIME_TYPE, 'parents' => ['root'], 'version' => '1'],
            ['id' => 'drive-2', 'name' => 'Marketing', 'mimeType' => self::FOLDER_MIME_TYPE, 'driveId' => 'drive-2', 'version' => '1'],
            ['id' => 'drive-1', 'name' => 'Buchhaltung', 'mimeType' => self::FOLDER_MIME_TYPE, 'driveId' => 'drive-1', 'version' => '1'],
        ]]]);
    }

    public function testARuleStandsForTheSharedDrivesAndTheWholeAccountAddsMyDrive(): void
    {
        $rulesService = $this->buildRulesService(new FakeAgentConnectionAdapter());
        $agentConnection = $this->buildConnection(7);
        self::assertSame(['drive-1', 'drive-2'], $rulesService->resolveRuleItemIds($agentConnection, [AgentConnectionDriveRootRulesService::RULE_ALL_SHARED_DRIVES]));
        self::assertSame(['root', 'drive-1', 'drive-2'], $rulesService->resolveRuleItemIds($agentConnection, [AgentConnectionDriveRootRulesService::RULE_WHOLE_ACCOUNT, AgentConnectionDriveRootRulesService::RULE_ALL_SHARED_DRIVES]), 'each item once');
        self::assertSame([], $rulesService->resolveRuleItemIds($agentConnection, ['SOMETHING_ELSE']));
    }

    public function testANewProcessCountsAsStaleUntilItResolvedTheRule(): void
    {
        $rulesService = $this->buildRulesService(new FakeAgentConnectionAdapter());
        $agentConnection = $this->buildConnection(9);
        $rules = [AgentConnectionDriveRootRulesService::RULE_ALL_SHARED_DRIVES];
        self::assertTrue($rulesService->isResolutionStale($agentConnection, $rules), 'never resolved here');
        $rulesService->resolveRuleItemIds($agentConnection, $rules);
        self::assertFalse($rulesService->isResolutionStale($agentConnection, $rules));
        self::assertFalse($rulesService->isResolutionStale($agentConnection, []), 'no rule, nothing to sync');
        $rulesService->forgetResolutions($agentConnection);
        self::assertTrue($rulesService->isResolutionStale($agentConnection, $rules));
    }

    public function testWithoutADriveTheRuleStandsForNothing(): void
    {
        $rulesService = $this->buildRulesService(null);
        self::assertSame([], $rulesService->resolveRuleItemIds($this->buildConnection(8), [AgentConnectionDriveRootRulesService::RULE_ALL_SHARED_DRIVES]));
    }

    public function testOnlyARootWithoutItemAndWithARuleKindIsARule(): void
    {
        $ruleRoot = AgentConnectionDriveRoot::newInstance();
        $ruleRoot->rootKind = AgentConnectionDriveRootRulesService::RULE_ALL_SHARED_DRIVES;
        $ruleRoot->itemId = null;
        self::assertTrue(AgentConnectionDriveRootRulesService::isRuleRoot($ruleRoot));
        $folderRoot = AgentConnectionDriveRoot::newInstance();
        $folderRoot->rootKind = AgentConnectionDriveRoot::KIND_FOLDER;
        $folderRoot->itemId = 'folder-1';
        self::assertFalse(AgentConnectionDriveRootRulesService::isRuleRoot($folderRoot));
    }

    protected function buildConnection(int $agentConnectionId): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = $agentConnectionId;
        return $agentConnection;
    }

    protected function buildRulesService(?DriveAgentConnectionAdapter $driveAdapter): AgentConnectionDriveRootRulesService
    {
        return new class ($driveAdapter) extends AgentConnectionDriveRootRulesService {
            public function __construct(protected ?DriveAgentConnectionAdapter $testDriveAdapter)
            {
            }

            protected function findDriveAdapter(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
            {
                return $this->testDriveAdapter;
            }
        };
    }
}
