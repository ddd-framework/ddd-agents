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
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmation;
use DDD\Domain\AI\Repo\DB\Conversations\StepConfirmations\DBAgentStepConfirmationModel;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStepConfirmationGetResponseDto;
use DDD\Tests\Agents\Support\DatabaseTestCase;

/**
 * Consent bundles against the database, on both engines: the gated steps of one turn with the same bundle key join one
 * card (at most the cap; a new turn or a full bundle starts a new one), the owner reads the list and its hash, the
 * click runs every step with its own outcome after one all-or-nothing claim (409 for a changed list and for a client
 * without the hash), a discard refuses the list, the reaper expires it as a whole, and a row without the bundle key
 * (written before bundling) reads and runs as a single step. Inside a list a newer step for the same tool and target
 * replaces the open one (also the head, which hands the list over); outside a list the supersede rule is unchanged.
 * The bundle has no column of its own.
 */
class AgentStepConfirmationBundlesDatabaseTest extends DatabaseTestCase
{
    protected const int CONVERSATION_ID = 100;

    protected const int OWNER_ACCOUNT_ID = 7;

    protected const string BUNDLE_KEY = 'drive-write|clouddrive|team';

    protected AgentStepConfirmationsServiceWithScriptedRunsDouble $stepConfirmationsService;

    protected AIConversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        $this->insertRow(DBAIConversationModel::getTableName(), ['id' => self::CONVERSATION_ID, 'runState' => AIConversationRunState::IDLE]);
        $this->stepConfirmationsService = new AgentStepConfirmationsServiceWithScriptedRunsDouble();
        $this->replaceService(AgentStepConfirmationsService::class, $this->stepConfirmationsService);
        $this->conversation = new AIConversation();
        $this->conversation->id = self::CONVERSATION_ID;
        $this->conversation->accountId = self::OWNER_ACCOUNT_ID;
    }

    protected function onTearDown(): void
    {
        DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
    }

    public function testStepsOfOneTurnWithTheSameKeyJoinOneCardAndTheToolSaysSo(): void
    {
        $ownerConsentsService = new OwnerConsentsServiceHoldingStepsDouble();

        $headVerdict = $ownerConsentsService->holdStep($this->provenanceOf('createDriveFolder', 'Urkunden', 900), $this->conversation, $this->requestOf('Urkunden'));
        $memberVerdict = $ownerConsentsService->holdStep($this->provenanceOf('createDriveFolder', 'Verträge', 900), $this->conversation, $this->requestOf('Verträge'));
        $unbundledVerdict = $ownerConsentsService->holdStep($this->provenanceOf('createDriveFolder', 'Privat', 900), $this->conversation, $this->requestOf('Privat', null));

        self::assertSame(2, $this->stepConfirmationsService->shownWidgetCount, 'the head and the unbundled step get a card; the joined step none');
        self::assertTrue($headVerdict?->isBundleHead);
        self::assertSame(OwnerConsentVerdict::FAILURE_AWAITING_OWNER_CLICK, $memberVerdict?->failure);
        self::assertSame($headVerdict->stepConfirmationId, $memberVerdict->bundleHeadStepConfirmationId);
        self::assertSame(2, $memberVerdict->bundleStepCount);
        $memberText = $memberVerdict->buildModelFacingText($this->requestOf('Verträge'));
        self::assertStringContainsString('added to step #' . $headVerdict->stepConfirmationId . ' (2 steps, waiting for the owner)', $memberText);
        self::assertStringContainsString('Further steps of the same kind in this turn join this card', $headVerdict->buildModelFacingText($this->requestOf('Urkunden')));
        self::assertNull($unbundledVerdict?->bundleHeadStepConfirmationId);

        $head = $this->stepConfirmationsService->findIgnoringRights((int)$headVerdict->stepConfirmationId);
        $member = $this->stepConfirmationsService->findIgnoringRights((int)$memberVerdict->stepConfirmationId);
        self::assertTrue($head?->isBundleHead());
        self::assertSame((int)$head->id, $member?->bundleStepConfirmationId);
        self::assertSame(self::BUNDLE_KEY, $member->bundleKey);
        self::assertEquals($head->expiresAt, $member->expiresAt, 'the member expires with the head');
        self::assertCount(2, $this->stepConfirmationsService->findStepsOfBundle($head));

        $storedMemberRow = $this->findStoredRow(DBAgentStepConfirmationModel::getTableName(), (int)$member->id);
        self::assertArrayNotHasKey('bundleStepConfirmationId', $storedMemberRow, 'no column of its own: no DDL needed');
        $storedTargetText = json_decode((string)$storedMemberRow['targetText'], true);
        self::assertSame((int)$head->id, $storedTargetText[DBAgentStepConfirmation::TARGET_TEXT_STEP_BUNDLE_KEY]['headId']);
    }

    public function testTheOwnerReadsTheListWithEveryStepsLinesAndItsHash(): void
    {
        $head = $this->openStep('Urkunden', 900);
        $this->openStep('Verträge', 900);
        $responseDto = new AIConversationStepConfirmationGetResponseDto();
        $responseDto->agentStepConfirmation = $head;
        $responseDto->bundleSteps = $this->stepConfirmationsService->findStepsOfBundle($head);
        $responseDto->bundleHash = AgentStepConfirmation::computeBundleHash($responseDto->bundleSteps);

        $readResponse = json_decode((string)json_encode($responseDto->toObject()), true);
        $readSteps = $readResponse['bundleSteps']['elements'] ?? $readResponse['bundleSteps'];
        self::assertSame(['create folder Urkunden', 'create folder Verträge'], array_column($readSteps, 'targetLine'));
        self::assertSame('people of the team space see the folder', $readSteps[1]['consequenceLine']);
        self::assertSame((int)$head->id, $readSteps[1]['bundleStepConfirmationId']);
        self::assertSame(self::BUNDLE_KEY, $readSteps[0]['bundleKey']);
        self::assertArrayNotHasKey('bundleTurnKey', $readSteps[0]);
        self::assertSame(64, strlen($readResponse['bundleHash']));
    }

    public function testAFullBundleAndANewTurnStartANewCard(): void
    {
        $firstHead = $this->openStep('A', 900);
        $this->openStep('B', 900);
        $this->openStep('C', 900);
        $secondHead = $this->openStep('D', 900);
        $nextTurnHead = $this->openStep('E', 901);

        self::assertCount(3, $this->stepConfirmationsService->findStepsOfBundle($firstHead), 'the cap of the double is 3');
        self::assertTrue($secondHead->isBundleHead(), 'one more than the cap starts a new bundle');
        self::assertTrue($nextTurnHead->isBundleHead(), 'a new turn starts a new bundle');
        self::assertCount(1, $this->stepConfirmationsService->findStepsOfBundle($nextTurnHead));
    }

    public function testTheClickRunsEveryStepOfTheListWithItsOwnOutcomeAndOneSignal(): void
    {
        $head = $this->openStep('Urkunden', 900);
        $failingMember = $this->openStep('Verträge', 900, 'createDriveFolderFailing');
        $throwingMember = $this->openStep('Privat', 900, 'createDriveFolderThrowing');
        $this->stepConfirmationsService->toolNamesThatFail = ['createDriveFolderFailing'];
        $this->stepConfirmationsService->toolNamesThatThrow = ['createDriveFolderThrowing'];

        $clickedHead = $this->stepConfirmationsService->execute(self::CONVERSATION_ID, (int)$head->id, (string)$head->contentHash, self::OWNER_ACCOUNT_ID, false, $this->bundleHashOf($head));

        self::assertSame([(int)$head->id, (int)$failingMember->id, (int)$throwingMember->id], $this->stepConfirmationsService->runStepIds, 'one failing step does not stop the others');
        $outcomes = [];
        foreach ($this->stepConfirmationsService->findStepsOfBundle($clickedHead)->getElements() as $bundleStep) {
            $outcomes[(int)$bundleStep->id] = $bundleStep->status;
        }
        self::assertSame([
            (int)$head->id => AgentStepConfirmation::STATUS_EXECUTED,
            (int)$failingMember->id => AgentStepConfirmation::STATUS_FAILED,
            (int)$throwingMember->id => AgentStepConfirmation::STATUS_FAILED,
        ], $outcomes);
        self::assertSame(['scripted failure of createDriveFolderThrowing'], $this->stepConfirmationsService->loggedFailures);
        self::assertCount(1, $this->stepConfirmationsService->signals, 'one signal for the list');
        self::assertStringContainsString('a list of 3 steps', $this->stepConfirmationsService->signals[0]);
        self::assertStringContainsString('#' . $failingMember->id . ' (create folder Verträge): FAILED — the folder exists already', $this->stepConfirmationsService->signals[0]);
        self::assertStringContainsString(AgentStepConfirmationsService::INTERNAL_FAILURE_TEXT, $this->stepConfirmationsService->signals[0]);
    }

    public function testAListThatChangedSinceTheOwnerReadItAnswers409AndRunsNothing(): void
    {
        $head = $this->openStep('Urkunden', 900);
        $this->openStep('Verträge', 900);
        $readBundleHash = $this->bundleHashOf($head);
        $this->openStep('Privat', 900);

        try {
            $this->stepConfirmationsService->execute(self::CONVERSATION_ID, (int)$head->id, (string)$head->contentHash, self::OWNER_ACCOUNT_ID, false, $readBundleHash);
            self::fail('a changed list must not run');
        } catch (ConflictException $listChanged) {
            self::assertSame(AgentStepConfirmationsService::BUNDLE_CHANGED_TEXT, $listChanged->getMessage());
        }
        self::assertSame([], $this->stepConfirmationsService->runStepIds);
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights((int)$head->id)?->status);
    }

    public function testAClientWithoutTheListsHashRunsNoListButStillASingleStep(): void
    {
        $head = $this->openStep('Urkunden', 900);
        $member = $this->openStep('Verträge', 900);

        try {
            $this->stepConfirmationsService->execute(self::CONVERSATION_ID, (int)$head->id, (string)$head->contentHash, self::OWNER_ACCOUNT_ID, false);
            self::fail('an old client must not run steps it never showed');
        } catch (ConflictException $clientOutdated) {
            self::assertSame(AgentStepConfirmationsService::BUNDLE_HASH_MISSING_TEXT, $clientOutdated->getMessage());
        }
        try {
            $this->stepConfirmationsService->execute(self::CONVERSATION_ID, (int)$member->id, (string)$member->contentHash, self::OWNER_ACCOUNT_ID, false);
            self::fail('a member is never clicked on its own');
        } catch (BadRequestException) {
        }
        self::assertSame([], $this->stepConfirmationsService->runStepIds);

        $singleHead = $this->openStep('Archiv', 901);
        $ranStep = $this->stepConfirmationsService->execute(self::CONVERSATION_ID, (int)$singleHead->id, (string)$singleHead->contentHash, self::OWNER_ACCOUNT_ID, false);
        self::assertSame(AgentStepConfirmation::STATUS_EXECUTED, $ranStep->status, 'a bundle of one step runs without the hash, as before');
    }

    public function testThePartialClaimOfAListIsImpossible(): void
    {
        $head = $this->openStep('Urkunden', 900);
        $member = $this->openStep('Verträge', 900);
        $answeredMember = $this->openStep('Privat', 900);
        $answeredMember->status = AgentStepConfirmation::STATUS_DISCARDED;
        $answeredMember->updatePartialIgnoringRights('status');

        self::assertFalse($this->stepConfirmationsService->claimAllOpenSteps($this->stepConfirmationsService->findStepsOfBundle($head), AgentStepConfirmation::STATUS_RUNNING, self::OWNER_ACCOUNT_ID));
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights((int)$head->id)?->status, 'rolled back: the head did not move');
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights((int)$member->id)?->status);

        $this->expectException(ForbiddenException::class);
        $this->stepConfirmationsService->execute(self::CONVERSATION_ID, (int)$head->id, (string)$head->contentHash, self::OWNER_ACCOUNT_ID, false, $this->bundleHashOf($head));
    }

    public function testAStepThatJoinsBetweenTheReadAndTheClaimNeverRunsWithTheClick(): void
    {
        $head = $this->openStep('Urkunden', 900);
        $this->openStep('Verträge', 900);
        $this->stepConfirmationsService->provenanceToOpenBeforeClaim = $this->provenanceOf('createDriveFolder', 'Spät', 900);
        $this->stepConfirmationsService->requestToOpenBeforeClaim = $this->requestOf('Spät');
        $this->stepConfirmationsService->conversationToOpenBeforeClaim = $this->conversation;

        $this->stepConfirmationsService->execute(self::CONVERSATION_ID, (int)$head->id, (string)$head->contentHash, self::OWNER_ACCOUNT_ID, false, $this->bundleHashOf($head));

        self::assertCount(2, $this->stepConfirmationsService->runStepIds, 'only the two steps the owner read ran');
        $lateStep = $this->stepConfirmationsService->findStepsOfBundle($head)->last();
        self::assertSame(AgentStepConfirmation::STATUS_SUPERSEDED, $lateStep?->status);
        self::assertSame(AgentStepConfirmationsService::JOINED_AFTER_REVIEW_TEXT, $lateStep->resultExcerpt);
        self::assertStringContainsString('create folder Spät', $this->stepConfirmationsService->signals[0]);
    }

    public function testADiscardOfTheHeadRefusesTheWholeListWithOneSignal(): void
    {
        $head = $this->openStep('Urkunden', 900);
        $this->openStep('Verträge', 900);
        $this->openStep('Privat', 900);

        $this->stepConfirmationsService->discard(self::CONVERSATION_ID, (int)$head->id, self::OWNER_ACCOUNT_ID, false);

        foreach ($this->stepConfirmationsService->findStepsOfBundle($head)->getElements() as $bundleStep) {
            self::assertSame(AgentStepConfirmation::STATUS_DISCARDED, $bundleStep->status);
        }
        self::assertCount(1, $this->stepConfirmationsService->signals);
        self::assertStringContainsString('a list of 3 steps', $this->stepConfirmationsService->signals[0]);
        self::assertSame([], $this->stepConfirmationsService->runStepIds);
    }

    public function testTheReaperExpiresTheBundleAsAWhole(): void
    {
        $head = $this->openStep('Urkunden', 900);
        $member = $this->openStep('Verträge', 900);
        foreach ([$head, $member] as $bundleStep) {
            $bundleStep->expiresAt = (new DateTime())->modify('-1 hour');
            $bundleStep->updatePartialIgnoringRights('expiresAt');
        }

        self::assertSame([2, 0], $this->stepConfirmationsService->sweepSteps());
        self::assertSame(AgentStepConfirmation::STATUS_EXPIRED, $this->stepConfirmationsService->findIgnoringRights((int)$head->id)?->status);
        self::assertSame(AgentStepConfirmation::STATUS_EXPIRED, $this->stepConfirmationsService->findIgnoringRights((int)$member->id)?->status);
    }

    public function testARowWrittenBeforeBundlingReadsAndRunsAsASingleStep(): void
    {
        $toolArguments = ['name' => 'Alt'];
        $this->insertRow(DBAgentStepConfirmationModel::getTableName(), [
            'id' => 9,
            'accountId' => self::OWNER_ACCOUNT_ID,
            'aiConversationId' => self::CONVERSATION_ID,
            'toolName' => 'createDriveFolder',
            'toolCallId' => 'call_9',
            'toolPackageClass' => 'App\\Presentation\\Mcp\\Drive\\DriveMCPPackage',
            'toolArgumentsJson' => json_encode($toolArguments),
            'contentHash' => AgentStepConfirmation::computeContentHash('createDriveFolder', $toolArguments),
            'status' => AgentStepConfirmation::STATUS_OPEN,
            'targetText' => '{"template":"create folder %name%","replacements":{"name":"Alt"}}',
        ]);

        $legacyStep = $this->stepConfirmationsService->findIgnoringRights(9);
        self::assertNull($legacyStep?->bundleKey);
        self::assertFalse($legacyStep->isBundleHead());
        self::assertCount(1, $this->stepConfirmationsService->findStepsOfBundle($legacyStep));
        $ranStep = $this->stepConfirmationsService->execute(self::CONVERSATION_ID, 9, (string)$legacyStep->contentHash, self::OWNER_ACCOUNT_ID, false);
        self::assertSame(AgentStepConfirmation::STATUS_EXECUTED, $ranStep->status);
    }

    public function testANewerStepForTheSameTargetReplacesTheOpenMemberOfTheList(): void
    {
        $head = $this->openStep('Urkunden', 900);
        $firstMove = $this->openStep('Verträge', 900, 'createDriveFolder', ['moveTo' => '/Archiv']);
        $readBundleHash = $this->bundleHashOf($head);

        $secondMove = $this->openStep('Verträge', 900, 'createDriveFolder', ['moveTo' => '/Ablage']);

        self::assertTrue($secondMove->isBundleMember());
        self::assertSame([(int)$head->id, (int)$secondMove->id], $this->getStepIds($this->stepConfirmationsService->findStepsOfBundle($head)), 'one member for the target: the newer one');
        $replacedMove = $this->stepConfirmationsService->findIgnoringRights((int)$firstMove->id);
        self::assertSame(AgentStepConfirmation::STATUS_SUPERSEDED, $replacedMove?->status);
        self::assertSame(sprintf(AgentStepConfirmationsService::REPLACED_IN_BUNDLE_TEXT, (int)$secondMove->id), $replacedMove->resultExcerpt);
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights((int)$head->id)?->status, 'another target of the list stays');

        try {
            $this->stepConfirmationsService->execute(self::CONVERSATION_ID, (int)$head->id, (string)$head->contentHash, self::OWNER_ACCOUNT_ID, false, $readBundleHash);
            self::fail('the list the owner read before the replacement must not run');
        } catch (ConflictException $listChanged) {
            self::assertSame(AgentStepConfirmationsService::BUNDLE_CHANGED_TEXT, $listChanged->getMessage());
        }
        self::assertSame([], $this->stepConfirmationsService->runStepIds);

        $this->stepConfirmationsService->execute(self::CONVERSATION_ID, (int)$head->id, (string)$head->contentHash, self::OWNER_ACCOUNT_ID, false, $this->bundleHashOf($head));
        self::assertSame([(int)$head->id, (int)$secondMove->id], $this->stepConfirmationsService->runStepIds, 'only the newer move runs');
    }

    public function testANewerStepForTheHeadsTargetTakesOverTheList(): void
    {
        $firstHead = $this->openStep('Urkunden', 900, 'createDriveFolder', ['moveTo' => '/Archiv']);
        $member = $this->openStep('Verträge', 900);
        $readBundleHash = $this->bundleHashOf($firstHead);

        $newHead = $this->openStep('Urkunden', 900, 'createDriveFolder', ['moveTo' => '/Ablage']);

        self::assertTrue($newHead->isBundleHead(), 'the newer step heads the list (and gets the card)');
        self::assertEquals($firstHead->expiresAt, $newHead->expiresAt, 'the list keeps its expiry');
        self::assertSame([(int)$newHead->id, (int)$member->id], $this->getStepIds($this->stepConfirmationsService->findStepsOfBundle($newHead)), 'head first, the member moved over');
        self::assertSame((int)$newHead->id, $this->stepConfirmationsService->findIgnoringRights((int)$member->id)?->bundleStepConfirmationId);
        $replacedHead = $this->stepConfirmationsService->findIgnoringRights((int)$firstHead->id);
        self::assertSame(AgentStepConfirmation::STATUS_SUPERSEDED, $replacedHead?->status);
        self::assertSame([(int)$firstHead->id], $this->getStepIds($this->stepConfirmationsService->findStepsOfBundle($replacedHead)), 'the old card lists only itself');

        try {
            $this->stepConfirmationsService->execute(self::CONVERSATION_ID, (int)$firstHead->id, (string)$firstHead->contentHash, self::OWNER_ACCOUNT_ID, false, $readBundleHash);
            self::fail('the old card must not run');
        } catch (ConflictException $listChanged) {
            self::assertSame(AgentStepConfirmationsService::BUNDLE_CHANGED_TEXT, $listChanged->getMessage());
        }
        self::assertSame([], $this->stepConfirmationsService->runStepIds);

        $this->stepConfirmationsService->execute(self::CONVERSATION_ID, (int)$newHead->id, (string)$newHead->contentHash, self::OWNER_ACCOUNT_ID, false, $this->bundleHashOf($newHead));
        self::assertSame([(int)$newHead->id, (int)$member->id], $this->stepConfirmationsService->runStepIds);
    }

    public function testOutsideAListTheNewerStepSupersedesTheOpenStepOfTheSameTargetAsBefore(): void
    {
        $listMember = $this->openStep('Privat', 900, 'createDriveFolder', [], self::BUNDLE_KEY);
        $firstUnbundled = $this->openStep('Privat', 901, 'createDriveFolder', ['moveTo' => '/Archiv'], null);
        $otherTarget = $this->openStep('Archiv', 901, 'createDriveFolder', [], null);

        $secondUnbundled = $this->openStep('Privat', 901, 'createDriveFolder', ['moveTo' => '/Ablage'], null);

        $supersededStep = $this->stepConfirmationsService->findIgnoringRights((int)$firstUnbundled->id);
        self::assertSame(AgentStepConfirmation::STATUS_SUPERSEDED, $supersededStep?->status);
        self::assertNull($supersededStep->resultExcerpt ?? null, 'the plain supersede, no list text');
        self::assertFalse(AgentStepConfirmationsService::isReplacedInBundle($supersededStep));
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights((int)$secondUnbundled->id)?->status);
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights((int)$otherTarget->id)?->status, 'another target stays');
        self::assertSame(AgentStepConfirmation::STATUS_OPEN, $this->stepConfirmationsService->findIgnoringRights((int)$listMember->id)?->status, 'a step of a list is never superseded from outside it');
    }

    /** @return int[] */
    protected function getStepIds(AgentStepConfirmations $agentStepConfirmations): array
    {
        return array_map(static fn(AgentStepConfirmation $agentStepConfirmation): int => (int)$agentStepConfirmation->id, $agentStepConfirmations->getElements());
    }

    /** @param array<string, string> $furtherArguments arguments beside the name: a different step for the same target */
    protected function openStep(
        string $folderName,
        int $sourceMessageId,
        string $toolName = 'createDriveFolder',
        array $furtherArguments = [],
        ?string $bundleKey = self::BUNDLE_KEY
    ): AgentStepConfirmation {
        $callProvenance = $this->provenanceOf($toolName, $folderName, $sourceMessageId);
        $callProvenance->toolArguments = ['name' => $folderName] + $furtherArguments;
        $agentStepConfirmation = $this->stepConfirmationsService->openForStep(
            $callProvenance,
            $this->conversation,
            $this->requestOf($folderName, $bundleKey, $toolName)
        );
        self::assertNotNull($agentStepConfirmation);
        return $this->stepConfirmationsService->findIgnoringRights((int)$agentStepConfirmation->id) ?? $agentStepConfirmation;
    }

    protected function bundleHashOf(AgentStepConfirmation $head): string
    {
        return AgentStepConfirmation::computeBundleHash($this->stepConfirmationsService->findStepsOfBundle($head));
    }

    protected function provenanceOf(string $toolName, string $folderName, int $sourceMessageId): AgentToolCallProvenance
    {
        $sourceUserMessage = new AIConversationMessage();
        $sourceUserMessage->id = $sourceMessageId;
        $callProvenance = new AgentToolCallProvenance(conversationId: self::CONVERSATION_ID, toolName: $toolName);
        $callProvenance->sourceUserMessage = $sourceUserMessage;
        $callProvenance->toolCallId = 'call_' . md5($toolName . $folderName);
        $callProvenance->toolPackageClass = 'App\\Presentation\\Mcp\\Drive\\DriveMCPPackage';
        $callProvenance->toolArguments = ['name' => $folderName];
        return $callProvenance;
    }

    protected function requestOf(string $folderName, ?string $bundleKey = self::BUNDLE_KEY, string $toolName = 'createDriveFolder'): OwnerConsentRequest
    {
        return OwnerConsentRequest::forAction(
            $toolName,
            'DRIVE_WRITE',
            'create folder ' . $folderName,
            'people of the team space see the folder',
            'folder:' . $folderName
        )->withBundleKey($bundleKey);
    }
}
