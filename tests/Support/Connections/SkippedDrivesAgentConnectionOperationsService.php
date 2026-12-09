<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;

/**
 * The gate of the skipped connected drives without a database: the candidates are `$candidateConnections`, the
 * connections service is the in-memory one, widgets are recorded instead of written, refusals are not audited, the
 * permission refusal widget is only recorded (and only when a test asks for it).
 */
class SkippedDrivesAgentConnectionOperationsService extends AgentConnectionOperationsService
{
    public AgentConnections $candidateConnections;

    /** @var ConversationWidget[] the widgets written for the owner, in order */
    public array $appendedWidgets = [];

    /** @var int The audited refusals */
    public int $auditedRefusalCount = 0;

    /** @var string[] The widget types shown after the owner's message already (the rows a call would read) */
    public array $shownWidgetTypes = [];

    /** True: the permission refusal counts as shown (recorded in `$shownRefusalOperations`); false: none is shown */
    public bool $showsPermissionRefusal = false;

    /** @var AgentConnectionOperation[] The steps whose permission refusal was shown, in order */
    public array $shownRefusalOperations = [];

    public function __construct(public InMemoryAgentConnectionsService $inMemoryAgentConnectionsService)
    {
        $this->candidateConnections = AgentConnections::newInstance();
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        return $this->inMemoryAgentConnectionsService;
    }

    protected function findDriveConnectionCandidatesOfCall(int $actingAccountId, AgentConnectionReach $agentConnectionReach): AgentConnections
    {
        return $this->candidateConnections;
    }

    protected function writeOwnerWidgetOnce(AgentConnectionOperation $agentConnectionOperation, ConversationWidget $conversationWidget, array $matchingFields = []): bool
    {
        $this->appendedWidgets[] = $conversationWidget;
        return true;
    }

    /** The refusal widget needs the explainer and the message rows; here it is recorded when the test asks for it */
    protected function showPermissionRefusal(AgentConnectionOperation $agentConnectionOperation, string $neededLevel): bool
    {
        if (!$this->showsPermissionRefusal) {
            return false;
        }
        $this->shownRefusalOperations[] = $agentConnectionOperation;
        return true;
    }

    protected function isWidgetShownAfterOwnerMessage(AgentToolCallProvenance $callProvenance, int $conversationId, ConversationWidget $conversationWidget, array $matchingFields): bool
    {
        return in_array($conversationWidget::WIDGET_TYPE, $this->shownWidgetTypes, true);
    }

        protected function audit(AgentConnectionOperation $agentConnectionOperation, string $outcome, string $target, ?string $outcomeText, ?int $approvalRequestId = null): void
    {
        $this->auditedRefusalCount++;
    }
}
