<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Libs\Settings\AgentLimitSettings;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries;
use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItem;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootPlaceLevel;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootPlaceLevels;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootReleases;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoots;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Listeners\Connections\AgentConnectionDriveRootsChangedListener;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Infrastructure\Base\DateTime\DateTime;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Services\DDDService;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\Attribute\Required;
use Throwable;

/**
 * The four ways a drive item becomes a root of a drive connection, and taking it back:
 * - the agent's own identity: items shared with the identity arrive UNASSIGNED (visible to no one) until a holder of
 *   the system right assigns them ({@see discoverUnassignedItems()}, {@see assignRoot()});
 * - release to the agent: a person picks a folder or shared drive on their own connection; the backend shares it with
 *   the agent's identity with the person's token at the chosen role and adds it as a root of the agent's connection,
 *   only when the host allows publishing into the agent's space ({@see releaseToAgent()}, {@see revokeReleaseToAgent()});
 * - a person's own connection: the person picks roots in the browser; enforced by the application only (the token
 *   could read more) ({@see addRoot()} with WAY_PERSON_ROOT);
 * - a Picker selection on a separate Picker-only connection: the provider grants only the picked items (WAY_PICKER).
 * An ACTIVE root is a `FOLDER:` boundary line of the connection, written with a partial update; every change is
 * audited and announced to the {@see AgentConnectionDriveRootsChangedListener}s (the drive spaces, the live mounts).
 *
 * A root that ends keeps its row: REVOKED when a person took it away, LOST when the provider no longer has it
 * ({@see markLostRoots()}). Only ACTIVE roots carry a boundary line, so an ended root is used by nobody; a person
 * attaches it again with {@see addRoot()}.
 *
 * Which agent spaces use a root: all the connection is released to, until the root is restricted to agent spaces
 * ({@see releaseRootToAgentSpace()}, {@see revokeRootRelease()}, {@see followConnectionSharing()}). The rows
 * ({@see AgentConnectionDriveRootRelease}) keep who and when; what is enforced are the connection's
 * {@see AgentConnectionScopeBoundary::KIND_FOLDER_AGENT_SPACE} lines, which {@see AgentConnectionAccess} reads for
 * every reach through a release.
 */
class AgentConnectionDriveReleasesService
{
    public const string BOUNDARY_KIND_FOLDER = AgentConnectionDriveScopeService::BOUNDARY_KIND_FOLDER;

    /**
     * @var string[] the roles a release to the agent may grant (never organizer): every one unless the host setting
     *      `AI.agentConnections.operationLimits.driveShareRoles` names fewer ({@see getReleaseRoles()})
     */
    public const array RELEASE_ROLES = ['reader', 'commenter', 'writer', 'fileOrganizer'];

    /**
     * The roles a release to the agent may grant here: `AI.agentConnections.operationLimits.driveShareRoles`, only
     * values of {@see RELEASE_ROLES} (a setting narrows the list, never adds `organizer` or `owner`)
     *
     * @return string[]
     */
    public function getReleaseRoles(): array
    {
        return AgentLimitSettings::readStringList(AgentLimitSettings::CONNECTED_DRIVE_SHARE_ROLES, static::RELEASE_ROLES, static::RELEASE_ROLES);
    }

    /** @var string[] the kinds of item {@see addRoot()} attaches: a folder or a shared drive, never a single file */
    public const array ATTACHABLE_ROOT_KINDS = [AgentConnectionDriveRoot::KIND_FOLDER, AgentConnectionDriveRoot::KIND_SHARED_DRIVE];

    /** @var array<string, string> the stored name of a rule root per kind (a screen names it by its kind) */
    public const array RULE_ROOT_NAMES = [
        AgentConnectionDriveRoot::KIND_ALL_SHARED_DRIVES => 'All shared drives',
        AgentConnectionDriveRoot::KIND_WHOLE_ACCOUNT => 'Whole account',
        AgentConnectionDriveRoot::KIND_MY_DRIVE => 'My Drive',
    ];

    /** @var iterable<AgentConnectionDriveRootsChangedListener> */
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
     * The roots of a connection, oldest first. Without `$withRevoked` only the roots in use or waiting (ACTIVE,
     * UNASSIGNED): what every reader that resolves roots for the agent asks for. With it also the ended ones (REVOKED,
     * LOST), for a person's management view and the audit.
     */
    public function findRootsOfConnection(AgentConnection $agentConnection, bool $withRevoked = false): AgentConnectionDriveRoots
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            /** @var AgentConnectionDriveRootsService $agentConnectionDriveRootsService */
            $agentConnectionDriveRootsService = DDDService::instance()->getService(AgentConnectionDriveRootsService::class);
            $repository = $agentConnectionDriveRootsService->getEntitySetRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id);
            if (!$withRevoked) {
                $queryBuilder->andWhere("$alias.status NOT IN (:endedStatuses)")->setParameter('endedStatuses', AgentConnectionDriveRoot::ENDED_STATUSES);
            }
            $queryBuilder->orderBy("$alias.id", 'ASC');
            return $repository->find($queryBuilder, false) ?? AgentConnectionDriveRoots::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Adds an item the connection's token can reach as an ACTIVE root (the caller checked that `$accountId` manages the
     * connection). The item must be a folder or a shared drive: never the whole drive, never a single file (the picker
     * attaches only folders and shared drives; a file is reached through the folder that holds it). The whole My Drive
     * is the rule root MY_DRIVE ({@see addRuleRoot()}): its top folder is refused here by its alias and by the real id
     * the provider answers for it ({@see AgentConnectionsService::requireNoWholeMyDriveAmongFolderItemIds()}; a folder
     * with a parent or inside a shared drive is never that folder and needs no second read; when the provider does not
     * answer the id, the folder is refused).
     *
     * @throws AgentConnectionRefusedException the item is a whole drive or a file
     */
    public function addRoot(AgentConnection $agentConnection, string $itemId, int $accountId, string $releaseWay): AgentConnectionDriveRoot
    {
        $driveItem = $this->requireDriveAdapter($agentConnection)->getDriveItem($itemId);
        if ($driveItem->itemId === '' || in_array($itemId, AgentConnectionDriveRootRulesService::MY_DRIVE_ALIASES, true)
            || in_array($driveItem->itemId, AgentConnectionDriveRootRulesService::MY_DRIVE_ALIASES, true)) {
            throw new AgentConnectionRefusedException('A whole drive is never an item root: pick a folder or a shared drive, or add the whole My Drive as the root kind MY_DRIVE.');
        }
        if ($driveItem->parentIds === [] && ($driveItem->driveId ?? '') === '') {
            $this->getAgentConnectionsService()->requireNoWholeMyDriveAmongFolderItemIds($agentConnection, [$driveItem->itemId]);
        }
        if (!in_array(AgentConnectionDriveRoot::kindOfDriveItem($driveItem), self::ATTACHABLE_ROOT_KINDS, true)) {
            throw new AgentConnectionRefusedException("\"" . UnsafeNameCharacters::escapeUnsafeNameCharacters($driveItem->name) . "\" is a file: a root is a folder or a shared drive. Pick the folder that holds it.");
        }
        $agentConnectionDriveRoot = $this->upsertRoot($agentConnection, $driveItem, $releaseWay, AgentConnectionDriveRoot::STATUS_ACTIVE, $accountId);
        $this->writeFolderBoundary($agentConnection, $itemId, true, $agentConnectionDriveRoot);
        $this->recordAndAnnounce($agentConnection, $accountId, sprintf('root added: %s "%s" (%s, %s)', $itemId, $driveItem->name, $releaseWay, (string)$agentConnectionDriveRoot->rootKind));
        return $agentConnectionDriveRoot;
    }

    /**
     * Adds a rule root (no item; {@see AgentConnectionDriveRoot::RULE_KINDS}) as ACTIVE: every shared drive the
     * connection's account sees, or with WHOLE_ACCOUNT also its own drive, or with MY_DRIVE that own drive alone,
     * resolved at use ({@see AgentConnectionDriveRootRulesService}). The caller checked that `$accountId` manages the
     * connection; WHOLE_ACCOUNT is refused here on a system connection and while the whole connection is shared with a
     * space (no host hook: {@see AgentConnectionsService::requireNoWholeAccountDriveRootForShare()}); MY_DRIVE is refused here while
     * the connection is shared with a space the host does not allow it for
     * ({@see AgentConnectionsService::requireWholeMyDriveRootAllowedByShares()}). One active rule root per kind; an ended one
     * of the kind is attached again. The connection carries the rule as a {@see AgentConnectionScopeBoundary::KIND_FOLDER_RULE} line.
     *
     * @throws AgentConnectionRefusedException
     * @throws ConflictException a rule root of the kind is active already
     */
    public function addRuleRoot(AgentConnection $agentConnection, string $ruleKind, int $accountId, string $releaseWay): AgentConnectionDriveRoot
    {
        if (!in_array($ruleKind, AgentConnectionDriveRoot::RULE_KINDS, true)) {
            throw new AgentConnectionRefusedException('A rule root is one of ' . implode(', ', AgentConnectionDriveRoot::RULE_KINDS) . '.');
        }
        $this->requireDriveAdapter($agentConnection);
        if ($ruleKind === AgentConnectionDriveRoot::KIND_MY_DRIVE) {
            $this->getAgentConnectionsService()->requireWholeMyDriveRootAllowedByShares($agentConnection, $accountId);
        }
        if ($ruleKind === AgentConnectionDriveRoot::KIND_WHOLE_ACCOUNT
            && ($agentConnection->isAgentOwned() || $this->getAgentConnectionsService()->findWholeShareAgentSpaceIds($agentConnection) !== []
                || $this->getAgentConnectionsService()->findActiveAccountSpacesReleaseOfConnection($agentConnection) !== null)) {
            throw new AgentConnectionRefusedException('The root "Whole account" is only for a connection visible to its owner alone, and this one is shared with a space. End that share first, or add the whole My Drive and all shared drives as their own roots.');
        }
        $agentConnectionDriveRoot = $this->findRuleRoot($agentConnection, $ruleKind);
        if ($agentConnectionDriveRoot !== null && !$agentConnectionDriveRoot->hasEnded()) {
            throw new ConflictException("The connection already has an active root of the kind {$ruleKind}.");
        }
        $agentConnectionDriveRoot ??= AgentConnectionDriveRoot::newInstance();
        $agentConnectionDriveRoot->agentConnectionId = (int)$agentConnection->id;
        $agentConnectionDriveRoot->itemId = null;
        $agentConnectionDriveRoot->itemName = self::RULE_ROOT_NAMES[$ruleKind];
        $agentConnectionDriveRoot->rootKind = $ruleKind;
        $agentConnectionDriveRoot->releaseWay = $releaseWay;
        $agentConnectionDriveRoot->status = AgentConnectionDriveRoot::STATUS_ACTIVE;
        $agentConnectionDriveRoot->grantedByAccountId = $accountId;
        $agentConnectionDriveRoot->revokedAt = null;
        $agentConnectionDriveRoot->revokedByAccountId = null;
        $agentConnectionDriveRoot->restrictedToAgentSpaces = false;
        $storedRoot = $this->persistRoot($agentConnectionDriveRoot);
        $this->writeRuleBoundary($agentConnection, $ruleKind, true);
        $this->recordAndAnnounce($agentConnection, $accountId, sprintf('rule root added: %s (%s)', $ruleKind, $releaseWay));
        return $storedRoot;
    }

    /** Takes the active rule root of a kind away (REVOKED, with who and when); nothing at the provider is touched */
    public function removeRuleRoot(AgentConnection $agentConnection, string $ruleKind, int $accountId): void
    {
        $agentConnectionDriveRoot = $this->findRuleRoot($agentConnection, $ruleKind);
        if ($agentConnectionDriveRoot !== null && !$agentConnectionDriveRoot->hasEnded()) {
            $agentConnectionDriveRoot->status = AgentConnectionDriveRoot::STATUS_REVOKED;
            $agentConnectionDriveRoot->revokedAt = new DateTime();
            $agentConnectionDriveRoot->revokedByAccountId = $accountId;
            $this->persistRoot($agentConnectionDriveRoot, 'status', 'revokedAt', 'revokedByAccountId');
            $this->revokeActiveReleasesOfRoot($agentConnection, $agentConnectionDriveRoot, $accountId);
        }
        $this->writeRuleBoundary($agentConnection, $ruleKind, false);
        $this->recordAndAnnounce($agentConnection, $accountId, 'rule root removed: ' . $ruleKind);
    }

    /** The rule root of a kind: the active one, else the newest ended one, else null */
    public function findRuleRoot(AgentConnection $agentConnection, string $ruleKind): ?AgentConnectionDriveRoot
    {
        $foundRoot = null;
        foreach ($this->findRootsOfConnection($agentConnection, true)->getElements() as $agentConnectionDriveRoot) {
            if (!AgentConnectionDriveRootRulesService::isRuleRoot($agentConnectionDriveRoot) || $agentConnectionDriveRoot->rootKind !== $ruleKind) {
                continue;
            }
            if (!$agentConnectionDriveRoot->hasEnded()) {
                return $agentConnectionDriveRoot;
            }
            $foundRoot = $agentConnectionDriveRoot;
        }
        return $foundRoot;
    }

    /** Takes a root away (ACTIVE or UNASSIGNED → REVOKED, with who and when); the item itself is never touched */
    public function removeRoot(AgentConnection $agentConnection, string $itemId, int $accountId): void
    {
        $this->endRoot($agentConnection, $itemId, AgentConnectionDriveRoot::STATUS_REVOKED, $accountId);
        $this->recordAndAnnounce($agentConnection, $accountId, 'root removed: ' . $itemId);
    }

    /**
     * Marks a root the provider no longer has (the item was deleted or trashed, or its share was taken back there) as
     * LOST: no person revoked it, the row stays, nobody uses it any more.
     */
    public function markRootLost(AgentConnection $agentConnection, string $itemId): void
    {
        $this->endRoot($agentConnection, $itemId, AgentConnectionDriveRoot::STATUS_LOST, null);
        $this->recordAndAnnounce($agentConnection, null, 'root lost at the provider: ' . $itemId);
    }

    /**
     * Asks the provider for every ACTIVE root of a usable connection and marks the ones it no longer has as LOST: the
     * item is in the trash, or the provider answers that it does not exist (404 or 410). Any other refusal (a rate
     * limit, an expired grant, an outage) changes nothing. A root that is still there and carries another name at the
     * provider (renamed there, or a shared drive stored with the generic name of its top folder) gets that name, and
     * the listeners rebuild what shows it. Answers how many roots were lost.
     *
     * @throws AgentConnectionRefusedException the connection is no drive
     */
    public function markLostRoots(AgentConnection $agentConnection): int
    {
        if (!$agentConnection->isUsable()) {
            return 0;
        }
        $driveAdapter = $this->requireDriveAdapter($agentConnection);
        $lostCount = 0;
        $renamedItemIds = [];
        foreach ($this->findRootsOfConnection($agentConnection)->getElements() as $agentConnectionDriveRoot) {
            // a rule has no item to lose: what it stands for is read at the provider each time
            if (!$agentConnectionDriveRoot->isActive() || AgentConnectionDriveRootRulesService::isRuleRoot($agentConnectionDriveRoot)) {
                continue;
            }
            $driveItem = null;
            try {
                $driveItem = $driveAdapter->getDriveItem((string)$agentConnectionDriveRoot->itemId);
                $isLost = $driveItem->isTrashed;
            } catch (AgentConnectionRefusedException $providerRefusal) {
                // only "it does not exist" loses a root; everything else may pass and is asked again next time
                $isLost = preg_match('/\((404|410)\)/', $providerRefusal->getMessage()) === 1;
            }
            if ($isLost) {
                $this->markRootLost($agentConnection, (string)$agentConnectionDriveRoot->itemId);
                $lostCount++;
                continue;
            }
            if ($driveItem !== null) {
                // the provider confirmed the root: its last check for the screens
                $this->getDriveRootPathsService()->markRootChecked($agentConnectionDriveRoot);
            }
            if ($driveItem !== null && $this->takeProviderName($agentConnectionDriveRoot, $driveItem)) {
                $this->persistRoot($agentConnectionDriveRoot, 'itemName');
                $renamedItemIds[] = (string)$agentConnectionDriveRoot->itemId;
            }
        }
        if ($renamedItemIds !== []) {
            $this->recordAndAnnounce($agentConnection, null, 'root names read at the provider: ' . implode(', ', $renamedItemIds));
        }
        return $lostCount;
    }

    /**
     * Reads the kind of the roots that have none yet (rows from before the kind was kept) at the provider, one read
     * each, for a person's management view of a usable connection; with `$storeResolvedKinds` the kind is stored (a
     * request that writes), without it only the answer carries it (a request that reads writes nothing). A root the
     * provider does not answer for keeps UNKNOWN and is asked again at the next view. A shared drive stored with the
     * generic name of its top folder ({@see AgentConnectionDriveRoot::hasGenericSharedDriveName()}) is read the same
     * way and gets the drive's own name (stored, and the listeners told, only by a request that writes). Answers how
     * many roots were read.
     */
    public function resolveUnknownRootKinds(AgentConnection $agentConnection, AgentConnectionDriveRoots $agentConnectionDriveRoots, bool $storeResolvedKinds): int
    {
        if (!$agentConnection->isUsable()) {
            return 0;
        }
        $resolvedCount = 0;
        $driveAdapter = null;
        $renamedItemIds = [];
        foreach ($agentConnectionDriveRoots->getElements() as $agentConnectionDriveRoot) {
            $hasUnknownKind = ($agentConnectionDriveRoot->rootKind ?? AgentConnectionDriveRoot::KIND_UNKNOWN) === AgentConnectionDriveRoot::KIND_UNKNOWN;
            if ((!$hasUnknownKind && !$agentConnectionDriveRoot->hasGenericSharedDriveName()) || $agentConnectionDriveRoot->hasEnded()
                || AgentConnectionDriveRootRulesService::isRuleRoot($agentConnectionDriveRoot)
            ) {
                continue;
            }
            try {
                $driveAdapter ??= $this->requireDriveAdapter($agentConnection);
                $driveItem = $driveAdapter->getDriveItem((string)$agentConnectionDriveRoot->itemId);
                $agentConnectionDriveRoot->rootKind = AgentConnectionDriveRoot::kindOfDriveItem($driveItem);
                if (!$driveItem->isTrashed) {
                    $this->getDriveRootPathsService()->markRootChecked($agentConnectionDriveRoot);
                }
                if ($this->takeProviderName($agentConnectionDriveRoot, $driveItem)) {
                    $renamedItemIds[] = (string)$agentConnectionDriveRoot->itemId;
                }
            } catch (AgentConnectionRefusedException $providerRefusal) {
                DDDService::instance()->getLogger()->info('[AgentConnectionDriveRoots] kind of a root not resolved', [
                    'agentConnectionId' => $agentConnection->id ?? null,
                    'itemId' => $agentConnectionDriveRoot->itemId,
                    'reason' => mb_substr($providerRefusal->getMessage(), 0, 300),
                ]);
                continue;
            }
            if ($storeResolvedKinds) {
                $this->persistRoot($agentConnectionDriveRoot, 'rootKind', 'itemName');
            }
            $resolvedCount++;
        }
        if ($storeResolvedKinds && $renamedItemIds !== []) {
            $this->recordAndAnnounce($agentConnection, null, 'root names read at the provider: ' . implode(', ', $renamedItemIds));
        }
        return $resolvedCount;
    }

    /**
     * Takes the provider's name of the root's item when it differs from the stored one (and is not empty); true when
     * the name changed.
     */
    protected function takeProviderName(AgentConnectionDriveRoot $agentConnectionDriveRoot, AgentConnectionDriveItem $driveItem): bool
    {
        $providerName = mb_substr(trim($driveItem->name), 0, 255);
        if ($providerName === '' || $providerName === (string)($agentConnectionDriveRoot->itemName ?? '')) {
            return false;
        }
        $agentConnectionDriveRoot->itemName = $providerName;
        return true;
    }

    /**
     * Release to the agent: `$sourceConnection` is the releasing person's own drive connection (its token creates the
     * share), `$agentIdentityConnection` the agent's own drive identity (a system connection). Refused when the person
     * does not own the source, the provider does not let them share the item, or the host does not allow them to
     * publish into the agent connection's space.
     *
     * @throws AgentConnectionRefusedException
     */
    public function releaseToAgent(AgentConnection $sourceConnection, string $itemId, AgentConnection $agentIdentityConnection, string $role, int $accountId): AgentConnectionDriveRoot
    {
        if ($sourceConnection->isAgentOwned() || (int)$sourceConnection->accountId !== $accountId) {
            throw new AgentConnectionRefusedException('Only the owner of the drive connection releases its items.');
        }
        if (!$agentIdentityConnection->isAgentOwned() || (string)$agentIdentityConnection->externalAddress === '') {
            throw new AgentConnectionRefusedException('The target must be the agent\'s own drive identity (a system connection with an address).');
        }
        $releaseRoles = $this->getReleaseRoles();
        if (!in_array($role, $releaseRoles, true)) {
            throw new AgentConnectionRefusedException('Choose one of the roles: ' . implode(', ', $releaseRoles) . '.');
        }
        $agentSpaceId = $agentIdentityConnection->agentSpaceId;
        if ($agentSpaceId === null || !$this->getAgentConnectionsService()->mayShareToAgentSpace($agentIdentityConnection, $accountId, (int)$agentSpaceId)) {
            throw new AgentConnectionRefusedException('Publishing into the agent\'s space is not allowed for this account.');
        }
        $sourceAdapter = $this->requireDriveAdapter($sourceConnection);
        $driveItem = $sourceAdapter->getDriveItem($itemId);
        // Adding a member to a shared drive is a capability of the drive, which the read of an item never carries
        // (only a listing of drives does): for a shared drive the provider decides at the share itself. A folder or
        // file carries its own right to share.
        $isSharedDrive = AgentConnectionDriveRoot::kindOfDriveItem($driveItem) === AgentConnectionDriveRoot::KIND_SHARED_DRIVE;
        if (!$isSharedDrive && !$driveItem->canShare) {
            throw new AgentConnectionRefusedException(sprintf('The provider does not let this account share "%s" (it needs the right to share).', UnsafeNameCharacters::escapeUnsafeNameCharacters($driveItem->name)));
        }
        try {
            $sendResult = $sourceAdapter->shareDriveItem($itemId, (string)$agentIdentityConnection->externalAddress, $role);
        } catch (AgentConnectionRefusedException $providerRefusal) {
            if (!$isSharedDrive) {
                throw $providerRefusal;
            }
            throw new AgentConnectionRefusedException(sprintf('The provider does not let this account add a member to the shared drive "%s" (it needs the manager role there). %s', UnsafeNameCharacters::escapeUnsafeNameCharacters($driveItem->name), mb_substr($providerRefusal->getMessage(), 0, 300)));
        }
        $agentConnectionDriveRoot = $this->upsertRoot($agentIdentityConnection, $driveItem, AgentConnectionDriveRoot::WAY_RELEASED_TO_AGENT, AgentConnectionDriveRoot::STATUS_ACTIVE, $accountId);
        $agentConnectionDriveRoot->providerRole = $role;
        $agentConnectionDriveRoot->sourceAgentConnectionId = (int)$sourceConnection->id;
        $agentConnectionDriveRoot->providerPermissionId = $sendResult->externalId;
        $this->persistRoot($agentConnectionDriveRoot, 'providerRole', 'sourceAgentConnectionId', 'providerPermissionId');
        $this->writeFolderBoundary($agentIdentityConnection, $itemId, true, $agentConnectionDriveRoot);
        $this->recordAndAnnounce($agentIdentityConnection, $accountId, sprintf('released to the agent: %s "%s" as %s from connection #%d', $itemId, $driveItem->name, $role, (int)$sourceConnection->id));
        $this->getActionsService()->recordAdministration($sourceConnection, AgentConnectionAction::OPERATION_SETTINGS, $accountId, sprintf('shared %s with the agent\'s identity as %s', $itemId, $role));
        return $agentConnectionDriveRoot;
    }

    /**
     * Takes a release to the agent back: the share is deleted with the releasing person's token when that connection
     * is still usable, the root is removed either way. Allowed for the person who released it or a manager of system
     * connections (`$mayManageSystemConnections`, the host's answer).
     *
     * @throws AgentConnectionRefusedException
     */
    public function revokeReleaseToAgent(AgentConnectionDriveRoot $agentConnectionDriveRoot, int $accountId, bool $mayManageSystemConnections): string
    {
        if ((int)$agentConnectionDriveRoot->grantedByAccountId !== $accountId && !$mayManageSystemConnections) {
            throw new AgentConnectionRefusedException('Only the person who released it or a manager of the agent\'s connections takes it back.');
        }
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentIdentityConnection = $agentConnectionsService->findIgnoringRights((int)$agentConnectionDriveRoot->agentConnectionId);
        if (!$agentIdentityConnection instanceof AgentConnection) {
            throw new AgentConnectionRefusedException('The connection of this root no longer exists.');
        }
        $outcome = 'root removed';
        $sourceConnection = $agentConnectionDriveRoot->sourceAgentConnectionId !== null ? $agentConnectionsService->findIgnoringRights((int)$agentConnectionDriveRoot->sourceAgentConnectionId) : null;
        if ($sourceConnection instanceof AgentConnection && $sourceConnection->isUsable() && (string)$agentConnectionDriveRoot->providerPermissionId !== '') {
            try {
                $this->requireDriveAdapter($sourceConnection)->unshareDriveItem((string)$agentConnectionDriveRoot->itemId, (string)$agentConnectionDriveRoot->providerPermissionId);
                $outcome = 'share deleted and root removed';
            } catch (Throwable $unshareFailure) {
                // the root goes regardless (fail closed on our side); the remaining share is reported, not hidden
                $outcome = 'root removed; the share at the provider could not be deleted: ' . mb_substr($unshareFailure->getMessage(), 0, 200);
            }
        } else {
            $outcome = 'root removed; the releasing connection is gone or unusable, so the share stays at the provider until its owner removes it';
        }
        $this->removeRoot($agentIdentityConnection, (string)$agentConnectionDriveRoot->itemId, $accountId);
        return $outcome;
    }

    /** Assigns an UNASSIGNED item of the agent's identity as an ACTIVE root (the caller checked the system right) */
    public function assignRoot(AgentConnection $agentConnection, string $itemId, int $accountId): AgentConnectionDriveRoot
    {
        $agentConnectionDriveRoot = $this->findRoot($agentConnection, $itemId);
        if ($agentConnectionDriveRoot === null || $agentConnectionDriveRoot->status !== AgentConnectionDriveRoot::STATUS_UNASSIGNED) {
            throw new AgentConnectionRefusedException('This item is no unassigned share of the agent\'s identity.');
        }
        $agentConnectionDriveRoot->status = AgentConnectionDriveRoot::STATUS_ACTIVE;
        $agentConnectionDriveRoot->grantedByAccountId = $accountId;
        $this->persistRoot($agentConnectionDriveRoot, 'status', 'grantedByAccountId');
        $this->writeFolderBoundary($agentConnection, $itemId, true, $agentConnectionDriveRoot);
        $this->recordAndAnnounce($agentConnection, $accountId, 'unassigned item assigned as root: ' . $itemId);
        return $agentConnectionDriveRoot;
    }

    /**
     * The agent's own identity: items shared with it that are no root yet are stored UNASSIGNED (visible to no one).
     * For the sweep and the system screen. Answers how many new ones were found.
     */
    public function discoverUnassignedItems(AgentConnection $agentIdentityConnection): int
    {
        if (!$agentIdentityConnection->isAgentOwned() || !$agentIdentityConnection->isUsable()) {
            return 0;
        }
        $driveAdapter = $this->requireDriveAdapter($agentIdentityConnection);
        $knownItemIds = [];
        foreach ($this->findRootsOfConnection($agentIdentityConnection, true)->getElements() as $agentConnectionDriveRoot) {
            $knownItemIds[(string)$agentConnectionDriveRoot->itemId] = true;
        }
        $newCount = 0;
        $pageToken = null;
        for ($pageNumber = 0; $pageNumber < 10; $pageNumber++) {
            $sharedItems = $driveAdapter->listSharedWithMe($pageToken, 100);
            foreach ($sharedItems->getElements() as $driveItem) {
                if (isset($knownItemIds[$driveItem->itemId])) {
                    continue;
                }
                $this->upsertRoot($agentIdentityConnection, $driveItem, AgentConnectionDriveRoot::WAY_OWN_IDENTITY, AgentConnectionDriveRoot::STATUS_UNASSIGNED, null);
                $knownItemIds[$driveItem->itemId] = true;
                $newCount++;
            }
            $pageToken = $sharedItems->nextPageToken;
            if ($pageToken === null) {
                break;
            }
        }
        return $newCount;
    }

    /**
     * The releases of the roots of a connection to agent spaces, oldest first; with `$withRevoked` also the ones
     * taken back (the audit a management view shows).
     */
    public function findRootReleasesOfConnection(AgentConnection $agentConnection, bool $withRevoked = false): AgentConnectionDriveRootReleases
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $repository = AgentConnectionDriveRootReleases::getRepoClassInstance();
            $alias = $repository::getBaseModelAlias();
            $queryBuilder = $repository::createQueryBuilder(true);
            $queryBuilder->andWhere("$alias.agentConnectionId = :agentConnectionId")->setParameter('agentConnectionId', (int)$agentConnection->id);
            if (!$withRevoked) {
                $queryBuilder->andWhere("$alias.revokedAt IS NULL");
            }
            $queryBuilder->orderBy("$alias.id", 'ASC');
            return $repository->find($queryBuilder, false) ?? AgentConnectionDriveRootReleases::newInstance();
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /**
     * Releases an ACTIVE root to one agent space (the caller checked that `$accountId` manages the connection). From
     * the first release on the root is restricted to agent spaces: only the spaces it is released to use it. The root
     * works there at once: while the whole connection is not shared with the space, a release of the connection for
     * its released roots only stands there ({@see syncDriveRootsOnlyRelease()}, the space's team share of its roots):
     * FILES alone, no mail, calendar or contacts, no other root. A share of the whole connection to the space keeps
     * its own ceilings; the root works inside them.
     *
     * The team share follows the connection: `$filesLevel` equal to the connection's own FILES level, or null on a
     * new share, is stored "as the connection" (the agent works there with the connection's level of the moment); a
     * level below it is a fixed cap; a level above it is refused (400), as a place's own level is
     * ({@see AgentConnectionsService::buildTeamShareFilesCeiling()}).
     * Refused when the host does not let the account publish the connection into that space. A space the root is
     * already released to answers that release (with `$filesLevel`, the level of the space's roots-only release changes).
     *
     * @param string|null $filesLevel AgentConnectionPermission::LEVEL_*: the FILES level of the space's roots-only
     *                                release; null keeps the stored one ("as the connection" for a new one)
     * @throws AgentConnectionRefusedException
     */
    public function releaseRootToAgentSpace(AgentConnection $agentConnection, AgentConnectionDriveRoot $agentConnectionDriveRoot, int $agentSpaceId, int $accountId, ?string $filesLevel = null): AgentConnectionDriveRootRelease
    {
        $filesLevel = $filesLevel !== null && trim($filesLevel) !== '' ? strtoupper(trim($filesLevel)) : null;
        if ($filesLevel !== null && (!in_array($filesLevel, AgentConnectionPermission::LEVELS, true) || $filesLevel === AgentConnectionPermission::LEVEL_OFF)) {
            throw new AgentConnectionRefusedException('filesLevel: one of ' . implode(', ', array_diff(AgentConnectionPermission::LEVELS, [AgentConnectionPermission::LEVEL_OFF])) . ', or null for the level of the connection.');
        }
        $this->requireActiveRootOfConnection($agentConnection, $agentConnectionDriveRoot);
        $agentConnectionsService = $this->getAgentConnectionsService();
        if ($filesLevel !== null) {
            $connectionFilesLevel = $agentConnectionsService->findOwnLevelOfCapability($agentConnection, AgentConnectionPermission::CAPABILITY_FILES);
            if (AgentConnectionPermission::rankOfLevel($filesLevel) > AgentConnectionPermission::rankOfLevel($connectionFilesLevel)) {
                throw new AgentConnectionRefusedException(UnsafeNameCharacters::escapeUnsafeNameCharacters(sprintf(
                    'filesLevel %s is above the FILES level of the connection "%s" (%s): a team share is never above its connection. Leave filesLevel out to share at the connection\'s level (it then follows the connection), or choose a lower level.',
                    $filesLevel,
                    $agentConnection->getLabel(),
                    $connectionFilesLevel
                )));
            }
        }
        if ($agentSpaceId <= 0 || !in_array($agentSpaceId, $agentConnectionsService->findShareableAgentSpaceIdsOfAccount($agentConnection, $accountId), true)
            || !$agentConnectionsService->mayShareToAgentSpace($agentConnection, $accountId, $agentSpaceId)) {
            throw new AgentConnectionRefusedException('Publishing into this space is not allowed for this account.');
        }
        foreach ($this->findRootReleasesOfConnection($agentConnection)->getElements() as $existingRelease) {
            if ($existingRelease->agentConnectionDriveRootId === $agentConnectionDriveRoot->id && $existingRelease->agentSpaceId === $agentSpaceId) {
                $this->syncDriveRootsOnlyRelease($agentConnection, $agentSpaceId, $accountId, $filesLevel);
                return $existingRelease;
            }
        }
        $agentConnectionDriveRootRelease = AgentConnectionDriveRootRelease::newInstance();
        $agentConnectionDriveRootRelease->agentConnectionDriveRootId = $agentConnectionDriveRoot->id;
        $agentConnectionDriveRootRelease->agentConnectionId = $agentConnection->id;
        $agentConnectionDriveRootRelease->agentSpaceId = $agentSpaceId;
        $agentConnectionDriveRootRelease->grantedByAccountId = $accountId;
        $storedRelease = $this->persistRootRelease($agentConnectionDriveRootRelease);
        if (!$agentConnectionDriveRoot->isRestrictedToAgentSpaces()) {
            $agentConnectionDriveRoot->restrictedToAgentSpaces = true;
            $this->persistRoot($agentConnectionDriveRoot, 'restrictedToAgentSpaces');
        }
        $this->writeFolderBoundary($agentConnection, (string)$agentConnectionDriveRoot->itemId, true, $agentConnectionDriveRoot);
        $this->syncDriveRootsOnlyRelease($agentConnection, $agentSpaceId, $accountId, $filesLevel);
        $this->recordAndAnnounce($agentConnection, $accountId, sprintf('root %s released to agent space #%d (restricted to its released spaces)', (string)$agentConnectionDriveRoot->itemId, $agentSpaceId));
        return $storedRelease;
    }

    /**
     * Fills {@see AgentConnectionDriveRootRelease::$teamFilesLevel} and
     * {@see AgentConnectionDriveRootRelease::$effectiveTeamFilesLevel} of the releases of a drive answer: the FILES level
     * of the space's share as stored (null = as the connection) and what the agent works with there on the root, the
     * lowest of the connection's own FILES level of now, that explicit level and the root's place level. Read only;
     * nothing is stored or asked at the provider.
     */
    public function fillTeamFilesLevels(AgentConnection $agentConnection, AgentConnectionDriveRootReleases $agentConnectionDriveRootReleases, AgentConnectionDriveRoots $agentConnectionDriveRoots): void
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $connectionFilesLevel = $agentConnectionsService->findOwnLevelOfCapability($agentConnection, AgentConnectionPermission::CAPABILITY_FILES);
        $activeReleasesBySpaceId = [];
        // a space's own release first; a space reached only through the release to every space of an account shows its projection
        foreach ($agentConnectionsService->findEffectiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->agentSpaceId !== null && ($agentConnectionRelease->isProjection() ? !isset($activeReleasesBySpaceId[(int)$agentConnectionRelease->agentSpaceId]) : true)) {
                $activeReleasesBySpaceId[(int)$agentConnectionRelease->agentSpaceId] = $agentConnectionRelease;
            }
        }
        $rootsById = [];
        foreach ($agentConnectionDriveRoots->getElements() as $agentConnectionDriveRoot) {
            if (isset($agentConnectionDriveRoot->id)) {
                $rootsById[(int)$agentConnectionDriveRoot->id] = $agentConnectionDriveRoot;
            }
        }
        foreach ($agentConnectionDriveRootReleases->getElements() as $agentConnectionDriveRootRelease) {
            $agentConnectionDriveRootRelease->teamFilesLevel = null;
            $agentConnectionDriveRootRelease->effectiveTeamFilesLevel = null;
            if (!$agentConnectionDriveRootRelease->isActive()) {
                continue;
            }
            $spaceRelease = $activeReleasesBySpaceId[(int)$agentConnectionDriveRootRelease->agentSpaceId] ?? null;
            if ($spaceRelease === null) {
                $agentConnectionDriveRootRelease->effectiveTeamFilesLevel = AgentConnectionPermission::LEVEL_OFF;
                continue;
            }
            $agentConnectionDriveRootRelease->teamFilesLevel = $spaceRelease->findExplicitCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES);
            $effectiveLevel = AgentConnectionPermission::lowerLevel($connectionFilesLevel, $spaceRelease->getCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES));
            // the folder's own step for this team lowers it further
            $folderLevel = ($spaceRelease->scopeBoundaries ?? null)?->findFolderLevel((int)$agentConnectionDriveRootRelease->agentConnectionDriveRootId);
            if ($folderLevel !== null) {
                $effectiveLevel = AgentConnectionPermission::lowerLevel($effectiveLevel, $folderLevel);
            }
            $releasedRoot = $rootsById[(int)$agentConnectionDriveRootRelease->agentConnectionDriveRootId] ?? null;
            $agentConnectionDriveRootRelease->effectiveTeamFilesLevel = $releasedRoot !== null ? $releasedRoot->findEffectiveFilesLevelUnder($effectiveLevel) : $effectiveLevel;
        }
    }

    /**
     * Fills {@see AgentConnectionDriveRoot::$placeLevels} of every active root of a drive answer: the owner's place (an
     * account with an owner: the root's own level) and each team that uses the folder (the release that covers it,
     * {@see AgentConnectionsService::findReleaseCoveringDriveRoot()}, with the folder's line there). The effective level
     * of a team is the lowest of the account's FILES level, the team's FILES step, the folder's line and the root's own
     * place level. Read only. Call after {@see AgentConnectionDrivePlaceLevelsService::fillEffectiveFilesLevels()}.
     */
    public function fillPlaceLevels(AgentConnection $agentConnection, AgentConnectionDriveRoots $agentConnectionDriveRoots): void
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $connectionFilesLevel = $agentConnectionsService->findOwnLevelOfCapability($agentConnection, AgentConnectionPermission::CAPABILITY_FILES);
        $releasedAgentSpaceIds = [];
        // the spaces a release to every space of an account covers are teams too
        foreach ($agentConnectionsService->findEffectiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->agentSpaceId !== null) {
                $releasedAgentSpaceIds[(int)$agentConnectionRelease->agentSpaceId] = true;
            }
        }
        foreach ($agentConnectionDriveRoots->getElements() as $agentConnectionDriveRoot) {
            $placeLevels = AgentConnectionDriveRootPlaceLevels::newInstance();
            if (!$agentConnectionDriveRoot->isActive() || !isset($agentConnectionDriveRoot->id)) {
                $agentConnectionDriveRoot->placeLevels = $placeLevels;
                continue;
            }
            if (!$agentConnection->isAgentOwned() && $agentConnection->accountId !== null) {
                $ownerPlaceLevel = AgentConnectionDriveRootPlaceLevel::newInstance();
                $ownerPlaceLevel->placeKey = AgentConnectionPermissionProfilesService::PLACE_KEY_OWNER;
                $ownerPlaceLevel->filesLevel = $agentConnectionDriveRoot->filesLevel;
                $ownerPlaceLevel->effectiveFilesLevel = $agentConnectionDriveRoot->findEffectiveFilesLevelUnder($connectionFilesLevel);
                $placeLevels->add($ownerPlaceLevel);
            }
            foreach (array_keys($releasedAgentSpaceIds) as $agentSpaceId) {
                $coveringRelease = $agentConnectionsService->findReleaseCoveringDriveRoot($agentConnection, $agentConnectionDriveRoot, $agentSpaceId);
                if ($coveringRelease === null) {
                    continue;
                }
                $folderLevel = ($coveringRelease->scopeBoundaries ?? null)?->findFolderLevel((int)$agentConnectionDriveRoot->id);
                $teamLevel = AgentConnectionPermission::lowerLevel($connectionFilesLevel, $coveringRelease->getCeilingOfCapability(AgentConnectionPermission::CAPABILITY_FILES));
                if ($folderLevel !== null) {
                    $teamLevel = AgentConnectionPermission::lowerLevel($teamLevel, $folderLevel);
                }
                $teamPlaceLevel = AgentConnectionDriveRootPlaceLevel::newInstance();
                $teamPlaceLevel->placeKey = AgentConnectionPermissionProfilesService::buildPlaceKeyOfSpace($agentSpaceId);
                $teamPlaceLevel->agentSpaceId = $agentSpaceId;
                $teamPlaceLevel->filesLevel = $folderLevel;
                $teamPlaceLevel->effectiveFilesLevel = $agentConnectionDriveRoot->findEffectiveFilesLevelUnder($teamLevel);
                $placeLevels->add($teamPlaceLevel);
            }
            $agentConnectionDriveRoot->placeLevels = $placeLevels;
        }
    }

    /**
     * Restricts an ACTIVE root to agent spaces without naming one: no space uses it until it is released to one (the
     * owner's own reach stays). For a root that must leave a shared connection's spaces at once.
     *
     * @throws AgentConnectionRefusedException
     */
    public function restrictRootToAgentSpaces(AgentConnection $agentConnection, AgentConnectionDriveRoot $agentConnectionDriveRoot, int $accountId): void
    {
        $this->requireActiveRootOfConnection($agentConnection, $agentConnectionDriveRoot);
        if ($agentConnectionDriveRoot->isRestrictedToAgentSpaces()) {
            return;
        }
        $agentConnectionDriveRoot->restrictedToAgentSpaces = true;
        $this->persistRoot($agentConnectionDriveRoot, 'restrictedToAgentSpaces');
        $this->writeFolderBoundary($agentConnection, (string)$agentConnectionDriveRoot->itemId, true, $agentConnectionDriveRoot);
        $this->recordAndAnnounce($agentConnection, $accountId, sprintf('root %s restricted to agent spaces (none released yet)', (string)$agentConnectionDriveRoot->itemId));
    }

    /**
     * Takes the release of a root to an agent space back: the row keeps who and when, the root stays restricted (with
     * no release left, no space uses it). Allowed for the person who released it or a manager of system connections
     * (`$mayManageSystemConnections`, the host's answer).
     *
     * @throws AgentConnectionRefusedException
     */
    public function revokeRootRelease(AgentConnection $agentConnection, AgentConnectionDriveRootRelease $agentConnectionDriveRootRelease, int $accountId, bool $mayManageSystemConnections): void
    {
        if ($agentConnectionDriveRootRelease->agentConnectionId !== $agentConnection->id) {
            throw new AgentConnectionRefusedException('This release belongs to another connection.');
        }
        if ($agentConnectionDriveRootRelease->grantedByAccountId !== $accountId && !$mayManageSystemConnections) {
            throw new AgentConnectionRefusedException('Only the person who released it or a manager of the agent\'s connections takes it back.');
        }
        if (!$agentConnectionDriveRootRelease->isActive()) {
            return;
        }
        $agentConnectionDriveRootRelease->revokedAt = new DateTime();
        $agentConnectionDriveRootRelease->revokedByAccountId = $accountId;
        $this->persistRootRelease($agentConnectionDriveRootRelease, 'revokedAt', 'revokedByAccountId');
        $agentConnectionDriveRoot = $this->findRootById($agentConnection, (int)$agentConnectionDriveRootRelease->agentConnectionDriveRootId);
        if ($agentConnectionDriveRoot !== null && $agentConnectionDriveRoot->isActive()) {
            $this->writeFolderBoundary($agentConnection, (string)$agentConnectionDriveRoot->itemId, true, $agentConnectionDriveRoot);
        }
        $this->syncDriveRootsOnlyRelease($agentConnection, (int)$agentConnectionDriveRootRelease->agentSpaceId, $accountId);
        $this->recordAndAnnounce($agentConnection, $accountId, sprintf('release of root %s to agent space #%d taken back', (string)($agentConnectionDriveRoot?->itemId ?? '?'), (int)$agentConnectionDriveRootRelease->agentSpaceId));
    }

    /**
     * Lets a root follow the releases of its connection again (the caller checked that `$accountId` manages the
     * connection): its releases to agent spaces are revoked and the restriction ends, so every space the connection
     * is released to uses the root.
     *
     * @throws AgentConnectionRefusedException
     */
    public function followConnectionSharing(AgentConnection $agentConnection, AgentConnectionDriveRoot $agentConnectionDriveRoot, int $accountId): void
    {
        if ($agentConnectionDriveRoot->agentConnectionId !== $agentConnection->id) {
            throw new AgentConnectionRefusedException('This root belongs to another connection.');
        }
        if (!$agentConnectionDriveRoot->isRestrictedToAgentSpaces()) {
            return;
        }
        $releasedAgentSpaceIds = $this->revokeActiveReleasesOfRoot($agentConnection, $agentConnectionDriveRoot, $accountId);
        $agentConnectionDriveRoot->restrictedToAgentSpaces = false;
        $this->persistRoot($agentConnectionDriveRoot, 'restrictedToAgentSpaces');
        if ($agentConnectionDriveRoot->isActive()) {
            $this->writeFolderBoundary($agentConnection, (string)$agentConnectionDriveRoot->itemId, true, $agentConnectionDriveRoot);
        }
        foreach ($releasedAgentSpaceIds as $releasedAgentSpaceId) {
            $this->syncDriveRootsOnlyRelease($agentConnection, $releasedAgentSpaceId, $accountId);
        }
        $this->recordAndAnnounce($agentConnection, $accountId, sprintf('root %s follows the releases of its connection again', (string)$agentConnectionDriveRoot->itemId));
    }

    public function findRootById(AgentConnection $agentConnection, int $agentConnectionDriveRootId): ?AgentConnectionDriveRoot
    {
        foreach ($this->findRootsOfConnection($agentConnection, true)->getElements() as $agentConnectionDriveRoot) {
            if ($agentConnectionDriveRoot->id === $agentConnectionDriveRootId) {
                return $agentConnectionDriveRoot;
            }
        }
        return null;
    }

    /** @throws AgentConnectionRefusedException */
    protected function requireActiveRootOfConnection(AgentConnection $agentConnection, AgentConnectionDriveRoot $agentConnectionDriveRoot): void
    {
        if ($agentConnectionDriveRoot->agentConnectionId !== $agentConnection->id || !isset($agentConnectionDriveRoot->id)) {
            throw new AgentConnectionRefusedException('This root belongs to another connection.');
        }
        if (!$agentConnectionDriveRoot->isActive()) {
            throw new AgentConnectionRefusedException('Only an active root is released to agent spaces; attach it again first.');
        }
        if (AgentConnectionDriveRootRulesService::isRuleRoot($agentConnectionDriveRoot)) {
            throw new AgentConnectionRefusedException('A rule root follows the releases of its connection; it is not released to single agent spaces.');
        }
    }

    /**
     * Revokes every active release of one root to an agent space (the root ended, or follows its connection again)
     *
     * @return int[] the agent spaces the root was released to
     */
    protected function revokeActiveReleasesOfRoot(AgentConnection $agentConnection, AgentConnectionDriveRoot $agentConnectionDriveRoot, ?int $accountId): array
    {
        $agentSpaceIds = [];
        foreach ($this->findRootReleasesOfConnection($agentConnection)->getElements() as $agentConnectionDriveRootRelease) {
            if ($agentConnectionDriveRootRelease->agentConnectionDriveRootId !== $agentConnectionDriveRoot->id) {
                continue;
            }
            $agentConnectionDriveRootRelease->revokedAt = new DateTime();
            $agentConnectionDriveRootRelease->revokedByAccountId = $accountId;
            $this->persistRootRelease($agentConnectionDriveRootRelease, 'revokedAt', 'revokedByAccountId');
            if ($agentConnectionDriveRootRelease->agentSpaceId !== null) {
                $agentSpaceIds[$agentConnectionDriveRootRelease->agentSpaceId] = $agentConnectionDriveRootRelease->agentSpaceId;
            }
        }
        return array_values($agentSpaceIds);
    }

    /**
     * Brings the release of the connection to `$agentSpaceId` that exists only for released drive roots in step with
     * the roots released there ({@see AgentConnectionsService::writeDriveRootsOnlyRelease()}): its folder lines are
     * the active roots released to the space, it goes with the last one. A share of the whole connection to the space
     * stays as it is. Without an account (a root lost at the provider) the connection's owner is recorded.
     *
     * @param string|null $filesLevel the FILES level to set; null keeps the stored one
     * @param bool $isFixedFilesLevel true stores `$filesLevel` as a fixed cap, also at the connection's level
     */
    public function syncDriveRootsOnlyRelease(AgentConnection $agentConnection, int $agentSpaceId, ?int $accountId, ?string $filesLevel = null, bool $isFixedFilesLevel = false): void
    {
        if ($agentSpaceId <= 0) {
            return;
        }
        $agentConnectionDriveRootReleases = $this->findRootReleasesOfConnection($agentConnection);
        $driveRootItemIds = [];
        foreach ($this->findRootsOfConnection($agentConnection)->getElements() as $agentConnectionDriveRoot) {
            if (isset($agentConnectionDriveRoot->id) && $agentConnectionDriveRoot->isActive() && $agentConnectionDriveRoot->isRestrictedToAgentSpaces()
                && !AgentConnectionDriveRootRulesService::isRuleRoot($agentConnectionDriveRoot)
                && in_array($agentSpaceId, $agentConnectionDriveRootReleases->getActiveAgentSpaceIdsOfRoot((int)$agentConnectionDriveRoot->id), true)) {
                $driveRootItemIds[] = (string)$agentConnectionDriveRoot->itemId;
            }
        }
        $recordedAccountId = $accountId ?? (int)($agentConnection->accountId ?? 0);
        $this->getAgentConnectionsService()->writeDriveRootsOnlyRelease($agentConnection, $agentSpaceId, $driveRootItemIds, $filesLevel, $recordedAccountId, $isFixedFilesLevel);
    }

    public function findRoot(AgentConnection $agentConnection, string $itemId): ?AgentConnectionDriveRoot
    {
        foreach ($this->findRootsOfConnection($agentConnection, true)->getElements() as $agentConnectionDriveRoot) {
            // a rule root has no item: an empty item id never names it
            if ((string)$agentConnectionDriveRoot->itemId === $itemId && !AgentConnectionDriveRootRulesService::isRuleRoot($agentConnectionDriveRoot)) {
                return $agentConnectionDriveRoot;
            }
        }
        return null;
    }

    protected function upsertRoot(AgentConnection $agentConnection, AgentConnectionDriveItem $driveItem, string $releaseWay, string $status, ?int $accountId): AgentConnectionDriveRoot
    {
        $agentConnectionDriveRoot = $this->findRoot($agentConnection, $driveItem->itemId) ?? AgentConnectionDriveRoot::newInstance();
        $agentConnectionDriveRoot->agentConnectionId = (int)$agentConnection->id;
        $agentConnectionDriveRoot->itemId = $driveItem->itemId;
        $agentConnectionDriveRoot->itemName = mb_substr($driveItem->name, 0, 255);
        $agentConnectionDriveRoot->rootKind = AgentConnectionDriveRoot::kindOfDriveItem($driveItem);
        $agentConnectionDriveRoot->releaseWay = $releaseWay;
        $agentConnectionDriveRoot->status = $status;
        $agentConnectionDriveRoot->grantedByAccountId = $accountId;
        $agentConnectionDriveRoot->revokedAt = null;
        $agentConnectionDriveRoot->revokedByAccountId = null;
        return $this->persistRoot($agentConnectionDriveRoot);
    }

    /**
     * Ends a root (REVOKED by `$accountId`, or LOST at the provider): the row stays with who and when, its folder
     * line and its agent-space lines go, its active releases to agent spaces are revoked. A root restricted to agent
     * spaces stays restricted: attached again it is used by no space until it is released again.
     */
    protected function endRoot(AgentConnection $agentConnection, string $itemId, string $endedStatus, ?int $accountId): void
    {
        $agentConnectionDriveRoot = $this->findRoot($agentConnection, $itemId);
        $releasedAgentSpaceIds = [];
        if ($agentConnectionDriveRoot !== null && !$agentConnectionDriveRoot->hasEnded()) {
            $agentConnectionDriveRoot->status = $endedStatus;
            $agentConnectionDriveRoot->revokedAt = new DateTime();
            $agentConnectionDriveRoot->revokedByAccountId = $accountId;
            $this->persistRoot($agentConnectionDriveRoot, 'status', 'revokedAt', 'revokedByAccountId');
            $releasedAgentSpaceIds = $this->revokeActiveReleasesOfRoot($agentConnection, $agentConnectionDriveRoot, $accountId);
        }
        $this->writeFolderBoundary($agentConnection, $itemId, false);
        foreach ($releasedAgentSpaceIds as $releasedAgentSpaceId) {
            $this->syncDriveRootsOnlyRelease($agentConnection, $releasedAgentSpaceId, $accountId);
        }
    }

    /**
     * Adds or removes the folder boundary of one root (partial update: other code writes the row too). Added for a
     * root restricted to agent spaces, its restriction line is written with it (and one line per space it is released
     * to); removed, every agent-space line of the root goes with it.
     */
    protected function writeFolderBoundary(AgentConnection $agentConnection, string $itemId, bool $isPresent, ?AgentConnectionDriveRoot $agentConnectionDriveRoot = null): void
    {
        $scopeBoundaries = ($agentConnection->scopeBoundaries ?? null) ?? new AgentConnectionScopeBoundaries();
        if (in_array($itemId, $scopeBoundaries->getValuesOfKind(AgentConnectionScopeBoundary::KIND_FOLDER), true) !== $isPresent) {
            // a folder line that already stands keeps its place
            $scopeBoundaries = $scopeBoundaries->withBoundary(AgentConnectionScopeBoundary::KIND_FOLDER, $itemId, $isPresent);
        }
        if (!$isPresent || $agentConnectionDriveRoot !== null) {
            // the agent-space lines are rebuilt from the root and its releases; without the root they stay as stored
            $scopeBoundaries = $scopeBoundaries->withoutAgentSpacesOfDriveRoot($itemId);
        }
        if ($isPresent && $agentConnectionDriveRoot !== null && $agentConnectionDriveRoot->isRestrictedToAgentSpaces()) {
            $scopeBoundaries = $scopeBoundaries->withDriveRootAgentSpace($itemId, null, true);
            $activeAgentSpaceIds = isset($agentConnectionDriveRoot->id)
                ? $this->findRootReleasesOfConnection($agentConnection)->getActiveAgentSpaceIdsOfRoot($agentConnectionDriveRoot->id)
                : [];
            foreach ($activeAgentSpaceIds as $agentSpaceId) {
                $scopeBoundaries = $scopeBoundaries->withDriveRootAgentSpace($itemId, $agentSpaceId, true);
            }
        }
        $agentConnection->scopeBoundaries = $scopeBoundaries;
        $this->persistScopeBoundaries($agentConnection);
    }

    /**
     * Adds or removes the rule line of a rule root (partial update) and forgets what the rules stood for, so the next
     * reach resolves them again
     */
    protected function writeRuleBoundary(AgentConnection $agentConnection, string $ruleKind, bool $isPresent): void
    {
        $scopeBoundaries = ($agentConnection->scopeBoundaries ?? null) ?? new AgentConnectionScopeBoundaries();
        if (in_array($ruleKind, $scopeBoundaries->getValuesOfKind(AgentConnectionScopeBoundary::KIND_FOLDER_RULE), true) !== $isPresent) {
            $scopeBoundaries = $scopeBoundaries->withBoundary(AgentConnectionScopeBoundary::KIND_FOLDER_RULE, $ruleKind, $isPresent);
        }
        $agentConnection->scopeBoundaries = $scopeBoundaries;
        $this->persistScopeBoundaries($agentConnection);
        /** @var AgentConnectionDriveRootRulesService $agentConnectionDriveRootRulesService */
        $agentConnectionDriveRootRulesService = DDDService::instance()->getService(AgentConnectionDriveRootRulesService::class);
        $agentConnectionDriveRootRulesService->forgetResolutions($agentConnection);
    }

    /** Writes the boundary lines of the connection (only that column) */
    protected function persistScopeBoundaries(AgentConnection $agentConnection): void
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnection->updatePartialIgnoringRights('scopeBoundaries');
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** Stores a root: the named columns of an existing row, or the whole row (a new root, or one attached again) */
    protected function persistRoot(AgentConnectionDriveRoot $agentConnectionDriveRoot, string ...$propertyNames): AgentConnectionDriveRoot
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            if ($propertyNames !== []) {
                $agentConnectionDriveRoot->updatePartialIgnoringRights(...$propertyNames);
                return $agentConnectionDriveRoot;
            }
            /** @var AgentConnectionDriveRoot $storedRoot */
            $storedRoot = $agentConnectionDriveRoot->update();
            return $storedRoot;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    /** Stores a release of a root: the named columns of an existing row, or a new row */
    protected function persistRootRelease(AgentConnectionDriveRootRelease $agentConnectionDriveRootRelease, string ...$propertyNames): AgentConnectionDriveRootRelease
    {
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            if ($propertyNames !== []) {
                $agentConnectionDriveRootRelease->updatePartialIgnoringRights(...$propertyNames);
                return $agentConnectionDriveRootRelease;
            }
            /** @var AgentConnectionDriveRootRelease $storedRelease */
            $storedRelease = $agentConnectionDriveRootRelease->update();
            return $storedRelease;
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
    }

    protected function recordAndAnnounce(AgentConnection $agentConnection, ?int $accountId, string $outcomeText): void
    {
        $this->getActionsService()->recordAdministration($agentConnection, AgentConnectionAction::OPERATION_SETTINGS, $accountId, $outcomeText);
        /** @var AgentConnectionDriveScopeService $agentConnectionDriveScopeService */
        $agentConnectionDriveScopeService = DDDService::instance()->getService(AgentConnectionDriveScopeService::class);
        $agentConnectionDriveScopeService->forgetWalks();
        foreach ($this->driveRootsChangedListeners as $driveRootsChangedListener) {
            try {
                $driveRootsChangedListener->afterDriveRootsChanged($agentConnection);
            } catch (Throwable $listenerFailure) {
                // every access is checked against the connection again; the failed rebuild is logged, never hidden
                DDDService::instance()->getLogger()->warning('[AgentConnectionDriveRoots] listener failed', [
                    'listener' => $driveRootsChangedListener::class,
                    'agentConnectionId' => $agentConnection->id ?? null,
                    'reason' => $listenerFailure::class . ': ' . mb_substr($listenerFailure->getMessage(), 0, 500),
                ]);
            }
        }
    }

    /** @throws AgentConnectionRefusedException */
    protected function requireDriveAdapter(AgentConnection $agentConnection): DriveAgentConnectionAdapter
    {
        $hasFilesCapability = false;
        foreach ($this->getAgentConnectionsService()->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            $hasFilesCapability = $hasFilesCapability || ($agentConnectionPermission->capability === AgentConnectionPermission::CAPABILITY_FILES && $agentConnectionPermission->level !== AgentConnectionPermission::LEVEL_OFF);
        }
        if (!$hasFilesCapability) {
            throw new AgentConnectionRefusedException("The connection \"{$agentConnection->getLabel()}\" has no drive access.");
        }
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $adapter = $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
        if (!$adapter instanceof DriveAgentConnectionAdapter) {
            throw new AgentConnectionRefusedException("The connection \"{$agentConnection->getLabel()}\" is no drive.");
        }
        return $adapter;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }

    protected function getActionsService(): AgentConnectionActionsService
    {
        /** @var AgentConnectionActionsService $agentConnectionActionsService */
        $agentConnectionActionsService = DDDService::instance()->getService(AgentConnectionActionsService::class);
        return $agentConnectionActionsService;
    }

    protected function getDriveRootPathsService(): AgentConnectionDriveRootPathsService
    {
        /** @var AgentConnectionDriveRootPathsService $agentConnectionDriveRootPathsService */
        $agentConnectionDriveRootPathsService = DDDService::instance()->getService(AgentConnectionDriveRootPathsService::class);
        return $agentConnectionDriveRootPathsService;
    }
}
