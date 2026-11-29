<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * Every file write through a connection carries, from the gate and not from the tool, the line that names account,
 * connection, drive and target path: the owner's yes and the approval request show where the file lands.
 */
class AgentConnectionFileTargetLineTest extends UnitTestCase
{
    protected AgentConnectionOperationsService $operationsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'root-vertrieb', 'name' => 'Vertrieb', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['my-drive'], 'version' => '1'],
            ['id' => 'folder-vertraege', 'name' => 'Verträge', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['root-vertrieb'], 'version' => '1'],
            ['id' => 'file-preisblatt', 'name' => 'Preisblatt.pdf', 'mimeType' => 'application/pdf', 'parents' => ['root-vertrieb'], 'version' => '5'],
            ['id' => 'shared-marketing', 'name' => 'Marketing', 'mimeType' => 'application/vnd.google-apps.folder', 'driveId' => 'shared-marketing', 'version' => '1'],
            ['id' => 'folder-kampagnen', 'name' => 'Kampagnen 2027', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['shared-marketing'], 'driveId' => 'shared-marketing', 'version' => '1'],
        ]]]);
        $this->operationsService = new class () extends AgentConnectionOperationsService {
            protected function findDriveAdapterOfConnection(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
            {
                return new FakeAgentConnectionAdapter();
            }
        };
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 6;
        $this->agentConnection->displayName = 'Test-Postfach';
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->externalAddress = 'owner@fake.invalid';
    }

    public function testAnUploadNamesAccountConnectionDriveAndThePathBelowMyDrive(): void
    {
        $agentConnectionOperation = $this->buildFileOperation(AgentConnectionAction::OPERATION_CREATE, 'Create file Kickoff.txt in folder folder-vertraege');
        $agentConnectionOperation->stepArguments->parentFolderId = 'folder-vertraege';
        $agentConnectionOperation->stepArguments->fileName = 'Kickoff.txt';

        $this->operationsService->addFileTargetLine($agentConnectionOperation);

        self::assertSame(
            "Create file Kickoff.txt in folder folder-vertraege\nWhere: account owner@fake.invalid · connection Test-Postfach · drive My Drive · target Vertrieb/Verträge/Kickoff.txt",
            $agentConnectionOperation->approvalSummary,
            'a folder id alone tells the owner nothing'
        );
    }

    public function testAWriteIntoASharedDriveNamesThatDrive(): void
    {
        $agentConnectionOperation = $this->buildFileOperation(AgentConnectionAction::OPERATION_CREATE, '');
        $agentConnectionOperation->stepArguments->parentFolderId = 'folder-kampagnen';
        $agentConnectionOperation->stepArguments->fileName = 'Plan.txt';

        $this->operationsService->addFileTargetLine($agentConnectionOperation);

        self::assertSame('Where: account owner@fake.invalid · connection Test-Postfach · drive Marketing · target Kampagnen 2027/Plan.txt', $agentConnectionOperation->approvalSummary, 'even a tool that wrote no summary gets the line');
    }

    public function testAReplaceNamesTheItemsOwnPlace(): void
    {
        $agentConnectionOperation = $this->buildFileOperation(AgentConnectionAction::OPERATION_UPDATE, 'Replace the content');
        $agentConnectionOperation->stepArguments->itemId = 'file-preisblatt';

        $this->operationsService->addFileTargetLine($agentConnectionOperation);

        self::assertStringEndsWith('· drive My Drive · target Vertrieb/Preisblatt.pdf', $agentConnectionOperation->approvalSummary);
    }

    public function testReadsApprovedRequestsAndOtherCapabilitiesGetNoLine(): void
    {
        $readOperation = $this->buildFileOperation(AgentConnectionAction::OPERATION_READ, 'Read');
        $readOperation->stepArguments->itemId = 'file-preisblatt';
        $this->operationsService->addFileTargetLine($readOperation);
        self::assertSame('Read', $readOperation->approvalSummary);

        $approvedOperation = $this->buildFileOperation(AgentConnectionAction::OPERATION_CREATE, 'Shown before');
        $approvedOperation->approvedRequestId = 9;
        $this->operationsService->addFileTargetLine($approvedOperation);
        self::assertSame('Shown before', $approvedOperation->approvalSummary);

        $mailOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_SEND, 'sendMail', 1, null);
        $mailOperation->approvalSummary = 'Send';
        $this->operationsService->addFileTargetLine($mailOperation);
        self::assertSame('Send', $mailOperation->approvalSummary);
    }

    public function testTheLineIsAddedOnce(): void
    {
        $agentConnectionOperation = $this->buildFileOperation(AgentConnectionAction::OPERATION_CREATE, 'Create');
        $agentConnectionOperation->stepArguments->parentFolderId = 'root-vertrieb';
        $agentConnectionOperation->stepArguments->fileName = 'Kickoff.txt';
        $this->operationsService->addFileTargetLine($agentConnectionOperation);
        $this->operationsService->addFileTargetLine($agentConnectionOperation);

        self::assertSame(1, substr_count($agentConnectionOperation->approvalSummary, 'Where: '));
    }

    protected function buildFileOperation(string $operation, string $approvalSummary): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, $operation, 'createFile', 1, null);
        $agentConnectionOperation->approvalSummary = $approvalSummary;
        return $agentConnectionOperation;
    }
}
