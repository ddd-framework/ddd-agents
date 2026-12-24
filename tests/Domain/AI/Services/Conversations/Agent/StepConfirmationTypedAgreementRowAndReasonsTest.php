<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The parts of the owner's typed agreement that do not depend on the loaded rows of a turn: the row of a step's tool
 * call kept on the step (beside its target text, a step stored before reads as unknown), the reason why a turn's first
 * row is no owner message to judge, and the trace's name of a step's outcome the owner's message confirmed.
 */
class StepConfirmationTypedAgreementRowAndReasonsTest extends UnitTestCase
{
    public function testAStepKeepsTheRowOfItsToolCallBesideTheTargetText(): void
    {
        $agentStepConfirmation = $this->buildStep();
        $agentStepConfirmation->toolCallMessageIndex = 3;
        $repository = new DBAgentStepConfirmation();
        $repository->mapToRepository($agentStepConfirmation);
        /** @var DBAgentStepConfirmationModel $model */
        $model = $repository->getOrmInstance();
        self::assertSame(['index' => 3], $model->targetText[DBAgentStepConfirmation::TARGET_TEXT_TOOL_CALL_ROW_KEY]);
        self::assertFalse(property_exists(DBAgentStepConfirmationModel::class, 'toolCallMessageIndex'), 'no column of its own');

        $readStep = $this->mapToEntity($model->targetText);
        self::assertSame(3, $readStep->toolCallMessageIndex);
        self::assertNull($readStep->targetText ?? null, 'the side key is no target text');

        self::assertNull($this->mapToEntity(null)->toolCallMessageIndex, 'a step stored before reads as unknown');
        self::assertNull($this->mapToEntity([DBAgentStepConfirmation::TARGET_TEXT_TOOL_CALL_ROW_KEY => ['index' => 'x']])->toolCallMessageIndex, 'an odd value reads as unknown');
    }

    public function testTheReasonWhyATurnsFirstRowIsNoOwnerMessageToJudge(): void
    {
        self::assertNull(AgentStepConfirmationsService::findTypedAgreementOwnerRowRejection($this->buildConversation('ja')));
        self::assertSame(
            AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_OWNER_MESSAGE_TOO_LONG,
            AgentStepConfirmationsService::findTypedAgreementOwnerRowRejection($this->buildConversation(str_repeat('Weitergeleitete Mail. ', 20)))
        );

        $answeredConversation = $this->buildConversation('ja');
        $answerRow = $this->buildRow(10, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, 'Erledigt.');
        $answeredConversation->messages->add($answerRow);
        self::assertSame(AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_ALREADY_ANSWERED, AgentStepConfirmationsService::findTypedAgreementOwnerRowRejection($answeredConversation));

        $markReasons = [
            'markOwnerMessageWrittenByPlatform' => AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_WRITTEN_BY_PLATFORM,
            'markOwnerMessageAsVoiceTranscript' => AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_VOICE_TRANSCRIPT,
            'markOwnerMessageSecurityFiltered' => AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_SECURITY_FILTERED,
        ];
        foreach ($markReasons as $markMethod => $expectedReason) {
            $conversation = $this->buildConversation('ja');
            $agentWorkingState = new AgentWorkingState();
            $agentWorkingState->$markMethod(9);
            $conversation->agentWorkingState = $agentWorkingState;
            self::assertSame($expectedReason, AgentStepConfirmationsService::findTypedAgreementOwnerRowRejection($conversation), $markMethod);
            self::assertNull(AgentStepConfirmationsService::findTypedAgreementOwnerRow($conversation));
        }

        $signalStartedConversation = $this->buildConversation('ja');
        $signalRow = $this->buildRow(10, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'a sub-agent ended');
        $signalRow->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $signalRow->signalSource = AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED;
        $signalStartedConversation->messages->add($signalRow);
        self::assertSame(AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_NOT_OWNER_MESSAGE, AgentStepConfirmationsService::findTypedAgreementOwnerRowRejection($signalStartedConversation));

        // the compacted turn loads only the owner's row: it is still the message to judge
        self::assertSame(9, AgentStepConfirmationsService::findTypedAgreementOwnerRow($this->buildConversation('ja'))?->indexInConversation);
    }

    public function testTheTraceNamesAStepTheOwnersMessageConfirmedAfterTheMessage(): void
    {
        foreach ([
            sprintf(AgentStepConfirmationsService::SIGNAL_EXECUTED_BY_MESSAGE, 7, 12, 'delete folder (old) Altakten', 'done'),
            sprintf(AgentStepConfirmationsService::SIGNAL_FAILED_BY_MESSAGE, 7, 12, 'delete folder Altakten', 'timeout'),
            sprintf(AgentStepConfirmationsService::SIGNAL_CHANGED_BY_MESSAGE, 7, 12, 'delete folder Altakten', 'a', 'b'),
            mb_substr(sprintf(AgentStepConfirmationsService::SIGNAL_EXECUTED_BY_MESSAGE, 7, 12, 'delete folder Altakten', str_repeat('x', 3000)), 0, 200),
        ] as $signalText) {
            self::assertTrue(AgentStepConfirmationsService::isSignalTextOfStepConfirmedByMessage($signalText), $signalText);
        }
        foreach ([
            sprintf(AgentStepConfirmationsService::SIGNAL_EXECUTED, 7, 12, 'delete folder Altakten', 'done'),
            sprintf(AgentStepConfirmationsService::SIGNAL_FAILED, 7, 12, 'delete folder Altakten', 'timeout'),
            sprintf(AgentStepConfirmationsService::SIGNAL_DISCARDED, 7, 12, 'delete folder Altakten'),
        ] as $clickSignalText) {
            self::assertFalse(AgentStepConfirmationsService::isSignalTextOfStepConfirmedByMessage($clickSignalText), $clickSignalText);
        }
        self::assertSame('step confirmed by message', AgentStepConfirmationsService::TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE, 'the web client names it by this kind');
    }

    /** A compacted conversation's turn: only the owner's message (row 9) above the cover edge is loaded */
    public function testAYesAnAdminTypedInTheAdminConsoleIsATypedAgreement(): void
    {
        $conversation = $this->buildConversation('ja');
        $conversation->messages->getRowsSortedByIndex()[0]->ownerDevice = \DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice::adminConsole();
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->markOwnerMessageOperatedByAdmin(9, 900, 99);
        $conversation->agentWorkingState = $agentWorkingState;
        self::assertNull(AgentStepConfirmationsService::findTypedAgreementOwnerRowRejection($conversation));
    }

    protected function buildConversation(string $ownerMessage): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->accountId = 7;
        $messages = new AIConversationMessages();
        $ownerRow = $this->buildRow(9, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, $ownerMessage);
        $messages->add($ownerRow);
        $conversation->messages = $messages;
        return $conversation;
    }

    protected function buildStep(): AgentStepConfirmation
    {
        $agentStepConfirmation = new AgentStepConfirmation();
        $agentStepConfirmation->id = 12;
        $agentStepConfirmation->accountId = 7;
        $agentStepConfirmation->aiConversationId = 71;
        $agentStepConfirmation->toolName = 'deleteDriveFolder';
        $agentStepConfirmation->toolCallId = 'call_delete_altakten';
        $agentStepConfirmation->targetLine = 'delete folder Altakten';
        $agentStepConfirmation->consequenceLine = 'the folder is gone for good';
        $agentStepConfirmation->targetKey = 'folder:altakten';
        $agentStepConfirmation->targetText = null;
        return $agentStepConfirmation;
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

    protected function mapToEntity(mixed $storedTargetText): AgentStepConfirmation
    {
        $model = new DBAgentStepConfirmationModel();
        $model->id = 12;
        $model->accountId = 7;
        $model->aiConversationId = 71;
        $model->toolName = 'deleteDriveFolder';
        $model->status = AgentStepConfirmation::STATUS_OPEN;
        $model->targetText = $storedTargetText;
        $repository = new DBAgentStepConfirmation();
        (new \ReflectionProperty($repository, 'ormInstance'))->setValue($repository, $model);
        $readStep = $repository->mapToEntity(false);
        self::assertInstanceOf(AgentStepConfirmation::class, $readStep);
        return $readStep;
    }
}
