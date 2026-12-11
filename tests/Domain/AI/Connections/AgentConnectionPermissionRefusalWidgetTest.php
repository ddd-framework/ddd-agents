<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionExplanation;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionLimit;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionWayOut;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionPermissionRefusalConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionStepOutcomeConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Tests\Agents\Support\Connections\ExplainedPermissionProfilesService;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\PermissionRefusalAgentConnectionOperationsService;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * The refusal widget "not released here" as the gate builds it from the explainer: the chain of the three
 * limits, the connection "for the agent" that may act there, the deep link, and "once through my own account" only
 * for the connection's owner; plus the outcome line of a step on the owner's request.
 */
class AgentConnectionPermissionRefusalWidgetTest extends UnitTestCase
{
    protected const int OWNER_ACCOUNT_ID = 31;
    protected const int COLLEAGUE_ACCOUNT_ID = 32;
    protected const int AGENT_SPACE_ID = 7;

    public function testTheOwnersRefusalCarriesTheChainTheAgentConnectionAndTheOwnerOnlyButton(): void
    {
        $operationsService = $this->buildOperationsService();
        $agentConnectionOperation = AgentConnectionOperation::create($this->buildMailConnection(), 'MAIL', 'SEND', 'sendMail', self::OWNER_ACCOUNT_ID, $this->buildCallProvenance(self::OWNER_ACCOUNT_ID));

        $refusalWidget = $operationsService->buildPermissionRefusalWidget($agentConnectionOperation, 'SEND_WITH_APPROVAL', self::AGENT_SPACE_ID);

        self::assertNotNull($refusalWidget);
        self::assertSame(ConnectionPermissionRefusalConversationWidget::KIND_REFUSAL, $refusalWidget->kind);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $refusalWidget->cardToken);
        self::assertTrue($refusalWidget->offersOwnerRequest, 'the owner of a personal connection may ask for the one step');
        self::assertTrue($refusalWidget->isAskedByOwner());
        self::assertSame(40, $refusalWidget->findAgentConnectionId());
        self::assertSame('SEND_WITH_APPROVAL', $refusalWidget->releaseLevel);
        self::assertSame('OFF', $refusalWidget->findReleaseLevelBefore());
        self::assertStringContainsString('/12/rights?', (string)$refusalWidget->permissionLink);
        self::assertStringContainsString('place=space-7', (string)$refusalWidget->permissionLink);
        $fields = WidgetBlocks::fromMarkdown($refusalWidget->buildWidgetBlock())->findFirstBlockOfTypes(ConnectionPermissionRefusalConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        self::assertSame(['CONNECTION_LEVEL', 'RELEASE', 'APPLICATION_CEILING'], array_column($fields['limits'], 'kind'));
        self::assertSame([true, false, true], array_column($fields['limits'], 'isEnough'));
        self::assertSame(self::AGENT_SPACE_ID, $fields['placeAgentSpaceId']);
        self::assertArrayNotHasKey('agentSpaceId', $fields, 'the place is no self-hydration key');
        self::assertSame(self::OWNER_ACCOUNT_ID, $fields['ownerAccountId']);
        self::assertTrue(ConnectionPermissionRefusalConversationWidget::IS_WRITTEN_BY_TOOLS_ONLY);
    }

    public function testAColleaguesRefusalHasNoOwnerButton(): void
    {
        $operationsService = $this->buildOperationsService();
        $agentConnectionOperation = AgentConnectionOperation::create($this->buildMailConnection(), 'MAIL', 'SEND', 'sendMail', self::COLLEAGUE_ACCOUNT_ID, $this->buildCallProvenance(self::COLLEAGUE_ACCOUNT_ID));

        $refusalWidget = $operationsService->buildPermissionRefusalWidget($agentConnectionOperation, 'SEND_WITH_APPROVAL', self::AGENT_SPACE_ID);

        self::assertNotNull($refusalWidget);
        self::assertFalse($refusalWidget->offersOwnerRequest);
        self::assertFalse($refusalWidget->isAskedByOwner());
        self::assertSame(self::COLLEAGUE_ACCOUNT_ID, $refusalWidget->askerAccountId);
        self::assertSame(self::OWNER_ACCOUNT_ID, $refusalWidget->ownerAccountId);
    }

    public function testNoRefusalWhenNothingStopsInThePlace(): void
    {
        $operationsService = $this->buildOperationsService();
        $operationsService->explainedPermissionProfilesService->explanation->stoppingLimitKind = null;
        $agentConnectionOperation = AgentConnectionOperation::create($this->buildMailConnection(), 'MAIL', 'SEND', 'sendMail', self::OWNER_ACCOUNT_ID, $this->buildCallProvenance(self::OWNER_ACCOUNT_ID));

        self::assertNull($operationsService->buildPermissionRefusalWidget($agentConnectionOperation, 'SEND_WITH_APPROVAL', self::AGENT_SPACE_ID));
    }

    public function testAMailSendRefusedToTheOwnerKeepsTheOfferToSendItThroughHisOwnAccount(): void
    {
        $operationsService = $this->buildOperationsService();
        $agentConnectionOperation = AgentConnectionOperation::create($this->buildMailConnection(), 'MAIL', 'SEND', 'sendMail', self::OWNER_ACCOUNT_ID, $this->buildCallProvenance(self::OWNER_ACCOUNT_ID));

        $guidance = $operationsService->buildWaysOutGuidanceOfRefusal($agentConnectionOperation, 'SEND_WITH_APPROVAL');

        self::assertStringContainsString('whether to send it through his own account ("Shall I send it through your own account?")', $guidance);
        self::assertStringContainsString('`connection` = 12', $guidance);
        self::assertSame('Shall I send it through your own account?', $operationsService->buildOwnerRequestOfferQuestion($agentConnectionOperation));
    }

    public function testACalendarEntryRefusedToTheOwnerIsOfferedWithoutAnySendWording(): void
    {
        $operationsService = $this->buildOperationsService(capability: 'CALENDAR', connectionLevel: 'WRITE_WITH_APPROVAL');
        $agentConnectionOperation = AgentConnectionOperation::create($this->buildMailConnection(), 'CALENDAR', 'CREATE', 'createCalendarEvent', self::OWNER_ACCOUNT_ID, $this->buildCallProvenance(self::OWNER_ACCOUNT_ID));

        $guidance = $operationsService->buildWaysOutGuidanceOfRefusal($agentConnectionOperation, 'WRITE_WITH_APPROVAL');
        $refusalWidget = $operationsService->buildPermissionRefusalWidget($agentConnectionOperation, 'WRITE_WITH_APPROVAL', self::AGENT_SPACE_ID);

        self::assertStringContainsString('whether to do this step through his own account ("Shall I do it through your own account?")', $guidance);
        self::assertDoesNotMatchRegularExpression('/\bsen[dt]\b/i', $guidance, 'a calendar entry is never "sent"');
        self::assertNotNull($refusalWidget);
        self::assertTrue($refusalWidget->offersOwnerRequest, 'creating an entry is a step the owner may ask for');
        self::assertFalse($refusalWidget->isSendStep());
    }

    public function testNoOwnAccountOfferWhenTheConnectionItselfStaysBelowTheStep(): void
    {
        $operationsService = $this->buildOperationsService(capability: 'CALENDAR', connectionLevel: 'READ');
        $agentConnectionOperation = AgentConnectionOperation::create($this->buildMailConnection(), 'CALENDAR', 'CREATE', 'createCalendarEvent', self::OWNER_ACCOUNT_ID, $this->buildCallProvenance(self::OWNER_ACCOUNT_ID));

        $guidance = $operationsService->buildWaysOutGuidanceOfRefusal($agentConnectionOperation, 'WRITE_WITH_APPROVAL');
        $refusalWidget = $operationsService->buildPermissionRefusalWidget($agentConnectionOperation, 'WRITE_WITH_APPROVAL', self::AGENT_SPACE_ID);

        self::assertStringNotContainsString('own account', $guidance, 'the request skips the release, never the connection\'s own level');
        self::assertNotNull($refusalWidget);
        self::assertFalse($refusalWidget->offersOwnerRequest);
    }

    public function testNoOwnAccountOfferWhenTheApplicationCeilingStaysBelowTheStep(): void
    {
        $operationsService = $this->buildOperationsService(capability: 'CALENDAR', connectionLevel: 'WRITE_WITH_APPROVAL');
        $operationsService->inMemoryAgentConnectionsService->capabilityLevelCeilings = ['CALENDAR' => 'READ'];
        $agentConnectionOperation = AgentConnectionOperation::create($this->buildMailConnection(), 'CALENDAR', 'CREATE', 'createCalendarEvent', self::OWNER_ACCOUNT_ID, $this->buildCallProvenance(self::OWNER_ACCOUNT_ID));

        self::assertStringNotContainsString('own account', $operationsService->buildWaysOutGuidanceOfRefusal($agentConnectionOperation, 'WRITE_WITH_APPROVAL'), 'the request never lifts the application\'s ceiling');
        self::assertFalse($operationsService->buildPermissionRefusalWidget($agentConnectionOperation, 'WRITE_WITH_APPROVAL', self::AGENT_SPACE_ID)?->offersOwnerRequest);
    }

    public function testNoOwnAccountOfferWhereTheHostForbidsTheOwnersRequest(): void
    {
        $operationsService = $this->buildOperationsService();
        $operationsService->inMemoryAgentConnectionsService->forbidsOwnerRequest = true;
        $agentConnectionOperation = AgentConnectionOperation::create($this->buildMailConnection(), 'MAIL', 'SEND', 'sendMail', self::OWNER_ACCOUNT_ID, $this->buildCallProvenance(self::OWNER_ACCOUNT_ID));

        self::assertStringNotContainsString('own account', $operationsService->buildWaysOutGuidanceOfRefusal($agentConnectionOperation, 'SEND_WITH_APPROVAL'), 'the gate would refuse the request (mayUseOnOwnerRequest)');
        self::assertFalse($operationsService->buildPermissionRefusalWidget($agentConnectionOperation, 'SEND_WITH_APPROVAL', self::AGENT_SPACE_ID)?->offersOwnerRequest);
    }

    public function testNoOwnAccountOfferInAnUnattendedRun(): void
    {
        $operationsService = $this->buildOperationsService();
        $callProvenance = $this->buildCallProvenance(self::OWNER_ACCOUNT_ID);
        $callProvenance->scheduleId = 5;
        $agentConnectionOperation = AgentConnectionOperation::create($this->buildMailConnection(), 'MAIL', 'SEND', 'sendMail', self::OWNER_ACCOUNT_ID, $callProvenance);

        self::assertStringNotContainsString('own account', $operationsService->buildWaysOutGuidanceOfRefusal($agentConnectionOperation, 'SEND_WITH_APPROVAL'), 'the gate refuses the request while the owner is away');
    }

    public function testNoOwnAccountOfferForAChangeOfAnExistingItem(): void
    {
        $operationsService = $this->buildOperationsService(capability: 'CALENDAR', connectionLevel: 'WRITE_WITH_APPROVAL');
        $agentConnectionOperation = AgentConnectionOperation::create($this->buildMailConnection(), 'CALENDAR', 'UPDATE', 'updateCalendarEvent', self::OWNER_ACCOUNT_ID, $this->buildCallProvenance(self::OWNER_ACCOUNT_ID));

        self::assertStringNotContainsString('own account', $operationsService->buildWaysOutGuidanceOfRefusal($agentConnectionOperation, 'WRITE_WITH_APPROVAL'));
    }

    public function testTheOutcomeLineNamesWhoseAccountWhomAndTheAttachments(): void
    {
        $outcomeWidget = new ConnectionStepOutcomeConversationWidget();
        $outcomeWidget->connectionId = 12;
        $outcomeWidget->connectionName = 'Anna (Google)';
        $outcomeWidget->operation = 'SEND';
        $outcomeWidget->ownerAccountId = self::OWNER_ACCOUNT_ID;
        $outcomeWidget->ownerLabel = 'Anna';
        $outcomeWidget->targets = ['a.huber@example.com'];
        $outcomeWidget->attachmentCount = 1;

        self::assertSame('Sent through Anna\'s own account "Anna (Google)" to a.huber@example.com · 1 attachment.', $outcomeWidget->buildOutcomeLine());
    }

    protected function buildOperationsService(string $capability = 'MAIL', string $connectionLevel = 'SEND_WITH_APPROVAL'): PermissionRefusalAgentConnectionOperationsService
    {
        $inMemoryAgentConnectionsService = new InMemoryAgentConnectionsService();
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = 1;
        $agentConnectionPermission->capability = $capability;
        $agentConnectionPermission->level = $connectionLevel;
        $inMemoryAgentConnectionsService->permissions->add($agentConnectionPermission);
        $operationsService = new PermissionRefusalAgentConnectionOperationsService($inMemoryAgentConnectionsService);
        $operationsService->explainedPermissionProfilesService = new ExplainedPermissionProfilesService($this->buildExplanation());
        return $operationsService;
    }

    protected function buildMailConnection(): AgentConnection
    {
        $mailConnection = AgentConnection::newInstance();
        $mailConnection->id = 12;
        $mailConnection->displayName = 'Anna (Google)';
        $mailConnection->provider = 'GOOGLE';
        $mailConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $mailConnection->accountId = self::OWNER_ACCOUNT_ID;
        $mailConnection->purpose = AgentConnection::PURPOSE_PERSONAL;
        $mailConnection->ownerRequestAllowed = true;
        $mailConnection->status = AgentConnection::STATUS_CONNECTED;
        return $mailConnection;
    }

    protected function buildExplanation(): AgentConnectionPermissionExplanation
    {
        $explanation = new AgentConnectionPermissionExplanation();
        $explanation->agentConnectionId = 12;
        $explanation->connectionLabel = 'Anna (Google)';
        $explanation->capability = 'MAIL';
        $explanation->placeKey = 'space-7';
        $explanation->agentSpaceId = self::AGENT_SPACE_ID;
        $explanation->placeLabel = 'Admin team';
        $explanation->neededLevel = 'SEND_WITH_APPROVAL';
        $explanation->stoppingLimitKind = AgentConnectionPermissionLimit::KIND_RELEASE;
        foreach ([[AgentConnectionPermissionLimit::KIND_CONNECTION_LEVEL, 'SEND_WITH_APPROVAL', true], [AgentConnectionPermissionLimit::KIND_RELEASE, 'OFF', false], [AgentConnectionPermissionLimit::KIND_APPLICATION_CEILING, 'SEND_BY_RULE', true]] as [$kind, $level, $isEnough]) {
            $permissionLimit = new AgentConnectionPermissionLimit();
            $permissionLimit->kind = $kind;
            $permissionLimit->level = $level;
            $permissionLimit->isEnough = $isEnough;
            $explanation->limits->add($permissionLimit);
        }
        $agentWayOut = new AgentConnectionPermissionWayOut();
        $agentWayOut->kind = AgentConnectionPermissionWayOut::KIND_USE_AGENT_CONNECTION;
        $agentWayOut->agentConnectionId = 40;
        $agentWayOut->connectionLabel = 'Team mailbox';
        $explanation->waysOut->add($agentWayOut);
        $releaseWayOut = new AgentConnectionPermissionWayOut();
        $releaseWayOut->kind = AgentConnectionPermissionWayOut::KIND_RELEASE;
        $releaseWayOut->level = 'SEND_WITH_APPROVAL';
        $explanation->waysOut->add($releaseWayOut);
        return $explanation;
    }

    protected function buildCallProvenance(int $actingAccountId): AgentToolCallProvenance
    {
        $sourceUserMessage = AIConversationMessage::newInstance();
        $sourceUserMessage->indexInConversation = 4;
        $sourceUserMessage->message = 'Send the offer to Mrs Huber';
        $callProvenance = new AgentToolCallProvenance(sourceUserMessage: $sourceUserMessage, conversationId: 701, toolName: 'sendMail', conversation: AIConversation::newInstance());
        $callProvenance->agentSpaceId = self::AGENT_SPACE_ID;
        $callProvenance->conversationOwnerAccountId = $actingAccountId;
        return $callProvenance;
    }
}
