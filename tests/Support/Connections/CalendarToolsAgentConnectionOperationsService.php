<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget;
use DDD\Domain\AI\Entities\Mandates\AgentMandateStepDecision;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionApprovalPendingException;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAdaptersService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;

/**
 * The connection gate for the calendar tools without a database: every check before the decision passes, the level is
 * `$fixtureLevel` (SEND_BY_RULE by default, a rule covers every step), the run is attended or not by
 * `$isFixtureRunUnattended`. Provider calls run against the FAKE adapter; widgets and the approval request are
 * recorded, not written. An attended step that needs a yes is not reached: the tests run it unattended.
 */
class CalendarToolsAgentConnectionOperationsService extends AgentConnectionOperationsService
{
    public const int APPROVAL_REQUEST_ID = 77;

    public string $fixtureLevel = AgentConnectionPermission::LEVEL_SEND_BY_RULE;

    public bool $isFixtureRunUnattended = false;

    /** @var AgentConnectionsConfiguration|null The stage configuration of the connections; null = the committed one */
    public ?AgentConnectionsConfiguration $fixtureConfiguration = null;

    /** @var bool A rule covers every step (the level's rule); false: every step needs a person's yes */
    public bool $isFixtureCoveredByRule = true;

    /** @var AgentConnectionOperation[] every outward step that reached the gate, in order */
    public array $outwardOperations = [];

    /** @var string[] the level each step asked for, in order */
    public array $neededLevels = [];

    /** @var ConversationWidget[] widgets written into the conversation, in order */
    public array $appendedWidgets = [];

    /** @var array<int, array<string, mixed>> the matching fields of each written widget */
    public array $appendedWidgetMatchingFields = [];

    /** @var string[] `provider` or `approvalRequest`, in order (reads included) */
    public array $recordedOutcomes = [];

    public function __construct()
    {
    }

    public function runOutwardStep(AgentConnectionOperation $agentConnectionOperation): AgentConnectionSendResult
    {
        $this->outwardOperations[] = $agentConnectionOperation;
        return parent::runOutwardStep($agentConnectionOperation);
    }

    /** A read without the read cache (it asks the connection's access of the database) */
    public function runRead(AgentConnectionOperation $agentConnectionOperation, object $providerCall, string $target = ''): mixed
    {
        $this->requireLevel($agentConnectionOperation, AgentConnectionPermission::LEVEL_READ);
        return $this->callProvider($agentConnectionOperation, $providerCall, $target);
    }

    protected function requireUsableConnection(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    public function requireAudienceFits(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    protected function requireLevel(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): string
    {
        $this->neededLevels[] = $neededLevel;
        return $this->fixtureLevel;
    }

    protected function requireStageGuard(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    protected function requireLimits(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    public function addFileTargetLine(AgentConnectionOperation $agentConnectionOperation): void
    {
    }

    public function decideScheduleStepOfOperation(AgentConnectionOperation $agentConnectionOperation): AgentMandateStepDecision
    {
        return AgentMandateStepDecision::notApplicable('no scheduled run');
    }

    protected function findDriveAdapterOfConnection(AgentConnection $agentConnection): ?DriveAgentConnectionAdapter
    {
        return null;
    }

    /** @var bool A step through a real provider is run without the eval-run check (no conversation to read in these tests) */
    public bool $isFixtureOutsideEvalRun = false;

    protected function throwUnlessEvalExternalWriteAllowed(AgentConnectionOperation $agentConnectionOperation): void
    {
        if (!$this->isFixtureOutsideEvalRun) {
            parent::throwUnlessEvalExternalWriteAllowed($agentConnectionOperation);
        }
    }

    protected function getAgentConnectionsConfiguration(): AgentConnectionsConfiguration
    {
        return $this->fixtureConfiguration ?? parent::getAgentConnectionsConfiguration();
    }

    protected function isCoveredByRule(AgentConnectionOperation $agentConnectionOperation): bool
    {
        return $this->isFixtureCoveredByRule;
    }

    protected function showMailPreview(AgentConnectionOperation $agentConnectionOperation, string $status): bool
    {
        return false;
    }

    public function isCallUnattended(?AgentToolCallProvenance $callProvenance): bool
    {
        return $this->isFixtureRunUnattended;
    }

    public function appendWidgetOncePerOwnerMessage(?AgentToolCallProvenance $callProvenance, ConversationWidget $conversationWidget, array $matchingFields = []): bool
    {
        $this->appendedWidgets[] = $conversationWidget;
        $this->appendedWidgetMatchingFields[] = $matchingFields;
        return true;
    }

    protected function callProvider(AgentConnectionOperation $agentConnectionOperation, object $providerCall, string $target, ?int $approvalRequestId = null): mixed
    {
        $this->recordedOutcomes[] = 'provider';
        return $providerCall();
    }

    protected function openApprovalRequestAndWait(AgentConnectionOperation $agentConnectionOperation, string $target): never
    {
        $this->recordedOutcomes[] = 'approvalRequest';
        $this->showProposalAwaitingApproval($agentConnectionOperation, static::APPROVAL_REQUEST_ID);
        throw new AgentConnectionApprovalPendingException('Waiting for an approval.');
    }

    protected function getAdaptersService(): AgentConnectionAdaptersService
    {
        return new FakeOnlyAgentConnectionAdaptersService();
    }

    /**
     * The widgets of one class written so far.
     *
     * @param class-string<ConversationWidget> $widgetClass
     * @return ConversationWidget[]
     */
    public function findAppendedWidgetsOfType(string $widgetClass): array
    {
        return array_values(array_filter($this->appendedWidgets, static fn(ConversationWidget $conversationWidget): bool => $conversationWidget instanceof $widgetClass));
    }
}
