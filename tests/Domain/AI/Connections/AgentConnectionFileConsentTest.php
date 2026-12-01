<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepArguments;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentDialogueLine;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\AskOwnerQuestion;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\AskOwnerQuestionOption;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\AskOwnerTool;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetOrigin;
use DDD\Domain\AI\Entities\Conversations\Widgets\OwnerQuestionConversationWidget;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\Fake\FakeAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveStepsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The owner-consent step of a file write names it in the owner's terms (file, text, folder and drive by name, and what
 * follows), never by an id and a content dump (a clear explanation and a yes scored 0.09–0.68 on
 * "step explained"). A new text file whose name, whole text and drive the agent showed — in its text or in its own
 * askOwner question — before the owner's answer carries that row as the evidence; the owner's yes stays the model's call.
 */
class AgentConnectionFileConsentTest extends UnitTestCase
{
    protected const string FILE_NAME = 'schreibtest.txt';

    protected const string FILE_TEXT = 'Schreibtest, kann gelöscht werden';

    protected AgentConnectionOperationsService $operationsService;

    protected AgentConnection $agentConnection;

    protected function setUp(): void
    {
        FakeAgentConnectionAdapter::reset();
        FakeAgentConnectionAdapter::seed(['drive' => ['items' => [
            ['id' => 'shared-team', 'name' => 'Team-Ablage', 'mimeType' => 'application/vnd.google-apps.folder', 'driveId' => 'shared-team', 'version' => '1'],
            ['id' => 'folder-berichte', 'name' => 'Berichte', 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => ['shared-team'], 'driveId' => 'shared-team', 'version' => '1'],
            ['id' => 'file-alt', 'name' => 'alt.txt', 'mimeType' => 'text/plain', 'parents' => ['folder-berichte'], 'driveId' => 'shared-team', 'version' => '2'],
        ]]]);
        $this->operationsService = new class () extends AgentConnectionOperationsService {
            protected function findDriveAdapterOfConnection(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
            {
                return new FakeAgentConnectionAdapter();
            }
        };
        $this->agentConnection = AgentConnection::newInstance();
        $this->agentConnection->id = 6;
        $this->agentConnection->displayName = 'Büro';
        $this->agentConnection->provider = AgentConnection::PROVIDER_FAKE;
        $this->agentConnection->externalAddress = 'owner@fake.invalid';
    }

    public function testANewFileIsNamedByFileTextAndDriveWithItsConsequence(): void
    {
        $agentConnectionOperation = $this->buildCreate('shared-team', null);

        $this->operationsService->addFileTargetLine($agentConnectionOperation);

        self::assertSame('create the text file "schreibtest.txt" with the text "Schreibtest, kann gelöscht werden" in the drive "Team-Ablage"', $agentConnectionOperation->consentStepLine, 'no folder id, the drive by its name');
        self::assertSame('the new file stays in that drive until someone deletes it', $agentConnectionOperation->consentConsequenceLine, 'a consequence, not the file\'s text');
        self::assertStringContainsString('Where: account owner@fake.invalid · connection Büro · drive Team-Ablage · target schreibtest.txt', $agentConnectionOperation->approvalSummary, 'the approval request keeps its target line');
    }

    public function testAFileInASubfolderNamesThePathAndALongTextItsStart(): void
    {
        $agentConnectionOperation = $this->buildCreate('folder-berichte', null);
        $agentConnectionOperation->stepArguments->fileText = str_repeat('x', AgentConnectionOperationsService::CONSENT_FILE_TEXT_CHARACTERS + 50);

        $this->operationsService->addFileTargetLine($agentConnectionOperation);

        self::assertStringEndsWith('…" in the folder "Berichte" of the drive "Team-Ablage"', (string)$agentConnectionOperation->consentStepLine);
    }

    public function testTrashRenameAndMoveNameTheItemByItsName(): void
    {
        $trashOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_DELETE, AgentConnectionDriveStepsService::STEP_TRASH);
        $this->operationsService->addFileTargetLine($trashOperation);
        self::assertSame('move "alt.txt" from the folder "Berichte" of the drive "Team-Ablage" to the trash', $trashOperation->consentStepLine);
        self::assertStringContainsString('can still be restored', (string)$trashOperation->consentConsequenceLine);

        $renameOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_UPDATE, AgentConnectionDriveStepsService::STEP_RENAME);
        $renameOperation->stepArguments->fileName = 'neu.txt';
        $this->operationsService->addFileTargetLine($renameOperation);
        self::assertSame('rename "alt.txt" in the folder "Berichte" of the drive "Team-Ablage" to "neu.txt"', $renameOperation->consentStepLine, 'the old name from the provider, the new one from the step');

        $moveOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_UPDATE, AgentConnectionDriveStepsService::STEP_MOVE);
        $moveOperation->stepArguments->parentFolderId = 'shared-team';
        $this->operationsService->addFileTargetLine($moveOperation);
        self::assertSame('move "alt.txt" into the drive "Team-Ablage"', $moveOperation->consentStepLine);
    }

    public function testAnotherFileStepKeepsTheApprovalLines(): void
    {
        $agentConnectionOperation = $this->buildDriveStep(AgentConnectionAction::OPERATION_UPDATE, AgentConnectionDriveStepsService::STEP_REPLACE_CONTENT);

        $this->operationsService->addFileTargetLine($agentConnectionOperation);

        self::assertNull($agentConnectionOperation->consentStepLine);
        self::assertNull($agentConnectionOperation->consentConsequenceLine);
    }

    public function testTheAgentsTextThatNamedFileTextAndDriveIsTheEvidence(): void
    {
        $agentConnectionOperation = $this->buildCreate('shared-team', 'Ich lege die Datei „schreibtest.txt“ mit dem Inhalt „Schreibtest, kann gelöscht werden“ in der Ablage **Team-Ablage** an. Passt das?');

        self::assertSame(1, $this->operationsService->findShownContentMessageIndex($agentConnectionOperation));
    }

    public function testATextThatLeavesOutTheTextOrTheDriveIsNoEvidence(): void
    {
        $withoutText = $this->buildCreate('shared-team', 'Ich lege die Datei schreibtest.txt mit dem genannten Inhalt in der Ablage Team-Ablage an.');
        self::assertNull($this->operationsService->findShownContentMessageIndex($withoutText), 'the owner never saw the text');

        $otherDrive = $this->buildCreate('shared-team', 'Ich lege schreibtest.txt mit „Schreibtest, kann gelöscht werden“ in der Ablage Privat an.');
        self::assertNull($this->operationsService->findShownContentMessageIndex($otherDrive), 'the owner saw another place');

        $longText = $this->buildCreate('shared-team', 'egal');
        $longText->stepArguments->fileText = str_repeat('y', AgentConnectionOperationsService::MAXIMUM_SHOWN_FILE_TEXT_CHARACTERS + 1);
        self::assertNull($this->operationsService->findShownContentMessageIndex($longText), 'a long text is left to the decision model');
    }

    public function testTheAgentsOwnAskOwnerQuestionIsTheEvidenceAndTheDialogueCarriesIt(): void
    {
        $agentConnectionOperation = $this->buildCreate('shared-team', 'Die Datei ist noch nicht angelegt; die Frage steht unten.');
        $messages = $agentConnectionOperation->callProvenance->conversationMessages;
        $widgetRow = $this->buildQuestionRow(2, 'Soll ich „schreibtest.txt“ mit „Schreibtest, kann gelöscht werden“ in „Team-Ablage“ anlegen?', ConversationWidgetOrigin::tool(AskOwnerTool::NAME));
        $messages->add($widgetRow);
        $this->moveOwnerRowTo($agentConnectionOperation, 3, 'Ja, anlegen');

        self::assertSame(2, $this->operationsService->findShownContentMessageIndex($agentConnectionOperation), 'the question the agent wrote');

        $request = OwnerConsentRequest::forAction('createFile', 'create through Büro', 'create the text file', 'the new file stays', 'hash');
        $request->shownContentMessageIndex = 2;
        $ownerConsentsService = $this->getOwnerConsentsService();
        $dialogue = $ownerConsentsService->buildOwnerConsentDialogue($messages, 0, null);
        self::assertTrue($ownerConsentsService->addShownContentLine($dialogue, $messages, $request), 'the widget the owner answered is the shown content');
        $widgetLines = array_filter($dialogue->getElements(), static fn (OwnerConsentDialogueLine $dialogueLine): bool => $dialogueLine->speaker === OwnerConsentDialogueLine::SPEAKER_WIDGET);
        self::assertCount(1, $widgetLines, 'the answered widget is not added twice');
    }

    public function testAQuestionWidgetAnotherToolWroteIsNoEvidence(): void
    {
        $agentConnectionOperation = $this->buildCreate('shared-team', 'Hier ist die Frage.');
        $messages = $agentConnectionOperation->callProvenance->conversationMessages;
        $widgetRow = $this->buildQuestionRow(2, 'Soll ich „schreibtest.txt“ mit „Schreibtest, kann gelöscht werden“ in „Team-Ablage“ anlegen?', ConversationWidgetOrigin::tool('otherTool'));
        $messages->add($widgetRow);
        $this->moveOwnerRowTo($agentConnectionOperation, 3, 'Ja');

        self::assertNull($this->operationsService->findShownContentMessageIndex($agentConnectionOperation));

        $request = OwnerConsentRequest::forAction('createFile', 'create through Büro', 'create the text file', 'the new file stays', 'hash');
        $request->shownContentMessageIndex = 2;
        $dialogue = $this->getOwnerConsentsService()->buildOwnerConsentDialogue($messages, 0, null);
        $linesBefore = $dialogue->count();
        $this->getOwnerConsentsService()->addShownContentLine($dialogue, $messages, $request);
        self::assertSame($linesBefore, $dialogue->count(), 'no line is added for a widget another tool wrote');
    }

    protected function buildCreate(string $parentFolderId, ?string $shownText): AgentConnectionOperation
    {
        $messages = new AIConversationMessages();
        $requestRow = $this->buildRow(0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'Leg mir eine Testdatei an.');
        $messages->add($requestRow);
        $shownRow = $this->buildRow(1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, $shownText ?? 'Mach ich.');
        $messages->add($shownRow);
        $ownerRow = $this->buildRow(2, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'Ja');
        $messages->add($ownerRow);
        $callProvenance = new AgentToolCallProvenance(sourceUserMessage: $ownerRow, conversationId: 71, conversationMessages: $messages);
        $agentConnectionOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionAction::OPERATION_CREATE, 'createFile', 1, $callProvenance);
        $agentConnectionOperation->approvalSummary = 'Create file ' . self::FILE_NAME . ' in folder ' . $parentFolderId;
        $agentConnectionOperation->stepArguments->fileName = self::FILE_NAME;
        $agentConnectionOperation->stepArguments->fileText = self::FILE_TEXT;
        $agentConnectionOperation->stepArguments->parentFolderId = $parentFolderId;
        return $agentConnectionOperation;
    }

    protected function buildDriveStep(string $operation, string $stepKind): AgentConnectionOperation
    {
        $agentConnectionOperation = AgentConnectionOperation::create($this->agentConnection, AgentConnectionPermission::CAPABILITY_FILES, $operation, 'driveStep', 1, null);
        $agentConnectionOperation->stepArguments = AgentConnectionStepArguments::forDriveStep($stepKind);
        $agentConnectionOperation->stepArguments->itemId = 'file-alt';
        return $agentConnectionOperation;
    }

    /** The owner's answer moves behind a widget row: the old owner row is dropped, the new one is the call's source */
    protected function moveOwnerRowTo(AgentConnectionOperation $agentConnectionOperation, int $index, string $text): void
    {
        $messages = $agentConnectionOperation->callProvenance->conversationMessages;
        foreach ($messages->getElements() as $row) {
            if ($row->indexInConversation === 2 && $row->role === AIConversationMessage::ROLE_USER) {
                $messages->remove($row);
            }
        }
        $ownerRow = $this->buildRow($index, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, $text);
        $messages->add($ownerRow);
        $agentConnectionOperation->callProvenance = new AgentToolCallProvenance(sourceUserMessage: $ownerRow, conversationId: 71, conversationMessages: $messages);
    }

    protected function buildQuestionRow(int $index, string $question, ConversationWidgetOrigin $conversationWidgetOrigin): AIConversationMessage
    {
        $askOwnerQuestion = new AskOwnerQuestion();
        $askOwnerQuestion->question = $question;
        $askOwnerQuestion->options = [AskOwnerQuestionOption::forLabelAndDescription('Ja, anlegen', null), AskOwnerQuestionOption::forLabelAndDescription('Nein', null)];
        $widgetRow = $this->buildRow($index, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_TOOL, OwnerQuestionConversationWidget::forAskOwnerQuestion($askOwnerQuestion)->buildWidgetRowEmittedBy($conversationWidgetOrigin));
        $widgetRow->messageType = AIConversationMessage::MESSAGE_TOOL_MESSAGE;
        return $widgetRow;
    }

    protected function buildRow(int $index, string $role, string $authorType, string $text): AIConversationMessage
    {
        $row = AIConversationMessage::newInstance();
        $row->indexInConversation = $index;
        $row->role = $role;
        $row->authorType = $authorType;
        $row->messageType = AIConversationMessage::MESSAGE_TEXT;
        $row->message = $text;
        return $row;
    }

    protected function getOwnerConsentsService(): OwnerConsentsService
    {
        /** @var OwnerConsentsService $ownerConsentsService */
        $ownerConsentsService = DDDService::instance()->getService(OwnerConsentsService::class);
        return $ownerConsentsService;
    }
}
