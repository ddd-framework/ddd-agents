<?php

declare(strict_types=1);

namespace DDD\Tests\Agents\Domain\AI\Services\Conversations\BackgroundWork;

use DDD\Domain\AI\Entities\Conversations\Agent\AgentRun;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationOwnerReportDeliveryService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Presentation\Mcp\Agents\AgentConsoleStream;

/** The delivery with its writes recorded instead of run: the claim, the persist of the report row, the mail leg. */
class OwnerReportDeliveryServiceRecordingTheMailPath extends AIConversationOwnerReportDeliveryService
{
    public RecordedOwnerReportDeliverySteps $recordedSteps;

    public function __construct()
    {
        $this->recordedSteps = new RecordedOwnerReportDeliverySteps();
    }

    /**
     * Records the claim and wins it.
     *
     * @param AIConversation $conversation
     * @return bool
     */
    public function claimReportDelivery(AIConversation $conversation): bool
    {
        $this->recordedSteps->recordStep('claim ' . $conversation->id);
        return true;
    }

    /**
     * Records the mail leg instead of sending.
     *
     * @param AIConversation $conversation
     * @param bool $async
     * @return bool
     */
    public function composeAndSendReportEmail(AIConversation $conversation, bool $async = false): bool
    {
        $this->recordedSteps->recordStep('mail ' . $conversation->id . ($async ? ' async' : ''));
        return true;
    }

    /**
     * A messages service that records the persist of a row instead of writing it.
     *
     * @return AIConversationMessagesService
     */
    protected function messagesService(): AIConversationMessagesService
    {
        return new class($this->recordedSteps) extends AIConversationMessagesService {
            public function __construct(protected RecordedOwnerReportDeliverySteps $recordedSteps)
            {
            }

            public function persistMessageUnderRun(AgentRun $agentRun, AIConversationMessage $message, ?AgentConsoleStream $consoleStream = null, bool $emitRealtimeSignal = false): void
            {
                $this->recordedSteps->recordStep('persist ' . $message->id);
            }
        };
    }
}
