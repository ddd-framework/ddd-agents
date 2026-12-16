<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentSettings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\SignalSources\StepConfirmationConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\Agent\OwnerConsentsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The owner's typed agreement to a stored step (`AI.ownerConsent.stepConfirmation.typedAgreementAlsoConfirms`), on both
 * engines: the turn start of the owner's new message asks the owner-consent decision (scripted here) about the ONE
 * waiting step; above the threshold the stored step runs through the click's path and records that the message
 * confirmed it, below it, with two waiting steps, for a click-only step or with the setting off nothing runs. The model
 * learns the outcome as a signal; the step stays OPEN when nothing ran.
 */
class AgentStepTypedAgreementDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 300;

    protected const int OWNER_ACCOUNT_ID = 7;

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

    public function testAPlainYesRunsTheOneWaitingStepAsTheClickWouldAndTheCardShowsTheMessage(): void
    {
        $stepConfirmationId = $this->storeStep('Altakten', 'call_altakten');
        $this->conversation->messages = $this->buildChat(['call_altakten'], 'ja, mach');

        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));

        self::assertSame(['WIDGET@2 ASSISTANT@3 OWNER@4'], $this->ownerConsentsService->askedDialogues, 'the card, the agent\'s text and the one owner row');
        self::assertSame([$stepConfirmationId], $this->stepConfirmationsService->runStepIds, 'the stored step ran through the click\'s path');
        $runStep = $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId);
        self::assertSame(AgentStepConfirmation::STATUS_EXECUTED, $runStep?->status);
        self::assertSame(self::OWNER_ACCOUNT_ID, $runStep->answeredByAccountId, 'the owner confirmed it');
        self::assertTrue($runStep->isConfirmedByTypedAgreement(), 'the card shows it as confirmed in the chat');
        self::assertSame(4, $runStep->confirmingOwnerMessageIndex);
        $storedTargetText = $this->findStoredTargetText($stepConfirmationId);
        self::assertSame(['channel' => AgentStepConfirmation::CONFIRMATION_CHANNEL_TYPED, 'ownerMessageIndex' => 4], $storedTargetText[DBAgentStepConfirmation::TARGET_TEXT_CONFIRMATION_KEY]);
        self::assertCount(1, $this->stepConfirmationsService->signals);
        self::assertStringContainsString('confirmed step #' . $stepConfirmationId, $this->stepConfirmationsService->signals[0]);
        self::assertStringContainsString('by their message in the chat', $this->stepConfirmationsService->signals[0]);

        // the turn of the same message starts again (a resume): nothing is asked or run twice
        self::assertFalse($this->stepConfirmationsService->answerOpenStepByTypedAgreement($this->conversation));
        self::assertCount(1, $this->ownerConsentsService->askedDialogues);
    }

    public function testBelowTheThresholdNothingRunsAndTheModelIsToldTheStepStillWaits(): void
    {
        $stepConfirmationId = $this->storeStep('Altakten', 'call_altakten');
        $this->conversation->messages = $this->buildChat(['call_altakten'], 'ja, aber nur die alten von 2019');
        $this->ownerConsentsService->ownerAgreedProbability = 0.40;

        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));

        self::assertSame([], $this->stepConfirmationsService->runStepIds);
        $waitingStep = $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId);
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $waitingStep?->status);
        self::assertNull($waitingStep->confirmationChannel ?? null);
        $signalRow = $this->findNewestSignalRow();
        self::assertSame(StepConfirmationConversationSignalSource::STEP_NOT_CONFIRMED_BY_MESSAGE->value, $signalRow['signalSource']);
        self::assertStringContainsString('NOT taken as confirming step #' . $stepConfirmationId, (string)$signalRow['message']);
    }

    public function testWithTwoWaitingStepsAMessageRunsNoneAndTheModelIsToldWhichWait(): void
    {
        $firstStepId = $this->storeStep('Altakten', 'call_altakten');
        $secondStepId = $this->storeStep('Entwürfe', 'call_entwuerfe');
        $this->conversation->messages = $this->buildChat(['call_altakten', 'call_entwuerfe'], 'ja');

        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));

        self::assertSame([], $this->ownerConsentsService->askedDialogues, 'no decision is asked');
        self::assertSame([], $this->stepConfirmationsService->runStepIds);
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights($firstStepId)?->status);
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights($secondStepId)?->status);
        $signalText = (string)$this->findNewestSignalRow()['message'];
        self::assertStringContainsString('none of the 2 steps', $signalText);
        self::assertStringContainsString('#' . $firstStepId . ' deleteDriveFolder', $signalText);
        self::assertStringContainsString('#' . $secondStepId . ' deleteDriveFolder', $signalText);
    }

    public function testAClickOnlyStepIsNeverConfirmedByAMessage(): void
    {
        $stepConfirmationId = $this->storeStep('Altakten', 'call_altakten', confirmsInDirectMessage: true);
        $this->conversation->messages = $this->buildChat(['call_altakten'], 'ja');

        self::assertFalse($this->stepConfirmationsService->beforeTurnStarts($this->conversation));

        self::assertSame([], $this->ownerConsentsService->askedDialogues);
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId)?->status);
    }

    public function testWithTheSettingOffOrOutsideAnOpenChatNothingIsAsked(): void
    {
        $stepConfirmationId = $this->storeStep('Altakten', 'call_altakten');
        $this->conversation->messages = $this->buildChat(['call_altakten'], 'ja');

        OwnerConsentSettings::useForCurrentProcess(OwnerConsentSettings::fromConfigNode(['stepConfirmation' => ['byButtonInChat' => true]]));
        self::assertFalse($this->stepConfirmationsService->beforeTurnStarts($this->conversation), 'setting off: unchanged');

        OwnerConsentSettings::useForCurrentProcess(OwnerConsentSettings::fromConfigNode(['stepConfirmation' => ['byButtonInChat' => true, 'typedAgreementAlsoConfirms' => true]]));
        $this->stepConfirmationsService->isOpenToTypedAgreement = false;
        self::assertFalse($this->stepConfirmationsService->beforeTurnStarts($this->conversation), 'a phone call, a chat thread, a run without the owner');

        self::assertSame([], $this->ownerConsentsService->askedDialogues);
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId)?->status);
        self::assertSame(0, $this->countSignalRows());
    }

    public function testOnlyTheOwnersOwnTypedMessageAfterTheCardIsRead(): void
    {
        $stepConfirmationId = $this->storeStep('Altakten', 'call_altakten');

        // a row the platform wrote in the owner's name
        $this->conversation->messages = $this->buildChat(['call_altakten'], 'ja');
        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->markOwnerMessageWrittenByPlatform(4);
        $this->conversation->agentWorkingState = $agentWorkingState;
        self::assertFalse($this->stepConfirmationsService->beforeTurnStarts($this->conversation));
        unset($this->conversation->agentWorkingState);

        // a turn a signal started (a tool's result, a sub-agent's end), not the owner's message
        $signalStartedChat = $this->buildChat(['call_altakten'], 'ja');
        $assistantAnswer = $this->buildRow(5, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, 'Der Schritt wartet auf deinen Klick.');
        $signalStartedChat->add($assistantAnswer);
        $this->conversation->messages = $signalStartedChat;
        self::assertFalse($this->stepConfirmationsService->beforeTurnStarts($this->conversation));

        // the card was not shown before the message (its tool call is not in the loaded rows)
        $this->conversation->messages = $this->buildChat([], 'ja');
        self::assertFalse($this->stepConfirmationsService->beforeTurnStarts($this->conversation));

        self::assertSame([], $this->ownerConsentsService->askedDialogues);
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId)?->status);
    }

    public function testAStepAnsweredMeanwhileRunsOnlyOnce(): void
    {
        $stepConfirmationId = $this->storeStep('Altakten', 'call_altakten');
        $this->conversation->messages = $this->buildChat(['call_altakten'], 'ja');
        $storedStep = $this->stepConfirmationsService->findIgnoringRights($stepConfirmationId);
        self::assertNotNull($storedStep);
        // the owner's click won the step first
        $this->stepConfirmationsService->execute(self::CONVERSATION_ID, $stepConfirmationId, (string)$storedStep->contentHash, self::OWNER_ACCOUNT_ID, false);

        self::assertFalse($this->stepConfirmationsService->answerOpenStepByTypedAgreement($this->conversation));
        self::assertSame([$stepConfirmationId], $this->stepConfirmationsService->runStepIds, 'the click ran it once, the message nothing');
        self::assertFalse($this->stepConfirmationsService->findIgnoringRights($stepConfirmationId)?->isConfirmedByTypedAgreement(), 'a click records no channel');
    }

    /** Stores a `deleteDriveFolder` step through the consent step's hold for the click; returns its id */
    protected function storeStep(string $folderName, string $toolCallId, bool $confirmsInDirectMessage = false): int
    {
        $callProvenance = new AgentToolCallProvenance(conversationId: self::CONVERSATION_ID, toolName: 'deleteDriveFolder');
        $callProvenance->toolCallId = $toolCallId;
        $callProvenance->toolPackageClass = 'App\\Presentation\\Mcp\\Drive\\DriveMCPPackage';
        $callProvenance->toolArguments = ['name' => $folderName];
        $request = OwnerConsentRequest::forAction('deleteDriveFolder', 'DRIVE_DELETE', 'delete folder ' . $folderName, 'the folder is gone for good', 'folder:' . $folderName);
        $request->confirmsInDirectMessage = $confirmsInDirectMessage;
        $verdict = $this->ownerConsentsService->holdStep($callProvenance, $this->conversation, $request);
        self::assertNotNull($verdict?->stepConfirmationId);
        return (int)$verdict->stepConfirmationId;
    }

    /**
     * The loaded rows of the chat: the owner's request (0), the tool rows of the step calls (from 1, the card stands at
     * the tool row; the first at 2), the agent's text (3) and the owner's new message (4).
     *
     * @param string[] $toolCallIds
     */
    protected function buildChat(array $toolCallIds, string $ownerMessage): AIConversationMessages
    {
        $messages = new AIConversationMessages();
        $requestRow = $this->buildRow(0, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, 'Lösch die alten Ordner in der Team-Ablage.');
        $messages->add($requestRow);
        foreach (array_values($toolCallIds) as $position => $toolCallId) {
            $toolRow = $this->buildRow($position === 0 ? 2 : 1, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_TOOL, 'NOT DONE YET');
            $toolRow->messageType = AIConversationMessage::MESSAGE_TOOL_MESSAGE;
            $toolCall = new ToolCall();
            $toolCall->toolCallId = $toolCallId;
            $toolCall->name = 'deleteDriveFolder';
            $toolRow->toolCall = $toolCall;
            $messages->add($toolRow);
        }
        $assistantRow = $this->buildRow(3, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_ASSISTANT, 'Der Schritt wartet oben auf deinen Klick.');
        $messages->add($assistantRow);
        $ownerRow = $this->buildRow(4, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, $ownerMessage);
        $messages->add($ownerRow);
        return $messages;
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
