<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnectionThreads;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLegacyDefaultMove;
use DDD\Domain\AI\Entities\Connections\AgentConnectionLegacyDefaultMoves;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPurposePreset;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPurposeBackfill;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeiling;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityLevel;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityLevels;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMainMark;
use DDD\Domain\AI\Entities\Connections\AgentConnectionMainMarks;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionReleaseModel;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionThreadModel;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissions;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAddresses;
use DDD\Domain\Base\Repo\DB\DBEntitySet;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAccountLinks;
use DDD\Domain\AI\Entities\Connections\AgentConnectionReleases;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionModel;
use DDD\Domain\Base\Repo\DB\Doctrine\EntityManagerFactory;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStatusView;
use DDD\Domain\AI\Entities\Connections\AgentConnectionStatusViews;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionConsentRequiredException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionChoiceRequiredException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionApprovalPendingException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionCredentialsUnavailableException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionExpiredException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionGrantRevokedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionInternalFailureException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionMailAttachmentTooLargeException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionResponseTooLargeException;
use DDD\Domain\AI\Exceptions\Evals\EvalOutboundRecipientBlockedException;
use DDD\Infrastructure\Libs\Http\OAuth\OauthTokenRefreshRefusedException;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\OAuthAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\Base\Services\EntitiesService;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChanges;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use DDD\Domain\AI\Services\AgentSpaces\AgentSpaceAnchorsService;
use DDD\Domain\AI\Services\Conversations\AIConversationsService;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Cache\CacheCapabilityUnavailableException;
use DDD\Infrastructure\Services\IssuesLogService;
use Error;
use LogicException;
use Psr\Log\LogLevel;
use Throwable;
use DDD\Domain\AI\Listeners\Connections\AgentConnectionDriveRootsChangedListener;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * The connections: which ones an account may use (its own, and every connection released to a space it works in,
 * system connections included), finding one by the reference a tool names (id or name), the level that applies, creating, pausing and
 * disconnecting, and counting provider errors.
 *
 * An account may hold ANY number of connections of every provider and both modes (owner 2026-11-27); nothing here
 * assumes one per provider. A tool names its connection; without a name the default of the capability is used, and
 * with several and no default the tool asks which one.
 *
 * Host hooks (an application's subclass at the same path): {@see findAgentSpaceIdForSharing()},
 * {@see mayShareToAgentSpace()}, {@see isAccountMemberOfAgentSpace()}, {@see mayShareWholeMyDriveRoot()},
 * {@see findAgentSpaceIdsCoveredByAccountSpacesRelease()}, {@see isAgentSpaceCoveredByAccountSpacesRelease()},
 * {@see findAccountIdsWhoseSpacesMayIncludeAgentSpace()}, {@see findAllMemberAgentSpaceIdsOfAccount()},
 * {@see mayReleaseToAccountSpaces()}.
 *
 * @method AgentConnection|null find(int|string|null $entityId, bool $useEntityRegistrCache = true)
 * @method AgentConnections findAll(?int $offset = null, $limit = null, bool $useEntityRegistrCache = true)
 * @method AgentConnection update(AgentConnection &$entity)
 */
class AgentConnectionsService extends EntitiesService
{
    public const string DEFAULT_ENTITY_CLASS = AgentConnection::class;

    /** @var iterable<AgentConnectionDriveRootsChangedListener> told after a disconnect (a revoked connection's drive spaces go) */
    protected iterable $driveRootsChangedListeners = [];

    /** @param iterable<AgentConnectionDriveRootsChangedListener> $driveRootsChangedListeners */
    #[Required]
    public function setDriveRootsChangedListeners(
        #[AutowireIterator(AgentConnectionDriveRootsChangedListener::TAG)]
        iterable $driveRootsChangedListeners
    ): void {
        $this->driveRootsChangedListeners = $driveRootsChangedListeners;
    }

    /**
     * @var string[] the statuses {@see findUsableConnectionsOfAccount()} answers: the connected ones and those whose state
     * a tool explains (expired, grant revoked at the provider, paused); a tool refuses each that is not CONNECTED with
     * its reason
     */
    public const array USABLE_LIST_STATUSES = [
        AgentConnection::STATUS_CONNECTED, AgentConnection::STATUS_EXPIRED, AgentConnection::STATUS_GRANT_REVOKED, AgentConnection::STATUS_PAUSED,
    ];

    /**
     * Every connection `$accountId` reaches ({@see AgentConnectionReach}: in a conversation only the releases to its
     * space; the management view every member space), of any provider and mode, connected in this stage and with its
     * adapter switched on. Read without rights (the filter is this method's own).
     */
    public function findUsableConnectionsOfAccount(int $accountId, AgentConnectionReach $agentConnectionReach): AgentConnections
    {
        return $this->findConnectionsOfAccountInStatuses($accountId, $agentConnectionReach, static::USABLE_LIST_STATUSES);
    }

    /**
     * The connections `$accountId` reaches, as a person's list shows them: those of
     * {@see findUsableConnectionsOfAccount()} and also a connection in ERROR (shown with its state and the way to
     * connect it again; nothing of it is read). Only for lists: who reads or acts on a connection asks
     * {@see findUsableConnectionsOfAccount()}.
     */
    public function findListedConnectionsOfAccount(int $accountId, AgentConnectionReach $agentConnectionReach): AgentConnections
    {
        return $this->findConnectionsOfAccountInStatuses(
            $accountId,
            $agentConnectionReach,
            [...static::USABLE_LIST_STATUSES, AgentConnection::STATUS_ERROR]
        );
    }

    /**
     * The connections `$accountId` reaches in one of `$statuses` (in this stage, of an enabled provider); the reach
     * as {@see findUsableConnectionsOfAccount()} describes it. Read without rights (the filter is this method's own).
     *
     * @param string[] $statuses
     */
    protected function findConnectionsOfAccountInStatuses(int $accountId, AgentConnectionReach $agentConnectionReach, array $statuses): AgentConnections
    {
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
        $usableConnections = AgentConnections::newInstance();
        if (!$agentConnectionsConfiguration->isEnabled()) {
            return $usableConnections;
        }
        $currentStage = $agentConnectionsConfiguration->getCurrentStage();
        $enabledProviders = $agentConnectionsConfiguration->getEnabledProviders();
        // the connections the account owns, plus those released to a space the account is a member of: membership is
        // asked once per released space, then one query loads the candidates (no per-row release queries)
        $admittedAgentSpaceIds = array_values(array_filter($this->findSpaceIdsWithActiveReleases(), static fn(int $releasedAgentSpaceId): bool => $agentConnectionReach->admitsReleaseTo($releasedAgentSpaceId)));
        $memberAgentSpaceIds = $admittedAgentSpaceIds !== [] ? $this->findMemberAgentSpaceIds($accountId, $admittedAgentSpaceIds) : [];
        // the connections released to every space of an account that covers a member space of the reach
        $accountSpacesConnectionIds = $this->findConnectionIdsReachedThroughAccountSpacesReleases($accountId, $agentConnectionReach);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnections::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $reachCondition = "($alias.accountId = :accountId AND $alias.ownership = :accountGranted)";
            $queryBuilder->setParameter('accountId', $accountId)->setParameter('accountGranted', AgentConnection::OWNERSHIP_ACCOUNT_GRANTED);
            if ($agentConnectionReach->originChatConversationId !== null) {
                // a chat conversation (Slack) reaches the connection it runs on, without a space: the agent reads and
                // posts where the person wrote to it (its own thread, its files). Only the account whose conversation
                // it is; the connection's capability levels still apply, no other connection of a space comes along
                $reachCondition .= " OR $alias.id IN (SELECT originThread.agentConnectionId FROM " . DBAgentConnectionThreadModel::class
                    . ' originThread WHERE originThread.aiConversationId = :originConversationId AND originThread.openedByAccountId = :accountId)';
                $queryBuilder->setParameter('originConversationId', $agentConnectionReach->originChatConversationId);
            }
            if ($memberAgentSpaceIds !== []) {
                $reachCondition .= " OR $alias.id IN (SELECT memberRelease.agentConnectionId FROM " . DBAgentConnectionReleaseModel::class
                    . ' memberRelease WHERE memberRelease.agentSpaceId IN (:memberAgentSpaceIds) AND memberRelease.revokedAt IS NULL)';
                $queryBuilder->setParameter('memberAgentSpaceIds', $memberAgentSpaceIds);
            }
            if ($accountSpacesConnectionIds !== []) {
                $reachCondition .= " OR $alias.id IN (:accountSpacesConnectionIds)";
                $queryBuilder->setParameter('accountSpacesConnectionIds', $accountSpacesConnectionIds);
            }
            $queryBuilder->andWhere($reachCondition)
                ->andWhere("$alias.status IN (:usableStatuses)")
                ->setParameter('usableStatuses', $statuses)
                ->andWhere("$alias.environment = :currentStage")->setParameter('currentStage', $currentStage)
                ->andWhere("$alias.provider IN (:enabledProviders)")->setParameter('enabledProviders', $enabledProviders !== [] ? $enabledProviders : ['-'])
                ->orderBy("$alias.id", 'ASC');
            $candidateConnections = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        foreach ($candidateConnections?->getElements() ?? [] as $agentConnection) {
            $usableConnections->add($agentConnection);
        }
        return $usableConnections;
    }

    /**
     * How `$accountId` reaches the connection; null = not at all. Mode 1: its owner (by `accountId`) always; anyone
     * else only through an active release to a space the account is a member of. Mode 2 (system connections): ONLY
     * through an active release. Membership is the application's answer ({@see isAccountMemberOfAgentSpace()}, fail
     * closed); the space of a conversation alone grants nothing, and in a conversation only a release to its own space
     * counts ({@see AgentConnectionReach}). Of several releases the one with the highest ceiling for `$capability` wins
     * (without a capability: the first that reaches). A reach that names a drive root
     * ({@see AgentConnectionReach::$driveRootItemId}) counts only the releases whose roots hold it.
     */
    public function getAccessOfAccount(AgentConnection $agentConnection, int $accountId, AgentConnectionReach $agentConnectionReach, ?string $capability = null): ?AgentConnectionAccess
    {
        // the owner's own access holds only where nobody else reads; in a conversation others read only a release to
        // that conversation's space counts (below)
        if (!$agentConnection->isAgentOwned() && $agentConnection->accountId !== null && (int)$agentConnection->accountId === $accountId
            && ($agentConnectionReach->acrossMemberSpaces || $agentConnectionReach->aIConversationId === null
                || !$this->isConversationSharedWithOthers($agentConnectionReach->aIConversationId, $agentConnection))) {
            return AgentConnectionAccess::asOwner();
        }
        // the owner's explicit request for ONE creating or sending step (no release): only the owner of a personal
        // connection, only the connection the call named, only with the switch on (mayUseOnOwnerRequest())
        if ($agentConnectionReach->ownerRequestedConnectionId !== null && isset($agentConnection->id)
            && $agentConnectionReach->ownerRequestedConnectionId === (int)$agentConnection->id
            && ($capability === null || $capability === $agentConnectionReach->ownerRequestedCapability)
            && $agentConnectionReach->ownerRequestedCapability !== null && $agentConnectionReach->ownerRequestedOperation !== null
            && $this->mayUseOnOwnerRequest($agentConnection, $agentConnectionReach->ownerRequestedCapability, $agentConnectionReach->ownerRequestedOperation, $agentConnectionReach, $accountId)
        ) {
            return AgentConnectionAccess::asOwnerRequest($agentConnectionReach->ownerRequestedCapability, $agentConnectionReach->ownerRequestedOperation);
        }
        $bestAccess = null;
        $candidateReleases = [];
        // a release to every space of an account counts as a release to each space it covers (projected, the space's own
        // release wins there); the stored row of that kind has no space and never counts itself
        foreach ($this->findEffectiveReleasesOfConnectionForReach($agentConnection, $agentConnectionReach)->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->agentSpaceId !== null
                && $agentConnectionReach->admitsReleaseTo((int)$agentConnectionRelease->agentSpaceId)) {
                $candidateReleases[] = $agentConnectionRelease;
            }
        }
        // membership asked once for every released space (bulk hook)
        $memberAgentSpaceIds = $candidateReleases !== [] ? $this->findMemberAgentSpaceIds($accountId, array_values(array_unique(array_map(
            static fn(AgentConnectionRelease $agentConnectionRelease): int => (int)$agentConnectionRelease->agentSpaceId,
            $candidateReleases
        )))) : [];
        foreach ($candidateReleases as $agentConnectionRelease) {
            if (!in_array((int)$agentConnectionRelease->agentSpaceId, $memberAgentSpaceIds, true)) {
                continue;
            }
            $candidateAccess = AgentConnectionAccess::throughRelease($agentConnectionRelease);
            // a person's request for one drive root: only a release whose roots hold it is a candidate (no roots = it
            // does not hold it), so a second release with other roots keeps its own level
            if ($agentConnectionReach->driveRootItemId !== null
                && !in_array($agentConnectionReach->driveRootItemId, $candidateAccess->getAllowedBoundaryValues($agentConnection, AgentConnectionDriveScopeService::BOUNDARY_KIND_FOLDER) ?? [], true)) {
                continue;
            }
            if ($bestAccess === null || ($capability !== null && AgentConnectionPermission::rankOfLevel($candidateAccess->getCeiling($capability)) > AgentConnectionPermission::rankOfLevel($bestAccess->getCeiling($capability)))) {
                $bestAccess = $candidateAccess;
            }
        }
        // the conversation's own chat connection: asked only for a reach of a chat turn (never a database read for any
        // other call), only where nothing else reaches and only for the CHAT capability (the access gives nothing else)
        if ($bestAccess === null && $agentConnectionReach->originChatConversationId !== null && !$agentConnectionReach->acrossMemberSpaces
            && ($capability === null || $capability === AgentConnectionPermission::CAPABILITY_CHAT)
            && $this->isOriginChatConnectionOfConversation($agentConnection, $accountId, $agentConnectionReach->originChatConversationId)) {
            return AgentConnectionAccess::asOriginChat();
        }
        return $bestAccess;
    }

    /**
     * Whether channel and thread are where the conversation of `$accountId` runs now: a running (not ended) THREAD row
     * with this thread, a running CHANNEL or DIRECT row with this channel and no thread (top level). An ended row (cooled
     * down, its channel's space or audience changed) is no longer the conversation's own thread.
     */
    public function isOwnChatThreadOfConversation(AgentConnection $agentConnection, int $aIConversationId, int $accountId, string $channelId, ?string $threadId): bool
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreads::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :conversationId")->setParameter('conversationId', $aIConversationId)
                ->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id)
                ->andWhere("$alias.openedByAccountId = :accountId")->setParameter('accountId', $accountId)
                ->andWhere("$alias.externalChannelId = :channelId")->setParameter('channelId', $channelId);
            // before the DDL of 0.33 a row has no end (every row runs, as in 0.32)
            /** @var AgentConnectionChatSchemaService $agentConnectionChatSchemaService */
            $agentConnectionChatSchemaService = DDDService::instance()->getService(AgentConnectionChatSchemaService::class);
            if (!$agentConnectionChatSchemaService->isMissingColumnOfModel(DBAgentConnectionThreadModel::class, 'endedAt')) {
                $queryBuilder->andWhere("$alias.endedAt IS NULL");
            }
            foreach ($repository->find($queryBuilder, false)?->getElements() ?? [] as $agentConnectionThread) {
                $rowThreadId = $agentConnectionThread->externalThreadId;
                if ($rowThreadId === null ? ($threadId === null || $threadId === '') : $rowThreadId === $threadId) {
                    return true;
                }
            }
            return false;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** @return string[] the channels the conversation runs in on this connection (its chat thread rows) */
    public function findOriginChannelIdsOfConversation(AgentConnection $agentConnection, int $aIConversationId): array
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreads::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.aiConversationId = :conversationId")->setParameter('conversationId', $aIConversationId)
                ->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id);
            $channelIds = [];
            foreach ($repository->find($queryBuilder, false)?->getElements() ?? [] as $agentConnectionThread) {
                if ($agentConnectionThread->externalChannelId !== null) {
                    $channelIds[$agentConnectionThread->externalChannelId] = $agentConnectionThread->externalChannelId;
                }
            }
            return array_values($channelIds);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Whether the conversation of `$accountId` runs on this chat connection (a Slack thread, channel or direct
     * conversation the account opened): the agent then reads and posts there with the CHAT capability, without a space
     * ({@see AgentConnectionAccess::asOriginChat()})
     */
    public function isOriginChatConnectionOfConversation(AgentConnection $agentConnection, int $accountId, int $aIConversationId): bool
    {
        if (!isset($agentConnection->id)) {
            return false;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreads::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->select("COUNT($alias.id)")
                ->andWhere("$alias.aiConversationId = :conversationId")->setParameter('conversationId', $aIConversationId)
                ->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id)
                ->andWhere("$alias.openedByAccountId = :accountId")->setParameter('accountId', $accountId);
            return (int)$queryBuilder->getQuery()->getSingleScalarResult() > 0;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The level `$accountId` may use for `$capability`: the connection's level, capped by what the application allows
     * ({@see findHighestAllowedLevel()}) and by the release's ceiling for that capability. OFF when not offered, not
     * released or not reachable.
     */
    public function getEffectiveLevel(AgentConnection $agentConnection, string $capability, int $accountId, AgentConnectionReach $agentConnectionReach): string
    {
        $agentConnectionAccess = $this->getAccessOfAccount($agentConnection, $accountId, $agentConnectionReach, $capability);
        if ($agentConnectionAccess === null) {
            return AgentConnectionPermission::LEVEL_OFF;
        }
        $level = AgentConnectionPermission::LEVEL_OFF;
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability === $capability) {
                $level = $agentConnectionPermission->level;
            }
        }
        $level = AgentConnectionPermission::lowerLevel($level, $this->findHighestAllowedLevel($agentConnection, $capability));
        $level = AgentConnectionPermission::lowerLevel($level, $agentConnectionAccess->getCeiling($capability));
        // "SEND_BY_RULE" is never offered for a personal account in a space: through a
        // release it holds at most "… with approval", whatever ceiling a release stored
        if ($agentConnectionAccess->kind === AgentConnectionAccess::KIND_RELEASE && $this->findPurposeOfConnection($agentConnection) === AgentConnection::PURPOSE_PERSONAL) {
            $level = AgentConnectionPermission::lowerLevel($level, static::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE);
        }
        return $level;
    }

    /** @var string The highest level a personal connection holds in a space (never "SEND_BY_RULE") */
    public const string HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE = AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL;

    // ---- purpose, approver rule, the owner's request (the permissions release) ----

    /**
     * What the connection is for: its stored purpose; a row without one (a row of before, or a host before the DDL)
     * reads the purpose its ownership stands for (ACCOUNT_GRANTED PERSONAL, AGENT_OWNED AGENT), so nothing depends on
     * the data step. Null only for a new connection that waits for its person's choice ({@see isPurposeChoicePending()}).
     */
    public function findPurposeOfConnection(AgentConnection $agentConnection): ?string
    {
        if ($this->isPurposeChoicePending($agentConnection)) {
            return null;
        }
        $storedPurpose = $this->getPermissionsSchemaService()->hasConnectionPermissionColumns() ? $agentConnection->purpose : null;
        if ($storedPurpose !== null && in_array($storedPurpose, AgentConnection::PURPOSES, true)) {
            return $storedPurpose;
        }
        return static::findPurposeOfOwnership($agentConnection);
    }

    /** The purpose a connection's ownership stands for: AGENT_OWNED AGENT, else PERSONAL (a row without a stored purpose) */
    public static function findPurposeOfOwnership(AgentConnection $agentConnection): string
    {
        return $agentConnection->isAgentOwned() ? AgentConnection::PURPOSE_AGENT : AgentConnection::PURPOSE_PERSONAL;
    }

    /** Whether a person confirmed the purpose (before the DDL: never; the screens show "not sorted yet") */
    public function isPurposeConfirmed(AgentConnection $agentConnection): bool
    {
        return $this->getPermissionsSchemaService()->hasConnectionPermissionColumns() && $agentConnection->purposeConfirmedAt !== null;
    }

    /** Whether the connection stores its own approver rule (else the purpose's default holds) */
    public function hasStoredApproverRule(AgentConnection $agentConnection): bool
    {
        return $this->getPermissionsSchemaService()->hasConnectionPermissionColumns() && $agentConnection->approverRule !== null;
    }

    /** The purpose whose preset the connection last took; null when none (a connection of before) */
    public function findPresetPurposeOfConnection(AgentConnection $agentConnection): ?string
    {
        return $this->getPermissionsSchemaService()->hasConnectionPermissionColumns() ? $agentConnection->presetPurpose : null;
    }

    /**
     * HOST HOOK: the name of an account as the permission screens show it (the owner of a connection, the person who
     * changed something). Default: "Account #<id>". Since the permissions release.
     */
    public function describeAccount(int $accountId): string
    {
        return 'Account #' . $accountId;
    }

    /**
     * Whether nobody chose the purpose of a new connection yet ({@see AgentConnection::PURPOSE_PENDING}): it is not used
     * until a person does. A row of before (no stored purpose) is never pending.
     */
    public function isPurposeChoicePending(AgentConnection $agentConnection): bool
    {
        return $this->getPermissionsSchemaService()->hasConnectionPermissionColumns() && $agentConnection->purpose === AgentConnection::PURPOSE_PENDING;
    }

    /** Who approves a step another person asked for: the stored rule, else the purpose's default */
    public function findApproverRuleOfConnection(AgentConnection $agentConnection): string
    {
        $approverRule = $this->getPermissionsSchemaService()->hasConnectionPermissionColumns() ? $agentConnection->approverRule : null;
        if ($approverRule !== null && in_array($approverRule, AgentConnection::APPROVER_RULES, true)) {
            return $approverRule;
        }
        $purpose = $this->findPurposeOfConnection($agentConnection) ?? AgentConnection::PURPOSE_PERSONAL;
        return AgentConnectionsConfiguration::current()->getPurposePreset($purpose)->approverRule;
    }

    /** Whether the switch "on your explicit request" is on: only a personal connection; null = the preset's default */
    public function isOwnerRequestAllowed(AgentConnection $agentConnection): bool
    {
        if ($agentConnection->isAgentOwned() || $agentConnection->accountId === null || $this->findPurposeOfConnection($agentConnection) !== AgentConnection::PURPOSE_PERSONAL) {
            return false;
        }
        $storedSwitch = $this->getPermissionsSchemaService()->hasConnectionPermissionColumns() ? $agentConnection->ownerRequestAllowed : null;
        return $storedSwitch ?? AgentConnectionsConfiguration::current()->getPurposePreset(AgentConnection::PURPOSE_PERSONAL)->ownerRequestAllowed;
    }

    /**
     * Host hook: whether the owner's explicit request may use the connection for one `$operation` of `$capability`
     * here (no release). Default: a personal connection, the acting account owns it, the switch is on, the operation
     * creates or sends something new. A host forbids the path or narrows it (a capability, a space) in its subclass.
     */
    public function mayUseOnOwnerRequest(AgentConnection $agentConnection, string $capability, string $operation, AgentConnectionReach $agentConnectionReach, int $accountId): bool
    {
        return !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null && (int)$agentConnection->accountId === $accountId
            && in_array($operation, AgentConnectionAccess::OWNER_REQUEST_OPERATIONS, true)
            && $this->isOwnerRequestAllowed($agentConnection);
    }

    /**
     * Another connection with the purpose AGENT that `$accountId` reaches in this reach at `$neededLevel` or more for
     * `$capability` (the way out a refusal names first); null when there is none
     */
    public function findAgentConnectionThatMay(AgentConnection $refusedConnection, string $capability, string $neededLevel, int $accountId, AgentConnectionReach $agentConnectionReach): ?AgentConnection
    {
        foreach ($this->findUsableConnectionsOfAccount($accountId, $agentConnectionReach)->getElements() as $candidateConnection) {
            if ((int)$candidateConnection->id === (int)$refusedConnection->id || $candidateConnection->status !== AgentConnection::STATUS_CONNECTED
                || $this->findPurposeOfConnection($candidateConnection) !== AgentConnection::PURPOSE_AGENT) {
                continue;
            }
            if (AgentConnectionPermission::rankOfLevel($this->getEffectiveLevel($candidateConnection, $capability, $accountId, $agentConnectionReach)) >= AgentConnectionPermission::rankOfLevel($neededLevel)) {
                return $candidateConnection;
            }
        }
        return null;
    }

    /** @var string The trigger the next history entries of this service carry (a caller sets it around its change) */
    protected string $permissionChangeTrigger = AgentConnectionPermissionChange::TRIGGER_SETTINGS;

    /** While true, a revoke is part of a replaced release (the release writes its own history entries) */
    protected bool $isReplacingRelease = false;

    /** Sets the trigger of the history entries of the changes that follow; returns the previous one (to restore) */
    public function usePermissionChangeTrigger(string $trigger): string
    {
        $previousTrigger = $this->permissionChangeTrigger;
        $this->permissionChangeTrigger = $trigger;
        return $previousTrigger;
    }

    public function getPermissionChangeTrigger(): string
    {
        return $this->permissionChangeTrigger;
    }

    protected function recordPermissionChange(AgentConnection $agentConnection, string $kind, ?string $capability, ?int $agentSpaceId, ?string $fromValue, ?string $toValue, ?int $changedByAccountId, ?string $note = null, bool $hasEffect = true): void
    {
        $this->getPermissionChangesService()->recordChange($agentConnection, $kind, $capability, $agentSpaceId, $fromValue, $toValue, $this->permissionChangeTrigger, $changedByAccountId, $note, $hasEffect);
    }

    /** The value of a release's capability in the history: OFF, FOLLOWS_CONNECTION or the stored ceiling */
    public static function describeReleaseValue(?AgentConnectionRelease $agentConnectionRelease, string $capability): string
    {
        if ($agentConnectionRelease === null) {
            return AgentConnectionPermissionChangesService::VALUE_NOT_RELEASED;
        }
        $ceiling = $agentConnectionRelease->getCeilingOfCapability($capability);
        return $ceiling === AgentConnectionRelease::CEILING_AS_CONNECTION ? AgentConnectionPermissionChangesService::VALUE_FOLLOWS_CONNECTION : $ceiling;
    }

    /**
     * The main connection after a release: a connection with the purpose AGENT becomes the main one
     * of every capability it is released for in the space, unless another AGENT connection already is; a TEAM
     * connection only where no main exists and no AGENT connection is released for the capability. A personal
     * connection never becomes main by itself.
     */
    protected function applyMainRuleOfPurposeAfterRelease(AgentConnection $agentConnection, AgentConnectionRelease $agentConnectionRelease, int $changedByAccountId): void
    {
        $purpose = $this->findPurposeOfConnection($agentConnection);
        if ($purpose === null || $agentConnectionRelease->agentSpaceId === null) {
            return;
        }
        $becomesMain = AgentConnectionsConfiguration::current()->getPurposePreset($purpose)->becomesMain;
        if ($becomesMain === AgentConnectionPurposePreset::MAIN_NEVER || $purpose === AgentConnection::PURPOSE_PERSONAL) {
            return;
        }
        $agentSpaceId = (int)$agentConnectionRelease->agentSpaceId;
        foreach (($agentConnectionRelease->capabilityCeilings ?? null)?->getElements() ?? [] as $capabilityCeiling) {
            $capability = (string)$capabilityCeiling->capability;
            if ($capabilityCeiling->level === AgentConnectionPermission::LEVEL_OFF || $agentConnectionRelease->isMainForCapability($capability)) {
                continue;
            }
            $currentMainIsAgent = false;
            $hasMain = false;
            $agentReleasedHere = false;
            foreach ($this->findEffectiveReleasesToAgentSpace($agentSpaceId)->getElements() as $otherRelease) {
                if ((int)$otherRelease->agentConnectionId === (int)$agentConnection->id || $otherRelease->getCeilingOfCapability($capability) === AgentConnectionPermission::LEVEL_OFF) {
                    continue;
                }
                $otherConnection = $this->findIgnoringRights((int)$otherRelease->agentConnectionId);
                $otherIsAgent = $otherConnection !== null && $this->findPurposeOfConnection($otherConnection) === AgentConnection::PURPOSE_AGENT;
                $agentReleasedHere = $agentReleasedHere || $otherIsAgent;
                if ($otherRelease->isMainForCapability($capability)) {
                    $hasMain = true;
                    $currentMainIsAgent = $otherIsAgent;
                }
            }
            $makeMain = $becomesMain === AgentConnectionPurposePreset::MAIN_ALWAYS ? !$currentMainIsAgent : (!$hasMain && !$agentReleasedHere);
            if ($makeMain) {
                $this->setMainConnectionOfAgentSpace($agentConnection, $agentSpaceId, $capability, true, $changedByAccountId);
            }
        }
    }

    protected function getPermissionsSchemaService(): AgentConnectionPermissionsSchemaService
    {
        /** @var AgentConnectionPermissionsSchemaService $permissionsSchemaService */
        $permissionsSchemaService = DDDService::instance()->getService(AgentConnectionPermissionsSchemaService::class);
        return $permissionsSchemaService;
    }

    protected function getPermissionChangesService(): AgentConnectionPermissionChangesService
    {
        /** @var AgentConnectionPermissionChangesService $permissionChangesService */
        $permissionChangesService = DDDService::instance()->getService(AgentConnectionPermissionChangesService::class);
        return $permissionChangesService;
    }

    /**
     * The highest level the application allows for `$capability` on this connection: the configured
     * `capabilityLevelCeilings`, lowered by those of the connection's adapter
     * (see {@see AgentConnectionsConfiguration::getCapabilityLevelCeiling()}). OFF = not
     * offered. Enforced on connect, reconsent, {@see setLevel()} and every release, and applied at read time to a level
     * stored before the limit existed. An application with a rule per provider, ownership or account overrides this
     * method at the same path.
     */
    public function findHighestAllowedLevel(AgentConnection $agentConnection, string $capability): string
    {
        return AgentConnectionsConfiguration::current()->getCapabilityLevelCeiling($capability, isset($agentConnection->provider) ? (string)$agentConnection->provider : null);
    }

    /** `$capabilityCeilings` with every ceiling lowered to what the application allows ({@see findHighestAllowedLevel()}) */
    public function capCeilingsToAllowedLevels(AgentConnection $agentConnection, AgentConnectionCapabilityCeilings $capabilityCeilings): AgentConnectionCapabilityCeilings
    {
        $ceilingsByCapability = [];
        foreach ($capabilityCeilings->getElements() as $capabilityCeiling) {
            $capability = (string)$capabilityCeiling->capability;
            $ceilingsByCapability[$capability] = AgentConnectionPermission::lowerLevel((string)$capabilityCeiling->level, $this->findHighestAllowedLevel($agentConnection, $capability));
        }
        return AgentConnectionCapabilityCeilings::fromLevelsByCapability($ceilingsByCapability);
    }

    /**
     * Why `$capability` is lower here than the connection allows, as a line of facts (the reason and what helps) that
     * the model passes on to the owner and a screen shows; null when it is not lower. It carries no instruction to the
     * model: `listConnections` is screened, and how to pass the line on is its platform note
     * ({@see \DDD\Presentation\Mcp\Client\Connections\Dtos\AgentConnectionsListMcpResponseDto::LOWER_LEVEL_NOTE_GUIDANCE_LINE}). The reasons, in the order they are checked: the connection is only for its owner and this
     * conversation is read by others (a shared space or a chat thread); no release reaches this space for this
     * account; the release that reaches it caps the capability. Each names what helps, in the application's names of
     * the two visibility options ({@see getOwnerFacingText()} keys `visibility.ownerOnly`, `visibility.agentSpace`),
     * so the agent never answers "someone must switch file access on".
     */
    public function explainLowerLevel(AgentConnection $agentConnection, string $capability, int $accountId, AgentConnectionReach $agentConnectionReach): ?string
    {
        $configuredLevel = AgentConnectionPermission::LEVEL_OFF;
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability === $capability) {
                $configuredLevel = (string)$agentConnectionPermission->level;
            }
        }
        $effectiveLevel = $this->getEffectiveLevel($agentConnection, $capability, $accountId, $agentConnectionReach);
        if (AgentConnectionPermission::rankOfLevel($effectiveLevel) >= AgentConnectionPermission::rankOfLevel($configuredLevel)) {
            return null;
        }
        $gapText = sprintf('%s is %s in the connection settings but %s here: ', $capability, $configuredLevel, $effectiveLevel);
        $ownerOnlyName = $this->getOwnerFacingText('visibility.ownerOnly', 'Only for me');
        $agentSpaceName = $this->getOwnerFacingText('visibility.agentSpace', 'For the space');
        $isOwnerOfConnection = !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null && (int)$agentConnection->accountId === $accountId;
        $agentConnectionAccess = $this->getAccessOfAccount($agentConnection, $accountId, $agentConnectionReach, $capability);
        if ($agentConnectionAccess === null && $isOwnerOfConnection && $agentConnectionReach->aIConversationId !== null) {
            $audienceDescription = $this->isSharedChatThread($agentConnectionReach->aIConversationId)
                ? 'a chat thread others read'
                : $this->describeConversationAudience($agentConnectionReach->aIConversationId);
            return $gapText . sprintf(
                'the connection is "%s" (visibility OWNER_ONLY) and this conversation is in %s. What helps: continue in their personal space, or set the connection to "%s" in the connection settings.',
                $ownerOnlyName,
                $audienceDescription,
                $agentSpaceName
            );
        }
        if ($agentConnectionAccess === null) {
            return $gapText . sprintf(
                'the connection is not released to this space for this account. What helps: its owner sets it to "%s" in the connection settings.',
                $agentSpaceName
            );
        }
        $highestAllowedLevel = $this->findHighestAllowedLevel($agentConnection, $capability);
        if ($effectiveLevel === $highestAllowedLevel
            && AgentConnectionPermission::rankOfLevel($highestAllowedLevel) < AgentConnectionPermission::rankOfLevel($configuredLevel)) {
            // the application's limit, not the release: nobody can raise it in the connection settings
            return $gapText . sprintf(
                'this application allows %s at most %s; no setting of the connection raises it.',
                $capability,
                $highestAllowedLevel
            );
        }
        if ($agentConnectionAccess->kind === AgentConnectionAccess::KIND_ORIGIN_CHAT) {
            // the conversation came in through this chat connection and reaches it only as such: CHAT, nothing else
            return $gapText . sprintf(
                'this conversation reaches the connection only as the chat connection it came in through, which gives CHAT only. What helps: its owner shares %s with this conversation\'s space ("%s") in the connection settings; raising the connection\'s own level alone does not lift this limit.',
                $capability,
                $agentSpaceName
            );
        }
        $releaseCeiling = $agentConnectionAccess->getCeiling($capability);
        if ($releaseCeiling === AgentConnectionPermission::LEVEL_OFF) {
            // released to the space, but not for this capability: the release decides, not the connection's level
            $sharedCapabilities = static::describeSharedCapabilitiesOfRelease($agentConnectionAccess->agentConnectionRelease);
            return $gapText . sprintf(
                'the connection is shared with this space ("%s") without %s%s. What helps: its owner also shares %s with the space in the connection settings; raising the connection\'s own level alone does not lift this limit.',
                $agentSpaceName,
                $capability,
                $sharedCapabilities !== '' ? ' (it shares ' . $sharedCapabilities . ' there)' : '',
                $capability
            );
        }
        return $gapText . sprintf(
            'the release of the connection to this space ("%s") allows %s at most %s. What helps: the connection\'s owner raises that limit of the release in the connection settings; raising the connection\'s own level alone does not lift this limit.',
            $agentSpaceName,
            $capability,
            $releaseCeiling
        );
    }

    /** What a release shares, as "FILES at READ, CHAT at SEND_BY_RULE" (capabilities at OFF left out); empty without a release */
    protected static function describeSharedCapabilitiesOfRelease(?AgentConnectionRelease $agentConnectionRelease): string
    {
        $sharedCapabilities = [];
        foreach (($agentConnectionRelease?->capabilityCeilings ?? null)?->getElements() ?? [] as $capabilityCeiling) {
            if ($capabilityCeiling->level !== AgentConnectionPermission::LEVEL_OFF) {
                $sharedCapabilities[] = $capabilityCeiling->capability . ' at ' . $capabilityCeiling->level;
            }
        }
        return implode(', ', $sharedCapabilities);
    }

    public function findActiveReleasesOfConnection(AgentConnection $agentConnection): AgentConnectionReleases
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionReleases::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id)
                ->andWhere("$alias.revokedAt IS NULL");
            return $repository->find($queryBuilder, false) ?? AgentConnectionReleases::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** @return int[] the agent spaces that hold at least one active release */
    protected function findSpaceIdsWithActiveReleases(): array
    {
        $selectQuery = EntityManagerFactory::getInstance()->createQuery(
            'SELECT DISTINCT activeRelease.agentSpaceId FROM ' . DBAgentConnectionReleaseModel::class . ' activeRelease'
            . ' WHERE activeRelease.revokedAt IS NULL AND activeRelease.agentSpaceId IS NOT NULL'
        );
        $agentSpaceIds = [];
        foreach ($selectQuery->getScalarResult() as $resultRow) {
            $agentSpaceIds[] = (int)$resultRow['agentSpaceId'];
        }
        return $agentSpaceIds;
    }

    /**
     * The releases that hold for the connection, per space: the stored active releases to one space, and the active
     * release to every space of an account ({@see AgentConnectionRelease::TARGET_ACCOUNT_SPACES}) projected onto each
     * space it covers now ({@see AgentConnectionRelease::projectedToAgentSpace()}), except a space with an active
     * release of the whole connection of its own: that one defines the space (precedence, both directions). A release
     * for drive roots only does not shadow the projection. The stored row of the account-spaces release is not part of
     * the answer. Stored releases first, then the projections. Read only: a projection is never written.
     *
     * A space where the connection's root is the whole My Drive and the host does not allow that root there
     * ({@see isWholeMyDriveRootShareableToAgentSpace()}) gets no projection, and while a root of the whole account
     * stands ({@see hasWholeAccountDriveRoot()}) no space does (fail closed: a space created after the root was added).
     *
     * @param int|null $onlyAgentSpaceId only the releases that hold in this space; the account-spaces release is then
     *     tested for this one space ({@see isAgentSpaceCoveredByAccountSpacesRelease()}) instead of listing its spaces
     */
    public function findEffectiveReleasesOfConnection(AgentConnection $agentConnection, ?int $onlyAgentSpaceId = null): AgentConnectionReleases
    {
        $effectiveReleases = AgentConnectionReleases::newInstance();
        $definedAgentSpaceIds = [];
        $accountSpacesReleases = [];
        foreach ($this->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->isToAccountSpaces()) {
                $accountSpacesReleases[] = $agentConnectionRelease;
                continue;
            }
            if ($onlyAgentSpaceId !== null && (int)$agentConnectionRelease->agentSpaceId !== $onlyAgentSpaceId) {
                continue;
            }
            $effectiveReleases->add($agentConnectionRelease);
            if (!$agentConnectionRelease->isDriveRootsOnly() && $agentConnectionRelease->agentSpaceId !== null) {
                $definedAgentSpaceIds[(int)$agentConnectionRelease->agentSpaceId] = true;
            }
        }
        // a root of the whole account stays with its owner: no space is covered while it stands (fail closed)
        if ($accountSpacesReleases !== [] && $this->hasWholeAccountDriveRoot($agentConnection)) {
            $accountSpacesReleases = [];
        }
        foreach ($accountSpacesReleases as $accountSpacesRelease) {
            if ($onlyAgentSpaceId !== null) {
                $coveredAgentSpaceIds = !isset($definedAgentSpaceIds[$onlyAgentSpaceId]) && $this->coversAgentSpace($agentConnection, $accountSpacesRelease, $onlyAgentSpaceId)
                    ? [$onlyAgentSpaceId]
                    : [];
            } else {
                $coveredAgentSpaceIds = $this->findCoveredAgentSpaceIds($agentConnection, $accountSpacesRelease);
            }
            foreach ($coveredAgentSpaceIds as $coveredAgentSpaceId) {
                if (isset($definedAgentSpaceIds[$coveredAgentSpaceId])
                    || ($this->hasWholeMyDriveRoot($agentConnection)
                        && !$this->isWholeMyDriveRootShareableToAgentSpace($agentConnection, $coveredAgentSpaceId, (int)$accountSpacesRelease->findAccountIdWhoseSpacesAreCovered()))) {
                    continue;
                }
                // one release per space: a second account-spaces release (none is written, see releaseToAccountSpaces()) adds nothing
                $definedAgentSpaceIds[$coveredAgentSpaceId] = true;
                $projectedRelease = $accountSpacesRelease->projectedToAgentSpace($coveredAgentSpaceId);
                $effectiveReleases->add($projectedRelease);
            }
        }
        return $effectiveReleases;
    }

    /**
     * {@see findEffectiveReleasesOfConnection()} for what a reach admits: every space for a management view, the reach's
     * space in a conversation or a trigger, and without a space only the stored releases (none of which a reach without
     * a space admits)
     */
    public function findEffectiveReleasesOfConnectionForReach(AgentConnection $agentConnection, AgentConnectionReach $agentConnectionReach): AgentConnectionReleases
    {
        if ($agentConnectionReach->acrossMemberSpaces) {
            return $this->findEffectiveReleasesOfConnection($agentConnection);
        }
        if ($agentConnectionReach->agentSpaceId !== null) {
            return $this->findEffectiveReleasesOfConnection($agentConnection, $agentConnectionReach->agentSpaceId);
        }
        return $this->findActiveReleasesOfConnection($agentConnection);
    }

    /**
     * The releases that hold in one agent space, of every connection: the stored active releases to it
     * ({@see findActiveReleasesToAgentSpace()}) and the projection of every active release to every space of an account
     * that covers it, unless the same connection has a release of the whole connection to that space. Without rights.
     * One-space read: the coverage is asked with {@see isAgentSpaceCoveredByAccountSpacesRelease()} only, for the
     * releases of the accounts {@see findAccountIdsWhoseSpacesMayIncludeAgentSpace()} names (null: every such release).
     */
    public function findEffectiveReleasesToAgentSpace(int $agentSpaceId): AgentConnectionReleases
    {
        $effectiveReleases = AgentConnectionReleases::newInstance();
        $definedConnectionIds = [];
        foreach ($this->findActiveReleasesToAgentSpace($agentSpaceId)->getElements() as $agentConnectionRelease) {
            $effectiveReleases->add($agentConnectionRelease);
            if (!$agentConnectionRelease->isDriveRootsOnly()) {
                $definedConnectionIds[(int)$agentConnectionRelease->agentConnectionId] = true;
            }
        }
        foreach ($this->findActiveAccountSpacesReleases($this->findAccountIdsWhoseSpacesMayIncludeAgentSpaceFailingClosed($agentSpaceId))->getElements() as $accountSpacesRelease) {
            $releaseConnectionId = (int)$accountSpacesRelease->agentConnectionId;
            if (isset($definedConnectionIds[$releaseConnectionId])) {
                continue;
            }
            $releaseConnection = $this->findIgnoringRights($releaseConnectionId);
            if ($releaseConnection === null) {
                continue;
            }
            foreach ($this->findEffectiveReleasesOfConnection($releaseConnection, $agentSpaceId)->getElements() as $projectedRelease) {
                if ($projectedRelease->isProjection()) {
                    $definedConnectionIds[$releaseConnectionId] = true;
                    $effectiveReleases->add($projectedRelease);
                }
            }
        }
        return $effectiveReleases;
    }

    /**
     * The active releases to every space of an account ({@see AgentConnectionRelease::TARGET_ACCOUNT_SPACES}) of every
     * connection, oldest first, without rights
     *
     * @param int[]|null $grantedByAccountIds only the releases of these accounts (an empty list: none); null: every one
     */
    public function findActiveAccountSpacesReleases(?array $grantedByAccountIds = null): AgentConnectionReleases
    {
        if ($grantedByAccountIds === []) {
            return AgentConnectionReleases::newInstance();
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionReleases::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.targetType = :accountSpacesTargetType")->setParameter('accountSpacesTargetType', AgentConnectionRelease::TARGET_ACCOUNT_SPACES)
                ->andWhere("$alias.revokedAt IS NULL")
                ->orderBy("$alias.id", 'ASC');
            if ($grantedByAccountIds !== null) {
                $queryBuilder->andWhere("$alias.grantedByAccountId IN (:grantedByAccountIds)")
                    ->setParameter('grantedByAccountIds', array_values(array_unique(array_map('intval', $grantedByAccountIds))));
            }
            return $repository->find($queryBuilder, false) ?? AgentConnectionReleases::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** The connection's active release to every space of an account; null when there is none */
    public function findActiveAccountSpacesReleaseOfConnection(AgentConnection $agentConnection): ?AgentConnectionRelease
    {
        foreach ($this->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->isToAccountSpaces()) {
                return $agentConnectionRelease;
            }
        }
        return null;
    }

    /**
     * HOST HOOK. The spaces an active release of the connection to every space of an account covers now
     * ({@see AgentConnectionRelease::TARGET_ACCOUNT_SPACES}): the spaces its account
     * ({@see AgentConnectionRelease::findAccountIdWhoseSpacesAreCovered()}) may share the connection with. Asked whenever
     * such a release is read, so a space created after the release is covered without a new release, and a space the
     * account may no longer share with is no longer covered. Default: {@see findShareableAgentSpaceIdsOfAccount()} of
     * that account, each also allowed by {@see mayShareToAgentSpace()}. Fail closed: a space left out is not covered,
     * and a throw covers nothing. Must answer as {@see isAgentSpaceCoveredByAccountSpacesRelease()}.
     *
     * @return int[]
     */
    public function findAgentSpaceIdsCoveredByAccountSpacesRelease(AgentConnection $agentConnection, AgentConnectionRelease $agentConnectionRelease): array
    {
        $accountId = $agentConnectionRelease->findAccountIdWhoseSpacesAreCovered();
        if ($accountId === null) {
            return [];
        }
        $coveredAgentSpaceIds = [];
        foreach ($this->findShareableAgentSpaceIdsOfAccount($agentConnection, $accountId) as $shareableAgentSpaceId) {
            if ($this->mayShareToAgentSpace($agentConnection, $accountId, (int)$shareableAgentSpaceId)) {
                $coveredAgentSpaceIds[(int)$shareableAgentSpaceId] = (int)$shareableAgentSpaceId;
            }
        }
        return array_values($coveredAgentSpaceIds);
    }

    /**
     * HOST HOOK. Whether an active release of the connection to every space of an account covers the one space: asked
     * where one space is read (a conversation, a trigger, a main choice), instead of listing every covered space. Default:
     * whether {@see findAgentSpaceIdsCoveredByAccountSpacesRelease()} names it; a host whose answer for one space is
     * cheaper overrides this, with the same answer. Fail closed: false or a throw = not covered.
     */
    public function isAgentSpaceCoveredByAccountSpacesRelease(AgentConnection $agentConnection, AgentConnectionRelease $agentConnectionRelease, int $agentSpaceId): bool
    {
        return in_array($agentSpaceId, $this->findAgentSpaceIdsCoveredByAccountSpacesRelease($agentConnection, $agentConnectionRelease), true);
    }

    /**
     * HOST HOOK. The accounts whose release to every space of an account may cover the space (e.g. its members, or
     * whoever may share with it): where one space is read across every connection ({@see findEffectiveReleasesToAgentSpace()},
     * the connection lists of a turn in a space), only the releases of these accounts are loaded and tested with
     * {@see isAgentSpaceCoveredByAccountSpacesRelease()}. Default null: every active such release is tested (correct,
     * one query plus one test per release). A host with many such releases narrows it. An account left out is not
     * covered there (fail closed); a throw covers nothing.
     *
     * @return int[]|null
     */
    public function findAccountIdsWhoseSpacesMayIncludeAgentSpace(int $agentSpaceId): ?array
    {
        return null;
    }

    /**
     * {@see findAccountIdsWhoseSpacesMayIncludeAgentSpace()}, a throw of the hook logged and answered as no account
     *
     * @return int[]|null
     */
    protected function findAccountIdsWhoseSpacesMayIncludeAgentSpaceFailingClosed(int $agentSpaceId): ?array
    {
        try {
            $accountIds = $this->findAccountIdsWhoseSpacesMayIncludeAgentSpace($agentSpaceId);
            return $accountIds === null ? null : array_values(array_map('intval', $accountIds));
        } catch (Throwable $coverageFailure) {
            try {
                /** @var IssuesLogService $issuesLogService */
                $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
                $issuesLogService->logThrowable($coverageFailure, LogLevel::WARNING, [
                    'agentSpaceId' => $agentSpaceId,
                    'consequence' => 'no release to every space of an account covers the space here (fail closed)',
                ]);
            } catch (Throwable) {
                // logging never changes the answer
            }
            return [];
        }
    }

    /**
     * The covered spaces of an active account-spaces release, asked of the host hook; a throw of the hook is logged and
     * covers nothing (fail closed)
     *
     * @return int[]
     */
    protected function findCoveredAgentSpaceIds(AgentConnection $agentConnection, AgentConnectionRelease $agentConnectionRelease): array
    {
        if (!$agentConnectionRelease->isToAccountSpaces() || !$agentConnectionRelease->isActive() || $agentConnectionRelease->findAccountIdWhoseSpacesAreCovered() === null) {
            return [];
        }
        try {
            $coveredAgentSpaceIds = [];
            foreach ($this->findAgentSpaceIdsCoveredByAccountSpacesRelease($agentConnection, $agentConnectionRelease) as $coveredAgentSpaceId) {
                $coveredAgentSpaceIds[(int)$coveredAgentSpaceId] = (int)$coveredAgentSpaceId;
            }
            return array_values($coveredAgentSpaceIds);
        } catch (Throwable $coverageFailure) {
            $this->logAccountSpacesCoverageFailure($agentConnection, $coverageFailure);
            return [];
        }
    }

    /** Whether an active account-spaces release covers the space, asked of the host hook; false on a throw (fail closed) */
    protected function coversAgentSpace(AgentConnection $agentConnection, AgentConnectionRelease $agentConnectionRelease, int $agentSpaceId): bool
    {
        if (!$agentConnectionRelease->isToAccountSpaces() || !$agentConnectionRelease->isActive() || $agentConnectionRelease->findAccountIdWhoseSpacesAreCovered() === null) {
            return false;
        }
        try {
            return $this->isAgentSpaceCoveredByAccountSpacesRelease($agentConnection, $agentConnectionRelease, $agentSpaceId) === true;
        } catch (Throwable $coverageFailure) {
            $this->logAccountSpacesCoverageFailure($agentConnection, $coverageFailure);
            return false;
        }
    }

    protected function logAccountSpacesCoverageFailure(AgentConnection $agentConnection, Throwable $coverageFailure): void
    {
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable($coverageFailure, LogLevel::WARNING, [
                'agentConnectionId' => isset($agentConnection->id) ? (int)$agentConnection->id : null,
                'consequence' => 'the release to every space of the account covers no space here (fail closed)',
            ]);
        } catch (Throwable) {
            // logging never changes the answer
        }
    }

    /**
     * The connections `$accountId` reaches through a release to every space of an account: one that covers a space the
     * reach admits (every space for a management view, the reach's space otherwise) of which the account is a member.
     * A management view whose host names the account's spaces ({@see findAllMemberAgentSpaceIdsOfAccount()}) tests
     * only those spaces, one at a time ({@see findConnectionIdsReachedThroughAccountSpacesReleasesInMemberSpaces()});
     * without that answer every active such release is listed with its covered spaces.
     *
     * @return int[]
     */
    protected function findConnectionIdsReachedThroughAccountSpacesReleases(int $accountId, AgentConnectionReach $agentConnectionReach): array
    {
        if (!$agentConnectionReach->acrossMemberSpaces && $agentConnectionReach->agentSpaceId === null) {
            return [];
        }
        if ($agentConnectionReach->acrossMemberSpaces) {
            $candidateMemberAgentSpaceIds = $this->findAllMemberAgentSpaceIdsOfAccountFailingClosed($accountId);
            if ($candidateMemberAgentSpaceIds !== null) {
                return $this->findConnectionIdsReachedThroughAccountSpacesReleasesInMemberSpaces($accountId, $candidateMemberAgentSpaceIds);
            }
        }
        $reachedConnectionIds = [];
        // in one space only the releases of the accounts that may cover it are loaded; a management view reads every one
        $grantedByAccountIds = $agentConnectionReach->acrossMemberSpaces ? null : $this->findAccountIdsWhoseSpacesMayIncludeAgentSpaceFailingClosed((int)$agentConnectionReach->agentSpaceId);
        foreach ($this->findActiveAccountSpacesReleases($grantedByAccountIds)->getElements() as $accountSpacesRelease) {
            $releaseConnectionId = (int)$accountSpacesRelease->agentConnectionId;
            if (isset($reachedConnectionIds[$releaseConnectionId])) {
                continue;
            }
            $releaseConnection = $this->findIgnoringRights($releaseConnectionId);
            if ($releaseConnection === null) {
                continue;
            }
            $reachedAgentSpaceIds = [];
            foreach ($this->findEffectiveReleasesOfConnectionForReach($releaseConnection, $agentConnectionReach)->getElements() as $effectiveRelease) {
                if ($effectiveRelease->isProjection()) {
                    $reachedAgentSpaceIds[] = (int)$effectiveRelease->agentSpaceId;
                }
            }
            if ($reachedAgentSpaceIds !== [] && $this->findMemberAgentSpaceIds($accountId, $reachedAgentSpaceIds) !== []) {
                $reachedConnectionIds[$releaseConnectionId] = $releaseConnectionId;
            }
        }
        return array_values($reachedConnectionIds);
    }

    /**
     * The management view of {@see findConnectionIdsReachedThroughAccountSpacesReleases()} for a host that names the
     * account's spaces: the candidates are confirmed by the membership gate ({@see findMemberAgentSpaceIds()}), only
     * the releases of the accounts {@see findAccountIdsWhoseSpacesMayIncludeAgentSpace()} names for one of those spaces
     * are loaded (null for any of them: every such release), and each is tested per member space with
     * {@see isAgentSpaceCoveredByAccountSpacesRelease()} (through {@see findEffectiveReleasesOfConnection()} of that
     * space), never with the list of every space it covers. Same answer as the listing path when the hooks answer alike.
     *
     * @param int[] $candidateMemberAgentSpaceIds
     * @return int[]
     */
    protected function findConnectionIdsReachedThroughAccountSpacesReleasesInMemberSpaces(int $accountId, array $candidateMemberAgentSpaceIds): array
    {
        $candidateMemberAgentSpaceIds = array_values(array_unique(array_map('intval', $candidateMemberAgentSpaceIds)));
        $memberAgentSpaceIds = $candidateMemberAgentSpaceIds !== []
            ? array_values(array_unique(array_map('intval', $this->findMemberAgentSpaceIds($accountId, $candidateMemberAgentSpaceIds))))
            : [];
        if ($memberAgentSpaceIds === []) {
            return [];
        }
        $grantedByAccountIds = [];
        foreach ($memberAgentSpaceIds as $memberAgentSpaceId) {
            $grantingAccountIds = $this->findAccountIdsWhoseSpacesMayIncludeAgentSpaceFailingClosed($memberAgentSpaceId);
            if ($grantingAccountIds === null) {
                $grantedByAccountIds = null;
                break;
            }
            foreach ($grantingAccountIds as $grantingAccountId) {
                $grantedByAccountIds[(int)$grantingAccountId] = (int)$grantingAccountId;
            }
        }
        $reachedConnectionIds = [];
        foreach ($this->findActiveAccountSpacesReleases($grantedByAccountIds === null ? null : array_values($grantedByAccountIds))->getElements() as $accountSpacesRelease) {
            $releaseConnectionId = (int)$accountSpacesRelease->agentConnectionId;
            if (isset($reachedConnectionIds[$releaseConnectionId])) {
                continue;
            }
            $releaseConnection = $this->findIgnoringRights($releaseConnectionId);
            if ($releaseConnection === null) {
                continue;
            }
            foreach ($memberAgentSpaceIds as $memberAgentSpaceId) {
                foreach ($this->findEffectiveReleasesOfConnection($releaseConnection, $memberAgentSpaceId)->getElements() as $effectiveRelease) {
                    if ($effectiveRelease->isProjection()) {
                        $reachedConnectionIds[$releaseConnectionId] = $releaseConnectionId;
                        continue 3;
                    }
                }
            }
        }
        return array_values($reachedConnectionIds);
    }

    /**
     * HOST HOOK. Every space `$accountId` is a member of ({@see isAccountMemberOfAgentSpace()}), or null when the host
     * cannot name them. Asked by the management view of the connection lists ({@see AgentConnectionReach::acrossMemberSpaces()}):
     * with a list, only the releases to every space of an account that may cover one of these spaces are loaded and
     * each is tested for these spaces only, so the read grows with the reader's spaces, not with the installation.
     * Default null: every active such release is listed with its covered spaces (correct, grows with the
     * installation). The list is only a candidate list: each space is still confirmed by {@see findMemberAgentSpaceIds()},
     * so a space too many changes nothing, a member space left out is not reached there (fail closed); a throw reaches
     * nothing.
     *
     * @return int[]|null
     */
    public function findAllMemberAgentSpaceIdsOfAccount(int $accountId): ?array
    {
        return null;
    }

    /**
     * {@see findAllMemberAgentSpaceIdsOfAccount()}, a throw of the hook logged and answered as no space
     *
     * @return int[]|null
     */
    protected function findAllMemberAgentSpaceIdsOfAccountFailingClosed(int $accountId): ?array
    {
        try {
            $agentSpaceIds = $this->findAllMemberAgentSpaceIdsOfAccount($accountId);
            return $agentSpaceIds === null ? null : array_values(array_map('intval', $agentSpaceIds));
        } catch (Throwable $membershipFailure) {
            try {
                /** @var IssuesLogService $issuesLogService */
                $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
                $issuesLogService->logThrowable($membershipFailure, LogLevel::WARNING, [
                    'accountId' => $accountId,
                    'consequence' => 'no release to every space of an account reaches the account in its connection lists (fail closed)',
                ]);
            } catch (Throwable) {
                // logging never changes the answer
            }
            return [];
        }
    }

    /**
     * HOST HOOK. Whether `$accountId` may release the connection to every space it may share it with, also while it has
     * no space yet (spaces created on first use are covered when they exist). Default: the owner of a connection of an
     * account (mode 1), as {@see mayShareToAgentSpace()} decides for one space; never a system connection (it belongs
     * to its own space). Which spaces it then reaches stays the coverage hooks' answer at every read.
     */
    public function mayReleaseToAccountSpaces(AgentConnection $agentConnection, int $accountId): bool
    {
        return !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null && (int)$agentConnection->accountId === $accountId;
    }

    /**
     * Releases the connection to every space `$changedByAccountId` may share it with, those created later included
     * ({@see AgentConnectionRelease::TARGET_ACCOUNT_SPACES}; the spaces are asked whenever the release is read, through
     * {@see findAgentSpaceIdsCoveredByAccountSpacesRelease()}). Replaces the connection's active release of this kind;
     * the releases to single spaces stay and keep precedence in their spaces. The same ceilings and boundaries as a
     * release to one space ({@see releaseToAgentSpace()}): every ceiling lowered to what the application allows, at
     * least one capability above OFF, no root of the whole account, no FOLDER boundary of the whole My Drive; a root of
     * the whole My Drive holds only in a space where the host allows it (tested per space when the release is read).
     * Not limited to any kind of account, and the account needs no space yet: who may create it is
     * {@see mayReleaseToAccountSpaces()}; no space is listed here, every space (one created later too) is resolved when
     * it is read. Audited.
     *
     * @throws AgentConnectionRefusedException an account that may not release the connection to its spaces, no capability
     *     above OFF, a root that stays with the owner, a release boundary of the whole My Drive
     */
    public function releaseToAccountSpaces(AgentConnection $agentConnection, ?AgentConnectionCapabilityCeilings $capabilityCeilings, int $changedByAccountId, ?AgentConnectionScopeBoundaries $releaseScopeBoundaries = null): AgentConnectionRelease
    {
        $this->invalidateReadCache($agentConnection);
        if (!$this->mayReleaseToAccountSpaces($agentConnection, $changedByAccountId)) {
            throw new AgentConnectionRefusedException('This account cannot release this connection to its spaces.');
        }
        $this->requireNoWholeAccountDriveRootForShare($agentConnection);
        $normalizedReleaseScopeBoundaries = $releaseScopeBoundaries?->normalized();
        if ($normalizedReleaseScopeBoundaries !== null) {
            $this->requireNoWholeMyDriveAmongFolderItemIds($agentConnection, $normalizedReleaseScopeBoundaries->getValuesOfKind(AgentConnectionScopeBoundary::KIND_FOLDER));
        }
        $cappedCeilings = $this->capCeilingsToAllowedLevels($agentConnection, $capabilityCeilings ?? AgentConnectionCapabilityCeilings::fromLevelsByCapability([]))->normalized();
        if ($cappedCeilings->count() === 0) {
            throw new AgentConnectionRefusedException('capabilityCeilings: name at least one capability the spaces get, with a level above OFF the application allows.');
        }
        $previousRelease = $this->findActiveAccountSpacesReleaseOfConnection($agentConnection);
        // the main connections of the covered spaces stay this one for every capability still released
        $cappedCeilings = $cappedCeilings->withMainAgentSpaceIdsOf($previousRelease?->capabilityCeilings ?? null);
        $this->isReplacingRelease = true;
        try {
            $this->revokeAccountSpacesRelease($agentConnection, $changedByAccountId);
        } finally {
            $this->isReplacingRelease = false;
        }
        $agentConnectionRelease = AgentConnectionRelease::newInstance();
        $agentConnectionRelease->agentConnectionId = (int)$agentConnection->id;
        $agentConnectionRelease->targetType = AgentConnectionRelease::TARGET_ACCOUNT_SPACES;
        $agentConnectionRelease->agentSpaceId = null;
        $agentConnectionRelease->capabilityCeilings = $cappedCeilings;
        $agentConnectionRelease->grantedByAccountId = $changedByAccountId;
        if ($normalizedReleaseScopeBoundaries !== null) {
            $agentConnectionRelease->scopeBoundaries = $normalizedReleaseScopeBoundaries;
        }
        $this->persistRelease($agentConnectionRelease);
        $this->recordSettingChange($agentConnection, AgentConnectionAction::OPERATION_VISIBILITY, $changedByAccountId, sprintf(
            'released to every space account %d may share it with: %s',
            $changedByAccountId,
            str_replace("\n", ', ', $cappedCeilings->fingerprintText())
        ));
        foreach (AgentConnectionPermission::CAPABILITIES as $capability) {
            $fromValue = static::describeReleaseValue($previousRelease, $capability);
            $toValue = static::describeReleaseValue($agentConnectionRelease, $capability);
            if ($fromValue !== $toValue) {
                $this->recordPermissionChange($agentConnection, AgentConnectionPermissionChange::KIND_RELEASE, $capability, null, $fromValue, $toValue, $changedByAccountId,
                    'release to every space of the account');
            }
        }
        return $agentConnectionRelease;
    }

    /**
     * Revokes the connection's active release to every space of an account; the releases to single spaces stay
     * untouched (each keeps its levels in its space). Returns how many were revoked (0 or 1). Audited.
     */
    public function revokeAccountSpacesRelease(AgentConnection $agentConnection, int $revokedByAccountId): int
    {
        $this->invalidateReadCache($agentConnection);
        $revokedCount = 0;
        foreach ($this->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if (!$agentConnectionRelease->isToAccountSpaces()) {
                continue;
            }
            $this->revokeRelease($agentConnection, $agentConnectionRelease, $revokedByAccountId);
            $revokedCount++;
        }
        if ($revokedCount > 0 && !$this->isReplacingRelease) {
            $this->recordSettingChange($agentConnection, AgentConnectionAction::OPERATION_VISIBILITY, $revokedByAccountId, 'release to every space of the account taken back');
        }
        return $revokedCount;
    }

    /** @var string only the owning account (mode 1) uses the connection */
    public const string VISIBILITY_OWNER_ONLY = 'OWNER_ONLY';
    /** @var string everyone working in the connection's agent space uses it (and the space's drive, for files) */
    public const string VISIBILITY_AGENT_SPACE = 'AGENT_SPACE';

    /**
     * The visibility of a connection: OWNER_ONLY (mode 1 only: only the owning account) or AGENT_SPACE (an active
     * release to a space). Stored as the release list. The application names the options in its own words. A system
     * connection is always AGENT_SPACE (it has no owning account). A release that exists only for drive roots released
     * to a space ({@see AgentConnectionRelease::isDriveRootsOnly()}) does not share the connection: with nothing else
     * the connection stays OWNER_ONLY (its released roots still work in their spaces).
     */
    public function getVisibility(AgentConnection $agentConnection): string
    {
        if ($agentConnection->isAgentOwned()) {
            return self::VISIBILITY_AGENT_SPACE;
        }
        foreach ($this->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if (!$agentConnectionRelease->isDriveRootsOnly()) {
                return self::VISIBILITY_AGENT_SPACE;
            }
        }
        return self::VISIBILITY_OWNER_ONLY;
    }

    /**
     * Releases the connection to a space with a ceiling per capability (replaces an active release to the same
     * space), audited.
     *
     * Every ceiling is lowered to what the application allows ({@see findHighestAllowedLevel()}); a capability the
     * ceilings do not name stays OFF in that space.
     *
     * Every share of the whole connection passes here (the settings route, the release route, a share chosen at connect
     * time): a connection whose drive root is the whole account ({@see requireNoWholeAccountDriveRootForShare()}) is
     * shared with no space, one whose root is the whole My Drive only where the host allows it
     * ({@see requireWholeMyDriveRootShareableToAgentSpace()}).
     *
     * @param AgentConnectionCapabilityCeilings|null $capabilityCeilings what the space gets; null or a set that leaves
     *                                                                  every capability OFF is refused (nothing would be released)
     * @param AgentConnectionScopeBoundaries|null $releaseScopeBoundaries the boundaries of the release (null: none); a
     *     `FOLDER` line naming the top folder of the own drive is refused ({@see requireNoWholeMyDriveAmongFolderItemIds()})
     * @throws AgentConnectionRefusedException a target the application does not offer or allow, no capability above OFF,
     *     a root that stays with the owner, a release boundary of the whole My Drive
     */
    public function releaseToAgentSpace(AgentConnection $agentConnection, int $agentSpaceId, ?AgentConnectionCapabilityCeilings $capabilityCeilings, int $changedByAccountId, ?AgentConnectionScopeBoundaries $releaseScopeBoundaries = null): AgentConnectionRelease
    {
        $this->invalidateReadCache($agentConnection);
        if (!in_array($agentSpaceId, $this->findShareableAgentSpaceIdsOfAccount($agentConnection, $changedByAccountId), true)
            || !$this->mayShareToAgentSpace($agentConnection, $changedByAccountId, $agentSpaceId)) {
            throw new AgentConnectionRefusedException('This connection cannot be shared with that space by this account.');
        }
        $this->requireNoWholeAccountDriveRootForShare($agentConnection);
        $this->requireWholeMyDriveRootShareableToAgentSpace($agentConnection, $agentSpaceId, $changedByAccountId);
        $normalizedReleaseScopeBoundaries = $releaseScopeBoundaries?->normalized();
        if ($normalizedReleaseScopeBoundaries !== null) {
            $this->requireNoWholeMyDriveAmongFolderItemIds($agentConnection, $normalizedReleaseScopeBoundaries->getValuesOfKind(AgentConnectionScopeBoundary::KIND_FOLDER));
        }
        $cappedCeilings = $this->capCeilingsToAllowedLevels($agentConnection, $capabilityCeilings ?? AgentConnectionCapabilityCeilings::fromLevelsByCapability([]))->normalized();
        if ($cappedCeilings->count() === 0) {
            // nothing named is nothing shared: a release never opens capabilities the owner did not pick
            throw new AgentConnectionRefusedException('capabilityCeilings: name at least one capability the space gets, with a level above OFF the application allows.');
        }
        // the space's main connection stays this one for every capability still released there (also a main mark the
        // release to every space of an account carried for this space)
        $previousCeilings = null;
        $previousRelease = null;
        foreach ($this->findEffectiveReleasesOfConnection($agentConnection, $agentSpaceId)->getElements() as $effectiveRelease) {
            $previousCeilings = $effectiveRelease->capabilityCeilings ?? null;
            if ($effectiveRelease->isProjection()) {
                // the history shows what the space had before: the levels of the release to every space
                $previousRelease = $effectiveRelease;
            }
        }
        $cappedCeilings = $cappedCeilings->withMainCapabilitiesOf($previousCeilings);
        // the folders' own team steps of the space carry over to the release that replaces it
        $previousFolderLevelBoundaries = AgentConnectionScopeBoundaries::newInstance();
        foreach ($this->findActiveReleasesOfConnection($agentConnection)->getElements() as $activeRelease) {
            if ((int)$activeRelease->agentSpaceId === $agentSpaceId && !$activeRelease->isDriveRootsOnly()) {
                $previousRelease = $activeRelease;
            }
            if ((int)$activeRelease->agentSpaceId === $agentSpaceId) {
                $previousFolderLevelBoundaries = $previousFolderLevelBoundaries->withFolderLevelsOf($activeRelease->scopeBoundaries ?? null);
            }
        }
        $this->isReplacingRelease = true;
        try {
            $this->revokeReleases($agentConnection, $changedByAccountId, $agentSpaceId);
        } finally {
            $this->isReplacingRelease = false;
        }
        $agentConnectionRelease = $this->createRelease($agentConnection, $agentSpaceId, $cappedCeilings, $changedByAccountId);
        if ($normalizedReleaseScopeBoundaries !== null || $previousFolderLevelBoundaries->count() > 0) {
            $agentConnectionRelease->scopeBoundaries = ($normalizedReleaseScopeBoundaries ?? AgentConnectionScopeBoundaries::newInstance())->withFolderLevelsOf($previousFolderLevelBoundaries);
            $this->persistRelease($agentConnectionRelease);
        }
        foreach (AgentConnectionPermission::CAPABILITIES as $capability) {
            $fromValue = static::describeReleaseValue($previousRelease, $capability);
            $toValue = static::describeReleaseValue($agentConnectionRelease, $capability);
            if ($fromValue !== $toValue) {
                $this->recordPermissionChange($agentConnection, AgentConnectionPermissionChange::KIND_RELEASE, $capability, $agentSpaceId, $fromValue, $toValue, $changedByAccountId);
            }
        }
        $this->applyMainRuleOfPurposeAfterRelease($agentConnection, $agentConnectionRelease, $changedByAccountId);
        return $agentConnectionRelease;
    }

    /**
     * A system connection works in the space that owns it: an active release to that space, without a cap below the
     * connection's own levels (so the bot reaches what its levels allow, e.g. posting with approval). Not a share (no
     * share hooks asked); a reconnect keeps an existing release and its ceilings.
     */
    public function ensureOwningSpaceRelease(AgentConnection $agentConnection, int $changedByAccountId): void
    {
        if (!$agentConnection->isAgentOwned() || $agentConnection->agentSpaceId === null) {
            return;
        }
        foreach ($this->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if ((int)$agentConnectionRelease->agentSpaceId === (int)$agentConnection->agentSpaceId) {
                return;
            }
        }
        $ceilingsByCapability = [];
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            $ceilingsByCapability[(string)$agentConnectionPermission->capability] = AgentConnectionPermission::LEVEL_SEND_BY_RULE;
        }
        $this->createRelease($agentConnection, (int)$agentConnection->agentSpaceId, AgentConnectionCapabilityCeilings::fromLevelsByCapability($ceilingsByCapability), $changedByAccountId);
    }

    /**
     * The connection's own level of one capability: its permission row, lowered to what the application allows
     * ({@see findHighestAllowedLevel()}); OFF without a row. No release and no account is involved.
     */
    public function findOwnLevelOfCapability(AgentConnection $agentConnection, string $capability): string
    {
        $level = AgentConnectionPermission::LEVEL_OFF;
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability === $capability) {
                $level = (string)$agentConnectionPermission->level;
            }
        }
        return AgentConnectionPermission::lowerLevel($level, $this->findHighestAllowedLevel($agentConnection, $capability));
    }

    /**
     * The FILES ceiling a team share of drive roots stores for a requested level (the team share follows the
     * connection): a level at or above the connection's own FILES level `$connectionFilesLevel` is stored "as the
     * connection" ({@see AgentConnectionRelease::CEILING_AS_CONNECTION}: the cap follows every later change of the
     * connection's level, up and down), a level below it as an explicit, fixed cap. Null keeps `$storedCeiling` (as
     * stored, also an explicit cap above today's connection level: the read time cap applies), and a new share
     * without a level is "as the connection". An unknown level or OFF counts as READ. With `$isFixedFilesLevel` a
     * requested level is always stored as an explicit cap, also at the connection's level (the share restored when
     * "only for me" ends a whole share stays at READ when the connection is raised later).
     */
    public function buildTeamShareFilesCeiling(?string $requestedFilesLevel, string $connectionFilesLevel, ?string $storedCeiling, bool $isFixedFilesLevel = false): string
    {
        if ($requestedFilesLevel === null) {
            return $storedCeiling !== null && in_array($storedCeiling, AgentConnectionPermission::LEVELS, true) && $storedCeiling !== AgentConnectionPermission::LEVEL_OFF
                ? $storedCeiling
                : AgentConnectionRelease::CEILING_AS_CONNECTION;
        }
        if (!in_array($requestedFilesLevel, AgentConnectionPermission::LEVELS, true) || $requestedFilesLevel === AgentConnectionPermission::LEVEL_OFF) {
            $requestedFilesLevel = AgentConnectionPermission::LEVEL_READ;
        }
        return !$isFixedFilesLevel && AgentConnectionPermission::rankOfLevel($requestedFilesLevel) >= AgentConnectionPermission::rankOfLevel($connectionFilesLevel)
            ? AgentConnectionRelease::CEILING_AS_CONNECTION
            : $requestedFilesLevel;
    }

    /**
     * Writes the release of the connection to a space that exists only for drive roots released there
     * ({@see AgentConnectionScopeBoundary::KIND_DRIVE_ROOTS_ONLY}, the space's team share of those roots): FILES alone,
     * nothing else, on exactly `$driveRootItemIds`. Creates it, updates the stored one in place, or revokes it when no
     * root is left. A share of the whole connection to that space is never touched (the roots work inside it). Called
     * by the drive releases service only; no share hooks are asked here, the caller asked them when the root was
     * released.
     *
     * The FILES ceiling follows the connection ({@see buildTeamShareFilesCeiling()}): a level equal to the connection's
     * own FILES level, or none on a new share, is stored "as the connection" and the agent works there with the
     * connection's level of the moment (lowered by a place's own level); a level below it stays a fixed cap. While the
     * connection's own FILES level is OFF no release stands (it would grant nothing; the roots show "not in effect yet").
     *
     * @param string[] $driveRootItemIds the active roots released to the space
     * @param string|null $filesLevel the level to release FILES at; null keeps the stored one ("as the connection" for a new release)
     * @param bool $isFixedFilesLevel true stores `$filesLevel` as a fixed cap, also at the connection's level
     * @return AgentConnectionRelease|null the active release of only these roots, null when none is needed or a whole share stands
     */
    public function writeDriveRootsOnlyRelease(AgentConnection $agentConnection, int $agentSpaceId, array $driveRootItemIds, ?string $filesLevel, int $changedByAccountId, bool $isFixedFilesLevel = false): ?AgentConnectionRelease
    {
        $driveRootsOnlyRelease = null;
        foreach ($this->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if ((int)$agentConnectionRelease->agentSpaceId !== $agentSpaceId) {
                continue;
            }
            if (!$agentConnectionRelease->isDriveRootsOnly()) {
                return null;
            }
            $driveRootsOnlyRelease = $agentConnectionRelease;
        }
        if ($driveRootItemIds === []) {
            if ($driveRootsOnlyRelease !== null) {
                $this->revokeReleases($agentConnection, $changedByAccountId, $agentSpaceId);
                $this->recordSettingChange($agentConnection, AgentConnectionAction::OPERATION_VISIBILITY, $changedByAccountId, "release of the drive roots only to space $agentSpaceId taken back: no root is released there any more");
            }
            return null;
        }
        $connectionFilesLevel = $this->findOwnLevelOfCapability($agentConnection, AgentConnectionPermission::CAPABILITY_FILES);
        if ($connectionFilesLevel === AgentConnectionPermission::LEVEL_OFF) {
            // the connection itself has no FILES: a release would grant nothing, so none stands (the roots show "not in effect yet")
            return $this->writeDriveRootsOnlyRelease($agentConnection, $agentSpaceId, [], null, $changedByAccountId);
        }
        $storedCeiling = $driveRootsOnlyRelease?->getCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES);
        $filesCeiling = $this->buildTeamShareFilesCeiling($filesLevel, $connectionFilesLevel, $storedCeiling, $isFixedFilesLevel);
        $capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([
            AgentConnectionPermission::CAPABILITY_FILES => $filesCeiling,
        ]);
        // the folders' own team steps stay (a folder that left the release keeps no line: its root id is no longer used there)
        $scopeBoundaries = AgentConnectionScopeBoundaries::forDriveRootsOnly($driveRootItemIds)->withFolderLevelsOf($driveRootsOnlyRelease?->scopeBoundaries ?? null);
        if ($driveRootsOnlyRelease !== null
            && $driveRootsOnlyRelease->capabilityCeilings?->fingerprintText() === $capabilityCeilings->fingerprintText()
            && $driveRootsOnlyRelease->scopeBoundaries?->fingerprintText() === $scopeBoundaries->fingerprintText()) {
            return $driveRootsOnlyRelease;
        }
        $capabilityCeilings = $capabilityCeilings->withMainCapabilitiesOf($driveRootsOnlyRelease->capabilityCeilings ?? null);
        $this->invalidateReadCache($agentConnection);
        $agentConnectionRelease = $driveRootsOnlyRelease ?? AgentConnectionRelease::newInstance();
        $agentConnectionRelease->agentConnectionId = (int)$agentConnection->id;
        $agentConnectionRelease->targetType = AgentConnectionRelease::TARGET_AGENT_SPACE;
        $agentConnectionRelease->agentSpaceId = $agentSpaceId;
        $agentConnectionRelease->capabilityCeilings = $capabilityCeilings;
        $agentConnectionRelease->scopeBoundaries = $scopeBoundaries;
        $agentConnectionRelease->grantedByAccountId ??= $changedByAccountId;
        $this->persistRelease($agentConnectionRelease);
        $this->recordSettingChange($agentConnection, AgentConnectionAction::OPERATION_VISIBILITY, $changedByAccountId, sprintf(
            'released to space %d for its drive roots only (%s): %s',
            $agentSpaceId,
            implode(', ', $driveRootItemIds),
            $filesCeiling === AgentConnectionRelease::CEILING_AS_CONNECTION ? 'FILES as the connection' : str_replace("\n", ', ', $capabilityCeilings->fingerprintText())
        ));
        return $agentConnectionRelease;
    }

    /**
     * The active team shares of drive roots ({@see AgentConnectionRelease::isDriveRootsOnly()}) whose FILES ceiling is
     * an explicit cap equal to their connection's own FILES level of now: stored at the connection's level before team
     * shares followed their connection, or set to that level as an explicit choice; the stored value does not tell.
     * Read only. A connection whose own FILES level is OFF is left out.
     *
     * @param int|null $agentConnectionId only the shares of this connection; null = of every connection
     */
    public function findTeamSharesAtTheirConnectionsLevel(?int $agentConnectionId = null): AgentConnectionReleases
    {
        $agentConnectionReleases = AgentConnectionReleases::newInstance();
        $connectionFilesLevelsById = [];
        foreach ($this->findActiveReleasesOfEveryConnection($agentConnectionId)->getElements() as $agentConnectionRelease) {
            if (!$agentConnectionRelease->isDriveRootsOnly()) {
                continue;
            }
            $explicitCeiling = $agentConnectionRelease->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES);
            if ($explicitCeiling === null || $explicitCeiling === AgentConnectionPermission::LEVEL_OFF) {
                continue;
            }
            $releaseConnectionId = (int)$agentConnectionRelease->agentConnectionId;
            if (!array_key_exists($releaseConnectionId, $connectionFilesLevelsById)) {
                $releaseConnection = $this->findIgnoringRights($releaseConnectionId);
                $connectionFilesLevelsById[$releaseConnectionId] = $releaseConnection !== null
                    ? $this->findOwnLevelOfCapability($releaseConnection, AgentConnectionPermission::CAPABILITY_FILES)
                    : AgentConnectionPermission::LEVEL_OFF;
            }
            $connectionFilesLevel = $connectionFilesLevelsById[$releaseConnectionId];
            if ($connectionFilesLevel !== AgentConnectionPermission::LEVEL_OFF && $explicitCeiling === $connectionFilesLevel) {
                $agentConnectionReleases->add($agentConnectionRelease);
            }
        }
        return $agentConnectionReleases;
    }

    /**
     * Lets a team share of drive roots follow its connection: its FILES ceiling becomes "as the connection"
     * ({@see AgentConnectionRelease::CEILING_AS_CONNECTION}), the main mark kept. Audited on the connection. Returns
     * false and writes nothing for a release that is no active team share or already follows (idempotent).
     */
    public function makeTeamShareFollowConnection(AgentConnection $agentConnection, AgentConnectionRelease $agentConnectionRelease, int $changedByAccountId): bool
    {
        if (!$agentConnectionRelease->isActive() || !$agentConnectionRelease->isDriveRootsOnly()
            || (int)$agentConnectionRelease->agentConnectionId !== (int)$agentConnection->id
            || $agentConnectionRelease->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES) === null) {
            return false;
        }
        $previousCeiling = $agentConnectionRelease->getCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES);
        $capabilityCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([
            AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionRelease::CEILING_AS_CONNECTION,
        ])->withMainCapabilitiesOf($agentConnectionRelease->capabilityCeilings ?? null);
        $this->invalidateReadCache($agentConnection);
        $agentConnectionRelease->capabilityCeilings = $capabilityCeilings;
        $this->persistRelease($agentConnectionRelease);
        $this->recordSettingChange($agentConnection, AgentConnectionAction::OPERATION_VISIBILITY, $changedByAccountId, sprintf(
            'team share of the drive roots in space %d follows the connection (FILES was fixed at %s)',
            (int)$agentConnectionRelease->agentSpaceId,
            $previousCeiling
        ));
        return true;
    }

    /**
     * The active releases of every connection (or of one), oldest first, without rights. The connections of other
     * stages are included: a release is a row of its connection, wherever it runs.
     */
    public function findActiveReleasesOfEveryConnection(?int $agentConnectionId = null): AgentConnectionReleases
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionReleases::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.revokedAt IS NULL");
            if ($agentConnectionId !== null) {
                $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', $agentConnectionId);
            }
            $queryBuilder->orderBy("$alias.id", 'ASC');
            return $repository->find($queryBuilder, false) ?? AgentConnectionReleases::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    protected function createRelease(AgentConnection $agentConnection, int $agentSpaceId, AgentConnectionCapabilityCeilings $capabilityCeilings, int $changedByAccountId): AgentConnectionRelease
    {
        $this->invalidateReadCache($agentConnection);
        $agentConnectionRelease = AgentConnectionRelease::newInstance();
        $agentConnectionRelease->agentConnectionId = (int)$agentConnection->id;
        $agentConnectionRelease->targetType = AgentConnectionRelease::TARGET_AGENT_SPACE;
        $agentConnectionRelease->agentSpaceId = $agentSpaceId;
        $agentConnectionRelease->capabilityCeilings = $capabilityCeilings;
        $agentConnectionRelease->grantedByAccountId = $changedByAccountId;
        $this->persistRelease($agentConnectionRelease);
        $this->recordSettingChange($agentConnection, AgentConnectionAction::OPERATION_VISIBILITY, $changedByAccountId, "released to space $agentSpaceId: " . str_replace("\n", ', ', $capabilityCeilings->fingerprintText()));
        return $agentConnectionRelease;
    }

    /**
     * Sets the visibility. AGENT_SPACE needs the target space (one of {@see findShareableAgentSpaceIdsOfAccount()};
     * without one, the only offered space) and releases `$sharedCapabilities` there, each at the ceiling
     * {@see buildShareCeilingsOfCapabilities()} decides (default READ; never above the connection's own level; null or
     * an empty list is refused: nothing named is nothing shared); OWNER_ONLY revokes every
     * share of the whole connection and is refused for a system connection. Releases that exist only for drive roots
     * released to a space stay: those roots are taken back one by one.
     *
     * @param string[]|null $sharedCapabilities AgentConnectionPermission::CAPABILITY_*: what the space gets; null or an
     *                                          empty list is refused for AGENT_SPACE (nothing would be shared)
     * @throws AgentConnectionRefusedException
     */
    public function setVisibility(AgentConnection $agentConnection, string $visibility, int $changedByAccountId, ?int $targetAgentSpaceId = null, ?array $sharedCapabilities = null): void
    {
        $this->invalidateReadCache($agentConnection);
        if ($visibility === self::VISIBILITY_OWNER_ONLY) {
            if ($agentConnection->isAgentOwned() || $agentConnection->accountId === null) {
                throw new AgentConnectionRefusedException('A system connection has no owning account; it is always shared with a space.');
            }
            $wholeShareAgentSpaceIds = [];
            foreach ($this->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
                if (!$agentConnectionRelease->isDriveRootsOnly() && $agentConnectionRelease->agentSpaceId !== null) {
                    $wholeShareAgentSpaceIds[(int)$agentConnectionRelease->agentSpaceId] = (int)$agentConnectionRelease->agentSpaceId;
                }
            }
            $revokedCount = $this->revokeReleases($agentConnection, $changedByAccountId, null, true);
            // the roots released to a space keep working there once the whole share ends
            $this->restoreDriveRootsOnlyReleases($agentConnection, array_values($wholeShareAgentSpaceIds), $changedByAccountId);
            if ($revokedCount > 0) {
                $this->recordSettingChange($agentConnection, AgentConnectionAction::OPERATION_VISIBILITY, $changedByAccountId, 'visibility OWNER_ONLY');
            }
            return;
        }
        if ($visibility !== self::VISIBILITY_AGENT_SPACE) {
            throw new AgentConnectionRefusedException('Unknown visibility.');
        }
        $shareTargetAgentSpaceId = $this->resolveShareTarget($agentConnection, $changedByAccountId, $targetAgentSpaceId);
        $this->releaseToAgentSpace($agentConnection, $shareTargetAgentSpaceId, $this->buildCappedShareCeilingsOfCapabilities($agentConnection, $sharedCapabilities ?? [], $shareTargetAgentSpaceId, $changedByAccountId), $changedByAccountId);
    }

    /**
     * The ceilings of a share of the whole connection to a space ({@see setVisibility()}, also the share chosen at
     * connect time): the levels {@see buildShareCeilingsOfCapabilities()} decides, each lowered to the connection's own
     * level of that capability (itself capped by what the application allows, {@see findHighestAllowedLevel()}). A
     * capability the hook leaves out or sets OFF is not shared; a capability it adds beyond the named ones is ignored.
     * Null for null.
     *
     * @param string[]|null $sharedCapabilities AgentConnectionPermission::CAPABILITY_*
     * @throws AgentConnectionRefusedException an empty list, a capability the connection does not have, or a hook that
     *     leaves every named capability OFF
     */
    public function buildCappedShareCeilingsOfCapabilities(AgentConnection $agentConnection, ?array $sharedCapabilities, int $targetAgentSpaceId, int $sharedByAccountId): ?AgentConnectionCapabilityCeilings
    {
        if ($sharedCapabilities === null) {
            return null;
        }
        $levelsOfConnectionByCapability = $this->findShareableLevelsOfCapabilities($agentConnection, $sharedCapabilities);
        $decidedCeilings = $this->buildShareCeilingsOfCapabilities($agentConnection, array_map('strval', array_keys($levelsOfConnectionByCapability)), $targetAgentSpaceId, $sharedByAccountId);
        $ceilingsByCapability = [];
        foreach ($levelsOfConnectionByCapability as $capability => $levelOfConnection) {
            // the clamp after the hook: a share never reaches above what the connection itself has
            $ceilingsByCapability[(string)$capability] = AgentConnectionPermission::lowerLevel($levelOfConnection, $decidedCeilings->getLevelOf((string)$capability));
        }
        $cappedCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability($ceilingsByCapability);
        if ($cappedCeilings->count() === 0) {
            throw new AgentConnectionRefusedException('sharedCapabilities: none of the named capabilities is shared with this space.');
        }
        return $cappedCeilings;
    }

    /**
     * Host hook: the ceiling of each capability a share of the whole connection gives the space's conversations.
     * Default: READ for each (via {@see buildReadCeilingsOfCapabilities()}). A host lifts chosen capabilities by
     * overriding this method in a same-path subclass of the service (e.g. MAIL, FILES and CALENDAR at
     * WRITE_WITH_APPROVAL, CHAT at READ, MESSAGING left out = not shared). Whatever it answers is lowered afterwards to
     * the connection's own level ({@see buildCappedShareCeilingsOfCapabilities()}), so it may answer a level the
     * connection does not have yet; a capability it leaves out or sets OFF is not shared.
     *
     * @param string[] $sharedCapabilities the named capabilities, upper case, each one the connection has above OFF
     * @param int $targetAgentSpaceId the space the connection is shared with (already checked)
     * @param int $sharedByAccountId the account that shares it
     */
    protected function buildShareCeilingsOfCapabilities(AgentConnection $agentConnection, array $sharedCapabilities, int $targetAgentSpaceId, int $sharedByAccountId): AgentConnectionCapabilityCeilings
    {
        return $this->buildReadCeilingsOfCapabilities($agentConnection, $sharedCapabilities) ?? AgentConnectionCapabilityCeilings::fromLevelsByCapability([]);
    }

    /**
     * The ceilings of a share that releases only the named capabilities, each at most READ (never above the
     * connection's own level, never above what the application allows); null for null. The default of the share hook
     * {@see buildShareCeilingsOfCapabilities()}; {@see setVisibility()} goes through
     * {@see buildCappedShareCeilingsOfCapabilities()}.
     *
     * @param string[]|null $sharedCapabilities
     * @throws AgentConnectionRefusedException an empty list, or a capability the connection does not have
     */
    public function buildReadCeilingsOfCapabilities(AgentConnection $agentConnection, ?array $sharedCapabilities): ?AgentConnectionCapabilityCeilings
    {
        if ($sharedCapabilities === null) {
            return null;
        }
        $ceilingsByCapability = [];
        foreach ($this->findShareableLevelsOfCapabilities($agentConnection, $sharedCapabilities) as $capability => $levelOfConnection) {
            $ceilingsByCapability[(string)$capability] = AgentConnectionPermission::lowerLevel($levelOfConnection, AgentConnectionPermission::LEVEL_READ);
        }
        return AgentConnectionCapabilityCeilings::fromLevelsByCapability($ceilingsByCapability);
    }

    /**
     * The connection's own level of each named capability (upper case), capped by what the application allows
     *
     * @param string[] $sharedCapabilities
     * @return array<string, string> capability => level, each above OFF
     * @throws AgentConnectionRefusedException an empty list, or a capability the connection does not have
     */
    protected function findShareableLevelsOfCapabilities(AgentConnection $agentConnection, array $sharedCapabilities): array
    {
        $levelsOfConnection = [];
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            $levelsOfConnection[(string)$agentConnectionPermission->capability] = (string)$agentConnectionPermission->level;
        }
        $shareableLevelsByCapability = [];
        foreach ($sharedCapabilities as $sharedCapability) {
            $sharedCapability = strtoupper(trim((string)$sharedCapability));
            $levelOfConnection = AgentConnectionPermission::lowerLevel($levelsOfConnection[$sharedCapability] ?? AgentConnectionPermission::LEVEL_OFF, $this->findHighestAllowedLevel($agentConnection, $sharedCapability));
            if ($levelOfConnection === AgentConnectionPermission::LEVEL_OFF) {
                throw new AgentConnectionRefusedException("sharedCapabilities: the connection has no $sharedCapability to share.");
            }
            $shareableLevelsByCapability[$sharedCapability] = $levelOfConnection;
        }
        if ($shareableLevelsByCapability === []) {
            throw new AgentConnectionRefusedException('sharedCapabilities: name at least one capability to share.');
        }
        return $shareableLevelsByCapability;
    }

    /**
     * The space `$accountId` shares the connection with: the named one when the account may share there, without a
     * name the only offered space. Works on a connection that is not stored yet (the visibility chosen before an
     * OAuth consent is checked before the consent starts).
     *
     * @throws AgentConnectionRefusedException no offered space, several without a name, or a space the account may not share with
     */
    public function resolveShareTarget(AgentConnection $agentConnection, int $accountId, ?int $targetAgentSpaceId): int
    {
        $shareableAgentSpaceIds = $this->findShareableAgentSpaceIdsOfAccount($agentConnection, $accountId);
        if ($targetAgentSpaceId === null) {
            if (count($shareableAgentSpaceIds) !== 1) {
                throw new AgentConnectionRefusedException('Name the space to share the connection with.');
            }
            return $shareableAgentSpaceIds[0];
        }
        if (!in_array($targetAgentSpaceId, $shareableAgentSpaceIds, true) || !$this->mayShareToAgentSpace($agentConnection, $accountId, $targetAgentSpaceId)) {
            throw new AgentConnectionRefusedException('This connection cannot be shared with that space by this account.');
        }
        return $targetAgentSpaceId;
    }

    /**
     * Revokes the active releases (of one space, or all); returns how many
     *
     * @param bool $keepDriveRootsOnly true leaves the releases that exist only for released drive roots
     *                                 ({@see AgentConnectionRelease::isDriveRootsOnly()})
     */
    public function revokeReleases(AgentConnection $agentConnection, int $revokedByAccountId, ?int $onlyAgentSpaceId, bool $keepDriveRootsOnly = false): int
    {
        $this->invalidateReadCache($agentConnection);
        $revokedCount = 0;
        foreach ($this->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            // a release to every space of an account is no release to the one space: it ends only with all releases
            // (null) or through revokeAccountSpacesRelease()
            if (($onlyAgentSpaceId !== null && ($agentConnectionRelease->isToAccountSpaces() || (int)$agentConnectionRelease->agentSpaceId !== $onlyAgentSpaceId))
                || ($keepDriveRootsOnly && $agentConnectionRelease->isDriveRootsOnly())) {
                continue;
            }
            $this->revokeRelease($agentConnection, $agentConnectionRelease, $revokedByAccountId);
            $revokedCount++;
        }
        return $revokedCount;
    }

    /** Revokes one stored active release and records what each capability had (not while a release is replaced) */
    protected function revokeRelease(AgentConnection $agentConnection, AgentConnectionRelease $agentConnectionRelease, int $revokedByAccountId): void
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $this->revokeReleaseWithoutRights($agentConnection, $agentConnectionRelease, $revokedByAccountId);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    protected function revokeReleaseWithoutRights(AgentConnection $agentConnection, AgentConnectionRelease $agentConnectionRelease, int $revokedByAccountId): void
    {
        $agentConnectionRelease->revokedAt = new DateTime();
        $agentConnectionRelease->revokedByAccountId = $revokedByAccountId;
        $this->persistRelease($agentConnectionRelease);
        if ($this->isReplacingRelease) {
            return;
        }
        foreach (AgentConnectionPermission::CAPABILITIES as $capability) {
            $fromValue = static::describeReleaseValue($agentConnectionRelease, $capability);
            if ($fromValue !== AgentConnectionPermissionChangesService::VALUE_NOT_RELEASED) {
                $this->recordPermissionChange(
                    $agentConnection,
                    $agentConnectionRelease->isDriveRootsOnly() ? AgentConnectionPermissionChange::KIND_FOLDER_RELEASE : AgentConnectionPermissionChange::KIND_RELEASE,
                    $capability,
                    $agentConnectionRelease->agentSpaceId !== null ? (int)$agentConnectionRelease->agentSpaceId : null,
                    $fromValue,
                    AgentConnectionPermissionChangesService::VALUE_NOT_RELEASED,
                    $revokedByAccountId
                );
            }
        }
    }

    /**
     * Writes the releases for released drive roots again in spaces whose share of the whole connection ended
     * ({@see AgentConnectionDriveReleasesService::syncDriveRootsOnlyRelease()})
     *
     * @param int[] $agentSpaceIds
     */
    protected function restoreDriveRootsOnlyReleases(AgentConnection $agentConnection, array $agentSpaceIds, int $changedByAccountId): void
    {
        if ($agentSpaceIds === []) {
            return;
        }
        /** @var AgentConnectionDriveReleasesService $agentConnectionDriveReleasesService */
        $agentConnectionDriveReleasesService = DDDService::instance()->getService(AgentConnectionDriveReleasesService::class);
        foreach ($agentSpaceIds as $agentSpaceId) {
            // a fixed READ, not "as the connection" (also when the connection is at READ now): the owner just narrowed
            // the sharing, the restored share reads only, after a later raise of the connection too
            $agentConnectionDriveReleasesService->syncDriveRootsOnlyRelease($agentConnection, $agentSpaceId, $changedByAccountId, AgentConnectionPermission::LEVEL_READ, true);
        }
    }

    /** Stores a release (new, changed or revoked), past the rights of the repository: the caller decided who may */
    protected function persistRelease(AgentConnectionRelease $agentConnectionRelease): void
    {
        if ($agentConnectionRelease->isProjection()) {
            // a projection of a release to every space of an account stands for no row: written, it would become one
            throw new LogicException('A projection of a release to every space of an account is never stored; write the release it projects.');
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionRelease->update();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    protected function recordSettingChange(AgentConnection $agentConnection, string $operation, int $accountId, string $text): void
    {
        /** @var AgentConnectionActionsService $agentConnectionActionsService */
        $agentConnectionActionsService = DDDService::instance()->getService(AgentConnectionActionsService::class);
        $agentConnectionActionsService->recordAdministration($agentConnection, $operation, $accountId, $text);
    }

    /**
     * HOST HOOK. The spaces `$accountId` may share the connection with (the targets a screen offers). Default: a
     * system connection its own space; a mode-1 connection none (the application decides).
     *
     * @return int[]
     */
    public function findShareableAgentSpaceIdsOfAccount(AgentConnection $agentConnection, int $accountId): array
    {
        return $agentConnection->isAgentOwned() && $agentConnection->agentSpaceId !== null ? [(int)$agentConnection->agentSpaceId] : [];
    }

    /**
     * HOST HOOK. Whether `$accountId` may share the connection with the space. Default: the owner of a mode-1
     * connection; a system connection only by the application (its system right).
     */
    public function mayShareToAgentSpace(AgentConnection $agentConnection, int $accountId, int $agentSpaceId): bool
    {
        return !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null && (int)$agentConnection->accountId === $accountId;
    }

    /** The visible name of the My Drive root in refusals (the screens name it in their own words) */
    public const string MY_DRIVE_ROOT_NAME = 'My Drive';

    /** The visible name of the whole-account root in refusals (the screens name it in their own words) */
    public const string WHOLE_ACCOUNT_ROOT_NAME = 'Whole account';

    /**
     * HOST HOOK. Whether a connection whose drive root is the account's whole My Drive
     * ({@see AgentConnectionScopeBoundary::FOLDER_RULE_MY_DRIVE}) may be shared with the space `$agentSpaceId` by
     * `$accountId`, so that the members of that space reach every file of that person's own drive. Asked for every share
     * of the whole connection (the settings route, the release route, a share chosen at connect time) while the root is
     * active, and for every existing share when the root is added. Single folders of My Drive released to a space are
     * no share of the whole drive and never ask. Default: false; a whole My Drive is personal and stays with a
     * connection its owner alone sees. A host that allows it overrides this in its same-path subclass; the share's
     * levels still come from {@see buildShareCeilingsOfCapabilities()} and the owner's rights.
     */
    protected function mayShareWholeMyDriveRoot(AgentConnection $agentConnection, int $agentSpaceId, int $accountId): bool
    {
        return false;
    }

    /** Whether the connection has an active drive root of the whole My Drive */
    public function hasWholeMyDriveRoot(AgentConnection $agentConnection): bool
    {
        return in_array(AgentConnectionScopeBoundary::FOLDER_RULE_MY_DRIVE, $agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER_RULE), true);
    }

    /** Whether the whole My Drive root may go with a share of the connection to the space ({@see mayShareWholeMyDriveRoot()}) */
    public function isWholeMyDriveRootShareableToAgentSpace(AgentConnection $agentConnection, int $agentSpaceId, int $accountId): bool
    {
        return $this->mayShareWholeMyDriveRoot($agentConnection, $agentSpaceId, $accountId);
    }

    /**
     * Refuses a share of the whole connection to a space while its drive root is the whole My Drive and the host does
     * not allow it there ({@see mayShareWholeMyDriveRoot()}); a connection without that root passes
     *
     * @throws AgentConnectionRefusedException
     */
    public function requireWholeMyDriveRootShareableToAgentSpace(AgentConnection $agentConnection, int $agentSpaceId, int $accountId): void
    {
        if (!$this->hasWholeMyDriveRoot($agentConnection) || $this->mayShareWholeMyDriveRoot($agentConnection, $agentSpaceId, $accountId)) {
            return;
        }
        throw new AgentConnectionRefusedException(sprintf(
            'The root "%s" (the whole own drive of %s) stays with the connection\'s owner: it is not shared with a space. Remove the root "%s" first, or share single folders of it.',
            static::MY_DRIVE_ROOT_NAME,
            (string)($agentConnection->externalAddress ?? $agentConnection->getLabel()),
            static::MY_DRIVE_ROOT_NAME
        ));
    }

    /** Whether the connection has an active drive root of the whole account (My Drive plus every shared drive) */
    public function hasWholeAccountDriveRoot(AgentConnection $agentConnection): bool
    {
        return in_array(AgentConnectionScopeBoundary::FOLDER_RULE_WHOLE_ACCOUNT, $agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER_RULE), true);
    }

    /**
     * Refuses a share of the whole connection to any space while its drive root is the whole account: that root stays
     * with a connection its owner alone sees, without a host hook ({@see mayShareWholeMyDriveRoot()} covers MY_DRIVE
     * only; a host that allows My Drive in a space shares MY_DRIVE and ALL_SHARED_DRIVES instead). Asked by
     * {@see releaseToAgentSpace()}, so by every share path.
     *
     * @throws AgentConnectionRefusedException
     */
    public function requireNoWholeAccountDriveRootForShare(AgentConnection $agentConnection): void
    {
        if (!$this->hasWholeAccountDriveRoot($agentConnection)) {
            return;
        }
        throw new AgentConnectionRefusedException(sprintf(
            'The root "%s" (the whole own drive and every shared drive of %s) is only for a connection visible to its owner alone: it is not shared with a space. Remove the root "%s" first.',
            static::WHOLE_ACCOUNT_ROOT_NAME,
            (string)($agentConnection->externalAddress ?? $agentConnection->getLabel()),
            static::WHOLE_ACCOUNT_ROOT_NAME
        ));
    }

    /**
     * Refuses a folder id that is the top folder of the connection's own drive (an alias such as `root`, or the real id
     * the provider answers for it, {@see AgentConnectionDriveRootRulesService::isMyDriveTopFolderOfConnection()}): the
     * whole My Drive is the rule root MY_DRIVE, with its own gate and host hook, never a `FOLDER` root or boundary line.
     * Asked for a folder root ({@see AgentConnectionDriveReleasesService::addRoot()}), for the `FOLDER` lines a
     * settings request adds ({@see requireScopeBoundariesWithoutWholeMyDrive()}) and for the `FOLDER` lines of a release
     * ({@see releaseToAgentSpace()}). Fails closed: when the provider does not answer the id of My Drive, the folder is
     * refused (try again).
     *
     * @param string[] $folderItemIds
     * @throws AgentConnectionRefusedException
     */
    public function requireNoWholeMyDriveAmongFolderItemIds(AgentConnection $agentConnection, array $folderItemIds): void
    {
        /** @var AgentConnectionDriveRootRulesService $agentConnectionDriveRootRulesService */
        $agentConnectionDriveRootRulesService = DDDService::instance()->getService(AgentConnectionDriveRootRulesService::class);
        foreach (array_unique(array_map('strval', $folderItemIds)) as $folderItemId) {
            try {
                $isMyDriveTopFolder = $agentConnectionDriveRootRulesService->isMyDriveTopFolderOfConnection($agentConnection, $folderItemId);
            } catch (AgentConnectionRefusedException $providerRefusal) {
                throw new AgentConnectionRefusedException(sprintf(
                    'Whether the folder %s is the whole "%s" could not be checked at the provider, so it is not taken. Try again. (%s)',
                    $folderItemId,
                    static::MY_DRIVE_ROOT_NAME,
                    mb_substr($providerRefusal->getMessage(), 0, 300)
                ));
            }
            if ($isMyDriveTopFolder) {
                throw new AgentConnectionRefusedException(sprintf(
                    'The folder %s is the whole "%s": it is never a folder root or a folder boundary. Add the whole "%s" as the root kind MY_DRIVE instead (only for a connection its owner alone sees, unless the application allows a share), or pick folders inside it.',
                    $folderItemId,
                    static::MY_DRIVE_ROOT_NAME,
                    static::MY_DRIVE_ROOT_NAME
                ));
            }
        }
    }

    /**
     * Refuses the boundaries of a settings request when a `FOLDER` line it adds (one the connection does not carry yet)
     * names the whole My Drive ({@see requireNoWholeMyDriveAmongFolderItemIds()}). Lines the connection already carries
     * pass unchanged, so a stored connection is saved again as it is.
     *
     * @throws AgentConnectionRefusedException
     */
    public function requireScopeBoundariesWithoutWholeMyDrive(AgentConnection $agentConnection, AgentConnectionScopeBoundaries $requestedScopeBoundaries): void
    {
        $storedFolderItemIds = $agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER);
        $addedFolderItemIds = array_values(array_diff($requestedScopeBoundaries->normalized()->getValuesOfKind(AgentConnectionScopeBoundary::KIND_FOLDER), $storedFolderItemIds));
        if ($addedFolderItemIds !== []) {
            $this->requireNoWholeMyDriveAmongFolderItemIds($agentConnection, $addedFolderItemIds);
        }
    }

    /**
     * The spaces the whole connection is shared with now (its own space for a system connection, and every space a
     * release to every space of an account covers now), without the releases that exist only for drive roots released
     * to a space
     *
     * @return int[]
     */
    public function findWholeShareAgentSpaceIds(AgentConnection $agentConnection): array
    {
        $agentSpaceIds = [];
        foreach ($this->findEffectiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if (!$agentConnectionRelease->isDriveRootsOnly() && $agentConnectionRelease->agentSpaceId !== null) {
                $agentSpaceIds[] = (int)$agentConnectionRelease->agentSpaceId;
            }
        }
        if ($agentConnection->isAgentOwned() && $agentConnection->agentSpaceId !== null) {
            $agentSpaceIds[] = (int)$agentConnection->agentSpaceId;
        }
        return array_values(array_unique($agentSpaceIds));
    }

    /**
     * Refuses the whole My Drive as a root while the connection is shared with a space the host does not allow it for
     * ({@see mayShareWholeMyDriveRoot()}): by default on every connection that is not its owner's alone (a release for
     * released drive roots only is no share). Names the spaces.
     *
     * @throws AgentConnectionRefusedException
     */
    public function requireWholeMyDriveRootAllowedByShares(AgentConnection $agentConnection, int $accountId): void
    {
        $refusingAgentSpaceIds = [];
        foreach ($this->findWholeShareAgentSpaceIds($agentConnection) as $agentSpaceId) {
            if (!$this->mayShareWholeMyDriveRoot($agentConnection, $agentSpaceId, $accountId)) {
                $refusingAgentSpaceIds[] = $agentSpaceId;
            }
        }
        if ($refusingAgentSpaceIds === []) {
            return;
        }
        throw new AgentConnectionRefusedException(sprintf(
            'The root "%s" (the whole own drive) is only for a connection visible to its owner alone, and this one is shared with the space%s %s. End that share first, or add single folders of %s.',
            static::MY_DRIVE_ROOT_NAME,
            count($refusingAgentSpaceIds) === 1 ? '' : 's',
            implode(', ', $refusingAgentSpaceIds),
            static::MY_DRIVE_ROOT_NAME
        ));
    }

    /**
     * HOST HOOK: an owner-facing text of a connection widget (button labels, reasons) in the application's words and
     * language; `%s` placeholders take `$values` in order. Default: the English text.
     */
    public function getOwnerFacingText(string $textKey, string $englishText, string ...$values): string
    {
        return $values === [] ? $englishText : vsprintf($englishText, $values);
    }

    /**
     * HOST HOOK: how the readers of a conversation that {@see isConversationReadByOthers()} answered true for are
     * named to the model ("the shared team space, which all admins can read"). Default: a shared space.
     */
    public function describeConversationAudience(int $conversationId): string
    {
        return 'a shared space that other people can read';
    }

    /**
     * HOST HOOK (audience rule): whether people other than the conversation's owner read the conversation (a space
     * whose conversations its members read). There a connection is used only through a release to the conversation's
     * space; the owner's own access does not count. Default: true (fail closed): a host answers for its spaces — except
     * for an anchored space ({@see AgentSpaceAnchorsService::isAnchoredAgentSpaceReadByOthers()}): a conversation of a
     * personal space is read by its owner alone (false), one of a shared space by its audience (true).
     */
    public function isConversationReadByOthers(int $aIConversationId, AgentConnection $agentConnection): bool
    {
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        if (!$agentSpaceAnchorsService->isAnchoringInUse()) {
            return true;
        }
        /** @var AIConversationsService $aIConversationsService */
        $aIConversationsService = DDDService::instance()->getService(AIConversationsService::class);
        $agentSpaceId = $aIConversationsService->findAgentSpaceIdOfConversationId($aIConversationId);
        if ($agentSpaceId === null) {
            return true;
        }
        return $agentSpaceAnchorsService->isAnchoredAgentSpaceReadByOthers($agentSpaceId) ?? true;
    }

    /** Whether others read the conversation: a shared chat thread of a connection, or the host's answer */
    public function isConversationSharedWithOthers(int $aIConversationId, AgentConnection $agentConnection): bool
    {
        return $this->isSharedChatThread($aIConversationId) || $this->isConversationReadByOthers($aIConversationId, $agentConnection);
    }

    /** Whether the conversation is a thread in a chat channel that others read (not a direct message) */
    public function isSharedChatThread(int $aIConversationId): bool
    {
        if (!AgentConnectionsConfiguration::current()->isEnabled()) {
            return false;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreads::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->select("COUNT($alias.id)")
                ->andWhere("$alias.aiConversationId = :conversationId")->setParameter('conversationId', $aIConversationId)
                ->andWhere("$alias.readByOwnerOnly = :sharedThread")->setParameter('sharedThread', false);
            return (int)$queryBuilder->getQuery()->getSingleScalarResult() > 0;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Whether the conversation answers in a running thread of a chat connection (a channel thread others read or the
     * owner's direct messages): its answers are posted to the chat app, where no conversation widget renders. False
     * with connections switched off.
     */
    public function isAnsweredInChatThread(int $aIConversationId): bool
    {
        if (!AgentConnectionsConfiguration::current()->isEnabled()) {
            return false;
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionThreads::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->select("COUNT($alias.id)")
                ->andWhere("$alias.aiConversationId = :conversationId")->setParameter('conversationId', $aIConversationId)
                ->andWhere("$alias.endedAt IS NULL");
            return (int)$queryBuilder->getQuery()->getSingleScalarResult() > 0;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * HOST HOOK: the name of an agent space as the permission screens show it ("Team space"); default the configured
     * name of an anchored space ({@see AgentSpaceAnchorsService::findAnchoredAgentSpaceName()}), else "Space #<id>".
     * Since the permissions release.
     */
    public function describeAgentSpace(int $agentSpaceId): string
    {
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        return $agentSpaceAnchorsService->findAnchoredAgentSpaceName($agentSpaceId) ?? 'Space #' . $agentSpaceId;
    }

    /**
     * HOST HOOK: who works in an agent space, in one short line for the permission screens ("all admins, Slack
     * channels inherit"); null = nothing to say. Since the permissions release.
     */
    public function describeAgentSpaceMembers(int $agentSpaceId): ?string
    {
        return null;
    }

    /**
     * HOST HOOK. Whether `$accountId` is a member of the space: the ONLY gate of a release. Default: no (fail closed),
     * except for an anchored space ({@see AgentSpaceAnchorsService::isAccountIdMemberOfAnchoredAgentSpace()}: the
     * owner of a personal space, a member of the audience of a shared one).
     */
    public function isAccountMemberOfAgentSpace(int $accountId, int $agentSpaceId): bool
    {
        /** @var AgentSpaceAnchorsService $agentSpaceAnchorsService */
        $agentSpaceAnchorsService = DDDService::instance()->getService(AgentSpaceAnchorsService::class);
        return $agentSpaceAnchorsService->isAccountIdMemberOfAnchoredAgentSpace($accountId, $agentSpaceId) === true;
    }

    /**
     * HOST HOOK (bulk). The spaces of `$agentSpaceIds` that `$accountId` is a member of, in the given order. Default:
     * {@see isAccountMemberOfAgentSpace()} per space; a host whose membership is one query overrides this to answer a
     * list in one read. Must give the same answer as the single check.
     *
     * @param int[] $agentSpaceIds
     * @return int[]
     */
    public function findMemberAgentSpaceIds(int $accountId, array $agentSpaceIds): array
    {
        $memberAgentSpaceIds = [];
        foreach ($agentSpaceIds as $agentSpaceId) {
            if ($this->isAccountMemberOfAgentSpace($accountId, (int)$agentSpaceId)) {
                $memberAgentSpaceIds[] = (int)$agentSpaceId;
            }
        }
        return $memberAgentSpaceIds;
    }

    /**
     * The connection a tool call names: an id, its display name (case-insensitive) or its external address. Without a
     * reference: the only one that offers the capability; else the main connection of the capability in the call's
     * agent space `$agentSpaceId` ({@see findMainConnectionOfAgentSpace()}, since 0.25.0); else the owner's standard
     * account of the capability ({@see isOwnerMainOfCapability()}, the main mark of the place "owner").
     *
     * @throws AgentConnectionRefusedException none, unknown, or several and none named
     */
    public function resolveConnectionForCapability(AgentConnections $usableConnections, string $capability, ?string $connectionReference, ?int $agentSpaceId = null, ?int $actingAccountId = null, ?AgentConnectionReach $agentConnectionReach = null): AgentConnection
    {
        $offeringConnections = [];
        foreach ($usableConnections->getElements() as $agentConnection) {
            // a connection nobody sorted yet is not used (its person chooses what it is for first)
            if ($this->isPurposeChoicePending($agentConnection)) {
                continue;
            }
            foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
                if ($agentConnectionPermission->capability === $capability && $agentConnectionPermission->level !== AgentConnectionPermission::LEVEL_OFF) {
                    $offeringConnections[] = $agentConnection;
                    break;
                }
            }
        }
        if ($offeringConnections === []) {
            throw new AgentConnectionRefusedException("No connection with the capability $capability is available here. The account connects one in its connection settings.");
        }
        $connectionReference = $connectionReference !== null ? trim($connectionReference) : '';
        if ($connectionReference !== '') {
            foreach ($offeringConnections as $agentConnection) {
                if ((string)$agentConnection->id === $connectionReference) {
                    return $agentConnection;
                }
            }
            $matchingConnections = [];
            foreach ($offeringConnections as $agentConnection) {
                if (mb_strtolower((string)$agentConnection->displayName) === mb_strtolower($connectionReference)
                    || mb_strtolower((string)$agentConnection->externalAddress) === mb_strtolower($connectionReference)) {
                    $matchingConnections[] = $agentConnection;
                }
            }
            if (count($matchingConnections) === 1) {
                return $matchingConnections[0];
            }
            if (count($matchingConnections) > 1) {
                throw new AgentConnectionRefusedException("Several $capability connections are named \"$connectionReference\"; name one by its id: " . static::describeConnectionChoices(...$matchingConnections) . '.');
            }
            throw new AgentConnectionRefusedException("No $capability connection is named \"$connectionReference\". Available: " . static::describeConnectionChoices(...$offeringConnections) . '.');
        }
        // without a name: never silently a connection the account does not reach here (a personal one in a conversation
        // others read) while another one does; the named one goes through the gate as it is
        if ($actingAccountId !== null && $agentConnectionReach !== null && count($offeringConnections) > 1) {
            $reachableConnections = array_values(array_filter(
                $offeringConnections,
                fn(AgentConnection $offeringConnection): bool => $this->getAccessOfAccount($offeringConnection, $actingAccountId, $agentConnectionReach, $capability) !== null
            ));
            if ($reachableConnections !== []) {
                $offeringConnections = $reachableConnections;
            }
        }
        if (count($offeringConnections) === 1) {
            return $offeringConnections[0];
        }
        if ($agentSpaceId !== null) {
            $mainConnection = $this->findMainConnectionOfAgentSpace($agentSpaceId, $capability, ...$offeringConnections);
            if ($mainConnection !== null) {
                return $mainConnection;
            }
        }
        foreach ($offeringConnections as $agentConnection) {
            if ($this->isOwnerMainOfCapability($agentConnection, $capability)) {
                return $agentConnection;
            }
        }
        $candidateConnections = AgentConnections::newInstance();
        foreach ($offeringConnections as $agentConnection) {
            $candidateConnections->add($agentConnection);
        }
        throw AgentConnectionChoiceRequiredException::forCandidates(
            "Several $capability connections are available; name one with `connection`: " . static::describeConnectionChoices(...$offeringConnections) . '.',
            $capability,
            $candidateConnections
        );
    }

    /**
     * Makes a connection its owner's standard account of `$capability` (the owner's pick with "always use this one" on
     * a connection picker): the main mark of the place "owner" ({@see setOwnerMainOfCapability()}). Returns the
     * connection, or null when `$accountId` may not set it (another account's connection, a system connection, a
     * connection that does not offer the capability).
     */
    public function rememberDefaultConnection(int $connectionId, string $capability, int $accountId): ?AgentConnection
    {
        $agentConnection = $this->findIgnoringRights($connectionId);
        if ($agentConnection === null || $agentConnection->isAgentOwned() || (int)($agentConnection->accountId ?? 0) !== $accountId
            || !$this->offersCapability($agentConnection, $capability)) {
            return null;
        }
        $this->setOwnerMainOfCapability($agentConnection, $capability, true, $accountId);
        return $agentConnection;
    }

    /** Whether the connection is its owner's standard account of `$capability` (the place "owner"; the capability above OFF) */
    public function isOwnerMainOfCapability(AgentConnection $agentConnection, string $capability): bool
    {
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability === $capability && $agentConnectionPermission->isMain && $agentConnectionPermission->level !== AgentConnectionPermission::LEVEL_OFF) {
                return true;
            }
        }
        return false;
    }

    /** Whether the connection is its owner's standard account of any capability */
    public function isOwnerMainOfAnyCapability(AgentConnection $agentConnection): bool
    {
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->isMain && $agentConnectionPermission->level !== AgentConnectionPermission::LEVEL_OFF) {
                return true;
            }
        }
        return false;
    }

    /**
     * Sets or clears the owner's standard account of `$capability` (the main mark of the place "owner", stored on the
     * connection's permission row): setting it clears the mark of the owner's other connections for that capability,
     * one per owner and capability. Only an account's own connection (an account of the agent has no owner's place);
     * audited as a MAIN_CONNECTION change without a space.
     *
     * @throws AgentConnectionRefusedException no owner, or the capability not offered
     */
    public function setOwnerMainOfCapability(AgentConnection $agentConnection, string $capability, bool $isMain, int $changedByAccountId): void
    {
        if ($agentConnection->isAgentOwned() || $agentConnection->accountId === null) {
            throw new AgentConnectionRefusedException("The connection \"{$agentConnection->getLabel()}\" has no owner: its standard is chosen per team.");
        }
        if ($isMain && !$this->offersCapability($agentConnection, $capability)) {
            throw new AgentConnectionRefusedException("The connection \"{$agentConnection->getLabel()}\" does not offer $capability.");
        }
        $ownerAccountId = (int)$agentConnection->accountId;
        if ($this->isOwnerMainOfCapability($agentConnection, $capability) === $isMain) {
            return;
        }
        if ($isMain) {
            foreach ($this->findConnectionsOfAccountInStatuses($ownerAccountId, AgentConnectionReach::inSpace(null), [AgentConnection::STATUS_CONNECTED, AgentConnection::STATUS_EXPIRED, AgentConnection::STATUS_GRANT_REVOKED, AgentConnection::STATUS_PAUSED])->getElements() as $otherConnection) {
                if ((int)$otherConnection->id === (int)$agentConnection->id || $otherConnection->isAgentOwned() || (int)($otherConnection->accountId ?? 0) !== $ownerAccountId) {
                    continue;
                }
                $this->storeOwnerMainOfCapability($otherConnection, $capability, false);
            }
        }
        $this->storeOwnerMainOfCapability($agentConnection, $capability, $isMain);
        $this->recordPermissionChange($agentConnection, AgentConnectionPermissionChange::KIND_MAIN_CONNECTION, $capability, null, $isMain ? 'NO' : 'YES', $isMain ? 'YES' : 'NO', $changedByAccountId);
        $this->recordSettingChange($agentConnection, AgentConnectionAction::OPERATION_SETTINGS, $changedByAccountId, sprintf(
            '%s standard account for %s in the owner\'s own conversations',
            $isMain ? 'made the' : 'no longer the',
            $capability
        ));
    }

    /** Writes `isMain` of the connection's permission row of `$capability` (nothing when the row is missing or equal) */
    protected function storeOwnerMainOfCapability(AgentConnection $agentConnection, string $capability, bool $isMain): void
    {
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability !== $capability || $agentConnectionPermission->isMain === $isMain) {
                continue;
            }
            DDDService::instance()->deactivateEntityRightsRestrictions();
            try {
                $agentConnectionPermission->isMain = $isMain;
                $agentConnectionPermission->updatePartialIgnoringRights('isMain');
            } finally {
                DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
            }
        }
    }

    /** Whether the connection has the capability at a level above OFF. */
    public function offersCapability(AgentConnection $agentConnection, string $capability): bool
    {
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability === $capability && $agentConnectionPermission->level !== AgentConnectionPermission::LEVEL_OFF) {
                return true;
            }
        }
        return false;
    }

    /**
     * The `ConnectionStatus` widget's live read: the named connections `$accountId` reaches with `$agentConnectionReach`
     * (others are left out, never named), in the order named, each with its level per capability for the viewer, the
     * default flag, the lower-level note, the last error and whether the viewer may manage it.
     *
     * @param int[] $connectionIds
     */
    public function buildStatusViews(array $connectionIds, int $accountId, AgentConnectionReach $agentConnectionReach): AgentConnectionStatusViews
    {
        $agentConnectionStatusViews = AgentConnectionStatusViews::newInstance();
        $reachableConnections = [];
        foreach ($this->findConnectionsForStatusView($accountId, $agentConnectionReach)->getElements() as $agentConnection) {
            $reachableConnections[(int)$agentConnection->id] = $agentConnection;
        }
        foreach (array_values(array_unique(array_map('intval', $connectionIds))) as $connectionId) {
            if (isset($reachableConnections[$connectionId])) {
                $agentConnectionStatusView = $this->buildStatusView($reachableConnections[$connectionId], $accountId, $agentConnectionReach);
                $agentConnectionStatusViews->add($agentConnectionStatusView);
            }
        }
        return $agentConnectionStatusViews;
    }

    /** One connection as the `ConnectionStatus` widget shows it to `$accountId`. */
    public function buildStatusView(AgentConnection $agentConnection, int $accountId, AgentConnectionReach $agentConnectionReach): AgentConnectionStatusView
    {
        $agentConnectionStatusView = new AgentConnectionStatusView();
        $agentConnectionStatusView->connectionId = (int)$agentConnection->id;
        $agentConnectionStatusView->name = $agentConnection->getLabel();
        $agentConnectionStatusView->provider = (string)$agentConnection->provider;
        $agentConnectionStatusView->externalAddress = $agentConnection->externalAddress;
        $agentConnectionStatusView->status = $agentConnection->status;
        $agentConnectionStatusView->visibility = $this->getVisibility($agentConnection);
        $agentConnectionStatusView->isDefault = $this->isOwnerMainOfAnyCapability($agentConnection);
        $agentConnectionStatusView->isAgentOwned = $agentConnection->isAgentOwned();
        $agentConnectionStatusView->mayManage = !$agentConnection->isAgentOwned() && (int)($agentConnection->accountId ?? 0) === $accountId;
        $agentConnectionStatusView->lastErrorText = $agentConnection->status === AgentConnection::STATUS_ERROR ? $agentConnection->lastErrorText : null;
        $agentConnectionStatusView->lastErrorAt = $agentConnection->status === AgentConnection::STATUS_ERROR ? $agentConnection->lastErrorAt : null;
        $agentConnectionStatusView->lastUsedAt = $agentConnection->lastUsedAt;
        $lowerLevelNotes = [];
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            $capability = (string)$agentConnectionPermission->capability;
            $lowerLevelNote = $this->explainLowerLevel($agentConnection, $capability, $accountId, $agentConnectionReach);
            if ($lowerLevelNote !== null) {
                $lowerLevelNotes[] = $lowerLevelNote;
            }
        }
        $agentConnectionStatusView->levels = $this->buildCapabilityLevels($agentConnection, $accountId, $agentConnectionReach);
        $agentConnectionStatusView->lowerLevelNote = $lowerLevelNotes !== [] ? implode(' ', array_values(array_unique($lowerLevelNotes))) : null;
        return $agentConnectionStatusView;
    }

    /**
     * The connections `$accountId` reaches with `$agentConnectionReach` as a status view shows them (the
     * `ConnectionStatus` widget): those of {@see findListedConnectionsOfAccount()} and the account's own disconnected
     * ones (REVOKED: shown as disconnected, with a new connect). Nothing of them is read; only for the view.
     */
    public function findConnectionsForStatusView(int $accountId, AgentConnectionReach $agentConnectionReach): AgentConnections
    {
        return $this->findConnectionsOfAccountInStatuses(
            $accountId,
            $agentConnectionReach,
            [AgentConnection::STATUS_CONNECTED, AgentConnection::STATUS_EXPIRED, AgentConnection::STATUS_GRANT_REVOKED, AgentConnection::STATUS_PAUSED, AgentConnection::STATUS_ERROR, AgentConnection::STATUS_REVOKED]
        );
    }

    /**
     * Of `$candidateConnections`, the main connection of `$capability` in the agent space: the one whose active release
     * to that space carries the main mark ({@see AgentConnectionCapabilityCeiling::$isMainInAgentSpace}). Null when none
     * of them is marked (the first candidate wins should two be marked).
     */
    public function findMainConnectionOfAgentSpace(int $agentSpaceId, string $capability, AgentConnection ...$candidateConnections): ?AgentConnection
    {
        foreach ($candidateConnections as $candidateConnection) {
            // a release to every space of an account carries its main mark per covered space (its projection here)
            foreach ($this->findEffectiveReleasesOfConnection($candidateConnection, $agentSpaceId)->getElements() as $agentConnectionRelease) {
                if ((int)$agentConnectionRelease->agentSpaceId === $agentSpaceId && $agentConnectionRelease->isMainForCapability($capability)) {
                    return $candidateConnection;
                }
            }
        }
        return null;
    }

    /**
     * Makes the connection the main connection of `$capability` in the agent space (`$isMain` true), or clears that mark
     * (false). `$agentSpaceId` null: the owner's own conversations ({@see setOwnerMainOfCapability()}). The mark stands on the connection's active release to the space, in its JSON ceilings (no table of its
     * own): the connection must be released to the space with that capability above OFF (a share of the whole
     * connection or a release for drive roots only). Setting it clears the mark of every other connection released to
     * the space for that capability: one main per space and capability. Audited on the connection.
     *
     * Rights: the same as managing the connection's shares. The caller (the route) requires a manageable connection;
     * here the account must be allowed to share it with that space ({@see findShareableAgentSpaceIdsOfAccount()},
     * {@see mayShareToAgentSpace()}).
     *
     * @throws AgentConnectionRefusedException not shareable with that space by this account, not released there, or the
     *     capability not released there
     */
    public function setMainConnectionOfAgentSpace(AgentConnection $agentConnection, ?int $agentSpaceId, string $capability, bool $isMain, int $changedByAccountId): void
    {
        $capability = strtoupper(trim($capability));
        if (!in_array($capability, AgentConnectionPermission::CAPABILITIES, true)) {
            throw new AgentConnectionRefusedException('capability: one of ' . implode(', ', AgentConnectionPermission::CAPABILITIES) . '.');
        }
        if ($agentSpaceId === null) {
            $this->setOwnerMainOfCapability($agentConnection, $capability, $isMain, $changedByAccountId);
            return;
        }
        if (!in_array($agentSpaceId, $this->findShareableAgentSpaceIdsOfAccount($agentConnection, $changedByAccountId), true)
            || !$this->mayShareToAgentSpace($agentConnection, $changedByAccountId, $agentSpaceId)) {
            throw new AgentConnectionRefusedException('This account cannot change what this connection is in that space.');
        }
        $spaceRelease = null;
        // the space's own release, else the projection of the release to every space of an account that covers it
        foreach ($this->findEffectiveReleasesOfConnection($agentConnection, $agentSpaceId)->getElements() as $agentConnectionRelease) {
            if ((int)$agentConnectionRelease->agentSpaceId === $agentSpaceId) {
                $spaceRelease = $agentConnectionRelease;
            }
        }
        $releasedLevel = $spaceRelease?->getCeilingOfCapability($capability) ?? AgentConnectionPermission::LEVEL_OFF;
        if ($isMain && ($spaceRelease === null || $releasedLevel === AgentConnectionPermission::LEVEL_OFF)) {
            throw new AgentConnectionRefusedException("The connection \"{$agentConnection->getLabel()}\" is not shared with that space for $capability: share it first, then make it the main connection there.");
        }
        if ($spaceRelease === null || $spaceRelease->isMainForCapability($capability) === $isMain) {
            return;
        }
        // no read cache to drop: the main mark is no part of what a reader may see (the ceilings' fingerprint leaves it out)
        if ($isMain) {
            foreach ($this->findEffectiveReleasesToAgentSpace($agentSpaceId)->getElements() as $otherRelease) {
                if ((int)$otherRelease->agentConnectionId === (int)$agentConnection->id || !$otherRelease->isMainForCapability($capability)) {
                    continue;
                }
                $this->writeMainMarkOfRelease($otherRelease, $capability, false, $agentSpaceId);
            }
        }
        $this->writeMainMarkOfRelease($spaceRelease, $capability, $isMain, $agentSpaceId);
        $this->recordPermissionChange($agentConnection, AgentConnectionPermissionChange::KIND_MAIN_CONNECTION, $capability, $agentSpaceId, $isMain ? 'NO' : 'YES', $isMain ? 'YES' : 'NO', $changedByAccountId);
        $this->recordSettingChange($agentConnection, AgentConnectionAction::OPERATION_SETTINGS, $changedByAccountId, sprintf(
            '%s main connection for %s in space %d',
            $isMain ? 'made the' : 'no longer the',
            $capability,
            $agentSpaceId
        ));
    }

    /**
     * Sets or clears the main mark of `$capability` in `$agentSpaceId` on the release that holds there: on a release to
     * one space its own mark, on a projection the per-space mark of the stored release to every space of an account
     * ({@see AgentConnectionCapabilityCeilings::withMainCapabilityInAgentSpace()})
     */
    protected function writeMainMarkOfRelease(AgentConnectionRelease $agentConnectionRelease, string $capability, bool $isMain, int $agentSpaceId): void
    {
        if (!$agentConnectionRelease->isProjection()) {
            $agentConnectionRelease->capabilityCeilings = ($agentConnectionRelease->capabilityCeilings ?? AgentConnectionCapabilityCeilings::fromLevelsByCapability([]))->withMainCapability($capability, $isMain);
            $this->persistRelease($agentConnectionRelease);
            return;
        }
        $accountSpacesRelease = $agentConnectionRelease->projectedFromReleaseId !== null
            ? $this->findActiveAccountSpacesReleaseById((int)$agentConnectionRelease->projectedFromReleaseId)
            : null;
        if ($accountSpacesRelease === null) {
            return;
        }
        $accountSpacesRelease->capabilityCeilings = ($accountSpacesRelease->capabilityCeilings ?? AgentConnectionCapabilityCeilings::fromLevelsByCapability([]))
            ->withMainCapabilityInAgentSpace($capability, $agentSpaceId, $isMain);
        $this->persistRelease($accountSpacesRelease);
    }

    /** The active release to every space of an account with this id, without rights; null when there is none (one row read) */
    protected function findActiveAccountSpacesReleaseById(int $agentConnectionReleaseId): ?AgentConnectionRelease
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionReleases::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.id = :agentConnectionReleaseId")->setParameter('agentConnectionReleaseId', $agentConnectionReleaseId)
                ->andWhere("$alias.targetType = :accountSpacesTargetType")->setParameter('accountSpacesTargetType', AgentConnectionRelease::TARGET_ACCOUNT_SPACES)
                ->andWhere("$alias.revokedAt IS NULL")
                ->setMaxResults(1);
            $agentConnectionRelease = $repository->find($queryBuilder, false)?->first();
            return $agentConnectionRelease instanceof AgentConnectionRelease ? $agentConnectionRelease : null;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** The active releases of every connection to one agent space (without rights) */
    public function findActiveReleasesToAgentSpace(int $agentSpaceId): AgentConnectionReleases
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionReleases::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentSpaceId = :agentSpaceId")->setParameter('agentSpaceId', $agentSpaceId)
                ->andWhere("$alias.revokedAt IS NULL");
            return $repository->find($queryBuilder, false) ?? AgentConnectionReleases::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * The agent spaces and capabilities in which the connection is the main connection, of the spaces `$agentConnectionReach`
     * admits (a conversation: its own space; a management view: every space), and the owner's own place (agent space
     * null) for the capabilities it is the owner's standard of
     */
    public function findMainMarksOfConnection(AgentConnection $agentConnection, AgentConnectionReach $agentConnectionReach): AgentConnectionMainMarks
    {
        $agentConnectionMainMarks = AgentConnectionMainMarks::newInstance();
        if (!$agentConnection->isAgentOwned()) {
            foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
                if ($agentConnectionPermission->isMain && $agentConnectionPermission->level !== AgentConnectionPermission::LEVEL_OFF) {
                    $agentConnectionMainMark = AgentConnectionMainMark::of(null, (string)$agentConnectionPermission->capability);
                    $agentConnectionMainMarks->add($agentConnectionMainMark);
                }
            }
        }
        foreach ($this->findEffectiveReleasesOfConnectionForReach($agentConnection, $agentConnectionReach)->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->agentSpaceId === null || !$agentConnectionReach->admitsReleaseTo((int)$agentConnectionRelease->agentSpaceId)) {
                continue;
            }
            foreach (($agentConnectionRelease->capabilityCeilings ?? null)?->getMainCapabilities() ?? [] as $mainCapability) {
                $agentConnectionMainMark = AgentConnectionMainMark::of((int)$agentConnectionRelease->agentSpaceId, $mainCapability);
                $agentConnectionMainMarks->add($agentConnectionMainMark);
            }
        }
        return $agentConnectionMainMarks;
    }

    /**
     * Per capability of the connection the level `$accountId` may use here and its cap ({@see AgentConnectionCapabilityLevel}):
     * the level is {@see getEffectiveLevel()}, the cap the application's limit ({@see findHighestAllowedLevel()}) lowered
     * to the ceiling of the share that reaches the account (none for its owner)
     */
    public function buildCapabilityLevels(AgentConnection $agentConnection, int $accountId, AgentConnectionReach $agentConnectionReach): AgentConnectionCapabilityLevels
    {
        $agentConnectionCapabilityLevels = AgentConnectionCapabilityLevels::newInstance();
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            $capability = (string)$agentConnectionPermission->capability;
            $agentConnectionAccess = $this->getAccessOfAccount($agentConnection, $accountId, $agentConnectionReach, $capability);
            $ceiling = $agentConnectionAccess === null
                ? AgentConnectionPermission::LEVEL_OFF
                : AgentConnectionPermission::lowerLevel($this->findHighestAllowedLevel($agentConnection, $capability), $agentConnectionAccess->getCeiling($capability));
            $agentConnectionCapabilityLevel = AgentConnectionCapabilityLevel::of(
                $capability,
                $this->getEffectiveLevel($agentConnection, $capability, $accountId, $agentConnectionReach),
                $ceiling
            );
            $agentConnectionCapabilityLevels->add($agentConnectionCapabilityLevel);
        }
        return $agentConnectionCapabilityLevels;
    }

    public static function describeConnectionChoices(AgentConnection ...$agentConnections): string
    {
        $choices = [];
        foreach ($agentConnections as $agentConnection) {
            $choices[] = '"' . $agentConnection->getLabel() . '" (id ' . $agentConnection->id . ')';
        }
        return implode(', ', $choices);
    }

    /** A new connection row of this stage, IN_PROGRESS until its connect completes */
    public function createPendingConnection(string $ownership, string $provider, ?int $accountId, ?int $connectedByAccountId, ?string $displayName, ?int $agentSpaceId = null): AgentConnection
    {
        $agentConnection = AgentConnection::newInstance();
        $agentConnection->ownership = $ownership;
        $agentConnection->provider = $provider;
        $agentConnection->accountId = $ownership === AgentConnection::OWNERSHIP_AGENT_OWNED ? null : $accountId;
        $agentConnection->agentSpaceId = $agentSpaceId;
        $agentConnection->connectedByAccountId = $connectedByAccountId;
        $agentConnection->displayName = $displayName !== null && trim($displayName) !== '' ? mb_substr(trim($displayName), 0, 100) : null;
        $agentConnection->status = AgentConnection::STATUS_IN_PROGRESS;
        $agentConnection->environment = AgentConnectionsConfiguration::current()->getCurrentStage();
        // what the account is for is chosen, never detected: a personal sign-in waits for its person's choice (the
        // pending marker); a system connection (the agent's own identity, a bot) is prefilled "for the agent", visible
        // and editable
        if ($ownership === AgentConnection::OWNERSHIP_AGENT_OWNED) {
            $agentConnection->purpose = AgentConnection::PURPOSE_AGENT;
            $agentConnection->purposeConfirmedAt = new DateTime();
            $agentConnection->purposeConfirmedByAccountId = $connectedByAccountId;
            $agentConnection->presetPurpose = AgentConnection::PURPOSE_AGENT;
        } else {
            $agentConnection->purpose = AgentConnection::PURPOSE_PENDING;
        }
        $this->persistIgnoringRights($agentConnection);
        return $agentConnection;
    }

    /**
     * A capability the grant covers starts at `$initialLevel`, one it does not cover is OFF. Existing levels are kept
     * (a reconnect does not reset what the owner chose).
     *
     * @param string[] $coveredCapabilities
     */
    public function ensurePermissions(AgentConnection $agentConnection, array $coveredCapabilities, ?int $grantedByAccountId, string $initialLevel = AgentConnectionPermission::LEVEL_READ): void
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $existingCapabilities = [];
            foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
                $existingCapabilities[$agentConnectionPermission->capability] = true;
                if (!in_array($agentConnectionPermission->capability, $coveredCapabilities, true) && $agentConnectionPermission->level !== AgentConnectionPermission::LEVEL_OFF) {
                    $agentConnectionPermission->level = AgentConnectionPermission::LEVEL_OFF;
                    $agentConnectionPermission->update();
                }
            }
            foreach ($coveredCapabilities as $capability) {
                if (isset($existingCapabilities[$capability])) {
                    continue;
                }
                $agentConnectionPermission = AgentConnectionPermission::newInstance();
                $agentConnectionPermission->agentConnectionId = (int)$agentConnection->id;
                $agentConnectionPermission->capability = $capability;
                // never above what the application allows for this capability (OFF when it is not offered)
                $agentConnectionPermission->level = AgentConnectionPermission::lowerLevel($initialLevel, $this->findHighestAllowedLevel($agentConnection, $capability));
                $agentConnectionPermission->grantedByAccountId = $grantedByAccountId;
                $agentConnectionPermission->update();
            }
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Sets the level of one capability; never above what the grant covers (a capability without a row stays OFF).
     *
     * @throws AgentConnectionRefusedException
     */
    public function setLevel(AgentConnection $agentConnection, string $capability, string $level, int $changedByAccountId): void
    {
        $this->invalidateReadCache($agentConnection);
        if (!in_array($level, AgentConnectionPermission::LEVELS, true)) {
            throw new AgentConnectionRefusedException('Unknown level.');
        }
        $this->requireLevelAllowed($agentConnection, $capability, $level);
        $missingScopes = $this->findMissingScopes($agentConnection, $capability, $level);
        if ($missingScopes !== []) {
            // incremental consent: the level takes effect only after the provider granted its additional scopes
            throw new AgentConnectionConsentRequiredException($capability, $level, $missingScopes);
        }
        foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability !== $capability) {
                continue;
            }
            $previousLevel = (string)$agentConnectionPermission->level;
            if ($previousLevel !== $level) {
                // a raise that does not arrive in a space whose release caps it: no effect there
                $cappingAgentSpaceId = null;
                foreach ($this->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
                    if ($agentConnectionRelease->agentSpaceId !== null
                        && AgentConnectionPermission::rankOfLevel($level) > AgentConnectionPermission::rankOfLevel($previousLevel)
                        && AgentConnectionPermission::rankOfLevel($agentConnectionRelease->getCeilingOfCapability($capability)) <= AgentConnectionPermission::rankOfLevel($previousLevel)) {
                        $cappingAgentSpaceId = (int)$agentConnectionRelease->agentSpaceId;
                    }
                }
                $this->recordPermissionChange($agentConnection, AgentConnectionPermissionChange::KIND_LEVEL, $capability, $cappingAgentSpaceId, $previousLevel, $level, $changedByAccountId,
                    $cappingAgentSpaceId !== null ? 'no effect in the space: its release caps ' . $capability : null, $cappingAgentSpaceId === null || !$agentConnection->isAgentOwned());
            }
            DDDService::instance()->deactivateEntityRightsRestrictions();
            try {
                $agentConnectionPermission->level = $level;
                $agentConnectionPermission->grantedByAccountId = $changedByAccountId;
                $agentConnectionPermission->update();
            } finally {
                DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
            }
            /** @var AgentConnectionActionsService $agentConnectionActionsService */
            $agentConnectionActionsService = DDDService::instance()->getService(AgentConnectionActionsService::class);
            $agentConnectionActionsService->recordAdministration($agentConnection, AgentConnectionAction::OPERATION_SETTINGS, $changedByAccountId, "level $capability $level");
            return;
        }
        throw new AgentConnectionRefusedException("The connection does not offer $capability; connect it again with that permission.");
    }

    /**
     * Refuses a level above what the application allows for the capability ({@see findHighestAllowedLevel()})
     *
     * @throws AgentConnectionRefusedException
     */
    public function requireLevelAllowed(AgentConnection $agentConnection, string $capability, string $level): void
    {
        $highestAllowedLevel = $this->findHighestAllowedLevel($agentConnection, $capability);
        if (AgentConnectionPermission::rankOfLevel($level) <= AgentConnectionPermission::rankOfLevel($highestAllowedLevel)) {
            return;
        }
        throw new AgentConnectionRefusedException($highestAllowedLevel === AgentConnectionPermission::LEVEL_OFF
            ? "$capability is not offered in this application."
            : "This application allows $capability at most at $highestAllowedLevel.");
    }

    /**
     * The scopes the provider has not granted yet for `$capability` at `$level`; empty for a provider without a
     * consent screen or when the grant covers the level.
     *
     * @return string[]
     */
    public function findMissingScopes(AgentConnection $agentConnection, string $capability, string $level): array
    {
        $oAuthAdapter = $this->findOAuthAdapterOfConnection($agentConnection);
        return $oAuthAdapter === null ? [] : $oAuthAdapter->findMissingScopes($agentConnection->getGrantedScopeList(), $capability, $level);
    }

    /** The highest level of `$capability` the provider's grant covers (OFF when not even READ) */
    public function findHighestGrantedLevel(AgentConnection $agentConnection, string $capability): string
    {
        $highestGrantedLevel = AgentConnectionPermission::LEVEL_OFF;
        foreach (AgentConnectionPermission::LEVELS as $level) {
            if ($level !== AgentConnectionPermission::LEVEL_OFF && $this->findMissingScopes($agentConnection, $capability, $level) === []) {
                $highestGrantedLevel = $level;
            }
        }
        return $highestGrantedLevel;
    }

    protected function findOAuthAdapterOfConnection(AgentConnection $agentConnection): ?OAuthAgentConnectionAdapter
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $agentConnectionAdapter = $agentConnectionAdaptersService->getAdapter((string)$agentConnection->provider);
        return $agentConnectionAdapter instanceof OAuthAgentConnectionAdapter ? $agentConnectionAdapter : null;
    }

    /** The addresses of a connection (its mailbox addresses, aliases), regardless of the caller's rights */
    public function findAddressesOfConnection(AgentConnection $agentConnection): AgentConnectionAddresses
    {
        return $this->findRowsOfConnectionIgnoringRights(AgentConnectionAddresses::getRepoClassInstance(), $agentConnection) ?? AgentConnectionAddresses::newInstance();
    }

    /** The chat users linked to accounts of an agent-owned connection, regardless of the caller's rights */
    public function findAccountLinksOfConnection(AgentConnection $agentConnection): AgentConnectionAccountLinks
    {
        return $this->findRowsOfConnectionIgnoringRights(AgentConnectionAccountLinks::getRepoClassInstance(), $agentConnection) ?? AgentConnectionAccountLinks::newInstance();
    }

    /** The rows of a per-connection set (`agentConnectionId`), read without rights */
    protected function findRowsOfConnectionIgnoringRights(DBEntitySet $repository, AgentConnection $agentConnection): mixed
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id);
            return $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    public function findPermissionsOfConnection(AgentConnection $agentConnection): AgentConnectionPermissions
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionPermissions::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id);
            return $repository->find($queryBuilder, false) ?? AgentConnectionPermissions::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** @var string The provider error limit's key in `AI.agentConnections.limits` */
    public const string PAUSE_AFTER_CONSECUTIVE_ERRORS_LIMIT = 'pauseAfterConsecutiveErrors';

    /** @var int The provider error limit when the config names none */
    public const int DEFAULT_PAUSE_AFTER_CONSECUTIVE_ERRORS = 5;

    /** @var string {@see recordProviderCallFailure()}: the provider refused to renew the grant; the row is GRANT_REVOKED */
    public const string FAILURE_OUTCOME_GRANT_REVOKED = 'GRANT_REVOKED';

    /** @var string {@see recordProviderCallFailure()}: the access ended (no refresh token, a refused login); the row is EXPIRED */
    public const string FAILURE_OUTCOME_EXPIRED = 'EXPIRED';

    /** @var string {@see recordProviderCallFailure()}: a failure towards the provider, counted toward the auto-pause */
    public const string FAILURE_OUTCOME_COUNTED = 'COUNTED';

    /** @var string {@see recordProviderCallFailure()}: a failure on our side, logged, counter and status untouched */
    public const string FAILURE_OUTCOME_NOT_COUNTED = 'NOT_COUNTED';

    /**
     * The one rule for a failed provider call, used by the gate and by every caller outside it (trigger poll, thread
     * reply, approval post), checked in this order along the exception chain:
     * - a refused grant renewal (`AgentConnectionGrantRevokedException`, Core's `OauthTokenRefreshRefusedException`):
     *   the row is marked GRANT_REVOKED ({@see markGrantRevoked()});
     * - an ended access (`AgentConnectionExpiredException`): EXPIRED ({@see markExpired()});
     * - a failure on our side ({@see isInternalProviderCallFailure()}): logged to the issues log, nothing changes;
     * - everything else, the network and transport layer and the provider's refusals included: counted, paused at
     *   the limit ({@see recordProviderError()}).
     *
     * @return string one of the FAILURE_OUTCOME_* constants
     */
    public function recordProviderCallFailure(AgentConnection $agentConnection, Throwable $callFailure, string $context = ''): string
    {
        $errorText = ($context !== '' ? $context . ': ' : '') . $callFailure->getMessage();
        for ($current = $callFailure; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof AgentConnectionGrantRevokedException || $current instanceof OauthTokenRefreshRefusedException) {
                $this->markGrantRevoked($agentConnection, $current->getMessage());
                return static::FAILURE_OUTCOME_GRANT_REVOKED;
            }
        }
        for ($current = $callFailure; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof AgentConnectionExpiredException) {
                $this->markExpired($agentConnection, $current->getMessage());
                return static::FAILURE_OUTCOME_EXPIRED;
            }
        }
        if ($this->isInternalProviderCallFailure($callFailure)) {
            $this->logInternalProviderCallFailure($agentConnection, $callFailure, $context);
            return static::FAILURE_OUTCOME_NOT_COUNTED;
        }
        $this->recordProviderError($agentConnection, $errorText);
        return static::FAILURE_OUTCOME_COUNTED;
    }

    /**
     * A failed lookup of one item that only adds to a message (the author's name, a message's permalink): a revoked or
     * expired grant marks the connection as for every call; any other failure is logged and never counted towards the
     * pause, since the item may be gone on the provider's side (a message deleted right after it was written answers
     * Slack's `message_not_found`) and the message is handled without it.
     */
    public function recordLookupFailure(AgentConnection $agentConnection, Throwable $lookupFailure, string $context): string
    {
        for ($current = $lookupFailure; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof AgentConnectionGrantRevokedException || $current instanceof OauthTokenRefreshRefusedException
                || $current instanceof AgentConnectionExpiredException
            ) {
                return $this->recordProviderCallFailure($agentConnection, $lookupFailure, $context);
            }
        }
        $this->logInternalProviderCallFailure($agentConnection, $lookupFailure, $context, 'not counted against the connection (a lookup that only adds to a message)');
        return static::FAILURE_OUTCOME_NOT_COUNTED;
    }

    /**
     * Whether a failed provider call failed on our own side (never counted against the connection), decided by type
     * along the exception chain, never by the message. Our types only, listed one by one:
     * {@see AgentConnectionInternalFailureException} (the token refresh lock held by another call, a cap of our client
     * on an answer: {@see AgentConnectionResponseTooLargeException}), {@see AgentConnectionCredentialsUnavailableException}
     * (no stored credentials, a system secret not set, a key that does not decrypt them),
     * {@see AgentConnectionMailAttachmentTooLargeException} (the attachment cap), the refusals of our own flow
     * ({@see AgentConnectionChoiceRequiredException}, {@see AgentConnectionApprovalPendingException},
     * {@see AgentConnectionConsentRequiredException}, {@see EvalOutboundRecipientBlockedException}), Core's
     * `CacheCapabilityUnavailableException` (a cache that cannot hold locks) and bugs (`Error`, `LogicException`).
     * A plain `AgentConnectionRefusedException` is no such type: it also carries the provider's refusals (a refused
     * IMAP or SMTP login, a mail host that does not resolve) and counts outside the gate. Everything else, the
     * network and transport layer included, is the provider's side. An application widens the list by overriding
     * this method.
     */
    public function isInternalProviderCallFailure(Throwable $callFailure): bool
    {
        for ($current = $callFailure; $current !== null; $current = $current->getPrevious()) {
            foreach (static::INTERNAL_FAILURE_CLASSES as $internalFailureClass) {
                if ($current instanceof $internalFailureClass) {
                    return true;
                }
            }
        }
        return false;
    }

    /** @var string[] The exception classes of failures on our side ({@see isInternalProviderCallFailure()}) */
    public const array INTERNAL_FAILURE_CLASSES = [
        AgentConnectionInternalFailureException::class,
        AgentConnectionCredentialsUnavailableException::class,
        AgentConnectionMailAttachmentTooLargeException::class,
        AgentConnectionChoiceRequiredException::class,
        AgentConnectionApprovalPendingException::class,
        AgentConnectionConsentRequiredException::class,
        EvalOutboundRecipientBlockedException::class,
        CacheCapabilityUnavailableException::class,
        Error::class,
        LogicException::class,
    ];

    /** A failure of our own around a provider call: logged, never counted against the connection */
    protected function logInternalProviderCallFailure(AgentConnection $agentConnection, Throwable $callFailure, string $context, string $consequence = 'not counted against the connection (a failure on our side)'): void
    {
        try {
            /** @var IssuesLogService $issuesLogService */
            $issuesLogService = DDDService::instance()->getService(IssuesLogService::class);
            $issuesLogService->logThrowable($callFailure, LogLevel::WARNING, [
                'agentConnectionId' => (int)$agentConnection->id,
                'context' => $context,
                'consequence' => $consequence,
            ]);
        } catch (Throwable) {
            error_log('AgentConnectionsService: connection ' . (int)$agentConnection->id . ' ' . $context . ': ' . $callFailure->getMessage());
        }
    }

    /** The number of provider errors in a row that pauses a connection */
    public function getPauseAfterConsecutiveErrors(): int
    {
        return AgentConnectionsConfiguration::current()->getLimit(static::PAUSE_AFTER_CONSECUTIVE_ERRORS_LIMIT, static::DEFAULT_PAUSE_AFTER_CONSECUTIVE_ERRORS);
    }

    /**
     * Whether a PAUSED connection was paused by its provider's errors (the counter stands at the limit), not by a
     * person (a pause or resume by a person resets the counter)
     */
    public function isPausedAfterProviderErrors(AgentConnection $agentConnection): bool
    {
        return $agentConnection->status === AgentConnection::STATUS_PAUSED
            && $agentConnection->consecutiveErrorCount >= $this->getPauseAfterConsecutiveErrors();
    }

    /**
     * Counts a provider error atomically (no full-row write: a running turn never turns a revoked or paused
     * connection back on, and parallel errors are all counted); pauses a CONNECTED connection at the limit. Counts
     * unconditionally: a caller holding a throwable uses {@see recordProviderCallFailure()}, which counts only what
     * the provider answered.
     */
    public function recordProviderError(AgentConnection $agentConnection, string $errorText): void
    {
        $now = new DateTime();
        $this->executeConnectionUpdate(
            'SET agentConnection.consecutiveErrorCount = agentConnection.consecutiveErrorCount + 1, agentConnection.lastErrorText = :lastErrorText, agentConnection.lastErrorAt = :now WHERE agentConnection.id = :agentConnectionId',
            ['lastErrorText' => mb_substr($errorText, 0, 500), 'now' => $now, 'agentConnectionId' => (int)$agentConnection->id]
        );
        $pausedRows = $this->executeConnectionUpdate(
            'SET agentConnection.status = :pausedStatus WHERE agentConnection.id = :agentConnectionId AND agentConnection.status = :connectedStatus AND agentConnection.consecutiveErrorCount >= :pauseLimit',
            ['pausedStatus' => AgentConnection::STATUS_PAUSED, 'connectedStatus' => AgentConnection::STATUS_CONNECTED, 'agentConnectionId' => (int)$agentConnection->id,
                'pauseLimit' => $this->getPauseAfterConsecutiveErrors()]
        );
        $agentConnection->consecutiveErrorCount++;
        $agentConnection->lastErrorText = mb_substr($errorText, 0, 500);
        $agentConnection->lastErrorAt = $now;
        if ($pausedRows > 0) {
            $agentConnection->status = AgentConnection::STATUS_PAUSED;
            $this->invalidateReadCache($agentConnection);
        }
    }

    /** Resets the error count and stamps the last use (at most once a minute); never touches the status */
    public function recordProviderSuccess(AgentConnection $agentConnection): void
    {
        $oneMinuteAgo = (new DateTime())->modify('-60 seconds');
        if ($agentConnection->consecutiveErrorCount === 0 && $agentConnection->lastUsedAt !== null && $agentConnection->lastUsedAt > $oneMinuteAgo) {
            return;
        }
        $now = new DateTime();
        $this->executeConnectionUpdate(
            'SET agentConnection.consecutiveErrorCount = 0, agentConnection.lastUsedAt = :now WHERE agentConnection.id = :agentConnectionId',
            ['now' => $now, 'agentConnectionId' => (int)$agentConnection->id]
        );
        $agentConnection->consecutiveErrorCount = 0;
        $agentConnection->lastUsedAt = $now;
    }

    /**
     * A grant that cannot be refreshed (no refresh token): CONNECTED or PAUSED becomes EXPIRED (a revoked connection stays
     * revoked). A refusal by the provider is {@see markGrantRevoked()}.
     */
    public function markExpired(AgentConnection $agentConnection, string $reason): void
    {
        $this->invalidateReadCache($agentConnection);
        $now = new DateTime();
        $expiredRows = $this->executeConnectionUpdate(
            'SET agentConnection.status = :expiredStatus, agentConnection.lastErrorText = :lastErrorText, agentConnection.lastErrorAt = :now'
            . ' WHERE agentConnection.id = :agentConnectionId AND agentConnection.status IN (:liveStatuses)',
            ['expiredStatus' => AgentConnection::STATUS_EXPIRED, 'lastErrorText' => mb_substr($reason, 0, 500), 'now' => $now,
                'agentConnectionId' => (int)$agentConnection->id, 'liveStatuses' => [AgentConnection::STATUS_CONNECTED, AgentConnection::STATUS_PAUSED]]
        );
        if ($expiredRows > 0) {
            $agentConnection->status = AgentConnection::STATUS_EXPIRED;
        }
        $agentConnection->lastErrorText = mb_substr($reason, 0, 500);
        $agentConnection->lastErrorAt = $now;
    }

    /**
     * The provider refused the refresh of the grant: CONNECTED, PAUSED or EXPIRED becomes GRANT_REVOKED (a disconnected
     * connection stays disconnected). The credentials stay; the account connects again. Since 0.25.0; before, the
     * refusal marked the connection EXPIRED ({@see markExpired()}).
     */
    public function markGrantRevoked(AgentConnection $agentConnection, string $reason): void
    {
        $this->invalidateReadCache($agentConnection);
        $now = new DateTime();
        $revokedRows = $this->executeConnectionUpdate(
            'SET agentConnection.status = :grantRevokedStatus, agentConnection.lastErrorText = :lastErrorText, agentConnection.lastErrorAt = :now'
            . ' WHERE agentConnection.id = :agentConnectionId AND agentConnection.status IN (:liveStatuses)',
            ['grantRevokedStatus' => AgentConnection::STATUS_GRANT_REVOKED, 'lastErrorText' => mb_substr($reason, 0, 500), 'now' => $now,
                'agentConnectionId' => (int)$agentConnection->id,
                'liveStatuses' => [AgentConnection::STATUS_CONNECTED, AgentConnection::STATUS_PAUSED, AgentConnection::STATUS_EXPIRED]]
        );
        if ($revokedRows > 0) {
            $previousTrigger = $this->usePermissionChangeTrigger(AgentConnectionPermissionChange::TRIGGER_PROVIDER);
            try {
                $this->recordPermissionChange($agentConnection, AgentConnectionPermissionChange::KIND_ACCESS, null, null, (string)$agentConnection->status, AgentConnection::STATUS_GRANT_REVOKED, null, mb_substr($reason, 0, 200));
            } finally {
                $this->usePermissionChangeTrigger($previousTrigger);
            }
            $agentConnection->status = AgentConnection::STATUS_GRANT_REVOKED;
        }
        $agentConnection->lastErrorText = mb_substr($reason, 0, 500);
        $agentConnection->lastErrorAt = $now;
    }

    /** One DQL UPDATE of the connection table; returns the changed row count */
    protected function executeConnectionUpdate(string $setAndWhereClause, array $parameters): int
    {
        $updateQuery = EntityManagerFactory::getInstance()->createQuery('UPDATE ' . DBAgentConnectionModel::class . ' agentConnection ' . $setAndWhereClause);
        $updateQuery->setParameters($parameters);
        return (int)$updateQuery->execute();
    }

    /**
     * Disconnect: revokes the grant at the provider (a failure there is recorded, the local end happens anyway),
     * deletes the credentials, revokes every release; the row and the audit stay.
     */
    public function disconnect(AgentConnection $agentConnection, int $disconnectedByAccountId): void
    {
        $this->invalidateReadCache($agentConnection);
        /** @var AgentConnectionCredentialSetsService $agentConnectionCredentialSetsService */
        $agentConnectionCredentialSetsService = DDDService::instance()->getService(AgentConnectionCredentialSetsService::class);
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $revokeNote = 'disconnected';
        try {
            $agentConnectionAdapter = $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
            if ($agentConnectionAdapter instanceof Adapters\OAuthAgentConnectionAdapter) {
                $agentConnectionAdapter->revokeGrant($agentConnectionCredentialSetsService->readSecrets($agentConnection));
                $revokeNote .= ', grant revoked at the provider';
            }
        } catch (\Throwable $revokeFailure) {
            $revokeNote .= ', revoke at the provider failed: ' . mb_substr($revokeFailure->getMessage(), 0, 200);
        }
        $agentConnectionCredentialSetsService->deleteSecrets($agentConnection);
        $this->revokeReleases($agentConnection, $disconnectedByAccountId, null);
        $this->recordPermissionChange($agentConnection, AgentConnectionPermissionChange::KIND_ACCESS, null, null, (string)$agentConnection->status, AgentConnection::STATUS_REVOKED, $disconnectedByAccountId);
        $agentConnection->status = AgentConnection::STATUS_REVOKED;
        $this->persistIgnoringRights($agentConnection);
        /** @var AgentConnectionActionsService $agentConnectionActionsService */
        $agentConnectionActionsService = DDDService::instance()->getService(AgentConnectionActionsService::class);
        $agentConnectionActionsService->recordAdministration($agentConnection, AgentConnectionAction::OPERATION_DISCONNECT, $disconnectedByAccountId, $revokeNote);
        foreach ($this->driveRootsChangedListeners as $driveRootsChangedListener) {
            try {
                $driveRootsChangedListener->afterDriveRootsChanged($agentConnection);
            } catch (\Throwable $listenerFailure) {
                // the disconnect stands; spaces left behind are unreachable (every access checks the connection)
                DDDService::instance()->getLogger()->warning('[AgentConnections] drive listener failed after disconnect', [
                    'listener' => $driveRootsChangedListener::class,
                    'agentConnectionId' => $agentConnection->id ?? null,
                    'reason' => $listenerFailure::class . ': ' . mb_substr($listenerFailure->getMessage(), 0, 500),
                ]);
            }
        }
    }

    /** Every change of a connection makes earlier cached reads unreachable ({@see AgentConnectionReadCacheService}) */
    protected function invalidateReadCache(AgentConnection $agentConnection): void
    {
        if (!isset($agentConnection->id)) {
            return;
        }
        /** @var AgentConnectionReadCacheService $agentConnectionReadCacheService */
        $agentConnectionReadCacheService = DDDService::instance()->getService(AgentConnectionReadCacheService::class);
        $agentConnectionReadCacheService->invalidateConnection($agentConnection);
    }

    public function persistIgnoringRights(AgentConnection $agentConnection): void
    {
        $this->invalidateReadCache($agentConnection);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnection->update();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** @return string[] the external addresses (channels, mailboxes) configured on the connection */
    public function findConfiguredAddressesOfConnection(AgentConnection $agentConnection): array
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionAddresses::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id);
            $agentConnectionAddresses = $repository->find($queryBuilder, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $externalAddresses = [];
        foreach ($agentConnectionAddresses?->getElements() ?? [] as $agentConnectionAddress) {
            $externalAddresses[] = (string)$agentConnectionAddress->externalAddress;
        }
        return $externalAddresses;
    }

    /** Writes only the named columns of an existing connection (settings changed by a person while turns run) */
    public function persistPropertiesIgnoringRights(AgentConnection $agentConnection, string ...$propertyNames): void
    {
        $this->invalidateReadCache($agentConnection);
        $agentConnection->updatePartialIgnoringRights(...$propertyNames);
    }

    /** A connection by id, without rights (the caller decides access through {@see getAccessOfAccount()}) */
    public function findIgnoringRights(int $agentConnectionId): ?AgentConnection
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnection = $this->find($agentConnectionId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentConnection instanceof AgentConnection ? $agentConnection : null;
    }

    /**
     * The optional data step of the permissions release: every connection without a stored purpose (of every stage, also
     * revoked ones) stores the purpose its ownership stands for (agent-owned: AGENT, else PERSONAL), recorded in the
     * history as a backfill. It changes no behaviour: such a row already reads that purpose
     * ({@see findPurposeOfConnection()}). Nobody confirmed it, so `purposeConfirmedAt` stays empty and the screens keep
     * showing "not sorted yet" until a person confirms. Idempotent: only rows without a purpose are read.
     */
    public function backfillPurposesFromOwnership(bool $dryRun): AgentConnectionPurposeBackfill
    {
        if (!$this->getPermissionsSchemaService()->hasConnectionPermissionColumns()) {
            throw new AgentConnectionRefusedException('The purpose columns of AgentConnections are missing: apply the DDL of the permissions release first.');
        }
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnections::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.purpose IS NULL")->orderBy("$alias.id", 'ASC');
            $connectionsWithoutPurpose = $repository->find($queryBuilder, false) ?? AgentConnections::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        $purposeBackfill = AgentConnectionPurposeBackfill::newInstance();
        foreach ($connectionsWithoutPurpose->getElements() as $agentConnection) {
            $purpose = static::findPurposeOfOwnership($agentConnection);
            $purposeBackfill->foundCount++;
            if ($purpose === AgentConnection::PURPOSE_AGENT) {
                $purposeBackfill->agentCount++;
            } else {
                $purposeBackfill->personalCount++;
            }
            if ($dryRun) {
                continue;
            }
            $agentConnection->purpose = $purpose;
            $this->persistPropertiesIgnoringRights($agentConnection, 'purpose');
            $this->getPermissionChangesService()->recordChange($agentConnection, AgentConnectionPermissionChange::KIND_PURPOSE, null, null, null, $purpose,
                AgentConnectionPermissionChange::TRIGGER_PURPOSE_BACKFILL, null, null);
            $purposeBackfill->writtenCount++;
        }
        return $purposeBackfill;
    }

    /**
     * Sets the step of one folder (drive root) for the team of a space: the FILES level the agent works with there in
     * that folder, never above the account's FILES level or the team's FILES step; null = as the account ("wie der
     * Account"). Stored in the space's release as a FOLDER_LEVEL line
     * ({@see AgentConnectionScopeBoundary::KIND_FOLDER_LEVEL}); nothing else of the release changes, except in a
     * release for drive roots only whose FILES step is a fixed cap below what this folder asks for: that step then
     * follows the account and every other folder of the release keeps its level as its own line (no folder widens).
     * The caller checked that the account manages the connection; here it must also be allowed to share with the space.
     *
     * @throws AgentConnectionRefusedException the folder is not shared with the team, a level above the account's or the
     *     team's, an unknown level, no right to share with the space
     */
    public function setTeamFolderLevel(AgentConnection $agentConnection, AgentConnectionDriveRoot $agentConnectionDriveRoot, int $agentSpaceId, ?string $level, int $changedByAccountId): void
    {
        $level = $level !== null && trim($level) !== '' ? strtoupper(trim($level)) : null;
        if ($level !== null && (!in_array($level, AgentConnectionPermission::LEVELS, true) || $level === AgentConnectionPermission::LEVEL_OFF)) {
            throw new AgentConnectionRefusedException('filesLevel: one of ' . implode(', ', array_diff(AgentConnectionPermission::LEVELS, [AgentConnectionPermission::LEVEL_OFF])) . ', or null for "as the account". To take a folder from a team, stop sharing it there.');
        }
        if ((int)$agentConnectionDriveRoot->agentConnectionId !== (int)$agentConnection->id || !isset($agentConnectionDriveRoot->id) || !$agentConnectionDriveRoot->isActive()) {
            throw new AgentConnectionRefusedException('Only an active folder of this connection gets a step for a team.');
        }
        if (!in_array($agentSpaceId, $this->findShareableAgentSpaceIdsOfAccount($agentConnection, $changedByAccountId), true)
            || !$this->mayShareToAgentSpace($agentConnection, $changedByAccountId, $agentSpaceId)) {
            throw new AgentConnectionRefusedException('This account cannot change what this connection is in that space.');
        }
        $rootId = (int)$agentConnectionDriveRoot->id;
        $spaceRelease = $this->findReleaseCoveringDriveRoot($agentConnection, $agentConnectionDriveRoot, $agentSpaceId);
        if ($spaceRelease === null) {
            throw new AgentConnectionRefusedException(UnsafeNameCharacters::escapeUnsafeNameCharacters(sprintf(
                'The folder "%s" is not shared with that team: share it (or the account) with the team first.',
                (string)($agentConnectionDriveRoot->itemName ?? $agentConnectionDriveRoot->itemId ?? $rootId)
            )));
        }
        if ($spaceRelease->isProjection()) {
            // the step of a folder is kept on the space's release; the release to every space holds for all of them
            throw new AgentConnectionRefusedException('The account reaches that team through its release to every space: share the account with that team on its own first, then give the folder its own step there.');
        }
        $connectionFilesLevel = $this->findOwnLevelOfCapability($agentConnection, AgentConnectionPermission::CAPABILITY_FILES);
        $askedLevel = $level ?? $connectionFilesLevel;
        if (AgentConnectionPermission::rankOfLevel($askedLevel) > AgentConnectionPermission::rankOfLevel($connectionFilesLevel)) {
            throw new AgentConnectionRefusedException(UnsafeNameCharacters::escapeUnsafeNameCharacters(sprintf(
                'filesLevel %s is above the FILES level of the connection "%s" (%s): a folder is never above its account.',
                $askedLevel,
                $agentConnection->getLabel(),
                $connectionFilesLevel
            )));
        }
        $teamCeiling = $spaceRelease->getCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES);
        $scopeBoundaries = ($spaceRelease->scopeBoundaries ?? null) ?? AgentConnectionScopeBoundaries::newInstance();
        $capabilityCeilings = $spaceRelease->capabilityCeilings ?? AgentConnectionCapabilityCeilings::fromLevelsByCapability([]);
        if (AgentConnectionPermission::rankOfLevel($askedLevel) > AgentConnectionPermission::rankOfLevel($teamCeiling)) {
            if (!$spaceRelease->isDriveRootsOnly()) {
                throw new AgentConnectionRefusedException(sprintf(
                    'filesLevel %s is above the team\'s FILES step (%s): raise the team\'s step for files first, then the folder.',
                    $askedLevel,
                    $teamCeiling
                ));
            }
            // a release for folders only: its FILES step follows the account from now on, every other folder keeps
            // the fixed step it had as its own line
            foreach ($this->findDriveRootIdsOfDriveRootsOnlyRelease($agentConnection, $agentSpaceId) as $otherRootId) {
                if ($otherRootId !== $rootId && $scopeBoundaries->findFolderLevel($otherRootId) === null) {
                    $scopeBoundaries = $scopeBoundaries->withFolderLevel($otherRootId, $teamCeiling);
                }
            }
            $filesCeilings = AgentConnectionCapabilityCeilings::fromLevelsByCapability([AgentConnectionPermission::CAPABILITY_FILES => AgentConnectionRelease::CEILING_AS_CONNECTION]);
            $capabilityCeilings = $filesCeilings->withMainCapabilitiesOf($capabilityCeilings);
        }
        $previousLevel = $scopeBoundaries->findFolderLevel($rootId);
        $spaceRelease->scopeBoundaries = $scopeBoundaries->withFolderLevel($rootId, $level);
        $spaceRelease->capabilityCeilings = $capabilityCeilings;
        $this->invalidateReadCache($agentConnection);
        $this->persistRelease($spaceRelease);
        $this->recordPermissionChange($agentConnection, AgentConnectionPermissionChange::KIND_FOLDER_RELEASE, AgentConnectionPermission::CAPABILITY_FILES, $agentSpaceId,
            $previousLevel ?? AgentConnectionPermissionChangesService::VALUE_FOLLOWS_CONNECTION, $level ?? AgentConnectionPermissionChangesService::VALUE_FOLLOWS_CONNECTION, $changedByAccountId,
            mb_substr('folder ' . (string)($agentConnectionDriveRoot->itemName ?? $agentConnectionDriveRoot->itemId ?? $rootId), 0, 200));
        $this->recordSettingChange($agentConnection, AgentConnectionAction::OPERATION_SETTINGS, $changedByAccountId, sprintf(
            'folder %d in space %d: %s',
            $rootId,
            $agentSpaceId,
            $level ?? 'as the account'
        ));
    }

    /**
     * The active release of the connection to the space through which the team uses the root: the release for drive
     * roots only when the root is restricted to spaces and released there, else the share of the whole connection
     * with FILES above OFF; null when the team does not use the root
     */
    public function findReleaseCoveringDriveRoot(AgentConnection $agentConnection, AgentConnectionDriveRoot $agentConnectionDriveRoot, int $agentSpaceId): ?AgentConnectionRelease
    {
        $isReleasedToSpace = in_array($agentSpaceId, $this->getDriveReleasesService()->findRootReleasesOfConnection($agentConnection)->getActiveAgentSpaceIdsOfRoot((int)$agentConnectionDriveRoot->id), true);
        // the release to every space of an account counts in each space it covers (a projection, read only)
        foreach ($this->findEffectiveReleasesOfConnection($agentConnection, $agentSpaceId)->getElements() as $agentConnectionRelease) {
            if ((int)$agentConnectionRelease->agentSpaceId !== $agentSpaceId || $agentConnectionRelease->getCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES) === AgentConnectionPermission::LEVEL_OFF) {
                continue;
            }
            if ($agentConnectionDriveRoot->isRestrictedToAgentSpaces() ? $isReleasedToSpace : !$agentConnectionRelease->isDriveRootsOnly()) {
                return $agentConnectionRelease;
            }
        }
        return null;
    }

    /** @return int[] The roots the connection's release for drive roots only to the space stands for (restricted, released there, active) */
    protected function findDriveRootIdsOfDriveRootsOnlyRelease(AgentConnection $agentConnection, int $agentSpaceId): array
    {
        $agentConnectionDriveReleasesService = $this->getDriveReleasesService();
        $agentConnectionDriveRootReleases = $agentConnectionDriveReleasesService->findRootReleasesOfConnection($agentConnection);
        $rootIds = [];
        foreach ($agentConnectionDriveReleasesService->findRootsOfConnection($agentConnection)->getElements() as $agentConnectionDriveRoot) {
            if (isset($agentConnectionDriveRoot->id) && $agentConnectionDriveRoot->isActive() && $agentConnectionDriveRoot->isRestrictedToAgentSpaces()
                && in_array($agentSpaceId, $agentConnectionDriveRootReleases->getActiveAgentSpaceIdsOfRoot((int)$agentConnectionDriveRoot->id), true)) {
                $rootIds[] = (int)$agentConnectionDriveRoot->id;
            }
        }
        return $rootIds;
    }

    protected function getDriveReleasesService(): AgentConnectionDriveReleasesService
    {
        /** @var AgentConnectionDriveReleasesService $agentConnectionDriveReleasesService */
        $agentConnectionDriveReleasesService = DDDService::instance()->getService(AgentConnectionDriveReleasesService::class);
        return $agentConnectionDriveReleasesService;
    }

    /** @var string The column of the per-connection default the connections redesign replaced (read by the data step only) */
    public const string LEGACY_DEFAULT_COLUMN = 'isDefaultForItsCapabilities';

    /**
     * The data step of the connections redesign for the standard account: every connection whose legacy column
     * `isDefaultForItsCapabilities` is set becomes its owner's standard account (`isMain` of its permission rows above
     * OFF) for each capability no other connection of the same owner is the standard of already. Idempotent (a set mark
     * is skipped), changes no level, no release and no access: the resolution order stays the same (the per-connection
     * default came after the space's main connection, so does the owner's mark). Without the column (a new
     * installation, or after its drop): nothing to do. `$apply` false = a dry run that writes nothing.
     *
     * @return AgentConnectionLegacyDefaultMoves One line per connection and capability, empty when nothing is to move
     */
    public function moveLegacyDefaultsToOwnerPlace(bool $apply): AgentConnectionLegacyDefaultMoves
    {
        $databaseConnection = EntityManagerFactory::getInstance()->getConnection();
        $connectionTableName = (string)DBAgentConnectionModel::getTableName();
        $platform = $databaseConnection->getDatabasePlatform();
        // the table name quoted: PostgreSQL folds an unquoted mixed-case name to lower case
        $columnNames = [];
        foreach ($databaseConnection->createSchemaManager()->listTableColumns($platform->quoteSingleIdentifier($connectionTableName)) as $columnKey => $tableColumn) {
            $columnNames[] = strtolower(trim((string)$tableColumn->getName(), '"`'));
        }
        if (!in_array(strtolower(static::LEGACY_DEFAULT_COLUMN), $columnNames, true)) {
            return AgentConnectionLegacyDefaultMoves::newInstance();
        }
        $flaggedConnectionIds = array_map('intval', $databaseConnection->fetchFirstColumn(sprintf(
            'SELECT %s FROM %s WHERE %s = %s ORDER BY %s DESC',
            $platform->quoteSingleIdentifier('id'),
            $platform->quoteSingleIdentifier($connectionTableName),
            $platform->quoteSingleIdentifier(static::LEGACY_DEFAULT_COLUMN),
            $platform->convertBooleans(true),
            $platform->quoteSingleIdentifier('id')
        )));
        $agentConnectionLegacyDefaultMoves = AgentConnectionLegacyDefaultMoves::newInstance();
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            foreach ($flaggedConnectionIds as $flaggedConnectionId) {
                $agentConnection = $this->findIgnoringRights($flaggedConnectionId);
                if ($agentConnection === null || $agentConnection->isAgentOwned() || $agentConnection->accountId === null) {
                    $agentConnectionLegacyDefaultMove = AgentConnectionLegacyDefaultMove::create($flaggedConnectionId, 0, AgentConnectionLegacyDefaultMove::CAPABILITY_WHOLE_CONNECTION, AgentConnectionLegacyDefaultMove::RESULT_SKIPPED_NO_OWNER);
                    $agentConnectionLegacyDefaultMoves->add($agentConnectionLegacyDefaultMove);
                    continue;
                }
                $ownerAccountId = (int)$agentConnection->accountId;
                foreach ($this->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
                    $capability = (string)$agentConnectionPermission->capability;
                    if ($agentConnectionPermission->level === AgentConnectionPermission::LEVEL_OFF) {
                        continue;
                    }
                    if ($agentConnectionPermission->isMain) {
                        $agentConnectionLegacyDefaultMove = AgentConnectionLegacyDefaultMove::create($flaggedConnectionId, $ownerAccountId, $capability, AgentConnectionLegacyDefaultMove::RESULT_ALREADY_STANDARD);
                        $agentConnectionLegacyDefaultMoves->add($agentConnectionLegacyDefaultMove);
                        continue;
                    }
                    $otherStandard = null;
                    foreach ($this->findConnectionsOfAccountInStatuses($ownerAccountId, AgentConnectionReach::inSpace(null), AgentConnection::STATUSES)->getElements() as $otherConnection) {
                        if ((int)$otherConnection->id !== $flaggedConnectionId && (int)($otherConnection->accountId ?? 0) === $ownerAccountId && $this->isOwnerMainOfCapability($otherConnection, $capability)) {
                            $otherStandard = $otherConnection;
                        }
                    }
                    if ($otherStandard !== null) {
                        $agentConnectionLegacyDefaultMove = AgentConnectionLegacyDefaultMove::create($flaggedConnectionId, $ownerAccountId, $capability, AgentConnectionLegacyDefaultMove::buildResultSkippedForOtherStandard((int)$otherStandard->id));
                        $agentConnectionLegacyDefaultMoves->add($agentConnectionLegacyDefaultMove);
                        continue;
                    }
                    if ($apply) {
                        $this->storeOwnerMainOfCapability($agentConnection, $capability, true);
                        $this->recordPermissionChange($agentConnection, AgentConnectionPermissionChange::KIND_MAIN_CONNECTION, $capability, null, 'NO', 'YES', null, 'data step: the former default of the connection', true);
                    }
                    $agentConnectionLegacyDefaultMove = AgentConnectionLegacyDefaultMove::create($flaggedConnectionId, $ownerAccountId, $capability, $apply ? AgentConnectionLegacyDefaultMove::RESULT_MADE_STANDARD : AgentConnectionLegacyDefaultMove::RESULT_WOULD_BECOME_STANDARD);
                    $agentConnectionLegacyDefaultMoves->add($agentConnectionLegacyDefaultMove);
                }
            }
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        return $agentConnectionLegacyDefaultMoves;
    }

    /** @var int Seconds after which a sign-in that never completed counts as abandoned (its state expired long before) */
    public const int ABANDONED_SIGN_IN_SECONDS = 86400;

    /**
     * Ends the sign-ins that never completed (IN_PROGRESS older than {@see ABANDONED_SIGN_IN_SECONDS}; such a sign-in
     * cannot be resumed, its state expired): a row nothing hangs on (no history entry, no action) is deleted, any other
     * is set REVOKED and kept (its history and log stay). Run by the sweep. Returns how many rows were ended.
     */
    public function endAbandonedSignIns(): int
    {
        $abandonedBefore = DateTime::fromTimestamp(time() - static::ABANDONED_SIGN_IN_SECONDS);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnections::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.status = :inProgress")->setParameter('inProgress', AgentConnection::STATUS_IN_PROGRESS)
                ->andWhere("$alias.created < :abandonedBefore")->setParameter('abandonedBefore', $abandonedBefore)
                ->orderBy("$alias.id", 'ASC');
            $abandonedConnections = $repository->find($queryBuilder, false) ?? AgentConnections::newInstance();
            $endedCount = 0;
            foreach ($abandonedConnections->getElements() as $agentConnection) {
                if ($this->hasHistoryOrActions($agentConnection)) {
                    $agentConnection->status = AgentConnection::STATUS_REVOKED;
                    $this->persistPropertiesIgnoringRights($agentConnection, 'status');
                } else {
                    $agentConnection->delete();
                }
                $endedCount++;
            }
            return $endedCount;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** Whether a history entry or an action names the connection (then the row is never deleted) */
    protected function hasHistoryOrActions(AgentConnection $agentConnection): bool
    {
        /** @var AgentConnectionActionsService $agentConnectionActionsService */
        $agentConnectionActionsService = DDDService::instance()->getService(AgentConnectionActionsService::class);
        if ($agentConnectionActionsService->countOfConnection((int)$agentConnection->id) > 0) {
            return true;
        }
        $repository = AgentConnectionPermissionChanges::getRepoClassInstance();
        $alias = $repository::getBaseModelAlias();
        $queryBuilder = $repository::createQueryBuilder(true);
        $queryBuilder->select("COUNT($alias.id)")->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id);
        return (int)$queryBuilder->getQuery()->getSingleScalarResult() > 0;
    }

    /** The connections of this stage, optionally of one owner account or only the system connections; newest first */
    public function findOfStage(?int $ownerAccountId = null, bool $onlySystem = false, ?string $provider = null): AgentConnections
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnections::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.environment = :currentStage")->setParameter('currentStage', AgentConnectionsConfiguration::current()->getCurrentStage())
                ->andWhere("$alias.status <> :revoked")->setParameter('revoked', AgentConnection::STATUS_REVOKED)
                ->orderBy("$alias.id", 'DESC');
            if ($ownerAccountId !== null) {
                $queryBuilder->andWhere("$alias.accountId = :ownerAccountId")->setParameter('ownerAccountId', $ownerAccountId);
            }
            if ($onlySystem) {
                $queryBuilder->andWhere("$alias.ownership = :agentOwned")->setParameter('agentOwned', AgentConnection::OWNERSHIP_AGENT_OWNED);
            }
            if ($provider !== null) {
                $queryBuilder->andWhere("$alias.provider = :provider")->setParameter('provider', $provider);
            }
            return $repository->find($queryBuilder, false) ?? AgentConnections::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Writes the boundaries of an active release as they stand on it (the read boundary of a place, since the
     * permissions release): the release itself stays, its ceilings and main marks unchanged; the read cache of the
     * connection is dropped. Nothing is normalized here: the caller keeps the system lines.
     */
    public function persistReleaseScopeBoundaries(AgentConnection $agentConnection, AgentConnectionRelease $agentConnectionRelease): void
    {
        $this->invalidateReadCache($agentConnection);
        $this->persistRelease($agentConnectionRelease);
    }
}
