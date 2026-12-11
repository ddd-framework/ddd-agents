<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Conversations\Agent\Decisions\OwnerConsent\OwnerConsentRequest;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepPreview;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConnectionStatusConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ExtendConnectionPermissionConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\OwnerStepConfirmationConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ShownConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlock;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionChoiceRequiredException;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Tests\Agents\Support\Connections\InMemoryAgentConnectionsService;
use DDD\Tests\Agents\Support\Connections\TestStepProposalConversationWidget;
use DDD\Tests\Agents\Support\UnitTestCase;

/**
 * What the owner sees where the connection gate stops or holds a step: the picker's candidates when several
 * connections fit, the live status view, the level ladder of an extend button, and a stored step shown as the tool's
 * typed proposal (bound to the step and its hash) instead of the generic step confirmation.
 */
class AgentConnectionOwnerWidgetsOfTheGateTest extends UnitTestCase
{
    public function testSeveralConnectionsWithoutADefaultCarryTheirCandidates(): void
    {
        $agentConnectionsService = new InMemoryAgentConnectionsService();
        $this->addPermission($agentConnectionsService, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL);
        $usableConnections = AgentConnections::newInstance();
        $annaConnection = $this->buildConnection(12, 'Anna (Google)');
        $officeConnection = $this->buildConnection(15, 'Office');
        $usableConnections->add($annaConnection);
        $usableConnections->add($officeConnection);
        try {
            $agentConnectionsService->resolveConnectionForCapability($usableConnections, AgentConnectionPermission::CAPABILITY_MAIL, null);
            self::fail('several connections without a default must refuse');
        } catch (AgentConnectionChoiceRequiredException $choiceRequired) {
            self::assertSame(AgentConnectionPermission::CAPABILITY_MAIL, $choiceRequired->capability);
            self::assertSame([12, 15], array_map(static fn(AgentConnection $agentConnection): int => (int)$agentConnection->id, $choiceRequired->candidateConnections?->getElements() ?? []));
            self::assertStringContainsString('Several MAIL connections are available', $choiceRequired->getMessage(), 'the refusal text stays as before');
        }
        $agentConnectionsService->ownerMainConnectionIds[] = 15;
        self::assertSame(15, (int)$agentConnectionsService->resolveConnectionForCapability($usableConnections, AgentConnectionPermission::CAPABILITY_MAIL, null)->id, 'the default needs no pick');
    }

    public function testTheStatusViewNamesLevelsPerCapabilityAndWhoMayManage(): void
    {
        $agentConnectionsService = new InMemoryAgentConnectionsService();
        $this->addPermission($agentConnectionsService, AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::LEVEL_DRAFT);
        $this->addPermission($agentConnectionsService, AgentConnectionPermission::CAPABILITY_CALENDAR, AgentConnectionPermission::LEVEL_READ);
        $agentConnection = $this->buildConnection(12, 'Anna (Google)');
        $agentConnection->status = AgentConnection::STATUS_ERROR;
        $agentConnection->lastErrorText = 'The provider answered 500 three times.';
        $agentConnectionStatusView = $agentConnectionsService->buildStatusView($agentConnection, 1, AgentConnectionReach::inSpace(null));
        self::assertSame('Anna (Google)', $agentConnectionStatusView->name);
        self::assertTrue($agentConnectionStatusView->mayManage, 'its owner manages it');
        self::assertSame('The provider answered 500 three times.', $agentConnectionStatusView->lastErrorText);
        $levelsByCapability = [];
        foreach ($agentConnectionStatusView->levels?->getElements() ?? [] as $agentConnectionCapabilityLevel) {
            $levelsByCapability[$agentConnectionCapabilityLevel->capability] = $agentConnectionCapabilityLevel->level;
        }
        self::assertSame(['MAIL' => 'DRAFT', 'CALENDAR' => 'READ'], $levelsByCapability);
        self::assertSame(
            $agentConnectionsService->buildCapabilityLevels($agentConnection, 1, AgentConnectionReach::inSpace(null))->toJSON(),
            $agentConnectionStatusView->levels?->toJSON(),
            'the status view carries the levels with their cap as the summary does (`ceiling`)'
        );
        self::assertFalse($agentConnectionsService->buildStatusView($agentConnection, 2, AgentConnectionReach::inSpace(null))->mayManage, 'another account never manages it');
    }

    public function testTheExtendButtonCarriesTheLadderAndAnOldBlockStaysReadable(): void
    {
        $extendWidget = ExtendConnectionPermissionConversationWidget::forConnection(12, 'MAIL', 'SEND_WITH_APPROVAL', 'The connection "Anna" is missing a permission for this step.')
            ->withLevels('DRAFT', 'Anna (Google)', true);
        $fields = WidgetBlocks::fromMarkdown($extendWidget->buildWidgetBlock())->findFirstBlockOfTypes(ExtendConnectionPermissionConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        self::assertSame('DRAFT', $fields['currentLevel']);
        self::assertSame('Anna (Google)', $fields['connectionName']);
        self::assertTrue($fields['isAllowedByApplication']);
        $oldBlock = ExtendConnectionPermissionConversationWidget::forConnection(12, 'MAIL', 'SEND_WITH_APPROVAL', 'reason');
        self::assertArrayNotHasKey('currentLevel', WidgetBlocks::fromMarkdown($oldBlock->buildWidgetBlock())->findFirstBlockOfTypes(ExtendConnectionPermissionConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? []);
    }

    public function testARevokedGrantIsShownWithItsOwnReason(): void
    {
        $connectionStatusWidget = ConnectionStatusConversationWidget::forBlockedConnection(12, AgentConnection::STATUS_GRANT_REVOKED, AgentConnectionPermission::CAPABILITY_MAIL);
        self::assertSame(ConnectionStatusConversationWidget::REASON_GRANT_REVOKED, $connectionStatusWidget->reason, 'not read as a provider error');
        foreach (AgentConnection::RECONNECT_NEEDED_STATUSES as $reconnectNeededStatus) {
            self::assertContains($reconnectNeededStatus, ConnectionStatusConversationWidget::REASONS, 'every status that needs a reconnect is a reason of its own');
        }
    }

    public function testAShownStatusCountsForItsOwnConnectionListAndReason(): void
    {
        $shownWidget = new ShownConversationWidget();
        $shownWidget->widgetType = ConnectionStatusConversationWidget::WIDGET_TYPE;
        $shownWidget->widgetBlock = new WidgetBlock();
        $shownWidget->widgetBlock->widgetJson = (string)json_encode(['type' => ConnectionStatusConversationWidget::WIDGET_TYPE, 'connectionIds' => [12], 'reason' => 'EXPIRED']);
        self::assertTrue(AgentConnectionOperationsService::shownWidgetMatches($shownWidget, ['connectionIds' => [12], 'reason' => 'EXPIRED']));
        self::assertFalse(AgentConnectionOperationsService::shownWidgetMatches($shownWidget, ['connectionIds' => [15], 'reason' => 'EXPIRED']));
        self::assertFalse(AgentConnectionOperationsService::shownWidgetMatches($shownWidget, ['connectionIds' => 12]), 'a list never equals a scalar');
    }

    public function testAStoredStepIsShownAsTheToolsProposalBoundToItsHash(): void
    {
        $agentStepConfirmation = AgentStepConfirmation::newInstance();
        $agentStepConfirmation->id = 41;
        $agentStepConfirmation->contentHash = 'hash-41';
        $agentStepConfirmationsService = new AgentStepConfirmationsService();

        $genericWidget = $agentStepConfirmationsService->buildStepWidget($agentStepConfirmation, new OwnerConsentRequest());
        self::assertInstanceOf(OwnerStepConfirmationConversationWidget::class, $genericWidget);

        $proposalWidget = new TestStepProposalConversationWidget();
        $proposalWidget->changeKind = 'CREATE';
        $proposalWidget->title = 'Team lunch';
        $request = (new OwnerConsentRequest())->withStepProposalWidget($proposalWidget)->withStepPreview(AgentStepPreview::of(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, ['items' => [['name' => 'Offer.pdf']]]));
        $shownWidget = $agentStepConfirmationsService->buildStepWidget($agentStepConfirmation, $request);
        self::assertInstanceOf(TestStepProposalConversationWidget::class, $shownWidget);
        self::assertNotSame($proposalWidget, $shownWidget, 'the request keeps its unbound proposal');
        self::assertNull($proposalWidget->stepConfirmationId);
        $fields = WidgetBlocks::fromMarkdown($shownWidget->buildWidgetBlock())->findFirstBlockOfTypes(TestStepProposalConversationWidget::WIDGET_TYPE)?->getFieldsAsArray() ?? [];
        self::assertSame(['type', 'stepConfirmationId', 'contentHash', 'changeKind', 'title'], array_keys($fields));
        self::assertSame(41, $fields['stepConfirmationId']);
        self::assertSame('hash-41', $fields['contentHash']);
        self::assertSame('DRIVE_ITEM_CHANGE', $request->stepPreview?->kind);
    }

    public function testAPreviewNeverCarriesMoreThanItsCap(): void
    {
        $tooLargePreview = AgentStepPreview::of(AgentStepPreview::KIND_DRIVE_ITEM_CHANGE, ['text' => str_repeat('x', AgentStepPreview::MAX_DATA_BYTES)]);
        self::assertSame([], $tooLargePreview->data);
        self::assertSame(['name' => 'Offer.pdf'], AgentStepPreview::of('ANY', ['name' => 'Offer.pdf'])->data);
    }

    protected function addPermission(InMemoryAgentConnectionsService $agentConnectionsService, string $capability, string $level): void
    {
        $agentConnectionPermission = AgentConnectionPermission::newInstance();
        $agentConnectionPermission->id = count($agentConnectionsService->permissions->getElements()) + 1;
        $agentConnectionPermission->capability = $capability;
        $agentConnectionPermission->level = $level;
        $agentConnectionsService->permissions->add($agentConnectionPermission);
    }

    protected function buildConnection(int $connectionId, string $displayName): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->id = $connectionId;
        $agentConnection->displayName = $displayName;
        $agentConnection->provider = 'GOOGLE';
        $agentConnection->status = AgentConnection::STATUS_CONNECTED;
        $agentConnection->ownership = AgentConnection::OWNERSHIP_ACCOUNT_GRANTED;
        $agentConnection->accountId = 1;
        return $agentConnection;
    }
}
