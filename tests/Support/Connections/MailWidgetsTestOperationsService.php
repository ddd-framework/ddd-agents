<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionSendResult;
use DDD\Domain\AI\Entities\Conversations\Agent\AgentToolCallProvenance;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget;
use DDD\Domain\AI\Exceptions\Conversations\OwnerConsentMissingException;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperation;
use DDD\Domain\AI\Services\Connections\AgentConnectionOperationsService;

/**
 * The connection gate of the mail widget tests, without a database: reads call the provider at once, an outward step
 * is recorded instead of run, and every widget the gate or a tool writes is recorded once per type and matching fields
 * (the once-per-owner-message rule of one owner message).
 */
class MailWidgetsTestOperationsService extends AgentConnectionOperationsService
{
    /** @var bool Whether the call counts as a run without the owner */
    public bool $isUnattended = false;

    /** @var ConversationWidget[] The widgets written, in order */
    public array $writtenWidgets = [];

    /** @var string[] The matching keys of the written widgets (type and fields), to write each once */
    public array $writtenWidgetKeys = [];

    /** @var AgentConnectionOperation[] The operations of the reads, in order */
    public array $readOperations = [];

    /** @var AgentConnectionOperation|null The outward step the tool handed to the gate */
    public ?AgentConnectionOperation $outwardOperation = null;

    public function runRead(AgentConnectionOperation $agentConnectionOperation, object $providerCall, string $target = ''): mixed
    {
        $this->readOperations[] = $agentConnectionOperation;
        return $providerCall();
    }

    /** @var string|null The refusal every outward step throws as a missing owner consent; null = the step runs */
    public ?string $consentMissingMessage = null;

    public function runOutwardStep(AgentConnectionOperation $agentConnectionOperation): AgentConnectionSendResult
    {
        $this->outwardOperation = $agentConnectionOperation;
        if ($this->consentMissingMessage !== null) {
            throw new OwnerConsentMissingException($this->consentMissingMessage);
        }
        $sendResult = AgentConnectionSendResult::newInstance();
        $sendResult->externalId = 'sent-1';
        return $sendResult;
    }

    public function isCallUnattended(?AgentToolCallProvenance $callProvenance): bool
    {
        return $this->isUnattended;
    }

    public function appendWidgetOncePerOwnerMessage(?AgentToolCallProvenance $callProvenance, ConversationWidget $conversationWidget, array $matchingFields = []): bool
    {
        if ($callProvenance === null || static::isChatConnectionCall($callProvenance)) {
            return false;
        }
        $widgetKey = $conversationWidget::WIDGET_TYPE . '|' . json_encode($matchingFields);
        if (!in_array($widgetKey, $this->writtenWidgetKeys, true)) {
            $this->writtenWidgetKeys[] = $widgetKey;
            $this->writtenWidgets[] = $conversationWidget;
        }
        return true;
    }

    /** The gate's answer to a send whose consent is missing ({@see buildMailConsentMissing()}), for the tests */
    public function buildMailConsentMissingOf(AgentConnectionOperation $agentConnectionOperation, OwnerConsentMissingException $consentMissing): OwnerConsentMissingException
    {
        return $this->buildMailConsentMissing($agentConnectionOperation, $consentMissing, false);
    }

    /** The gate's write of a proposal that waits for an approval ({@see showProposalAwaitingApproval()}), for the tests */
    public function showProposalAwaitingApprovalOf(AgentConnectionOperation $agentConnectionOperation, int $approvalRequestId): bool
    {
        return $this->showProposalAwaitingApproval($agentConnectionOperation, $approvalRequestId);
    }
}
