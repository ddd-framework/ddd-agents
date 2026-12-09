<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionThread;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessage;
use DDD\Domain\AI\Entities\Connections\AgentConnectionThreadMessages;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadMessageModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Services\DDDService;

/**
 * Reads and writes of {@see AgentConnectionThreadMessage}. Every method is system work of the inbound worker or of an
 * admin route that already checked the connection: the rights restrictions are lifted inside.
 *
 * @method AgentConnectionThreadMessage|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentConnectionThreadMessages findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 */
class AgentConnectionThreadMessagesService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentConnectionThreadMessage::class;

    /** @var int The most characters of a message text kept on the row */
    public const int MAXIMUM_STORED_TEXT_CHARACTERS = 4000;

    public function persistMessage(AgentConnectionThreadMessage $agentConnectionThreadMessage): AgentConnectionThreadMessage
    {
        if ($agentConnectionThreadMessage->text !== null && mb_strlen($agentConnectionThreadMessage->text) > static::MAXIMUM_STORED_TEXT_CHARACTERS) {
            $agentConnectionThreadMessage->text = mb_substr($agentConnectionThreadMessage->text, 0, static::MAXIMUM_STORED_TEXT_CHARACTERS) . ' […]';
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionThreadMessage->update();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentConnectionThreadMessage;
    }

    /** The messages of one author in a thread row that wait for their turn, oldest first */
    public function findWaitingTurnMessages(AgentConnectionThread $agentConnectionThread, int $authorAccountId): AgentConnectionThreadMessages
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreadMessages::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionThreadId = :threadId")->setParameter('threadId', (int)$agentConnectionThread->id)
                ->andWhere("$alias.authorAccountId = :authorAccountId")->setParameter('authorAccountId', $authorAccountId)
                ->andWhere("$alias.triggersTurn = :triggersTurn")->setParameter('triggersTurn', true)
                ->andWhere("$alias.turnClaimedAt IS NULL")
                ->orderBy("$alias.id", 'ASC')
                ->setMaxResults(20);
            return $repository->find($queryBuilder, false) ?? AgentConnectionThreadMessages::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Claims waiting messages for one turn: a conditional UPDATE, so two workers never take the same message.
     *
     * @param int[] $messageIds
     * @return int the messages this call claimed
     */
    public function claimTurnMessages(array $messageIds, DateTime $claimedAt): int
    {
        if ($messageIds === []) {
            return 0;
        }
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentConnectionThreadMessageModel::class . ' threadMessage SET threadMessage.turnClaimedAt = :claimedAt'
            . ' WHERE threadMessage.id IN (:messageIds) AND threadMessage.turnClaimedAt IS NULL'
        );
        $updateQuery->setParameters(['claimedAt' => $claimedAt, 'messageIds' => array_values(array_map('intval', $messageIds))]);
        return (int)$updateQuery->execute();
    }

    /**
     * Marks an open permission card answered: a conditional UPDATE, so of two clicks (two workers, a double click) only
     * one acts. False when the card was answered already.
     */
    public function claimPermissionCardAnswer(AgentConnectionThreadMessage $cardMessage): bool
    {
        $updateQuery = EntityManagerFactory::getInstance()->createQuery(
            'UPDATE ' . DBAgentConnectionThreadMessageModel::class . ' threadMessage SET threadMessage.marker = :answered'
            . ' WHERE threadMessage.id = :messageId AND threadMessage.marker = :open'
        );
        $updateQuery->setParameters([
            'answered' => AgentConnectionThreadMessage::MARKER_PERMISSION_CARD_ANSWERED,
            'messageId' => (int)$cardMessage->id,
            'open' => AgentConnectionThreadMessage::MARKER_PERMISSION_CARD,
        ]);
        if ((int)$updateQuery->execute() !== 1) {
            return false;
        }
        $cardMessage->marker = AgentConnectionThreadMessage::MARKER_PERMISSION_CARD_ANSWERED;
        return true;
    }

    /** Stores which conversation row a message became */
    public function setConversationMessageIndex(AgentConnectionThreadMessage $agentConnectionThreadMessage, ?int $conversationMessageIndex): void
    {
        $agentConnectionThreadMessage->conversationMessageIndex = $conversationMessageIndex;
        $agentConnectionThreadMessage->updatePartialIgnoringRights('conversationMessageIndex');
    }

    /**
     * The newest messages of a channel (one Slack thread, or the channel's top level), newest last: the transcript the
     * classifier reads.
     */
    public function findRecentMessagesOfExternalThread(int $agentConnectionId, string $channelId, ?string $threadId, int $maximumMessages): AgentConnectionThreadMessages
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreadMessages::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $threadAlias = $alias . '_thread';
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->innerJoin("$alias.agentConnectionThread", $threadAlias)
                ->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', $agentConnectionId)
                ->andWhere("$threadAlias.externalChannelId = :channelId")->setParameter('channelId', $channelId);
            if ($threadId === null) {
                $queryBuilder->andWhere("$threadAlias.externalThreadId IS NULL");
            } else {
                $queryBuilder->andWhere("$threadAlias.externalThreadId = :threadId")->setParameter('threadId', $threadId);
            }
            $queryBuilder->orderBy("$alias.id", 'DESC')->setMaxResults(max(1, $maximumMessages * 4));
            $newestFirst = $repository->find($queryBuilder, false) ?? AgentConnectionThreadMessages::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        // one external message is stored once per running row of its thread: keep each message once
        $byExternalMessageId = [];
        foreach ($newestFirst->getElements() as $agentConnectionThreadMessage) {
            $key = (string)($agentConnectionThreadMessage->externalMessageId ?? $agentConnectionThreadMessage->id);
            if (!isset($byExternalMessageId[$key]) && count($byExternalMessageId) < $maximumMessages) {
                $byExternalMessageId[$key] = $agentConnectionThreadMessage;
            }
        }
        $recentMessages = AgentConnectionThreadMessages::newInstance();
        foreach (array_reverse($byExternalMessageId) as $agentConnectionThreadMessage) {
            $recentMessages->add($agentConnectionThreadMessage);
        }
        return $recentMessages;
    }

    /** The turn-starting messages of one author on a connection since `$since` (the hourly limit) */
    public function countTurnMessagesOfAuthorSince(int $agentConnectionId, string $authorExternalUserId, DateTime $since): int
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreadMessages::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->select("COUNT(DISTINCT $alias.externalMessageId)")
                ->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', $agentConnectionId)
                ->andWhere("$alias.authorExternalUserId = :authorExternalUserId")->setParameter('authorExternalUserId', $authorExternalUserId)
                ->andWhere("$alias.triggersTurn = :triggersTurn")->setParameter('triggersTurn', true)
                ->andWhere("$alias.created >= :since")->setParameter('since', $since);
            return (int)$queryBuilder->getQuery()->getSingleScalarResult();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** The messages of thread rows, oldest first (the admin's conversation view) */
    public function findMessagesOfThreads(array $agentConnectionThreadIds, int $maximumMessages = 500): AgentConnectionThreadMessages
    {
        if ($agentConnectionThreadIds === []) {
            return AgentConnectionThreadMessages::newInstance();
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreadMessages::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionThreadId IN (:threadIds)")->setParameter('threadIds', array_values(array_map('intval', $agentConnectionThreadIds)))
                ->orderBy("$alias.id", 'ASC')
                ->setMaxResults($maximumMessages);
            return $repository->find($queryBuilder, false) ?? AgentConnectionThreadMessages::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }
}
