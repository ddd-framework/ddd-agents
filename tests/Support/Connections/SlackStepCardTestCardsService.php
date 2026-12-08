<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Support\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionInbound;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStepApprovalSettings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepChatCard;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmations;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatStepCardsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\Common\Entities\Accounts\Account;

/**
 * The step cards without a database: the steps, the posted cards and the thread rows in memory, the Slack adapter and
 * the owner's port given by the test. Records the trace rows it would write and the conversations whose thread owes
 * an answer.
 */
class SlackStepCardTestCardsService extends AgentConnectionChatStepCardsService
{
    /** @var array<int, AgentStepConfirmation> every step, by id */
    public array $stepsById = [];

    /** @var array<string, AgentConnectionThreadMessage> the card rows by card message id */
    public array $cardMessagesByMessageId = [];

    /** @var array<int, AgentConnectionThread> */
    public array $threadsById = [];

    /** @var AgentConnectionThreadMessage[] the answer rows written */
    public array $answerMessages = [];

    /** @var int[] the conversations whose thread was marked as owing the answer */
    public array $answerOwedConversationIds = [];

    public function __construct(
        public SlackAgentConnectionAdapter $slackAdapter,
        public SlackStepCardRecordingStepConfirmationsService $stepConfirmationsService,
        public AgentConnectionStepApprovalSettings $stepApprovalSettings
    ) {
    }

    public function addStep(AgentStepConfirmation $agentStepConfirmation): void
    {
        $this->stepsById[(int)$agentStepConfirmation->id] = $agentStepConfirmation;
        $this->stepConfirmationsService->stepsById[(int)$agentStepConfirmation->id] = $agentStepConfirmation;
    }

    public function beforeStepAnswer(int $aiConversationId): void
    {
        $this->answerOwedConversationIds[] = $aiConversationId;
    }

    /** The person an outcome line names for an answer of `$accountId` (the protected rule, for the test) */
    public function buildPersonLabelOfAccountForTest(AgentConnection $agentConnection, int $accountId): string
    {
        return $this->buildPersonLabelOfAccount($agentConnection, $accountId);
    }

    protected function findCardMessage(AgentConnection $agentConnection, string $channelId, string $messageId): ?AgentConnectionThreadMessage
    {
        return $this->cardMessagesByMessageId[$messageId] ?? null;
    }

    protected function findStepsOfConversation(int $aiConversationId, bool $openOnly): AgentStepConfirmations
    {
        $agentStepConfirmations = AgentStepConfirmations::newInstance();
        foreach ($this->stepsById as $agentStepConfirmation) {
            if ((int)$agentStepConfirmation->aiConversationId === $aiConversationId && (!$openOnly || $agentStepConfirmation->status === AgentStepConfirmation::STATUS_OPEN)) {
                $agentStepConfirmations->add($agentStepConfirmation);
            }
        }
        return $agentStepConfirmations;
    }

    protected function storeChatCard(AgentStepConfirmation $agentStepConfirmation, AgentStepChatCard $chatCard): void
    {
        $agentStepConfirmation->chatCard = $chatCard;
    }

    protected function recordCardMessage(AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread, AgentStepChatCard $chatCard, string $title): void
    {
        $cardMessage = AgentConnectionThreadMessage::newInstance();
        $cardMessage->agentConnectionId = (int)$agentConnection->id;
        $cardMessage->agentConnectionThreadId = (int)$agentConnectionThread->id;
        $cardMessage->aiConversationId = (int)$agentConnectionThread->aiConversationId;
        $cardMessage->externalMessageId = $chatCard->messageId;
        $cardMessage->marker = AgentConnectionThreadMessage::MARKER_STEP_CARD;
        $cardMessage->text = $title;
        $this->cardMessagesByMessageId[$chatCard->messageId] = $cardMessage;
    }

    protected function recordAnswerMessage(
        AgentConnection $agentConnection,
        ?AgentConnectionThread $agentConnectionThread,
        AgentStepConfirmation $agentStepConfirmation,
        bool $approves,
        string $decidedBy,
        AgentConnectionInbound $inbound,
        int $accountId,
        AgentConnectionStepApprovalSettings $stepApprovalSettings
    ): void {
        $answerMessage = AgentConnectionThreadMessage::newInstance();
        $answerMessage->agentConnectionThreadId = $agentConnectionThread !== null ? (int)$agentConnectionThread->id : null;
        $answerMessage->aiConversationId = (int)$agentStepConfirmation->aiConversationId;
        $answerMessage->authorExternalUserId = $inbound->externalUserId;
        $answerMessage->authorAccountId = $accountId;
        $answerMessage->marker = $approves ? AgentConnectionThreadMessage::MARKER_STEP_APPROVED : AgentConnectionThreadMessage::MARKER_STEP_CANCELLED;
        $answerMessage->decidedBy = $decidedBy;
        $answerMessage->triggersTurn = false;
        $answerMessage->text = (string)$inbound->text;
        $this->answerMessages[] = $answerMessage;
    }

    protected function findThreadIgnoringRights(int $agentConnectionThreadId): ?AgentConnectionThread
    {
        return $this->threadsById[$agentConnectionThreadId] ?? null;
    }

    protected function findAccount(int $accountId): ?Account
    {
        return null;
    }

    protected function getStepApprovalSettings(AgentConnection $agentConnection): AgentConnectionStepApprovalSettings
    {
        return $this->stepApprovalSettings;
    }

    protected function findSlackAdapter(AgentConnection $agentConnection): ?SlackAgentConnectionAdapter
    {
        return $this->slackAdapter;
    }

    protected function getStepConfirmationsService(): AgentStepConfirmationsService
    {
        return $this->stepConfirmationsService;
    }
}
