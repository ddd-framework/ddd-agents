<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Entities\Conversations\Agent;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * `AgentToolCallProvenance::isCausedByAdmin()` / `getAdminAccountId()`: true only when the owner input that caused THIS
 * call carries the platform's admin stamp (index AND row id); every other call, and every unclear case, reads false.
 */
class AgentToolCallProvenanceCausedByAdminTest extends UnitTestCase
{
    protected const int ADMIN_ACCOUNT_ID = 9;

    public function testACallCausedByTheAdminsStampedMessageNamesTheAdmin(): void
    {
        $conversation = $this->buildConversation();
        $adminRow = $this->addOwnerRow($conversation, 4);
        $conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(4, 104, self::ADMIN_ACCOUNT_ID);
        $callRow = $this->addAssistantCallRow($conversation, 5);

        $agentToolCallProvenance = $this->buildProvenance($conversation, $adminRow, $callRow);
        self::assertTrue($agentToolCallProvenance->isCausedByAdmin());
        self::assertSame(self::ADMIN_ACCOUNT_ID, $agentToolCallProvenance->getAdminAccountId());
    }

    public function testALaterCustomerMessageReadsFalse(): void
    {
        $conversation = $this->buildConversation();
        $this->addOwnerRow($conversation, 4);
        $conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(4, 104, self::ADMIN_ACCOUNT_ID);
        $this->addAssistantCallRow($conversation, 5);
        $customerRow = $this->addOwnerRow($conversation, 6);
        $callRow = $this->addAssistantCallRow($conversation, 7);

        $agentToolCallProvenance = $this->buildProvenance($conversation, $customerRow, $callRow);
        self::assertFalse($agentToolCallProvenance->isCausedByAdmin());
        self::assertNull($agentToolCallProvenance->getAdminAccountId());
    }

    public function testACustomersWidgetClickAfterTheAdminsMessageReadsFalse(): void
    {
        $conversation = $this->buildConversation();
        $adminRow = $this->addOwnerRow($conversation, 4);
        $conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(4, 104, self::ADMIN_ACCOUNT_ID);
        $this->addSignalRow($conversation, 5, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK);
        $callRow = $this->addAssistantCallRow($conversation, 6);

        // the turn's source is still the admin's text row; the click the customer made after it caused the call
        self::assertFalse($this->buildProvenance($conversation, $adminRow, $callRow)->isCausedByAdmin());
    }

    public function testTheAdminsStampedWidgetClickCausesTheCall(): void
    {
        $conversation = $this->buildConversation();
        $customerRow = $this->addOwnerRow($conversation, 4);
        $this->addSignalRow($conversation, 5, AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK);
        $conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(5, 105, self::ADMIN_ACCOUNT_ID);
        $callRow = $this->addAssistantCallRow($conversation, 6);

        self::assertSame(self::ADMIN_ACCOUNT_ID, $this->buildProvenance($conversation, $customerRow, $callRow)->getAdminAccountId());
    }

    public function testTheLoopsOwnNotesBetweenTheMessageAndTheCallChangeNothing(): void
    {
        $conversation = $this->buildConversation();
        $adminRow = $this->addOwnerRow($conversation, 4);
        $conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(4, 104, self::ADMIN_ACCOUNT_ID);
        $this->addAssistantCallRow($conversation, 5);
        $this->addSignalRow($conversation, 6, AIConversationMessage::SIGNAL_SOURCE_MID_TURN_OWNER_INBOUND);
        $callRow = $this->addAssistantCallRow($conversation, 7);

        self::assertTrue($this->buildProvenance($conversation, $adminRow, $callRow)->isCausedByAdmin());
    }

    public function testAnIndexReissuedAfterAnEditIsAnotherRow(): void
    {
        $conversation = $this->buildConversation();
        $conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(4, 104, self::ADMIN_ACCOUNT_ID);
        $customerRowAtTheSameIndex = $this->addOwnerRow($conversation, 4, 999);
        $callRow = $this->addAssistantCallRow($conversation, 5);

        self::assertFalse($this->buildProvenance($conversation, $customerRowAtTheSameIndex, $callRow)->isCausedByAdmin());
    }

    public function testAStateWithoutTheStampReadsFalse(): void
    {
        $conversation = $this->buildConversation();
        $ownerRow = $this->addOwnerRow($conversation, 4);
        $callRow = $this->addAssistantCallRow($conversation, 5);
        self::assertFalse($this->buildProvenance($conversation, $ownerRow, $callRow)->isCausedByAdmin(), 'no working state at all');

        $agentWorkingState = new AgentWorkingState();
        $agentWorkingState->mapFromRepository(['platformWrittenOwnerMessageIndexes' => [4]]);
        $conversation->agentWorkingState = $agentWorkingState;
        self::assertFalse($this->buildProvenance($conversation, $ownerRow, $callRow)->isCausedByAdmin(), 'a state written before the stamp existed');
    }

    public function testAScheduledRunReadsFalse(): void
    {
        $conversation = $this->buildConversation();
        $seedRow = $this->addOwnerRow($conversation, 0);
        $conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(0, 100, self::ADMIN_ACCOUNT_ID);
        $callRow = $this->addAssistantCallRow($conversation, 1);

        $agentToolCallProvenance = new AgentToolCallProvenance($seedRow, $callRow, 70, null, 70, $conversation->messages, 33, 'deleteThing', $conversation);
        self::assertFalse($agentToolCallProvenance->isCausedByAdmin());
        $conversation->scheduleId = 33;
        self::assertFalse($this->buildProvenance($conversation, $seedRow, $callRow)->isCausedByAdmin(), 'the conversation itself is a scheduled run');
    }

    public function testARowRelayedFromAnotherChannelReadsFalse(): void
    {
        $conversation = $this->buildConversation();
        $chatRow = $this->addOwnerRow($conversation, 4);
        $chatRow->ownerDevice = new OwnerDevice();
        $chatRow->ownerDevice->kind = OwnerDevice::KIND_CHAT_CONNECTION;
        $conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(4, 104, self::ADMIN_ACCOUNT_ID);
        $callRow = $this->addAssistantCallRow($conversation, 5);

        self::assertFalse($this->buildProvenance($conversation, $chatRow, $callRow)->isCausedByAdmin());
    }

    public function testCallsOutsideTheOwnersThreadReadFalse(): void
    {
        $conversation = $this->buildConversation();
        $adminRow = $this->addOwnerRow($conversation, 4);
        $conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(4, 104, self::ADMIN_ACCOUNT_ID);
        $callRow = $this->addAssistantCallRow($conversation, 5);

        $inDelegationChild = new AgentToolCallProvenance($adminRow, $callRow, 71, null, 70, $conversation->messages, null, 'deleteThing', $conversation);
        self::assertFalse($inDelegationChild->isCausedByAdmin(), 'a sub-agent');
        self::assertFalse(AgentToolCallProvenance::forEvalHarness(null, $conversation)->isCausedByAdmin(), 'the eval harness');
        self::assertFalse(AgentToolCallProvenance::forDirectCallWithoutAgent()->isCausedByAdmin(), 'a direct call without the agent');
        self::assertFalse((new AgentToolCallProvenance())->isCausedByAdmin(), 'the HTTP-MCP path');
        self::assertFalse((new AgentToolCallProvenance(null, $callRow, 70, null, 70, $conversation->messages, null, 'deleteThing', $conversation))->isCausedByAdmin(), 'no source message');
    }

    public function testTheClickOnAStoredStepNamesTheAdminOnlyWhenRecorded(): void
    {
        $clickedByOwner = AgentToolCallProvenance::forDirectCallWithoutAgent();
        $clickedByOwner->stepConfirmationId = 12;
        self::assertFalse($clickedByOwner->isCausedByAdmin());

        $clickedByAdmin = AgentToolCallProvenance::forDirectCallWithoutAgent();
        $clickedByAdmin->stepConfirmationId = 12;
        $clickedByAdmin->recordOwnerClickByAdmin(self::ADMIN_ACCOUNT_ID);
        self::assertSame(self::ADMIN_ACCOUNT_ID, $clickedByAdmin->getAdminAccountId());

        $notAStep = AgentToolCallProvenance::forDirectCallWithoutAgent();
        $notAStep->recordOwnerClickByAdmin(self::ADMIN_ACCOUNT_ID);
        self::assertFalse($notAStep->isCausedByAdmin(), 'the record is read for the call of a stored step only');
    }

    public function testTheAdminOfAClickIsNeitherSerialisedNorHydrated(): void
    {
        $clickedByAdmin = AgentToolCallProvenance::forDirectCallWithoutAgent();
        $clickedByAdmin->stepConfirmationId = 12;
        $clickedByAdmin->recordOwnerClickByAdmin(self::ADMIN_ACCOUNT_ID);
        self::assertStringNotContainsString('adminAccountId', (string)json_encode($clickedByAdmin->toObject(forPersistence: false)));

        $hydratedProvenance = AgentToolCallProvenance::forDirectCallWithoutAgent();
        $hydratedProvenance->stepConfirmationId = 12;
        $payload = (object)['adminAccountIdOfOwnerClick' => self::ADMIN_ACCOUNT_ID];
        $hydratedProvenance->setPropertiesFromObject($payload);
        self::assertFalse($hydratedProvenance->isCausedByAdmin(), 'a payload never sets it');
    }

    protected function buildConversation(): AIConversation
    {
        $conversation = new AIConversation();
        $conversation->id = 70;
        $conversation->messages = new AIConversationMessages();
        return $conversation;
    }

    protected function addOwnerRow(AIConversation $conversation, int $index, ?int $id = null): AIConversationMessage
    {
        $ownerRow = $this->buildRow($index, $id);
        $ownerRow->role = AIConversationMessage::ROLE_USER;
        $ownerRow->authorType = AIConversationMessage::AUTHOR_USER;
        $ownerRow->messageType = AIConversationMessage::MESSAGE_TEXT;
        $ownerRow->message = 'Delete the draft.';
        $conversation->messages->add($ownerRow);
        return $ownerRow;
    }

    protected function addSignalRow(AIConversation $conversation, int $index, string $signalSource): AIConversationMessage
    {
        $signalRow = $this->buildRow($index);
        $signalRow->role = AIConversationMessage::ROLE_SYSTEM;
        $signalRow->authorType = AIConversationMessage::AUTHOR_AGENT;
        $signalRow->messageType = AIConversationMessage::MESSAGE_SIGNAL;
        $signalRow->signalSource = $signalSource;
        $signalRow->message = 'signal';
        $conversation->messages->add($signalRow);
        return $signalRow;
    }

    protected function addAssistantCallRow(AIConversation $conversation, int $index): AIConversationMessage
    {
        $callRow = $this->buildRow($index);
        $callRow->role = AIConversationMessage::ROLE_ASSISTANT;
        $callRow->authorType = AIConversationMessage::AUTHOR_ASSISTANT;
        $callRow->messageType = AIConversationMessage::MESSAGE_TOOL_CALL;
        $conversation->messages->add($callRow);
        return $callRow;
    }

    protected function buildRow(int $index, ?int $id = null): AIConversationMessage
    {
        $row = AIConversationMessage::newInstance();
        $row->id = $id ?? 100 + $index;
        $row->indexInConversation = $index;
        return $row;
    }

    protected function buildProvenance(AIConversation $conversation, AIConversationMessage $sourceRow, AIConversationMessage $callRow): AgentToolCallProvenance
    {
        return new AgentToolCallProvenance($sourceRow, $callRow, 70, null, 70, $conversation->messages, null, 'deleteThing', $conversation);
    }
}
