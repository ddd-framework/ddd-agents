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
use DDD\Domain\AI\Entities\Conversations\Messages\ToolCall;
use DDD\Domain\AI\Entities\Conversations\SignalSources\ConversationSignalSources;
use DDD\Domain\AI\Entities\Conversations\SignalSources\StepConfirmationConversationSignalSource;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Drives\AgentDriveMount;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * The scenario of a stored step that the agent could no longer reach, on both engines: the agent asks for the same
 * write steps twice in one owner turn (the repeat stores nothing and writes no second widget), the steps expire while
 * nobody clicks them, and at the start of the next turn the model reads ONE signal that names every expired step, says
 * that its widget can no longer be clicked and that the tool may be called again — which then stores a new step (or,
 * once the application lets the write run without consent, writes directly). Rows written before the notice existed
 * (EXPIRED without an outcome) are told once; a step whose tool call is not in the turn's rows is not.
 */
class AgentStepConfirmationExpiryNoticeDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 100;

    protected const int OWNER_ACCOUNT_ID = 7;

    protected const array FOLDER_NAMES = ['Urkunden', 'Verträge', 'Privat'];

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

    public function testStoredDuplicateExpiredStepsAreToldAtTheNextTurnAndTheToolCanBeCalledAgain(): void
    {
        // turn 1: the agent asks for three folders, then for the same three again in the same turn
        $firstVerdicts = [];
        foreach (self::FOLDER_NAMES as $folderName) {
            $firstVerdicts[$folderName] = $this->ownerConsentsService->holdStep($this->provenanceOf($folderName, 900, 'first'), $this->conversation, $this->requestOf($folderName));
        }
        self::assertSame(3, $this->stepConfirmationsService->shownWidgetCount);
        foreach (self::FOLDER_NAMES as $folderName) {
            $repeatVerdict = $this->ownerConsentsService->holdStep($this->provenanceOf($folderName, 900, 'repeat'), $this->conversation, $this->requestOf($folderName));
            self::assertSame(OwnerConsentVerdict::FAILURE_AWAITING_OWNER_CLICK, $repeatVerdict?->failure);
            self::assertTrue($repeatVerdict->isRepeatOfStepStoredInThisTurn);
            self::assertSame($firstVerdicts[$folderName]?->stepConfirmationId, $repeatVerdict->stepConfirmationId, 'the repeat returns the stored step');
            $repeatText = $repeatVerdict->buildModelFacingText($this->requestOf($folderName));
            self::assertStringContainsString('nothing new was stored', $repeatText);
            self::assertStringContainsString('#' . $repeatVerdict->stepConfirmationId, $repeatText);
        }
        self::assertSame(3, $this->stepConfirmationsService->shownWidgetCount, 'the repeat writes no second widget');
        self::assertSame(3, $this->countStepRows(), 'the repeat stores no second step');

        // the step result scopes "do not call again" to this turn and says how a later turn shows the waiting step again
        $waitingText = $firstVerdicts['Urkunden']?->buildModelFacingText($this->requestOf('Urkunden'));
        self::assertStringContainsString('do not call this tool again for it in this turn', (string)$waitingText);
        self::assertStringContainsString('call show_owner_step with the step\'s number (or this tool again with exactly the same arguments): the same waiting step is shown again', (string)$waitingText);
        self::assertStringContainsString('call the tool again when the owner still wants the step', (string)$waitingText);

        // nobody clicks: the steps expire (the reaper's sweep)
        $this->expireAllSteps();
        self::assertSame([3, 0], $this->stepConfirmationsService->sweepSteps());

        // turn 2: the turn start tells the model, once
        $firstToolCallIds = [];
        foreach (self::FOLDER_NAMES as $folderName) {
            $firstToolCallIds[] = $this->toolCallIdOf($folderName);
        }
        $this->conversation->messages = $this->loadedRowsWithToolCallsOf(...$firstToolCallIds);
        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));
        $signalRow = $this->findNewestSignalRow();
        self::assertSame(StepConfirmationConversationSignalSource::STEP_CONFIRMATIONS_ENDED->value, $signalRow['signalSource']);
        self::assertFalse(ConversationSignalSources::tryFrom($signalRow['signalSource'])?->owesWork(), 'the notice never drives a turn of its own');
        foreach (self::FOLDER_NAMES as $folderName) {
            self::assertStringContainsString(
                sprintf(AgentStepConfirmationsService::ENDED_STEP_LINE, (int)$firstVerdicts[$folderName]?->stepConfirmationId, 'createDriveFolder', 'create folder ' . $folderName, AgentStepConfirmation::STATUS_EXPIRED),
                (string)$signalRow['message']
            );
        }
        self::assertStringContainsString('can no longer be clicked', (string)$signalRow['message']);
        self::assertStringContainsString('call its tool again', (string)$signalRow['message']);
        self::assertSame(AgentStepConfirmationsService::EXPIRED_AND_TOLD_TEXT, $this->stepConfirmationsService->findIgnoringRights((int)$firstVerdicts['Urkunden']?->stepConfirmationId)?->resultExcerpt);
        self::assertFalse($this->stepConfirmationsService->beforeTurnStarts($this->conversation), 'a told step is not told again');

        // the tool is called again in turn 2: with consent still required it stores a NEW step with a new widget …
        $againVerdict = $this->ownerConsentsService->holdStep($this->provenanceOf('Urkunden', 901, 'again'), $this->conversation, $this->requestOf('Urkunden'));
        self::assertFalse($againVerdict?->isRepeatOfStepStoredInThisTurn);
        self::assertNotSame($firstVerdicts['Urkunden']?->stepConfirmationId, $againVerdict?->stepConfirmationId);
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights((int)$againVerdict?->stepConfirmationId)?->status);
        self::assertSame(4, $this->stepConfirmationsService->shownWidgetCount);

        // … and once the application lets outward writes run without consent, a drive tool writes directly
        $outwardMount = new AgentDriveMount();
        $outwardMount->mode = AgentDriveMount::MODE_READ_WRITE;
        $outwardMount->isOutwardVisible = true;
        $outwardMount->isOutwardWriteConsentRequired = false;
        self::assertSame(AgentDriveMount::MODE_READ_WRITE, $outwardMount->getEffectiveWriteMode());
    }

    public function testTheTurnStartExpiresOpenStepsPastTheirExpiryAndTellsThemWithoutTheReaper(): void
    {
        $this->ownerConsentsService->holdStep($this->provenanceOf('Urkunden', 900, 'first'), $this->conversation, $this->requestOf('Urkunden'));
        $this->expireAllSteps();
        $this->conversation->messages = $this->loadedRowsWithToolCallsOf($this->toolCallIdOf('Urkunden'));

        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));
        self::assertStringContainsString(': EXPIRED', (string)$this->findNewestSignalRow()['message']);
    }

    public function testALegacyExpiredRowIsToldOnceAndAStepOutsideTheTurnsRowsIsNot(): void
    {
        $this->insertLegacyExpiredRow(11, 'call_legacy_in_context');
        $this->insertLegacyExpiredRow(12, 'call_legacy_compacted_away');
        $this->conversation->messages = $this->loadedRowsWithToolCallsOf('call_legacy_in_context');

        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));
        $signalText = (string)$this->findNewestSignalRow()['message'];
        self::assertStringContainsString('#11 createDriveFolder', $signalText);
        self::assertStringNotContainsString('#12 ', $signalText);
        self::assertNull($this->stepConfirmationsService->findIgnoringRights(12)?->resultExcerpt ?? null, 'not told: its tool call is not in the turn');
        self::assertFalse($this->stepConfirmationsService->beforeTurnStarts($this->conversation));
    }

    public function testATurnStartNoLongerReadsAToldStep(): void
    {
        $this->insertLegacyExpiredRow(21, 'call_told_now');
        $this->insertLegacyExpiredRow(22, 'call_not_in_context');
        $this->conversation->messages = $this->loadedRowsWithToolCallsOf('call_told_now');
        self::assertSame([21, 22], $this->stepConfirmationsService->findIdsOfStepsReadAtTurnStart(self::CONVERSATION_ID));

        self::assertTrue($this->stepConfirmationsService->beforeTurnStarts($this->conversation));
        self::assertSame([22], $this->stepConfirmationsService->findIdsOfStepsReadAtTurnStart(self::CONVERSATION_ID), 'a told step is not read again');
    }

    public function testAStepAskedAgainInALaterTurnIsNoRepeatAndGetsItsWidgetAgain(): void
    {
        $firstVerdict = $this->ownerConsentsService->holdStep($this->provenanceOf('Urkunden', 900, 'first', '-10 minutes'), $this->conversation, $this->requestOf('Urkunden'));
        $laterVerdict = $this->ownerConsentsService->holdStep($this->provenanceOf('Urkunden', 901, 'later', '+10 minutes'), $this->conversation, $this->requestOf('Urkunden'));

        self::assertSame($firstVerdict?->stepConfirmationId, $laterVerdict?->stepConfirmationId, 'the open step is reused');
        self::assertFalse($laterVerdict?->isRepeatOfStepStoredInThisTurn);
        self::assertSame(2, $this->stepConfirmationsService->shownWidgetCount, 'a later turn shows the step again');
    }

    public function testARepeatInsideABundleOfTheSameTurnStoresNothingAndShowsNothing(): void
    {
        $headVerdict = $this->ownerConsentsService->holdStep($this->provenanceOf('Urkunden', 900, 'first'), $this->conversation, $this->requestOf('Urkunden', 'drive-write|clouddrive|team'));
        $memberVerdict = $this->ownerConsentsService->holdStep($this->provenanceOf('Verträge', 900, 'first'), $this->conversation, $this->requestOf('Verträge', 'drive-write|clouddrive|team'));
        $repeatedHeadVerdict = $this->ownerConsentsService->holdStep($this->provenanceOf('Urkunden', 900, 'repeat'), $this->conversation, $this->requestOf('Urkunden', 'drive-write|clouddrive|team'));
        $repeatedMemberVerdict = $this->ownerConsentsService->holdStep($this->provenanceOf('Verträge', 900, 'repeat'), $this->conversation, $this->requestOf('Verträge', 'drive-write|clouddrive|team'));

        self::assertSame(1, $this->stepConfirmationsService->shownWidgetCount, 'one card for the list, no second one');
        self::assertSame(2, $this->countStepRows());
        self::assertTrue($repeatedHeadVerdict?->isRepeatOfStepStoredInThisTurn);
        self::assertSame($headVerdict?->stepConfirmationId, $repeatedHeadVerdict->stepConfirmationId);
        self::assertTrue($repeatedMemberVerdict?->isRepeatOfStepStoredInThisTurn);
        self::assertSame($memberVerdict?->stepConfirmationId, $repeatedMemberVerdict->stepConfirmationId);
        self::assertStringContainsString(
            'in the widget of step #' . $headVerdict->stepConfirmationId,
            $repeatedMemberVerdict->buildModelFacingText($this->requestOf('Verträge'))
        );
    }

    protected function expireAllSteps(): void
    {
        $sqlDialect = $this->getSqlDialect();
        $this->getDatabaseConnection()->executeStatement(
            'UPDATE ' . $sqlDialect->quote(DBAgentStepConfirmationModel::getTableName()) . ' SET ' . $sqlDialect->quote('expiresAt') . ' = ? WHERE '
            . $sqlDialect->quote('aiConversationId') . ' = ?',
            [(new DateTime())->modify('-1 hour')->format('Y-m-d H:i:s'), self::CONVERSATION_ID]
        );
    }

    protected function countStepRows(): int
    {
        $sqlDialect = $this->getSqlDialect();
        return (int)$this->getDatabaseConnection()->fetchOne(
            'SELECT COUNT(*) FROM ' . $sqlDialect->quote(DBAgentStepConfirmationModel::getTableName()) . ' WHERE ' . $sqlDialect->quote('aiConversationId') . ' = ?',
            [self::CONVERSATION_ID]
        );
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

    protected function insertLegacyExpiredRow(int $id, string $toolCallId): void
    {
        $toolArguments = ['name' => 'Alt' . $id];
        $this->insertRow(DBAgentStepConfirmationModel::getTableName(), [
            'id' => $id,
            'accountId' => self::OWNER_ACCOUNT_ID,
            'aiConversationId' => self::CONVERSATION_ID,
            'toolName' => 'createDriveFolder',
            'toolCallId' => $toolCallId,
            'toolPackageClass' => 'App\\Presentation\\Mcp\\Drive\\DriveMCPPackage',
            'toolArgumentsJson' => json_encode($toolArguments),
            'contentHash' => AgentStepConfirmation::computeContentHash('createDriveFolder', $toolArguments),
            'targetLine' => 'create folder Alt' . $id,
            'status' => AgentStepConfirmation::STATUS_EXPIRED,
        ]);
    }

    /** The turn's loaded rows: one tool row per tool call id, as the context tail carries them */
    protected function loadedRowsWithToolCallsOf(string ...$toolCallIds): AIConversationMessages
    {
        $messages = new AIConversationMessages();
        foreach ($toolCallIds as $position => $toolCallId) {
            $toolMessage = new AIConversationMessage();
            $toolMessage->indexInConversation = $position;
            $toolMessage->messageType = AIConversationMessage::MESSAGE_TOOL_MESSAGE;
            $toolCall = new ToolCall();
            $toolCall->toolCallId = $toolCallId;
            $toolCall->name = 'createDriveFolder';
            $toolMessage->toolCall = $toolCall;
            $messages->add($toolMessage);
        }
        return $messages;
    }

    protected function toolCallIdOf(string $folderName, string $callLabel = 'first'): string
    {
        return 'call_' . md5($callLabel . $folderName);
    }

    /** A call of `createDriveFolder` in the turn of owner message `$sourceMessageId`, written at `$ownerMessageTime` */
    protected function provenanceOf(string $folderName, int $sourceMessageId, string $callLabel, string $ownerMessageTime = '-1 minute'): AgentToolCallProvenance
    {
        $sourceUserMessage = new AIConversationMessage();
        $sourceUserMessage->id = $sourceMessageId;
        $sourceUserMessage->changeHistory = new ChangeHistory();
        $sourceUserMessage->changeHistory->createdTime = (new DateTime())->modify($ownerMessageTime);
        $callProvenance = new AgentToolCallProvenance(conversationId: self::CONVERSATION_ID, toolName: 'createDriveFolder');
        $callProvenance->sourceUserMessage = $sourceUserMessage;
        $callProvenance->toolCallId = $this->toolCallIdOf($folderName, $callLabel);
        $callProvenance->toolPackageClass = 'App\\Presentation\\Mcp\\Drive\\DriveMCPPackage';
        $callProvenance->toolArguments = ['name' => $folderName];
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
