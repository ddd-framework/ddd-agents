<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\ContinueInPersonalSpaceConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ExtendConnectionPermissionConversationWidget;
use DDD\Domain\AI\Entities\Drives\AgentDriveSkippedConnectionDrive;
use DDD\Domain\AI\Entities\Drives\AgentDriveSkippedConnectionDrives;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\PerConnectionReleasesAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\SkippedDrivesAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A drive search names every connected drive the gate refuses in its conversation, with the reason: the audience gate
 * (a connection "only for me" in a conversation others read: its owner gets the button to continue in the personal
 * space) or the level gate (FILES OFF in this space: its owner gets the button to the settings). Anyone else gets the
 * reason only; a drive the call may read is never named. While another connected drive is searched in the same call, a
 * restricted drive is still named but nobody gets a button for it.
 */
class AgentConnectionSkippedDrivesTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 1;
    protected const int MEMBER_ACCOUNT_ID = 5;
    protected const int SHARED_CONVERSATION_ID = 700;
    protected const int OWN_CONVERSATION_ID = 600;
    protected const int AGENT_SPACE_ID = 13;

    public function testAnOwnDriveOnlyForMeInAConversationOthersReadIsNamedAndItsOwnerGetsTheContinueButton(): void
    {
        $operationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: null);

        $skippedConnectionDrives = $operationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID));

        self::assertCount(1, $skippedConnectionDrives->getElements());
        $skippedConnectionDrive = $skippedConnectionDrives->first();
        self::assertInstanceOf(AgentDriveSkippedConnectionDrive::class, $skippedConnectionDrive);
        self::assertSame('Not searched here: the connected drive "Anna (Google)" (its connection is "only for me" and others read this conversation).', $skippedConnectionDrive->buildResultLine());
        self::assertStringContainsString('continues the request in the owner\'s personal space is already shown below', $skippedConnectionDrive->refusalText);
        self::assertCount(1, $operationsService->appendedWidgets);
        self::assertInstanceOf(ContinueInPersonalSpaceConversationWidget::class, $operationsService->appendedWidgets[0]);
        self::assertSame(1, $operationsService->auditedRefusalCount, 'the refusal is audited like a refused read of the connection tools');
    }

    public function testASequentialCallWritesTheButtonAndNamesNoParallelHint(): void
    {
        $operationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: AgentConnectionPermission::LEVEL_OFF);

        $skippedConnectionDrives = $operationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID));

        self::assertCount(1, $operationsService->appendedWidgets, 'a call on its own writes the owner\'s button');
        self::assertFalse($skippedConnectionDrives->first()?->isOwnerButtonWithheldInParallelCall);
        self::assertStringNotContainsString(AgentDriveSkippedConnectionDrive::BUTTON_WITHHELD_IN_PARALLEL_CALL_HINT, implode("\n", $skippedConnectionDrives->buildResultLines()));
        self::assertStringNotContainsString('No button is shown', implode("\n", $skippedConnectionDrives->buildGuidanceLines()));
    }

    public function testAParallelCallOfTheOwnerWritesNoContinueButtonAndSaysToAskAgainOnItsOwn(): void
    {
        $operationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: null);
        $callProvenance = $this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID);
        $callProvenance->isInParallelToolCallChild = true;

        $skippedConnectionDrives = $operationsService->findSkippedConnectionDrivesOfCall($callProvenance);

        self::assertSame([], $operationsService->appendedWidgets, 'a parallel call writes no conversation row');
        self::assertSame(['Not searched here: the connected drive "Anna (Google)" (its connection is "only for me" and others read this conversation); ask again on its own to get the button.'], $skippedConnectionDrives->buildResultLines());
        $guidanceLine = $skippedConnectionDrives->buildGuidanceLines()[0];
        self::assertStringContainsString('offer to continue in a conversation of the owner\'s personal space', $guidanceLine, 'the gate\'s text without a button');
        self::assertStringNotContainsString('already shown below', $guidanceLine);
        self::assertStringContainsString('No button is shown: this search ran beside other tool calls. Call findFiles again on its own', $guidanceLine);
    }

    public function testAParallelCallOfTheOwnerWritesNoSettingsButtonAndSaysToAskAgainOnItsOwn(): void
    {
        $operationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: AgentConnectionPermission::LEVEL_OFF);
        $callProvenance = $this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID);
        $callProvenance->isInParallelToolCallChild = true;

        $skippedConnectionDrives = $operationsService->findSkippedConnectionDrivesOfCall($callProvenance);

        self::assertSame([], $operationsService->appendedWidgets);
        self::assertSame(['Not searched here: the connected drive "Anna (Google)" (FILES is OFF for this connection here); ask again on its own to get the button.'], $skippedConnectionDrives->buildResultLines());
        // the connection's own FILES level is high enough: the release decides, so the reason names the release, never a level raise
        self::assertStringContainsString('shared with this space ("For the space") without FILES', $skippedConnectionDrives->buildGuidanceLines()[0]);
        self::assertStringNotContainsString('Its owner raises the level in the connection settings.', $skippedConnectionDrives->buildGuidanceLines()[0]);
    }

    public function testAParallelCallNamesNoHintWhereACallOnItsOwnWouldWriteNoButtonEither(): void
    {
        $operationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: AgentConnectionPermission::LEVEL_OFF);
        $operationsService->shownWidgetTypes = [ExtendConnectionPermissionConversationWidget::WIDGET_TYPE];
        $callProvenance = $this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID);
        $callProvenance->isInParallelToolCallChild = true;

        $skippedConnectionDrives = $operationsService->findSkippedConnectionDrivesOfCall($callProvenance);

        self::assertSame(['Not searched here: the connected drive "Anna (Google)" (FILES is OFF for this connection here).'], $skippedConnectionDrives->buildResultLines(), 'the button is already shown for this owner message');

        $harnessOperationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: AgentConnectionPermission::LEVEL_OFF);
        $harnessCallProvenance = $this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID);
        $harnessCallProvenance->isInParallelToolCallChild = true;
        $harnessCallProvenance->isEvalHarnessCall = true;
        self::assertFalse($harnessOperationsService->findSkippedConnectionDrivesOfCall($harnessCallProvenance)->first()?->isOwnerButtonWithheldInParallelCall, 'an evaluation harness call writes no row on its own either');
    }

    public function testAParallelCallOfAMemberNamesNoButtonHint(): void
    {
        $operationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: AgentConnectionPermission::LEVEL_OFF);
        $callProvenance = $this->buildCallProvenance(self::MEMBER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID);
        $callProvenance->isInParallelToolCallChild = true;

        $skippedConnectionDrives = $operationsService->findSkippedConnectionDrivesOfCall($callProvenance);

        self::assertSame(['Not searched here: the connected drive "Anna (Google)" (FILES is OFF for this connection here).'], $skippedConnectionDrives->buildResultLines(), 'no button for a member, so nothing to ask again for');
    }

    public function testAMemberSeesADriveWithFilesOffInTheSpaceWithTheReasonOnly(): void
    {
        $operationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: AgentConnectionPermission::LEVEL_OFF);

        $skippedConnectionDrives = $operationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::MEMBER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID));

        self::assertSame(['Not searched here: the connected drive "Anna (Google)" (FILES is OFF for this connection here).'], $skippedConnectionDrives->buildResultLines());
        self::assertStringContainsString('its owner also shares FILES with the space in the connection settings', $skippedConnectionDrives->first()?->refusalText ?? '');
        self::assertStringContainsString('raising the connection\'s own level alone does not lift this limit', $skippedConnectionDrives->first()?->refusalText ?? '');
        self::assertSame([], $operationsService->appendedWidgets, 'no button for anyone but the connection\'s owner');
    }

    public function testTheOwnerOfADriveWithFilesOffInTheSpaceGetsTheSettingsButton(): void
    {
        $operationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: AgentConnectionPermission::LEVEL_OFF);

        $skippedConnectionDrives = $operationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID));

        self::assertSame(['Not searched here: the connected drive "Anna (Google)" (FILES is OFF for this connection here).'], $skippedConnectionDrives->buildResultLines());
        self::assertCount(1, $operationsService->appendedWidgets);
        self::assertInstanceOf(ExtendConnectionPermissionConversationWidget::class, $operationsService->appendedWidgets[0]);
    }

    public function testADriveTheCallMayReadIsNeverNamed(): void
    {
        $releasedOperationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: AgentConnectionPermission::LEVEL_READ);
        self::assertTrue($releasedOperationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::MEMBER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID))->isEmpty(), 'released to the space with FILES');

        $ownConversationOperationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: null);
        self::assertTrue($ownConversationOperationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::OWN_CONVERSATION_ID))->isEmpty(), 'the owner\'s own conversation');
        self::assertSame([], $ownConversationOperationsService->appendedWidgets);
    }

    public function testAConnectionWithoutFilesOrNotConnectedIsNoSkippedDrive(): void
    {
        $withoutFilesOperationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: null, filesLevel: AgentConnectionPermission::LEVEL_OFF);
        self::assertTrue($withoutFilesOperationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID))->isEmpty(), 'FILES off in the connection\'s own settings: no drive at all');

        $expiredOperationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: null);
        $expiredOperationsService->candidateConnections->first()->status = AgentConnection::STATUS_EXPIRED;
        self::assertTrue($expiredOperationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID))->isEmpty());
    }

    public function testAnUnrelatedRestrictedDriveGetsNoButtonWhileAnotherConnectedDriveIsSearched(): void
    {
        $agentConnectionsService = new PerConnectionReleasesAgentConnectionsService();
        $operationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: AgentConnectionPermission::LEVEL_READ, agentConnectionsService: $agentConnectionsService);
        // the team drive is released to the space and searched; Anna's own drive is "only for me"
        $agentConnectionsService->releasedConnectionIds = [78];
        $teamConnection = AgentConnection::newInstance();
        $teamConnection->id = 78;
        $teamConnection->provider = 'GOOGLE';
        $teamConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $teamConnection->accountId = self::OWNER_ACCOUNT_ID;
        $teamConnection->displayName = 'Team (Google)';
        $teamConnection->status = AgentConnection::STATUS_CONNECTED;
        $operationsService->candidateConnections->add($teamConnection);

        $skippedConnectionDrives = $operationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID));

        self::assertCount(1, $skippedConnectionDrives->getElements(), 'the restricted drive is still named');
        self::assertSame([], $operationsService->appendedWidgets, 'no ContinueInPersonalSpace button for a drive the search did not need');
        $skippedConnectionDrive = $skippedConnectionDrives->first();
        self::assertTrue($skippedConnectionDrive->isLeftOutBesideSearchedDrives);
        self::assertSame('Not searched here: the connected drive "Anna (Google)" (its connection is "only for me" and others read this conversation).', $skippedConnectionDrive->buildResultLine());
        self::assertSame(
            'Connected drive "Anna (Google)" not searched (its connection is "only for me" and others read this conversation); other connected drives were searched, so no button is shown for it. Bring it up only when what the owner asked for lies in that drive.',
            $skippedConnectionDrive->buildGuidanceLine()
        );
        self::assertStringNotContainsString('already shown below', $skippedConnectionDrive->refusalText);
    }

    public function testABroadSearchThatFoundFilesElsewhereWritesNoCardForTheSkippedConnection(): void
    {
        $audienceOperationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: null);

        $skippedConnectionDrives = $audienceOperationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID), isAnswerFoundElsewhere: true, searchWords: 'framework contract');

        self::assertSame([], $audienceOperationsService->appendedWidgets, 'no ContinueInPersonalSpace card: the answer lies in the own drive');
        $skippedConnectionDrive = $skippedConnectionDrives->first();
        self::assertTrue($skippedConnectionDrive?->isLeftOutBesideFoundFiles);
        self::assertFalse($skippedConnectionDrive->isLeftOutBesideSearchedDrives);
        self::assertSame('Not searched here: the connected drive "Anna (Google)" (its connection is "only for me" and others read this conversation).', $skippedConnectionDrive->buildResultLine(), 'the tool result still names it');
        self::assertSame(
            'Connected drive "Anna (Google)" not searched (its connection is "only for me" and others read this conversation); the search found files elsewhere, so no button is shown for it. Answer from what was found; bring it up only when what the owner asked for lies in that drive.',
            $skippedConnectionDrive->buildGuidanceLine()
        );
        self::assertSame(1, $audienceOperationsService->auditedRefusalCount, 'the refusal is still audited');

        $levelOperationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: AgentConnectionPermission::LEVEL_OFF);
        $levelOperationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID), isAnswerFoundElsewhere: true);
        self::assertSame([], $levelOperationsService->appendedWidgets, 'no permission card either');
    }

    public function testABroadSearchThatFoundNothingKeepsTheCard(): void
    {
        $operationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: null);

        $skippedConnectionDrives = $operationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID), isAnswerFoundElsewhere: false, searchWords: 'framework contract');

        self::assertCount(1, $operationsService->appendedWidgets);
        self::assertInstanceOf(ContinueInPersonalSpaceConversationWidget::class, $operationsService->appendedWidgets[0]);
        self::assertFalse($skippedConnectionDrives->first()?->isLeftOutBesideFoundFiles);
    }

    public function testAConnectionTheRequestNamesKeepsItsCardAlthoughFilesWereFoundElsewhere(): void
    {
        $namedInMessageOperationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: null);
        $callProvenance = $this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID);
        $callProvenance->sourceUserMessage->message = 'Find the framework contract in Anna\'s drive';

        $skippedConnectionDrives = $namedInMessageOperationsService->findSkippedConnectionDrivesOfCall($callProvenance, isAnswerFoundElsewhere: true, searchWords: 'framework contract');

        self::assertCount(1, $namedInMessageOperationsService->appendedWidgets, 'the owner named the connection: an explicit target');
        self::assertFalse($skippedConnectionDrives->first()?->isLeftOutBesideFoundFiles);

        $namedInWordsOperationsService = $this->buildOperationsService(filesCeilingOfSpaceRelease: AgentConnectionPermission::LEVEL_OFF);
        $namedInWordsOperationsService->findSkippedConnectionDrivesOfCall($this->buildCallProvenance(self::OWNER_ACCOUNT_ID, self::SHARED_CONVERSATION_ID), isAnswerFoundElsewhere: true, searchWords: 'contract anna (google)');
        self::assertCount(1, $namedInWordsOperationsService->appendedWidgets, 'the search words name the connection');
        self::assertInstanceOf(ExtendConnectionPermissionConversationWidget::class, $namedInWordsOperationsService->appendedWidgets[0]);
    }

    public function testTheSetBuildsOneResultAndOneGuidanceLinePerDrive(): void
    {
        $skippedConnectionDrives = new AgentDriveSkippedConnectionDrives();
        $annaDrive = AgentDriveSkippedConnectionDrive::of(77, 'Anna (Google)', 'FILES is OFF for this connection here.', 'The connection allows FILES only at level OFF.');
        $teamDrive = AgentDriveSkippedConnectionDrive::of(78, 'Team (Microsoft)', 'its connection is "only for me" and others read this conversation', 'This conversation is in a shared space.');
        $skippedConnectionDrives->add($annaDrive);
        $skippedConnectionDrives->add($teamDrive);

        self::assertSame([
            'Not searched here: the connected drive "Anna (Google)" (FILES is OFF for this connection here).',
            'Not searched here: the connected drive "Team (Microsoft)" (its connection is "only for me" and others read this conversation).',
        ], $skippedConnectionDrives->buildResultLines());
        self::assertSame('Connected drive "Team (Microsoft)" not searched: This conversation is in a shared space.', $skippedConnectionDrives->buildGuidanceLines()[1]);
    }

    protected function buildOperationsService(?string $filesCeilingOfSpaceRelease, string $filesLevel = AgentConnectionPermission::LEVEL_READ, ?InMemoryAgentConnectionsService $agentConnectionsService = null): SkippedDrivesAgentConnectionOperationsService
    {
        $agentConnectionsService ??= new InMemoryAgentConnectionsService();
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::OWNER_ACCOUNT_ID] = [self::AGENT_SPACE_ID];
        $agentConnectionsService->memberAgentSpaceIdsByAccountId[self::MEMBER_ACCOUNT_ID] = [self::AGENT_SPACE_ID];
        $agentConnectionsService->conversationIdsReadByOthers = [self::SHARED_CONVERSATION_ID];
        foreach ([AgentConnectionPermission::CAPABILITY_FILES => $filesLevel, AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_READ] as $capability => $level) {
            $agentConnectionPermission = AgentConnectionPermission::newInstance();
            $agentConnectionPermission->id = $agentConnectionsService->permissions->count() + 1;
            $agentConnectionPermission->capability = $capability;
            $agentConnectionPermission->level = $level;
            $agentConnectionsService->permissions->add($agentConnectionPermission);
        }
        if ($filesCeilingOfSpaceRelease !== null) {
            $agentConnectionRelease = AgentConnectionRelease::newInstance();
            $agentConnectionRelease->id = 130;
            $agentConnectionRelease->targetType = AgentConnectionRelease::TARGET_AGENT_SPACE;
            $agentConnectionRelease->agentSpaceId = self::AGENT_SPACE_ID;
            $agentConnectionRelease->capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([
                AgentConnectionPermission::CAPABILITY_MAIL => AgentConnectionPermission::LEVEL_READ,
                AgentConnectionPermission::CAPABILITY_FILES => $filesCeilingOfSpaceRelease,
            ]);
            $agentConnectionsService->releases->add($agentConnectionRelease);
        }
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 77;
        $agentConnection->provider = 'GOOGLE';
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = self::OWNER_ACCOUNT_ID;
        $agentConnection->displayName = 'Anna (Google)';
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $operationsService = new SkippedDrivesAgentConnectionOperationsService($agentConnectionsService);
        $operationsService->candidateConnections->add($agentConnection);
        return $operationsService;
    }

    protected function buildCallProvenance(int $actingAccountId, int $conversationId): AgentToolCallProvenance
    {
        $sourceUserMessage = AIConversationMessage::newInstance();
        $sourceUserMessage->indexInConversation = 4;
        $sourceUserMessage->message = 'Find the framework contract';
        // a transient conversation: the writer's checks pass (no phone line, no delegation child), nothing is read
        $callProvenance = new AgentToolCallProvenance(sourceUserMessage: $sourceUserMessage, conversationId: $conversationId, toolName: 'findFiles', conversation: AIConversation::newInstance());
        $callProvenance->agentSpaceId = self::AGENT_SPACE_ID;
        $callProvenance->conversationOwnerAccountId = $actingAccountId;
        return $callProvenance;
    }
}
