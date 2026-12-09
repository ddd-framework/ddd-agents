<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreads;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionChatPost;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Listeners\Conversations\AIConversationSettledOwnerTurnListener;
use DDD\Domain\AI\Services\Connections\Adapters\ChatAgentConnectionAdapter;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Eval\EvalOutboundRecipientsService;
use DDD\Domain\AI\Services\Connections\Adapters\Slack\SlackAgentConnectionAdapter;
use DDD\Infrastructure\Services\DDDService;
use Throwable;

/**
 * The answer goes where the message was written: after a settled turn of a conversation whose
 * thread owes an answer, the agent's new text messages are posted into that thread (a THREAD conversation) or the
 * channel's top level (CHANNEL, DIRECT), in order, once. Each post restarts the WATCH cooldown, counts on the row and
 * reaches the other running conversations of the same thread as a silent read. A turn started
 * from the application's own chat leaves the thread alone ({@see AgentConnectionThread::$answerOwed} is set only by an
 * inbound message). Widgets cannot be shown in a chat: the text is posted as it is; a step stored for the owner's click
 * gets its approval card with buttons under the answer ({@see AgentConnectionChatStepCardsService}).
 */
class AgentConnectionThreadRepliesService implements AIConversationSettledOwnerTurnListener
{
    public const int MAXIMUM_POST_CHARACTERS = 3900;

    public function afterSettledOwnerTurn(AIConversation $conversation): void
    {
        // the thread table exists only while AgentConnections is switched on
        if (!isset($conversation->id) || !AgentConnectionsConfiguration::current()->isEnabled()) {
            return;
        }
        foreach ($this->findThreadsOwingAnswer((int)$conversation->id)->getElements() as $agentConnectionThread) {
            // one poster per answer: the claim flips answerOwed with a conditional UPDATE; a newer inbound message
            // sets it again afterwards and is answered after its own turn
            if ($this->updateThread('SET thread.answerOwed = :notOwed WHERE thread.id = :threadId AND thread.answerOwed = :owed', ['notOwed' => false, 'owed' => true, 'threadId' => (int)$agentConnectionThread->id]) !== 1) {
                continue;
            }
            $this->postNewAnswers($conversation, $agentConnectionThread);
        }
    }

    /** Posts the new assistant texts of the conversation into the claimed thread; on a failed post the answer stays owed */
    public function postNewAnswers(AIConversation $conversation, AgentConnectionThread $agentConnectionThread): void
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentConnection = $agentConnectionsService->findIgnoringRights((int)$agentConnectionThread->agentConnectionId);
        if (!$agentConnection instanceof AgentConnection || !$agentConnection->isUsable()) {
            $this->markAnswerOwedAgain($agentConnectionThread);
            return;
        }
        $chatAdapter = $this->findChatAdapterOfConnection($agentConnection);
        if (!$chatAdapter instanceof ChatAgentConnectionAdapter) {
            return;
        }
        if ($this->isBlockedByEvalOutboundGuard($conversation, $agentConnection, $agentConnectionThread)) {
            // recorded on the issues channel by the guard; an eval run's answer never reaches a real chat
            return;
        }
        $messagesByIndex = [];
        $newestMessages = $this->findNewestMessagesOfConversation($conversation);
        foreach ($newestMessages->getElements() as $message) {
            $messagesByIndex[(int)$message->indexInConversation] = $message;
        }
        ksort($messagesByIndex);
        $postedUpToIndex = $agentConnectionThread->postedUpToMessageIndex;
        $postFailed = false;
        foreach ($messagesByIndex as $messageIndex => $message) {
            if ($messageIndex <= $agentConnectionThread->postedUpToMessageIndex || !$message->isAssistantAuthoredText()) {
                continue;
            }
            // the chat shows text as it is: the model's {preCallMessage} protocol token never reaches it (as on the web)
            $text = static::buildPostTextOfMessage($message);
            if ($text === '') {
                continue;
            }
            // a status line ("loading the numbers …") announces a step: posted only when no answer follows in this batch
            if ($message->isStatusOnlyAnnouncementLine() && static::hasAnswerAfterIndex($messagesByIndex, $messageIndex)) {
                $postedUpToIndex = max($postedUpToIndex, $messageIndex);
                continue;
            }
            $chatPost = AgentConnectionChatPost::newInstance();
            $chatPost->channelId = (string)$agentConnectionThread->externalChannelId;
            // a THREAD conversation answers in its thread; a CHANNEL or DIRECT one at the top level
            $chatPost->threadId = $agentConnectionThread->externalThreadId ?? null;
            $chatPost->text = mb_strlen($text) > static::MAXIMUM_POST_CHARACTERS ? mb_substr($text, 0, static::MAXIMUM_POST_CHARACTERS) . ' […]' : $text;
            // a link keeps its label only for a URL the owner or a tool result showed
            if (AgentConnectionChatLinksService::hasMarkdownHttpLink($chatPost->text)) {
                $chatPost->labelledLinkUrls = $this->getChatLinksService()->findLabelledLinkUrlsOfText($chatPost->text, $this->findMessagesShowingUrls($conversation));
            }
            try {
                $sendResult = $chatAdapter->postChatMessage($chatPost);
                $this->recordAgentPost($agentConnection, $agentConnectionThread, $chatPost, $sendResult->externalId !== '' ? $sendResult->externalId : null, $messageIndex);
            } catch (Throwable $postFailure) {
                // recorded on the connection (a revoked or expired grant sets its status); the answer stays owed and is
                // posted after the next settled turn
                $agentConnectionsService->recordProviderCallFailure($agentConnection, $postFailure, 'thread reply');
                $this->markAnswerOwedAgain($agentConnectionThread);
                $postFailed = true;
                break;
            }
            $postedUpToIndex = max($postedUpToIndex, $messageIndex);
        }
        if ($postedUpToIndex > $agentConnectionThread->postedUpToMessageIndex) {
            $this->updateThread(
                'SET thread.postedUpToMessageIndex = :postedUpToIndex WHERE thread.id = :threadId AND thread.postedUpToMessageIndex < :postedUpToIndex',
                ['postedUpToIndex' => $postedUpToIndex, 'threadId' => (int)$agentConnectionThread->id]
            );
            $agentConnectionThread->postedUpToMessageIndex = $postedUpToIndex;
        }
        // a step the turn stored for the owner's click gets its approval card under the answer (once per step)
        if (!$postFailed) {
            $this->getChatStepCardsService()->postCardsOfOpenSteps($conversation, $agentConnection, $agentConnectionThread, $chatAdapter);
            // since the permissions release: a step refused for a permission reason gets its card with buttons (or,
            // for the owner's own step, an offer only the owner sees) under the answer, once per refusal
            if ($chatAdapter instanceof SlackAgentConnectionAdapter) {
                $this->getChatPermissionCardsService()->postRefusalCardsOfMessages($newestMessages, $agentConnection, $agentConnectionThread, $chatAdapter);
            }
        }
    }

    protected function getChatPermissionCardsService(): AgentConnectionChatPermissionCardsService
    {
        /** @var AgentConnectionChatPermissionCardsService $chatPermissionCardsService */
        $chatPermissionCardsService = DDDService::instance()->getService(AgentConnectionChatPermissionCardsService::class);
        return $chatPermissionCardsService;
    }

    protected function getChatStepCardsService(): AgentConnectionChatStepCardsService
    {
        /** @var AgentConnectionChatStepCardsService $agentConnectionChatStepCardsService */
        $agentConnectionChatStepCardsService = DDDService::instance()->getService(AgentConnectionChatStepCardsService::class);
        return $agentConnectionChatStepCardsService;
    }

    /**
     * The text of an agent message as the chat gets it: the {@see AIConversationMessage::PRE_CALL_MESSAGE_MARKER}
     * (and its mangled JSON form) removed, trimmed; empty when nothing is left
     */
    public static function buildPostTextOfMessage(AIConversationMessage $message): string
    {
        return trim(AIConversationMessage::stripPreCallMessageMarker((string)($message->message ?? '')));
    }

    /**
     * Whether an answer (an agent text that is no status line and not empty) follows `$messageIndex` among the new
     * messages
     *
     * @param array<int, AIConversationMessage> $messagesByIndex
     */
    protected static function hasAnswerAfterIndex(array $messagesByIndex, int $messageIndex): bool
    {
        foreach ($messagesByIndex as $laterIndex => $laterMessage) {
            if ($laterIndex > $messageIndex && $laterMessage->isAssistantAuthoredText() && !$laterMessage->isStatusOnlyAnnouncementLine()
                && static::buildPostTextOfMessage($laterMessage) !== ''
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * After a post: the row's counters and the start of the WATCH cooldown, the post as a message of the transcript
     * (the classifier reads it), and the post as a silent read in the other running conversations of the same
     * external thread (the other people's conversations know what the agent said).
     */
    protected function recordAgentPost(AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread, AgentConnectionChatPost $chatPost, ?string $postedMessageId, ?int $conversationMessageIndex = null): void
    {
        // before the DDL of 0.33 there are no counters and no transcript: the post is all there is (as in 0.32)
        /** @var AgentConnectionChatSchemaService $agentConnectionChatSchemaService */
        $agentConnectionChatSchemaService = DDDService::instance()->getService(AgentConnectionChatSchemaService::class);
        if (!$agentConnectionChatSchemaService->isChatSchemaComplete()) {
            return;
        }
        $postedAt = new DateTime();
        $this->updateThread(
            'SET thread.answersPosted = thread.answersPosted + 1, thread.lastAgentActivityAt = :postedAt WHERE thread.id = :threadId',
            ['postedAt' => $postedAt, 'threadId' => (int)$agentConnectionThread->id]
        );
        $agentConnectionThread->lastAgentActivityAt = $postedAt;
        /** @var AgentConnectionThreadMessagesService $agentConnectionThreadMessagesService */
        $agentConnectionThreadMessagesService = DDDService::instance()->getService(AgentConnectionThreadMessagesService::class);
        /** @var AgentConnectionInboundService $agentConnectionInboundService */
        $agentConnectionInboundService = DDDService::instance()->getService(AgentConnectionInboundService::class);
        $runningThreads = $agentConnectionInboundService->findRunningThreadsOfExternalThread(
            $agentConnection,
            (string)$agentConnectionThread->externalChannelId,
            $agentConnectionThread->externalThreadId ?? null,
            $agentConnectionThread->getEffectiveScope()
        );
        $channelLabel = $agentConnectionInboundService->buildChannelLabel(
            $agentConnectionInboundService->findAddressOfChannel($agentConnection, (string)$agentConnectionThread->externalChannelId),
            (string)$agentConnectionThread->externalChannelId
        );
        foreach ([$agentConnectionThread, ...$runningThreads->getElements()] as $index => $readingThread) {
            if ($index > 0 && (int)$readingThread->id === (int)$agentConnectionThread->id) {
                continue;
            }
            $agentPostMessage = AgentConnectionThreadMessage::newInstance();
            $agentPostMessage->agentConnectionId = (int)$agentConnection->id;
            $agentPostMessage->agentConnectionThreadId = (int)$readingThread->id;
            $agentPostMessage->aiConversationId = (int)$readingThread->aiConversationId;
            $agentPostMessage->externalMessageId = $postedMessageId;
            $agentPostMessage->marker = $index === 0 ? AgentConnectionThreadMessage::MARKER_AGENT_POST : AgentConnectionThreadMessage::MARKER_READ_SILENT;
            $agentPostMessage->text = $chatPost->text;
            if ($index === 0 && $conversationMessageIndex !== null) {
                // the conversation row the post comes from: the admin's transcript renders the post through it
                $agentPostMessage->conversationMessageIndex = $conversationMessageIndex;
            }
            $agentPostMessage->postedAt = $postedAt;
            $agentConnectionThreadMessagesService->persistMessage($agentPostMessage);
            if ($index > 0 && !$readingThread->isEnded()) {
                $this->injectAgentPostIntoOtherThread($readingThread, AgentConnectionInboundService::buildSilentSignalText($agentPostMessage, $channelLabel));
            }
        }
    }

    /** The agent's post as a read-along signal of another person's conversation, screened like any read-along text */
    protected function injectAgentPostIntoOtherThread(AgentConnectionThread $readingThread, string $signalText): void
    {
        /** @var AgentConnectionInboundService $agentConnectionInboundService */
        $agentConnectionInboundService = DDDService::instance()->getService(AgentConnectionInboundService::class);
        $agentConnectionInboundService->injectReadAlongSignalIntoThread($readingThread, $signalText);
    }

    /**
     * Whether the eval outbound guard ({@see EvalOutboundRecipientsService}) refuses the thread's channel: in eval
     * context (the conversation belongs to an eval run tree, or an eval account owns it) a real chat channel has no
     * test sink. The FAKE provider reaches nobody and is not asked.
     */
    protected function isBlockedByEvalOutboundGuard(AIConversation $conversation, AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread): bool
    {
        if ($agentConnection->provider === AgentConnection::PROVIDER_FAKE) {
            return false;
        }
        $evalOutboundRecipientsService = $this->getEvalOutboundRecipientsService();
        return $evalOutboundRecipientsService->checkRecipientWithoutTestSink(
            EvalOutboundRecipientsService::CHANNEL_CHAT_POST,
            'chat channel ' . $agentConnectionThread->externalChannelId,
            isset($conversation->accountId) ? (int)$conversation->accountId : null,
            null,
            $evalOutboundRecipientsService->isConversationOfAnEvalRunTree($conversation)
        )->isBlocked();
    }

    protected function getEvalOutboundRecipientsService(): EvalOutboundRecipientsService
    {
        /** @var EvalOutboundRecipientsService $evalOutboundRecipientsService */
        $evalOutboundRecipientsService = DDDService::instance()->getService(EvalOutboundRecipientsService::class);
        return $evalOutboundRecipientsService;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }

    /** The chat adapter of the connection; null when it has no chat */
    protected function findChatAdapterOfConnection(AgentConnection $agentConnection): ?ChatAgentConnectionAdapter
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $chatAdapter = $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
        return $chatAdapter instanceof ChatAgentConnectionAdapter ? $chatAdapter : null;
    }

    /** @var int The newest messages read for the URLs an owner message or a tool result showed */
    public const int MESSAGES_READ_FOR_SHOWN_URLS = 200;

    /** The messages whose owner texts and tool results name the URLs a post may label: the loaded set, else the newest */
    protected function findMessagesShowingUrls(AIConversation $conversation): AIConversationMessages
    {
        if (isset($conversation->messages) && $conversation->messages instanceof AIConversationMessages) {
            return $conversation->messages;
        }
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService->findNewestMessages($conversation, static::MESSAGES_READ_FOR_SHOWN_URLS);
    }

    protected function getChatLinksService(): AgentConnectionChatLinksService
    {
        /** @var AgentConnectionChatLinksService $agentConnectionChatLinksService */
        $agentConnectionChatLinksService = DDDService::instance()->getService(AgentConnectionChatLinksService::class);
        return $agentConnectionChatLinksService;
    }

    /** The newest messages of the conversation the answers are taken from */
    protected function findNewestMessagesOfConversation(AIConversation $conversation): AIConversationMessages
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        return $aIConversationMessagesService->findNewestMessages($conversation, 40);
    }

    /**
     * Marks chat threads as owing an answer again (the continuation of a model switch answers there as well).
     *
     * @param int[] $agentConnectionThreadIds
     */
    public function markThreadsOwingAnswer(array $agentConnectionThreadIds): void
    {
        foreach ($agentConnectionThreadIds as $agentConnectionThreadId) {
            $this->updateThread('SET thread.answerOwed = :owed WHERE thread.id = :threadId', ['owed' => true, 'threadId' => (int)$agentConnectionThreadId]);
        }
    }

    /** @return int[] the chat threads of the conversation that wait for the running turn's answer */
    public function findThreadIdsOwingAnswer(int $conversationId): array
    {
        if (!AgentConnectionsConfiguration::current()->isEnabled()) {
            return [];
        }
        $threadIds = [];
        foreach ($this->findThreadsOwingAnswer($conversationId)->getElements() as $agentConnectionThread) {
            $threadIds[] = (int)$agentConnectionThread->id;
        }
        return $threadIds;
    }

    protected function markAnswerOwedAgain(AgentConnectionThread $agentConnectionThread): void
    {
        $this->updateThread('SET thread.answerOwed = :owed WHERE thread.id = :threadId', ['owed' => true, 'threadId' => (int)$agentConnectionThread->id]);
    }

    protected function updateThread(string $setAndWhereClause, array $parameters): int
    {
        $updateQuery = EntityManagerFactory::getInstance()->createQuery('UPDATE ' . DBAgentConnectionThreadModel::class . ' thread ' . $setAndWhereClause);
        $updateQuery->setParameters($parameters);
        return (int)$updateQuery->execute();
    }

    protected function findThreadsOwingAnswer(int $conversationId): AgentConnectionThreads
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreads::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :conversationId")->setParameter('conversationId', $conversationId)
                ->andWhere("$alias.answerOwed = :owed")->setParameter('owed', true);
            return $repository->find($queryBuilder, false) ?? AgentConnectionThreads::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }
}
