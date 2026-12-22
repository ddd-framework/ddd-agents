<?php

declare(strict_types=1);

namespace DDD\Presentation\Api\Admin\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionDriveItems;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootReleases;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootRuleResolution;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRootRuleResolutions;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoots;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabel;
use DDD\Domain\AI\Entities\Conversations\Trace\AgentInspectLabels;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Services\Connections\AgentConnectionReach;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootPathsService;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Libs\Connections\AgentConnectionDriveSearchFilters;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\AgentConnectionAdaptersService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveReleasesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDrivePlaceLevelsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootReleasesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootRulesService;
use DDD\Domain\AI\Services\Connections\AgentConnectionDriveRootsService;
use DDD\Domain\AI\Services\Connections\AgentConnectionsService;
use DDD\Domain\Common\Entities\Accounts\Account;
use DDD\Infrastructure\Exceptions\BadRequestException;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Exceptions\NotFoundException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveItemsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveItemsSearchGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootFilesLevelPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootItemPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootReleasePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootTeamLevelPostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootReleaseRevokePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootReleasesGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootRevokePostRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootsGetRequestDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionDriveRootsGetResponseDto;
use DDD\Presentation\Api\Admin\Connections\Dtos\AdminAgentConnectionReleaseToAgentPostRequestDto;
use DDD\Presentation\Base\OpenApi\Attributes\Summary;
use DDD\Presentation\Base\Router\Routes\Get;
use DDD\Presentation\Base\Router\Routes\Post;

/**
 * The roots of drive connections and the ways items become roots: pick roots on an own connection (or a Picker-only
 * one), release a folder or shared drive to the agent's own drive identity with one's own token, take a release back,
 * assign items shared with the agent's identity (they arrive unassigned). A root that ended stays listed (revoked by
 * a person, lost at the provider) and is attached again with the add route. A root is used in every agent space its
 * connection is released to, or, once it is released to single agent spaces, only in those (release, take back,
 * follow the connection again). Mounted together with {@see AdminAgentConnectionsTrait} in the same controller: it
 * uses that trait's gates (readable, manageable, the system right).
 *
 * Who may what: reading needs a readable connection; adding, removing, checking, releasing to a space, restricting
 * and following the connection again need a manageable one; assigning and discovering need the system right; a
 * release (to the agent, or of a root to a space) is taken back by the person who made it or by the system right.
 * The FILES level of a place is set by whoever manages the connection (its owner; a system connection: the system
 * right).
 */
trait AdminAgentConnectionDrivesTrait
{
    /**
     * The roots of a drive connection with the way each came, its kind and status (unassigned shares of the agent's
     * identity included; the ended ones unless `includeRevoked` is false), and their releases to agent spaces
     */
    #[Get('/connections/{connectionId}/driveRoots', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Drive Roots')]
    public function listAgentConnectionDriveRoots(AdminAgentConnectionDriveRootsGetRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireReadableConnection($account, $requestDto->connectionId);
        return $this->buildDriveRootsResponse($agentConnection, null, $account, $requestDto->includeRevoked, null, true);
    }

    /**
     * The items to pick roots from, of a connection the account manages, with its own token (never the agent's view):
     * the items of the folder or shared drive `folderId`, or without one the top of a section — the account's own
     * drive, the shared drives themselves (one item per drive, to attach it as a whole or to open it), or the folders
     * others shared with the account. `driveItems.nextPageToken` continues a listing.
     */
    #[Get('/connections/{connectionId}/driveItems', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Drive Items To Pick')]
    public function listAgentConnectionDriveItems(AdminAgentConnectionDriveItemsGetRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $responseDto = $this->buildDriveRootsResponse($agentConnection, null, $account);
        $driveAdapter = $this->requireConnectionDriveAdapter($agentConnection);
        $responseDto->driveItems = $requestDto->folderId !== null && $requestDto->folderId !== ''
            ? $driveAdapter->listFolderChildren($requestDto->folderId, $requestDto->pageToken, 200)
            : $this->listTopDriveItemsOfSection($driveAdapter, $requestDto->section, $requestDto->pageToken);
        return $responseDto;
    }

    /**
     * The top of one section of the drive, to pick roots from: the items of the account's own drive, the shared
     * drives (each as a folder item whose id is its drive's id), or the folders shared with the account (a file
     * shared with it is no root to pick here; a page may therefore hold fewer items than the provider's page).
     *
     * @throws BadRequestException
     */
    protected function listTopDriveItemsOfSection(DriveAgentConnectionAdapter $driveAdapter, string $section, ?string $pageToken): AgentConnectionDriveItems
    {
        if ($section === AdminAgentConnectionDriveItemsGetRequestDto::SECTION_MY_DRIVE) {
            return $driveAdapter->listFolderChildren('root', $pageToken, 200);
        }
        if ($section === AdminAgentConnectionDriveItemsGetRequestDto::SECTION_SHARED_DRIVES) {
            return $driveAdapter->listSharedDrives($pageToken, 100);
        }
        if ($section !== AdminAgentConnectionDriveItemsGetRequestDto::SECTION_SHARED_WITH_ME) {
            throw new BadRequestException('section: one of ' . implode(', ', AdminAgentConnectionDriveItemsGetRequestDto::SECTIONS) . '.');
        }
        $sharedItems = $driveAdapter->listSharedWithMe($pageToken, 200);
        $sharedFolders = AgentConnectionDriveItems::newInstance();
        $sharedFolders->nextPageToken = $sharedItems->nextPageToken;
        foreach ($sharedItems->getElements() as $sharedItem) {
            if ($sharedItem->isFolder()) {
                $sharedFolders->add($sharedItem);
            }
        }
        return $sharedFolders;
    }

    /**
     * The folders and shared drives of a connection the account manages whose name matches, with its own token: to
     * pick roots by name (the manager's view, never the agent's: no roots apply). Matching shared drives come first on
     * the first page; `driveItems.nextPageToken` continues the search.
     */
    #[Get('/connections/{connectionId}/driveItems/search', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Drive Items Search')]
    public function searchAgentConnectionDriveItems(AdminAgentConnectionDriveItemsSearchGetRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $query = trim($requestDto->query);
        if (mb_strlen($query) < 2) {
            throw new BadRequestException('query: at least 2 characters.');
        }
        $searchFilters = $this->buildDriveSearchFilters($requestDto);
        // a filter the connection's search does not apply is refused, never ignored silently
        $searchFilters->requireSupported($this->supportedDriveSearchFiltersOf($agentConnection));
        $responseDto = $this->buildDriveRootsResponse($agentConnection, null, $account);
        $responseDto->driveItems = $this->requireConnectionDriveAdapter($agentConnection)->searchDriveFoldersWithFilters($query, $requestDto->pageToken, 50, $searchFilters);
        return $responseDto;
    }

    /**
     * The filters of an item search as the drive adapters take them; a day that is none, a kind `types` does not know
     * or a negative size is refused (400)
     *
     * @throws AgentConnectionRefusedException
     */
    protected function buildDriveSearchFilters(AdminAgentConnectionDriveItemsSearchGetRequestDto $requestDto): AgentConnectionDriveSearchFilters
    {
        return new AgentConnectionDriveSearchFilters(
            modifiedFrom: $requestDto->modifiedFrom,
            modifiedTo: $requestDto->modifiedTo,
            createdFrom: $requestDto->createdFrom,
            createdTo: $requestDto->createdTo,
            types: $requestDto->getTypeNames(),
            minSizeBytes: $requestDto->minSizeBytes,
            maxSizeBytes: $requestDto->maxSizeBytes,
            inFolderId: $requestDto->inFolderId,
        );
    }

    /**
     * EXTENSION POINT (search filters): the filters of {@see AdminAgentConnectionDriveItemsSearchGetRequestDto::FILTERS}
     * the item search of a connection applies; the drive answers carry them as `supportedSearchFilters`, a screen
     * offers only these and the search route refuses the others. Whoever lists a filter here passes it on to the
     * adapter in {@see searchAgentConnectionDriveItems()}. Default: what the drive adapter's folder search applies
     * ({@see DriveAgentConnectionAdapter::getSupportedDriveFolderSearchFilters()}), none on a connection that is no drive.
     *
     * @return string[]
     */
    protected function supportedDriveSearchFiltersOf(AgentConnection $agentConnection): array
    {
        return $this->isDriveConnection($agentConnection) ? $this->requireConnectionDriveAdapter($agentConnection)->getSupportedDriveFolderSearchFilters() : [];
    }

    /**
     * EXTENSION POINT (rule roots): the rule kinds of {@see AdminAgentConnectionDriveRootPostRequestDto::RULE_ROOT_KINDS}
     * a root of the connection may be added as; the drive answers carry them as `supportedRootKinds`, a screen offers
     * only these and the add route refuses the others. Default: all three on every connection of a drive adapter (they
     * are resolved through its shared drives and its own drive, {@see AgentConnectionDriveRootRulesService}), none on
     * any other.
     *
     * @return string[]
     */
    protected function supportedDriveRootKindsOf(AgentConnection $agentConnection): array
    {
        return $this->isDriveConnection($agentConnection) ? AgentConnectionDriveRoot::RULE_KINDS : [];
    }

    /**
     * Adds a rule root (no item): reached only for a kind {@see supportedDriveRootKindsOf()} lists, with the rights of
     * the add route checked and WHOLE_ACCOUNT only on a connection visible to its owner alone; MY_DRIVE is refused by
     * the service while a share of the connection is not allowed for it
     * ({@see AgentConnectionsService::mayShareWholeMyDriveRoot()}); a second active rule root of the kind answers 409
     *
     * @throws AgentConnectionRefusedException
     * @throws ConflictException
     */
    protected function addDriveRuleRoot(AgentConnection $agentConnection, string $rootKind, string $releaseWay, int $accountId): void
    {
        $this->getDriveReleasesServiceOfEndpoints()->addRuleRoot($agentConnection, $rootKind, $accountId, $releaseWay);
    }

    /**
     * What the active rule roots of a connection stand for now (read through the rules service: cached per
     * connection, a provider failure resolves to nothing). The count is of shared drives (0 for MY_DRIVE); the whole
     * account lists the account's own drive first, MY_DRIVE that drive alone.
     *
     * @return AgentConnectionDriveRootRuleResolutions
     */
    protected function buildDriveRootRuleResolutions(AgentConnection $agentConnection, AgentConnectionDriveRoots $agentConnectionDriveRoots): AgentConnectionDriveRootRuleResolutions
    {
        $ruleResolutions = new AgentConnectionDriveRootRuleResolutions();
        $isResolvable = $agentConnection->isUsable() && $this->isDriveConnection($agentConnection);
        /** @var AgentConnectionDriveRootRulesService $agentConnectionDriveRootRulesService */
        $agentConnectionDriveRootRulesService = DDDService::instance()->getService(AgentConnectionDriveRootRulesService::class);
        foreach ($agentConnectionDriveRoots->getElements() as $agentConnectionDriveRoot) {
            if (!$agentConnectionDriveRoot->isActive() || !AgentConnectionDriveRootRulesService::isRuleRoot($agentConnectionDriveRoot)) {
                continue;
            }
            $ruleResolution = new AgentConnectionDriveRootRuleResolution();
            $ruleResolution->agentConnectionDriveRootId = (int)$agentConnectionDriveRoot->id;
            $ruleResolution->rootKind = (string)$agentConnectionDriveRoot->rootKind;
            if ($isResolvable) {
                $ruleResolution->resolvedItems = $agentConnectionDriveRootRulesService->resolveRuleItems($agentConnection, [$ruleResolution->rootKind]);
                // the drives the rule stands for now; the whole account's own drive (My Drive) is no shared drive
                $resolvedItemIds = $agentConnectionDriveRootRulesService->resolveRuleItemIds($agentConnection, [$ruleResolution->rootKind]);
                $ownDriveItemIds = [];
                foreach ($ruleResolution->resolvedItems->getElements() as $driveItem) {
                    if (AgentConnectionDriveRoot::kindOfDriveItem($driveItem) !== AgentConnectionDriveRoot::KIND_SHARED_DRIVE) {
                        $ownDriveItemIds[] = $driveItem->itemId;
                    }
                }
                $ruleResolution->resolvedDriveCount = count(array_diff($resolvedItemIds, $ownDriveItemIds));
            }
            $ruleResolutions->add($ruleResolution);
        }
        return $ruleResolutions;
    }

    /**
     * The checks of a rule root before {@see addDriveRuleRoot()}: a kind the connection supports, and the whole
     * account only while the connection is its owner's alone (an own connection without a release to a space)
     *
     * @throws BadRequestException
     */
    protected function requireAddableDriveRuleRoot(AgentConnection $agentConnection, string $rootKind): void
    {
        if (!in_array($rootKind, $this->supportedDriveRootKindsOf($agentConnection), true)) {
            throw new BadRequestException("rootKind: {$rootKind} is not supported for this connection.");
        }
        if ($rootKind === AdminAgentConnectionDriveRootPostRequestDto::ROOT_KIND_WHOLE_ACCOUNT
            && ($agentConnection->isAgentOwned() || $this->getAgentConnectionsServiceOfEndpoints()->getVisibility($agentConnection) !== AgentConnectionsService::VISIBILITY_OWNER_ONLY)) {
            throw new BadRequestException('rootKind: WHOLE_ACCOUNT only on a connection visible to its owner alone.');
        }
    }

    /**
     * Adds a root to a connection the account manages: one item (a folder, shared drive or file), or a rule without
     * an item (`rootKind` ALL_SHARED_DRIVES, WHOLE_ACCOUNT or MY_DRIVE) where the connection supports it
     */
    #[Post('/connections/{connectionId}/driveRoots', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Add Drive Root')]
    public function addAgentConnectionDriveRoot(AdminAgentConnectionDriveRootPostRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        if (!in_array($requestDto->releaseWay, [AgentConnectionDriveRoot::WAY_PERSON_ROOT, AgentConnectionDriveRoot::WAY_PICKER, AgentConnectionDriveRoot::WAY_OWN_IDENTITY], true)) {
            throw new BadRequestException('releaseWay: PERSON_ROOT, PICKER or OWN_IDENTITY.');
        }
        if ($requestDto->releaseWay === AgentConnectionDriveRoot::WAY_OWN_IDENTITY) {
            $this->requireSystemRight($account);
        }
        if ($requestDto->isRuleRoot()) {
            $this->requireAddableDriveRuleRoot($agentConnection, (string)$requestDto->rootKind);
            $this->addDriveRuleRoot($agentConnection, (string)$requestDto->rootKind, $requestDto->releaseWay, (int)$account->id);
            return $this->buildDriveRootsWriteResponse($agentConnection, 'Root added.', $account);
        }
        $this->requireRootItemOfRequest($requestDto->rootKind, $requestDto->itemId);
        $this->getDriveReleasesServiceOfEndpoints()->addRoot($agentConnection, $requestDto->itemId, (int)$account->id, $requestDto->releaseWay);
        return $this->buildDriveRootsWriteResponse($agentConnection, 'Root added.', $account);
    }

    /** Removes a root: one item (`itemId`) or the active rule root of a kind (`rootKind`); nothing at the provider is touched */
    #[Post('/connections/{connectionId}/driveRoots/remove', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Remove Drive Root')]
    public function removeAgentConnectionDriveRoot(AdminAgentConnectionDriveRootItemPostRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        if ($requestDto->isRuleRoot()) {
            $this->getDriveReleasesServiceOfEndpoints()->removeRuleRoot($agentConnection, (string)$requestDto->rootKind, (int)$account->id);
            return $this->buildDriveRootsWriteResponse($agentConnection, 'Root removed.', $account);
        }
        $this->requireRootItemOfRequest($requestDto->rootKind, $requestDto->itemId);
        $this->getDriveReleasesServiceOfEndpoints()->removeRoot($agentConnection, $requestDto->itemId, (int)$account->id);
        return $this->buildDriveRootsWriteResponse($agentConnection, 'Root removed.', $account);
    }

    /**
     * An item root route names its item and no other kind than FOLDER
     *
     * @throws BadRequestException
     */
    protected function requireRootItemOfRequest(?string $rootKind, string $itemId): void
    {
        if ($rootKind !== null && $rootKind !== AdminAgentConnectionDriveRootPostRequestDto::ROOT_KIND_FOLDER) {
            throw new BadRequestException('rootKind: FOLDER, ' . implode(' or ', AdminAgentConnectionDriveRootPostRequestDto::RULE_ROOT_KINDS) . '.');
        }
        if (trim($itemId) === '') {
            throw new BadRequestException('itemId: required for a folder, shared drive or file.');
        }
    }

    /** Assigns an unassigned share of the agent's identity as a root (the system right) */
    #[Post('/connections/{connectionId}/driveRoots/assign', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Assign Drive Root')]
    public function assignAgentConnectionDriveRoot(AdminAgentConnectionDriveRootItemPostRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $this->requireSystemRight($account);
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        if ($requestDto->isRuleRoot()) {
            throw new BadRequestException('rootKind: a rule root is added, never assigned.');
        }
        $this->requireRootItemOfRequest($requestDto->rootKind, $requestDto->itemId);
        $this->getDriveReleasesServiceOfEndpoints()->assignRoot($agentConnection, $requestDto->itemId, (int)$account->id);
        return $this->buildDriveRootsWriteResponse($agentConnection, 'Root assigned.', $account);
    }

    /** Looks for new shares to the agent's identity (they arrive unassigned; the system right) */
    #[Post('/connections/{connectionId}/driveRoots/discover', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Discover Shared Drive Items')]
    public function discoverAgentConnectionDriveItems(AdminAgentConnectionDriveRootsGetRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $this->requireSystemRight($account);
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $newCount = $this->getDriveReleasesServiceOfEndpoints()->discoverUnassignedItems($agentConnection);
        return $this->buildDriveRootsWriteResponse($agentConnection, $newCount . ' new shared items (unassigned).', $account);
    }

    /**
     * Releases a folder or shared drive of the account's own drive connection to the agent's own drive identity: the
     * backend shares it with the account's token at the role, then adds it as a root of the agent's connection. The
     * account's token is not needed afterwards.
     */
    #[Post('/connections/{connectionId}/releaseToAgent', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Release Drive Item To Agent')]
    public function releaseAgentConnectionDriveItemToAgent(AdminAgentConnectionReleaseToAgentPostRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $sourceConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $agentIdentityConnection = $this->getAgentConnectionsServiceOfEndpoints()->findIgnoringRights($requestDto->agentConnectionId);
        if (!$agentIdentityConnection instanceof AgentConnection) {
            throw new NotFoundException('connection_not_found');
        }
        $this->getDriveReleasesServiceOfEndpoints()->releaseToAgent($sourceConnection, $requestDto->itemId, $agentIdentityConnection, $requestDto->role, (int)$account->id);
        return $this->buildDriveRootsWriteResponse($agentIdentityConnection, 'Released to the agent.', $account);
    }

    /** Takes a release to the agent back (the person who released it, or the system right) */
    #[Post('/driveRoots/{driveRootId}/revoke', requirements: ['driveRootId' => '\d+'])]
    #[Summary('AgentConnection Revoke Drive Release')]
    public function revokeAgentConnectionDriveRelease(AdminAgentConnectionDriveRootRevokePostRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnectionDriveRoot = $this->requireDriveRoot($requestDto->driveRootId);
        $outcome = $this->getDriveReleasesServiceOfEndpoints()->revokeReleaseToAgent($agentConnectionDriveRoot, (int)$account->id, $this->mayManageSystemConnections($account));
        $agentConnection = $this->getAgentConnectionsServiceOfEndpoints()->findIgnoringRights((int)$agentConnectionDriveRoot->agentConnectionId);
        if (!$agentConnection instanceof AgentConnection) {
            throw new NotFoundException('connection_not_found');
        }
        return $this->buildDriveRootsWriteResponse($agentConnection, ucfirst($outcome) . '.', $account);
    }

    /**
     * Asks the provider whether the active roots still exist: one it no longer has (deleted, trashed, the share taken
     * back there) is marked as lost and used by nobody any more
     */
    #[Post('/connections/{connectionId}/driveRoots/check', requirements: ['connectionId' => '\d+'])]
    #[Summary('AgentConnection Check Drive Roots At Provider')]
    public function checkAgentConnectionDriveRoots(AdminAgentConnectionDriveRootsGetRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnection = $this->requireManageableConnection($account, $requestDto->connectionId);
        $lostCount = $this->getDriveReleasesServiceOfEndpoints()->markLostRoots($agentConnection);
        return $this->buildDriveRootsWriteResponse($agentConnection, $lostCount . ' roots lost at the provider.', $account);
    }

    /** The releases of one root to agent spaces (who released it and when, who took it back and when) */
    #[Get('/driveRoots/{driveRootId}/releases', requirements: ['driveRootId' => '\d+'])]
    #[Summary('AgentConnection Drive Root Releases')]
    public function listAgentConnectionDriveRootReleases(AdminAgentConnectionDriveRootReleasesGetRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnectionDriveRoot = $this->requireDriveRoot($requestDto->driveRootId);
        $agentConnection = $this->requireReadableConnection($account, (int)$agentConnectionDriveRoot->agentConnectionId);
        return $this->buildDriveRootsResponse($agentConnection, null, $account, $requestDto->includeRevoked, $agentConnectionDriveRoot);
    }

    /**
     * Releases a root to one agent space. From the first release on only the spaces the root is released to use it;
     * until then it follows the connection. The root works in the space at once: where the whole connection is not
     * shared, the space gets FILES for its released roots only (`filesLevel`, default READ), nothing else.
     */
    #[Post('/driveRoots/{driveRootId}/releases', requirements: ['driveRootId' => '\d+'])]
    #[Summary('AgentConnection Release Drive Root To Agent Space')]
    public function releaseAgentConnectionDriveRootToAgentSpace(AdminAgentConnectionDriveRootReleasePostRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnectionDriveRoot = $this->requireDriveRoot($requestDto->driveRootId);
        $agentConnection = $this->requireManageableConnection($account, (int)$agentConnectionDriveRoot->agentConnectionId);
        $this->getDriveReleasesServiceOfEndpoints()->releaseRootToAgentSpace($agentConnection, $agentConnectionDriveRoot, $requestDto->agentSpaceId, (int)$account->id, $requestDto->filesLevel);
        return $this->buildDriveRootsWriteResponse($agentConnection, 'Root released to the space.', $account);
    }

    /** Takes the release of a root to an agent space back (the person who released it, or the system right) */
    #[Post('/driveRootReleases/{driveRootReleaseId}/revoke', requirements: ['driveRootReleaseId' => '\d+'])]
    #[Summary('AgentConnection Revoke Drive Root Release')]
    public function revokeAgentConnectionDriveRootRelease(AdminAgentConnectionDriveRootReleaseRevokePostRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        /** @var AgentConnectionDriveRootReleasesService $agentConnectionDriveRootReleasesService */
        $agentConnectionDriveRootReleasesService = DDDService::instance()->getService(AgentConnectionDriveRootReleasesService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionDriveRootRelease = $agentConnectionDriveRootReleasesService->find($requestDto->driveRootReleaseId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if (!$agentConnectionDriveRootRelease instanceof AgentConnectionDriveRootRelease) {
            throw new NotFoundException('drive_root_release_not_found');
        }
        $agentConnection = $this->requireReadableConnection($account, (int)$agentConnectionDriveRootRelease->agentConnectionId);
        $this->getDriveReleasesServiceOfEndpoints()->revokeRootRelease($agentConnection, $agentConnectionDriveRootRelease, (int)$account->id, $this->mayManageSystemConnections($account));
        return $this->buildDriveRootsWriteResponse($agentConnection, 'Release taken back.', $account);
    }

    /**
     * Sets the FILES level of one place (a root) of a connection the account manages (its owner; a system connection:
     * the system right): READ (the agent reads, every write is refused), WRITE_WITH_APPROVAL (write with the owner's
     * consent), SEND_BY_RULE (write without consent), or null (as the connection). A delete counts as a write. A level
     * above the connection's own FILES level, an unknown level and an ended place are refused (400); before the
     * database update of the column the route answers 409 and nothing is stored.
     */
    #[Post('/driveRoots/{driveRootId}/filesLevel', requirements: ['driveRootId' => '\d+'])]
    #[Summary('AgentConnection Drive Root Files Level')]
    public function setAgentConnectionDriveRootFilesLevel(AdminAgentConnectionDriveRootFilesLevelPostRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnectionDriveRoot = $this->requireDriveRoot($requestDto->driveRootId);
        $agentConnection = $this->requireManageableConnection($account, (int)$agentConnectionDriveRoot->agentConnectionId);
        $this->getDrivePlaceLevelsServiceOfEndpoints()->setFilesLevelOfPlace($agentConnection, $agentConnectionDriveRoot, $requestDto->filesLevel);
        return $this->buildDriveRootsWriteResponse($agentConnection, 'Level of the place changed.', $account);
    }

    /**
     * The step of one folder for one team (C7 of the connections redesign): `filesLevel` a FILES level up to the
     * account's and the team's, or null for "as the account". The folder must be shared with the team. Answers the
     * folders with their recipients (`placeLevels`).
     */
    #[Post('/driveRoots/{driveRootId}/teamLevel', requirements: ['driveRootId' => '\d+'])]
    #[Summary('AgentConnection Drive Root Team Level')]
    public function setAgentConnectionDriveRootTeamLevel(AdminAgentConnectionDriveRootTeamLevelPostRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnectionDriveRoot = $this->requireDriveRoot($requestDto->driveRootId);
        $agentConnection = $this->requireManageableConnection($account, (int)$agentConnectionDriveRoot->agentConnectionId);
        $this->getAgentConnectionsServiceOfEndpoints()->setTeamFolderLevel($agentConnection, $agentConnectionDriveRoot, $requestDto->agentSpaceId, $requestDto->filesLevel, (int)$account->id);
        return $this->buildDriveRootsWriteResponse($agentConnection, 'Folder step of the team set.', $account);
    }

    /** Restricts a root to agent spaces without naming one: no space uses it until it is released to one */
    #[Post('/driveRoots/{driveRootId}/restrict', requirements: ['driveRootId' => '\d+'])]
    #[Summary('AgentConnection Restrict Drive Root To Agent Spaces')]
    public function restrictAgentConnectionDriveRootToAgentSpaces(AdminAgentConnectionDriveRootRevokePostRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnectionDriveRoot = $this->requireDriveRoot($requestDto->driveRootId);
        $agentConnection = $this->requireManageableConnection($account, (int)$agentConnectionDriveRoot->agentConnectionId);
        $this->getDriveReleasesServiceOfEndpoints()->restrictRootToAgentSpaces($agentConnection, $agentConnectionDriveRoot, (int)$account->id);
        return $this->buildDriveRootsWriteResponse($agentConnection, 'Root restricted to agent spaces.', $account);
    }

    /** Lets a root follow the releases of its connection again (its own releases to agent spaces are taken back) */
    #[Post('/driveRoots/{driveRootId}/followConnection', requirements: ['driveRootId' => '\d+'])]
    #[Summary('AgentConnection Drive Root Follows Connection')]
    public function followAgentConnectionSharingWithDriveRoot(AdminAgentConnectionDriveRootRevokePostRequestDto $requestDto): AdminAgentConnectionDriveRootsGetResponseDto
    {
        $account = $this->requireConnectionsAccount();
        $agentConnectionDriveRoot = $this->requireDriveRoot($requestDto->driveRootId);
        $agentConnection = $this->requireManageableConnection($account, (int)$agentConnectionDriveRoot->agentConnectionId);
        $this->getDriveReleasesServiceOfEndpoints()->followConnectionSharing($agentConnection, $agentConnectionDriveRoot, (int)$account->id);
        return $this->buildDriveRootsWriteResponse($agentConnection, 'Root follows the connection.', $account);
    }

    /**
     * The drive state of a connection for a management view: its roots (with the ended ones unless
     * `$includeRevoked` is false), the releases of the roots to agent spaces (of `$onlyDriveRoot` when given), the
     * spaces the account may release to and the labels of the spaces and accounts named. `$resolveUnknownKinds`: the
     * kind of roots stored without one is read at the provider for the answer; `$storeResolvedKinds`: and stored (a
     * route that writes; a route that reads stores nothing).
     */
    protected function buildDriveRootsResponse(
        AgentConnection $agentConnection,
        ?string $note,
        ?Account $account = null,
        bool $includeRevoked = true,
        ?AgentConnectionDriveRoot $onlyDriveRoot = null,
        bool $resolveUnknownKinds = false,
        bool $storeResolvedKinds = false
    ): AdminAgentConnectionDriveRootsGetResponseDto {
        $driveReleasesService = $this->getDriveReleasesServiceOfEndpoints();
        $agentConnectionsService = $this->getAgentConnectionsServiceOfEndpoints();
        $responseDto = new AdminAgentConnectionDriveRootsGetResponseDto();
        $responseDto->driveRoots = $driveReleasesService->findRootsOfConnection($agentConnection, $includeRevoked);
        if ($resolveUnknownKinds) {
            $driveReleasesService->resolveUnknownRootKinds($agentConnection, $responseDto->driveRoots, $storeResolvedKinds);
        }
        // where each root lies (path, section) and when the provider last confirmed it; a provider error leaves the path empty
        $this->getDriveRootPathsServiceOfEndpoints()->describeRoots($agentConnection, $responseDto->driveRoots);
        $responseDto->driveRootReleases = AgentConnectionDriveRootReleases::newInstance();
        $namedAgentSpaceIds = [];
        $namedAccountIds = [];
        foreach ($driveReleasesService->findRootReleasesOfConnection($agentConnection, $includeRevoked)->getElements() as $agentConnectionDriveRootRelease) {
            if ($onlyDriveRoot !== null && $agentConnectionDriveRootRelease->agentConnectionDriveRootId !== $onlyDriveRoot->id) {
                continue;
            }
            $responseDto->driveRootReleases->add($agentConnectionDriveRootRelease);
            $namedAgentSpaceIds[] = $agentConnectionDriveRootRelease->agentSpaceId;
            $namedAccountIds[] = $agentConnectionDriveRootRelease->grantedByAccountId;
            $namedAccountIds[] = $agentConnectionDriveRootRelease->revokedByAccountId;
        }
        foreach ($responseDto->driveRoots->getElements() as $agentConnectionDriveRoot) {
            $namedAccountIds[] = $agentConnectionDriveRoot->grantedByAccountId;
            $namedAccountIds[] = $agentConnectionDriveRoot->revokedByAccountId;
        }
        // a space covered by the release to every space of an account counts as one the connection is shared with
        foreach ($agentConnectionsService->findEffectiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->agentSpaceId === null) {
                continue;
            }
            if ($agentConnectionRelease->isDriveRootsOnly()) {
                $responseDto->driveRootsOnlyAgentSpaceIds[] = $agentConnectionRelease->agentSpaceId;
            } else {
                $responseDto->connectionAgentSpaceIds[] = $agentConnectionRelease->agentSpaceId;
            }
        }
        $responseDto->mainFilesAgentSpaceIds = $agentConnectionsService->findMainMarksOfConnection($agentConnection, AgentConnectionReach::acrossMemberSpaces())
            ->getAgentSpaceIdsOfCapability(AgentConnectionPermission::CAPABILITY_FILES);
        $responseDto->connectionAgentSpaceIds = array_values(array_unique($responseDto->connectionAgentSpaceIds));
        $responseDto->driveRootsOnlyAgentSpaceIds = array_values(array_unique($responseDto->driveRootsOnlyAgentSpaceIds));
        if ($account !== null) {
            foreach ($agentConnectionsService->findShareableAgentSpaceIdsOfAccount($agentConnection, (int)$account->id) as $shareableAgentSpaceId) {
                if ($agentConnectionsService->mayShareToAgentSpace($agentConnection, (int)$account->id, $shareableAgentSpaceId)) {
                    $responseDto->releasableAgentSpaceIds[] = $shareableAgentSpaceId;
                }
            }
            $namedAgentSpaceIds = array_values(array_unique(array_filter(
                [...$namedAgentSpaceIds, ...$responseDto->connectionAgentSpaceIds, ...$responseDto->driveRootsOnlyAgentSpaceIds, ...$responseDto->releasableAgentSpaceIds],
                static fn(?int $agentSpaceId): bool => $agentSpaceId !== null
            )));
            $namedAccountIds = array_values(array_unique(array_filter($namedAccountIds, static fn(?int $accountId): bool => $accountId !== null)));
            $responseDto->agentSpaceLabels = $namedAgentSpaceIds !== [] ? $this->findAgentSpaceLabelsOfDriveRoots($account, $namedAgentSpaceIds) : new AgentInspectLabels();
            $responseDto->accountLabels = $namedAccountIds !== [] ? $this->findAccountLabelsOfDriveRoots($account, $namedAccountIds, $agentConnection) : new AgentInspectLabels();
        } else {
            $responseDto->agentSpaceLabels = new AgentInspectLabels();
            $responseDto->accountLabels = new AgentInspectLabels();
        }
        $responseDto->driveRootRuleResolutions = $this->buildDriveRootRuleResolutions($agentConnection, $responseDto->driveRoots);
        $responseDto->supportedRootKinds = $this->supportedDriveRootKindsOf($agentConnection);
        $responseDto->myDriveRootShareableAgentSpaceIds = $account !== null && in_array(AgentConnectionDriveRoot::KIND_MY_DRIVE, $responseDto->supportedRootKinds, true)
            ? $this->findMyDriveRootShareableAgentSpaceIds($agentConnection, $account, [...$responseDto->connectionAgentSpaceIds, ...$responseDto->releasableAgentSpaceIds])
            : [];
        $responseDto->supportedSearchFilters = $this->supportedDriveSearchFiltersOf($agentConnection);
        // the FILES level per place: the connection's own, and what the agent works with in each place
        $drivePlaceLevelsService = $this->getDrivePlaceLevelsServiceOfEndpoints();
        $responseDto->placeFilesLevelsAvailable = $drivePlaceLevelsService->arePlaceFilesLevelsAvailable();
        $responseDto->connectionFilesLevel = $drivePlaceLevelsService->findConnectionFilesLevel($agentConnection);
        $drivePlaceLevelsService->fillEffectiveFilesLevels($agentConnection, $responseDto->driveRoots);
        // the FILES level of each space's share: as the connection (null) or fixed, and what the agent works with there
        $driveReleasesService->fillTeamFilesLevels($agentConnection, $responseDto->driveRootReleases, $responseDto->driveRoots);
        // who gets each folder and at which step (the owner, each team)
        $driveReleasesService->fillPlaceLevels($agentConnection, $responseDto->driveRoots);
        $responseDto->note = $note;
        return $responseDto;
    }

    /**
     * Of the spaces the connection is or may be shared with, those whose share may keep the whole My Drive as a root
     * ({@see AgentConnectionsService::isWholeMyDriveRootShareableToAgentSpace()}); a system connection's own space is
     * asked too
     *
     * @param int[] $candidateAgentSpaceIds
     * @return int[]
     */
    protected function findMyDriveRootShareableAgentSpaceIds(AgentConnection $agentConnection, Account $account, array $candidateAgentSpaceIds): array
    {
        $agentConnectionsService = $this->getAgentConnectionsServiceOfEndpoints();
        $candidateAgentSpaceIds = [...$candidateAgentSpaceIds, ...$agentConnectionsService->findWholeShareAgentSpaceIds($agentConnection)];
        $shareableAgentSpaceIds = [];
        foreach (array_values(array_unique(array_map('intval', $candidateAgentSpaceIds))) as $agentSpaceId) {
            if ($agentConnectionsService->isWholeMyDriveRootShareableToAgentSpace($agentConnection, $agentSpaceId, (int)$account->id)) {
                $shareableAgentSpaceIds[] = $agentSpaceId;
            }
        }
        return $shareableAgentSpaceIds;
    }

    /** The answer of a route that changed the drive state: as {@see buildDriveRootsResponse()}, kinds read are stored */
    protected function buildDriveRootsWriteResponse(AgentConnection $agentConnection, ?string $note, Account $account): AdminAgentConnectionDriveRootsGetResponseDto
    {
        return $this->buildDriveRootsResponse($agentConnection, $note, $account, true, null, true, true);
    }

    /**
     * HOST HOOK: the application's labels of agent spaces (the spaces a root is or can be released to, the spaces the
     * connection is released to). Default: none; a screen then names a space by its id.
     *
     * @param int[] $agentSpaceIds
     * @return AgentInspectLabels
     */
    protected function findAgentSpaceLabelsOfDriveRoots(Account $account, array $agentSpaceIds): AgentInspectLabels
    {
        return new AgentInspectLabels();
    }

    /**
     * HOST HOOK: the application's labels of the accounts that added, released or revoked a root. Default (since
     * 0.25.0): the owner of a person's connection is named from the connection's own stored account identity
     * ({@see buildAccountLabelsFromConnectionIdentity()}: the stored e-mail address of the connected account); any other
     * account has no label, and a screen names it by its id. A host with its own names overrides this.
     *
     * @param int[] $accountIds
     * @return AgentInspectLabels
     */
    protected function findAccountLabelsOfDriveRoots(Account $account, array $accountIds, ?AgentConnection $agentConnection = null): AgentInspectLabels
    {
        return $agentConnection !== null ? $this->buildAccountLabelsFromConnectionIdentity($agentConnection, $accountIds) : new AgentInspectLabels();
    }

    /**
     * The label of the connection's owner among `$accountIds`, from the external identity the connection stored at its
     * connect ({@see AgentConnection::$externalAddress}: the e-mail address, or the provider's name of the account when it
     * gave none). The connection's own name ({@see AgentConnection::$displayName}) names the connection, not the person,
     * and is not used. A system connection's identity is the agent's, never a person's: no label. Any other account
     * needs the host's override of {@see findAccountLabelsOfDriveRoots()}.
     *
     * @param int[] $accountIds
     */
    protected function buildAccountLabelsFromConnectionIdentity(AgentConnection $agentConnection, array $accountIds): AgentInspectLabels
    {
        $agentInspectLabels = new AgentInspectLabels();
        $ownerAccountId = $agentConnection->accountId;
        if ($agentConnection->isAgentOwned() || $ownerAccountId === null || !in_array((int)$ownerAccountId, array_map('intval', $accountIds), true)) {
            return $agentInspectLabels;
        }
        $externalAddress = trim((string)($agentConnection->externalAddress ?? ''));
        if ($externalAddress === '') {
            return $agentInspectLabels;
        }
        $agentInspectLabel = AgentInspectLabel::of((int)$ownerAccountId, $externalAddress);
        $agentInspectLabels->add($agentInspectLabel);
        return $agentInspectLabels;
    }

    protected function getDriveRootPathsServiceOfEndpoints(): AgentConnectionDriveRootPathsService
    {
        /** @var AgentConnectionDriveRootPathsService $agentConnectionDriveRootPathsService */
        $agentConnectionDriveRootPathsService = DDDService::instance()->getService(AgentConnectionDriveRootPathsService::class);
        return $agentConnectionDriveRootPathsService;
    }

    /** @throws NotFoundException */
    protected function requireDriveRoot(int $driveRootId): AgentConnectionDriveRoot
    {
        /** @var AgentConnectionDriveRootsService $agentConnectionDriveRootsService */
        $agentConnectionDriveRootsService = DDDService::instance()->getService(AgentConnectionDriveRootsService::class);
        DDDService::instance()->deactivateEntityRightsRestrictions();
        try {
            $agentConnectionDriveRoot = $agentConnectionDriveRootsService->find($driveRootId, false);
        } finally {
            DDDService::instance()->restoreEntityRightsRestrictionsStateSnapshot();
        }
        if (!$agentConnectionDriveRoot instanceof AgentConnectionDriveRoot) {
            throw new NotFoundException('drive_root_not_found');
        }
        return $agentConnectionDriveRoot;
    }

    /** @throws AgentConnectionRefusedException */
    protected function requireConnectionDriveAdapter(AgentConnection $agentConnection): DriveAgentConnectionAdapter
    {
        /** @var AgentConnectionAdaptersService $agentConnectionAdaptersService */
        $agentConnectionAdaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        $adapter = $agentConnectionAdaptersService->getAdapterOfConnection($agentConnection);
        if (!$adapter instanceof DriveAgentConnectionAdapter) {
            throw new AgentConnectionRefusedException("The connection \"{$agentConnection->getLabel()}\" is no drive.");
        }
        return $adapter;
    }

    /**
     * Whether the connection's provider is switched on here and its adapter is a drive (read from the configuration,
     * without building the adapter)
     */
    protected function isDriveConnection(AgentConnection $agentConnection): bool
    {
        $provider = (string)$agentConnection->provider;
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
        $adapterClass = $agentConnectionsConfiguration->getAdapterClasses()[$provider] ?? null;
        return $agentConnectionsConfiguration->isAdapterEnabled($provider) && is_string($adapterClass) && is_a($adapterClass, DriveAgentConnectionAdapter::class, true);
    }

    protected function getDrivePlaceLevelsServiceOfEndpoints(): AgentConnectionDrivePlaceLevelsService
    {
        /** @var AgentConnectionDrivePlaceLevelsService $agentConnectionDrivePlaceLevelsService */
        $agentConnectionDrivePlaceLevelsService = DDDService::instance()->getService(AgentConnectionDrivePlaceLevelsService::class);
        return $agentConnectionDrivePlaceLevelsService;
    }

    protected function getDriveReleasesServiceOfEndpoints(): AgentConnectionDriveReleasesService
    {
        /** @var AgentConnectionDriveReleasesService $agentConnectionDriveReleasesService */
        $agentConnectionDriveReleasesService = DDDService::instance()->getService(AgentConnectionDriveReleasesService::class);
        return $agentConnectionDriveReleasesService;
    }
}
