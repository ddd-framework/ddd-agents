<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Types\Types;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddress;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreads;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationFilter;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationMetrics;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationSummaries;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionThreadReadCounts;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationSummary;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatMessageRendering;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatMessageRenderings;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\StepConfirmations\AgentStepConfirmation;
use DDD\Domain\AI\Entities\Conversations\Widgets\OwnerStepConfirmationConversationWidget;
use DDD\Domain\AI\Libs\Connections\Slack\SlackWorkspaceLinks;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\Trace\AgentConversationTraceService;
use DDD\Domain\AI\Services\Conversations\Agent\AgentStepConfirmationsService;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatTurnTrace;
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatTurnTraces;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DateTimeZone;
use DDD\Domain\AI\Entities\AgentSpaces\AgentSpace;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpacesService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;

/**
 * The admin's view of the chat conversations of a connection: the list with filters and head numbers,
 * the conversations of one channel, and one conversation with its messages (marker per message) and a trace per turn.
 * System reads: the caller has checked that the account may read the connection.
 */
class AgentConnectionChatConversationsService extends Service
{
    /** @var int The most conversation rows one turn trace reads */
    public const int MAXIMUM_TRACE_ROWS = 2000;

    /** The most other conversations of one thread that are named */
    public const int MAXIMUM_PEER_CONVERSATIONS = 10;

    /** @var int How far apart a chat answer and the stored answer of a card step may be to be the same answer */
    public const int ANSWER_MATCH_SECONDS = 120;

    public function findConversations(AgentConnection $agentConnection, AgentConnectionChatConversationFilter $filter): AgentConnectionChatConversationSummaries
    {
        $addressesByChannel = $this->findAddressesByChannel($agentConnection);
        $agentConnectionThreads = $this->findThreads($agentConnection, $filter, $addressesByChannel);
        $summaries = new AgentConnectionChatConversationSummaries();
        $conversationFigures = $this->findConversationFigures(array_map(static fn(AgentConnectionThread $agentConnectionThread): int => (int)$agentConnectionThread->aiConversationId, $agentConnectionThreads->getElements()));
        $authorNames = $this->findNewestAuthorNames($agentConnectionThreads);
        $titles = $this->findOpeningTexts($agentConnectionThreads);
        $readCounts = $this->findReadCounts($agentConnectionThreads);
        foreach ($agentConnectionThreads->getElements() as $agentConnectionThread) {
            $summary = $this->buildSummary($agentConnectionThread, $addressesByChannel[(string)$agentConnectionThread->externalChannelId] ?? null);
            $readCount = $readCounts->getOfThread((int)$agentConnectionThread->id);
            $summary->roundCount = $readCount?->roundCount ?? 0;
            $summary->readAlongCount = $readCount?->readAlongCount ?? 0;
            $figures = $conversationFigures[(int)$agentConnectionThread->aiConversationId] ?? null;
            $summary->aiModelName = $figures['aiModelName'] ?? null;
            $summary->costInUSD = round((float)($figures['costInUSD'] ?? 0.0), 6);
            $summary->authorName = $authorNames[(int)$agentConnectionThread->id] ?? null;
            $summary->title = $titles[(int)$agentConnectionThread->id] ?? null;
            if ($filter->aiModelName !== null && $filter->aiModelName !== '' && $summary->aiModelName !== $filter->aiModelName) {
                continue;
            }
            if ($filter->state !== null && $filter->state !== '' && $summary->state !== $filter->state) {
                continue;
            }
            $summaries->add($summary);
        }
        return $summaries;
    }

    /**
     * The head numbers over the given conversations; "today" counts from midnight in the time zone of the connection
     * ({@see findTimezoneOfConnection()}), not from midnight UTC.
     */
    public function buildMetrics(AgentConnectionChatConversationSummaries $summaries, ?AgentConnection $agentConnection): AgentConnectionChatConversationMetrics
    {
        $metrics = new AgentConnectionChatConversationMetrics();
        $todayStart = $this->findStartOfToday($agentConnection);
        $threadIds = [];
        $conversationIds = [];
        foreach ($summaries->getElements() as $summary) {
            if ($summary->state !== AgentConnectionChatConversationFilter::STATE_ENDED) {
                $metrics->running++;
            }
            if ($summary->lastInboundAt !== null && $summary->lastInboundAt->getTimestamp() >= $todayStart->getTimestamp()) {
                $metrics->today++;
            }
            $threadIds[] = $summary->agentConnectionThreadId;
            $conversationIds[] = $summary->aiConversationId;
        }
        if ($threadIds !== []) {
            $markerCounts = $this->countMarkersOfThreadsSince($threadIds, $todayStart);
            $metrics->answersToday = $markerCounts[AgentConnectionThreadMessage::MARKER_AGENT_POST] ?? 0;
            $metrics->silentlyReadToday = ($markerCounts[AgentConnectionThreadMessage::MARKER_READ_SILENT] ?? 0) + ($markerCounts[AgentConnectionThreadMessage::MARKER_FILE_TAKEN] ?? 0);
            $metrics->correctionsToday = $markerCounts[AgentConnectionThreadMessage::MARKER_CORRECTION] ?? 0;
            // the cost reads the JSON of the tool calls: raw SQL with backticks, which the connection quotes per engine
            // (Core's BacktickQuoteMiddleware on PostgreSQL); the moment is bound as a DateTime parameter
            $metrics->costTodayInUSD = round((float)EntityManagerFactory::getInstance()->getConnection()->fetchOne(
                'SELECT COALESCE(SUM(' . DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('message') . '), 0) FROM `'
                . DBAIConversationMessageModel::getTableName() . '` `message` WHERE `message`.`aiConversationId` IN (?) AND `message`.`created` >= ?',
                [array_values(array_unique($conversationIds)), $todayStart],
                [ArrayParameterType::INTEGER, Types::DATETIME_MUTABLE]
            ), 6);
        }
        return $metrics;
    }

    /**
     * The start of today in the connection's time zone, as a moment in the application's own zone (how stored times
     * are compared)
     */
    public function findStartOfToday(?AgentConnection $agentConnection): DateTime
    {
        $todayStart = new DateTime('now', $this->findTimezoneOfConnection($agentConnection));
        $todayStart->setTime(0, 0);
        $todayStart->setTimezone(new DateTimeZone(date_default_timezone_get()));
        return $todayStart;
    }

    /**
     * HOST HOOK. The time zone "today" is counted in: the time zone of the space that owns the connection, else the
     * application's own (`date_default_timezone_get()`).
     */
    public function findTimezoneOfConnection(?AgentConnection $agentConnection): DateTimeZone
    {
        $agentSpaceId = $agentConnection?->agentSpaceId ?? null;
        if ($agentSpaceId !== null) {
            DDDService::instance()->deactivateEntityRightsRestrictions();
            try {
                /** @var AgentSpacesService $agentSpacesService */
                $agentSpacesService = DDDService::instance()->getService(AgentSpacesService::class);
                $agentSpace = $agentSpacesService->find((int)$agentSpaceId, false);
            } finally {
                DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
            }
            $agentSpaceTimezone = $agentSpace instanceof AgentSpace ? $agentSpace->findTimezone() : null;
            if ($agentSpaceTimezone !== null) {
                return $agentSpaceTimezone->getTimezone();
            }
        }
        return new DateTimeZone(date_default_timezone_get());
    }

    /**
     * The count of each marker among the messages of the rows since `$since` (DQL, both engines)
     *
     * @param int[] $threadIds
     * @return array<string, int>
     */
    protected function countMarkersOfThreadsSince(array $threadIds, DateTime $since): array
    {
        $countQuery = EntityManagerFactory::getInstance()->createQuery(
            'SELECT threadMessage.marker AS marker, COUNT(threadMessage.id) AS markerCount FROM ' . DBAgentConnectionThreadMessageModel::class . ' threadMessage'
            . ' WHERE threadMessage.agentConnectionThreadId IN (:threadIds) AND threadMessage.created >= :since GROUP BY threadMessage.marker'
        );
        $countQuery->setParameters(['threadIds' => array_values(array_map('intval', $threadIds)), 'since' => $since]);
        $markerCounts = [];
        foreach ($countQuery->getArrayResult() as $row) {
            $markerCounts[(string)$row['marker']] = (int)$row['markerCount'];
        }
        return $markerCounts;
    }

    public function findThreadOfConnection(AgentConnection $agentConnection, int $agentConnectionThreadId): ?AgentConnectionThread
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionThread = AgentConnectionThread::getService()->find($agentConnectionThreadId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentConnectionThread instanceof AgentConnectionThread && (int)$agentConnectionThread->agentConnectionId === (int)$agentConnection->id ? $agentConnectionThread : null;
    }

    public function buildSummaryOfThread(AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread): AgentConnectionChatConversationSummary
    {
        $summary = $this->buildSummary($agentConnectionThread, $this->findAddressesByChannel($agentConnection)[(string)$agentConnectionThread->externalChannelId] ?? null);
        $figures = $this->findConversationFigures([(int)$agentConnectionThread->aiConversationId])[(int)$agentConnectionThread->aiConversationId] ?? null;
        $summary->aiModelName = $figures['aiModelName'] ?? null;
        $summary->costInUSD = round((float)($figures['costInUSD'] ?? 0.0), 6);
        $agentConnectionThreads = AgentConnectionThreads::newInstance();
        $agentConnectionThreads->add($agentConnectionThread);
        $summary->title = $this->findOpeningTexts($agentConnectionThreads)[(int)$agentConnectionThread->id] ?? null;
        $readCount = $this->findReadCounts($agentConnectionThreads)->getOfThread((int)$agentConnectionThread->id);
        $summary->roundCount = $readCount?->roundCount ?? 0;
        $summary->readAlongCount = $readCount?->readAlongCount ?? 0;
        return $summary;
    }

    /** The released channel of a conversation (its settings: behaviour, cooldown); null when it is not released (any more) */
    public function findAddressOfThread(AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread): ?AgentConnectionAddress
    {
        return $this->findAddressesByChannel($agentConnection)[(string)$agentConnectionThread->externalChannelId] ?? null;
    }

    /**
     * The other conversations of the same thread: several people write to the agent in one thread, each in a
     * conversation of their own (nothing is merged). Empty outside a thread.
     */
    public function findPeerConversations(AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread): AgentConnectionChatConversationSummaries
    {
        $peerConversations = new AgentConnectionChatConversationSummaries();
        $externalThreadId = (string)($agentConnectionThread->externalThreadId ?? '');
        if ($externalThreadId === '' || $agentConnectionThread->getEffectiveScope() !== AgentConnectionThread::SCOPE_THREAD) {
            return $peerConversations;
        }
        $filter = new AgentConnectionChatConversationFilter();
        $filter->channelId = (string)$agentConnectionThread->externalChannelId;
        $filter->externalThreadId = $externalThreadId;
        $filter->scope = AgentConnectionThread::SCOPE_THREAD;
        $filter->limit = static::MAXIMUM_PEER_CONVERSATIONS + 1;
        foreach ($this->findConversations($agentConnection, $filter)->getElements() as $summary) {
            if ($summary->agentConnectionThreadId !== (int)$agentConnectionThread->id && $peerConversations->count() < static::MAXIMUM_PEER_CONVERSATIONS) {
                $peerConversations->add($summary);
            }
        }
        return $peerConversations;
    }

    /**
     * Where the conversation is in Slack, in its workspace: the thread's first message for a thread, else the channel;
     * without a known workspace the link Slack named for the conversation's first message. Whether the reader may follow
     * it is the caller's decision (members of the channel only).
     */
    public function findLinkOfThread(AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread, ?AgentConnectionThreadMessages $agentConnectionThreadMessages = null): ?string
    {
        $workspaceUrl = $this->findWorkspaceUrl($agentConnection);
        $channelId = (string)($agentConnectionThread->externalChannelId ?? '');
        $workspaceLink = $agentConnectionThread->getEffectiveScope() === AgentConnectionThread::SCOPE_THREAD && ($agentConnectionThread->externalThreadId ?? '') !== ''
            ? SlackWorkspaceLinks::buildMessageLink($workspaceUrl, $channelId, $agentConnectionThread->externalThreadId)
            : SlackWorkspaceLinks::buildChannelLink($workspaceUrl, $channelId);
        if ($workspaceLink !== null) {
            return $workspaceLink;
        }
        foreach (($agentConnectionThreadMessages?->getElements() ?? []) as $agentConnectionThreadMessage) {
            if (($agentConnectionThreadMessage->permalink ?? '') !== '') {
                return $agentConnectionThreadMessage->permalink;
            }
        }
        return null;
    }

    /**
     * The link of one message in its workspace (a reply carries its thread); without a known workspace the link Slack
     * named for it.
     */
    public function findLinkOfMessage(?string $workspaceUrl, AgentConnectionThread $agentConnectionThread, AgentConnectionThreadMessage $agentConnectionThreadMessage): ?string
    {
        $threadTs = $agentConnectionThread->getEffectiveScope() === AgentConnectionThread::SCOPE_THREAD ? ($agentConnectionThread->externalThreadId ?? null) : null;
        return SlackWorkspaceLinks::buildMessageLink($workspaceUrl, $agentConnectionThread->externalChannelId, $agentConnectionThreadMessage->externalMessageId, $threadTs)
            ?? (($agentConnectionThreadMessage->permalink ?? '') !== '' ? $agentConnectionThreadMessage->permalink : null);
    }

    /** The address of the connection's Slack workspace; null for another provider or when Slack did not name it */
    public function findWorkspaceUrl(AgentConnection $agentConnection): ?string
    {
        if (($agentConnection->provider ?? null) !== AgentConnection::PROVIDER_SLACK) {
            return null;
        }
        /** @var AgentConnectionSlackWorkspaceService $agentConnectionSlackWorkspaceService */
        $agentConnectionSlackWorkspaceService = DDDService::instance()->getService(AgentConnectionSlackWorkspaceService::class);
        return $agentConnectionSlackWorkspaceService->findWorkspaceUrl($agentConnection);
    }

    /**
     * Per conversation the rounds people started (the distinct request rows their messages became) and the messages read
     * along without an answer: read = rounds + read along, the same sum in every list.
     *
     */
    public function findReadCounts(AgentConnectionThreads $agentConnectionThreads): AgentConnectionThreadReadCounts
    {
        $threadIds = [];
        foreach ($agentConnectionThreads->getElements() as $agentConnectionThread) {
            $threadIds[] = (int)$agentConnectionThread->id;
        }
        $readCounts = new AgentConnectionThreadReadCounts();
        if ($threadIds === []) {
            return $readCounts;
        }
        $modelClass = DBAgentConnectionThreadMessageModel::class;
        $entityManager = EntityManagerFactory::getInstance();
        $roundQuery = $entityManager->createQuery(
            "SELECT threadMessage.agentConnectionThreadId AS threadId, COUNT(DISTINCT threadMessage.conversationMessageIndex) AS roundCount FROM $modelClass threadMessage"
            . ' WHERE threadMessage.agentConnectionThreadId IN (:threadIds) AND threadMessage.marker IN (:turnMarkers) AND threadMessage.conversationMessageIndex IS NOT NULL'
            . ' GROUP BY threadMessage.agentConnectionThreadId'
        );
        $roundQuery->setParameter('threadIds', $threadIds)->setParameter('turnMarkers', AgentConnectionThreadMessage::TURN_MARKERS);
        foreach ($roundQuery->getArrayResult() as $row) {
            $readCounts->getOrAddOfThread((int)$row['threadId'])->roundCount = (int)$row['roundCount'];
        }
        $readAlongQuery = $entityManager->createQuery(
            "SELECT threadMessage.agentConnectionThreadId AS threadId, COUNT(threadMessage.id) AS readAlongCount FROM $modelClass threadMessage"
            . ' WHERE threadMessage.agentConnectionThreadId IN (:threadIds) AND threadMessage.marker = :readSilent GROUP BY threadMessage.agentConnectionThreadId'
        );
        $readAlongQuery->setParameter('threadIds', $threadIds)->setParameter('readSilent', AgentConnectionThreadMessage::MARKER_READ_SILENT);
        foreach ($readAlongQuery->getArrayResult() as $row) {
            $readCounts->getOrAddOfThread((int)$row['threadId'])->readAlongCount = (int)$row['readAlongCount'];
        }
        return $readCounts;
    }

    public function findMessagesOfThread(AgentConnectionThread $agentConnectionThread): AgentConnectionThreadMessages
    {
        /** @var AgentConnectionThreadMessagesService $agentConnectionThreadMessagesService */
        $agentConnectionThreadMessagesService = DDDService::instance()->getService(AgentConnectionThreadMessagesService::class);
        return $agentConnectionThreadMessagesService->findMessagesOfThreads([(int)$agentConnectionThread->id]);
    }

    /**
     * One trace per turn of the conversation: a turn starts at an owner row (role USER without a signal source) and
     * holds the rows up to the next one. The chat messages that became the owner row name its trigger.
     */
    public function buildTurnTraces(AgentConnectionThread $agentConnectionThread, AgentConnectionThreadMessages $agentConnectionThreadMessages): AgentConnectionChatTurnTraces
    {
        $messagesByOwnerIndex = [];
        foreach ($agentConnectionThreadMessages->getElements() as $agentConnectionThreadMessage) {
            if ($agentConnectionThreadMessage->triggersTurn && $agentConnectionThreadMessage->conversationMessageIndex !== null) {
                $messagesByOwnerIndex[(int)$agentConnectionThreadMessage->conversationMessageIndex][] = $agentConnectionThreadMessage;
            }
        }
        $rows = EntityManagerFactory::getInstance()->getConnection()->fetchAllAssociative(
            'SELECT `message`.`id`, `message`.`indexInConversation`, `message`.`role`, `message`.`signalSource`, `message`.`virtualToolName` AS `toolName`, `message`.`aiModelName`, `message`.`created`, '
            . DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('message') . ' AS `cost` FROM `' . DBAIConversationMessageModel::getTableName()
            . '` `message` WHERE `message`.`aiConversationId` = :conversationId ORDER BY `message`.`indexInConversation` ASC LIMIT ' . static::MAXIMUM_TRACE_ROWS,
            ['conversationId' => (int)$agentConnectionThread->aiConversationId]
        );
        $turnNumbersByMessageId = $this->findTurnNumbersByRequestMessageId((int)$agentConnectionThread->aiConversationId);
        $turnTraces = new AgentConnectionChatTurnTraces();
        $currentTrace = null;
        $lastRowTime = null;
        foreach ($rows as $row) {
            $isOwnerRow = $row['role'] === AIConversationMessage::ROLE_USER && ($row['signalSource'] ?? null) === null;
            if ($isOwnerRow) {
                $this->closeTrace($currentTrace, $lastRowTime);
                $currentTrace = $this->openTrace((int)$row['indexInConversation'], new DateTime((string)$row['created']), $messagesByOwnerIndex[(int)$row['indexInConversation']] ?? []);
                $currentTrace->turnNumber = $turnNumbersByMessageId[(int)$row['id']] ?? null;
                $turnTraces->add($currentTrace);
            }
            if ($currentTrace === null) {
                continue;
            }
            $lastRowTime = new DateTime((string)$row['created']);
            $currentTrace->costInUSD += (float)$row['cost'];
            if (is_string($row['aiModelName'] ?? null) && $row['aiModelName'] !== '' && !in_array($row['aiModelName'], $currentTrace->aiModelNames, true)) {
                $currentTrace->aiModelNames[] = $row['aiModelName'];
            }
            if (is_string($row['toolName'] ?? null) && $row['toolName'] !== '') {
                $currentTrace->toolNames[] = $row['toolName'];
            }
        }
        $this->closeTrace($currentTrace, $lastRowTime);
        foreach ($turnTraces->getElements() as $turnTrace) {
            $turnTrace->rightsAccountId = $agentConnectionThread->openedByAccountId;
        }
        return $turnTraces;
    }

    /**
     * Sets the link of each message and of each turn's first message to the message in its workspace (Slack's own link
     * stays where the workspace is not known).
     */
    public function applyWorkspaceLinks(AgentConnection $agentConnection, AgentConnectionThread $agentConnectionThread, AgentConnectionThreadMessages $agentConnectionThreadMessages, AgentConnectionChatTurnTraces $turnTraces): void
    {
        $workspaceUrl = $this->findWorkspaceUrl($agentConnection);
        if ($workspaceUrl === null) {
            return;
        }
        $linksByOwnerIndex = [];
        foreach ($agentConnectionThreadMessages->getElements() as $agentConnectionThreadMessage) {
            $agentConnectionThreadMessage->permalink = $this->findLinkOfMessage($workspaceUrl, $agentConnectionThread, $agentConnectionThreadMessage);
            if ($agentConnectionThreadMessage->triggersTurn && $agentConnectionThreadMessage->conversationMessageIndex !== null) {
                $linksByOwnerIndex[(int)$agentConnectionThreadMessage->conversationMessageIndex] ??= $agentConnectionThreadMessage->permalink;
            }
        }
        foreach ($turnTraces->getElements() as $turnTrace) {
            $turnTrace->permalink = $linksByOwnerIndex[$turnTrace->ownerMessageIndex] ?? $turnTrace->permalink;
        }
    }

    /** @return array<int, int> the number of each round of the agent conversation by the id of its request row */
    protected function findTurnNumbersByRequestMessageId(int $aiConversationId): array
    {
        if ($aiConversationId <= 0) {
            return [];
        }
        /** @var AgentConversationTraceService $agentConversationTraceService */
        $agentConversationTraceService = DDDService::instance()->getService(AgentConversationTraceService::class);
        $conversation = AIConversation::newInstance();
        $conversation->id = $aiConversationId;
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConversationRounds = $agentConversationTraceService->buildRounds($conversation);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $turnNumbersByMessageId = [];
        foreach ($agentConversationRounds->getElements() as $agentConversationRound) {
            if ($agentConversationRound->initiatorMessageId !== null) {
                $turnNumbersByMessageId[(int)$agentConversationRound->initiatorMessageId] = $agentConversationRound->turnNumber;
            }
        }
        return $turnNumbersByMessageId;
    }

    /**
     * How the messages of a chat conversation render in the admin's transcript (the agent chat's renderer, read-only):
     * a person's message with files as its text and the `AttachedFiles` block; the agent's post as the conversation
     * message it was posted from — joined by its index, else (rows written before the index was stored) by the posted
     * text — together with the widget rows of the same turn that were not posted as text (a gallery, a table); an
     * approval card as the `OwnerStepConfirmation` block of its step. A message without a rendering keeps its plain
     * text. System read: the caller has checked that the account may read the connection and the conversation's text.
     */
    public function buildMessageRenderings(
        AgentConnection $agentConnection,
        AgentConnectionThread $agentConnectionThread,
        AgentConnectionThreadMessages $agentConnectionThreadMessages
    ): AgentConnectionChatMessageRenderings {
        $renderings = new AgentConnectionChatMessageRenderings();
        $aiConversationId = (int)($agentConnectionThread->aiConversationId ?? 0);
        $assistantRowsByIndex = $aiConversationId > 0 ? $this->findAssistantTextRowsByIndex($aiConversationId) : [];
        $usedIndexes = [];
        $boundaryIndex = -1;
        /** @var AgentStepConfirmation[] $cardSteps */
        $cardSteps = [];
        // read once: every card row of the transcript joins its step among them
        $newestStepsOfConversation = null;
        foreach ($agentConnectionThreadMessages->getElements() as $agentConnectionThreadMessage) {
            $threadMessageId = (int)($agentConnectionThreadMessage->id ?? 0);
            if ($threadMessageId <= 0) {
                continue;
            }
            $marker = (string)($agentConnectionThreadMessage->marker ?? '');
            if ($marker === AgentConnectionThreadMessage::MARKER_AGENT_POST) {
                $postIndex = $this->findPostedRowIndex($agentConnectionThreadMessage, $assistantRowsByIndex, $usedIndexes, $boundaryIndex);
                if ($postIndex === null) {
                    continue;
                }
                $texts = [];
                foreach ($assistantRowsByIndex as $rowIndex => $assistantRow) {
                    if ($rowIndex > $boundaryIndex && $rowIndex < $postIndex && !isset($usedIndexes[$rowIndex]) && static::isUnpostedWidgetRow($assistantRow)) {
                        $texts[] = (string)$assistantRow->message;
                        $usedIndexes[$rowIndex] = true;
                    }
                }
                $texts[] = AgentConnectionThreadRepliesService::buildPostTextOfMessage($assistantRowsByIndex[$postIndex]);
                $usedIndexes[$postIndex] = true;
                $boundaryIndex = $postIndex;
                $rendering = new AgentConnectionChatMessageRendering();
                $rendering->threadMessageId = $threadMessageId;
                $rendering->role = AgentConnectionChatMessageRendering::ROLE_ASSISTANT;
                $rendering->text = implode("\n\n", $texts);
                $rendering->aiConversationMessageId = isset($assistantRowsByIndex[$postIndex]->id) ? (int)$assistantRowsByIndex[$postIndex]->id : null;
                $rendering->conversationMessageIndex = $postIndex;
                $renderings->add($rendering);
                continue;
            }
            if ($marker === AgentConnectionThreadMessage::MARKER_STEP_CARD) {
                $agentStepConfirmation = null;
                if ($aiConversationId > 0) {
                    $newestStepsOfConversation ??= $this->getStepConfirmationsService()->findNewestStepsOfConversationIgnoringRights($aiConversationId);
                    $agentStepConfirmation = $this->getStepConfirmationsService()->findStepOfChatCard(
                        $aiConversationId,
                        (int)$agentConnection->id,
                        (string)($agentConnectionThreadMessage->externalMessageId ?? ''),
                        $newestStepsOfConversation
                    );
                }
                if ($agentStepConfirmation === null) {
                    continue;
                }
                $rendering = new AgentConnectionChatMessageRendering();
                $rendering->threadMessageId = $threadMessageId;
                $rendering->role = AgentConnectionChatMessageRendering::ROLE_ASSISTANT;
                $rendering->text = OwnerStepConfirmationConversationWidget::forStep((int)$agentStepConfirmation->id, (string)($agentStepConfirmation->contentHash ?? ''))->buildWidgetBlock();
                $rendering->stepConfirmationId = (int)$agentStepConfirmation->id;
                $renderings->add($rendering);
                $cardSteps[] = $agentStepConfirmation;
                continue;
            }
            if ($marker === AgentConnectionThreadMessage::MARKER_STEP_APPROVED || $marker === AgentConnectionThreadMessage::MARKER_STEP_CANCELLED) {
                $answeredStepConfirmationId = $this->findStepIdAnsweredByMessage($agentConnectionThreadMessage, $cardSteps);
                if ($answeredStepConfirmationId === null) {
                    continue;
                }
                $rendering = new AgentConnectionChatMessageRendering();
                $rendering->threadMessageId = $threadMessageId;
                $rendering->role = AgentConnectionChatMessageRendering::ROLE_USER;
                $rendering->text = trim((string)($agentConnectionThreadMessage->text ?? ''));
                $rendering->answersStepConfirmationId = $answeredStepConfirmationId;
                $renderings->add($rendering);
                continue;
            }
            if (($agentConnectionThreadMessage->conversationMessageIndex ?? null) !== null && ($agentConnectionThreadMessage->triggersTurn ?? false)) {
                $boundaryIndex = max($boundaryIndex, (int)$agentConnectionThreadMessage->conversationMessageIndex);
            }
            $filesBlock = AgentConnectionInboundService::buildAttachedFilesBlock($agentConnectionThreadMessage);
            if ($filesBlock === '') {
                continue;
            }
            $rendering = new AgentConnectionChatMessageRendering();
            $rendering->threadMessageId = $threadMessageId;
            $rendering->role = AgentConnectionChatMessageRendering::ROLE_USER;
            $rendering->text = trim((string)($agentConnectionThreadMessage->text ?? '')) . $filesBlock;
            $rendering->conversationMessageIndex = $agentConnectionThreadMessage->conversationMessageIndex ?? null;
            $renderings->add($rendering);
        }
        return $renderings;
    }

    /**
     * The index of the conversation row an agent post was posted from: its stored index, else the first unused
     * assistant text after the boundary whose post text is the posted text (a cut post by its start). Null when none.
     *
     * @param array<int, AIConversationMessage> $assistantRowsByIndex
     * @param array<int, bool> $usedIndexes
     */
    protected function findPostedRowIndex(AgentConnectionThreadMessage $agentPostMessage, array $assistantRowsByIndex, array $usedIndexes, int $boundaryIndex): ?int
    {
        $storedIndex = $agentPostMessage->conversationMessageIndex ?? null;
        if ($storedIndex !== null && isset($assistantRowsByIndex[(int)$storedIndex])) {
            return (int)$storedIndex;
        }
        $postedText = trim((string)($agentPostMessage->text ?? ''));
        if ($postedText === '') {
            return null;
        }
        $cutMark = ' […]';
        $isCut = str_ends_with($postedText, $cutMark);
        $postedStart = $isCut ? mb_substr($postedText, 0, mb_strlen($postedText) - mb_strlen($cutMark)) : $postedText;
        foreach ($assistantRowsByIndex as $rowIndex => $assistantRow) {
            if ($rowIndex <= $boundaryIndex || isset($usedIndexes[$rowIndex])) {
                continue;
            }
            $rowText = AgentConnectionThreadRepliesService::buildPostTextOfMessage($assistantRow);
            if ($rowText === $postedText || ($isCut && str_starts_with($rowText, $postedStart))) {
                return $rowIndex;
            }
        }
        return null;
    }

    /**
     * How a card step was answered in the chat conversation: `BUTTON` or `TEXT` of the chat answer that matches the
     * step ({@see self::findStepIdAnsweredByMessage()}); null when the chat holds no such answer (the step was answered
     * elsewhere, in the agent's own chat or by mail).
     */
    public function findAnswerWayOfStep(AgentConnectionThread $agentConnectionThread, AgentStepConfirmation $agentStepConfirmation): ?string
    {
        foreach ($this->findMessagesOfThread($agentConnectionThread)->getElements() as $agentConnectionThreadMessage) {
            $marker = (string)($agentConnectionThreadMessage->marker ?? '');
            if ($marker !== AgentConnectionThreadMessage::MARKER_STEP_APPROVED && $marker !== AgentConnectionThreadMessage::MARKER_STEP_CANCELLED) {
                continue;
            }
            if ($this->findStepIdAnsweredByMessage($agentConnectionThreadMessage, [$agentStepConfirmation]) === (int)$agentStepConfirmation->id) {
                return (string)($agentConnectionThreadMessage->decidedBy ?? '') ?: null;
            }
        }
        return null;
    }

    /**
     * The step a chat answer (`STEP_APPROVED` / `STEP_CANCELLED`) answered: the step the row names
     * (`stepConfirmationId`, written with the answer). A row recorded before the column existed names none; for it the
     * step is read from the stored steps of the cards posted before it: the step the answer's author answered (its
     * stored `answeredByAccountId`) closest to the answer's time, within {@see self::ANSWER_MATCH_SECONDS}. Null when
     * neither names a step.
     *
     * @param AgentStepConfirmation[] $cardSteps
     */
    protected function findStepIdAnsweredByMessage(AgentConnectionThreadMessage $answerMessage, array $cardSteps): ?int
    {
        $storedStepConfirmationId = $answerMessage->stepConfirmationId ?? null;
        if ($storedStepConfirmationId !== null) {
            return (int)$storedStepConfirmationId;
        }
        $matchedStep = $this->findStepAnsweredByStoredAnswer($answerMessage, $cardSteps);
        return isset($matchedStep->id) ? (int)$matchedStep->id : null;
    }

    /**
     * The fallback of {@see self::findStepIdAnsweredByMessage()} for an answer row without its step: the card step the
     * row's author answered closest to the row's time (the step's stored answer, never the order of the rows).
     *
     * @param AgentStepConfirmation[] $cardSteps
     */
    protected function findStepAnsweredByStoredAnswer(AgentConnectionThreadMessage $answerMessage, array $cardSteps): ?AgentStepConfirmation
    {
        $authorAccountId = $answerMessage->authorAccountId ?? null;
        $postedAt = $answerMessage->postedAt ?? null;
        if ($authorAccountId === null || !$postedAt instanceof \DateTimeInterface) {
            return null;
        }
        $bestStep = null;
        $bestDistance = null;
        foreach ($cardSteps as $cardStep) {
            $answeredAt = $cardStep->answeredAt ?? null;
            if (($cardStep->answeredByAccountId ?? null) !== (int)$authorAccountId || !$answeredAt instanceof \DateTimeInterface) {
                continue;
            }
            $distance = abs($answeredAt->getTimestamp() - $postedAt->getTimestamp());
            if ($distance <= static::ANSWER_MATCH_SECONDS && ($bestDistance === null || $distance < $bestDistance)) {
                $bestStep = $cardStep;
                $bestDistance = $distance;
            }
        }
        return $bestStep;
    }

    /** A row of the agent that carries a widget block and is no approval of a step (the card row renders that one) */
    protected static function isUnpostedWidgetRow(AIConversationMessage $assistantRow): bool
    {
        foreach ($assistantRow->buildWidgetBlocks()->getElements() as $widgetBlock) {
            if ($widgetBlock->getWidgetTypeWithoutLegacySuffix() !== OwnerStepConfirmationConversationWidget::WIDGET_TYPE) {
                return true;
            }
        }
        return false;
    }

    /**
     * The assistant's text rows of a conversation by their index, oldest first (the newest
     * {@see self::MAXIMUM_TRACE_ROWS} rows), truncated rows left out.
     *
     * @return array<int, AIConversationMessage>
     */
    protected function findAssistantTextRowsByIndex(int $aiConversationId): array
    {
        /** @var AIConversationMessagesService $aIConversationMessagesService */
        $aIConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        $conversation = AIConversation::newInstance();
        $conversation->id = $aiConversationId;
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $messages = $aIConversationMessagesService->findNewestMessages($conversation, static::MAXIMUM_TRACE_ROWS);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $assistantRowsByIndex = [];
        foreach ($messages->getElements() as $message) {
            if (!$message->isAssistantText() || ($message->truncatedAt ?? null) !== null || !isset($message->indexInConversation)) {
                continue;
            }
            $assistantRowsByIndex[(int)$message->indexInConversation] = $message;
        }
        ksort($assistantRowsByIndex);
        return $assistantRowsByIndex;
    }

    protected function getStepConfirmationsService(): AgentStepConfirmationsService
    {
        /** @var AgentStepConfirmationsService $agentStepConfirmationsService */
        $agentStepConfirmationsService = DDDService::instance()->getService(AgentStepConfirmationsService::class);
        return $agentStepConfirmationsService;
    }

    /** @param AgentConnectionThreadMessage[] $triggerMessages */
    protected function openTrace(int $ownerMessageIndex, DateTime $startedAt, array $triggerMessages): AgentConnectionChatTurnTrace
    {
        $turnTrace = new AgentConnectionChatTurnTrace();
        $turnTrace->ownerMessageIndex = $ownerMessageIndex;
        $turnTrace->startedAt = $startedAt;
        $turnTrace->messageCount = count($triggerMessages);
        $firstTrigger = $triggerMessages[0] ?? null;
        // a turn the owner started in the application itself has no chat message
        $turnTrace->trigger = $firstTrigger?->marker ?? 'APPLICATION';
        $turnTrace->decidedBy = $firstTrigger?->decidedBy ?? '';
        $turnTrace->addressedProbability = $firstTrigger?->addressedProbability;
        $turnTrace->permalink = $firstTrigger?->permalink;
        return $turnTrace;
    }

    protected function closeTrace(?AgentConnectionChatTurnTrace $turnTrace, ?DateTime $lastRowTime): void
    {
        if ($turnTrace === null) {
            return;
        }
        $turnTrace->costInUSD = round($turnTrace->costInUSD, 6);
        if ($lastRowTime !== null && $turnTrace->startedAt !== null) {
            $turnTrace->durationSeconds = max(0, $lastRowTime->getTimestamp() - $turnTrace->startedAt->getTimestamp());
        }
    }

    protected function buildSummary(AgentConnectionThread $agentConnectionThread, ?AgentConnectionAddress $agentConnectionAddress): AgentConnectionChatConversationSummary
    {
        /** @var AgentConnectionInboundService $agentConnectionInboundService */
        $agentConnectionInboundService = DDDService::instance()->getService(AgentConnectionInboundService::class);
        $summary = new AgentConnectionChatConversationSummary();
        $summary->agentConnectionThreadId = (int)$agentConnectionThread->id;
        $summary->aiConversationId = (int)$agentConnectionThread->aiConversationId;
        $summary->channelId = (string)$agentConnectionThread->externalChannelId;
        $summary->channelLabel = $agentConnectionInboundService->buildChannelLabel($agentConnectionAddress, $summary->channelId);
        $summary->externalThreadId = $agentConnectionThread->externalThreadId ?? null;
        $summary->scope = $agentConnectionThread->getEffectiveScope();
        $summary->state = static::findState($agentConnectionThread, $agentConnectionAddress);
        $summary->accountId = $agentConnectionThread->openedByAccountId;
        $summary->agentSpaceId = $agentConnectionThread->agentSpaceId ?? null;
        $summary->openedAt = $agentConnectionThread->getCreatedTime();
        $summary->lastInboundAt = $agentConnectionThread->lastInboundAt ?? null;
        $summary->lastAgentActivityAt = $agentConnectionThread->lastAgentActivityAt ?? null;
        $summary->endedAt = $agentConnectionThread->endedAt ?? null;
        $summary->messagesRead = (int)($agentConnectionThread->messagesRead ?? 0);
        $summary->answersPosted = (int)($agentConnectionThread->answersPosted ?? 0);
        $summary->filesTaken = (int)($agentConnectionThread->filesTaken ?? 0);
        $summary->corrections = (int)($agentConnectionThread->corrections ?? 0);
        return $summary;
    }

    /** RUNNING, ENDED, or LASTING for a running conversation of an ALWAYS channel (no cooldown ends it) */
    public static function findState(AgentConnectionThread $agentConnectionThread, ?AgentConnectionAddress $agentConnectionAddress): string
    {
        if ($agentConnectionThread->isEnded()) {
            return AgentConnectionChatConversationFilter::STATE_ENDED;
        }
        if ($agentConnectionThread->getEffectiveScope() !== AgentConnectionThread::SCOPE_DIRECT
            && $agentConnectionAddress?->getEffectiveBehaviour() === AgentConnectionAddress::BEHAVIOUR_ALWAYS) {
            return AgentConnectionChatConversationFilter::STATE_LASTING;
        }
        return AgentConnectionChatConversationFilter::STATE_RUNNING;
    }

    /** @return array<string, AgentConnectionAddress> */
    protected function findAddressesByChannel(AgentConnection $agentConnection): array
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        $addressesByChannel = [];
        foreach ($agentConnectionsService->findAddressesOfConnection($agentConnection)->getElements() as $agentConnectionAddress) {
            $addressesByChannel[(string)$agentConnectionAddress->externalAddress] = $agentConnectionAddress;
        }
        return $addressesByChannel;
    }

    /** @param array<string, AgentConnectionAddress> $addressesByChannel */
    protected function findThreads(AgentConnection $agentConnection, AgentConnectionChatConversationFilter $filter, array $addressesByChannel): AgentConnectionThreads
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreads::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id);
            if ($filter->channelId !== null && $filter->channelId !== '') {
                $queryBuilder->andWhere("$alias.externalChannelId = :channelId")->setParameter('channelId', $filter->channelId);
            }
            if ($filter->externalThreadId !== null && $filter->externalThreadId !== '') {
                $queryBuilder->andWhere("$alias.externalThreadId = :externalThreadId")->setParameter('externalThreadId', $filter->externalThreadId);
            }
            if ($filter->scope === AgentConnectionThread::SCOPE_DIRECT) {
                $queryBuilder->andWhere("$alias.readByOwnerOnly = :readByOwnerOnly")->setParameter('readByOwnerOnly', true);
            } elseif ($filter->scope !== null && $filter->scope !== '') {
                $queryBuilder->andWhere("$alias.scope = :scope AND $alias.readByOwnerOnly = :readByOwnerOnly")->setParameter('scope', $filter->scope)->setParameter('readByOwnerOnly', false);
            }
            if ($filter->state === AgentConnectionChatConversationFilter::STATE_ENDED) {
                $queryBuilder->andWhere("$alias.endedAt IS NOT NULL");
            } elseif ($filter->state !== null && $filter->state !== '') {
                $queryBuilder->andWhere("$alias.endedAt IS NULL");
            }
            if ($filter->accountId !== null) {
                $queryBuilder->andWhere("$alias.openedByAccountId = :accountId")->setParameter('accountId', $filter->accountId);
            }
            if ($filter->from !== null) {
                $queryBuilder->andWhere("$alias.lastInboundAt >= :from")->setParameter('from', $filter->from);
            }
            if ($filter->to !== null) {
                $queryBuilder->andWhere("$alias.created <= :to")->setParameter('to', $filter->to);
            }
            $queryBuilder->orderBy("$alias.lastInboundAt", 'DESC')->addOrderBy("$alias.id", 'DESC')->setMaxResults(max(1, min(500, $filter->limit)));
            return $repository->find($queryBuilder, false) ?? AgentConnectionThreads::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Cost and newest model per conversation.
     *
     * @param int[] $conversationIds
     * @return array<int, array{costInUSD: float, aiModelName: ?string}>
     */
    protected function findConversationFigures(array $conversationIds): array
    {
        $conversationIds = array_values(array_unique(array_filter($conversationIds)));
        if ($conversationIds === []) {
            return [];
        }
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $tableName = DBAIConversationMessageModel::getTableName();
        $figures = [];
        foreach ($connection->fetchAllAssociative(
            'SELECT `message`.`aiConversationId` AS `conversationId`, SUM(' . DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('message') . ') AS `cost`,'
            . ' MAX(`message`.`indexInConversation`) AS `newestIndex` FROM `' . $tableName . '` `message` WHERE `message`.`aiConversationId` IN (?) GROUP BY `message`.`aiConversationId`',
            [$conversationIds],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $figures[(int)$row['conversationId']] = ['costInUSD' => (float)$row['cost'], 'aiModelName' => null];
        }
        foreach ($connection->fetchAllAssociative(
            'SELECT `message`.`aiConversationId` AS `conversationId`, `message`.`aiModelName` FROM `' . $tableName . '` `message`'
            . ' WHERE `message`.`id` IN (SELECT MAX(`newest`.`id`) FROM `' . $tableName . '` `newest` WHERE `newest`.`aiConversationId` IN (?) AND `newest`.`aiModelName` IS NOT NULL GROUP BY `newest`.`aiConversationId`)',
            [$conversationIds],
            [ArrayParameterType::INTEGER]
        ) as $row) {
            $figures[(int)$row['conversationId']]['aiModelName'] = $row['aiModelName'];
            $figures[(int)$row['conversationId']]['costInUSD'] ??= 0.0;
        }
        return $figures;
    }

    /** @return array<int, string> the author name of each row's newest message with an author */
    protected function findNewestAuthorNames(AgentConnectionThreads $agentConnectionThreads): array
    {
        $authorNames = [];
        foreach ($this->findMessageFieldOfEachThread($agentConnectionThreads, 'authorName', 'MAX', 'pickedMessage.authorAccountId IS NOT NULL') as $threadId => $authorName) {
            $authorNames[$threadId] = (string)$authorName;
        }
        return $authorNames;
    }

    /** @return array<int, string> per row the text of its opening message (the first one with an author), capped */
    protected function findOpeningTexts(AgentConnectionThreads $agentConnectionThreads): array
    {
        $openingTexts = [];
        foreach ($this->findMessageFieldOfEachThread($agentConnectionThreads, 'text', 'MIN', 'pickedMessage.authorExternalUserId IS NOT NULL AND pickedMessage.text IS NOT NULL') as $threadId => $openingText) {
            $text = trim(preg_replace('/\s+/u', ' ', (string)$openingText) ?? '');
            if ($text === '') {
                continue;
            }
            $openingTexts[$threadId] = mb_strlen($text) > AgentConnectionChatConversationSummary::TITLE_MAXIMUM_LENGTH
                ? rtrim(mb_substr($text, 0, AgentConnectionChatConversationSummary::TITLE_MAXIMUM_LENGTH - 1)) . '…'
                : $text;
        }
        return $openingTexts;
    }

    /**
     * One field of one message per row: the message with the highest (`MAX`) or lowest (`MIN`) id among the row's
     * messages that match `$condition` (DQL over the alias `pickedMessage`, both engines)
     *
     * @return array<int, mixed> row id => the field's value
     */
    protected function findMessageFieldOfEachThread(AgentConnectionThreads $agentConnectionThreads, string $fieldName, string $pickFunction, string $condition): array
    {
        $threadIds = [];
        foreach ($agentConnectionThreads->getElements() as $agentConnectionThread) {
            $threadIds[] = (int)$agentConnectionThread->id;
        }
        if ($threadIds === []) {
            return [];
        }
        $modelClass = DBAgentConnectionThreadMessageModel::class;
        $fieldQuery = EntityManagerFactory::getInstance()->createQuery(
            "SELECT threadMessage.agentConnectionThreadId AS threadId, threadMessage.$fieldName AS fieldValue FROM $modelClass threadMessage"
            . " WHERE threadMessage.id IN (SELECT $pickFunction(pickedMessage.id) FROM $modelClass pickedMessage"
            . " WHERE pickedMessage.agentConnectionThreadId IN (:threadIds) AND $condition GROUP BY pickedMessage.agentConnectionThreadId)"
        );
        $fieldQuery->setParameter('threadIds', $threadIds);
        $fieldValues = [];
        foreach ($fieldQuery->getArrayResult() as $row) {
            $fieldValues[(int)$row['threadId']] = $row['fieldValue'];
        }
        return $fieldValues;
    }

}
