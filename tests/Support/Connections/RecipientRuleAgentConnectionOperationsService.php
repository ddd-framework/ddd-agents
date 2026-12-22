<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Services\Connections\AgentConnectionActionsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;
use DDD\Domain\AI\Services\Eval\EvalOutboundRecipientsService;

/**
 * The recipient rule of `listConnections` beside the send path's guards it is built from: the stage, the stage
 * allow-list, the eval guard's lists and the internal chat channels are set by the test; the audit is in memory.
 */
class RecipientRuleAgentConnectionOperationsService extends AgentConnectionOperationsService
{
    /** @var string[] The addresses the stage allows outside production (the setting `nonProductionAllowedRecipients`) */
    public const array STAGE_ALLOWED_RECIPIENTS = ['Anna@Example.com', ' bob@example.com', '+4930123456'];

    public string $stage = 'dev';

    /** The stage's `nonProductionAllowsEveryRecipient` (null = not set) */
    public ?bool $nonProductionAllowsEveryRecipient = null;

    /** @var string[] the channels the connection lists as internal */
    public array $internalChannelIds = [];

    public ConfiguredEvalOutboundRecipientsService $evalOutboundRecipientsService;

    public RecordingAgentConnectionActionsService $recordingActionsService;

    public function __construct()
    {
        $this->evalOutboundRecipientsService = new ConfiguredEvalOutboundRecipientsService();
        $this->recordingActionsService = new RecordingAgentConnectionActionsService();
    }

    /** The send path's recipient guards of one step (stage, eval harness, eval outbound guard) */
    public function requireStageGuardForTest(AgentConnectionOperation $agentConnectionOperation): void
    {
        $this->requireStageGuard($agentConnectionOperation);
    }

    protected function getAgentConnectionsConfiguration(): AgentConnectionsConfiguration
    {
        $configuration = [
            'stageEnvironmentVariable' => '',
            'productionStage' => $this->stage === 'prod' ? AgentConnectionsConfiguration::DEFAULT_STAGE : 'prod',
            'nonProductionAllowedRecipients' => self::STAGE_ALLOWED_RECIPIENTS,
        ];
        if ($this->nonProductionAllowsEveryRecipient !== null) {
            $configuration['nonProductionAllowsEveryRecipient'] = $this->nonProductionAllowsEveryRecipient;
        }
        return AgentConnectionsConfiguration::fromArray($configuration);
    }

    protected function getEvalOutboundRecipientsService(): EvalOutboundRecipientsService
    {
        return $this->evalOutboundRecipientsService;
    }

    protected function findInternalChannelIds(AgentConnection $agentConnection): array
    {
        return $this->internalChannelIds;
    }

    protected function getActionsService(): AgentConnectionActionsService
    {
        return $this->recordingActionsService;
    }
}
