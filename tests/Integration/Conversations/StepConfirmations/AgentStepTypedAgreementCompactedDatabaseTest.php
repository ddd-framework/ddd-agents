<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\AgentDecisionModelSettings;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNode;
use DDD\Domain\AI\Entities\Conversations\Compaction\AIConversationCompactionNodes;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\SignalSources\StepConfirmationConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The owner's typed agreement in a COMPACTED conversation, on both engines: the step's card (its tool call, row 3) lies
 * below the compaction cover edge (rows 0–8), so the turn of the owner's new message (row 9) loads only that row. The
 * step's row is found all the same — stored on the step when it was stored, else read by its tool call id — and the
 * dialogue reads the agent's text right before the owner's message from the stored rows. Every exit before the
 * decision while a step waits records its reason as a turn event.
 */
class AgentStepTypedAgreementCompactedDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 310;

    protected const int OWNER_ACCOUNT_ID = 7;

    protected const int STEP_ROW_INDEX = 3;

    protected const int AGENT_TEXT_ROW_INDEX = 8;

    protected const int OWNER_ROW_INDEX = 9;

    protected const string TOOL_CALL_ID = 'call_altakten';

    protected AgentStepConfirmationsServiceConfirmingByMessageDouble $stepConfirmationsService;

    protected OwnerConsentsServiceScriptingTypedAgreementDouble $ownerConsentsService;

    protected AIConversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::CONVERSATION_ID, 'runState' => AIConversationRunState::IDLE]);
        $this->stepConfirmationsService = new AgentStepConfirmationsServiceConfirmingByMessageDouble();
        $this->replaceService(AgentStepConfirmationsService::class, $this->stepConfirmationsService);
        $this->ownerConsentsService = new OwnerConsentsServiceScriptingTypedAgreementDouble();
        $this->replaceService(OwnerConsentsService::class, $this->ownerConsentsService);
        $this->conversation = new AIConversation();
        $this->conversation->id = self::CONVERSATION_ID;
        $this->conversation->accountId = self::OWNER_ACCOUNT_ID;
        OwnerConsentSettings::useForCurrentProcess(OwnerConsentSettings::fromConfigNode(['stepConfirmation' => ['byButtonInChat' => true, 'typedAgreementAlsoConfirms' => true]]));
    }

    protected function onTearDown(): void
    {
        OwnerConsentSettings::useForCurrentProcess(null);
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testANewStepKeepsTheRowOfItsToolCall(): void
    {
        $this->insertStoredRowsBeforeTheOwnerMessage('Der Schritt wartet oben auf deinen Klick.');

        $stepConfirmationId = $this->storeStep();

        self::assertSame(['index' => self::STEP_ROW_INDEX], $this->findStoredTargetText($stepConfirmationId)[DBAgentStepConfirmation::TARGET_TEXT_TOOL_CALL_ROW_KEY]);
        self::assertSame(self::STEP_ROW_INDEX, $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId)?->toolCallMessageIndex);
    }

    public function testAPlainYesAfterTheCompactionRunsTheStep(): void
    {
        $this->insertStoredRowsBeforeTheOwnerMessage('Der Schritt wartet oben auf deinen Klick.');
        $stepConfirmationId = $this->storeStep();
        $this->loadOnlyTheOwnerMessageAboveTheCoverEdge('das braucht den klick nicht mehr, du kannst das einfach ausführen.');

        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));

        self::assertSame(['WIDGET@3 ASSISTANT@8 OWNER@9'], $this->ownerConsentsService->askedDialogues, 'the card, the agent\'s text read from the stored rows, the owner');
        self::assertSame('Der Schritt wartet oben auf deinen Klick.', $this->ownerConsentsService->askedDialogueTexts[0][1]);
        self::assertSame([$stepConfirmationId], $this->stepConfirmationsService->runStepIds);
        $runStep = $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId);
        self::assertSame(AgentStepConfirmation::STATUS_EXECUTED, $runStep?->status);
        self::assertSame(self::OWNER_ROW_INDEX, $runStep->confirmingOwnerMessageIndex);
        self::assertSame(self::STEP_ROW_INDEX, $runStep->toolCallMessageIndex, 'the outcome keeps the row of the tool call');
    }

    public function testAStepStoredBeforeTheRowWasKeptIsFoundByItsToolCall(): void
    {
        $this->insertStoredRowsBeforeTheOwnerMessage('Der Schritt wartet oben auf deinen Klick.');
        $stepConfirmationId = $this->storeStep();
        $this->removeStoredToolCallRow($stepConfirmationId);
        self::assertNull($this->stepConfirmationsService->findIgnoringRights($stepConfirmationId)?->toolCallMessageIndex, 'a step as it was stored before');
        $this->loadOnlyTheOwnerMessageAboveTheCoverEdge('ja');

        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));

        self::assertSame(['WIDGET@3 ASSISTANT@8 OWNER@9'], $this->ownerConsentsService->askedDialogues);
        self::assertSame([$stepConfirmationId], $this->stepConfirmationsService->runStepIds);
    }

    public function testAQuestionAfterTheCompactionRunsNothingAndTheModelIsTold(): void
    {
        $this->insertStoredRowsBeforeTheOwnerMessage('Der Schritt wartet oben auf deinen Klick.');
        $stepConfirmationId = $this->storeStep();
        $this->loadOnlyTheOwnerMessageAboveTheCoverEdge('welche Ordner sind das genau?');
        $this->ownerConsentsService->ownerAgreedProbability = 0.05;

        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));

        self::assertSame([], $this->stepConfirmationsService->runStepIds);
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId)?->status);
        $signalRow = $this->findNewestSignalRow();
        self::assertSame(StepConfirmationConversationSignalSource::STEP_NOT_CONFIRMED_BY_MESSAGE->value, $signalRow['signalSource']);
        self::assertStringContainsString('NOT taken as confirming step #' . $stepConfirmationId, (string)$signalRow['message']);
    }

    public function testAYesToAnotherQuestionOfTheAgentReachesTheDecisionWithThatQuestion(): void
    {
        $this->insertStoredRowsBeforeTheOwnerMessage('Soll ich dir außerdem eine Liste der Ordner per Mail schicken?');
        $this->storeStep();
        $this->loadOnlyTheOwnerMessageAboveTheCoverEdge('ja');
        $this->ownerConsentsService->ownerAgreedProbability = 0.10;

        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));

        self::assertSame('Soll ich dir außerdem eine Liste der Ordner per Mail schicken?', $this->ownerConsentsService->askedDialogueTexts[0][1], 'the decision reads what the yes answers');
        self::assertSame([], $this->stepConfirmationsService->runStepIds);
    }

    public function testEveryExitWhileAStepWaitsRecordsItsReason(): void
    {
        $this->insertStoredRowsBeforeTheOwnerMessage('Der Schritt wartet oben auf deinen Klick.');
        $stepConfirmationId = $this->storeStep();
        $this->loadOnlyTheOwnerMessageAboveTheCoverEdge('ja');

        // the feature off: nothing is read or recorded (a trace line on a run with the agent trace on)
        OwnerConsentSettings::useForCurrentProcess(OwnerConsentSettings::fromConfigNode(['stepConfirmation' => ['byButtonInChat' => true]]));
        self::assertFalse($this->stepConfirmationsService->answerOpenStepByTypedAgreement($this->conversation));
        self::assertSame([], $this->findSkipReasons());

        // a message too long to be an agreement
        $this->conversation->messages->first()->message = str_repeat('Weitergeleitete Mail, bitte lesen. ', 12);
        OwnerConsentSettings::useForCurrentProcess(OwnerConsentSettings::fromConfigNode(['stepConfirmation' => ['byButtonInChat' => true, 'typedAgreementAlsoConfirms' => true]]));
        self::assertFalse($this->stepConfirmationsService->answerOpenStepByTypedAgreement($this->conversation));
        $this->conversation->messages->first()->message = 'ja';

        $this->stepConfirmationsService->isOpenToTypedAgreement = false;
        self::assertFalse($this->stepConfirmationsService->answerOpenStepByTypedAgreement($this->conversation));
        $this->stepConfirmationsService->isOpenToTypedAgreement = true;

        // the step's tool call is stored nowhere: its card cannot have stood before the message
        $this->removeStoredToolCallRow($stepConfirmationId);
        $this->getDatabaseConnection()->executeStatement(
            'DELETE FROM ' . $this->getSqlDialect()->quote(DBAIConversationMessageModel::getTableName()) . ' WHERE ' . $this->getSqlDialect()->quote('indexInConversation') . ' = ?',
            [self::STEP_ROW_INDEX]
        );
        self::assertFalse($this->stepConfirmationsService->answerOpenStepByTypedAgreement($this->conversation));

        self::assertSame([
            AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_OWNER_MESSAGE_TOO_LONG,
            AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_CONVERSATION_NOT_OPEN,
            AgentStepConfirmationsService::TYPED_AGREEMENT_SKIP_STEP_ROW_NOT_FOUND,
        ], $this->findSkipReasons(), 'one event per reason, in order');
        self::assertSame([], $this->ownerConsentsService->askedDialogues, 'no decision was asked');
        self::assertSame(0, $this->countSignalRows());

        // a turn a signal started records nothing (no message of the owner to judge)
        $signalRow = $this->buildRow(10, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'a sub-agent ended');
        $signalRow->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $signalRow->signalSource = AIConversationMessage::SIGNAL_SOURCE_SUB_AGENT_RUN_ENDED;
        $this->conversation->messages->add($signalRow);
        self::assertFalse($this->stepConfirmationsService->answerOpenStepByTypedAgreement($this->conversation));
        self::assertCount(3, $this->findSkipReasons());
    }

    public function testAnExpiredStepBelowTheCoverEdgeIsTold(): void
    {
        $this->insertStoredRowsBeforeTheOwnerMessage('Der Schritt wartet oben auf deinen Klick.');
        $stepConfirmationId = $this->storeStep();
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE ' . $this->getSqlDialect()->quote(DBAgentStepConfirmationModel::getTableName()) . ' SET ' . $this->getSqlDialect()->quote('expiresAt') . ' = ? WHERE '
            . $this->getSqlDialect()->quote('id') . ' = ?',
            ['2020-01-01 00:00:00', $stepConfirmationId]
        );
        $this->loadOnlyTheOwnerMessageAboveTheCoverEdge('ja');

        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));

        $expiredStep = $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId);
        self::assertSame(AgentStepConfirmation::STATUS_EXPIRED, $expiredStep?->status);
        self::assertSame(AgentStepConfirmationsService::EXPIRED_AND_TOLD_TEXT, $expiredStep->resultExcerpt, 'told although its tool call is not loaded');
    }

    public function testAStepShownAgainInALaterTurnRunsOnceOnAYesAfterACompactionAboveBothCards(): void
    {
        // first turn: the owner's request (0), the agent (1, 2), the step's first card (3), the agent (4, 5)
        $this->insertMessageRow(0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, AIConversationMessage::MESSAGE_TEXT, 'Lösch die alten Ordner in der Team-Ablage.');
        $this->insertMessageRow(1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, AIConversationMessage::MESSAGE_TEXT, 'Ich sehe nach.');
        $this->insertMessageRow(2, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, AIConversationMessage::MESSAGE_TEXT, 'Ich lege den Schritt an.');
        $this->insertToolCallRow(self::STEP_ROW_INDEX, self::TOOL_CALL_ID);
        $this->insertMessageRow(4, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, AIConversationMessage::MESSAGE_TEXT, 'Der Schritt wartet oben auf deinen Klick.');
        $stepConfirmationId = $this->storeStep();
        $this->moveStepBackInTime();

        // a later turn: the owner writes (5), the agent calls the tool again and the SAME step is shown again (6)
        $this->insertMessageRow(5, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, AIConversationMessage::MESSAGE_TEXT, 'der Knopf geht nicht');
        $this->insertToolCallRow(6, 'call_altakten_again');
        $shownAgainVerdict = $this->ownerConsentsService->holdStep($this->buildLaterTurnProvenance('call_altakten_again'), $this->conversation, $this->buildRequest());
        self::assertSame($stepConfirmationId, $shownAgainVerdict?->stepConfirmationId, 'the same step');
        self::assertTrue($shownAgainVerdict->isWaitingStepShownAgain);
        DoctrineEntityRegistry::clear();
        $shownAgainStep = $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId);
        self::assertSame('call_altakten_again', $shownAgainStep?->toolCallId);
        self::assertSame(6, $shownAgainStep->toolCallMessageIndex, 'the row of the NEWEST card');
        self::assertSame('folder:Altakten', $shownAgainStep->targetKey, 'nothing else of the step changed');
        self::assertSame('delete folder Altakten', $shownAgainStep->targetLine);

        // the agent's text (7, 8), then a compaction above both cards and the owner's "ja" (9)
        $this->insertMessageRow(7, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, AIConversationMessage::MESSAGE_TEXT, 'Zwischenstand.');
        $this->insertMessageRow(self::AGENT_TEXT_ROW_INDEX, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, AIConversationMessage::MESSAGE_TEXT, 'Ich habe den Schritt neu angezeigt.');
        $this->loadOnlyTheOwnerMessageAboveTheCoverEdge('ja');

        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));
        self::assertSame(['WIDGET@6 ASSISTANT@8 OWNER@9'], $this->ownerConsentsService->askedDialogues, 'the newest card');
        self::assertSame([$stepConfirmationId], $this->stepConfirmationsService->runStepIds);
        self::assertSame(AgentStepConfirmation::STATUS_EXECUTED, $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId)?->status);

        // the turn of the same message starts again: nothing runs twice
        self::assertFalse($this->stepConfirmationsService->answerOpenStepByTypedAgreement($this->conversation));
        self::assertSame([$stepConfirmationId], $this->stepConfirmationsService->runStepIds, 'the step ran exactly once');
    }

    public function testAReShowWhoseRowIsNotStoredYetDropsTheOlderRow(): void
    {
        $this->insertToolCallRow(self::STEP_ROW_INDEX, self::TOOL_CALL_ID);
        $stepConfirmationId = $this->storeStep();
        $this->moveStepBackInTime();
        self::assertSame(['index' => self::STEP_ROW_INDEX], $this->findStoredTargetText($stepConfirmationId)[DBAgentStepConfirmation::TARGET_TEXT_TOOL_CALL_ROW_KEY]);

        // the re-showing call's row is not stored (yet): the older row must not stay as the card's row
        $this->ownerConsentsService->holdStep($this->buildLaterTurnProvenance('call_not_stored'), $this->conversation, $this->buildRequest());

        $storedTargetText = $this->findStoredTargetText($stepConfirmationId);
        self::assertArrayNotHasKey(DBAgentStepConfirmation::TARGET_TEXT_TOOL_CALL_ROW_KEY, $storedTargetText);
        DoctrineEntityRegistry::clear();
        $shownAgainStep = $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId);
        self::assertNull($shownAgainStep?->toolCallMessageIndex, 'resolved later by the new call id');
        self::assertSame('call_not_stored', $shownAgainStep->toolCallId);
    }

    public function testTheStoredRowOfAToolCallIsReadOnBothEngines(): void
    {
        $this->insertStoredRowsBeforeTheOwnerMessage('Der Schritt wartet oben auf deinen Klick.');
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);

        self::assertSame(self::STEP_ROW_INDEX, $aIConversationMessagesService->findIndexOfRowCarryingToolCallId(self::CONVERSATION_ID, self::TOOL_CALL_ID));
        self::assertSame(self::STEP_ROW_INDEX, $aIConversationMessagesService->findIndexOfRowCarryingToolCallId(self::CONVERSATION_ID, self::TOOL_CALL_ID, self::OWNER_ROW_INDEX));
        self::assertNull($aIConversationMessagesService->findIndexOfRowCarryingToolCallId(self::CONVERSATION_ID, self::TOOL_CALL_ID, self::STEP_ROW_INDEX), 'only below the given row');
        self::assertNull($aIConversationMessagesService->findIndexOfRowCarryingToolCallId(self::CONVERSATION_ID, 'call_unknown'));
    }

    /**
     * The stored rows 0–8: the owner's request (0), two rows of the agent (1, 2), the tool row of the step's call where
     * its card stands (3), four more rows (4–7) and the agent's text right before the owner's new message (8).
     */
    protected function insertStoredRowsBeforeTheOwnerMessage(string $agentTextBeforeOwnerMessage): void
    {
        $this->insertMessageRow(0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, AIConversationMessage::MESSAGE_TEXT, 'Lösch die alten Ordner in der Team-Ablage.');
        $this->insertMessageRow(1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, AIConversationMessage::MESSAGE_TEXT, 'Ich sehe nach.');
        $this->insertMessageRow(2, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, AIConversationMessage::MESSAGE_TEXT, 'Ich lege den Schritt an.');
        $this->insertMessageRow(
            self::STEP_ROW_INDEX,
            AIConversationMessage::ROLE_ASSISTANT,
            AIConversationMessage::AUTHOR_ASSISTANT,
            AIConversationMessage::MESSAGE_TOOL_CALL,
            '',
            (string)json_encode(['toolCallId' => self::TOOL_CALL_ID, 'name' => 'deleteDriveFolder', 'arguments' => ['name' => 'Altakten']])
        );
        foreach ([4, 5, 6, 7] as $agentRowIndex) {
            $this->insertMessageRow($agentRowIndex, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, AIConversationMessage::MESSAGE_TEXT, 'Zwischenstand ' . $agentRowIndex . '.');
        }
        $this->insertMessageRow(self::AGENT_TEXT_ROW_INDEX, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, AIConversationMessage::MESSAGE_TEXT, $agentTextBeforeOwnerMessage);
    }

    protected function insertMessageRow(int $index, string $role, string $authorType, string $messageType, string $text, ?string $toolCallJson = null): void
    {
        $this->insertRow(DBAIConversationMessageModel::getTableName(), [
            'id' => 1000 + $index,
            'aiConversationId' => self::CONVERSATION_ID,
            'indexInConversation' => $index,
            'role' => $role,
            'authorType' => $authorType,
            'messageType' => $messageType,
            'message' => $text,
            'costInUSD' => 0.0,
            'toolCall' => $toolCallJson,
        ]);
    }

    /**
     * The turn of the owner's new message (row 9) in the compacted conversation: a cover node over rows 0–8, and only the
     * owner's row above the edge loaded (as {@see AIConversationMessagesService::findContextTailMessages()} loads it).
     */
    protected function loadOnlyTheOwnerMessageAboveTheCoverEdge(string $ownerMessage): void
    {
        $this->insertMessageRow(self::OWNER_ROW_INDEX, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, AIConversationMessage::MESSAGE_TEXT, $ownerMessage);
        $compactionNode = AIConversationCompactionNode::newInstance();
        $compactionNode->aiConversationId = self::CONVERSATION_ID;
        $compactionNode->level = 0;
        $compactionNode->coveredFromMessageIndex = 0;
        $compactionNode->coveredToMessageIndex = self::AGENT_TEXT_ROW_INDEX;
        $compactionNode->summaryText = 'The owner asked to delete old folders; a step to delete "Altakten" waits for the click.';
        $compactionNodes = new AIConversationCompactionNodes();
        $compactionNodes->add($compactionNode);
        $this->conversation->compactionNodes = $compactionNodes;
        $messages = new AIConversationMessages();
        $ownerRow = $this->buildRow(self::OWNER_ROW_INDEX, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, $ownerMessage);
        $ownerRow->id = 1000 + self::OWNER_ROW_INDEX;
        $ownerRow->aiConversationId = self::CONVERSATION_ID;
        $messages->add($ownerRow);
        $this->conversation->messages = $messages;
        self::assertSame(self::AGENT_TEXT_ROW_INDEX, $this->conversation->getCompactionCoveredUpToIndex());
    }

    /** Stores a `deleteDriveFolder` step for the tool call of row 3 through the consent step's hold; returns its id */
    protected function storeStep(): int
    {
        $callProvenance = new AgentToolCallProvenance(conversationId: self::CONVERSATION_ID, toolName: 'deleteDriveFolder');
        $callProvenance->toolCallId = self::TOOL_CALL_ID;
        $callProvenance->toolPackageClass = 'App\\Presentation\\Mcp\\Drive\\DriveMCPPackage';
        $callProvenance->toolArguments = ['name' => 'Altakten'];
        $verdict = $this->ownerConsentsService->holdStep($callProvenance, $this->conversation, $this->buildRequest());
        self::assertNotNull($verdict?->stepConfirmationId);
        return (int)$verdict->stepConfirmationId;
    }

    protected function buildRequest(): OwnerConsentRequest
    {
        return OwnerConsentRequest::forAction('deleteDriveFolder', 'DRIVE_DELETE', 'delete folder Altakten', 'the folder is gone for good', 'folder:Altakten');
    }

    /** The same call (tool and arguments) in a later owner turn, whose message was written a minute ago */
    protected function buildLaterTurnProvenance(string $toolCallId): AgentToolCallProvenance
    {
        $sourceUserMessage = new AIConversationMessage();
        $sourceUserMessage->id = 1005;
        $sourceUserMessage->changeHistory = new ChangeHistory();
        $sourceUserMessage->changeHistory->createdTime = (new DateTime())->modify('-1 minute');
        $callProvenance = new AgentToolCallProvenance(conversationId: self::CONVERSATION_ID, toolName: 'deleteDriveFolder');
        $callProvenance->sourceUserMessage = $sourceUserMessage;
        $callProvenance->toolCallId = $toolCallId;
        $callProvenance->toolPackageClass = 'App\\Presentation\\Mcp\\Drive\\DriveMCPPackage';
        $callProvenance->toolArguments = ['name' => 'Altakten'];
        return $callProvenance;
    }

    /** The step as stored before the later turn's message (the rows carry the real write time) */
    protected function moveStepBackInTime(): void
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

    protected function insertToolCallRow(int $index, string $toolCallId): void
    {
        $this->insertMessageRow(
            $index,
            AIConversationMessage::ROLE_ASSISTANT,
            AIConversationMessage::AUTHOR_ASSISTANT,
            AIConversationMessage::MESSAGE_TOOL_CALL,
            '',
            (string)json_encode(['toolCallId' => $toolCallId, 'name' => 'deleteDriveFolder', 'arguments' => ['name' => 'Altakten']])
        );
    }

    /** The step as a step stored before the row of its tool call was kept on it */
    protected function removeStoredToolCallRow(int $stepConfirmationId): void
    {
        $storedTargetText = $this->findStoredTargetText($stepConfirmationId);
        unset($storedTargetText[DBAgentStepConfirmation::TARGET_TEXT_TOOL_CALL_ROW_KEY]);
        $sqlDialect = $this->getSqlDialect();
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE ' . $sqlDialect->quote(DBAgentStepConfirmationModel::getTableName()) . ' SET ' . $sqlDialect->quote('targetText') . ' = ? WHERE ' . $sqlDialect->quote('id') . ' = ?',
            [$storedTargetText === [] ? null : json_encode($storedTargetText), $stepConfirmationId]
        );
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

    /** @return array<string, mixed> */
    protected function findStoredTargetText(int $stepConfirmationId): array
    {
        $sqlDialect = $this->getSqlDialect();
        $storedTargetText = $this->getDatabaseConnection()->fetchOne(
            'SELECT ' . $sqlDialect->quote('targetText') . ' FROM ' . $sqlDialect->quote(DBAgentStepConfirmationModel::getTableName()) . ' WHERE ' . $sqlDialect->quote('id') . ' = ?',
            [$stepConfirmationId]
        );
        $decodedTargetText = json_decode((string)$storedTargetText, true);
        self::assertIsArray($decodedTargetText);
        return $decodedTargetText;
    }

    /**
     * The `skipReason` of every turn event of a typed agreement that was not judged, oldest first.
     *
     * @return string[]
     */
    protected function findSkipReasons(): array
    {
        $sqlDialect = $this->getSqlDialect();
        $payloads = $this->getDatabaseConnection()->fetchFirstColumn(
            'SELECT ' . $sqlDialect->quote('payload') . ' FROM ' . $sqlDialect->quote(DBAIConversationTurnEventModel::getTableName()) . ' WHERE '
            . $sqlDialect->quote('aiConversationId') . ' = ? AND ' . $sqlDialect->quote('kind') . ' = ? AND ' . $sqlDialect->quote('site') . ' = ? ORDER BY ' . $sqlDialect->quote('id'),
            [self::CONVERSATION_ID, AIConversationTurnEvent::KIND_DECISION, AgentDecisionModelSettings::SITE_OWNER_CONSENT]
        );
        $skipReasons = [];
        foreach ($payloads as $payload) {
            $decodedPayload = json_decode((string)$payload, true);
            if (is_array($decodedPayload) && isset($decodedPayload['skipReason'])) {
                self::assertSame(OwnerConsentsService::TYPED_AGREEMENT_ACTION_KIND, $decodedPayload['actionKind']);
                $skipReasons[] = (string)$decodedPayload['skipReason'];
            }
        }
        return $skipReasons;
    }

    /** @return array<string, mixed> */
    protected function findNewestSignalRow(): array
    {
        $sqlDialect = $this->getSqlDialect();
        $signalRow = $this->getDatabaseConnection()->fetchAssociative(
            'SELECT * FROM ' . $sqlDialect->quote(DBAIConversationMessageModel::getTableName()) . ' WHERE ' . $sqlDialect->quote('aiConversationId') . ' = ? AND '
            . $sqlDialect->quote('messageType') . ' = ? ORDER BY ' . $sqlDialect->quote('id') . ' DESC',
            [self::CONVERSATION_ID, AIConversationMessage::MESSAGE_SIGNAL]
        );
        self::assertIsArray($signalRow, 'a signal row was written');
        return $signalRow;
    }

    protected function countSignalRows(): int
    {
        $sqlDialect = $this->getSqlDialect();
        return (int)$this->getDatabaseConnection()->fetchOne(
            'SELECT COUNT(*) FROM ' . $sqlDialect->quote(DBAIConversationMessageModel::getTableName()) . ' WHERE ' . $sqlDialect->quote('aiConversationId') . ' = ? AND '
            . $sqlDialect->quote('messageType') . ' = ?',
            [self::CONVERSATION_ID, AIConversationMessage::MESSAGE_SIGNAL]
        );
    }
}
