<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\SignalSources\StepConfirmationConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The owner asks in a later message to change a waiting step ("send it in my name" to a reply that sends as someone
 * else); the typed message was judged NOT confirming the step, and the model calls the tool again with the changed
 * arguments. On both engines: the changed call is not held for the waiting step, its new step is stored and the step
 * the owner asked to change is SUPERSEDED — also when the target key changes with the arguments (a send keyed by its
 * content), so no card of the old step stays clickable beside the changed one. Without that signal in the turn the
 * call is held for the waiting step as before.
 */
class AgentStepConfirmationChangeRequestDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 120;

    protected const int OWNER_ACCOUNT_ID = 7;

    protected const int FIRST_TURN_MESSAGE_ID = 920;

    protected const int LATER_TURN_MESSAGE_ID = 925;

    /** The row index of the later turn's owner message in the loaded rows */
    protected const int LATER_TURN_ROW_INDEX = 30;

    protected const string TOOL_NAME = 'replyToTicket';

    protected AgentStepConfirmationsServiceWithScriptedRunsDouble $stepConfirmationsService;

    protected OwnerConsentsServiceHoldingStepsDouble $ownerConsentsService;

    protected AIConversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::CONVERSATION_ID, 'runState' => AIConversationRunState::IDLE]);
        $this->stepConfirmationsService = new AgentStepConfirmationsServiceWithScriptedRunsDouble();
        $this->replaceService(AgentStepConfirmationsService::class, $this->stepConfirmationsService);
        $this->ownerConsentsService = new OwnerConsentsServiceHoldingStepsDouble();
        $this->conversation = new AIConversation();
        $this->conversation->id = self::CONVERSATION_ID;
        $this->conversation->accountId = self::OWNER_ACCOUNT_ID;
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testTheChangedStepReplacesTheStepTheOwnerAskedToChange(): void
    {
        $firstVerdict = $this->holdInFirstTurn('Paul');
        $askedStepId = (int)$firstVerdict?->stepConfirmationId;
        $this->moveStepsBeforeTheLaterTurn();

        $changedVerdict = $this->holdInLaterTurn('Marius', $this->rowsOfLaterTurn($askedStepId));
        self::assertFalse($changedVerdict?->isHeldForEarlierWaitingStepOfSameTool, 'the changed call is not held for the step it changes');
        $changedStepId = (int)$changedVerdict?->stepConfirmationId;
        self::assertNotSame($askedStepId, $changedStepId, 'the changed step is a step of its own');
        self::assertSame(AgentStepConfirmation::STATUS_SUPERSEDED, $this->findStep($askedStepId)?->status, 'the old card no longer runs');
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->findStep($changedStepId)?->status);
        self::assertSame(2, $this->countStepRows());
    }

    public function testWithoutTheSignalTheCallIsHeldForTheWaitingStep(): void
    {
        $firstVerdict = $this->holdInFirstTurn('Paul');
        $waitingStepId = (int)$firstVerdict?->stepConfirmationId;
        $this->moveStepsBeforeTheLaterTurn();

        $heldVerdict = $this->holdInLaterTurn('Marius', $this->rowsOfLaterTurn(null));
        self::assertTrue($heldVerdict?->isHeldForEarlierWaitingStepOfSameTool);
        self::assertSame($waitingStepId, $heldVerdict->stepConfirmationId);
        self::assertSame([AgentStepConfirmation::STATUS_OPEN], $this->findStepStatuses(), 'nothing stored, nothing superseded');
    }

    public function testASignalAboutAnotherStepSupersedesNothing(): void
    {
        $firstVerdict = $this->holdInFirstTurn('Paul');
        $waitingStepId = (int)$firstVerdict?->stepConfirmationId;
        $this->moveStepsBeforeTheLaterTurn();

        $heldVerdict = $this->holdInLaterTurn('Marius', $this->rowsOfLaterTurn($waitingStepId + 1000));
        self::assertTrue($heldVerdict?->isHeldForEarlierWaitingStepOfSameTool);
        self::assertSame([AgentStepConfirmation::STATUS_OPEN], $this->findStepStatuses());
    }

    public function testTheStepNumberIsReadFromTheSignalText(): void
    {
        $signalText = sprintf(AgentStepConfirmationsService::SIGNAL_NOT_CONFIRMED_BY_MESSAGE, 976, 'send this reply as Paul');
        self::assertSame(976, AgentStepConfirmationsService::findStepIdOfNotConfirmedSignalText($signalText));
        self::assertSame(976, AgentStepConfirmationsService::findStepIdOfNotConfirmedSignalText(str_replace("'", '&#039;', $signalText)), 'read after a sanitized apostrophe');
        self::assertNull(AgentStepConfirmationsService::findStepIdOfNotConfirmedSignalText(
            sprintf(AgentStepConfirmationsService::SIGNAL_SEVERAL_STEPS_NOT_CONFIRMED_BY_MESSAGE, 2, '#1 a · #2 b')
        ), 'the several-steps form names no single step');
    }

    protected function holdInFirstTurn(string $sender): ?OwnerConsentVerdict
    {
        return $this->ownerConsentsService->holdStep(
            $this->provenanceOf($sender, self::FIRST_TURN_MESSAGE_ID, 'first', '-30 minutes', new AIConversationMessages()),
            $this->conversation,
            $this->requestOf($sender)
        );
    }

    protected function holdInLaterTurn(string $sender, AIConversationMessages $rowsOfTheTurn): ?OwnerConsentVerdict
    {
        return $this->ownerConsentsService->holdStepWithRows(
            $this->provenanceOf($sender, self::LATER_TURN_MESSAGE_ID, 'changed', '-1 minute', $rowsOfTheTurn),
            $this->conversation,
            $this->requestOf($sender),
            $rowsOfTheTurn
        );
    }

    /** The later turn: the owner's message and, with `$notConfirmedStepId`, the signal that it did not confirm that step */
    protected function rowsOfLaterTurn(?int $notConfirmedStepId): AIConversationMessages
    {
        $rows = new AIConversationMessages();
        $ownerRow = new AIConversationMessage();
        $ownerRow->id = self::LATER_TURN_MESSAGE_ID;
        $ownerRow->role = AIConversationMessage::ROLE_USER;
        $ownerRow->authorType = AIConversationMessage::AUTHOR_USER;
        $ownerRow->messageType = AIConversationMessage::MESSAGE_TEXT;
        $ownerRow->message = 'Sende das in meinem Namen.';
        $ownerRow->indexInConversation = self::LATER_TURN_ROW_INDEX;
        $rows->add($ownerRow);
        if ($notConfirmedStepId !== null) {
            $signalRow = new AIConversationMessage();
            $signalRow->role = AIConversationMessage::ROLE_SYSTEM;
            $signalRow->messageType = AIConversationMessage::MESSAGE_SIGNAL;
            $signalRow->signalSource = StepConfirmationConversationSignalSource::STEP_NOT_CONFIRMED_BY_MESSAGE->value;
            $signalRow->message = sprintf(AgentStepConfirmationsService::SIGNAL_NOT_CONFIRMED_BY_MESSAGE, $notConfirmedStepId, 'send this reply as Paul');
            $signalRow->indexInConversation = self::LATER_TURN_ROW_INDEX + 1;
            $rows->add($signalRow);
        }
        return $rows;
    }

    protected function moveStepsBeforeTheLaterTurn(): void
    {
        $sqlDialect = $this->getSqlDialect();
        $storedAt = (new DateTime())->modify('-20 minutes')->format('Y-m-d H:i:s');
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE ' . $sqlDialect->quote(DBAgentStepConfirmationModel::getTableName()) . ' SET ' . $sqlDialect->quote('created') . ' = ?, '
            . $sqlDialect->quote('updated') . ' = ? WHERE ' . $sqlDialect->quote('aiConversationId') . ' = ?',
            [$storedAt, $storedAt, self::CONVERSATION_ID]
        );
        DoctrineEntityRegistry::clear();
    }

    protected function countStepRows(): int
    {
        $sqlDialect = $this->getSqlDialect();
        return (int)$this->getDatabaseConnection()->fetchOne(
            'SELECT COUNT(*) FROM ' . $sqlDialect->quote(DBAgentStepConfirmationModel::getTableName()) . ' WHERE ' . $sqlDialect->quote('aiConversationId') . ' = ?',
            [self::CONVERSATION_ID]
        );
    }

    /** @return string[] The statuses of the conversation's steps, in id order */
    protected function findStepStatuses(): array
    {
        $sqlDialect = $this->getSqlDialect();
        return array_map('strval', $this->getDatabaseConnection()->fetchFirstColumn(
            'SELECT ' . $sqlDialect->quote('status') . ' FROM ' . $sqlDialect->quote(DBAgentStepConfirmationModel::getTableName())
            . ' WHERE ' . $sqlDialect->quote('aiConversationId') . ' = ? ORDER BY ' . $sqlDialect->quote('id'),
            [self::CONVERSATION_ID]
        ));
    }

    protected function findStep(int $stepConfirmationId): ?AgentStepConfirmation
    {
        DoctrineEntityRegistry::clear();
        return $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId);
    }

    /** A call of the reply tool in the turn of owner message `$sourceMessageId`, with the turn's loaded rows */
    protected function provenanceOf(
        string $sender,
        int $sourceMessageId,
        string $callLabel,
        string $ownerMessageTime,
        AIConversationMessages $rowsOfTheTurn
    ): AgentToolCallProvenance {
        $sourceUserMessage = new AIConversationMessage();
        $sourceUserMessage->id = $sourceMessageId;
        $sourceUserMessage->changeHistory = new ChangeHistory();
        $sourceUserMessage->changeHistory->createdTime = (new DateTime())->modify($ownerMessageTime);
        $callProvenance = new AgentToolCallProvenance(conversationId: self::CONVERSATION_ID, toolName: self::TOOL_NAME);
        $callProvenance->sourceUserMessage = $sourceUserMessage;
        $callProvenance->toolCallId = 'call_' . md5($callLabel . $sender);
        $callProvenance->toolPackageClass = 'App\\Presentation\\Mcp\\Support\\SupportMCPPackage';
        $callProvenance->toolArguments = ['ticketId' => 13777, 'sender' => $sender, 'text' => 'Hallo, ja.'];
        $callProvenance->conversationMessages = $rowsOfTheTurn;
        return $callProvenance;
    }

    /** A send whose target key changes with its arguments (keyed by its content, as a connection send is) */
    protected function requestOf(string $sender): OwnerConsentRequest
    {
        return OwnerConsentRequest::forAction(
            self::TOOL_NAME,
            'SUPPORT_REPLY',
            'send this reply as ' . $sender . ' on ticket #13777',
            'the customer reads the reply in the app',
            'reply:13777:' . $sender
        );
    }
}
