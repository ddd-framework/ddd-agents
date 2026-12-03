<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Mandates;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationSchedule;
use DDD\Domain\AI\Entities\Conversations\Schedules\AIConversationScheduleStatus;
use DDD\Domain\AI\Entities\Mandates\AgentMandate;
use DDD\Domain\AI\Entities\Mandates\AgentMandateListItem;
use DDD\Domain\AI\Entities\Mandates\AgentMandateListItems;
use DDD\Domain\AI\Entities\Mandates\Constraints\ConnectionMailSendMandateConstraints;
use DDD\Domain\AI\Entities\Mandates\ScheduleOrders\ScheduleOrderPermissionProposal;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * A mandate as the owner's settings screen lists it: the kind of row (order, permission of an order, standing mandate),
 * what it allows and its bounds in plain words, what it is bound to, how it was granted, and whether it can be revoked.
 */
class AgentMandateListItemTest extends UnitTestCase
{
    public function testTheOrderRowOfAScheduleIsListedAsTheOrderWithItsTaskAndRevocableWhileActive(): void
    {
        $orderRow = self::buildMandate(41, AgentMandate::SCOPE_SCHEDULE, AgentMandate::ACTION_SCHEDULED_ORDER, AgentMandate::STATUS_ACTIVE);
        $orderRow->scheduleId = 7;
        $orderRow->grantSource = AgentMandate::GRANT_SOURCE_OWNER_CLICK;
        $schedule = new AIConversationSchedule();
        $schedule->id = 7;
        $schedule->title = 'Weekly report';
        $schedule->status = AIConversationScheduleStatus::ACTIVE;

        $agentMandateListItem = AgentMandateListItem::forMandate($orderRow, $schedule, null);

        self::assertSame(AgentMandateListItem::KIND_ORDER, $agentMandateListItem->kind);
        self::assertSame(AgentMandate::getActionClassDescription(AgentMandate::ACTION_SCHEDULED_ORDER), $agentMandateListItem->actionClassDescription);
        self::assertSame($schedule->getOwnerFacingLabel(), $agentMandateListItem->scheduleLabel);
        self::assertSame(AIConversationScheduleStatus::ACTIVE, $agentMandateListItem->scheduleStatus);
        self::assertSame(AgentMandate::GRANT_SOURCE_OWNER_CLICK, $agentMandateListItem->grantSource);
        self::assertTrue($agentMandateListItem->canBeRevoked);
        self::assertNull($agentMandateListItem->boundsDescription);
        self::assertNull($agentMandateListItem->permissionProposal);
    }

    public function testTheBoundsOfAFileAndAChatPermissionComeBackAsTheProposalTheyWereWrittenFrom(): void
    {
        $fileProposal = new ScheduleOrderPermissionProposal();
        $fileProposal->kind = ScheduleOrderPermissionProposal::KIND_FILE_WRITE;
        $fileProposal->agentConnectionId = 13;
        $fileProposal->folderExternalId = 'folder-1';
        $fileProposal->folderPathLabel = 'Reports';
        $fileProposal->includesSubfolders = true;
        $fileProposal->allowsUpdates = true;
        $chatProposal = new ScheduleOrderPermissionProposal();
        $chatProposal->kind = ScheduleOrderPermissionProposal::KIND_CHAT_POST;
        $chatProposal->agentConnectionId = 14;
        $chatProposal->channelIds = ['C1'];
        $chatProposal->channelLabels = ['#team'];

        foreach ([$fileProposal, $chatProposal] as $proposal) {
            $readBack = ScheduleOrderPermissionProposal::fromConstraints($proposal->toConstraints());
            self::assertNotNull($readBack);
            foreach (['kind', 'agentConnectionId', 'folderExternalId', 'folderPathLabel', 'includesSubfolders', 'allowsUpdates', 'channelIds', 'channelLabels'] as $fieldName) {
                self::assertEquals($proposal->{$fieldName} ?? null, $readBack->{$fieldName} ?? null, $proposal->kind . ' ' . $fieldName);
            }
        }
    }

    public function testAPermissionRowNamesItsBoundsAndItsConnection(): void
    {
        $permissionRow = self::buildMandate(42, AgentMandate::SCOPE_SCHEDULE, AgentMandate::ACTION_CONNECTION_MAIL_SEND, AgentMandate::STATUS_ACTIVE);
        $permissionRow->scheduleId = 7;
        $permissionRow->orderMandateId = 41;
        $permissionRow->agentConnectionId = 13;
        $permissionRow->constraints = ConnectionMailSendMandateConstraints::create(13, ['ops@team.test']);
        $agentConnection = new AgentConnection();
        $agentConnection->id = 13;
        $agentConnection->displayName = 'Team mailbox';
        $agentConnection->provider = 'FAKE';

        $agentMandateListItem = AgentMandateListItem::forMandate($permissionRow, null, $agentConnection);

        self::assertSame(AgentMandateListItem::KIND_PERMISSION, $agentMandateListItem->kind);
        self::assertSame($permissionRow->constraints->describeForOwner(), $agentMandateListItem->boundsDescription);
        self::assertStringContainsString('ops@team.test', (string)$agentMandateListItem->boundsDescription);
        self::assertSame('Team mailbox', $agentMandateListItem->agentConnectionName);
        self::assertSame('FAKE', $agentMandateListItem->agentConnectionProvider);
        self::assertNull($agentMandateListItem->scheduleLabel, 'a deleted schedule leaves the row as evidence without a label');
        self::assertSame('MAIL_SEND', $agentMandateListItem->permissionProposal?->kind, 'the bounds come back in the form a task is proposed with');
        self::assertSame(13, $agentMandateListItem->permissionProposal?->agentConnectionId);
        self::assertSame(['ops@team.test'], $agentMandateListItem->permissionProposal?->recipientAddresses);
    }

    public function testADraftAndAnEndedRowAreListedButCannotBeRevoked(): void
    {
        foreach ([AgentMandate::STATUS_PROPOSED, AgentMandate::STATUS_REVOKED, AgentMandate::STATUS_SUPERSEDED, AgentMandate::STATUS_EXPIRED] as $status) {
            $orderRow = self::buildMandate(43, AgentMandate::SCOPE_SCHEDULE, AgentMandate::ACTION_SCHEDULED_ORDER, $status);
            self::assertFalse(AgentMandateListItem::forMandate($orderRow, null, null)->canBeRevoked, $status);
        }
    }

    public function testAStandingMandateWrittenBeforeTheGrantSourceReadsAsGrantedInTheChat(): void
    {
        $standingRow = self::buildMandate(44, AgentMandate::SCOPE_UNLIMITED, AgentMandate::ACTION_STANDING_AUTOMATION, AgentMandate::STATUS_ACTIVE);

        $agentMandateListItem = AgentMandateListItem::forMandate($standingRow, null, null);

        self::assertSame(AgentMandateListItem::KIND_STANDING, $agentMandateListItem->kind);
        self::assertSame(AgentMandate::GRANT_SOURCE_DIALOGUE_CHECK, $agentMandateListItem->grantSource);
    }

    public function testTheListNamesTheOwnersAndGrantersOnceAndFindsAnItemByItsMandate(): void
    {
        $orderRow = self::buildMandate(45, AgentMandate::SCOPE_SCHEDULE, AgentMandate::ACTION_SCHEDULED_ORDER, AgentMandate::STATUS_ACTIVE);
        $orderRow->grantedByAccountId = 12;
        $permissionRow = self::buildMandate(46, AgentMandate::SCOPE_SCHEDULE, AgentMandate::ACTION_CONNECTION_MAIL_SEND, AgentMandate::STATUS_ACTIVE);
        $permissionRow->grantedByAccountId = 99;
        $agentMandateListItems = new AgentMandateListItems();
        $orderItem = AgentMandateListItem::forMandate($orderRow, null, null);
        $permissionItem = AgentMandateListItem::forMandate($permissionRow, null, null);
        $agentMandateListItems->add($orderItem, $permissionItem);

        self::assertSame([12, 99], $agentMandateListItems->getAccountIdsToName());
        self::assertSame([45, 46], $agentMandateListItems->getMandateIds());
        self::assertSame($permissionRow, $agentMandateListItems->findItemOfMandateId(46)?->mandate);
        self::assertNull($agentMandateListItems->findItemOfMandateId(47));
    }

    protected static function buildMandate(int $mandateId, string $scopeType, string $actionClass, string $status): AgentMandate
    {
        $agentMandate = new AgentMandate();
        $agentMandate->id = $mandateId;
        $agentMandate->accountId = 12;
        $agentMandate->scopeType = $scopeType;
        $agentMandate->actionClass = $actionClass;
        $agentMandate->status = $status;
        return $agentMandate;
    }
}
