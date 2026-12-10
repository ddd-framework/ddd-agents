<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationFilter;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationSummaries;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationMetrics;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatMessageRenderings;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabels;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatConversationsService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationInspectService;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatStepConfirmationGetRequestDto;
use DDD\Presentation\Api\Admin\Conversations\Dtos\AdminAgentConversationRealtimeTokenGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationStepConfirmationGetResponseDto;
use DDD\Presentation\Api\Agents\Conversations\Dtos\AIConversationActivityGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatActivityGetRequestDto;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatSchemaService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ForbiddenException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Domain\AI\Services\Conversations\Trace\AgentTraceChatFactsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatChannelConversationsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatConversationGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatConversationGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatConversationsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionChatConversationsGetResponseDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use Throwable;

/**
 * The chat conversations of a connection: the list with filters and head numbers, the conversations of
 * one channel, one conversation with a marker per message and a trace per turn. Mounted beside
 * {@see AdminAgentConnectionsTrait} (its access checks): the rights are those of the connection's detail.
 *
 * Privacy: the text of a DIRECT conversation's messages is shown to its own person only; the space of a conversation
 * to those who may manage the connection.
 *
 * Before the DDL of 0.33 ({@see AgentConnectionChatSchemaService}) the lists answer empty with
 * `schemaMissingNote`, one conversation answers 404 `chat_schema_not_applied`: no conversation of the colleague mode
 * exists before its tables.
 */
trait AdminAgentConnectionChatConversationsTrait
{
    /** The chat conversations of a connection with filters (channel, scope, state, person, model, time range) and head numbers. */
    #[Get('/connections/{connectionId}/chatConversations', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Chat Conversations')]
    public function listAgentConnectionChatConversations(AdminAgentConnectionChatConversationsGetRequestDto $requestDto): AdminAgentConnectionChatConversationsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
        $filter = new AgentConnectionChatConversationFilter();
        $filter->channelId = $requestDto->channelId;
        $filter->scope = $requestDto->scope;
        $filter->state = $requestDto->state;
        $filter->accountId = $requestDto->accountId;
        $filter->aiModelName = $requestDto->aiModelName;
        $filter->from = $this->parseChatConversationsTime($requestDto->from, 'from');
        $filter->to = $this->parseChatConversationsTime($requestDto->to, 'to');
        $filter->limit = $requestDto->limit;
        return $this->buildChatConversationsResponse($account, $agentConnection, $filter);
    }

    /** The chat conversations of one channel: its own conversation and its threads, newest first. */
    #[Get('/connections/{connectionId}/chatChannels/{channelId}/conversations', requirements: ['connectionId' => '\d+', 'channelId' => '[A-Za-z0-9]{1,64}'])]
    #[Summary('AgentConnection Chat Channel Conversations')]
    public function listAgentConnectionChatChannelConversations(AdminAgentConnectionChatChannelConversationsGetRequestDto $requestDto): AdminAgentConnectionChatConversationsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
        $filter = new AgentConnectionChatConversationFilter();
        $filter->channelId = $requestDto->channelId;
        $filter->limit = $requestDto->limit;
        return $this->buildChatConversationsResponse($account, $agentConnection, $filter);
    }

    /** One chat conversation: its messages with their markers and a trace per turn. */
    #[Get('/connections/{connectionId}/chatConversations/{conversationId}', requirements: ['connectionId' => '\d+', 'conversationId' => '\d+'])]
    #[Summary('AgentConnection Chat Conversation Details')]
    public function getAgentConnectionChatConversation(AdminAgentConnectionChatConversationGetRequestDto $requestDto): AdminAgentConnectionChatConversationGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
        if ($this->findChatConversationsSchemaMissingReason() !== null) {
            throw new NotFoundException('chat_schema_not_applied');
        }
        $agentConnectionChatConversationsService = $this->getChatConversationsServiceOfEndpoints();
        $agentConnectionThread = $agentConnectionChatConversationsService->findThreadOfConnection($agentConnection, $requestDto->conversationId);
        if (!$agentConnectionThread instanceof AgentConnectionThread) {
            throw new NotFoundException('conversation_not_found');
        }
        $responseDto = new AdminAgentConnectionChatConversationGetResponseDto();
        $responseDto->conversation = $agentConnectionChatConversationsService->buildSummaryOfThread($agentConnection, $agentConnectionThread);
        $responseDto->messages = $agentConnectionChatConversationsService->findMessagesOfThread($agentConnectionThread);
        $responseDto->turns = $agentConnectionChatConversationsService->buildTurnTraces($agentConnectionThread, $responseDto->messages);
        if (!$this->mayManageConnection($account, $agentConnection)) {
            $responseDto->conversation->agentSpaceId = null;
        }
        $isTextHidden = $this->isChatConversationTextHiddenFrom($account, $agentConnectionThread);
        $responseDto->renderings = $isTextHidden
            ? new AgentConnectionChatMessageRenderings()
            : $agentConnectionChatConversationsService->buildMessageRenderings($agentConnection, $agentConnectionThread, $responseDto->messages);
        $responseDto->aiConversationId = isset($agentConnectionThread->aiConversationId) ? (int)$agentConnectionThread->aiConversationId : null;
        $responseDto->isRunning = $responseDto->aiConversationId !== null && $this->isChatConversationRunning($responseDto->aiConversationId);
        $agentConnectionChatConversationsService->applyWorkspaceLinks($agentConnection, $agentConnectionThread, $responseDto->messages, $responseDto->turns);
        $responseDto->peerConversations = $agentConnectionChatConversationsService->findPeerConversations($agentConnection, $agentConnectionThread);
        $this->hideTitlesOfOthersDirectConversations($account, $responseDto->peerConversations);
        $watchEnd = $agentConnectionThread->findWatchEnd($agentConnectionChatConversationsService->findAddressOfThread($agentConnection, $agentConnectionThread));
        $responseDto->watchedUntil = $watchEnd?->format(DATE_ATOM);
        $link = $agentConnectionChatConversationsService->findLinkOfThread($agentConnection, $agentConnectionThread, $responseDto->messages);
        $isReaderMember = $this->getChatFactsServiceOfEndpoints()->isReaderMemberOfChannel($agentConnectionThread, $responseDto->messages);
        $responseDto->link = $isReaderMember ? $link : null;
        $responseDto->isLinkHidden = $link !== null && !$isReaderMember;
        if (!$isReaderMember) {
            foreach ($responseDto->messages->getElements() as $agentConnectionThreadMessage) {
                $agentConnectionThreadMessage->addPropertiesToHide('permalink');
            }
            foreach ($responseDto->turns->getElements() as $turnTrace) {
                $turnTrace->permalink = null;
            }
        }
        if ($isTextHidden) {
            foreach ($responseDto->messages->getElements() as $agentConnectionThreadMessage) {
                $agentConnectionThreadMessage->addPropertiesToHide('text', 'files', 'permalink');
            }
            foreach ($responseDto->turns->getElements() as $turnTrace) {
                $turnTrace->permalink = null;
            }
            $responseDto->conversation->title = null;
        }
        return $responseDto;
    }

    /**
     * One stored step of a chat conversation, read-only: the step of an approval card or of a step widget in the
     * transcript, with its status, its result once run and its bundle as stored. Behind the same access as the
     * conversation itself; refused where the conversation's text is hidden (another person's direct messages). Nothing
     * is claimed, expired or run by this read.
     */
    #[Get('/connections/{connectionId}/chatConversations/{conversationId}/stepConfirmations/{stepConfirmationId}', requirements: ['connectionId' => '\d+', 'conversationId' => '\d+', 'stepConfirmationId' => '\d+'])]
    #[Summary('AgentConnection Chat Conversation Step Confirmation')]
    public function getAgentConnectionChatConversationStepConfirmation(AdminAgentConnectionChatStepConfirmationGetRequestDto $requestDto): AIConversationStepConfirmationGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnectionThread = $this->requireReadableChatConversationText($account, $requestDto->connectionId, $requestDto->conversationId);
        /** @var AgentStepConfirmationsService $agentStepConfirmationsService */
        $agentStepConfirmationsService = DDDService::instance()->getService(AgentStepConfirmationsService::class);
        $agentStepConfirmation = $agentStepConfirmationsService->findStepOfConversation((int)$agentConnectionThread->aiConversationId, $requestDto->stepConfirmationId);
        if (!$agentStepConfirmation instanceof AgentStepConfirmation) {
            throw new NotFoundException('step_not_found');
        }
        $responseDto = new AIConversationStepConfirmationGetResponseDto();
        $responseDto->agentStepConfirmation = $agentStepConfirmation;
        $responseDto->bundleSteps = $agentStepConfirmationsService->findStepsOfBundle($agentStepConfirmation);
        $responseDto->bundleHash = AgentStepConfirmation::computeBundleHash($responseDto->bundleSteps);
        $answeredByAccountId = $agentStepConfirmation->answeredByAccountId ?? null;
        if ($answeredByAccountId !== null) {
            foreach ($this->findChatConversationAccountLabels([$answeredByAccountId])->getElements() as $accountLabel) {
                if ($accountLabel->id === $answeredByAccountId && $accountLabel->label !== '') {
                    // a label people read: text-direction and invisible characters shown as code points
                    $responseDto->answeredByName = UnsafeNameCharacters::escapeUnsafeNameCharacters($accountLabel->label);
                }
            }
            $responseDto->answeredVia = $this->getChatConversationsServiceOfEndpoints()->findAnswerWayOfStep($agentConnectionThread, $agentStepConfirmation);
        }
        return $responseDto;
    }

    /**
     * The application's display names of accounts that answered a step of a chat conversation (the outcome line of an
     * approval card: who ran or discarded it). The default supplies none: the card then says that it was answered,
     * without a name. An application binds the same labels as its inspection ({@see
     * \DDD\Presentation\Api\Admin\Conversations\AdminAgentConversationsInspectTrait::findInspectAccountLabels()}).
     *
     * @param int[] $accountIds
     */
    protected function findChatConversationAccountLabels(array $accountIds): AgentInspectLabels
    {
        return new AgentInspectLabels();
    }

    /**
     * The read grant of a chat conversation's change signal: the Slack view follows a running turn live through the
     * same signal as the agent's chat, read-only. Behind the same access as the conversation itself (no further right);
     * the transport is the application's ({@see self::buildChatConversationRealtimeTokenResponse()}), without it the
     * route answers 404 and the view reads at an interval.
     */
    #[Get('/connections/{connectionId}/chatConversations/{conversationId}/realtimeToken', requirements: ['connectionId' => '\d+', 'conversationId' => '\d+'])]
    #[Summary('AgentConnection Chat Conversation Realtime Token')]
    public function getAgentConnectionChatConversationRealtimeToken(AdminAgentConnectionChatConversationGetRequestDto $requestDto): AdminAgentConversationRealtimeTokenGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnectionThread = $this->requireReadableChatConversationText($account, $requestDto->connectionId, $requestDto->conversationId);
        return $this->buildChatConversationRealtimeTokenResponse((int)$agentConnectionThread->aiConversationId);
    }

    /**
     * What the running turn of a chat conversation is doing, read-only: the step lines of the turn (the line the
     * owner's chat narrated where it did, else the step in words; never a narrator call), whether it runs, the
     * background jobs whose end is not reported yet. Behind the same access as the conversation itself; no Stop.
     */
    #[Get('/connections/{connectionId}/chatConversations/{conversationId}/activity', requirements: ['connectionId' => '\d+', 'conversationId' => '\d+'])]
    #[Summary('AgentConnection Chat Conversation Activity')]
    public function getAgentConnectionChatConversationActivity(AdminAgentConnectionChatActivityGetRequestDto $requestDto): AIConversationActivityGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnectionThread = $this->requireReadableChatConversationText($account, $requestDto->connectionId, $requestDto->conversationId);
        /** @var AgentConversationInspectService $agentConversationInspectService */
        $agentConversationInspectService = DDDService::instance()->getService(AgentConversationInspectService::class);
        $conversation = $agentConversationInspectService->findConversation((int)$agentConnectionThread->aiConversationId, true);
        if ($conversation === null) {
            throw new NotFoundException('conversation_not_found');
        }
        $readerActivity = $agentConversationInspectService->findReaderActivity($conversation, $requestDto->turnMessageId, true);
        $responseDto = new AIConversationActivityGetResponseDto();
        $responseDto->turnMessageId = $readerActivity->turnMessageId;
        $responseDto->turnRunning = $readerActivity->turnRunning;
        $responseDto->elements = $readerActivity->elements;
        $responseDto->runningBackgroundJobs = $readerActivity->runningBackgroundJobs;
        return $responseDto;
    }

    /**
     * The token of the application's realtime transport for the agent conversation of a chat conversation the account
     * may read. The default has no transport and answers 404 (the view reads at an interval instead).
     *
     * @throws NotFoundException
     */
    protected function buildChatConversationRealtimeTokenResponse(int $aiConversationId): AdminAgentConversationRealtimeTokenGetResponseDto
    {
        throw new NotFoundException('The application has no realtime signal for chat conversations.');
    }

    /**
     * The chat conversation of a connection whose text the account may read (with its agent conversation); 404 for an
     * unknown one, one of another connection, one without an agent conversation and another person's direct messages.
     */
    protected function requireReadableChatConversationText(Account $account, int $connectionId, int $conversationId): AgentConnectionThread
    {
        $agentConnection = $this->requireReadableConnection($account, $connectionId);
        if ($this->findChatConversationsSchemaMissingReason() !== null) {
            throw new NotFoundException('chat_schema_not_applied');
        }
        $agentConnectionThread = $this->getChatConversationsServiceOfEndpoints()->findThreadOfConnection($agentConnection, $conversationId);
        if (!$agentConnectionThread instanceof AgentConnectionThread || !isset($agentConnectionThread->aiConversationId)
            || $this->isChatConversationTextHiddenFrom($account, $agentConnectionThread)) {
            throw new NotFoundException('conversation_not_found');
        }
        return $agentConnectionThread;
    }

    /** The text of a DIRECT conversation is its own person's only */
    protected function isChatConversationTextHiddenFrom(Account $account, AgentConnectionThread $agentConnectionThread): bool
    {
        return $agentConnectionThread->getEffectiveScope() === AgentConnectionThread::SCOPE_DIRECT
            && (int)$agentConnectionThread->openedByAccountId !== (int)$account->id;
    }

    /** Whether a turn of the agent conversation runs right now (its run state) */
    protected function isChatConversationRunning(int $aiConversationId): bool
    {
        /** @var AgentConversationInspectService $agentConversationInspectService */
        $agentConversationInspectService = DDDService::instance()->getService(AgentConversationInspectService::class);
        $conversation = $agentConversationInspectService->findConversation($aiConversationId, true);
        return $conversation !== null && in_array($conversation->runState, [AIConversationRunState::RUNNING, AIConversationRunState::AWAITING_DELEGATES], true);
    }

    protected function buildChatConversationsResponse(Account $account, AgentConnection $agentConnection, AgentConnectionChatConversationFilter $filter): AdminAgentConnectionChatConversationsGetResponseDto
    {
        $chatSchemaMissingReason = $this->findChatConversationsSchemaMissingReason();
        if ($chatSchemaMissingReason !== null) {
            $responseDto = new AdminAgentConnectionChatConversationsGetResponseDto();
            $responseDto->conversations = new AgentConnectionChatConversationSummaries();
            $responseDto->metrics = new AgentConnectionChatConversationMetrics();
            $responseDto->schemaMissingNote = 'The chat conversations need the database changes of this version: ' . $chatSchemaMissingReason;
            return $responseDto;
        }
        $agentConnectionChatConversationsService = $this->getChatConversationsServiceOfEndpoints();
        $summaries = $agentConnectionChatConversationsService->findConversations($agentConnection, $filter);
        if (!$this->mayManageConnection($account, $agentConnection)) {
            $this->hideChatConversationSpaces($summaries);
        }
        $this->hideTitlesOfOthersDirectConversations($account, $summaries);
        $responseDto = new AdminAgentConnectionChatConversationsGetResponseDto();
        $responseDto->conversations = $summaries;
        $responseDto->metrics = $agentConnectionChatConversationsService->buildMetrics($summaries, $agentConnection);
        $responseDto->workspaceUrl = $agentConnectionChatConversationsService->findWorkspaceUrl($agentConnection);
        return $responseDto;
    }

    protected function hideChatConversationSpaces(AgentConnectionChatConversationSummaries $summaries): void
    {
        foreach ($summaries->getElements() as $summary) {
            $summary->agentSpaceId = null;
        }
    }

    /** The text of a DIRECT conversation is its own person's only: its title too */
    protected function hideTitlesOfOthersDirectConversations(Account $account, AgentConnectionChatConversationSummaries $summaries): void
    {
        foreach ($summaries->getElements() as $summary) {
            if ($summary->scope === AgentConnectionThread::SCOPE_DIRECT && (int)$summary->accountId !== (int)$account->id) {
                $summary->title = null;
            }
        }
    }

    /** @throws BadRequestException a time that does not parse */
    protected function parseChatConversationsTime(?string $time, string $parameterName): ?DateTime
    {
        if ($time === null || trim($time) === '') {
            return null;
        }
        try {
            return new DateTime(trim($time));
        } catch (Throwable $parseFailure) {
            throw new BadRequestException(sprintf('%s is no time (ISO 8601).', $parameterName), previous: $parseFailure);
        }
    }

    /** Null when the database holds the chat conversations' schema; else what is missing */
    protected function findChatConversationsSchemaMissingReason(): ?string
    {
        /** @var AgentConnectionChatSchemaService $agentConnectionChatSchemaService */
        $agentConnectionChatSchemaService = DDDService::instance()->getService(AgentConnectionChatSchemaService::class);
        return $agentConnectionChatSchemaService->findChatSchemaMissingReason();
    }

    protected function getChatFactsServiceOfEndpoints(): AgentTraceChatFactsService
    {
        /** @var AgentTraceChatFactsService $agentTraceChatFactsService */
        $agentTraceChatFactsService = DDDService::instance()->getService(AgentTraceChatFactsService::class);
        return $agentTraceChatFactsService;
    }

    protected function getChatConversationsServiceOfEndpoints(): AgentConnectionChatConversationsService
    {
        /** @var AgentConnectionChatConversationsService $agentConnectionChatConversationsService */
        $agentConnectionChatConversationsService = DDDService::instance()->getService(AgentConnectionChatConversationsService::class);
        return $agentConnectionChatConversationsService;
    }
}
