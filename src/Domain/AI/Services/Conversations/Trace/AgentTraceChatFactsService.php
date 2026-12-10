<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreads;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceChatDelivery;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceChatOrigin;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceChatOrigins;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceChatReadAlong;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceChatReadAlongs;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceChatThread;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTrace;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTraces;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatConversationsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Infrastructure\Services\AuthService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Throwable;

/**
 * What a chat connection adds to the rounds of a conversation the agent runs in a channel: where each request came
 * from (author, channel) and whether each answer reached the channel. Two reads per trace window (the threads of the
 * conversation, their rows of it), rights lifted after the caller's own read check; nothing when AgentConnections is off
 * or the conversation runs in no channel. Fail-open: a failure leaves the facts out and is logged.
 *
 * The permalink of a post goes to a member of the channel only: {@see isReaderMemberOfChannel()} is the
 * single place of that rule.
 */
class AgentTraceChatFactsService extends Service
{
    /** The most thread rows one window reads */
    public const int MAX_ROWS = 2000;

    /** The most characters of a request's own text */
    public const int ORIGIN_TEXT_MAX_CHARS = 2000;

    /**
     * Sets the origin of each round's request (author, channel, the person's own text, its link for a member of the
     * channel, what was read along after the round), the delivery of each final answer and, on the window, where the
     * conversation runs ({@see AgentTurnTraces::$chatThread}).
     *
     * @return AgentTraceChatOrigins the origin of each round, keyed by turn number; empty outside a channel
     */
    public function applyChatFacts(AIConversation $conversation, AgentTurnTraces $agentTurnTraces): AgentTraceChatOrigins
    {
        if (!isset($conversation->id) || $agentTurnTraces->count() === 0 || !$this->isChatConnectionAvailable()) {
            return new AgentTraceChatOrigins();
        }
        try {
            $agentConnectionThreads = $this->findThreadsOfConversation((int)$conversation->id);
            if ($agentConnectionThreads->count() === 0) {
                return new AgentTraceChatOrigins();
            }
            $agentConnectionThread = $agentConnectionThreads->first();
            $agentConnection = $this->getAgentConnectionsService()->findIgnoringRights((int)$agentConnectionThread->agentConnectionId);
            $place = $this->buildPlace($agentConnection, $agentConnectionThread);
            $provider = $agentConnection?->provider ?? null;
            $threadMessages = $this->findRowsOfConversation($agentConnectionThreads, (int)$conversation->id);
            $isReaderMember = $this->isReaderMemberOfChannel($agentConnectionThread, $threadMessages);
            $agentConnectionChatConversationsService = $this->getChatConversationsService();
            $workspaceUrl = $agentConnection !== null ? $agentConnectionChatConversationsService->findWorkspaceUrl($agentConnection) : null;
            $readAlongByRequestIndex = static::collectReadAlongAfterRequests($threadMessages);
            $inboundByIndex = [];
            $postsByIndex = [];
            foreach ($threadMessages->getElements() as $threadMessage) {
                if ($threadMessage->conversationMessageIndex === null) {
                    continue;
                }
                if ($threadMessage->marker === AgentConnectionThreadMessage::MARKER_AGENT_POST) {
                    $postsByIndex[(int)$threadMessage->conversationMessageIndex] = $threadMessage;
                } elseif ($threadMessage->startsATurn()) {
                    $inboundByIndex[(int)$threadMessage->conversationMessageIndex] ??= $threadMessage;
                }
            }
            $agentTraceChatOrigins = new AgentTraceChatOrigins();
            foreach ($agentTurnTraces->getElements() as $agentTurnTrace) {
                $inboundMessage = $agentTurnTrace->initiatorMessageIndex !== null ? ($inboundByIndex[$agentTurnTrace->initiatorMessageIndex] ?? null) : null;
                $agentTraceChatOrigin = AgentTraceChatOrigin::of($agentTurnTrace->turnNumber, $inboundMessage?->authorName, $place, $provider);
                if ($inboundMessage !== null) {
                    $originText = trim((string)($inboundMessage->text ?? ''));
                    $agentTraceChatOrigin->text = $originText !== '' ? mb_substr($originText, 0, static::ORIGIN_TEXT_MAX_CHARS) : null;
                    $agentTraceChatOrigin->threadMessageId = isset($inboundMessage->id) ? (int)$inboundMessage->id : null;
                    $originLink = $agentConnectionChatConversationsService->findLinkOfMessage($workspaceUrl, $agentConnectionThread, $inboundMessage);
                    $agentTraceChatOrigin->link = $isReaderMember ? $originLink : null;
                    $agentTraceChatOrigin->isLinkHidden = $originLink !== null && !$isReaderMember;
                    $agentTraceChatOrigin->readAlongAfter = $readAlongByRequestIndex->getAfterRequestIndex((int)$inboundMessage->conversationMessageIndex);
                }
                $agentTraceChatOrigins->add($agentTraceChatOrigin);
                $this->applyDeliveries($agentTurnTrace, $postsByIndex, $agentConnectionThread, $place, $provider, $isReaderMember);
            }
            if ($agentConnection !== null) {
                $agentTurnTraces->chatThread = $this->buildChatThread($agentConnection, $agentConnectionThread, $threadMessages, $place, $isReaderMember);
            }
            return $agentTraceChatOrigins;
        } catch (Throwable $chatFactsFailure) {
            DDDService::instance()->getLogger()->warning('[AgentTraceChatFacts] not read', [
                'aiConversationId' => $conversation->id ?? null,
                'reason' => $chatFactsFailure::class . ': ' . mb_substr($chatFactsFailure->getMessage(), 0, 200),
            ]);
            return new AgentTraceChatOrigins();
        }
    }

    /**
     * Whether the signed-in reader is a member of the channel: the reader opened the thread or wrote in it through a
     * linked identity. A reader who only oversees sees that and when a post arrived, never the jump to the provider.
     */
    public function isReaderMemberOfChannel(AgentConnectionThread $agentConnectionThread, AgentConnectionThreadMessages $threadMessages): bool
    {
        $readerAccountId = AuthService::instance()->getAccount()?->id;
        if ($readerAccountId === null) {
            return false;
        }
        if ((int)($agentConnectionThread->openedByAccountId ?? 0) === (int)$readerAccountId) {
            return true;
        }
        foreach ($threadMessages->getElements() as $threadMessage) {
            if ($threadMessage->authorAccountId !== null && (int)$threadMessage->authorAccountId === (int)$readerAccountId) {
                return true;
            }
        }
        return false;
    }

    /**
     * Where the conversation runs: its row in the chat connection, the channel, state and watch, the read counts, the
     * link for a member of the channel and the other people's conversations of the same thread.
     */
    protected function buildChatThread(AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread, AgentConnectionThreadMessages $threadMessages, ?string $place, bool $isReaderMember): AgentTraceChatThread
    {
        $agentConnectionChatConversationsService = $this->getChatConversationsService();
        $agentConnectionAddress = $agentConnectionChatConversationsService->findAddressOfThread($agentConnection, $agentConnectionThread);
        $agentTraceChatThread = new AgentTraceChatThread();
        $agentTraceChatThread->agentConnectionId = (int)$agentConnection->id;
        $agentTraceChatThread->agentConnectionThreadId = (int)$agentConnectionThread->id;
        $agentTraceChatThread->provider = $agentConnection->provider ?? null;
        $agentTraceChatThread->place = $place;
        $agentTraceChatThread->scope = $agentConnectionThread->getEffectiveScope();
        $agentTraceChatThread->state = AgentConnectionChatConversationsService::findState($agentConnectionThread, $agentConnectionAddress);
        $agentTraceChatThread->watchedUntil = $agentConnectionThread->findWatchEnd($agentConnectionAddress);
        $agentTraceChatThread->endedAt = $agentConnectionThread->endedAt ?? null;
        $agentConnectionThreads = AgentConnectionThreads::newInstance();
        $agentConnectionThreads->add($agentConnectionThread);
        $readCount = $agentConnectionChatConversationsService->findReadCounts($agentConnectionThreads)->getOfThread((int)$agentConnectionThread->id);
        $agentTraceChatThread->roundCount = $readCount?->roundCount ?? 0;
        $agentTraceChatThread->readAlongCount = $readCount?->readAlongCount ?? 0;
        $link = $agentConnectionChatConversationsService->findLinkOfThread($agentConnection, $agentConnectionThread, $threadMessages);
        $agentTraceChatThread->link = $isReaderMember ? $link : null;
        $agentTraceChatThread->isLinkHidden = $link !== null && !$isReaderMember;
        $peerConversations = $agentConnectionChatConversationsService->findPeerConversations($agentConnection, $agentConnectionThread);
        $agentTraceChatThread->peerConversations = $peerConversations->count() > 0 ? $peerConversations : null;
        return $agentTraceChatThread;
    }

    /**
     * The messages read along after each request, up to the next request, keyed by the index of the request's row in
     * the conversation (the rows in the order they were read).
     *
     */
    public static function collectReadAlongAfterRequests(AgentConnectionThreadMessages $threadMessages): AgentTraceChatReadAlongs
    {
        $readAlongByRequestIndex = new AgentTraceChatReadAlongs();
        $requestIndex = null;
        foreach ($threadMessages->getElements() as $threadMessage) {
            if ($threadMessage->startsATurn() && $threadMessage->conversationMessageIndex !== null) {
                $requestIndex = (int)$threadMessage->conversationMessageIndex;
                continue;
            }
            if ($requestIndex === null || $threadMessage->marker !== AgentConnectionThreadMessage::MARKER_READ_SILENT) {
                continue;
            }
            $agentTraceChatReadAlong = $readAlongByRequestIndex->getAfterRequestIndex($requestIndex);
            if ($agentTraceChatReadAlong === null) {
                $agentTraceChatReadAlong = new AgentTraceChatReadAlong();
                $agentTraceChatReadAlong->requestMessageIndex = $requestIndex;
                $agentTraceChatReadAlong->firstAuthorName = $threadMessage->authorName;
                $agentTraceChatReadAlong->firstPostedAt = $threadMessage->postedAt ?? null;
                $agentTraceChatReadAlong->firstThreadMessageId = isset($threadMessage->id) ? (int)$threadMessage->id : null;
                $readAlongByRequestIndex->add($agentTraceChatReadAlong);
            }
            $agentTraceChatReadAlong->messageCount++;
        }
        return $readAlongByRequestIndex;
    }

    protected function getChatConversationsService(): AgentConnectionChatConversationsService
    {
        /** @var AgentConnectionChatConversationsService $agentConnectionChatConversationsService */
        $agentConnectionChatConversationsService = DDDService::instance()->getService(AgentConnectionChatConversationsService::class);
        return $agentConnectionChatConversationsService;
    }

    /** @param array<int, AgentConnectionThreadMessage> $postsByIndex */
    protected function applyDeliveries(AgentTurnTrace $agentTurnTrace, array $postsByIndex, AgentConnectionThread $agentConnectionThread, ?string $place, ?string $provider, bool $isReaderMember): void
    {
        foreach ($agentTurnTrace->answerMessages->getElements() as $agentTraceMessage) {
            if ($agentTraceMessage->messageIndex === null) {
                continue;
            }
            $postMessage = $postsByIndex[$agentTraceMessage->messageIndex] ?? null;
            if ($postMessage === null && ($agentTraceMessage->isInterim === true || $agentTurnTrace->isRunning || $agentTraceMessage->messageIndex <= $agentConnectionThread->postedUpToMessageIndex)) {
                // an interim text is posted only when no answer follows; an answer at or below the posted mark was
                // skipped on purpose (a status line) or posted before the rows existed
                continue;
            }
            $agentTraceChatDelivery = new AgentTraceChatDelivery();
            $agentTraceChatDelivery->place = $place;
            $agentTraceChatDelivery->provider = $provider;
            if ($postMessage === null) {
                $agentTraceChatDelivery->state = AgentTraceChatDelivery::STATE_NOT_POSTED;
            } else {
                $agentTraceChatDelivery->postedAt = $postMessage->postedAt;
                $hasPermalink = ($postMessage->permalink ?? '') !== '';
                $agentTraceChatDelivery->permalink = $hasPermalink && $isReaderMember ? $postMessage->permalink : null;
                $agentTraceChatDelivery->isPermalinkHidden = $hasPermalink && !$isReaderMember;
            }
            $agentTraceMessage->chatDelivery = $agentTraceChatDelivery;
        }
    }

    protected function isChatConnectionAvailable(): bool
    {
        if (!AgentConnectionsConfiguration::current()->isEnabled()) {
            return false;
        }
        /** @var AgentConnectionChatSchemaService $agentConnectionChatSchemaService */
        $agentConnectionChatSchemaService = DDDService::instance()->getService(AgentConnectionChatSchemaService::class);
        return $agentConnectionChatSchemaService->isChatSchemaComplete();
    }

    protected function findThreadsOfConversation(int $aiConversationId): AgentConnectionThreads
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreads::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->orderBy("$alias.id", 'ASC')
                ->setMaxResults(5);
            return $repository->find($queryBuilder, false) ?? AgentConnectionThreads::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    protected function findRowsOfConversation(AgentConnectionThreads $agentConnectionThreads, int $aiConversationId): AgentConnectionThreadMessages
    {
        $threadIds = [];
        foreach ($agentConnectionThreads->getElements() as $agentConnectionThread) {
            $threadIds[] = (int)$agentConnectionThread->id;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreadMessages::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionThreadId IN (:threadIds)")->setParameter('threadIds', $threadIds)
                ->andWhere("$alias.aiConversationId = :aiConversationId")->setParameter('aiConversationId', $aiConversationId)
                ->orderBy("$alias.id", 'ASC')
                ->setMaxResults(self::MAX_ROWS);
            return $repository->find($queryBuilder, false) ?? AgentConnectionThreadMessages::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    protected function buildPlace(?AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread): ?string
    {
        $channelId = (string)($agentConnectionThread->externalChannelId ?? '');
        if ($agentConnection === null || $channelId === '') {
            return null;
        }
        if ($agentConnectionThread->getEffectiveScope() === AgentConnectionThread::SCOPE_DIRECT) {
            return null;
        }
        /** @var AgentConnectionInboundService $agentConnectionInboundService */
        $agentConnectionInboundService = DDDService::instance()->getService(AgentConnectionInboundService::class);
        return $agentConnectionInboundService->buildChannelLabel($agentConnectionInboundService->findAddressOfChannel($agentConnection, $channelId), $channelId);
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }
}
