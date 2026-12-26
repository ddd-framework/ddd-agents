<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Conversations\Trace;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreads;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceChatPlace;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadModel;
use DDD\Domain\AI\Services\Connections\AgentConnectionChatSchemaService;
use DDD\Domain\AI\Services\Connections\AgentConnectionInboundService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceTaskPlanItem;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectRunsPage;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFilesQuery;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationFilesPage;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationBatches;
use DDD\Domain\AI\Entities\Conversations\Agent\AIConversationDelegationResumeCondition;
use DDD\Domain\AI\Entities\Conversations\Agent\Tools\DelegateTool;
use DDD\Domain\AI\Entities\Conversations\AIConversation;
use DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJobs;
use DDD\Domain\AI\Services\Conversations\BackgroundJobs\AgentBackgroundJobsService;
use DDD\Domain\AI\Entities\Conversations\Agent\TaskPlan;
use DDD\Domain\AI\Services\Conversations\RunReports\AIConversationRunReportService;
use DDD\Domain\AI\Entities\Conversations\AIConversationRunState;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChange;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessages;
use DDD\Domain\AI\Entities\Conversations\Messages\Delegation\DelegationSubAgentRun;
use DDD\Domain\AI\Entities\Conversations\Messages\RequestSnapshot;
use DDD\Domain\AI\Entities\Conversations\CostSummaries\AIConversationCostRows;
use DDD\Domain\AI\Entities\Conversations\FileChanges\AIConversationFileChanges;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectConversationHeader;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectDelegationBatch;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectWaitingWindows;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectSegmentCounts;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectSandboxChronicleEntries;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectTouchedMounts;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceCompactions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceFileChanges;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceSubAgents;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectDelegationTree;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectedConversation;
use DDD\Domain\AI\Entities\Conversations\ControlPanel\AgentConversationPopulation;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectedConversations;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectFilters;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectMetric;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectMetrics;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectSandboxChronicle;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectSandboxChronicleEntry;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectSegmentCount;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectSqlStatement;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectTouchedFile;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectTouchedMount;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectWaitingWindow;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentMessageContextComposition;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentMessageSentPayload;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceCompaction;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceFileChange;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceMessage;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTraceOptions;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentTurnTraces;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use DDD\Domain\AI\Entities\Conversations\TurnEvents\AIConversationTurnEvent;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversationModel;
use DDD\Domain\AI\Repo\DB\Conversations\DBAIConversations;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessage;
use DDD\Domain\AI\Repo\DB\Conversations\Messages\DBAIConversationMessageModel;
use DDD\Domain\AI\Repo\DB\Conversations\TurnEvents\DBAIConversationTurnEventModel;
use DDD\Domain\AI\Services\Conversations\Agent\AIConversationModelCallsService;
use DDD\Domain\AI\Services\Conversations\AIConversationDelegationBatchesService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Domain\AI\Services\Conversations\AIConversationMessagesService;
use DDD\Domain\AI\Services\Conversations\AgentActivityLinesService;
use DDD\Domain\AI\Entities\Conversations\Agent\Activity\AgentReaderActivity;
use DDD\Domain\AI\Services\Conversations\FileChanges\AIConversationFileChangesService;
use DDD\Domain\Base\Repo\DB\Dialect\Json\JsonPath;
use DDD\Domain\Base\Repo\DB\Dialect\SqlDialect;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\InternalErrorException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\ORM\Exception\ORMException;
use Psr\Cache\InvalidArgumentException;
use ReflectionException;
use Throwable;

/**
 * The reads of the inspection of agent conversations: the list with the figures of each conversation's tree, the
 * metrics of a period, the header of one conversation, its delegation view, its sandbox chronicle, the context
 * composition and the sent payload of one message.
 *
 * AUTHORIZATION IS THE CALLER'S. The list and the metrics read with plain SQL and know no rights: the caller passes
 * the scope it may read in the filters ({@see AgentInspectFilters::$agentSpaceIds}, `$accountIds`). The reads of one
 * conversation take `$liftRights`: with it the read runs with the entity rights lifted and restores them in a
 * `finally`; a controller sets it only after its own gate has passed.
 *
 * WHOSE CONVERSATIONS. The list and the metrics leave out evaluation runs unless the filters ask for them
 * ({@see AgentInspectFilters::$includesEvalRuns}) and are narrowed to one environment when the filters name it
 * ({@see AgentInspectFilters::$environment}; the inspection endpoints name the environment of the process). Both are
 * read on the root of a conversation's tree.
 */
class AgentConversationInspectService extends Service
{
    /** @var int Conversations of one list page at most */
    public const int MAX_LIST_LIMIT = 200;

    /** @var int Conversations of one list page when the caller names none */
    public const int DEFAULT_LIST_LIMIT = 50;

    /** @var int Characters of a search term that are used */
    public const int SEARCH_TERM_MAX_CHARS = 200;

    // ---- the list ----

    /**
     * One page of the inspected conversations, last activity first, each with the figures of its tree read in ONE
     * aggregate for the whole page.
     *
     * @param AgentInspectFilters $filters the filters, already narrowed to what the caller may read
     * @param int $limit
     * @param int $offset
     * @return AgentInspectedConversations
     * @throws DBALException
     */
    public function findInspectedConversations(AgentInspectFilters $filters, int $limit = self::DEFAULT_LIST_LIMIT, int $offset = 0): AgentInspectedConversations
    {
        $limit = max(1, min($limit, self::MAX_LIST_LIMIT));
        $offset = max(0, $offset);
        $agentInspectedConversations = new AgentInspectedConversations();
        $agentInspectedConversations->limit = $limit;
        $agentInspectedConversations->offset = $offset;

        $connection = EntityManagerFactory::getInstance()->getConnection();
        $sqlDialect = EntityManagerFactory::getDialect();
        $listStatement = $this->buildInspectedConversationsStatement($filters, $limit + 1, $offset, $sqlDialect);
        $conversationRows = $connection->fetchAllAssociative($listStatement->sql, $listStatement->parameters, $listStatement->parameterTypes);
        $agentInspectedConversations->hasMore = count($conversationRows) > $limit;
        $conversationRows = array_slice($conversationRows, 0, $limit);
        if ($conversationRows === []) {
            return $agentInspectedConversations;
        }

        /** @var AgentInspectedConversation[] $agentInspectedConversationById */
        $agentInspectedConversationById = [];
        foreach ($conversationRows as $conversationRow) {
            $agentInspectedConversation = new AgentInspectedConversation();
            $agentInspectedConversation->aiConversationId = (int)$conversationRow['id'];
            $agentInspectedConversation->rootConversationId = $conversationRow['rootConversationId'] !== null ? (int)$conversationRow['rootConversationId'] : null;
            $agentInspectedConversation->accountId = $conversationRow['accountId'] !== null ? (int)$conversationRow['accountId'] : null;
            $agentInspectedConversation->agentSpaceId = $conversationRow['agentSpaceId'] !== null ? (int)$conversationRow['agentSpaceId'] : null;
            $agentInspectedConversation->title = $conversationRow['title'] !== null ? (string)$conversationRow['title'] : null;
            $agentInspectedConversation->purposeName = $conversationRow['purposeName'] !== null ? (string)$conversationRow['purposeName'] : null;
            $agentInspectedConversation->runState = $conversationRow['runState'] !== null ? (string)$conversationRow['runState'] : null;
            $agentInspectedConversation->initiatorType = $conversationRow['initiatorType'] !== null ? (string)$conversationRow['initiatorType'] : null;
            $agentInspectedConversation->isSubAgentConversation = $conversationRow['delegatedFromMessageId'] !== null;
            $agentInspectedConversation->scheduleId = $conversationRow['scheduleId'] !== null ? (int)$conversationRow['scheduleId'] : null;
            $agentInspectedConversation->created = $this->parseDatabaseDateTime($conversationRow['created']);
            $agentInspectedConversation->lastActivityAt = $this->parseDatabaseDateTime($conversationRow['lastActivityAt']);
            $agentInspectedConversation->runHeartbeatAt = $this->parseDatabaseDateTime($conversationRow['runHeartbeatAt']);
            $agentInspectedConversationById[$agentInspectedConversation->aiConversationId] = $agentInspectedConversation;
            $agentInspectedConversations->add($agentInspectedConversation);
        }

        $aggregateStatement = $this->buildInspectedConversationsAggregateStatement(array_keys($agentInspectedConversationById), $filters->listsSubAgentConversations(), $sqlDialect);
        foreach ($connection->fetchAllAssociative($aggregateStatement->sql, $aggregateStatement->parameters, $aggregateStatement->parameterTypes) as $aggregateRow) {
            $agentInspectedConversation = $agentInspectedConversationById[(int)$aggregateRow['listedConversationId']] ?? null;
            if ($agentInspectedConversation === null) {
                continue;
            }
            $agentInspectedConversation->overheadCostsInUSD = round((float)$aggregateRow['overheadCostsInUSD'], 6);
            $agentInspectedConversation->costInUSD = round((float)$aggregateRow['messageCostInUSD'] + (float)$aggregateRow['overheadCostsInUSD'], 6);
            $agentInspectedConversation->inputTokens = (int)$aggregateRow['inputTokens'];
            $agentInspectedConversation->outputTokens = (int)$aggregateRow['outputTokens'];
            $agentInspectedConversation->cachedInputTokens = (int)$aggregateRow['cachedInputTokens'];
            $agentInspectedConversation->turnCount = (int)$aggregateRow['turnCount'];
            $agentInspectedConversation->messageCount = (int)$aggregateRow['messageCount'];
            $agentInspectedConversation->failedRowCount = (int)$aggregateRow['failedRowCount'];
            $agentInspectedConversation->lastMessageAt = $this->parseDatabaseDateTime($aggregateRow['lastMessageAt']);
            $agentInspectedConversation->modelNames = $this->splitDistinctNames($aggregateRow['modelNames'] !== null ? (string)$aggregateRow['modelNames'] : null);
            $agentInspectedConversation->modelLabels = array_map(
                fn(string $modelName): string => $this->getTraceService()->describeModelNameInWords($modelName) ?? $modelName,
                $agentInspectedConversation->modelNames
            );
            $agentInspectedConversation->subAgentCount = (int)$aggregateRow['subAgentCount'];
        }

        $textExcerptsStatement = $this->buildInspectedConversationsTextExcerptsStatement(array_keys($agentInspectedConversationById));
        foreach ($connection->fetchAllAssociative($textExcerptsStatement->sql, $textExcerptsStatement->parameters, $textExcerptsStatement->parameterTypes) as $textExcerptsRow) {
            $agentInspectedConversation = $agentInspectedConversationById[(int)$textExcerptsRow['listedConversationId']] ?? null;
            if ($agentInspectedConversation === null) {
                continue;
            }
            $agentInspectedConversation->firstOwnerTextExcerpt = $this->buildListTextExcerpt($textExcerptsRow['firstOwnerText'] !== null ? (string)$textExcerptsRow['firstOwnerText'] : null);
            $agentInspectedConversation->lastAnswerTextExcerpt = $this->buildListTextExcerpt($textExcerptsRow['lastAnswerText'] !== null ? (string)$textExcerptsRow['lastAnswerText'] : null);
        }
        $this->applyChatPlaces($agentInspectedConversationById);
        return $agentInspectedConversations;
    }

    /**
     * `EXISTS (…)` over the Slack conversations of the listed conversation (with {@see AgentInspectFilters::$chatChannelId}
     * of that channel only); null where the chat tables are not there (before their DDL, or AgentConnections off).
     */
    protected function buildChatThreadExistsSql(string $alias, AgentInspectFilters $filters, AgentInspectSqlStatement $statement): ?string
    {
        if (!$this->isChatConnectionAvailable()) {
            return null;
        }
        $threadsTable = DBAgentConnectionThreadModel::getTableName();
        $connectionsTable = DBAgentConnectionModel::getTableName();
        $channelSql = $filters->origin === AgentInspectFilters::ORIGIN_SLACK && $filters->chatChannelId !== null && $filters->chatChannelId !== ''
            ? ' AND `chatThread`.`externalChannelId` = ' . $statement->bind('chatChannelId', $filters->chatChannelId)
            : '';
        return "EXISTS (SELECT 1 FROM `{$threadsTable}` `chatThread` JOIN `{$connectionsTable}` `chatConnection` ON `chatConnection`.`id` = `chatThread`.`agentConnectionId`"
            . " WHERE `chatThread`.`aiConversationId` = `{$alias}`.`id` AND `chatConnection`.`provider` = " . $statement->bind('chatProvider', AgentConnection::PROVIDER_SLACK) . $channelSql . ')';
    }

    /**
     * Sets where each listed conversation runs in a Slack channel (one read of the threads of the page); nothing where
     * the chat tables are not there.
     *
     * @param array<int, AgentInspectedConversation> $agentInspectedConversationById
     */
    protected function applyChatPlaces(array $agentInspectedConversationById): void
    {
        if ($agentInspectedConversationById === [] || !$this->isChatConnectionAvailable()) {
            return;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreads::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId IN (:aiConversationIds)")->setParameter('aiConversationIds', array_keys($agentInspectedConversationById))
                ->orderBy("$alias.id", 'ASC');
            $agentConnectionThreads = $repository->find($queryBuilder, false) ?? AgentConnectionThreads::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        /** @var AgentConnectionInboundService $agentConnectionInboundService */
        $agentConnectionInboundService = DDDService::instance()->getService(AgentConnectionInboundService::class);
        $connectionsById = [];
        foreach ($agentConnectionThreads->getElements() as $agentConnectionThread) {
            $agentInspectedConversation = $agentInspectedConversationById[(int)$agentConnectionThread->aiConversationId] ?? null;
            if ($agentInspectedConversation === null || $agentInspectedConversation->chatPlace !== null) {
                continue;
            }
            $agentConnectionId = (int)$agentConnectionThread->agentConnectionId;
            $connectionsById[$agentConnectionId] ??= $agentConnectionsService->findIgnoringRights($agentConnectionId);
            $agentConnection = $connectionsById[$agentConnectionId];
            if ($agentConnection === null) {
                continue;
            }
            $agentTraceChatPlace = new AgentTraceChatPlace();
            $agentTraceChatPlace->agentConnectionId = $agentConnectionId;
            $agentTraceChatPlace->agentConnectionThreadId = (int)$agentConnectionThread->id;
            $agentTraceChatPlace->provider = $agentConnection->provider ?? null;
            $agentTraceChatPlace->channelId = (string)$agentConnectionThread->externalChannelId;
            $agentTraceChatPlace->scope = $agentConnectionThread->getEffectiveScope();
            $agentTraceChatPlace->place = $agentTraceChatPlace->scope === AgentConnectionThread::SCOPE_DIRECT
                ? null
                : $agentConnectionInboundService->buildChannelLabel($agentConnectionInboundService->findAddressOfChannel($agentConnection, $agentTraceChatPlace->channelId), $agentTraceChatPlace->channelId);
            $agentInspectedConversation->chatPlace = $agentTraceChatPlace;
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

    /**
     * The statement of the text excerpts of a list page: per listed conversation the start of its first text of the
     * user role and of its newest text of the assistant, truncated rows left out. ONE statement for the whole page;
     * each of the two texts is found by walking the conversation's rows in the order of their position — forwards for
     * the first, backwards for the newest — and stopping at the first match, which the unique index on
     * (conversation, position) serves on both database engines; a planner that prefers the index on the conversation
     * alone sorts the rows of that one conversation instead, never more. No condition reads a text, and only the start
     * of the one text found is returned ({@see AgentInspectedConversation::TEXT_EXCERPT_SOURCE_CHARS} characters). Pure.
     *
     * @param int[] $conversationIds the conversations of the page
     * @return AgentInspectSqlStatement
     */
    public function buildInspectedConversationsTextExcerptsStatement(array $conversationIds): AgentInspectSqlStatement
    {
        $statement = new AgentInspectSqlStatement();
        $conversationsTable = DBAIConversationModel::getTableName();
        $conversationIds = array_values(array_unique(array_map('intval', $conversationIds)));
        $statement->sql = 'SELECT `c`.`id` AS `listedConversationId`,'
            . ' (' . $this->buildTextStartOfRoleSql(AIConversationMessage::ROLE_USER, 'ASC', $statement) . ') AS `firstOwnerText`,'
            . ' (' . $this->buildTextStartOfRoleSql(AIConversationMessage::ROLE_ASSISTANT, 'DESC', $statement) . ') AS `lastAnswerText`'
            . " FROM `{$conversationsTable}` `c`"
            . ' WHERE `c`.`id` IN (' . $statement->bind('excerptConversationIds', $conversationIds, ArrayParameterType::INTEGER) . ')'
            // no excerpt of a private conversation (its texts are stored encoded)
            . ' AND NOT (' . DBAIConversations::buildIsContentPrivatePredicate('c') . ')';
        return $statement;
    }

    /**
     * The scalar subquery of {@see buildInspectedConversationsTextExcerptsStatement()}: the start of the first text of
     * a role in the order of the positions of the conversation `c`. Pure.
     *
     * @param string $role the role of the text ({@see AIConversationMessage::ROLE_USER}, {@see AIConversationMessage::ROLE_ASSISTANT})
     * @param string $positionOrder `ASC` for the first text, `DESC` for the newest
     * @param AgentInspectSqlStatement $statement
     * @return string
     */
    protected function buildTextStartOfRoleSql(string $role, string $positionOrder, AgentInspectSqlStatement $statement): string
    {
        $messagesTable = DBAIConversationMessageModel::getTableName();
        return 'SELECT LEFT(`m`.`message`, ' . AgentInspectedConversation::TEXT_EXCERPT_SOURCE_CHARS . ") FROM `{$messagesTable}` `m`"
            . ' WHERE `m`.`aiConversationId` = `c`.`id` AND `m`.`truncatedAt` IS NULL'
            . ' AND `m`.`messageType` = ' . $statement->bind('excerptMessageText', AIConversationMessage::MESSAGE_TEXT)
            . ' AND `m`.`role` = ' . $statement->bind('excerptRole', $role)
            // only the null test: comparing the text itself would read every text of the conversation
            . ' AND `m`.`message` IS NOT NULL'
            . ' ORDER BY `m`.`indexInConversation` ' . ($positionOrder === 'DESC' ? 'DESC' : 'ASC') . ' LIMIT 1';
    }

    /**
     * The excerpt of a list row from the start of a stored text: widget blocks cut out (also one the read cut in the
     * middle), the status-line marker of the model removed, white space collapsed, credentials shortened, at most
     * {@see AgentInspectedConversation::TEXT_EXCERPT_CHARS} characters. Null for no text and for a start that holds
     * nothing but widget blocks. Pure.
     *
     * @param string|null $textStart the start of the stored text
     * @return string|null
     */
    public function buildListTextExcerpt(?string $textStart): ?string
    {
        if ($textStart === null || trim($textStart) === '') {
            return null;
        }
        $text = WidgetBlocks::fromMarkdown($textStart)->buildMarkdownWithoutBlocks();
        // a block the read cut in the middle has no closing fence: everything from its opening fence on is the block
        $text = (string)preg_replace('/```[a-zA-Z0-9_+-]*\s*\{.*$/s', '', $text);
        $text = AIConversationMessage::stripPreCallMessageMarker($text);
        $text = RequestSnapshot::shortenSecretsInText(trim((string)preg_replace('/\s+/u', ' ', $text)));
        if ($text === '') {
            return null;
        }
        return mb_strlen($text) > AgentInspectedConversation::TEXT_EXCERPT_CHARS
            ? mb_substr($text, 0, AgentInspectedConversation::TEXT_EXCERPT_CHARS) . '…'
            : $text;
    }

    /**
     * The statement of one list page: the conversations the filters select in the order they name
     * ({@see AgentInspectFilters::$sortOrder}; last activity first by default, the id breaks ties). Pure.
     *
     * @param AgentInspectFilters $filters
     * @param int $limit
     * @param int $offset
     * @param SqlDialect $sqlDialect
     * @return AgentInspectSqlStatement
     */
    public function buildInspectedConversationsStatement(AgentInspectFilters $filters, int $limit, int $offset, SqlDialect $sqlDialect): AgentInspectSqlStatement
    {
        $statement = new AgentInspectSqlStatement();
        $conversationsTable = DBAIConversationModel::getTableName();
        $conditionsSql = $this->buildConversationConditionsSql($filters, $statement, $sqlDialect, 'c');
        $statement->sql = 'SELECT `c`.`id`, `c`.`rootConversationId`, `c`.`accountId`, `c`.`agentSpaceId`,'
            . ' ' . $sqlDialect->jsonFieldText('`c`.`summary`', 'title') . ' AS `title`,'
            . ' `c`.`purposeName`, `c`.`runState`, `c`.`initiatorType`, `c`.`delegatedFromMessageId`, `c`.`scheduleId`, `c`.`created`,'
            . ' COALESCE(`c`.`lastInboundMessageAt`, `c`.`created`) AS `lastActivityAt`, `c`.`runHeartbeatAt`'
            . " FROM `{$conversationsTable}` `c`"
            . ' WHERE ' . $conditionsSql
            . ' ORDER BY ' . $this->buildListOrderSql($filters, $statement, 'c')
            . ' LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset);
        return $statement;
    }

    /**
     * The ORDER BY of a list page for the filters' sort order; the id breaks ties so pages never overlap. Pure.
     *
     * @param AgentInspectFilters $filters
     * @param AgentInspectSqlStatement $statement the statement the values are bound on
     * @param string $alias the alias of the conversation table
     * @return string
     */
    protected function buildListOrderSql(AgentInspectFilters $filters, AgentInspectSqlStatement $statement, string $alias): string
    {
        return match ($filters->sortOrder) {
            AgentInspectFilters::SORT_CREATED => "`{$alias}`.`created` DESC, `{$alias}`.`id` DESC",
            AgentInspectFilters::SORT_COST => $this->buildTreeCostSql($alias, $statement) . " DESC, `{$alias}`.`id` DESC",
            default => "COALESCE(`{$alias}`.`lastInboundMessageAt`, `{$alias}`.`created`) DESC, `{$alias}`.`id` DESC",
        };
    }

    /**
     * What the tree of a conversation cost in its messages (the conversation, its sub-agents, its supervisor
     * conversation; truncated rows and overhead left out), as one scalar subquery. Pure.
     *
     * @param string $alias the alias of the conversation table
     * @param AgentInspectSqlStatement $statement
     * @return string
     */
    protected function buildTreeCostSql(string $alias, AgentInspectSqlStatement $statement): string
    {
        $conversationsTable = DBAIConversationModel::getTableName();
        $messagesTable = DBAIConversationMessageModel::getTableName();
        return '(SELECT COALESCE(SUM(' . DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('cm') . "), 0) FROM `{$messagesTable}` `cm`"
            . " WHERE `cm`.`truncatedAt` IS NULL AND `cm`.`aiConversationId` IN (SELECT `ct`.`id` FROM `{$conversationsTable}` `ct`"
            . " WHERE `ct`.`id` = `{$alias}`.`id` OR `ct`.`rootConversationId` = `{$alias}`.`id` OR `ct`.`supervisedConversationId` = `{$alias}`.`id`))";
    }

    /**
     * How many conversations each segment lists under the filters' other conditions (the filters' own segment and
     * order are ignored). One COUNT per segment; a segment's count is what its list would page through.
     *
     * @param AgentInspectFilters $filters the filters, already narrowed to what the caller may read
     * @return AgentInspectSegmentCounts in the order of {@see AgentInspectFilters::SEGMENTS}
     * @throws DBALException
     */
    public function countInspectedConversationsBySegment(AgentInspectFilters $filters): AgentInspectSegmentCounts
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $sqlDialect = EntityManagerFactory::getDialect();
        $segmentCounts = new AgentInspectSegmentCounts();
        foreach (AgentInspectFilters::SEGMENTS as $segment) {
            $countStatement = $this->buildSegmentCountStatement($filters, $segment, $sqlDialect);
            $conversationCount = (int)$connection->fetchOne($countStatement->sql, $countStatement->parameters, $countStatement->parameterTypes);
            $agentInspectSegmentCount = AgentInspectSegmentCount::of($segment, $conversationCount);
            $segmentCounts->add($agentInspectSegmentCount);
        }
        return $segmentCounts;
    }

    /**
     * The COUNT of one segment under the filters' other conditions. Pure.
     *
     * @param AgentInspectFilters $filters
     * @param string $segment one of the AgentInspectFilters::SEGMENT_* constants
     * @param SqlDialect $sqlDialect
     * @return AgentInspectSqlStatement
     */
    public function buildSegmentCountStatement(AgentInspectFilters $filters, string $segment, SqlDialect $sqlDialect): AgentInspectSqlStatement
    {
        $segmentFilters = clone $filters;
        $segmentFilters->segment = $segment;
        $statement = new AgentInspectSqlStatement();
        $conversationsTable = DBAIConversationModel::getTableName();
        $statement->sql = "SELECT COUNT(*) FROM `{$conversationsTable}` `c` WHERE " . $this->buildConversationConditionsSql($segmentFilters, $statement, $sqlDialect, 'c');
        return $statement;
    }

    /**
     * The ONE aggregate of a list page: per listed conversation the cost, the overhead, the tokens, the rows, the
     * failed rows, the newest row, the models and the sub-agents of its tree (the conversation, its sub-agents and its
     * supervisor conversation), and its own turns. The rows are summed per conversation first, so the overhead of a
     * conversation is counted once. For a page of sub-agent conversations the figures are those of each conversation
     * alone. Pure.
     *
     * @param int[] $conversationIds the conversations of the page
     * @param bool $forSubAgentConversations
     * @param SqlDialect $sqlDialect
     * @return AgentInspectSqlStatement
     */
    public function buildInspectedConversationsAggregateStatement(array $conversationIds, bool $forSubAgentConversations, SqlDialect $sqlDialect): AgentInspectSqlStatement
    {
        $statement = new AgentInspectSqlStatement();
        $conversationsTable = DBAIConversationModel::getTableName();
        $messagesTable = DBAIConversationMessageModel::getTableName();
        $conversationIds = array_values(array_unique(array_map('intval', $conversationIds)));
        $listedKeySql = $forSubAgentConversations ? '`c`.`id`' : 'COALESCE(`c`.`rootConversationId`, `c`.`supervisedConversationId`, `c`.`id`)';
        $statement->sql = 'SELECT ' . $listedKeySql . ' AS `listedConversationId`,'
            . ' COALESCE(SUM(`t`.`costInUSD`), 0) AS `messageCostInUSD`,'
            . ' COALESCE(SUM(`c`.`overheadCostsInUSD`), 0) AS `overheadCostsInUSD`,'
            . ' COALESCE(SUM(`t`.`inputTokens`), 0) AS `inputTokens`,'
            . ' COALESCE(SUM(`t`.`outputTokens`), 0) AS `outputTokens`,'
            . ' COALESCE(SUM(`t`.`cachedInputTokens`), 0) AS `cachedInputTokens`,'
            . ' COALESCE(SUM(`t`.`messageCount`), 0) AS `messageCount`,'
            . ' COALESCE(SUM(`t`.`failedRowCount`), 0) AS `failedRowCount`,'
            . ' COALESCE(SUM(CASE WHEN `c`.`id` = ' . $listedKeySql . ' THEN `t`.`ownerTextCount` ELSE 0 END), 0) AS `turnCount`,'
            . ' MAX(`t`.`lastMessageAt`) AS `lastMessageAt`,'
            . ' ' . $sqlDialect->stringAggDistinct('`t`.`modelNames`', ', ') . ' AS `modelNames`,'
            . ' COALESCE(SUM(CASE WHEN `c`.`delegatedFromMessageId` IS NOT NULL AND `c`.`id` <> ' . $listedKeySql . ' THEN 1 ELSE 0 END), 0) AS `subAgentCount`'
            . " FROM `{$conversationsTable}` `c`"
            . ' LEFT JOIN ('
            . 'SELECT `m`.`aiConversationId`,'
            . ' SUM(' . DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('m') . ') AS `costInUSD`,'
            . ' SUM(COALESCE(`m`.`inputTokens`, 0)) AS `inputTokens`,'
            . ' SUM(COALESCE(`m`.`outputTokens`, 0)) AS `outputTokens`,'
            . ' SUM(COALESCE(`m`.`cachedInputTokens`, 0)) AS `cachedInputTokens`,'
            . ' COUNT(`m`.`id`) AS `messageCount`,'
            . ' SUM(CASE WHEN ' . $this->buildFailedRowConditionSql('m', $statement) . ' THEN 1 ELSE 0 END) AS `failedRowCount`,'
            . ' SUM(CASE WHEN `m`.`role` = ' . $statement->bind('roleUser', AIConversationMessage::ROLE_USER)
            . ' AND `m`.`messageType` = ' . $statement->bind('messageText', AIConversationMessage::MESSAGE_TEXT)
            . ' AND (`m`.`authorType` = ' . $statement->bind('authorUser', AIConversationMessage::AUTHOR_USER) . ' OR `m`.`authorType` IS NULL)'
            . ' THEN 1 ELSE 0 END) AS `ownerTextCount`,'
            . ' MAX(`m`.`created`) AS `lastMessageAt`,'
            . ' ' . $sqlDialect->stringAggDistinct('`m`.`aiModelName`', ', ') . ' AS `modelNames`'
            . " FROM `{$messagesTable}` `m`"
            . ' WHERE `m`.`truncatedAt` IS NULL AND `m`.`aiConversationId` IN ('
            . "SELECT `tc`.`id` FROM `{$conversationsTable}` `tc` WHERE " . $this->buildTreeMembershipSql('tc', $conversationIds, $forSubAgentConversations, $statement) . ')'
            . ' GROUP BY `m`.`aiConversationId`'
            . ') `t` ON `t`.`aiConversationId` = `c`.`id`'
            . ' WHERE ' . $this->buildTreeMembershipSql('c', $conversationIds, $forSubAgentConversations, $statement)
            . ' GROUP BY ' . $listedKeySql;
        return $statement;
    }

    /**
     * Whether a conversation row belongs to the tree of one of the listed conversations: the conversation itself, a
     * sub-agent below it, its supervisor conversation; for sub-agent conversations the conversation itself only.
     *
     * @param string $alias
     * @param int[] $conversationIds
     * @param bool $forSubAgentConversations
     * @param AgentInspectSqlStatement $statement
     * @return string
     */
    protected function buildTreeMembershipSql(string $alias, array $conversationIds, bool $forSubAgentConversations, AgentInspectSqlStatement $statement): string
    {
        $ownIdsPlaceholder = $statement->bind('conversationIds', $conversationIds, ArrayParameterType::INTEGER);
        if ($forSubAgentConversations) {
            return "`{$alias}`.`id` IN ({$ownIdsPlaceholder})";
        }
        return "(`{$alias}`.`id` IN ({$ownIdsPlaceholder})"
            . " OR `{$alias}`.`rootConversationId` IN (" . $statement->bind('conversationIds', $conversationIds, ArrayParameterType::INTEGER) . ')'
            . " OR `{$alias}`.`supervisedConversationId` IN (" . $statement->bind('conversationIds', $conversationIds, ArrayParameterType::INTEGER) . '))';
    }

    /**
     * Whether a message row counts as a failure: an error row, or a tool call that failed.
     *
     * @param string $alias
     * @param AgentInspectSqlStatement $statement
     * @return string
     */
    protected function buildFailedRowConditionSql(string $alias, AgentInspectSqlStatement $statement): string
    {
        return "(`{$alias}`.`messageType` = " . $statement->bind('messageError', AIConversationMessage::MESSAGE_ERROR)
            . " OR (`{$alias}`.`messageType` = " . $statement->bind('messageToolCall', AIConversationMessage::MESSAGE_TOOL_CALL)
            . " AND `{$alias}`.`status` = " . $statement->bind('statusFailed', AIConversationMessage::STATUS_FAILED) . '))';
    }

    /**
     * Whether a conversation has a problem: its run failed, or one of its rows counts as a failure.
     *
     * @param string $alias
     * @param AgentInspectSqlStatement $statement
     * @return string
     */
    protected function buildProblemConditionSql(string $alias, AgentInspectSqlStatement $statement): string
    {
        $messagesTable = DBAIConversationMessageModel::getTableName();
        return "(`{$alias}`.`runState` = " . $statement->bind('runFailed', AIConversationRunState::FAILED)
            . " OR EXISTS (SELECT 1 FROM `{$messagesTable}` `pm` WHERE `pm`.`aiConversationId` = `{$alias}`.`id` AND `pm`.`truncatedAt` IS NULL AND "
            . $this->buildFailedRowConditionSql('pm', $statement) . '))';
    }

    /**
     * The conditions of the filters on a conversation row, joined by AND. Root conversations only (no sub-agent, no
     * supervisor conversation) unless the filters ask for the conversations of sub-agents. Pure.
     *
     * @param AgentInspectFilters $filters
     * @param AgentInspectSqlStatement $statement the statement the values are bound on
     * @param SqlDialect $sqlDialect
     * @param string $alias the alias of the conversation table
     * @return string
     */
    public function buildConversationConditionsSql(AgentInspectFilters $filters, AgentInspectSqlStatement $statement, SqlDialect $sqlDialect, string $alias = 'c'): string
    {
        $conversationsTable = DBAIConversationModel::getTableName();
        $messagesTable = DBAIConversationMessageModel::getTableName();
        $lastActivitySql = "COALESCE(`{$alias}`.`lastInboundMessageAt`, `{$alias}`.`created`)";
        $conditions = [];
        $conditions[] = $filters->listsSubAgentConversations()
            ? "`{$alias}`.`delegatedFromMessageId` IS NOT NULL"
            : "`{$alias}`.`delegatedFromMessageId` IS NULL AND `{$alias}`.`supervisedConversationId` IS NULL";
        // a private conversation is never inspected (a delegated child inherits the mark)
        $conditions[] = 'NOT (' . DBAIConversations::buildIsContentPrivatePredicate($alias) . ')';
        $agentConversationPopulation = AgentConversationPopulation::of($filters->environment, $filters->includesEvalRuns);
        if ($agentConversationPopulation->isRestricted()) {
            // the marks of the population are read on the root of the tree: a sub-agent's conversation carries none
            $conditions[] = $filters->listsSubAgentConversations()
                ? "EXISTS (SELECT 1 FROM `{$conversationsTable}` `populationRoot` WHERE `populationRoot`.`id` = COALESCE(`{$alias}`.`rootConversationId`, `{$alias}`.`id`)"
                    . ' AND ' . $agentConversationPopulation->buildConversationConditionSql('populationRoot') . ')'
                : $agentConversationPopulation->buildConversationConditionSql($alias);
            $statement->parameters += $agentConversationPopulation->getSqlParameters();
        }

        if ($filters->activeFrom !== null) {
            $conditions[] = "{$lastActivitySql} >= " . $statement->bind('activeFrom', $filters->activeFrom->format('Y-m-d H:i:s'));
        }
        if ($filters->activeUntil !== null) {
            $conditions[] = "{$lastActivitySql} < " . $statement->bind('activeUntil', $filters->activeUntil->format('Y-m-d H:i:s'));
        }
        if ($filters->accountIds !== null) {
            $accountIds = array_values(array_unique(array_map('intval', $filters->accountIds)));
            $conditions[] = $accountIds === [] ? '1 = 0' : "`{$alias}`.`accountId` IN (" . $statement->bind('accountIds', $accountIds, ArrayParameterType::INTEGER) . ')';
        }
        if ($filters->agentSpaceIds !== null) {
            $agentSpaceIds = array_values(array_unique(array_map('intval', $filters->agentSpaceIds)));
            $spaceConditions = [];
            if ($agentSpaceIds !== []) {
                $spaceConditions[] = "`{$alias}`.`agentSpaceId` IN (" . $statement->bind('agentSpaceIds', $agentSpaceIds, ArrayParameterType::INTEGER) . ')';
            }
            if ($filters->includesAccountLevelConversations) {
                $spaceConditions[] = "`{$alias}`.`agentSpaceId` IS NULL";
            }
            $conditions[] = $spaceConditions === [] ? '1 = 0' : '(' . implode(' OR ', $spaceConditions) . ')';
        }
        if ($filters->purposeName !== null && $filters->purposeName !== '') {
            $conditions[] = "`{$alias}`.`purposeName` = " . $statement->bind('purposeName', $filters->purposeName);
        }
        if ($filters->runStates !== null && $filters->runStates !== []) {
            $conditions[] = "`{$alias}`.`runState` IN (" . $statement->bind('runStates', array_values(array_map('strval', $filters->runStates)), ArrayParameterType::STRING) . ')';
        }
        $chatThreadSql = $this->buildChatThreadExistsSql($alias, $filters, $statement);
        if ($filters->origin === AgentInspectFilters::ORIGIN_OWNER) {
            $conditions[] = "`{$alias}`.`initiatorType` IS NULL" . ($chatThreadSql !== null ? " AND NOT {$chatThreadSql}" : '');
        } elseif ($filters->origin === AgentInspectFilters::ORIGIN_SLACK) {
            $conditions[] = $chatThreadSql ?? '1 = 0';
        } elseif ($filters->origin !== null && $filters->origin !== '' && $filters->origin !== AgentInspectFilters::ORIGIN_DELEGATION) {
            $conditions[] = "`{$alias}`.`initiatorType` = " . $statement->bind('initiatorType', $filters->origin);
        }
        if ($filters->modelName !== null && $filters->modelName !== '') {
            $conditions[] = "EXISTS (SELECT 1 FROM `{$messagesTable}` `fm` WHERE `fm`.`aiConversationId` = `{$alias}`.`id` AND `fm`.`aiModelName` = "
                . $statement->bind('modelName', $filters->modelName) . ')';
        }
        if ($filters->toolName !== null && $filters->toolName !== '') {
            $conditions[] = "EXISTS (SELECT 1 FROM `{$messagesTable}` `ft` WHERE `ft`.`aiConversationId` = `{$alias}`.`id` AND `ft`.`virtualToolName` = "
                . $statement->bind('toolName', $filters->toolName) . ')';
        }
        if ($filters->loadedSkillName !== null && $filters->loadedSkillName !== '') {
            // the stored set names each skill as a quoted JSON string, in the full and in the short key form
            $conditions[] = "EXISTS (SELECT 1 FROM `{$messagesTable}` `fs` WHERE `fs`.`aiConversationId` = `{$alias}`.`id` AND `fs`.`loadedCapabilities` LIKE "
                . $statement->bind('loadedSkillName', '%"' . addcslashes($filters->loadedSkillName, '%_\\') . '"%') . ')';
        }
        if ($filters->minimumCostInUSD !== null && $filters->minimumCostInUSD > 0) {
            $conditions[] = $this->buildTreeCostSql($alias, $statement) . ' >= ' . $statement->bind('minimumCostInUSD', $filters->minimumCostInUSD);
        }
        $searchTerm = $filters->searchTerm !== null ? trim(mb_substr($filters->searchTerm, 0, self::SEARCH_TERM_MAX_CHARS)) : '';
        if ($searchTerm !== '') {
            $searchConditions = [];
            foreach (['title', 'text', 'outcome'] as $summaryKey) {
                $searchConditions[] = 'LOWER(' . $sqlDialect->jsonFieldText("`{$alias}`.`summary`", $summaryKey) . ') LIKE '
                    . $statement->bind('searchTerm', '%' . addcslashes(mb_strtolower($searchTerm), '%_\\') . '%');
            }
            if (ctype_digit($searchTerm) && strlen($searchTerm) <= 18) {
                $searchConditions[] = "`{$alias}`.`id` = " . $statement->bind('searchId', (int)$searchTerm);
            }
            $conditions[] = '(' . implode(' OR ', $searchConditions) . ')';
        }
        switch ($filters->segment) {
            case AgentInspectFilters::SEGMENT_RUNNING:
                $conditions[] = "`{$alias}`.`runState` IN (" . $statement->bind('liveRunStates', AIConversationRunState::NON_TERMINAL, ArrayParameterType::STRING) . ')';
                break;
            case AgentInspectFilters::SEGMENT_AWAITING_OWNER:
                // at rest, and a write held for the owner's consent since the owner last wrote
                $conditions[] = "`{$alias}`.`runState` = " . $statement->bind('runIdle', AIConversationRunState::IDLE)
                    . " AND EXISTS (SELECT 1 FROM `{$messagesTable}` `hm` WHERE `hm`.`aiConversationId` = `{$alias}`.`id` AND `hm`.`truncatedAt` IS NULL"
                    . ' AND `hm`.`messageType` = ' . $statement->bind('messageToolCall', AIConversationMessage::MESSAGE_TOOL_CALL)
                    . " AND `hm`.`created` >= {$lastActivitySql}"
                    . ' AND ' . $sqlDialect->jsonBool('`hm`.`toolCall`', JsonPath::fromKeys('wasHeldForOwnerConsent')) . ')';
                break;
            case AgentInspectFilters::SEGMENT_WITH_PROBLEMS:
                $conditions[] = $this->buildProblemConditionSql($alias, $statement);
                break;
            case AgentInspectFilters::SEGMENT_SCHEDULED:
                $conditions[] = "(`{$alias}`.`initiatorType` = " . $statement->bind('initiatorSchedule', AIConversation::INITIATOR_TYPE_SCHEDULE)
                    . " OR `{$alias}`.`scheduleId` IS NOT NULL)";
                break;
            default:
                break;
        }
        return implode(' AND ', $conditions);
    }

    // ---- the metrics ----

    /**
     * The metrics of the period of the filters and of the period of equal length right before: conversations, cost,
     * cost per conversation, conversations with errors, cache-hit share, median answer time. Four statements per
     * period.
     *
     * @param AgentInspectFilters $filters the filters with the period, already narrowed to what the caller may read
     * @return AgentInspectMetrics
     * @throws DBALException
     */
    public function buildInspectMetrics(AgentInspectFilters $filters): AgentInspectMetrics
    {
        $agentInspectMetrics = new AgentInspectMetrics();
        $agentInspectMetrics->activeFrom = $filters->activeFrom;
        $agentInspectMetrics->activeUntil = $filters->activeUntil;
        $currentFigures = $this->findMetricFiguresOfPeriod($filters);
        $previousFilters = $filters->buildFiltersOfPreviousPeriod();
        $previousFigures = [];
        if ($previousFilters !== null) {
            $agentInspectMetrics->previousActiveFrom = $previousFilters->activeFrom;
            $agentInspectMetrics->previousActiveUntil = $previousFilters->activeUntil;
            $previousFigures = $this->findMetricFiguresOfPeriod($previousFilters);
        }
        $agentInspectMetrics->conversationCount = AgentInspectMetric::of($currentFigures['conversationCount'] ?? null, $previousFigures['conversationCount'] ?? null);
        $agentInspectMetrics->costInUSD = AgentInspectMetric::of($currentFigures['costInUSD'] ?? null, $previousFigures['costInUSD'] ?? null);
        $agentInspectMetrics->averageCostInUSD = AgentInspectMetric::of($currentFigures['averageCostInUSD'] ?? null, $previousFigures['averageCostInUSD'] ?? null);
        $agentInspectMetrics->conversationWithErrorsCount = AgentInspectMetric::of($currentFigures['conversationWithErrorsCount'] ?? null, $previousFigures['conversationWithErrorsCount'] ?? null);
        $agentInspectMetrics->cacheHitPercent = AgentInspectMetric::of($currentFigures['cacheHitPercent'] ?? null, $previousFigures['cacheHitPercent'] ?? null);
        $agentInspectMetrics->medianAnswerSeconds = AgentInspectMetric::of($currentFigures['medianAnswerSeconds'] ?? null, $previousFigures['medianAnswerSeconds'] ?? null);
        return $agentInspectMetrics;
    }

    /**
     * The figures of one period, by the name of the metric.
     *
     * @param AgentInspectFilters $filters
     * @return array<string, float|null>
     * @throws DBALException
     */
    protected function findMetricFiguresOfPeriod(AgentInspectFilters $filters): array
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $sqlDialect = EntityManagerFactory::getDialect();

        $conversationsStatement = $this->buildMetricsConversationsStatement($filters, $sqlDialect);
        $conversationsRow = $connection->fetchAssociative($conversationsStatement->sql, $conversationsStatement->parameters, $conversationsStatement->parameterTypes) ?: [];
        $overheadStatement = $this->buildMetricsOverheadStatement($filters, $sqlDialect);
        $overheadCostsInUSD = (float)$connection->fetchOne($overheadStatement->sql, $overheadStatement->parameters, $overheadStatement->parameterTypes);
        $messagesStatement = $this->buildMetricsMessagesStatement($filters, $sqlDialect);
        $messagesRow = $connection->fetchAssociative($messagesStatement->sql, $messagesStatement->parameters, $messagesStatement->parameterTypes) ?: [];

        $conversationCount = (int)($conversationsRow['conversationCount'] ?? 0);
        $costInUSD = round((float)($messagesRow['costInUSD'] ?? 0) + $overheadCostsInUSD, 6);
        $inputTokens = (int)($messagesRow['inputTokens'] ?? 0);
        return [
            'conversationCount' => (float)$conversationCount,
            'costInUSD' => $costInUSD,
            'averageCostInUSD' => $conversationCount > 0 ? round($costInUSD / $conversationCount, 6) : null,
            'conversationWithErrorsCount' => (float)($conversationsRow['conversationWithErrorsCount'] ?? 0),
            'cacheHitPercent' => $inputTokens > 0 ? round(100 * (int)($messagesRow['cachedInputTokens'] ?? 0) / $inputTokens, 1) : null,
            'medianAnswerSeconds' => $this->findMedianAnswerSeconds($filters, $sqlDialect),
        ];
    }

    /**
     * Conversations of the filters and how many of them have a problem. Pure.
     *
     * @param AgentInspectFilters $filters
     * @param SqlDialect $sqlDialect
     * @return AgentInspectSqlStatement
     */
    public function buildMetricsConversationsStatement(AgentInspectFilters $filters, SqlDialect $sqlDialect): AgentInspectSqlStatement
    {
        $statement = new AgentInspectSqlStatement();
        $conversationsTable = DBAIConversationModel::getTableName();
        $problemSql = $this->buildProblemConditionSql('c', $statement);
        $statement->sql = 'SELECT COUNT(*) AS `conversationCount`,'
            . ' COALESCE(SUM(CASE WHEN ' . $problemSql . ' THEN 1 ELSE 0 END), 0) AS `conversationWithErrorsCount`'
            . " FROM `{$conversationsTable}` `c` WHERE " . $this->buildConversationConditionsSql($filters, $statement, $sqlDialect, 'c');
        return $statement;
    }

    /**
     * The overhead costs of the trees of the conversations of the filters. Pure.
     *
     * @param AgentInspectFilters $filters
     * @param SqlDialect $sqlDialect
     * @return AgentInspectSqlStatement
     */
    public function buildMetricsOverheadStatement(AgentInspectFilters $filters, SqlDialect $sqlDialect): AgentInspectSqlStatement
    {
        $statement = new AgentInspectSqlStatement();
        $conversationsTable = DBAIConversationModel::getTableName();
        $statement->sql = 'SELECT COALESCE(SUM(`tc`.`overheadCostsInUSD`), 0) AS `overheadCostsInUSD`'
            . " FROM `{$conversationsTable}` `tc`"
            . " JOIN `{$conversationsTable}` `c` ON `c`.`id` = " . $this->buildTreeRootOfSql('tc', $filters)
            . ' WHERE ' . $this->buildConversationConditionsSql($filters, $statement, $sqlDialect, 'c');
        return $statement;
    }

    /**
     * The cost and the tokens of the rows of the trees of the conversations of the filters. Pure.
     *
     * @param AgentInspectFilters $filters
     * @param SqlDialect $sqlDialect
     * @return AgentInspectSqlStatement
     */
    public function buildMetricsMessagesStatement(AgentInspectFilters $filters, SqlDialect $sqlDialect): AgentInspectSqlStatement
    {
        $statement = new AgentInspectSqlStatement();
        $conversationsTable = DBAIConversationModel::getTableName();
        $messagesTable = DBAIConversationMessageModel::getTableName();
        $statement->sql = 'SELECT COALESCE(SUM(' . DBAIConversationMessage::buildCostInUSDIncludingToolCallExecutionSql('m') . '), 0) AS `costInUSD`,'
            . ' COALESCE(SUM(`m`.`inputTokens`), 0) AS `inputTokens`,'
            . ' COALESCE(SUM(`m`.`cachedInputTokens`), 0) AS `cachedInputTokens`'
            . " FROM `{$conversationsTable}` `tc`"
            . " JOIN `{$conversationsTable}` `c` ON `c`.`id` = " . $this->buildTreeRootOfSql('tc', $filters)
            . " JOIN `{$messagesTable}` `m` ON `m`.`aiConversationId` = `tc`.`id` AND `m`.`truncatedAt` IS NULL"
            . ' WHERE ' . $this->buildConversationConditionsSql($filters, $statement, $sqlDialect, 'c');
        return $statement;
    }

    /**
     * The id of the listed conversation a tree member belongs to: the root of its tree, or itself when the filters
     * list the conversations of sub-agents.
     *
     * @param string $alias
     * @param AgentInspectFilters $filters
     * @return string
     */
    protected function buildTreeRootOfSql(string $alias, AgentInspectFilters $filters): string
    {
        return $filters->listsSubAgentConversations()
            ? "`{$alias}`.`id`"
            : "COALESCE(`{$alias}`.`rootConversationId`, `{$alias}`.`supervisedConversationId`, `{$alias}`.`id`)";
    }

    /**
     * The median time from an owner's message to its answer in the period of the filters, in seconds: the middle
     * value of the recorded durations of the turns that ended answered. Null without such a turn.
     *
     * @param AgentInspectFilters $filters
     * @param SqlDialect $sqlDialect
     * @return float|null
     * @throws DBALException
     */
    protected function findMedianAnswerSeconds(AgentInspectFilters $filters, SqlDialect $sqlDialect): ?float
    {
        $connection = EntityManagerFactory::getInstance()->getConnection();
        $countStatement = $this->buildAnswerTimesStatement($filters, $sqlDialect, 'COUNT(*)', '');
        $answeredTurnCount = (int)$connection->fetchOne($countStatement->sql, $countStatement->parameters, $countStatement->parameterTypes);
        if ($answeredTurnCount === 0) {
            return null;
        }
        $medianStatement = $this->buildAnswerTimesStatement(
            $filters,
            $sqlDialect,
            '`e`.`elapsedMs`',
            ' ORDER BY `e`.`elapsedMs` ASC, `e`.`id` ASC LIMIT 1 OFFSET ' . intdiv($answeredTurnCount - 1, 2)
        );
        $medianElapsedMs = $connection->fetchOne($medianStatement->sql, $medianStatement->parameters, $medianStatement->parameterTypes);
        return $medianElapsedMs !== false && $medianElapsedMs !== null ? round((int)$medianElapsedMs / 1000, 1) : null;
    }

    /**
     * A statement over the answered turn ends of the conversations of the filters, recorded in their period. Pure.
     *
     * @param AgentInspectFilters $filters
     * @param SqlDialect $sqlDialect
     * @param string $selectSql what is selected
     * @param string $tailSql the order and the limit
     * @return AgentInspectSqlStatement
     */
    public function buildAnswerTimesStatement(AgentInspectFilters $filters, SqlDialect $sqlDialect, string $selectSql, string $tailSql): AgentInspectSqlStatement
    {
        $statement = new AgentInspectSqlStatement();
        $conversationsTable = DBAIConversationModel::getTableName();
        $turnEventsTable = DBAIConversationTurnEventModel::getTableName();
        $sql = "SELECT {$selectSql} FROM `{$turnEventsTable}` `e`"
            . " JOIN `{$conversationsTable}` `c` ON `c`.`id` = `e`.`aiConversationId`"
            . ' WHERE `e`.`kind` = ' . $statement->bind('kindTurnEnd', AIConversationTurnEvent::KIND_TURN_END)
            . ' AND `e`.`elapsedMs` IS NOT NULL'
            . ' AND ' . $sqlDialect->jsonFieldText('`e`.`payload`', 'outcome') . ' = ' . $statement->bind('outcomeAnswered', AIConversationTurnEvent::OUTCOME_ANSWERED);
        if ($filters->activeFrom !== null) {
            $sql .= ' AND `e`.`created` >= ' . $statement->bind('eventsFrom', $filters->activeFrom->format('Y-m-d H:i:s'));
        }
        if ($filters->activeUntil !== null) {
            $sql .= ' AND `e`.`created` < ' . $statement->bind('eventsUntil', $filters->activeUntil->format('Y-m-d H:i:s'));
        }
        $statement->sql = $sql . ' AND ' . $this->buildConversationConditionsSql($filters, $statement, $sqlDialect, 'c') . $tailSql;
        return $statement;
    }

    // ---- one conversation ----

    /**
     * The conversation of an id for an inspection, or null. With `$liftRights` the read ignores the entity rights:
     * the caller's own gate has decided.
     *
     * @param int $aiConversationId
     * @param bool $liftRights
     * @return AIConversation|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findConversation(int $aiConversationId, bool $liftRights): ?AIConversation
    {
        /** @var AIConversationsService $conversationsService */
        $conversationsService = DDDService::instance()->getService(AIConversationsService::class);
        $this->beginRead($liftRights);
        try {
            return $conversationsService->find($aiConversationId);
        } finally {
            $this->endRead($liftRights);
        }
    }

    /**
     * The turn trace of a conversation ({@see AgentConversationTraceService::buildTurnTraces()}).
     *
     * @param AIConversation $conversation
     * @param AgentTraceOptions $options
     * @param bool $liftRights
     * @return AgentTurnTraces
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws ReflectionException
     */
    public function buildTurnTraces(AIConversation $conversation, AgentTraceOptions $options, bool $liftRights): AgentTurnTraces
    {
        $this->beginRead($liftRights);
        try {
            return $this->getTraceService()->buildTurnTraces($conversation, $options);
        } finally {
            $this->endRead($liftRights);
        }
    }

    /**
     * The header of one conversation: identity, model and settings, the cost and the tokens of its tree, the state of
     * its run, its task plan and how full its context is. Loads the messages and the compaction nodes of the
     * conversation onto the object it is given.
     *
     * @param AIConversation $conversation
     * @param bool $liftRights
     * @return AgentInspectConversationHeader
     * @throws BadRequestException
     * @throws DBALException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function buildConversationHeader(AIConversation $conversation, bool $liftRights): AgentInspectConversationHeader
    {
        $this->beginRead($liftRights);
        try {
            $this->loadMessagesAndCompactionNodes($conversation);
            /** @var AIConversationsService $conversationsService */
            $conversationsService = DDDService::instance()->getService(AIConversationsService::class);
            $treeCostRows = isset($conversation->id) ? $conversationsService->findConversationTreeCostRows($conversation->getTreeRootConversationId()) : new AIConversationCostRows();
            $compactionThreshold = $conversation->buildCompactionThresholdBreakdown();
        } finally {
            $this->endRead($liftRights);
        }

        $agentInspectConversationHeader = new AgentInspectConversationHeader();
        $agentInspectConversationHeader->aiConversationId = (int)($conversation->id ?? 0);
        $agentInspectConversationHeader->rootConversationId = $conversation->rootConversationId ?? null;
        $agentInspectConversationHeader->delegatedFromMessageId = $conversation->delegatedFromMessageId ?? null;
        $agentInspectConversationHeader->accountId = $conversation->accountId ?? null;
        $agentInspectConversationHeader->agentSpaceId = $conversation->agentSpaceId ?? null;
        // isset() reads the loaded summary without its lazy-load: inspecting never generates a summary (a model call)
        $agentInspectConversationHeader->title = isset($conversation->summary) ? ($conversation->summary?->title ?? null) : null;
        $agentInspectConversationHeader->purposeName = $conversation->purposeName ?? null;
        $agentInspectConversationHeader->initiatorType = $conversation->initiatorType ?? null;
        $agentInspectConversationHeader->scheduleId = $conversation->scheduleId ?? null;
        $agentInspectConversationHeader->created = $conversation->getCreatedTime();
        $agentInspectConversationHeader->lastInboundMessageAt = $conversation->lastInboundMessageAt ?? null;
        $agentInspectConversationHeader->modelNameOverride = $conversation->aiModelNameOverride ?? null;
        $agentInspectConversationHeader->budgetBypass = (bool)($conversation->budgetBypass ?? false);
        $agentInspectConversationHeader->storesFullRequestSnapshots = $conversation->storesFullRequestSnapshots();
        $agentInspectConversationHeader->runSettingsOverrideCount = $this->countRunSettingsOverrides($conversation);
        $agentInspectConversationHeader->runState = $conversation->runState ?? null;
        $agentInspectConversationHeader->isRunLive = in_array($conversation->runState ?? null, AIConversationRunState::NON_TERMINAL, true);
        $agentInspectConversationHeader->runHeartbeatAt = $conversation->runHeartbeatAt ?? null;
        $agentInspectConversationHeader->resumeAttempts = (int)($conversation->resumeAttempts ?? 0);

        // the tree: when the conversation is a sub-agent's, the figures are those of its own row
        $isRoot = !isset($conversation->rootConversationId);
        $ownConversationId = (int)($conversation->id ?? 0);
        $rowsOfConversation = AIConversationMessages::newInstance();
        $rowsOfConversation->setAddAsChild(false);
        foreach (($conversation->messages ?? null)?->getRowsSortedByIndex() ?? [] as $rowOfConversation) {
            $rowsOfConversation->add($rowOfConversation);
        }
        foreach ($treeCostRows->getElements() as $treeCostRow) {
            if (!$isRoot && $treeCostRow->conversationId !== $ownConversationId) {
                continue;
            }
            $agentInspectConversationHeader->treeConversationCount++;
            $agentInspectConversationHeader->treeOverheadCostsInUSD += $treeCostRow->overheadCostsInUSD;
            $agentInspectConversationHeader->treeInputTokens += $treeCostRow->inputTokens;
            $agentInspectConversationHeader->treeOutputTokens += $treeCostRow->outputTokens;
            $agentInspectConversationHeader->treeCachedInputTokens += $treeCostRow->cachedInputTokens;
        }
        $this->applyCostSplit($agentInspectConversationHeader, $treeCostRows, $rowsOfConversation, $ownConversationId, $isRoot);

        // the rows of the conversation itself
        $newestModelCallMessage = null;
        $newestMessageWithLoadedSet = null;
        // the turns as the trace cuts them: an owner message that arrived while a turn ran starts none
        $turnMessageGroups = $this->getTraceService()->sliceMessagesIntoTurns(
            $rowsOfConversation,
            in_array($conversation->runState ?? null, [...AIConversationRunState::LIVE_TURN, AIConversationRunState::QUEUED], true)
        );
        foreach ($turnMessageGroups->getElements() as $turnMessages) {
            if (AIConversationMessages::isTurnInitiatorMessage($turnMessages->first()) || $this->getTraceService()->readOwnerMessageIndexesQuotedByNote($turnMessages->first()) !== []) {
                $agentInspectConversationHeader->turnCount++;
            }
        }
        foreach ($rowsOfConversation->getElements() as $message) {
            $agentInspectConversationHeader->messageCount++;
            if ((int)($message->inputTokens ?? 0) > 0) {
                $agentInspectConversationHeader->modelCallCount++;
                $newestModelCallMessage = $message;
            }
            $messageType = $message->messageType ?? null;
            if ($messageType === AIConversationMessage::MESSAGE_TOOL_CALL) {
                $agentInspectConversationHeader->toolCallCount++;
            }
            if ($messageType === AIConversationMessage::MESSAGE_ERROR
                || ($messageType === AIConversationMessage::MESSAGE_TOOL_CALL && ($message->status ?? null) === AIConversationMessage::STATUS_FAILED)) {
                $agentInspectConversationHeader->failedRowCount++;
            }
            if ($message->hasLoadedCapabilities()) {
                $newestMessageWithLoadedSet = $message;
            }
        }
        if ($newestModelCallMessage !== null) {
            $agentInspectConversationHeader->modelName = $newestModelCallMessage->aiModelName ?? ($newestModelCallMessage->requestSnapshot ?? null)?->modelName;
            $agentInspectConversationHeader->modelLabel = $this->getTraceService()->describeModelNameInWords((string)($agentInspectConversationHeader->modelName ?? ''));
            $agentInspectConversationHeader->reasoningEffort = ($newestModelCallMessage->requestSnapshot ?? null)?->reasoningEffort;
            $agentInspectConversationHeader->contextTokens = (int)$newestModelCallMessage->inputTokens;
        }
        $loadedCapabilities = $newestMessageWithLoadedSet?->getLoadedCapabilities();
        if ($loadedCapabilities !== null) {
            $agentInspectConversationHeader->loadedSkillCount = count($loadedCapabilities->getLoadedSkillNames());
            $agentInspectConversationHeader->loadedToolCount = count($loadedCapabilities->getLoadedToolNames());
        }
        $agentInspectConversationHeader->compactionThreshold = $compactionThreshold;
        $agentInspectConversationHeader->compactionNodeCount = $compactionThreshold->compactionNodeCount;
        $agentInspectConversationHeader->contextThresholdTokens = $compactionThreshold->thresholdTokens;
        if ($agentInspectConversationHeader->contextTokens !== null && $compactionThreshold->thresholdTokens > 0) {
            $agentInspectConversationHeader->contextFillPercent = round(100 * $agentInspectConversationHeader->contextTokens / $compactionThreshold->thresholdTokens, 1);
        }
        $this->applyTaskPlanToHeader($agentInspectConversationHeader, $conversation);
        return $agentInspectConversationHeader;
    }

    /**
     * The task plan figures of the header: the open plan of the working state, or, once the plan is closed and left
     * the working state, the newest plan snapshot the messages stamped ({@see self::findNewestTaskPlanSnapshot()}).
     * Total, open, done and blocked count the top-level items; the items carry their state.
     *
     * @param AgentInspectConversationHeader $agentInspectConversationHeader
     * @param AIConversation $conversation
     * @return void
     */
    protected function applyTaskPlanToHeader(AgentInspectConversationHeader $agentInspectConversationHeader, AIConversation $conversation): void
    {
        $taskPlan = $conversation->getAgentWorkingState()?->taskPlan ?? null;
        if ($taskPlan === null || !$taskPlan->hasItems()) {
            // a closed plan leaves the working state: its figures come from the newest snapshot the messages stamped
            $taskPlan = $this->findNewestTaskPlanSnapshot($conversation);
            $agentInspectConversationHeader->isTaskPlanClosed = $taskPlan !== null && $taskPlan->hasItems();
        }
        if ($taskPlan !== null && $taskPlan->hasItems()) {
            $agentInspectConversationHeader->taskPlanItems = $this->getTraceService()->buildTaskPlanItems($taskPlan);
            $agentInspectConversationHeader->taskPlanTitle = TaskPlan::readShownTitle($taskPlan->title);
            $agentInspectConversationHeader->taskPlanItemCount = count($taskPlan->getTopLevelItemKeys());
            $taskPlanItemStatusCounts = $taskPlan->countTopLevelItemsByStatus();
            $agentInspectConversationHeader->taskPlanOpenItemCount = $taskPlanItemStatusCounts->open;
            $agentInspectConversationHeader->taskPlanDoneItemCount = $taskPlanItemStatusCounts->done;
            $agentInspectConversationHeader->taskPlanBlockedItemCount = $taskPlanItemStatusCounts->blocked;
        }
    }

    /**
     * The newest task plan the conversation's messages stamped (truncated messages excluded): the plan as it stood
     * when it was last touched, also after it was closed and left the working state.
     *
     * @param AIConversation $conversation
     * @return TaskPlan|null null when no message carries a plan snapshot
     */
    protected function findNewestTaskPlanSnapshot(AIConversation $conversation): ?TaskPlan
    {
        /** @var AIConversationRunReportService $aIConversationRunReportService */
        $aIConversationRunReportService = DDDService::instance()->getService(AIConversationRunReportService::class);
        $newestTaskPlanSnapshot = null;
        foreach ($aIConversationRunReportService->findTaskPlanSnapshotsOfConversation($conversation)->getElements() as $taskPlanSnapshot) {
            if ($newestTaskPlanSnapshot === null || $taskPlanSnapshot->messageIndex > $newestTaskPlanSnapshot->messageIndex) {
                $newestTaskPlanSnapshot = $taskPlanSnapshot;
            }
        }
        return $newestTaskPlanSnapshot?->buildTaskPlan();
    }

    /**
     * The cost of the header split into its parts, the total the sum of the parts: the model calls and the tool
     * executions of the conversation's own rows, the overhead booked on the conversation itself (overhead exists per
     * conversation, never per step), and the whole cost of the other conversations of the tree (sub-agents and the
     * supervisor, their overhead included) for a root. A cost row already holds its conversation's overhead, so it is
     * counted once. Pure.
     *
     * @param AgentInspectConversationHeader $agentInspectConversationHeader
     * @param AIConversationCostRows $treeCostRows
     * @param AIConversationMessages $rowsOfConversation
     * @param int $ownConversationId
     * @param bool $isRoot
     * @return void
     */
    public function applyCostSplit(
        AgentInspectConversationHeader $agentInspectConversationHeader,
        AIConversationCostRows $treeCostRows,
        AIConversationMessages $rowsOfConversation,
        int $ownConversationId,
        bool $isRoot
    ): void {
        $ownCostInUSD = 0.0;
        $ownOverheadCostInUSD = 0.0;
        $subAgentsCostInUSD = 0.0;
        foreach ($treeCostRows->getElements() as $treeCostRow) {
            if ($treeCostRow->conversationId === $ownConversationId) {
                $ownCostInUSD += $treeCostRow->costInUSD;
                $ownOverheadCostInUSD += $treeCostRow->overheadCostsInUSD;
            } elseif ($isRoot) {
                $subAgentsCostInUSD += $treeCostRow->costInUSD;
            }
        }
        $toolExecutionCostInUSD = 0.0;
        foreach ($rowsOfConversation->getElements() as $message) {
            if (isset($message->toolCall)) {
                $toolExecutionCostInUSD += $message->toolCall->getExecutionCostInUSD();
            }
        }
        // the model calls are what the conversation's own rows cost beside their tool executions
        $modelCallsCostInUSD = max(0.0, $ownCostInUSD - $ownOverheadCostInUSD - $toolExecutionCostInUSD);
        $agentInspectConversationHeader->modelCallsCostInUSD = round($modelCallsCostInUSD, 6);
        $agentInspectConversationHeader->toolExecutionCostInUSD = round($toolExecutionCostInUSD, 6);
        $agentInspectConversationHeader->overheadCostInUSD = round($ownOverheadCostInUSD, 6);
        $agentInspectConversationHeader->subAgentsCostInUSD = round($subAgentsCostInUSD, 6);
        $agentInspectConversationHeader->treeCostInUSD = round(
            $agentInspectConversationHeader->modelCallsCostInUSD
            + $agentInspectConversationHeader->toolExecutionCostInUSD
            + $agentInspectConversationHeader->overheadCostInUSD
            + $agentInspectConversationHeader->subAgentsCostInUSD,
            6
        );
        $agentInspectConversationHeader->treeOverheadCostsInUSD = round($agentInspectConversationHeader->treeOverheadCostsInUSD, 6);
    }

    /**
     * How many run settings of a conversation an admin set: each such setting names the account that set it.
     *
     * @param AIConversation $conversation
     * @return int
     */
    protected function countRunSettingsOverrides(AIConversation $conversation): int
    {
        $runSettings = $conversation->runSettings ?? null;
        if ($runSettings === null) {
            return 0;
        }
        $overrideCount = 0;
        foreach (get_object_vars($runSettings) as $propertyName => $propertyValue) {
            if ($propertyValue !== null && str_ends_with($propertyName, 'SetByAccountId')) {
                $overrideCount++;
            }
        }
        return $overrideCount;
    }

    /**
     * The delegation view of one conversation: its sub-agents with their runs, the model, the cost and the tokens of
     * each, its batches and the windows in which it waited for them. Three reads beside the `delegate` rows.
     *
     * @param AIConversation $conversation
     * @param AgentTraceOptions $options the level: the cost and the tokens are DEBUG fields
     * @param bool $liftRights
     * @return AgentInspectDelegationTree
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function buildDelegationTree(AIConversation $conversation, AgentTraceOptions $options, bool $liftRights): AgentInspectDelegationTree
    {
        $agentInspectDelegationTree = new AgentInspectDelegationTree();
        $agentInspectDelegationTree->aiConversationId = $conversation->id ?? null;
        $agentInspectDelegationTree->runState = $conversation->runState ?? null;
        if (!isset($conversation->id)) {
            return $agentInspectDelegationTree;
        }
        $traceService = $this->getTraceService();
        $this->beginRead($liftRights);
        try {
            $delegateCallMessages = $this->findToolCallMessages($conversation, DelegateTool::NAME);
            $delegateCallMessageIds = [];
            foreach ($delegateCallMessages->getElements() as $delegateCallMessage) {
                if (isset($delegateCallMessage->id)) {
                    $delegateCallMessageIds[] = $delegateCallMessage->id;
                }
            }
            $childRunStateByConversationId = $delegateCallMessageIds !== [] ? $traceService->findChildRunStatesOfDelegateCalls($delegateCallMessageIds) : [];
            $costRows = $options->isDebug() && $delegateCallMessageIds !== [] ? $traceService->findCostRowsOfTree($conversation) : new AIConversationCostRows();
            /** @var AIConversationDelegationBatchesService $delegationBatchesService */
            $delegationBatchesService = DDDService::instance()->getService(AIConversationDelegationBatchesService::class);
            $delegationBatches = $delegationBatchesService->findBatchesForParent($conversation->id) ?? AIConversationDelegationBatches::newInstance();
        } finally {
            $this->endRead($liftRights);
        }
        foreach ($delegateCallMessages->getElements() as $delegateCallMessage) {
            if (!isset($delegateCallMessage->delegationResults)) {
                continue;
            }
            foreach ($delegateCallMessage->delegationResults->buildSubAgentRecords($delegateCallMessage)->getElements() as $subAgentRecord) {
                $agentTraceSubAgent = $traceService->buildSubAgent(
                    $subAgentRecord,
                    $delegateCallMessage,
                    $childRunStateByConversationId,
                    $costRows,
                    $options->isDebug()
                );
                $agentInspectDelegationTree->subAgents->add($agentTraceSubAgent);
            }
        }
        foreach ($delegationBatches->getElements() as $delegationBatch) {
            $agentInspectDelegationBatch = AgentInspectDelegationBatch::fromBatch($delegationBatch);
            $agentInspectDelegationTree->batches->add($agentInspectDelegationBatch);
        }
        $agentInspectDelegationTree->waitingWindows = $this->buildWaitingWindows($delegationBatches, $agentInspectDelegationTree->subAgents);
        foreach ($agentInspectDelegationTree->waitingWindows->getElements() as $waitingWindow) {
            $agentInspectDelegationTree->waitingWindowSource = in_array($agentInspectDelegationTree->waitingWindowSource, [null, $waitingWindow->source], true)
                ? $waitingWindow->source
                : AgentInspectWaitingWindow::SOURCE_BOTH;
        }
        return $agentInspectDelegationTree;
    }

    /**
     * The windows in which a conversation waited for sub-agents, overlapping waits merged. A wait is
     *  - a batch that holds the parent (every wake condition but the background one), from its creation to its settling;
     *  - the run of a sub-agent whose `delegate` call has no batch row, from its start (else its queueing) to its end:
     *    a run the conversation's own process drove inline (a console or an evaluation drive) writes no deadline row,
     *    and the conversation waited for it all the same. A sub-agent that only notifies its parent, a run that never
     *    started and an ended run without an end time are no wait.
     * Each window says what it was derived from ({@see AgentInspectWaitingWindow::$source}). Pure.
     *
     * @param AIConversationDelegationBatches $delegationBatches
     * @param AgentTraceSubAgents|null $subAgents the sub-agents of the conversation with their runs; null = none
     * @return AgentInspectWaitingWindows oldest first
     */
    public function buildWaitingWindows(AIConversationDelegationBatches $delegationBatches, ?AgentTraceSubAgents $subAgents = null): AgentInspectWaitingWindows
    {
        $subAgents ??= new AgentTraceSubAgents();
        // the waits: [start timestamp, startedAt, endedAt, batch id, delegate call message id]
        $waits = [];
        $delegateCallMessageIdsWithBatch = [];
        foreach ($delegationBatches->getElements() as $delegationBatch) {
            if (($delegationBatch->spawnedByMessageId ?? null) !== null) {
                $delegateCallMessageIdsWithBatch[$delegationBatch->spawnedByMessageId] = true;
            }
            $startedAt = $delegationBatch->getCreatedTime();
            if ($startedAt === null || ($delegationBatch->delegateWakeCondition ?? null) === AIConversationDelegationResumeCondition::BACKGROUND) {
                continue;
            }
            $waits[] = [$startedAt->getTimestamp(), $startedAt, $delegationBatch->settledAt ?? null, $delegationBatch->id ?? null, null];
        }
        foreach ($subAgents->getElements() as $subAgent) {
            $delegateCallMessageId = $subAgent->delegateCallMessageId;
            if ($delegateCallMessageId === null || $subAgent->notifiesParentWithoutResuming || isset($delegateCallMessageIdsWithBatch[$delegateCallMessageId])) {
                continue;
            }
            foreach ($subAgent->runs->getElements() as $subAgentRun) {
                $startedAt = $subAgentRun->startedAt ?? $subAgentRun->queuedAt;
                $isRunUnderway = in_array($subAgentRun->status, DelegationSubAgentRun::UNFINISHED_STATUSES, true);
                if ($startedAt === null || ($subAgentRun->finishedAt === null && !$isRunUnderway)) {
                    continue;
                }
                $waits[] = [$startedAt->getTimestamp(), $startedAt, $subAgentRun->finishedAt, null, $delegateCallMessageId];
            }
        }
        usort($waits, static fn (array $leftWait, array $rightWait): int => $leftWait[0] <=> $rightWait[0]);
        $waitingWindows = new AgentInspectWaitingWindows();
        $currentWindow = null;
        foreach ($waits as [, $startedAt, $endedAt, $delegationBatchId, $delegateCallMessageId]) {
            $isInsideCurrentWindow = $currentWindow !== null
                && ($currentWindow->endedAt === null || $startedAt->getTimestamp() <= $currentWindow->endedAt->getTimestamp());
            if (!$isInsideCurrentWindow) {
                $currentWindow = new AgentInspectWaitingWindow();
                $currentWindow->startedAt = $startedAt;
                $currentWindow->endedAt = $endedAt;
                $waitingWindows->add($currentWindow);
            } elseif ($currentWindow->endedAt !== null && ($endedAt === null || $endedAt->getTimestamp() > $currentWindow->endedAt->getTimestamp())) {
                $currentWindow->endedAt = $endedAt;
            }
            $currentWindow->addWait($delegationBatchId, $delegateCallMessageId);
        }
        return $waitingWindows;
    }

    /**
     * The sandbox view of one conversation from what is stored: its shell commands (the tool calls a registered
     * enricher gives a terminal block) and its recorded file changes in time order, and the touched files by mount
     * with the history of each. Two reads: the tool-call rows and the file changes of the conversation.
     *
     * @param AIConversation $conversation
     * @param AgentTraceOptions $options the level: output and diff previews are DEBUG fields
     * @param bool $liftRights
     * @return AgentInspectSandboxChronicle
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function buildSandboxChronicle(AIConversation $conversation, AgentTraceOptions $options, bool $liftRights): AgentInspectSandboxChronicle
    {
        $agentInspectSandboxChronicle = new AgentInspectSandboxChronicle();
        $agentInspectSandboxChronicle->aiConversationId = $conversation->id ?? null;
        if (!isset($conversation->id)) {
            return $agentInspectSandboxChronicle;
        }
        /** @var AIConversationFileChangesService $fileChangesService */
        $fileChangesService = DDDService::instance()->getService(AIConversationFileChangesService::class);
        $this->beginRead($liftRights);
        try {
            $toolCallMessages = $this->findToolCallMessages($conversation, null);
            $fileChanges = $fileChangesService->findOfConversation($conversation)->getElements();
        } finally {
            $this->endRead($liftRights);
        }
        $traceService = $this->getTraceService();
        $entries = [];
        $toolCallMessageById = [];
        foreach ($toolCallMessages->getElements() as $toolCallMessage) {
            if (isset($toolCallMessage->id)) {
                $toolCallMessageById[$toolCallMessage->id] = $toolCallMessage;
            }
            foreach ($traceService->buildToolCallStepsOfMessage($toolCallMessage, AIConversationFileChanges::newInstance(), $options)->getElements() as $toolCallStep) {
                if ($toolCallStep->terminal === null) {
                    continue;
                }
                $commandEntry = new AgentInspectSandboxChronicleEntry();
                $commandEntry->kind = AgentInspectSandboxChronicleEntry::KIND_COMMAND;
                $commandEntry->at = $toolCallStep->startedAt;
                $commandEntry->aiConversationId = $conversation->id;
                $commandEntry->messageId = $toolCallStep->messageId;
                $commandEntry->messageIndex = $toolCallStep->messageIndex;
                $commandEntry->toolName = $toolCallStep->toolName;
                $commandEntry->status = $toolCallStep->status;
                $commandEntry->terminal = $toolCallStep->terminal;
                $entries[] = $commandEntry;
                $agentInspectSandboxChronicle->commandCount++;
            }
        }
        /** @var AgentInspectTouchedMount[] $mountByKey */
        $mountByKey = [];
        /** @var AgentInspectTouchedFile[] $fileByKey */
        $fileByKey = [];
        foreach ($fileChanges as $fileChange) {
            $agentTraceFileChange = $this->buildTraceFileChange($fileChange, $options->isDebug());
            $fileChangeEntry = new AgentInspectSandboxChronicleEntry();
            $fileChangeEntry->kind = AgentInspectSandboxChronicleEntry::KIND_FILE_CHANGE;
            $fileChangeEntry->at = $agentTraceFileChange->changedAt;
            $fileChangeEntry->aiConversationId = $fileChange->aiConversationId ?? $conversation->id;
            $fileChangeEntry->messageId = $fileChange->aiConversationMessageId ?? null;
            $fileChangeEntry->messageIndex = isset($fileChange->aiConversationMessageId)
                ? (($toolCallMessageById[$fileChange->aiConversationMessageId] ?? null)?->indexInConversation ?? null)
                : null;
            $fileChangeEntry->toolName = $fileChange->toolName ?? null;
            $fileChangeEntry->fileChange = $agentTraceFileChange;
            $entries[] = $fileChangeEntry;
            $agentInspectSandboxChronicle->fileChangeCount++;
            $agentInspectSandboxChronicle->linesAdded += (int)($fileChange->linesAdded ?? 0);
            $agentInspectSandboxChronicle->linesRemoved += (int)($fileChange->linesRemoved ?? 0);

            $mountKey = ($fileChange->mountKind ?? '') . '|' . ($fileChange->mountName ?? '') . '|' . ($fileChange->driveSpaceId ?? '');
            if (!isset($mountByKey[$mountKey])) {
                $touchedMount = new AgentInspectTouchedMount();
                $touchedMount->mountKind = $fileChange->mountKind ?? null;
                $touchedMount->mountName = $fileChange->mountName ?? null;
                $touchedMount->driveSpaceId = $fileChange->driveSpaceId ?? null;
                $mountByKey[$mountKey] = $touchedMount;
            }
            // a renamed file keeps its history under its new path
            $previousFileKey = $mountKey . '|' . ($fileChange->previousPath ?? '');
            $fileKey = $mountKey . '|' . ($fileChange->path ?? '');
            if (($fileChange->previousPath ?? '') !== '' && isset($fileByKey[$previousFileKey]) && !isset($fileByKey[$fileKey])) {
                $fileByKey[$fileKey] = $fileByKey[$previousFileKey];
                unset($fileByKey[$previousFileKey]);
                $fileByKey[$fileKey]->path = (string)$fileChange->path;
            }
            if (!isset($fileByKey[$fileKey])) {
                $touchedFile = new AgentInspectTouchedFile();
                $touchedFile->path = (string)($fileChange->path ?? '');
                $fileByKey[$fileKey] = $touchedFile;
                $mountByKey[$mountKey]->files->add($touchedFile);
            }
            $fileByKey[$fileKey]->changeCount++;
            $fileByKey[$fileKey]->lastChangeType = $fileChange->changeType ?? null;
            $fileByKey[$fileKey]->linesAdded += (int)($fileChange->linesAdded ?? 0);
            $fileByKey[$fileKey]->linesRemoved += (int)($fileChange->linesRemoved ?? 0);
            $fileByKey[$fileKey]->history->add($agentTraceFileChange);
        }
        usort($entries, static function (AgentInspectSandboxChronicleEntry $leftEntry, AgentInspectSandboxChronicleEntry $rightEntry): int {
            return [$leftEntry->at?->getTimestamp() ?? 0, $leftEntry->messageIndex ?? 0, $leftEntry->kind]
                <=> [$rightEntry->at?->getTimestamp() ?? 0, $rightEntry->messageIndex ?? 0, $rightEntry->kind];
        });
        foreach ($mountByKey as $touchedMount) {
            $touchedMount->files->sort(static fn (AgentInspectTouchedFile $leftFile, AgentInspectTouchedFile $rightFile): int => strcmp($leftFile->path, $rightFile->path));
        }
        $agentInspectSandboxChronicle->entries = new AgentInspectSandboxChronicleEntries();
        $agentInspectSandboxChronicle->entries->add(...$entries);
        $agentInspectSandboxChronicle->mounts = new AgentInspectTouchedMounts();
        $agentInspectSandboxChronicle->mounts->add(...array_values($mountByKey));
        return $agentInspectSandboxChronicle;
    }

    // ---- file changes ----

    /**
     * The recorded file changes of a conversation as the trace shows them, oldest first.
     *
     * @param AIConversation $conversation
     * @param bool $withDiffPreview the DEBUG field
     * @param bool $liftRights
     * @return AgentTraceFileChanges
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findFileChanges(AIConversation $conversation, bool $withDiffPreview, bool $liftRights): AgentTraceFileChanges
    {
        /** @var AIConversationFileChangesService $fileChangesService */
        $fileChangesService = DDDService::instance()->getService(AIConversationFileChangesService::class);
        $this->beginRead($liftRights);
        try {
            $fileChanges = $fileChangesService->findOfConversation($conversation)->getElements();
        } finally {
            $this->endRead($liftRights);
        }
        $agentTraceFileChanges = new AgentTraceFileChanges();
        foreach ($fileChanges as $fileChange) {
            $agentTraceFileChange = $this->buildTraceFileChange($fileChange, $withDiffPreview);
            $agentTraceFileChanges->add($agentTraceFileChange);
        }
        return $agentTraceFileChanges;
    }

    /**
     * One recorded file change by its id, or null.
     *
     * @param int $fileChangeId
     * @param bool $liftRights
     * @return AIConversationFileChange|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findFileChange(int $fileChangeId, bool $liftRights): ?AIConversationFileChange
    {
        /** @var AIConversationFileChangesService $fileChangesService */
        $fileChangesService = DDDService::instance()->getService(AIConversationFileChangesService::class);
        $this->beginRead($liftRights);
        try {
            return $fileChangesService->find($fileChangeId);
        } finally {
            $this->endRead($liftRights);
        }
    }

    /**
     * The whole diff of a recorded file change, credentials shortened; null for a change without a diff.
     *
     * @param AIConversationFileChange $fileChange
     * @return string|null
     */
    public function readFileChangeDiff(AIConversationFileChange $fileChange): ?string
    {
        /** @var AIConversationFileChangesService $fileChangesService */
        $fileChangesService = DDDService::instance()->getService(AIConversationFileChangesService::class);
        $fullDiff = $fileChangesService->readFullDiff($fileChange);
        return $fullDiff !== null ? RequestSnapshot::shortenSecretsInText($fullDiff) : null;
    }

    /**
     * A recorded file change as the trace shows it, with the diff preview when asked for.
     *
     * @param AIConversationFileChange $fileChange
     * @param bool $withDiffPreview
     * @return AgentTraceFileChange
     */
    public function buildTraceFileChange(AIConversationFileChange $fileChange, bool $withDiffPreview): AgentTraceFileChange
    {
        $diffPreview = $withDiffPreview && ($fileChange->diffPreview ?? '') !== '' ? RequestSnapshot::shortenSecretsInText((string)$fileChange->diffPreview) : null;
        return AgentTraceFileChange::fromFileChange($fileChange, $diffPreview);
    }

    // ---- background jobs ----

    /** @var int The background jobs of a conversation the inspection lists at most */
    public const int BACKGROUND_JOBS_MAX_ROWS = 200;

    /**
     * The background jobs of the root of a conversation's tree, newest first, at most
     * {@see self::BACKGROUND_JOBS_MAX_ROWS}: every field of the row (the inspection shows them all). The jobs belong to
     * the root ({@see \DDD\Domain\AI\Entities\Conversations\BackgroundJobs\AgentBackgroundJob::$rootConversationId}),
     * so a sub-agent's conversation lists the jobs of its root (those it started name it in `startedByConversationId`).
     *
     * @param AIConversation $conversation
     * @param bool $liftRights
     * @return AgentBackgroundJobs
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findBackgroundJobs(AIConversation $conversation, bool $liftRights): AgentBackgroundJobs
    {
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        $rootConversation = $conversation->getTreeRootConversationId() === (int)($conversation->id ?? 0)
            ? $conversation
            : $this->findConversation($conversation->getTreeRootConversationId(), $liftRights);
        if ($rootConversation === null) {
            return AgentBackgroundJobs::newInstance();
        }
        $this->beginRead($liftRights);
        try {
            return $agentBackgroundJobsService->findJobsOfRootConversation($rootConversation, self::BACKGROUND_JOBS_MAX_ROWS);
        } finally {
            $this->endRead($liftRights);
        }
    }

    /**
     * What a reader who only looks sees of the conversation's running turn (the inspection, the transcript of a chat
     * connection): the step lines of the turn that starts at $turnMessageId (the newest turn when null), each with the
     * line the owner's chat narrated and its step in words, never a narrator call; whether the turn runs; the
     * background jobs of the tree whose end is not reported yet, without `reference`, `workspaceKey`, `outcome` and
     * `toolCallId`.
     *
     * @param AIConversation $conversation a conversation the reader may read
     * @param int|null $turnMessageId
     * @param bool $liftRights
     * @return AgentReaderActivity
     */
    public function findReaderActivity(AIConversation $conversation, ?int $turnMessageId, bool $liftRights): AgentReaderActivity
    {
        /** @var AIConversationMessagesService $aiConversationMessagesService */
        $aiConversationMessagesService = DDDService::instance()->getService(AIConversationMessagesService::class);
        /** @var AgentActivityLinesService $agentActivityLinesService */
        $agentActivityLinesService = DDDService::instance()->getService(AgentActivityLinesService::class);
        /** @var AgentBackgroundJobsService $agentBackgroundJobsService */
        $agentBackgroundJobsService = DDDService::instance()->getService(AgentBackgroundJobsService::class);
        $readerActivity = AgentReaderActivity::newInstance();
        $this->beginRead($liftRights);
        try {
            $conversation->messages = $aiConversationMessagesService->findTurnMessages($conversation, $turnMessageId);
            $readerActivity->turnMessageId = $agentActivityLinesService->resolveTurnMessageId($conversation, $turnMessageId);
            $readerActivity->elements = $agentActivityLinesService->findLinesForTurnWithoutNarrating($conversation, $readerActivity->turnMessageId);
            $readerActivity->turnRunning = $agentActivityLinesService->isTurnRunning($conversation, $readerActivity->elements);
            $rootConversation = $conversation->getTreeRootConversationId() === (int)($conversation->id ?? 0) ? $conversation : null;
            $readerActivity->runningBackgroundJobs = $rootConversation !== null
                ? $agentBackgroundJobsService->findUnreportedJobsOfRootConversation($rootConversation)
                : AgentBackgroundJobs::newInstance();
            // the live strip: phases, waits, the turn's step count and the plan's progress
            $taskPlan = $conversation->getAgentWorkingState()?->taskPlan ?? null;
            $hasTaskPlan = $taskPlan !== null && $taskPlan->hasItems();
            $taskPlanItemStatusCounts = $hasTaskPlan ? $taskPlan->countTopLevelItemsByStatus() : null;
            $this->getWorkspaceService()->applyLiveStripFacts(
                $conversation,
                $readerActivity,
                $conversation->messages,
                $hasTaskPlan ? count($taskPlan->getTopLevelItemKeys()) : null,
                $taskPlanItemStatusCounts?->done,
                $hasTaskPlan ? $this->findCurrentTaskPlanItemTitle($taskPlan) : null
            );
        } finally {
            $this->endRead($liftRights);
        }
        foreach ($readerActivity->runningBackgroundJobs->getElements() as $agentBackgroundJob) {
            $agentBackgroundJob->addPropertiesToHide('reference', 'workspaceKey', 'outcome', 'toolCallId');
        }
        return $readerActivity;
    }

    /** The title of the first open top-level item of a plan: the strip's "Aufgabe läuft" */
    protected function findCurrentTaskPlanItemTitle(TaskPlan $taskPlan): ?string
    {
        foreach ($this->getTraceService()->buildTaskPlanItems($taskPlan)?->getElements() ?? [] as $agentTraceTaskPlanItem) {
            if ($agentTraceTaskPlanItem->depth === 0 && $agentTraceTaskPlanItem->shownStatus === AgentTraceTaskPlanItem::SHOWN_STATUS_OPEN) {
                return $agentTraceTaskPlanItem->title !== "" ? $agentTraceTaskPlanItem->title : null;
            }
        }
        return null;
    }

    // ---- the workspace view: files, runs ----

    /**
     * The files of a conversation for the tab "Arbeitsbereich" ({@see AgentConversationWorkspaceService::findConversationFiles()}).
     */
    public function findConversationFiles(AIConversation $conversation, AgentInspectConversationFilesQuery $agentInspectConversationFilesQuery, bool $liftRights): AgentInspectConversationFilesPage
    {
        $this->beginRead($liftRights);
        try {
            return $this->getWorkspaceService()->findConversationFiles($conversation, $agentInspectConversationFilesQuery);
        } finally {
            $this->endRead($liftRights);
        }
    }

    /**
     * The runs of the conversation's background-job tools, detached or not, newest first
     * ({@see AgentConversationWorkspaceService::findRuns()}), with the counts per round.
     */
    public function findRuns(AIConversation $conversation, ?int $turnNumber, bool $liftRights): AgentInspectRunsPage
    {
        $backgroundJobs = $this->findBackgroundJobs($conversation, $liftRights);
        $this->beginRead($liftRights);
        try {
            return $this->getWorkspaceService()->findRuns($conversation, $backgroundJobs, $turnNumber);
        } finally {
            $this->endRead($liftRights);
        }
    }

    protected function getWorkspaceService(): AgentConversationWorkspaceService
    {
        /** @var AgentConversationWorkspaceService $agentConversationWorkspaceService */
        $agentConversationWorkspaceService = DDDService::instance()->getService(AgentConversationWorkspaceService::class);
        return $agentConversationWorkspaceService;
    }

    // ---- compaction nodes, context composition, sent payload ----

    /**
     * The compaction nodes of a conversation with their summaries (credentials shortened), in order.
     *
     * @param AIConversation $conversation
     * @param bool $liftRights
     * @return AgentTraceCompactions
     */
    public function findCompactionNodes(AIConversation $conversation, bool $liftRights): AgentTraceCompactions
    {
        $this->beginRead($liftRights);
        try {
            $compactionNodes = $conversation->findCompactionNodesInOrder()?->getElements() ?? [];
        } finally {
            $this->endRead($liftRights);
        }
        $agentTraceCompactions = new AgentTraceCompactions();
        foreach ($compactionNodes as $compactionNode) {
            $agentTraceCompaction = AgentTraceCompaction::fromNode($compactionNode, true);
            $agentTraceCompaction->summaryText = $agentTraceCompaction->summaryText !== null ? RequestSnapshot::shortenSecretsInText($agentTraceCompaction->summaryText) : null;
            $agentTraceCompactions->add($agentTraceCompaction);
        }
        return $agentTraceCompactions;
    }

    /**
     * What the model call that produced a message was made of, for ANY message of the conversation, and the
     * compaction threshold in effect. Rebuilt from the stored rows and today's prompt, skills and space state. Loads
     * the messages and the compaction nodes onto the conversation it is given.
     *
     * @param AIConversation $conversation
     * @param int $messageId
     * @param bool $liftRights
     * @return AgentMessageContextComposition
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException the conversation holds no message of that id
     * @throws ReflectionException
     */
    public function buildContextComposition(AIConversation $conversation, int $messageId, bool $liftRights): AgentMessageContextComposition
    {
        /** @var AIConversationModelCallsService $modelCallsService */
        $modelCallsService = DDDService::instance()->getService(AIConversationModelCallsService::class);
        $this->beginRead($liftRights);
        try {
            $this->loadMessagesAndCompactionNodes($conversation);
            $message = $this->findLoadedMessage($conversation, $messageId);
            $agentMessageContextComposition = new AgentMessageContextComposition();
            $agentMessageContextComposition->messageId = $message->id ?? null;
            $agentMessageContextComposition->messageIndex = $message->indexInConversation ?? null;
            $agentMessageContextComposition->composition = $message->buildContextComposition(
                $conversation,
                $modelCallsService->resolveBaseSystemPrompt($conversation),
                $modelCallsService->buildToolSchemasForMessage($conversation, $message)
            );
            $agentMessageContextComposition->compactionThreshold = $conversation->buildCompactionThresholdBreakdown();
            $agentMessageContextComposition->isReconstructed = $agentMessageContextComposition->composition->isReconstructed ?? true;
            return $agentMessageContextComposition;
        } finally {
            $this->endRead($liftRights);
        }
    }

    /**
     * The payload of the model call that produced a message: the stored one when the conversation stored it, else one
     * rebuilt from the stored rows; credentials shortened either way. Loads the messages and the compaction nodes
     * onto the conversation it is given.
     *
     * @param AIConversation $conversation
     * @param int $messageId
     * @param bool $liftRights
     * @return AgentMessageSentPayload
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException the conversation holds no message of that id
     * @throws ReflectionException
     */
    public function buildSentPayload(AIConversation $conversation, int $messageId, bool $liftRights): AgentMessageSentPayload
    {
        /** @var AIConversationModelCallsService $modelCallsService */
        $modelCallsService = DDDService::instance()->getService(AIConversationModelCallsService::class);
        $this->beginRead($liftRights);
        try {
            $this->loadMessagesAndCompactionNodes($conversation);
            $message = $this->findLoadedMessage($conversation, $messageId);
            $agentMessageSentPayload = new AgentMessageSentPayload();
            $agentMessageSentPayload->messageId = $message->id ?? null;
            $storedPayloadJson = ($message->requestSnapshot ?? null)?->sentPayloadJson ?? null;
            $storedPayload = $storedPayloadJson !== null && $storedPayloadJson !== '' ? json_decode($storedPayloadJson, true) : null;
            if (is_array($storedPayload)) {
                // stored with its credentials shortened already
                $agentMessageSentPayload->payload = $storedPayload;
                $agentMessageSentPayload->isStoredPayload = true;
                return $agentMessageSentPayload;
            }
            $agentMessageSentPayload->payload = RequestSnapshot::shortenSecretsInPayload(
                $modelCallsService->reconstructSentPayloadForDisplay($conversation, $message, $modelCallsService->resolveBaseSystemPrompt($conversation))
            );
            return $agentMessageSentPayload;
        } finally {
            $this->endRead($liftRights);
        }
    }

    /**
     * The whole result of one tool call as the trace shows it (credentials shortened, not cut): the read behind a
     * result the trace cut. Loads the messages onto the conversation it is given.
     *
     * @param AIConversation $conversation
     * @param int $messageId
     * @param bool $liftRights
     * @return string
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException the conversation holds no tool-call message of that id
     * @throws ReflectionException
     */
    public function readToolCallResult(AIConversation $conversation, int $messageId, bool $liftRights): string
    {
        $this->beginRead($liftRights);
        try {
            $toolCallMessage = $this->findToolCallMessage($conversation, $messageId);
        } finally {
            $this->endRead($liftRights);
        }
        if ($toolCallMessage === null) {
            throw new NotFoundException('The conversation holds no tool call with this message id.');
        }
        return $this->getTraceService()->buildShownResultText($toolCallMessage);
    }

    /**
     * One message of a conversation with its whole text ({@see AgentConversationTraceService::findMessageWithWholeText()}):
     * the read behind a text the trace cut.
     *
     * @param AIConversation $conversation
     * @param int $messageId
     * @param AgentTraceOptions $options
     * @param bool $liftRights
     * @return AgentTraceMessage
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws NotFoundException the conversation holds no text or signal message of that id
     * @throws ORMException
     * @throws ReflectionException
     */
    public function readMessageWithWholeText(AIConversation $conversation, int $messageId, AgentTraceOptions $options, bool $liftRights): AgentTraceMessage
    {
        $this->beginRead($liftRights);
        try {
            $agentTraceMessage = $this->getTraceService()->findMessageWithWholeText($conversation, $messageId, $options);
        } finally {
            $this->endRead($liftRights);
        }
        if ($agentTraceMessage === null) {
            throw new NotFoundException('The conversation holds no message with this id.');
        }
        return $agentTraceMessage;
    }

    // ---- helpers ----

    /**
     * Loads every message in the context (truncated rows left out) and every compaction node of a conversation onto it.
     *
     * @param AIConversation $conversation
     * @return void
     */
    protected function loadMessagesAndCompactionNodes(AIConversation $conversation): void
    {
        if (!isset($conversation->id)) {
            return;
        }
        $loadedMessages = $conversation->findMessagesInOrder();
        // the truncated rows are left out by the read rights of the rows; a read with the rights lifted still holds them
        $messagesInContext = AIConversationMessages::newInstance();
        foreach ($loadedMessages?->getElements() ?? [] as $loadedMessage) {
            if (($loadedMessage->truncatedAt ?? null) === null) {
                $messagesInContext->add($loadedMessage);
            }
        }
        $conversation->messages = $messagesInContext;
        $conversation->compactionNodes = $conversation->findCompactionNodesInOrder();
    }

    /**
     * @param AIConversation $conversation a conversation with its messages loaded
     * @param int $messageId
     * @return AIConversationMessage
     * @throws NotFoundException
     */
    protected function findLoadedMessage(AIConversation $conversation, int $messageId): AIConversationMessage
    {
        foreach (($conversation->messages ?? null)?->getElements() ?? [] as $message) {
            if (isset($message->id) && $message->id === $messageId) {
                return $message;
            }
        }
        throw new NotFoundException('The conversation holds no message with this id.');
    }

    /**
     * The tool-call rows of a conversation in order (truncated rows left out), optionally those of one tool. One query.
     *
     * @param AIConversation $conversation
     * @param string|null $toolName
     * @return AIConversationMessages in order
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    protected function findToolCallMessages(AIConversation $conversation, ?string $toolName): AIConversationMessages
    {
        $repoClass = AIConversationMessages::getRepoClassInstance();
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder();
        $queryBuilder
            ->andWhere("$alias.aiConversationId = :aiConversationId")
            ->andWhere("$alias.messageType = :messageType")
            ->andWhere("$alias.truncatedAt IS NULL")
            ->setParameter('aiConversationId', $conversation->id)
            ->setParameter('messageType', AIConversationMessage::MESSAGE_TOOL_CALL)
            ->addOrderBy("$alias.indexInConversation", 'ASC')
            ->addOrderBy("$alias.id", 'ASC');
        if ($toolName !== null) {
            $queryBuilder->andWhere("$alias.virtualToolName = :toolName")->setParameter('toolName', $toolName);
        }
        $toolCallMessages = $repoClass->find($queryBuilder);
        return $toolCallMessages instanceof AIConversationMessages ? $toolCallMessages : AIConversationMessages::newInstance();
    }

    /**
     * One tool-call row of a conversation by its message id, or null. One query.
     *
     * @param AIConversation $conversation
     * @param int $messageId
     * @return AIConversationMessage|null
     * @throws BadRequestException
     * @throws InternalErrorException
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function findToolCallMessage(AIConversation $conversation, int $messageId): ?AIConversationMessage
    {
        if (!isset($conversation->id)) {
            return null;
        }
        $repoClass = AIConversationMessages::getRepoClassInstance();
        $alias = $repoClass::getBaseModelAlias();
        $queryBuilder = $repoClass::createQueryBuilder();
        $queryBuilder
            ->andWhere("$alias.aiConversationId = :aiConversationId")
            ->andWhere("$alias.id = :messageId")
            ->andWhere("$alias.messageType = :messageType")
            ->setParameter('aiConversationId', $conversation->id)
            ->setParameter('messageId', $messageId)
            ->setParameter('messageType', AIConversationMessage::MESSAGE_TOOL_CALL)
            ->setMaxResults(1);
        $messages = $repoClass->find($queryBuilder)?->getElements() ?? [];
        return $messages !== [] ? $messages[array_key_first($messages)] : null;
    }

    /**
     * @param bool $liftRights whether the read ignores the entity rights until {@see endRead()}
     * @return void
     */
    protected function beginRead(bool $liftRights): void
    {
        if ($liftRights) {
            DDDService::instance()->deactivateEntityRightsRestrictions();
        }
    }

    /**
     * @param bool $liftRights the value given to the matching {@see beginRead()}
     * @return void
     */
    protected function endRead(bool $liftRights): void
    {
        if ($liftRights) {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** @return AgentConversationTraceService */
    protected function getTraceService(): AgentConversationTraceService
    {
        /** @var AgentConversationTraceService $traceService */
        $traceService = DDDService::instance()->getService(AgentConversationTraceService::class);
        return $traceService;
    }

    /**
     * @param mixed $databaseValue a date-time column as the driver returned it
     * @return DateTime|null
     */
    protected function parseDatabaseDateTime(mixed $databaseValue): ?DateTime
    {
        if ($databaseValue === null || $databaseValue === '') {
            return null;
        }
        try {
            return new DateTime((string)$databaseValue);
        } catch (Throwable $parseFailure) {
            DDDService::instance()->getLogger()->warning('[AgentConversationInspect] unreadable date-time of a list row', [
                'value' => mb_substr((string)$databaseValue, 0, 40),
                'reason' => $parseFailure::class,
            ]);
            return null;
        }
    }

    /**
     * @param string|null $aggregatedNames lists of names joined by commas, possibly a list of such lists
     * @return string[] the distinct names
     */
    protected function splitDistinctNames(?string $aggregatedNames): array
    {
        if ($aggregatedNames === null || $aggregatedNames === '') {
            return [];
        }
        $names = [];
        foreach (explode(',', $aggregatedNames) as $name) {
            $name = trim($name);
            if ($name !== '') {
                $names[$name] = $name;
            }
        }
        return array_values($names);
    }
}
