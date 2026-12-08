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
use DDD\Domain\AI\Entities\Connections\Chat\AgentConnectionChatConversationSummary;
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
 * The admin's view of the chat conversations of a connection (plan 06, Admin): the list with filters and head numbers,
 * the conversations of one channel, and one conversation with its messages (marker per message) and a trace per turn.
 * System reads: the caller has checked that the account may read the connection.
 */
class AgentConnectionChatConversationsService extends Service
{
    /** @var int The most conversation rows one turn trace reads */
    public const int MAXIMUM_TRACE_ROWS = 2000;

    public function findConversations(AgentConnection $agentConnection, AgentConnectionChatConversationFilter $filter): AgentConnectionChatConversationSummaries
    {
        $addressesByChannel = $this->findAddressesByChannel($agentConnection);
        $agentConnectionThreads = $this->findThreads($agentConnection, $filter, $addressesByChannel);
        $summaries = new AgentConnectionChatConversationSummaries();
        $conversationFigures = $this->findConversationFigures(array_map(static fn(AgentConnectionThread $agentConnectionThread): int => (int)$agentConnectionThread->aiConversationId, $agentConnectionThreads->getElements()));
        $authorNames = $this->findNewestAuthorNames($agentConnectionThreads);
        $titles = $this->findOpeningTexts($agentConnectionThreads);
        foreach ($agentConnectionThreads->getElements() as $agentConnectionThread) {
            $summary = $this->buildSummary($agentConnectionThread, $addressesByChannel[(string)$agentConnectionThread->externalChannelId] ?? null);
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
        return $summary;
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
            'SELECT `message`.`indexInConversation`, `message`.`role`, `message`.`signalSource`, `message`.`virtualToolName` AS `toolName`, `message`.`aiModelName`, `message`.`created`, '
            . DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('message') . ' AS `cost` FROM `' . DBAIConversationMessageModel::getTableName()
            . '` `message` WHERE `message`.`aiConversationId` = :conversationId ORDER BY `message`.`indexInConversation` ASC LIMIT ' . static::MAXIMUM_TRACE_ROWS,
            ['conversationId' => (int)$agentConnectionThread->aiConversationId]
        );
        $turnTraces = new AgentConnectionChatTurnTraces();
        $currentTrace = null;
        $lastRowTime = null;
        foreach ($rows as $row) {
            $isOwnerRow = $row['role'] === AIConversationMessage::ROLE_USER && ($row['signalSource'] ?? null) === null;
            if ($isOwnerRow) {
                $this->closeTrace($currentTrace, $lastRowTime);
                $currentTrace = $this->openTrace((int)$row['indexInConversation'], new DateTime((string)$row['created']), $messagesByOwnerIndex[(int)$row['indexInConversation']] ?? []);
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
