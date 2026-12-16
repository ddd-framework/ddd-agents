<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Integration\Conversations\StepConfirmations;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentVerdict;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\Base\Entities\ChangeHistory\ChangeHistory;
use DDD\Domain\Base\Repo\DB\Doctrine\DoctrineEntityRegistry;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * A step that still waits is shown again when the agent asks for it in a LATER owner turn (the owner says the card
 * cannot be clicked, or asks for it again), on both engines: the same tool and arguments store nothing new and
 * supersede nothing, the widget of the SAME step (same id, same hash) is written into the new reply, and the model
 * reads that the waiting step was shown again. A repeat in the same turn — also of the re-show — stays refused; an
 * expired step is asked anew as a new step; a click after the re-show runs the step exactly once. A member of a list
 * gets the card of its list again, once per turn.
 */
class AgentStepConfirmationShownAgainDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 100;

    protected const int OWNER_ACCOUNT_ID = 7;

    protected const int FIRST_TURN_MESSAGE_ID = 900;

    protected const int LATER_TURN_MESSAGE_ID = 905;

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

    public function testAStepAskedAgainInALaterTurnShowsTheSameWaitingStepAgainOncePerTurn(): void
    {
        $firstVerdict = $this->holdInFirstTurn('Urkunden', 'first');
        $repeatInFirstTurn = $this->holdInFirstTurn('Urkunden', 'repeat');
        self::assertTrue($repeatInFirstTurn?->isRepeatOfStepStoredInThisTurn, 'a repeat in the same turn stays refused');
        self::assertFalse($repeatInFirstTurn->isWaitingStepShownAgain);
        self::assertSame(1, $this->stepConfirmationsService->shownWidgetCount);
        $this->moveStepsBeforeTheLaterTurn();

        // the owner writes again ("the button does not work"); the agent calls the tool again with the same arguments
        $shownAgainVerdict = $this->holdInLaterTurn('Urkunden', 'again');
        $stepId = (int)$firstVerdict?->stepConfirmationId;
        self::assertSame(OwnerConsentVerdict::FAILURE_AWAITING_OWNER_CLICK, $shownAgainVerdict?->failure);
        self::assertSame($stepId, $shownAgainVerdict->stepConfirmationId, 'the same step, no second one');
        self::assertTrue($shownAgainVerdict->isWaitingStepShownAgain);
        self::assertFalse($shownAgainVerdict->isRepeatOfStepStoredInThisTurn);
        self::assertSame([$stepId, $stepId], $this->stepConfirmationsService->shownWidgetStepIds, 'a new widget of the same step in the new reply');
        self::assertSame(1, $this->countStepRows(), 'nothing new was stored');
        self::assertSame([AgentStepConfirmation::STATUS_OPEN], $this->findStepStatuses(), 'one OPEN step, nothing SUPERSEDED');
        $storedStep = $this->findStep($stepId);
        self::assertSame($this->toolCallIdOf('Urkunden', 'again'), $storedStep?->toolCallId, 'the step carries the call that showed it again');
        self::assertSame(AgentStepConfirmation::computeContentHash('createDriveFolder', ['name' => 'Urkunden']), $storedStep?->contentHash, 'same hash');

        $shownAgainText = $shownAgainVerdict->buildModelFacingText($this->requestOf('Urkunden'));
        self::assertStringStartsWith('NOT DONE YET', $shownAgainText);
        self::assertStringContainsString('#' . $stepId, $shownAgainText);
        self::assertStringContainsString('its widget is shown again now in this reply', $shownAgainText);
        self::assertStringContainsString('nothing new was stored', $shownAgainText);

        // a further call in the same later turn: refused, no third widget
        $repeatInLaterTurn = $this->holdInLaterTurn('Urkunden', 'again-repeat');
        self::assertTrue($repeatInLaterTurn?->isRepeatOfStepStoredInThisTurn);
        self::assertFalse($repeatInLaterTurn->isWaitingStepShownAgain);
        self::assertSame($stepId, $repeatInLaterTurn->stepConfirmationId);
        self::assertSame(2, $this->stepConfirmationsService->shownWidgetCount, 'a repeat of the re-show in the same turn writes nothing');
        self::assertSame(1, $this->countStepRows());
    }

    public function testAClickAfterTheReShowRunsTheStepExactlyOnce(): void
    {
        $firstVerdict = $this->holdInFirstTurn('Urkunden', 'first');
        $this->moveStepsBeforeTheLaterTurn();
        $this->holdInLaterTurn('Urkunden', 'again');
        $stepId = (int)$firstVerdict?->stepConfirmationId;
        $contentHash = (string)$this->findStep($stepId)?->contentHash;

        $ranStep = $this->stepConfirmationsService->execute(self::CONVERSATION_ID, $stepId, $contentHash, self::OWNER_ACCOUNT_ID, false);
        self::assertSame(AgentStepConfirmation::STATUS_EXECUTED, $ranStep->status);
        self::assertSame([$stepId], $this->stepConfirmationsService->runStepIds);

        // the older card (same step, same hash) clicked afterwards: refused, nothing runs again
        try {
            $this->stepConfirmationsService->execute(self::CONVERSATION_ID, $stepId, $contentHash, self::OWNER_ACCOUNT_ID, false);
            self::fail('a second click must not run the step again');
        } catch (ForbiddenException) {
        }
        self::assertSame([$stepId], $this->stepConfirmationsService->runStepIds, 'the step ran exactly once');
    }

    public function testAnExpiredStepAskedAgainIsANewStep(): void
    {
        $firstVerdict = $this->holdInFirstTurn('Urkunden', 'first');
        $this->moveStepsBeforeTheLaterTurn('-2 hours');
        $this->stepConfirmationsService->sweepSteps();

        $laterVerdict = $this->holdInLaterTurn('Urkunden', 'again');
        self::assertNotSame($firstVerdict?->stepConfirmationId, $laterVerdict?->stepConfirmationId, 'a new step');
        self::assertFalse($laterVerdict?->isWaitingStepShownAgain);
        self::assertSame(2, $this->countStepRows());
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->findStep((int)$laterVerdict?->stepConfirmationId)?->status);
        self::assertStringContainsString('The step is stored exactly as you called it', $laterVerdict->buildModelFacingText($this->requestOf('Urkunden')));
    }

    public function testAMemberOfAListAskedAgainInALaterTurnShowsTheCardOfItsListOnce(): void
    {
        $headVerdict = $this->holdInFirstTurn('Urkunden', 'first', 'drive-write|clouddrive|team');
        $memberVerdict = $this->holdInFirstTurn('Verträge', 'first', 'drive-write|clouddrive|team');
        $headId = (int)$headVerdict?->stepConfirmationId;
        self::assertSame($headId, $memberVerdict?->bundleHeadStepConfirmationId);
        self::assertSame([$headId], $this->stepConfirmationsService->shownWidgetStepIds, 'one card for the list');
        $this->moveStepsBeforeTheLaterTurn();

        $memberShownAgain = $this->holdInLaterTurn('Verträge', 'again', 'drive-write|clouddrive|team');
        self::assertTrue($memberShownAgain?->isWaitingStepShownAgain);
        self::assertSame($memberVerdict->stepConfirmationId, $memberShownAgain->stepConfirmationId);
        self::assertSame([$headId, $headId], $this->stepConfirmationsService->shownWidgetStepIds, 'the card of the list is written again');
        self::assertStringContainsString('the card of step #' . $headId, $memberShownAgain->buildModelFacingText($this->requestOf('Verträge')));

        // the head asked again in the same later turn: the card already stands in this turn
        $headAgain = $this->holdInLaterTurn('Urkunden', 'again', 'drive-write|clouddrive|team');
        self::assertTrue($headAgain?->isRepeatOfStepStoredInThisTurn);
        self::assertSame(2, $this->stepConfirmationsService->shownWidgetCount);
        self::assertSame(2, $this->countStepRows());
        self::assertSame([AgentStepConfirmation::STATUS_OPEN, AgentStepConfirmation::STATUS_OPEN], $this->findStepStatuses());
    }

    protected function holdInFirstTurn(string $folderName, string $callLabel, ?string $bundleKey = null): ?OwnerConsentVerdict
    {
        return $this->ownerConsentsService->holdStep(
            $this->provenanceOf($folderName, self::FIRST_TURN_MESSAGE_ID, $callLabel, '-30 minutes'),
            $this->conversation,
            $this->requestOf($folderName, $bundleKey)
        );
    }

    protected function holdInLaterTurn(string $folderName, string $callLabel, ?string $bundleKey = null): ?OwnerConsentVerdict
    {
        return $this->ownerConsentsService->holdStep(
            $this->provenanceOf($folderName, self::LATER_TURN_MESSAGE_ID, $callLabel, '-1 minute'),
            $this->conversation,
            $this->requestOf($folderName, $bundleKey)
        );
    }

    /**
     * The steps of the first turn as they stand when the owner writes again: stored before the later turn's message
     * (and, with `$expiresAt`, past their expiry). The rows carry the real write time, so they are moved back here.
     */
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
            . ' WHERE ' . $sqlDialect->quote('aiConversationId') . ' = ?',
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

    protected function toolCallIdOf(string $folderName, string $callLabel): string
    {
        return 'call_' . md5($callLabel . $folderName);
    }

    /** A call of `createDriveFolder` in the turn of owner message `$sourceMessageId`, written at `$ownerMessageTime` */
    protected function provenanceOf(string $folderName, int $sourceMessageId, string $callLabel, string $ownerMessageTime): AgentToolCallProvenance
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
