<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionAction;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDrivePlaceLevel;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoot;
use DDD\Domain\AI\Entities\Connections\AgentConnectionDriveRoots;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Repo\DB\Connections\DBAgentConnectionDriveRootModel;
use DDD\Domain\AI\Services\Connections\Adapters\DriveAgentConnectionAdapter;
use DDD\Infrastructure\Exceptions\ConflictException;
use DDD\Infrastructure\Services\DDDService;
use DDD\Infrastructure\Services\Service;
use DDD\Infrastructure\Untrusted\UnsafeNameCharacters;

/**
 * The FILES level of a place of a connected drive (a root, {@see AgentConnectionDriveRoot::$filesLevel}): READ, write
 * with the owner's consent (WRITE_WITH_APPROVAL) or write without consent (SEND_BY_RULE); none = the connection's own
 * FILES level. The agent works with the lower of the place's level and the connection's
 * ({@see AgentConnectionDriveRoot::findEffectiveFilesLevelUnder()}); a delete counts as a write.
 *
 * - {@see setFilesLevelOfPlace()}: the one write of a place's level (the owner's route); a level above the
 *   connection's FILES level is refused (400), never clamped.
 * - {@see findPlaceFilesLevelOfOperation()}: the place that decides a file write, read by the outward gate of the agent
 *   ({@see AgentConnectionOperationsService::runOutwardStep()}) and by the gate of a person's own step
 *   ({@see AgentConnectionOperationsService::runPersonStep()}: READ refuses with 403, the other levels let the person's
 *   write through).
 * - {@see findPersonFilesLevelOfItem()}: the FILES level a person works with at an item or folder (READ in a read-only
 *   place, else the person's own level), for a screen that hides the write actions of a read-only place.
 * - Before the DDL of the column every place inherits, the write answers 409
 *   ({@see AgentConnectionDriveRootSchemaService}).
 */
class AgentConnectionDrivePlaceLevelsService extends Service
{
    /** @var string The refusal of a place level while the column is missing (`%s`: the table) */
    public const string PLACE_FILES_LEVEL_SCHEMA_MISSING = 'The FILES level of a place needs the column filesLevel of the table %s (the database update of this version is missing); nothing was stored and every place uses the connection\'s level.';

    /**
     * @var array<string, int> How strict a place's level is for a write that touches several places (lowest wins):
     *     read only, then with consent, then the connection's own rule (no level of the place), then without consent
     */
    public const array PLACE_STRICTNESS_BY_LEVEL = [
        AgentConnectionPermission::LEVEL_READ => 0,
        AgentConnectionPermission::LEVEL_WRITE_WITH_APPROVAL => 1,
        '' => 2,
        AgentConnectionPermission::LEVEL_SEND_BY_RULE => 3,
    ];

    /** Whether a place may carry a FILES level of its own here (the column exists) */
    public function arePlaceFilesLevelsAvailable(): bool
    {
        return $this->getDriveRootSchemaService()->arePlaceFilesLevelsAvailable();
    }

    /**
     * Whether a place of the connection can decide a write: the column exists and an active root carries a level of
     * its own. False = every place inherits; a gate asks this before it builds an adapter or reads at the provider.
     */
    public function hasPlaceWithOwnFilesLevel(AgentConnection $agentConnection): bool
    {
        if (!$this->arePlaceFilesLevelsAvailable()) {
            return false;
        }
        foreach ($this->findRootsOfConnection($agentConnection)->getElements() as $agentConnectionDriveRoot) {
            if ($agentConnectionDriveRoot->isActive() && $agentConnectionDriveRoot->filesLevel !== null) {
                return true;
            }
        }
        return false;
    }

    /**
     * The connection's own FILES level: its permission row, lowered to what the application allows
     * ({@see AgentConnectionsService::findHighestAllowedLevel()}); OFF without a row. No release and no account is
     * involved: a release to a space may cap it further when the agent works there.
     */
    public function findConnectionFilesLevel(AgentConnection $agentConnection): string
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $filesLevel = AgentConnectionPermission::LEVEL_OFF;
        foreach ($agentConnectionsService->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            if ($agentConnectionPermission->capability === AgentConnectionPermission::CAPABILITY_FILES) {
                $filesLevel = $agentConnectionPermission->level;
            }
        }
        return AgentConnectionPermission::lowerLevel($filesLevel, $agentConnectionsService->findHighestAllowedLevel($agentConnection, AgentConnectionPermission::CAPABILITY_FILES));
    }

    /**
     * Fills {@see AgentConnectionDriveRoot::$effectiveFilesLevel}, {@see AgentConnectionDriveRoot::$writesNeedConsent}
     * and {@see AgentConnectionDriveRoot::$deletesNeedConsent} of every root for a drive answer. The two facts come from
     * the outward gate's own function ({@see AgentConnectionDrivePlaceLevel::findConsentNeedOfFileStepUnder()}) with the
     * place that decides a step in the root as the gate finds it ({@see findDecidingPlaceFilesLevelOfRoot()}); read
     * only, nothing is stored or asked at the provider.
     */
    public function fillEffectiveFilesLevels(AgentConnection $agentConnection, AgentConnectionDriveRoots $agentConnectionDriveRoots): void
    {
        $connectionFilesLevel = $this->findConnectionFilesLevel($agentConnection);
        $placeFilesLevelsAvailable = $this->arePlaceFilesLevelsAvailable();
        foreach ($agentConnectionDriveRoots->getElements() as $agentConnectionDriveRoot) {
            $agentConnectionDriveRoot->effectiveFilesLevel = $agentConnectionDriveRoot->findEffectiveFilesLevelUnder($connectionFilesLevel);
            if (!$agentConnectionDriveRoot->isActive()) {
                $agentConnectionDriveRoot->writesNeedConsent = null;
                $agentConnectionDriveRoot->deletesNeedConsent = null;
                continue;
            }
            $decidingPlaceFilesLevel = $this->findDecidingPlaceFilesLevelOfRoot($agentConnectionDriveRoot, $placeFilesLevelsAvailable);
            $agentConnectionDriveRoot->writesNeedConsent = AgentConnectionDrivePlaceLevel::findConsentNeedOfFileStepUnder($decidingPlaceFilesLevel, $connectionFilesLevel, AgentConnectionAction::OPERATION_UPDATE);
            $agentConnectionDriveRoot->deletesNeedConsent = AgentConnectionDrivePlaceLevel::findConsentNeedOfFileStepUnder($decidingPlaceFilesLevel, $connectionFilesLevel, AgentConnectionAction::OPERATION_DELETE);
        }
    }

    /**
     * The place level that decides a step on an item lying in this active root only, as
     * {@see findPlaceFilesLevelOfItemIds()} decides it: null before the DDL of the column and for a root without a
     * level of its own (the connection's rule), a stored value no level knows as READ (fail closed), else the level.
     */
    protected function findDecidingPlaceFilesLevelOfRoot(AgentConnectionDriveRoot $agentConnectionDriveRoot, bool $placeFilesLevelsAvailable): ?string
    {
        if (!$placeFilesLevelsAvailable || $agentConnectionDriveRoot->filesLevel === null) {
            return null;
        }
        return in_array($agentConnectionDriveRoot->filesLevel, AgentConnectionDriveRoot::PLACE_FILES_LEVELS, true) ? $agentConnectionDriveRoot->filesLevel : AgentConnectionPermission::LEVEL_READ;
    }

    /**
     * Sets the FILES level of a place (null = as the connection). The caller checked that the account may manage the
     * connection. Refused (400): a root of another connection, an ended root, a level outside
     * {@see AgentConnectionDriveRoot::PLACE_FILES_LEVELS}, a level above the connection's own FILES level. 409 while the
     * column is missing. Only the column is written.
     *
     * @throws AgentConnectionRefusedException
     * @throws ConflictException
     */
    public function setFilesLevelOfPlace(AgentConnection $agentConnection, AgentConnectionDriveRoot $agentConnectionDriveRoot, ?string $filesLevel): AgentConnectionDriveRoot
    {
        if (!$this->arePlaceFilesLevelsAvailable()) {
            throw new ConflictException(sprintf(static::PLACE_FILES_LEVEL_SCHEMA_MISSING, (string)DBAgentConnectionDriveRootModel::getTableName()));
        }
        if ((int)$agentConnectionDriveRoot->agentConnectionId !== (int)$agentConnection->id) {
            throw new AgentConnectionRefusedException('The place is no root of this connection.');
        }
        if ($agentConnectionDriveRoot->hasEnded()) {
            throw new AgentConnectionRefusedException('The place has ended (revoked or lost at the provider): attach it again before it gets a level.');
        }
        $filesLevel = $filesLevel !== null && trim($filesLevel) !== '' ? strtoupper(trim($filesLevel)) : null;
        if ($filesLevel !== null && !in_array($filesLevel, AgentConnectionDriveRoot::PLACE_FILES_LEVELS, true)) {
            throw new AgentConnectionRefusedException('filesLevel: one of ' . implode(', ', AgentConnectionDriveRoot::PLACE_FILES_LEVELS) . ', or null for the level of the connection.');
        }
        if ($filesLevel !== null) {
            $connectionFilesLevel = $this->findConnectionFilesLevel($agentConnection);
            if (AgentConnectionDriveRoot::isPlaceFilesLevelAboveConnection($filesLevel, $connectionFilesLevel)) {
                throw new AgentConnectionRefusedException(UnsafeNameCharacters::escapeUnsafeNameCharacters(sprintf(
                    'filesLevel %s is above the FILES level of the connection "%s" (%s): a place is never above its connection. Raise the connection\'s level first, or choose a lower level for the place.',
                    $filesLevel,
                    $agentConnection->getLabel(),
                    $connectionFilesLevel
                )));
            }
        }
        $agentConnectionDriveRoot->filesLevel = $filesLevel;
        $this->storeFilesLevelOfPlace($agentConnectionDriveRoot);
        return $agentConnectionDriveRoot;
    }

    /** Writes the column `filesLevel` of the root and nothing else (override point of a test) */
    protected function storeFilesLevelOfPlace(AgentConnectionDriveRoot $agentConnectionDriveRoot): void
    {
        $agentConnectionDriveRoot->updatePartialIgnoringRights('filesLevel');
    }

    /**
     * The place whose level decides a file write: of the active roots that contain the step's item or its target
     * folder (`stepArguments->itemId`, `stepArguments->parentFolderId`: the item and every folder above it, a rule
     * root through what it stands for now), the strictest ({@see PLACE_STRICTNESS_BY_LEVEL}; a stored value no level
     * knows counts as READ). Null when that place has no level of its own, when no root of the connection carries one
     * (nothing is read at the provider then), when the step names no item, or before the DDL of the column.
     *
     * @throws AgentConnectionRefusedException the provider refuses to read the item or the folder
     */
    public function findPlaceFilesLevelOfOperation(AgentConnectionOperation $agentConnectionOperation, DriveAgentConnectionAdapter $driveAdapter): ?AgentConnectionDrivePlaceLevel
    {
        $stepArguments = $agentConnectionOperation->stepArguments;
        return $this->findPlaceFilesLevelOfItemIds($agentConnectionOperation->agentConnection, $driveAdapter, [$stepArguments->itemId, $stepArguments->parentFolderId]);
    }

    /**
     * The place whose level decides a write at `$itemId` (a file or a folder: the item and every folder above it), as
     * {@see findPlaceFilesLevelOfOperation()}; null when it has no level of its own, when no root of the connection
     * carries one (nothing is read at the provider then), and before the DDL of the column
     *
     * @throws AgentConnectionRefusedException the provider refuses to read the item
     */
    public function findPlaceFilesLevelOfItem(AgentConnection $agentConnection, DriveAgentConnectionAdapter $driveAdapter, string $itemId): ?AgentConnectionDrivePlaceLevel
    {
        return $this->findPlaceFilesLevelOfItemIds($agentConnection, $driveAdapter, [$itemId]);
    }

    /**
     * The FILES level a person works with at `$itemId` (the folder a screen shows, or an item): READ when the place the
     * item lies in is set to READ (every write of the person is refused there,
     * {@see AgentConnectionOperationsService::runPersonStep()}), else `$personFilesLevel` unchanged (the level of the
     * person's reach, e.g. `AgentConnectionsService::getEffectiveLevel()`; WRITE_WITH_APPROVAL and SEND_BY_RULE places
     * let the person's write through). Never above `$personFilesLevel`; before the DDL of the column always
     * `$personFilesLevel`. A screen hides upload, new folder, copy into, rename, move and trash below READ.
     *
     * @throws AgentConnectionRefusedException the provider refuses to read the item
     */
    public function findPersonFilesLevelOfItem(AgentConnection $agentConnection, DriveAgentConnectionAdapter $driveAdapter, string $itemId, string $personFilesLevel): string
    {
        $drivePlaceLevel = $this->findPlaceFilesLevelOfItem($agentConnection, $driveAdapter, $itemId);
        return $drivePlaceLevel !== null ? $drivePlaceLevel->findPersonFilesLevelUnder($personFilesLevel) : $personFilesLevel;
    }

    /**
     * The strictest place among the active roots that contain one of `$namedItemIds` (each with every folder above it);
     * null as described at {@see findPlaceFilesLevelOfOperation()}
     *
     * @param array<int, string|null> $namedItemIds the items a write touches; null and empty entries are skipped
     * @throws AgentConnectionRefusedException the provider refuses to read an item
     */
    protected function findPlaceFilesLevelOfItemIds(AgentConnection $agentConnection, DriveAgentConnectionAdapter $driveAdapter, array $namedItemIds): ?AgentConnectionDrivePlaceLevel
    {
        if (!$this->arePlaceFilesLevelsAvailable()) {
            return null;
        }
        $activeRoots = [];
        $anyRootHasLevel = false;
        foreach ($this->findRootsOfConnection($agentConnection)->getElements() as $agentConnectionDriveRoot) {
            if ($agentConnectionDriveRoot->isActive()) {
                $activeRoots[] = $agentConnectionDriveRoot;
                $anyRootHasLevel = $anyRootHasLevel || $agentConnectionDriveRoot->filesLevel !== null;
            }
        }
        if (!$anyRootHasLevel) {
            return null;
        }
        $touchedItemIds = [];
        foreach ($namedItemIds as $namedItemId) {
            if ($namedItemId !== null && trim($namedItemId) !== '') {
                $touchedItemIds = [...$touchedItemIds, ...$this->getDriveScopeService()->findItemAndAncestorIds($driveAdapter, $namedItemId)];
            }
        }
        if ($touchedItemIds === []) {
            return null;
        }
        $strictestRoot = null;
        $strictestRank = PHP_INT_MAX;
        foreach ($activeRoots as $agentConnectionDriveRoot) {
            if (array_intersect($this->findItemIdsOfRoot($agentConnection, $agentConnectionDriveRoot), $touchedItemIds) === []) {
                continue;
            }
            $strictness = static::PLACE_STRICTNESS_BY_LEVEL[(string)$agentConnectionDriveRoot->filesLevel] ?? 0;
            if ($strictness < $strictestRank) {
                $strictestRank = $strictness;
                $strictestRoot = $agentConnectionDriveRoot;
            }
        }
        if ($strictestRoot === null || $strictestRoot->filesLevel === null) {
            return null;
        }
        $placeFilesLevel = in_array($strictestRoot->filesLevel, AgentConnectionDriveRoot::PLACE_FILES_LEVELS, true) ? $strictestRoot->filesLevel : AgentConnectionPermission::LEVEL_READ;
        return AgentConnectionDrivePlaceLevel::of($strictestRoot, $placeFilesLevel);
    }

    /**
     * The FILES level the team of the operation's space has in the folders the step touches: the strictest folder step
     * ({@see \DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary::KIND_FOLDER_LEVEL}) of the
     * connection's release to that space among the active roots that contain the step's item or its target folder.
     * Null when the step does not run through a release (the owner's own reach, an owner request), when the release has
     * no folder step (nothing is read at the provider then), or when no root with a step contains the item.
     *
     * @throws AgentConnectionRefusedException the provider refuses to read the item or the folder
     */
    public function findTeamFolderLevelOfOperation(AgentConnectionOperation $agentConnectionOperation, DriveAgentConnectionAdapter $driveAdapter): ?string
    {
        $agentSpaceId = $agentConnectionOperation->getReach()->agentSpaceId;
        if ($agentSpaceId === null || $agentConnectionOperation->accessKind !== AgentConnectionAccess::KIND_RELEASE) {
            return null;
        }
        $agentConnection = $agentConnectionOperation->agentConnection;
        $folderLevelsByRootId = $this->findTeamFolderLevelsOfSpace($agentConnection, (int)$agentSpaceId);
        if ($folderLevelsByRootId === []) {
            return null;
        }
        $touchedItemIds = [];
        $stepArguments = $agentConnectionOperation->stepArguments;
        foreach ([$stepArguments->itemId, $stepArguments->parentFolderId] as $namedItemId) {
            if ($namedItemId !== null && trim($namedItemId) !== '') {
                $touchedItemIds = [...$touchedItemIds, ...$this->getDriveScopeService()->findItemAndAncestorIds($driveAdapter, $namedItemId)];
            }
        }
        if ($touchedItemIds === []) {
            return null;
        }
        $teamFolderLevel = null;
        foreach ($this->findRootsOfConnection($agentConnection)->getElements() as $agentConnectionDriveRoot) {
            $folderLevel = $folderLevelsByRootId[(int)($agentConnectionDriveRoot->id ?? 0)] ?? null;
            if ($folderLevel === null || !$agentConnectionDriveRoot->isActive()
                || array_intersect($this->findItemIdsOfRoot($agentConnection, $agentConnectionDriveRoot), $touchedItemIds) === []) {
                continue;
            }
            // a stored value no level knows counts as READ (fail closed)
            $folderLevel = in_array($folderLevel, AgentConnectionPermission::LEVELS, true) ? $folderLevel : AgentConnectionPermission::LEVEL_READ;
            $teamFolderLevel = $teamFolderLevel === null ? $folderLevel : AgentConnectionPermission::lowerLevel($teamFolderLevel, $folderLevel);
        }
        return $teamFolderLevel;
    }

    /**
     * The folder steps of the connection's active release to the space, by root id ({@see
     * \DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundaries::findFolderLevel()})
     *
     * @return array<int, string>
     */
    public function findTeamFolderLevelsOfSpace(AgentConnection $agentConnection, int $agentSpaceId): array
    {
        $folderLevelsByRootId = [];
        // the space's own release, else the release to every space of an account that covers it (its projection)
        foreach ($this->getAgentConnectionsService()->findEffectiveReleasesOfConnection($agentConnection, $agentSpaceId)->getElements() as $agentConnectionRelease) {
            if ((int)$agentConnectionRelease->agentSpaceId !== $agentSpaceId) {
                continue;
            }
            foreach (($agentConnectionRelease->scopeBoundaries ?? null)?->getElements() ?? [] as $scopeBoundary) {
                if ($scopeBoundary->isFolderLevelLine() && $scopeBoundary->level !== null && ctype_digit($scopeBoundary->value)) {
                    $rootId = (int)$scopeBoundary->value;
                    $folderLevelsByRootId[$rootId] = isset($folderLevelsByRootId[$rootId])
                        ? AgentConnectionPermission::lowerLevel($folderLevelsByRootId[$rootId], $scopeBoundary->level)
                        : $scopeBoundary->level;
                }
            }
        }
        return $folderLevelsByRootId;
    }

    /**
     * The provider ids a root stands for: its item, or for a rule root what the rule resolves to now (cached by the
     * rules service; a provider failure resolves to nothing)
     *
     * @return string[]
     */
    protected function findItemIdsOfRoot(AgentConnection $agentConnection, AgentConnectionDriveRoot $agentConnectionDriveRoot): array
    {
        if (AgentConnectionDriveRootRulesService::isRuleRoot($agentConnectionDriveRoot)) {
            /** @var AgentConnectionDriveRootRulesService $agentConnectionDriveRootRulesService */
            $agentConnectionDriveRootRulesService = DDDService::instance()->getService(AgentConnectionDriveRootRulesService::class);
            return $agentConnectionDriveRootRulesService->resolveRuleItemIds($agentConnection, [(string)$agentConnectionDriveRoot->rootKind]);
        }
        $itemId = trim((string)($agentConnectionDriveRoot->itemId ?? ''));
        return $itemId !== '' ? [$itemId] : [];
    }

    /** The roots of the connection (override point of a test) */
    protected function findRootsOfConnection(AgentConnection $agentConnection): AgentConnectionDriveRoots
    {
        /** @var AgentConnectionDriveReleasesService $agentConnectionDriveReleasesService */
        $agentConnectionDriveReleasesService = DDDService::instance()->getService(AgentConnectionDriveReleasesService::class);
        return $agentConnectionDriveReleasesService->findRootsOfConnection($agentConnection);
    }

    protected function getDriveRootSchemaService(): AgentConnectionDriveRootSchemaService
    {
        /** @var AgentConnectionDriveRootSchemaService $agentConnectionDriveRootSchemaService */
        $agentConnectionDriveRootSchemaService = DDDService::instance()->getService(AgentConnectionDriveRootSchemaService::class);
        return $agentConnectionDriveRootSchemaService;
    }

    protected function getDriveScopeService(): AgentConnectionDriveScopeService
    {
        /** @var AgentConnectionDriveScopeService $agentConnectionDriveScopeService */
        $agentConnectionDriveScopeService = DDDService::instance()->getService(AgentConnectionDriveScopeService::class);
        return $agentConnectionDriveScopeService;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }
}
