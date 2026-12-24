<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionMailDraft;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentWorkingState;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\OwnerDevice;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Exceptions\Conversations\OwnerConsentMissingException;
use DDD\Tests\Agents\Support\Connections\SendByRuleReasonAgentConnectionOperationsService;
use PHPUnit\Framework\TestCase;

/**
 * SEND_BY_RULE in a conversation that members of its space read: only the conversation's own account writes its user
 * TEXT rows, so an address the owner typed there covers the send as in a private conversation. An address from
 * anywhere else, a chat thread, a turn that read third parties' text, an unattended run and another account's step
 * still ask — and the refusal names why.
 */
class AgentConnectionSendByRuleInReadOnlySharedConversationTest extends TestCase
{
    protected const int OWNER_ACCOUNT_ID = 11;

    protected const string ADDRESS = 'partner@example.org';

    public function testAnAddressTheOwnerTypedIsCoveredWhateverWhoReadsTheConversation(): void
    {
        // the double throws when asked whether others read the conversation: the rule must not depend on it
        self::assertNull($this->buildService()->findReasonOfRule($this->buildSend('Schick die Datei an ' . self::ADDRESS . '.')));
    }

    public function testAnAddressOnlyFromAToolResultAsks(): void
    {
        $agentConnectionOperation = $this->buildSend('Schick die Datei an den Partner.', addressInToolResult: true);
        self::assertSame(
            AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_RECIPIENT_NOT_TYPED_BY_OWNER,
            $this->buildService()->findReasonOfRule($agentConnectionOperation)
        );
    }

    public function testAChatThreadAsks(): void
    {
        $service = $this->buildService();
        $service->isSharedChatThread = true;
        self::assertSame(AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_CHAT_THREAD, $service->findReasonOfRule($this->buildSend('an ' . self::ADDRESS)));

        $agentConnectionOperation = $this->buildSend('an ' . self::ADDRESS);
        $agentConnectionOperation->callProvenance->sourceUserMessage->ownerDevice = new OwnerDevice();
        $agentConnectionOperation->callProvenance->sourceUserMessage->ownerDevice->kind = OwnerDevice::KIND_CHAT_CONNECTION;
        self::assertSame(AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_CHAT_THREAD, $this->buildService()->findReasonOfRule($agentConnectionOperation), 'a turn that came in through a chat');
    }

    public function testATurnThatReadThirdPartiesTextAsksAndSaysWhy(): void
    {
        $service = $this->buildService();
        $service->untrustedSignalLabels = ['mail'];
        self::assertSame(AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_UNTRUSTED_READ, $service->findReasonAsked($this->buildSend('an ' . self::ADDRESS)));
    }

    public function testAnUnattendedRunWaits(): void
    {
        $service = $this->buildService();
        $service->isUnattended = true;
        self::assertSame(AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_UNATTENDED, $service->findReasonOfRule($this->buildSend('an ' . self::ADDRESS)));
    }

    public function testAStepOfAnotherAccountThanTheConversationsIsNotCovered(): void
    {
        $agentConnectionOperation = $this->buildSend('an ' . self::ADDRESS);
        $agentConnectionOperation->actingAccountId = self::OWNER_ACCOUNT_ID + 1;
        self::assertSame(AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_NOT_OWNERS_CONVERSATION, $this->buildService()->findReasonOfRule($agentConnectionOperation));
    }

    public function testARemovalNamesNoRuleReason(): void
    {
        $agentConnectionOperation = $this->buildSend('an ' . self::ADDRESS);
        $agentConnectionOperation->operation = AgentConnectionPermission::REMOVING_OPERATIONS[0];
        self::assertNull($this->buildService()->findReasonAsked($agentConnectionOperation), 'a removal always asks; the rule never covered it');
    }

    public function testTheReasonIsAppendedOnceToTheRefusal(): void
    {
        $service = new class extends AgentConnectionOperationsService {
            public function append(OwnerConsentMissingException $consentMissing, ?string $reason): OwnerConsentMissingException
            {
                return $this->appendSendByRuleReason($consentMissing, $reason);
            }
        };
        $refusal = new OwnerConsentMissingException('NOT DONE YET.');
        $withReason = $service->append($refusal, AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_RECIPIENT_NOT_TYPED_BY_OWNER);
        self::assertSame('NOT DONE YET. ' . AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_RECIPIENT_NOT_TYPED_BY_OWNER, $withReason->getMessage());
        self::assertSame($withReason, $service->append($withReason, AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_RECIPIENT_NOT_TYPED_BY_OWNER));
        self::assertSame($refusal, $service->append($refusal, null));
    }

    public function testAnAddressAnotherAccountTypedIntoTheConversationIsNoOwnersAddress(): void
    {
        // an application whose write rule lets a parent account write into the conversation: the row is marked
        $agentConnectionOperation = $this->buildSend('an ' . self::ADDRESS);
        $agentWorkingState = $agentConnectionOperation->callProvenance->conversation->getOrCreateAgentWorkingState();
        $agentWorkingState->markOwnerMessageWrittenByOtherAccount(1);
        self::assertSame([], $this->buildService()->findAddressesNamedByOwner($agentConnectionOperation));
        self::assertSame(
            AgentConnectionOperationsService::SEND_BY_RULE_NOT_COVERED_RECIPIENT_NOT_TYPED_BY_OWNER,
            $this->buildService()->findReasonOfRule($agentConnectionOperation)
        );

        // the mark survives the working state's round trip through the database
        $restoredWorkingState = new AgentWorkingState();
        $restoredWorkingState->mapFromRepository($agentWorkingState->mapToRepository());
        self::assertTrue($restoredWorkingState->isOwnerMessageWrittenByOtherAccount(1));
        self::assertFalse($restoredWorkingState->isOwnerMessageWrittenByOtherAccount(0));
    }

    public function testAnAddressAnImpersonatingAdminTypedIsCoveredLikeTheOwnersOwn(): void
    {
        // the admin stamp only records who typed: an admin operating the customer's session orders like the owner
        $agentConnectionOperation = $this->buildSend('an ' . self::ADDRESS);
        $agentConnectionOperation->callProvenance->sourceUserMessage->id = 501;
        $agentConnectionOperation->callProvenance->conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(1, 501, 99);
        self::assertSame([self::ADDRESS], $this->buildService()->findAddressesNamedByOwner($agentConnectionOperation));
        self::assertNull($this->buildService()->findReasonOfRule($agentConnectionOperation));
    }

    public function testAnAdminsOwnRowInTheirOwnConversationStaysTheOwnersAddress(): void
    {
        // an admin account typing in its own conversation is stamped as admin-operated too: the stamp names the owner
        $agentConnectionOperation = $this->buildSend('an ' . self::ADDRESS);
        $agentConnectionOperation->callProvenance->sourceUserMessage->id = 501;
        $agentConnectionOperation->callProvenance->conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(1, 501, self::OWNER_ACCOUNT_ID);
        self::assertSame([self::ADDRESS], $this->buildService()->findAddressesNamedByOwner($agentConnectionOperation));
        self::assertNull($this->buildService()->findReasonOfRule($agentConnectionOperation));
    }

    public function testAnAddressAnAdminTypedInTheAdminConsoleIsCoveredAndAPlatformRowIsNot(): void
    {
        $agentConnectionOperation = $this->buildSend('an ' . self::ADDRESS);
        $agentConnectionOperation->callProvenance->sourceUserMessage->ownerDevice = OwnerDevice::adminConsole();
        $agentConnectionOperation->callProvenance->sourceUserMessage->id = 501;
        $agentConnectionOperation->callProvenance->conversation->getOrCreateAgentWorkingState()->markOwnerMessageOperatedByAdmin(1, 501, 99);
        self::assertNull($this->buildService()->findReasonOfRule($agentConnectionOperation));

        $agentConnectionOperation->callProvenance->conversation->getOrCreateAgentWorkingState()->markOwnerMessageWrittenByPlatform(1);
        self::assertSame([], $this->buildService()->findAddressesNamedByOwner($agentConnectionOperation), 'a row the platform wrote');
    }

    protected function buildService(): SendByRuleReasonAgentConnectionOperationsService
    {
        return new SendByRuleReasonAgentConnectionOperationsService();
    }

    /** A send to {@see ADDRESS} in a conversation of the owner; the address sits in the owner's order or only in a tool result */
    protected function buildSend(string $ownerOrder, bool $addressInToolResult = false): AgentConnectionOperation
    {
        $messages = new AIConversationMessages();
        $toolRow = $this->buildRow(0, AIConversationMessage::ROLE_ASSISTANT, AIConversationMessage::AUTHOR_TOOL, $addressInToolResult ? 'Kontakt: ' . self::ADDRESS : 'keine Treffer');
        $toolRow->messageType = AIConversationMessage::MESSAGE_TOOL_MESSAGE;
        $messages->add($toolRow);
        $ownerRow = $this->buildRow(1, AIConversationMessage::ROLE_USER, AIConversationMessage::AUTHOR_USER, $ownerOrder);
        $messages->add($ownerRow);
        $conversation = AIConversation::newInstance();
        $conversation->id = 70;
        $conversation->accountId = self::OWNER_ACCOUNT_ID;
        $callProvenance = new AgentToolCallProvenance(sourceUserMessage: $ownerRow, conversationId: 70, conversationMessages: $messages, conversation: $conversation);
        $mailDraft = AgentConnectionMailDraft::newInstance();
        $mailDraft->to = [self::ADDRESS];
        $mailDraft->subject = 'Datei';
        $mailDraft->bodyText = 'Anbei die Datei.';
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = 3;
        $agentConnectionOperation = AgentConnectionOperation::create($agentConnection, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionAction::OPERATION_SEND, 'sendMail', self::OWNER_ACCOUNT_ID, $callProvenance);
        $agentConnectionOperation->stepArguments->mailDraft = $mailDraft;
        $agentConnectionOperation->recipients = [self::ADDRESS];
        return $agentConnectionOperation;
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
}
