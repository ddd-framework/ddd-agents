<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\ShowOwnerStepTool;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepShowAgainOutcome;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * In a long, compacted conversation the agent no longer sees the call that stored a waiting step, so it cannot repeat
 * its exact arguments. On both engines: the waiting steps are listed for the model with their numbers and stored
 * arguments; `show_owner_step` shows the SAME step again by its number (only a step of this conversation, only while it
 * waits, once per turn, never a run); and a call of the tool with other arguments while a step of the tool from an
 * earlier turn waits stores nothing at first — the model is told which step waits and how to show it — while the same
 * call repeated in the turn stores a step of its own.
 */
class AgentStepConfirmationShowByNumberDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 110;

    protected const int OTHER_CONVERSATION_ID = 111;

    protected const int OWNER_ACCOUNT_ID = 7;

    protected const int FIRST_TURN_MESSAGE_ID = 910;

    protected const int LATER_TURN_MESSAGE_ID = 915;

    /** The row index of the later turn's owner message in the loaded rows */
    protected const int LATER_TURN_ROW_INDEX = 40;

    protected AgentStepConfirmationsServiceWithScriptedRunsDouble $stepConfirmationsService;

    protected OwnerConsentsServiceHoldingStepsDouble $ownerConsentsService;

    protected AIConversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::CONVERSATION_ID, 'runState' => AIConversationRunState::IDLE]);
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::OTHER_CONVERSATION_ID, 'runState' => AIConversationRunState::IDLE]);
        $this->stepConfirmationsService = new AgentStepConfirmationsServiceWithScriptedRunsDouble();
        $this->replaceService(AgentStepConfirmationsService::class, $this->stepConfirmationsService);
        $this->ownerConsentsService = new OwnerConsentsServiceHoldingStepsDouble();
        $this->conversation = $this->conversationOf(self::CONVERSATION_ID);
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testTheWaitingStepsAreListedWithTheirNumbersAndStoredArguments(): void
    {
        self::assertFalse($this->stepConfirmationsService->hasStepsOfConversation(self::CONVERSATION_ID), 'no step yet');
        self::assertNull($this->stepConfirmationsService->buildWaitingStepsNote(self::CONVERSATION_ID), 'nothing waits: no note');

        $stepId = (int)$this->holdInFirstTurn('Urkunden', 'first')?->stepConfirmationId;
        self::assertTrue($this->stepConfirmationsService->hasStepsOfConversation(self::CONVERSATION_ID));
        self::assertFalse($this->stepConfirmationsService->hasStepsOfConversation(self::OTHER_CONVERSATION_ID), 'per conversation');

        $note = (string)$this->stepConfirmationsService->buildWaitingStepsNote(self::CONVERSATION_ID);
        self::assertStringContainsString('#' . $stepId . ' createDriveFolder (create folder Urkunden) — arguments: {"name":"Urkunden"}', $note);
        self::assertStringContainsString('show_owner_step with {"step": <number>}', $note);
        self::assertStringContainsString('never call its tool again for it, also not with changed arguments', $note);

        $this->stepConfirmationsService->discard(self::CONVERSATION_ID, $stepId, self::OWNER_ACCOUNT_ID, false);
        self::assertNull($this->stepConfirmationsService->buildWaitingStepsNote(self::CONVERSATION_ID), 'a step that no longer waits is not listed');
        self::assertTrue($this->stepConfirmationsService->hasStepsOfConversation(self::CONVERSATION_ID), 'the history stays');
    }

    public function testAWaitingStepIsShownAgainByItsNumberOncePerTurnAndNeverRuns(): void
    {
        $stepId = (int)$this->holdInFirstTurn('Urkunden', 'first')?->stepConfirmationId;
        $this->moveStepsBeforeTheLaterTurn();

        $shownOutcome = $this->showByNumber($stepId, 'show-1');
        self::assertSame(AgentStepShowAgainOutcome::OUTCOME_SHOWN, $shownOutcome->outcome);
        self::assertSame([$stepId, $stepId], $this->stepConfirmationsService->shownWidgetStepIds, 'the widget of the same step in the new reply');
        self::assertSame(1, $this->countStepRows(), 'nothing new was stored');
        self::assertSame([AgentStepConfirmation::STATUS_OPEN], $this->findStepStatuses(), 'nothing superseded, nothing ran');
        self::assertSame([], $this->stepConfirmationsService->runStepIds);
        self::assertSame('call_show-1', $this->findStep($stepId)?->toolCallId, 'the step carries the call that showed it');
        $shownText = ShowOwnerStepTool::answerOutcome($shownOutcome)->text;
        self::assertStringContainsString('Shown again', $shownText);
        self::assertStringContainsString('nothing ran', $shownText);

        $repeatOutcome = $this->showByNumber($stepId, 'show-2');
        self::assertSame(AgentStepShowAgainOutcome::OUTCOME_ALREADY_SHOWN_IN_THIS_TURN, $repeatOutcome->outcome, 'once per turn');
        self::assertSame(2, $this->stepConfirmationsService->shownWidgetCount);

        // the click on the card runs the stored step exactly as stored
        $ranStep = $this->stepConfirmationsService->execute(self::CONVERSATION_ID, $stepId, (string)$this->findStep($stepId)?->contentHash, self::OWNER_ACCOUNT_ID, false);
        self::assertSame(AgentStepConfirmation::STATUS_EXECUTED, $ranStep->status);
        self::assertSame([$stepId], $this->stepConfirmationsService->runStepIds);
    }

    public function testAStepStoredInThisTurnIsNotShownTwice(): void
    {
        $stepId = (int)$this->holdInLaterTurn('Urkunden', 'later', $this->rowsOfLaterTurn())?->stepConfirmationId;

        $outcome = $this->showByNumber($stepId, 'show-1');
        self::assertSame(AgentStepShowAgainOutcome::OUTCOME_ALREADY_SHOWN_IN_THIS_TURN, $outcome->outcome);
        self::assertSame(1, $this->stepConfirmationsService->shownWidgetCount);
    }

    public function testOnlyAStepOfThisConversationThatStillWaitsIsShown(): void
    {
        $otherConversationStepId = (int)$this->ownerConsentsService->holdStep(
            $this->provenanceOf('Fremd', self::FIRST_TURN_MESSAGE_ID, 'other', '-30 minutes', self::OTHER_CONVERSATION_ID),
            $this->conversationOf(self::OTHER_CONVERSATION_ID),
            $this->requestOf('Fremd')
        )?->stepConfirmationId;
        $discardedStepId = (int)$this->holdInFirstTurn('Urkunden', 'first')?->stepConfirmationId;
        $expiredStepId = (int)$this->holdInFirstTurn('Verträge', 'second')?->stepConfirmationId;
        $this->stepConfirmationsService->discard(self::CONVERSATION_ID, $discardedStepId, self::OWNER_ACCOUNT_ID, false);
        $this->moveStepsBeforeTheLaterTurn('-2 hours');
        $widgetsBefore = $this->stepConfirmationsService->shownWidgetCount;

        self::assertSame(AgentStepShowAgainOutcome::OUTCOME_NO_SUCH_STEP, $this->showByNumber($otherConversationStepId, 'show-other')->outcome, 'a step of another conversation');
        self::assertSame(AgentStepShowAgainOutcome::OUTCOME_NO_SUCH_STEP, $this->showByNumber(999999, 'show-unknown')->outcome);
        $discardedOutcome = $this->showByNumber($discardedStepId, 'show-discarded');
        self::assertSame(AgentStepShowAgainOutcome::OUTCOME_NO_LONGER_WAITS, $discardedOutcome->outcome);
        self::assertSame(AgentStepConfirmation::STATUS_DISCARDED, $discardedOutcome->stepStatus);
        self::assertStringContainsString('DISCARDED', ShowOwnerStepTool::answerOutcome($discardedOutcome)->text);
        $expiredOutcome = $this->showByNumber($expiredStepId, 'show-expired');
        self::assertSame(AgentStepShowAgainOutcome::OUTCOME_NO_LONGER_WAITS, $expiredOutcome->outcome);
        self::assertSame(AgentStepConfirmation::STATUS_EXPIRED, $expiredOutcome->stepStatus);
        self::assertSame($widgetsBefore, $this->stepConfirmationsService->shownWidgetCount, 'no widget was written');
        self::assertSame([], $this->stepConfirmationsService->runStepIds, 'nothing ran');
    }

    public function testAMemberOfAListIsShownOnTheCardOfItsList(): void
    {
        $headId = (int)$this->holdInFirstTurn('Urkunden', 'first', 'drive-write|clouddrive|team')?->stepConfirmationId;
        $memberId = (int)$this->holdInFirstTurn('Verträge', 'first', 'drive-write|clouddrive|team')?->stepConfirmationId;
        $this->moveStepsBeforeTheLaterTurn();

        $outcome = $this->showByNumber($memberId, 'show-member');
        self::assertSame(AgentStepShowAgainOutcome::OUTCOME_SHOWN, $outcome->outcome);
        self::assertSame($headId, $outcome->cardStepConfirmationId);
        self::assertSame(2, $outcome->cardStepCount);
        self::assertSame([$headId, $headId], $this->stepConfirmationsService->shownWidgetStepIds, 'the card of the list');
        self::assertStringContainsString('the card of step #' . $headId, ShowOwnerStepTool::answerOutcome($outcome)->text);
    }

    public function testACallWithOtherArgumentsWhileAStepOfTheToolWaitsStoresNothingFirstAndTheRepeatStoresItsOwnStep(): void
    {
        $waitingStepId = (int)$this->holdInFirstTurn('Urkunden', 'first')?->stepConfirmationId;
        $this->moveStepsBeforeTheLaterTurn();

        $heldVerdict = $this->holdInLaterTurn('Urkunden 2025', 'later', $this->rowsOfLaterTurn());
        self::assertSame(OwnerConsentVerdict::FAILURE_AWAITING_OWNER_CLICK, $heldVerdict?->failure);
        self::assertTrue($heldVerdict->isHeldForEarlierWaitingStepOfSameTool);
        self::assertSame($waitingStepId, $heldVerdict->stepConfirmationId, 'the waiting step is named');
        self::assertSame(1, $this->countStepRows(), 'nothing was stored');
        self::assertSame(1, $this->stepConfirmationsService->shownWidgetCount, 'no second card');
        $heldText = $heldVerdict->buildModelFacingText($this->requestOf('Urkunden 2025'));
        self::assertStringContainsString('nothing was stored', $heldText);
        self::assertStringContainsString('show_owner_step with {"step": ' . $waitingStepId . '}', $heldText);
        self::assertStringContainsString('arguments: {"name":"Urkunden"}', $heldText, 'the stored arguments in short');
        self::assertStringContainsString('call this tool again with exactly these arguments in this turn', $heldText);

        // the model repeats the call in the same turn: the owner wants it as a further step
        $rowsWithTheHeldCall = $this->rowsOfLaterTurn('later', 'Urkunden 2025');
        $storedVerdict = $this->holdInLaterTurn('Urkunden 2025', 'repeat', $rowsWithTheHeldCall);
        self::assertFalse($storedVerdict?->isHeldForEarlierWaitingStepOfSameTool);
        self::assertNotSame($waitingStepId, $storedVerdict?->stepConfirmationId);
        self::assertSame(2, $this->countStepRows());
        self::assertSame([AgentStepConfirmation::STATUS_OPEN, AgentStepConfirmation::STATUS_OPEN], $this->findStepStatuses(), 'both wait');
    }

    public function testTheSameTargetOutsideAListIsStillReplacedAndTheSameArgumentsStillShowTheStepAgain(): void
    {
        $waitingStepId = (int)$this->holdInFirstTurn('Urkunden', 'first')?->stepConfirmationId;
        $this->moveStepsBeforeTheLaterTurn();

        // same arguments in a later turn: the re-show, not a hold
        $shownAgainVerdict = $this->holdInLaterTurn('Urkunden', 'again', $this->rowsOfLaterTurn());
        self::assertTrue($shownAgainVerdict?->isWaitingStepShownAgain);
        self::assertFalse($shownAgainVerdict->isHeldForEarlierWaitingStepOfSameTool);

        // the same target with changed arguments in a further turn: the newer version replaces the step, as before
        $this->moveStepsBeforeTheLaterTurn();
        $replacingVerdict = $this->ownerConsentsService->holdStepWithRows(
            $this->provenanceOf('Urkunden', self::LATER_TURN_MESSAGE_ID + 1, 'changed', '-1 minute', self::CONVERSATION_ID, ['name' => 'Urkunden', 'color' => 'blue']),
            $this->conversation,
            $this->requestOf('Urkunden'),
            $this->rowsOfLaterTurn()
        );
        self::assertFalse($replacingVerdict?->isHeldForEarlierWaitingStepOfSameTool, 'a replacement is no second card');
        self::assertNotSame($waitingStepId, $replacingVerdict?->stepConfirmationId);
        self::assertSame([AgentStepConfirmation::STATUS_SUPERSEDED, AgentStepConfirmation::STATUS_OPEN], $this->findStepStatuses());
    }

    public function testWithoutTheRowsOfTheTurnNothingIsHeld(): void
    {
        $this->holdInFirstTurn('Urkunden', 'first');
        $this->moveStepsBeforeTheLaterTurn();

        $verdict = $this->ownerConsentsService->holdStep(
            $this->provenanceOf('Urkunden 2025', self::LATER_TURN_MESSAGE_ID, 'later', '-1 minute'),
            $this->conversation,
            $this->requestOf('Urkunden 2025')
        );
        self::assertFalse($verdict?->isHeldForEarlierWaitingStepOfSameTool, 'the repeat could not be told apart: stored as before');
        self::assertSame(2, $this->countStepRows());
    }

    protected function showByNumber(int $stepConfirmationId, string $callLabel): AgentStepShowAgainOutcome
    {
        $callProvenance = new AgentToolCallProvenance(conversationId: self::CONVERSATION_ID, toolName: ShowOwnerStepTool::NAME);
        $callProvenance->sourceUserMessage = $this->ownerMessageOf(self::LATER_TURN_MESSAGE_ID, '-1 minute');
        $callProvenance->toolCallId = 'call_' . $callLabel;
        $callProvenance->conversationMessages = new AIConversationMessages();
        return $this->stepConfirmationsService->showWaitingStepOfConversationAgain($this->conversation, $stepConfirmationId, $callProvenance);
    }

    protected function holdInFirstTurn(string $folderName, string $callLabel, ?string $bundleKey = null): ?OwnerConsentVerdict
    {
        return $this->ownerConsentsService->holdStep(
            $this->provenanceOf($folderName, self::FIRST_TURN_MESSAGE_ID, $callLabel, '-30 minutes'),
            $this->conversation,
            $this->requestOf($folderName, $bundleKey)
        );
    }

    protected function holdInLaterTurn(string $folderName, string $callLabel, AIConversationMessages $rowsOfTheTurn): ?OwnerConsentVerdict
    {
        return $this->ownerConsentsService->holdStepWithRows(
            $this->provenanceOf($folderName, self::LATER_TURN_MESSAGE_ID, $callLabel, '-1 minute'),
            $this->conversation,
            $this->requestOf($folderName),
            $rowsOfTheTurn
        );
    }

    /**
     * The rows a compacted conversation loads in the later turn: the owner's message (the turn's start), and the call
     * of the tool the model made earlier in the turn when `$earlierCallLabel` is given. The call that stored the first
     * step is NOT among them (it lies below the compaction edge).
     */
    protected function rowsOfLaterTurn(?string $earlierCallLabel = null, ?string $earlierCallFolderName = null): AIConversationMessages
    {
        $rows = new AIConversationMessages();
        $ownerRow = $this->ownerMessageOf(self::LATER_TURN_MESSAGE_ID, '-1 minute');
        $ownerRow->role = AIConversationMessage::ROLE_USER;
        $ownerRow->authorType = AIConversationMessage::AUTHOR_USER;
        $ownerRow->messageType = AIConversationMessage::MESSAGE_TEXT;
        $ownerRow->message = 'the button does not work';
        $ownerRow->indexInConversation = self::LATER_TURN_ROW_INDEX;
        $rows->add($ownerRow);
        if ($earlierCallLabel !== null) {
            $callRow = new AIConversationMessage();
            $callRow->role = AIConversationMessage::ROLE_ASSISTANT;
            $callRow->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
            $callRow->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
            $callRow->indexInConversation = self::LATER_TURN_ROW_INDEX + 1;
            $toolCall = new ToolCall();
            $toolCall->toolCallId = $this->toolCallIdOf((string)$earlierCallFolderName, $earlierCallLabel);
            $toolCall->name = 'createDriveFolder';
            $toolCall->arguments = ['name' => (string)$earlierCallFolderName];
            $toolCall->status = AIConversationMessage::STATUS_COMPLETED;
            $callRow->toolCall = $toolCall;
            $rows->add($callRow);
        }
        return $rows;
    }

    protected function moveStepsBeforeTheLaterTurn(?string $expiresAt = null): void
    {
        $sqlDialect = $this->getSqlDialect();
        $storedAt = (new DateTime())->modify('-20 minutes')->format('Y-m-d H:i:s');
        $assignments = $sqlDialect->quote('created') . ' = ?, ' . $sqlDialect->quote('updated') . ' = ?';
        $values = [$storedAt, $storedAt];
        if ($expiresAt !== null) {
            $assignments .= ', ' . $sqlDialect->quote('expiresAt') . ' = ?';
            $values[] = (new DateTime())->modify($expiresAt)->format('Y-m-d H:i:s');
        }
        $values[] = self::CONVERSATION_ID;
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE ' . $sqlDialect->quote(DBAgentStepConfirmationModel::getTableName()) . ' SET ' . $assignments
            . ' WHERE ' . $sqlDialect->quote('aiConversationId') . ' = ? AND ' . $sqlDialect->quote('status') . " = 'OPEN'",
            $values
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

    protected function conversationOf(int $aiConversationId): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->id = $aiConversationId;
        $conversation->accountId = self::OWNER_ACCOUNT_ID;
        return $conversation;
    }

    protected function ownerMessageOf(int $messageId, string $createdTime): AIConversationMessage
    {
        $ownerMessage = new AIConversationMessage();
        $ownerMessage->id = $messageId;
        $ownerMessage->changeHistory = new ChangeHistory();
        $ownerMessage->changeHistory->createdTime = (new DateTime())->modify($createdTime);
        return $ownerMessage;
    }

    protected function toolCallIdOf(string $folderName, string $callLabel): string
    {
        return 'call_' . md5($callLabel . $folderName);
    }

    /**
     * A call of `createDriveFolder` in the turn of owner message `$sourceMessageId`, written at `$ownerMessageTime`
     *
     * @param array<string, mixed>|null $toolArguments null = `{"name": <folder>}`
     */
    protected function provenanceOf(
        string $folderName,
        int $sourceMessageId,
        string $callLabel,
        string $ownerMessageTime,
        int $aiConversationId = self::CONVERSATION_ID,
        ?array $toolArguments = null
    ): AgentToolCallProvenance {
        $callProvenance = new AgentToolCallProvenance(conversationId: $aiConversationId, toolName: 'createDriveFolder');
        $callProvenance->sourceUserMessage = $this->ownerMessageOf($sourceMessageId, $ownerMessageTime);
        $callProvenance->toolCallId = $this->toolCallIdOf($folderName, $callLabel);
        $callProvenance->toolPackageClass = 'App\\Presentation\\Mcp\\Drive\\DriveMCPPackage';
        $callProvenance->toolArguments = $toolArguments ?? ['name' => $folderName];
        return $callProvenance;
    }

    protected function requestOf(string $folderName, ?string $bundleKey = null): OwnerConsentRequest
    {
        return OwnerConsentRequest::forAction(
            'createDriveFolder',
            'DRIVE_WRITE',
            'create folder ' . $folderName,
            'people of the team space see the folder',
            'folder:' . $folderName
        )->withBundleKey($bundleKey);
    }
}
