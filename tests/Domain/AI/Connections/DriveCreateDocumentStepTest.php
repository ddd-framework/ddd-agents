<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionDriveStepsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * createGoogleDocument's step: a new native document in the target folder, filled in the same approved step (a sheet
 * with its rows from A1, a doc with its text); a folder outside the roots is refused.
 */
class DriveCreateDocumentStepTest extends UnitTestCase
{
    protected InMemoryAgentConnectionDriveStepsService $stepsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'root-a', 'name' => 'Vertrieb', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'outside', 'name' => 'Private', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
        ]]]);
        $this->stepsService = new InMemoryAgentConnectionDriveStepsService();
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 41;
        $this->agentConnection->displayName = 'Team drive';
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $this->agentConnection->accountId = 1;
        $this->agentConnection->scopeBoundaries = AgentConnectionScopeBoundaries::ofBoundaries(AgentConnectionScopeBoundary::of('FOLDER', 'root-a'));
    }

    public function testANewSheetIsCreatedWithItsRows(): void
    {
        $rows = [['Status', 'Personen'], ['Gewonnen', 80], ['Angebot offen', 120]];
        $sendResult = $this->stepsService->executeStep($this->buildCreate('root-a', 'Pipeline nach Status', AgentConnectionDriveItem::KIND_GOOGLE_SHEET, $rows));
        $newItemId = (string)$sendResult->externalId;
        self::assertNotSame('', $newItemId);
        $sheetRange = (new FakeAgentConnectionAdapter())->readSheetRange($newItemId, 'A1');
        self::assertSame('Gewonnen', (string)($sheetRange->rows[1][0] ?? ''), 'the rows land from A1');
        $children = array_map(static fn (AgentConnectionDriveItem $driveItem): string => $driveItem->name, (new FakeAgentConnectionAdapter())->listFolderChildren('root-a', null, 100)->getElements());
        self::assertContains('Pipeline nach Status', $children);
    }

    public function testAFolderOutsideTheRootsIsRefused(): void
    {
        $this->expectExceptionMessageMatches('/root|released|outside/i');
        $this->stepsService->executeStep($this->buildCreate('outside', 'X', AgentConnectionDriveItem::KIND_GOOGLE_SHEET, [['a']]));
    }

    /** @param array<int, array<int, mixed>> $rows */
    protected function buildCreate(string $folderId, string $name, string $kind, array $rows): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createGoogleDocument', 1, null);
        $stepArguments = AgentConnectionStepArguments::forDriveStep(AgentConnectionDriveStepsService::STEP_CREATE_DOCUMENT, range: 'A1', rowsJson: (string)json_encode($rows));
        $stepArguments->parentFolderId = $folderId;
        $stepArguments->itemId = $folderId;
        $stepArguments->fileName = $name;
        $stepArguments->documentKind = $kind;
        $agentConnectionOperation->stepArguments = $stepArguments;
        return $agentConnectionOperation;
    }
}
