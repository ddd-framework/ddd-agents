<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Services\Connections;

use DDD\Domain\AI\Entities\Connections\Adapters\AgentConnectionContactsScope;
use DDD\Domain\AI\Entities\Connections\AgentConnection;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeiling;
use DDD\Domain\AI\Entities\Connections\AgentConnectionCapabilityCeilings;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermission;
use DDD\Domain\AI\Entities\Connections\AgentConnectionPermissionChange;
use DDD\Domain\AI\Entities\Connections\AgentConnectionRelease;
use DDD\Domain\AI\Entities\Connections\AgentConnections;
use DDD\Domain\AI\Entities\Connections\AgentConnectionsConfiguration;
use DDD\Domain\AI\Entities\Connections\AgentConnectionScopeBoundary;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionApplicationCeiling;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionCappedLevel;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionChoiceEntry;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionChoiceRow;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionChoiceTable;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionCell;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionDeviation;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionDeviations;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionExplanation;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionLimit;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionName;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionPlace;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionPlaces;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionProfile;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionRow;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionWayOut;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPermissionWayOuts;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionPurposePreset;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionReadBoundary;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionReadBoundaryChoices;
use DDD\Domain\AI\Entities\Connections\Permissions\AgentConnectionReadBoundaryValue;
use DDD\Domain\AI\Exceptions\Connections\AgentConnectionRefusedException;
use DDD\Domain\AI\Services\Connections\Adapters\AgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\CalendarAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\ContactsAgentConnectionAdapter;
use DDD\Domain\AI\Services\Connections\Adapters\MailLabelsAgentConnectionAdapter;
use DDD\Infrastructure\Services\DDDService;
use Throwable;

/**
 * The read side of the permissions management (since the permissions release): the permission profile of a connection (what it is
 * for, where the agent may use it, the level per capability and place with the limit that caps it, who approves, the
 * preset and its deviations, the switch "on your explicit request"), the explanation of one cell ("why may the agent
 * not do this here?") and the application's ceilings. Everything is computed from the same rules the gate applies
 * ({@see AgentConnectionsService::getEffectiveLevel()}); nothing here writes.
 */
class AgentConnectionPermissionProfilesService
{
    /** @var string The place key of "only me" (the owner's own conversations) */
    public const string PLACE_KEY_OWNER = 'owner';

    /** @var string The prefix of the place key of an agent space */
    public const string PLACE_KEY_SPACE_PREFIX = 'space-';

    /** @var string[] The operations the owner may ask for on request */
    public const array OWNER_REQUEST_OPERATIONS = AgentConnectionAccess::OWNER_REQUEST_OPERATIONS;

    /** @var string[] The statuses in which a connection rests (nothing runs, every cell reads "rests") */
    public const array RESTING_STATUSES = [AgentConnection::STATUS_PAUSED, AgentConnection::STATUS_GRANT_REVOKED, AgentConnection::STATUS_EXPIRED, AgentConnection::STATUS_IN_PROGRESS];

    /** @var string[] The capabilities the presets page shows a level for (MESSAGING has no adapter yet) */
    public const array PRESET_CAPABILITIES = [
        AgentConnectionPermission::CAPABILITY_MAIL, AgentConnectionPermission::CAPABILITY_CALENDAR, AgentConnectionPermission::CAPABILITY_CONTACTS,
        AgentConnectionPermission::CAPABILITY_FILES, AgentConnectionPermission::CAPABILITY_CHAT,
    ];

    public static function buildPlaceKeyOfSpace(int $agentSpaceId): string
    {
        return self::PLACE_KEY_SPACE_PREFIX . $agentSpaceId;
    }

    /** The space of a place key; null for "only me" or an unknown key */
    public static function findAgentSpaceIdOfPlaceKey(string $placeKey): ?int
    {
        if (!str_starts_with($placeKey, self::PLACE_KEY_SPACE_PREFIX)) {
            return null;
        }
        $agentSpaceId = substr($placeKey, strlen(self::PLACE_KEY_SPACE_PREFIX));
        return ctype_digit($agentSpaceId) ? (int)$agentSpaceId : null;
    }

    /**
     * The profile of one connection as `$viewerAccountId` sees it. `$mayChange`: the viewer may change it (the screen
     * decides with the endpoints' rights). The places: "only me" for a personal connection, every space the connection
     * is released to, and the spaces the viewer may share it with.
     */
    public function buildProfile(AgentConnection $agentConnection, int $viewerAccountId, bool $mayChange): AgentConnectionPermissionProfile
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $profile = AgentConnectionPermissionProfile::newInstance();
        $profile->agentConnectionId = (int)$agentConnection->id;
        $profile->label = $agentConnection->getLabel();
        $profile->provider = $agentConnection->provider ?? null;
        $profile->externalAddress = $agentConnection->externalAddress ?? null;
        $profile->status = (string)$agentConnection->status;
        $profile->ownership = (string)$agentConnection->ownership;
        $profile->purpose = $agentConnectionsService->findPurposeOfConnection($agentConnection);
        $profile->isPurposeConfirmed = $agentConnectionsService->isPurposeConfirmed($agentConnection);
        $profile->ownerAccountId = !$agentConnection->isAgentOwned() && $agentConnection->accountId !== null ? (int)$agentConnection->accountId : null;
        $profile->isViewerOwner = $profile->ownerAccountId !== null && $profile->ownerAccountId === $viewerAccountId;
        $profile->ownerLabel = $profile->ownerAccountId !== null ? $agentConnectionsService->describeAccount($profile->ownerAccountId) : null;
        $profile->mayChange = $mayChange;
        $profile->approverRule = $agentConnectionsService->findApproverRuleOfConnection($agentConnection);
        $profile->isApproverRuleDefault = !$agentConnectionsService->hasStoredApproverRule($agentConnection);
        $profile->presetPurpose = $agentConnectionsService->findPresetPurposeOfConnection($agentConnection);
        $profile->isOwnerRequestAvailable = !$agentConnection->isAgentOwned() && $profile->purpose === AgentConnection::PURPOSE_PERSONAL;
        $profile->isOwnerRequestAllowed = $agentConnectionsService->isOwnerRequestAllowed($agentConnection);
        $profile->lastErrorKind = $agentConnection->status === AgentConnection::STATUS_GRANT_REVOKED ? 'GRANT_REVOKED'
            : ($agentConnection->status === AgentConnection::STATUS_EXPIRED ? 'EXPIRED' : null);
        $profile->places = $this->buildPlaces($agentConnection, $viewerAccountId, $mayChange);
        foreach ($agentConnectionsService->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
            $permissionRow = $this->buildRow($agentConnection, (string)$agentConnectionPermission->capability, (string)$agentConnectionPermission->level, $profile, $mayChange);
            $profile->rows->add($permissionRow);
        }
        $profile->rows->sort(static fn(AgentConnectionPermissionRow $first, AgentConnectionPermissionRow $second): int
            => array_search($first->capability, AgentConnectionPermission::CAPABILITIES, true) <=> array_search($second->capability, AgentConnectionPermission::CAPABILITIES, true));
        foreach ($profile->rows->getElements() as $permissionRow) {
            if ($permissionRow->ownLimitKind === AgentConnectionPermissionCell::LIMIT_APPLICATION_CEILING) {
                $profile->cappedCapabilities[] = $permissionRow->capability;
            }
            if ($permissionRow->missingScopes !== []) {
                $profile->consentMissingCapabilities[] = $permissionRow->capability;
            }
        }
        $profile->deviations = $this->buildDeviations($agentConnection, $profile);
        return $profile;
    }

    /**
     * The places of a profile: "only me" (a personal connection; a system connection has none), every space with an
     * active release (whole or drive roots only), and the spaces the viewer may share it with (when the viewer may
     * change it), in that order without repeats
     *
     */
    public function buildPlaces(AgentConnection $agentConnection, int $viewerAccountId, bool $mayChange): AgentConnectionPermissionPlaces
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $places = [];
        $ownerPlace = AgentConnectionPermissionPlace::newInstance();
        $ownerPlace->placeKey = self::PLACE_KEY_OWNER;
        $ownerPlace->kind = AgentConnectionPermissionPlace::KIND_OWNER_ONLY;
        $ownerPlace->label = $agentConnectionsService->getOwnerFacingText('permissions.place.ownerOnly', 'Only me');
        $ownerPlace->description = $agentConnectionsService->getOwnerFacingText('permissions.place.ownerOnly.description', 'your own conversations');
        $ownerPlace->mode = $agentConnection->isAgentOwned() ? AgentConnectionPermissionPlace::MODE_NOT_APPLICABLE : AgentConnectionPermissionPlace::MODE_ALWAYS;
        $places[self::PLACE_KEY_OWNER] = $ownerPlace;
        $agentSpaceIds = [];
        // the spaces a release to every space of an account covers are places of their own (its projection there)
        foreach ($agentConnectionsService->findEffectiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if ($agentConnectionRelease->agentSpaceId !== null) {
                $agentSpaceIds[(int)$agentConnectionRelease->agentSpaceId] = true;
            }
        }
        $shareableAgentSpaceIds = $mayChange ? $agentConnectionsService->findShareableAgentSpaceIdsOfAccount($agentConnection, $viewerAccountId) : [];
        foreach ($shareableAgentSpaceIds as $shareableAgentSpaceId) {
            $agentSpaceIds[(int)$shareableAgentSpaceId] = true;
        }
        foreach (array_keys($agentSpaceIds) as $agentSpaceId) {
            $spacePlace = AgentConnectionPermissionPlace::newInstance();
            $spacePlace->placeKey = self::buildPlaceKeyOfSpace($agentSpaceId);
            $spacePlace->kind = AgentConnectionPermissionPlace::KIND_AGENT_SPACE;
            $spacePlace->agentSpaceId = $agentSpaceId;
            $spacePlace->label = $agentConnectionsService->describeAgentSpace($agentSpaceId);
            $spacePlace->description = $agentConnectionsService->describeAgentSpaceMembers($agentSpaceId);
            $wholeRelease = $this->findWholeReleaseToSpace($agentConnection, $agentSpaceId);
            $spacePlace->hasOnlyFolderReleases = $wholeRelease === null && $this->hasDriveRootsOnlyReleaseToSpace($agentConnection, $agentSpaceId);
            $spacePlace->mode = $wholeRelease === null ? AgentConnectionPermissionPlace::MODE_NOT_RELEASED
                : ($this->isReleaseFollowingEverywhere($wholeRelease) ? AgentConnectionPermissionPlace::MODE_FOLLOWS : AgentConnectionPermissionPlace::MODE_LIMITED);
            $spacePlace->mayChange = $mayChange && in_array($agentSpaceId, $shareableAgentSpaceIds, true)
                && $agentConnectionsService->mayShareToAgentSpace($agentConnection, $viewerAccountId, $agentSpaceId);
            $places[$spacePlace->placeKey] = $spacePlace;
        }
        $permissionPlaces = AgentConnectionPermissionPlaces::newInstance();
        foreach ($places as $place) {
            $permissionPlaces->add($place);
        }
        return $permissionPlaces;
    }

    /** One capability of the profile with its cells (in the order of the profile's places) */
    protected function buildRow(AgentConnection $agentConnection, string $capability, string $connectionLevel, AgentConnectionPermissionProfile $profile, bool $mayChange): AgentConnectionPermissionRow
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $permissionRow = AgentConnectionPermissionRow::newInstance();
        $permissionRow->capability = $capability;
        $permissionRow->connectionLevel = $connectionLevel;
        $highestAllowedLevel = $agentConnectionsService->findHighestAllowedLevel($agentConnection, $capability);
        $permissionRow->ownLevel = AgentConnectionPermission::lowerLevel($connectionLevel, $highestAllowedLevel);
        $permissionRow->missingScopes = $agentConnectionsService->findMissingScopes($agentConnection, $capability, $connectionLevel);
        $permissionRow->ownLimitKind = match (true) {
            in_array($agentConnection->status, self::RESTING_STATUSES, true) => AgentConnectionPermissionCell::LIMIT_RESTING,
            $permissionRow->missingScopes !== [] => AgentConnectionPermissionCell::LIMIT_PROVIDER_CONSENT,
            AgentConnectionPermission::rankOfLevel($permissionRow->ownLevel) < AgentConnectionPermission::rankOfLevel($connectionLevel) => AgentConnectionPermissionCell::LIMIT_APPLICATION_CEILING,
            default => AgentConnectionPermissionCell::LIMIT_SAME,
        };
        foreach (AgentConnectionPermission::LEVELS as $level) {
            if (AgentConnectionPermission::rankOfLevel($level) <= AgentConnectionPermission::rankOfLevel($highestAllowedLevel)) {
                $permissionRow->allowedLevels[] = $level;
            }
        }
        $permissionRow->steps = AgentConnectionPermission::stepsOfCapability($capability);
        foreach ($profile->places->getElements() as $place) {
            $permissionCell = $this->buildCell($agentConnection, $permissionRow, $place, $profile, $mayChange);
            $permissionRow->cells->add($permissionCell);
        }
        return $permissionRow;
    }

    /** What one capability allows in one place, with the limit that caps it and what the agent may read there */
    public function buildCell(AgentConnection $agentConnection, AgentConnectionPermissionRow $permissionRow, AgentConnectionPermissionPlace $place, AgentConnectionPermissionProfile $profile, bool $mayChange): AgentConnectionPermissionCell
    {
        $permissionCell = $this->buildCellLevel($agentConnection, $permissionRow, $place, $profile, $mayChange);
        if ($permissionCell->effectiveLevel !== null && $permissionCell->effectiveLevel !== AgentConnectionPermission::LEVEL_OFF) {
            $permissionCell->readBoundary = $this->buildReadBoundary($agentConnection, $permissionRow->capability, $place, $permissionCell->mayChange);
        }
        return $permissionCell;
    }

    /** The level of one cell and the limit that caps it */
    protected function buildCellLevel(AgentConnection $agentConnection, AgentConnectionPermissionRow $permissionRow, AgentConnectionPermissionPlace $place, AgentConnectionPermissionProfile $profile, bool $mayChange): AgentConnectionPermissionCell
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $capability = $permissionRow->capability;
        $permissionCell = AgentConnectionPermissionCell::newInstance();
        $permissionCell->placeKey = $place->placeKey;
        $permissionCell->agentSpaceId = $place->agentSpaceId;
        $permissionCell->mayChange = $mayChange && ($place->kind === AgentConnectionPermissionPlace::KIND_OWNER_ONLY || $place->mayChange);
        $isResting = in_array($agentConnection->status, self::RESTING_STATUSES, true);
        if ($place->kind === AgentConnectionPermissionPlace::KIND_OWNER_ONLY) {
            if ($place->mode === AgentConnectionPermissionPlace::MODE_NOT_APPLICABLE) {
                $permissionCell->effectiveLevel = null;
                $permissionCell->limitKind = AgentConnectionPermissionCell::LIMIT_NOT_APPLICABLE;
                $permissionCell->mayChange = false;
                return $permissionCell;
            }
            $permissionCell->effectiveLevel = $isResting ? AgentConnectionPermission::LEVEL_OFF : $permissionRow->ownLevel;
            $permissionCell->limitKind = $isResting ? AgentConnectionPermissionCell::LIMIT_RESTING : $permissionRow->ownLimitKind;
            $permissionCell->isFollowing = true;
            $permissionCell->highestSelectableLevel = end($permissionRow->allowedLevels) ?: AgentConnectionPermission::LEVEL_OFF;
            $permissionCell->isMain = $agentConnectionsService->isOwnerMainOfCapability($agentConnection, $capability);
            return $permissionCell;
        }
        $agentSpaceId = (int)$place->agentSpaceId;
        $wholeRelease = $this->findWholeReleaseToSpace($agentConnection, $agentSpaceId);
        $isPersonal = $agentConnectionsService->findPurposeOfConnection($agentConnection) === AgentConnection::PURPOSE_PERSONAL;
        $highestSelectableLevel = $permissionRow->ownLevel;
        if ($isPersonal) {
            $highestSelectableLevel = AgentConnectionPermission::lowerLevel($highestSelectableLevel, AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE);
        }
        $permissionCell->highestSelectableLevel = $highestSelectableLevel;
        $releaseCeiling = $wholeRelease?->getCeilingOfCapability($capability) ?? AgentConnectionPermission::LEVEL_OFF;
        if ($wholeRelease === null || $releaseCeiling === AgentConnectionPermission::LEVEL_OFF) {
            $permissionCell->effectiveLevel = AgentConnectionPermission::LEVEL_OFF;
            $permissionCell->limitKind = $place->hasOnlyFolderReleases && $capability === AgentConnectionPermission::CAPABILITY_FILES
                ? AgentConnectionPermissionCell::LIMIT_OWN_FOLDER_RELEASE : AgentConnectionPermissionCell::LIMIT_NOT_RELEASED;
            $permissionCell->ownerRequestOperations = $this->findOwnerRequestOperations($agentConnection, $permissionRow, $profile);
            return $permissionCell;
        }
        $permissionCell->isFollowing = $releaseCeiling === AgentConnectionRelease::CEILING_AS_CONNECTION;
        $permissionCell->releaseCeiling = $permissionCell->isFollowing ? null : $releaseCeiling;
        $permissionCell->isMain = $wholeRelease->isMainForCapability($capability);
        $effectiveLevel = AgentConnectionPermission::lowerLevel($permissionRow->ownLevel, $releaseCeiling);
        $limitKind = $permissionRow->ownLimitKind;
        if (AgentConnectionPermission::rankOfLevel($releaseCeiling) < AgentConnectionPermission::rankOfLevel($permissionRow->ownLevel)) {
            $limitKind = AgentConnectionPermissionCell::LIMIT_RELEASE;
        }
        if ($isPersonal && AgentConnectionPermission::rankOfLevel($effectiveLevel) > AgentConnectionPermission::rankOfLevel(AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE)) {
            $effectiveLevel = AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE;
            $limitKind = AgentConnectionPermissionCell::LIMIT_PERSONAL_IN_SPACE;
        }
        if ($isResting) {
            $effectiveLevel = AgentConnectionPermission::LEVEL_OFF;
            $limitKind = AgentConnectionPermissionCell::LIMIT_RESTING;
        }
        $permissionCell->effectiveLevel = $effectiveLevel;
        $permissionCell->limitKind = $limitKind;
        if (AgentConnectionPermission::rankOfLevel($effectiveLevel) < AgentConnectionPermission::rankOfLevel(AgentConnectionPermission::LEVEL_SEND_WITH_APPROVAL)) {
            $permissionCell->ownerRequestOperations = $this->findOwnerRequestOperations($agentConnection, $permissionRow, $profile);
        }
        return $permissionCell;
    }

    /**
     * The operations the owner may still ask for on request where the place gives less: only a personal connection
     * with the switch on, at the connection's own level (DRAFT needs DRAFT, CREATE a write, SEND a send)
     *
     * @return string[]
     */
    protected function findOwnerRequestOperations(AgentConnection $agentConnection, AgentConnectionPermissionRow $permissionRow, AgentConnectionPermissionProfile $profile): array
    {
        if (!$profile->isOwnerRequestAvailable || !$profile->isOwnerRequestAllowed) {
            return [];
        }
        $ownerRequestOperations = [];
        foreach (self::OWNER_REQUEST_OPERATIONS as $operation) {
            if (AgentConnectionPermission::rankOfLevel($permissionRow->ownLevel) >= AgentConnectionPermission::rankOfLevel(AgentConnectionPermission::levelNeededFor($operation, false))) {
                $ownerRequestOperations[] = $operation;
            }
        }
        return $ownerRequestOperations;
    }

    /**
     * Where the profile differs from the preset it last took (or, with none, from the preset of its purpose): levels,
     * approver rule, the switch
     *
     */
    protected function buildDeviations(AgentConnection $agentConnection, AgentConnectionPermissionProfile $profile): AgentConnectionPermissionDeviations
    {
        $permissionDeviations = AgentConnectionPermissionDeviations::newInstance();
        $presetPurpose = $profile->presetPurpose ?? $profile->purpose;
        if ($presetPurpose === null) {
            return $permissionDeviations;
        }
        $agentConnectionsService = $this->getAgentConnectionsService();
        $purposePreset = AgentConnectionsConfiguration::current()->getPurposePreset($presetPurpose);
        $deviations = [];
        foreach ($profile->rows->getElements() as $permissionRow) {
            $presetLevel = AgentConnectionPermission::lowerLevel(
                AgentConnectionPermission::lowerLevel($purposePreset->getLevelOf($permissionRow->capability), $agentConnectionsService->findHighestAllowedLevel($agentConnection, $permissionRow->capability)),
                $agentConnectionsService->findHighestGrantedLevel($agentConnection, $permissionRow->capability)
            );
            if ($presetLevel !== $permissionRow->connectionLevel) {
                $deviations[] = $this->buildDeviation(AgentConnectionPermissionDeviation::FIELD_LEVEL, $permissionRow->capability, null, $presetLevel, $permissionRow->connectionLevel);
            }
        }
        if ($purposePreset->approverRule !== $profile->approverRule) {
            $deviations[] = $this->buildDeviation(AgentConnectionPermissionDeviation::FIELD_APPROVER, null, null, $purposePreset->approverRule, $profile->approverRule);
        }
        if ($profile->isOwnerRequestAvailable && $purposePreset->ownerRequestAllowed !== $profile->isOwnerRequestAllowed) {
            $deviations[] = $this->buildDeviation(AgentConnectionPermissionDeviation::FIELD_OWNER_REQUEST, null, null, $purposePreset->ownerRequestAllowed ? 'ON' : 'OFF', $profile->isOwnerRequestAllowed ? 'ON' : 'OFF');
        }
        if ($purposePreset->places === AgentConnectionPurposePreset::PLACES_NONE) {
            foreach ($profile->places->getElements() as $place) {
                if ($place->kind === AgentConnectionPermissionPlace::KIND_AGENT_SPACE && in_array($place->mode, [AgentConnectionPermissionPlace::MODE_FOLLOWS, AgentConnectionPermissionPlace::MODE_LIMITED], true)) {
                    $deviations[] = $this->buildDeviation(AgentConnectionPermissionDeviation::FIELD_PLACE, null, $place->agentSpaceId, AgentConnectionPermissionPlace::MODE_NOT_RELEASED, $place->mode);
                }
            }
        }
        foreach ($deviations as $deviation) {
            $permissionDeviations->add($deviation);
        }
        return $permissionDeviations;
    }

    protected function buildDeviation(string $field, ?string $capability, ?int $agentSpaceId, ?string $presetValue, ?string $currentValue): AgentConnectionPermissionDeviation
    {
        $deviation = AgentConnectionPermissionDeviation::newInstance();
        $deviation->field = $field;
        $deviation->capability = $capability;
        $deviation->agentSpaceId = $agentSpaceId;
        $deviation->presetValue = $presetValue;
        $deviation->currentValue = $currentValue;
        return $deviation;
    }

    /**
     * "Why may the agent not do this here?" for one connection, capability and place: the three limits in the gate's
     * order (the connection's level, the release to the place, the application's ceiling), the one that stops
     * `$neededLevel` (without one: the one that caps the cell), who may change it, the ways out (a connection "for the
     * agent" that may act there first; the per-request path only for the owner) and the last change of the
     * connection's level that made no difference there.
     */
    public function explain(AgentConnection $agentConnection, string $capability, string $placeKey, int $viewerAccountId, ?string $neededLevel, bool $viewerMayChange): AgentConnectionPermissionExplanation
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $profile = $this->buildProfile($agentConnection, $viewerAccountId, $viewerMayChange);
        $explanation = AgentConnectionPermissionExplanation::newInstance();
        $explanation->agentConnectionId = (int)$agentConnection->id;
        $explanation->connectionLabel = $profile->label;
        $explanation->capability = $capability;
        $explanation->placeKey = $placeKey;
        $explanation->agentSpaceId = self::findAgentSpaceIdOfPlaceKey($placeKey);
        $explanation->neededLevel = $neededLevel;
        $permissionRow = null;
        foreach ($profile->rows->getElements() as $candidateRow) {
            if ($candidateRow->capability === $capability) {
                $permissionRow = $candidateRow;
            }
        }
        $permissionCell = null;
        foreach ($permissionRow?->cells->getElements() ?? [] as $candidateCell) {
            if ($candidateCell->placeKey === $placeKey) {
                $permissionCell = $candidateCell;
            }
        }
        foreach ($profile->places->getElements() as $place) {
            if ($place->placeKey === $placeKey) {
                $explanation->placeLabel = $place->label;
            }
        }
        if ($explanation->placeLabel === null && $explanation->agentSpaceId !== null) {
            $explanation->placeLabel = $agentConnectionsService->describeAgentSpace($explanation->agentSpaceId);
        }
        $connectionLevel = $permissionRow?->connectionLevel ?? AgentConnectionPermission::LEVEL_OFF;
        $explanation->effectiveLevel = $permissionCell?->effectiveLevel ?? AgentConnectionPermission::LEVEL_OFF;
        $wantedLevel = $neededLevel ?? $connectionLevel;

        $connectionLimit = AgentConnectionPermissionLimit::newInstance();
        $connectionLimit->kind = AgentConnectionPermissionLimit::KIND_CONNECTION_LEVEL;
        $connectionLimit->level = $connectionLevel;
        $connectionLimit->isEnough = AgentConnectionPermission::rankOfLevel($connectionLevel) >= AgentConnectionPermission::rankOfLevel($wantedLevel) && ($permissionRow?->missingScopes ?? []) === [];
        $connectionLimit->reasonKind = ($permissionRow?->missingScopes ?? []) !== [] ? AgentConnectionPermissionCell::LIMIT_PROVIDER_CONSENT : null;
        $connectionLimit->detail = ($permissionRow?->missingScopes ?? []) !== [] ? implode(', ', $permissionRow->missingScopes) : null;

        $releaseLimit = AgentConnectionPermissionLimit::newInstance();
        $releaseLimit->kind = AgentConnectionPermissionLimit::KIND_RELEASE;
        if ($explanation->agentSpaceId === null) {
            $releaseLimit->level = $connectionLevel;
            $releaseLimit->isEnough = true;
            $releaseLimit->reasonKind = $agentConnection->isAgentOwned() ? AgentConnectionPermissionCell::LIMIT_NOT_APPLICABLE : AgentConnectionPermissionCell::LIMIT_SAME;
        } else {
            $releaseLevel = $permissionCell === null || $permissionCell->limitKind === AgentConnectionPermissionCell::LIMIT_NOT_RELEASED || $permissionCell->limitKind === AgentConnectionPermissionCell::LIMIT_OWN_FOLDER_RELEASE
                ? AgentConnectionPermission::LEVEL_OFF
                : ($permissionCell->releaseCeiling ?? AgentConnectionRelease::CEILING_AS_CONNECTION);
            if ($permissionCell !== null && $permissionCell->limitKind === AgentConnectionPermissionCell::LIMIT_PERSONAL_IN_SPACE) {
                $releaseLevel = AgentConnectionPermission::lowerLevel($releaseLevel, AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE);
            }
            $releaseLimit->level = $releaseLevel;
            $releaseLimit->isEnough = AgentConnectionPermission::rankOfLevel($releaseLevel) >= AgentConnectionPermission::rankOfLevel($wantedLevel);
            $releaseLimit->reasonKind = $permissionCell?->limitKind;
            $releaseLimit->detail = $this->describeSharedCapabilities($agentConnection, $explanation->agentSpaceId);
        }

        $ceilingLimit = AgentConnectionPermissionLimit::newInstance();
        $ceilingLimit->kind = AgentConnectionPermissionLimit::KIND_APPLICATION_CEILING;
        $ceilingLimit->level = $agentConnectionsService->findHighestAllowedLevel($agentConnection, $capability);
        $ceilingLimit->isEnough = AgentConnectionPermission::rankOfLevel($ceilingLimit->level) >= AgentConnectionPermission::rankOfLevel($wantedLevel);
        $ceilingLimit->reasonKind = $ceilingLimit->isEnough ? null : AgentConnectionPermissionCell::LIMIT_APPLICATION_CEILING;

        $explanation->limits->add($connectionLimit, $releaseLimit, $ceilingLimit);
        foreach ($explanation->limits->getElements() as $permissionLimit) {
            if (!$permissionLimit->isEnough) {
                $explanation->stoppingLimitKind = $permissionLimit->kind;
                break;
            }
        }
        $explanation->isChangeableByNobody = $explanation->stoppingLimitKind === AgentConnectionPermissionLimit::KIND_APPLICATION_CEILING;
        if (!$explanation->isChangeableByNobody && $explanation->stoppingLimitKind !== null) {
            $explanation->changeableByAccountId = $profile->ownerAccountId;
            $explanation->changeableByLabel = $profile->ownerLabel;
            $explanation->isViewerAbleToChange = $viewerMayChange;
        }
        $explanation->waysOut = $this->buildWaysOut($agentConnection, $profile, $permissionRow, $explanation, $viewerAccountId, $wantedLevel);
        $explanation->changeWithoutEffect = $this->findChangeWithoutEffect($agentConnection, $capability, $explanation->agentSpaceId);
        return $explanation;
    }

    /**
     * The ways out of a refusal, in the order the screen shows them: a connection "for the agent" that may act there;
     * a release (only the owner); the owner's per-request path (only the owner of a personal connection, the switch
     * on, a creating or sending step); continue in the personal space; ask the owner; consent at the provider; the
     * application's ceilings
     *
     */
    protected function buildWaysOut(AgentConnection $agentConnection, AgentConnectionPermissionProfile $profile, ?AgentConnectionPermissionRow $permissionRow, AgentConnectionPermissionExplanation $explanation, int $viewerAccountId, string $wantedLevel): AgentConnectionPermissionWayOuts
    {
        $permissionWayOuts = AgentConnectionPermissionWayOuts::newInstance();
        foreach ($this->buildWayOutList($agentConnection, $profile, $permissionRow, $explanation, $viewerAccountId, $wantedLevel) as $wayOut) {
            $permissionWayOuts->add($wayOut);
        }
        return $permissionWayOuts;
    }

    /** @return AgentConnectionPermissionWayOut[] the ways out of {@see buildWaysOut()} in their order */
    protected function buildWayOutList(AgentConnection $agentConnection, AgentConnectionPermissionProfile $profile, ?AgentConnectionPermissionRow $permissionRow, AgentConnectionPermissionExplanation $explanation, int $viewerAccountId, string $wantedLevel): array
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $waysOut = [];
        if ($explanation->stoppingLimitKind === null) {
            return [];
        }
        if ($explanation->agentSpaceId !== null) {
            $agentConnectionThatMay = $agentConnectionsService->findAgentConnectionThatMay($agentConnection, $explanation->capability, $wantedLevel, $viewerAccountId, AgentConnectionReach::inSpace($explanation->agentSpaceId));
            if ($agentConnectionThatMay !== null) {
                $wayOut = AgentConnectionPermissionWayOut::newInstance();
                $wayOut->kind = AgentConnectionPermissionWayOut::KIND_USE_AGENT_CONNECTION;
                $wayOut->agentConnectionId = (int)$agentConnectionThatMay->id;
                $wayOut->connectionLabel = $agentConnectionThatMay->getLabel();
                $wayOut->connectionAddress = $agentConnectionThatMay->externalAddress ?? null;
                $wayOut->level = $wantedLevel;
                $waysOut[] = $wayOut;
            }
        }
        if ($explanation->stoppingLimitKind === AgentConnectionPermissionLimit::KIND_APPLICATION_CEILING) {
            $waysOut[] = $this->buildWayOut(AgentConnectionPermissionWayOut::KIND_VIEW_CEILINGS, null);
            return $waysOut;
        }
        if (($permissionRow?->missingScopes ?? []) !== [] && $profile->isViewerOwner) {
            $waysOut[] = $this->buildWayOut(AgentConnectionPermissionWayOut::KIND_PROVIDER_CONSENT, $wantedLevel);
        }
        if ($explanation->stoppingLimitKind === AgentConnectionPermissionLimit::KIND_CONNECTION_LEVEL && $explanation->isViewerAbleToChange) {
            $waysOut[] = $this->buildWayOut(AgentConnectionPermissionWayOut::KIND_RAISE_LEVEL, $wantedLevel);
        }
        if ($explanation->stoppingLimitKind === AgentConnectionPermissionLimit::KIND_RELEASE && $explanation->isViewerAbleToChange) {
            $releaseLevel = $profile->purpose === AgentConnection::PURPOSE_PERSONAL ? AgentConnectionPermission::lowerLevel($wantedLevel, AgentConnectionsService::HIGHEST_LEVEL_OF_PERSONAL_IN_SPACE) : $wantedLevel;
            $waysOut[] = $this->buildWayOut(AgentConnectionPermissionWayOut::KIND_RELEASE, $releaseLevel);
        }
        if ($explanation->agentSpaceId !== null && $profile->isViewerOwner && $permissionRow !== null) {
            foreach ($permissionRow->cells->getElements() as $permissionCell) {
                if ($permissionCell->placeKey === $explanation->placeKey && $permissionCell->ownerRequestOperations !== []) {
                    $waysOut[] = $this->buildWayOut(AgentConnectionPermissionWayOut::KIND_OWNER_REQUEST, $permissionRow->ownLevel);
                }
            }
        }
        if ($explanation->agentSpaceId !== null && $profile->isViewerOwner) {
            $waysOut[] = $this->buildWayOut(AgentConnectionPermissionWayOut::KIND_CONTINUE_PERSONAL, null);
        }
        if (!$profile->isViewerOwner && !$explanation->isViewerAbleToChange && $profile->ownerAccountId !== null) {
            $waysOut[] = $this->buildWayOut(AgentConnectionPermissionWayOut::KIND_ASK_OWNER, $wantedLevel);
        }
        return $waysOut;
    }

    protected function buildWayOut(string $kind, ?string $level): AgentConnectionPermissionWayOut
    {
        $wayOut = AgentConnectionPermissionWayOut::newInstance();
        $wayOut->kind = $kind;
        $wayOut->level = $level;
        return $wayOut;
    }

    /** The capabilities a space gets from the connection, as "FILES:READ, MAIL:FOLLOWS"; null when it gets none */
    protected function describeSharedCapabilities(AgentConnection $agentConnection, int $agentSpaceId): ?string
    {
        $wholeRelease = $this->findWholeReleaseToSpace($agentConnection, $agentSpaceId);
        if ($wholeRelease === null) {
            return null;
        }
        $sharedCapabilities = [];
        foreach (($wholeRelease->capabilityCeilings ?? null)?->getElements() ?? [] as $capabilityCeiling) {
            if ($capabilityCeiling->level !== AgentConnectionPermission::LEVEL_OFF) {
                $sharedCapabilities[] = $capabilityCeiling->capability . ':' . AgentConnectionPermissionChangesService::describeCeilingValue((string)$capabilityCeiling->level);
            }
        }
        return $sharedCapabilities !== [] ? implode(', ', $sharedCapabilities) : null;
    }

    /** The last change of the connection's level of `$capability` that made no difference in the space (its release caps it) */
    protected function findChangeWithoutEffect(AgentConnection $agentConnection, string $capability, ?int $agentSpaceId): ?AgentConnectionPermissionChange
    {
        if ($agentSpaceId === null) {
            return null;
        }
        $permissionChange = $this->getPermissionChangesService()->findLatest((int)$agentConnection->id, AgentConnectionPermissionChange::KIND_LEVEL, $capability, $agentSpaceId);
        return $permissionChange !== null && $permissionChange->note !== null ? $permissionChange : null;
    }

    /**
     * The application's ceilings per capability (for every provider and per enabled provider) and the connections of
     * this stage whose set level is above them now. Writes the history entries of ceilings that changed since the
     * last read ({@see AgentConnectionPermissionChangesService::recordApplicationCeilingChanges()}).
     *
     * @return AgentConnectionApplicationCeiling[]
     */
    public function buildApplicationCeilings(): array
    {
        $this->getPermissionChangesService()->recordApplicationCeilingChanges();
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
        $agentConnectionsService = $this->getAgentConnectionsService();
        $connectionsOfStage = $agentConnectionsService->findOfStage();
        $applicationCeilings = [];
        foreach (AgentConnectionPermission::CAPABILITIES as $capability) {
            $applicationCeiling = AgentConnectionApplicationCeiling::newInstance();
            $applicationCeiling->capability = $capability;
            $applicationCeiling->allProvidersLevel = $agentConnectionsConfiguration->getCapabilityLevelCeiling($capability);
            foreach ($agentConnectionsConfiguration->getEnabledProviders() as $provider) {
                $providerLevel = AgentConnectionCapabilityCeiling::of($provider, $agentConnectionsConfiguration->getCapabilityLevelCeiling($capability, $provider));
                $applicationCeiling->providerLevels->add($providerLevel);
            }
            foreach ($connectionsOfStage->getElements() as $agentConnection) {
                foreach ($agentConnectionsService->findPermissionsOfConnection($agentConnection)->getElements() as $agentConnectionPermission) {
                    if ($agentConnectionPermission->capability !== $capability) {
                        continue;
                    }
                    $highestAllowedLevel = $agentConnectionsService->findHighestAllowedLevel($agentConnection, $capability);
                    if (AgentConnectionPermission::rankOfLevel((string)$agentConnectionPermission->level) > AgentConnectionPermission::rankOfLevel($highestAllowedLevel)) {
                        $cappedLevel = AgentConnectionCappedLevel::newInstance();
                        $cappedLevel->agentConnectionId = (int)$agentConnection->id;
                        $cappedLevel->label = $agentConnection->getLabel();
                        $cappedLevel->provider = $agentConnection->provider ?? null;
                        $cappedLevel->capability = $capability;
                        $cappedLevel->storedLevel = (string)$agentConnectionPermission->level;
                        $cappedLevel->effectiveLevel = $highestAllowedLevel;
                        $applicationCeiling->cappedConnections->add($cappedLevel);
                    }
                }
            }
            $applicationCeilings[] = $applicationCeiling;
        }
        return $applicationCeilings;
    }

    /**
     * What the agent may read of `$capability` in `$place` ("narrow the reading"): in "only me" the
     * connection's own boundary of the capability's kind (the folders there are the drive roots, changed with the
     * drives), in a space the boundary of the connection's release to it. Null for a capability without a boundary
     * kind ({@see AgentConnectionReadBoundary::KIND_BY_CAPABILITY}) or a space without a release. Names come from what
     * the package knows without a provider call (drive roots, channel addresses); the screen names the rest from
     * {@see findReadBoundaryChoices()}.
     */
    public function buildReadBoundary(AgentConnection $agentConnection, string $capability, AgentConnectionPermissionPlace $place, bool $mayChange): ?AgentConnectionReadBoundary
    {
        $kind = AgentConnectionReadBoundary::kindOfCapability($capability);
        if ($kind === null) {
            return null;
        }
        $readBoundary = AgentConnectionReadBoundary::newInstance();
        $readBoundary->capability = $capability;
        $readBoundary->kind = $kind;
        $ownValues = $agentConnection->getScopeBoundaryValues($kind);
        if ($place->kind === AgentConnectionPermissionPlace::KIND_OWNER_ONLY) {
            $values = $ownValues;
            if ($kind === AgentConnectionScopeBoundary::KIND_FOLDER) {
                $values = [...$values, ...$agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_FOLDER_RULE)];
                $readBoundary->isManagedByDriveRoots = true;
            }
            $readBoundary->mayChange = $mayChange && !$readBoundary->isManagedByDriveRoots;
        } else {
            $wholeRelease = $this->findWholeReleaseToSpace($agentConnection, (int)$place->agentSpaceId);
            if ($wholeRelease === null) {
                return null;
            }
            $values = $wholeRelease->getScopeBoundaryValues($kind);
            $readBoundary->isNarrowedByConnection = $ownValues !== [];
            $readBoundary->mayChange = $mayChange;
        }
        $labelsByValue = $values !== [] ? $this->findKnownBoundaryLabels($agentConnection, $kind) : [];
        foreach (array_values(array_unique($values)) as $value) {
            $boundaryValue = AgentConnectionReadBoundaryValue::of($value, $labelsByValue[$value] ?? null);
            $readBoundary->values->add($boundaryValue);
        }
        $readBoundary->isAll = $readBoundary->values->isEmpty();
        return $readBoundary;
    }

    /**
     * The names the package knows of boundary values without asking the provider: drive roots (folders) and the
     * connection's chat channels
     *
     * @return array<string, string> value => name
     */
    protected function findKnownBoundaryLabels(AgentConnection $agentConnection, string $kind): array
    {
        $labelsByValue = [];
        if ($kind === AgentConnectionScopeBoundary::KIND_FOLDER) {
            foreach ($this->getDriveReleasesService()->findRootsOfConnection($agentConnection)->getElements() as $agentConnectionDriveRoot) {
                if ($agentConnectionDriveRoot->itemId !== null && $agentConnectionDriveRoot->itemId !== '') {
                    $labelsByValue[$agentConnectionDriveRoot->itemId] = (string)($agentConnectionDriveRoot->itemName ?? $agentConnectionDriveRoot->itemId);
                }
            }
        }
        if ($kind === AgentConnectionScopeBoundary::KIND_CHANNEL) {
            foreach ($this->getAgentConnectionsService()->findAddressesOfConnection($agentConnection)->getElements() as $agentConnectionAddress) {
                if ($agentConnectionAddress->externalAddress !== null && $agentConnectionAddress->externalAddress !== '') {
                    $labelsByValue[$agentConnectionAddress->externalAddress] = (string)($agentConnectionAddress->displayName ?? $agentConnectionAddress->externalAddress);
                }
            }
        }
        return $labelsByValue;
    }

    /**
     * What a person can pick to narrow the reading of `$capability`: mail labels ({@see MailLabelsAgentConnectionAdapter}),
     * calendars, contact groups (within the connection's own boundaries), the drive roots, the chat channels of the
     * connection. Without a list (a provider that has none) only free entry. A provider whose list fails answers
     * `isListAvailable` false (free entry stays) and the failure is recorded on the connection
     * ({@see AgentConnectionsService::recordProviderCallFailure()}), never a server error.
     *
     * @throws AgentConnectionRefusedException a capability without a read boundary
     */
    public function findReadBoundaryChoices(AgentConnection $agentConnection, string $capability): AgentConnectionReadBoundaryChoices
    {
        $kind = AgentConnectionReadBoundary::kindOfCapability($capability);
        if ($kind === null) {
            throw new AgentConnectionRefusedException("$capability has no read boundary.");
        }
        $boundaryChoices = AgentConnectionReadBoundaryChoices::newInstance();
        $boundaryChoices->capability = $capability;
        $boundaryChoices->kind = $kind;
        switch ($kind) {
            case AgentConnectionScopeBoundary::KIND_FOLDER:
                foreach ($this->findKnownBoundaryLabels($agentConnection, $kind) as $value => $label) {
                    $boundaryChoice = AgentConnectionReadBoundaryValue::of((string)$value, $label);
                    $boundaryChoices->choices->add($boundaryChoice);
                }
                $boundaryChoices->isListAvailable = true;
                // a folder of a space is one of the connection's drive roots: nothing else can be read there
                $boundaryChoices->allowsFreeEntry = false;
                return $boundaryChoices;
            case AgentConnectionScopeBoundary::KIND_CHANNEL:
                foreach ($this->findKnownBoundaryLabels($agentConnection, $kind) as $value => $label) {
                    $boundaryChoice = AgentConnectionReadBoundaryValue::of((string)$value, $label);
                    $boundaryChoices->choices->add($boundaryChoice);
                }
                $boundaryChoices->isListAvailable = true;
                return $boundaryChoices;
        }
        $connectionAdapter = $this->getAdaptersService()->getAdapterOfConnection($agentConnection);
        try {
            $this->addProviderBoundaryChoices($agentConnection, $connectionAdapter, $kind, $boundaryChoices);
        } catch (Throwable $listFailure) {
            $boundaryChoices->choices->clear();
            $boundaryChoices->isListAvailable = false;
            $this->getAgentConnectionsService()->recordProviderCallFailure($agentConnection, $listFailure, 'read boundary choices');
        }
        return $boundaryChoices;
    }

    /** The choices a provider lists for a read boundary of `$kind` (mail labels, calendars, contact groups); nothing for another */
    protected function addProviderBoundaryChoices(AgentConnection $agentConnection, AgentConnectionAdapter $connectionAdapter, string $kind, AgentConnectionReadBoundaryChoices $boundaryChoices): void
    {
        if ($kind === AgentConnectionScopeBoundary::KIND_LABEL && $connectionAdapter instanceof MailLabelsAgentConnectionAdapter) {
            foreach ($connectionAdapter->listMailLabels()->getElements() as $mailLabel) {
                $boundaryChoice = AgentConnectionReadBoundaryValue::of($mailLabel->labelId, $mailLabel->name);
                $boundaryChoices->choices->add($boundaryChoice);
            }
            $boundaryChoices->isListAvailable = true;
        }
        if ($kind === AgentConnectionScopeBoundary::KIND_CALENDAR && $connectionAdapter instanceof CalendarAgentConnectionAdapter) {
            foreach ($connectionAdapter->listCalendars()->getElements() as $calendar) {
                $boundaryChoice = AgentConnectionReadBoundaryValue::of($calendar->calendarId, $calendar->name);
                $boundaryChoices->choices->add($boundaryChoice);
            }
            $boundaryChoices->isListAvailable = true;
        }
        if ($kind === AgentConnectionScopeBoundary::KIND_CONTACT_LABEL && $connectionAdapter instanceof ContactsAgentConnectionAdapter) {
            $contactsScope = AgentConnectionContactsScope::fromBoundaryValues(
                $agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_CONTACT_SOURCE) ?: null,
                $agentConnection->getScopeBoundaryValues(AgentConnectionScopeBoundary::KIND_CONTACT_LABEL) ?: null
            );
            foreach ($connectionAdapter->listContactGroups($contactsScope)->getElements() as $contactGroup) {
                $boundaryChoice = AgentConnectionReadBoundaryValue::of($contactGroup->groupId, $contactGroup->name);
                $boundaryChoices->choices->add($boundaryChoice);
            }
            $boundaryChoices->isListAvailable = true;
        }
    }

    /**
     * The starting profiles of the purposes: per purpose its preset with a level for every capability the
     * screens show (the configured one, READ for a capability the preset does not name), where it may be used, who
     * approves, whether it becomes the main connection, the switch "on your explicit request"
     *
     * @return AgentConnectionPurposePreset[]
     */
    public function buildPresets(): array
    {
        $agentConnectionsConfiguration = AgentConnectionsConfiguration::current();
        $presets = [];
        foreach (AgentConnection::PURPOSES as $purpose) {
            $purposePreset = $agentConnectionsConfiguration->getPurposePreset($purpose);
            $levelsByCapability = [];
            foreach (self::PRESET_CAPABILITIES as $capability) {
                $levelsByCapability[$capability] = $purposePreset->getLevelOf($capability);
            }
            $purposePreset->levels = AgentConnectionCapabilityCeilings::fromLevelsByCapability($levelsByCapability);
            $presets[] = $purposePreset;
        }
        return $presets;
    }

    /**
     * The agent spaces a choice table can show for the connections: every space one of them is released to (whole or
     * drive roots only) and the space a system connection belongs to, by name
     *
     * @return AgentConnectionPermissionName[]
     */
    public function findChoiceAgentSpaces(AgentConnections $agentConnections): array
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $agentSpaceIds = [];
        foreach ($agentConnections->getElements() as $agentConnection) {
            if ($agentConnection->isAgentOwned() && $agentConnection->agentSpaceId !== null) {
                $agentSpaceIds[(int)$agentConnection->agentSpaceId] = true;
            }
            foreach ($agentConnectionsService->findEffectiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
                if ($agentConnectionRelease->agentSpaceId !== null) {
                    $agentSpaceIds[(int)$agentConnectionRelease->agentSpaceId] = true;
                }
            }
        }
        $agentSpaces = [];
        foreach (array_keys($agentSpaceIds) as $agentSpaceId) {
            $agentSpaces[] = AgentConnectionPermissionName::of(AgentConnectionPermissionName::KIND_AGENT_SPACE, $agentSpaceId, $agentConnectionsService->describeAgentSpace($agentSpaceId));
        }
        usort($agentSpaces, static fn(AgentConnectionPermissionName $first, AgentConnectionPermissionName $second): int => strcasecmp($first->label, $second->label));
        return $agentSpaces;
    }

    /**
     * "Which connection does the agent take?" in one place (a space, or with `$agentSpaceId` null the viewer's own
     * conversations over the viewer's own accounts), built from the profiles: per capability the
     * main connection, the others that may act there, the ones that may not (a personal connection with the switch on
     * marked "only on its owner's request"). A connection whose capability is off is not listed for it.
     *
     * @param AgentConnections $agentConnections the connections the viewer sees
     * @param array<int, bool> $mayChangeByConnectionId whether the viewer may change each connection
     */
    public function buildConnectionChoice(?int $agentSpaceId, AgentConnections $agentConnections, int $viewerAccountId, array $mayChangeByConnectionId = []): AgentConnectionChoiceTable
    {
        $agentConnectionsService = $this->getAgentConnectionsService();
        $choiceTable = AgentConnectionChoiceTable::newInstance();
        $choiceTable->agentSpaceId = $agentSpaceId;
        if ($agentSpaceId === null) {
            // the viewer's own conversations: the viewer's own accounts only
            $choiceTable->placeKey = self::PLACE_KEY_OWNER;
            $ownConnections = AgentConnections::newInstance();
            foreach ($agentConnections->getElements() as $agentConnection) {
                if (!$agentConnection->isAgentOwned() && (int)($agentConnection->accountId ?? 0) === $viewerAccountId) {
                    $ownConnections->add($agentConnection);
                }
            }
            $agentConnections = $ownConnections;
        } else {
            $choiceTable->placeKey = self::buildPlaceKeyOfSpace($agentSpaceId);
            $choiceTable->agentSpaceLabel = $agentConnectionsService->describeAgentSpace($agentSpaceId);
            $choiceTable->agentSpaceDescription = $agentConnectionsService->describeAgentSpaceMembers($agentSpaceId);
        }
        $placeKey = $choiceTable->placeKey;
        /** @var array<string, AgentConnectionChoiceRow> $rowsByCapability */
        $rowsByCapability = [];
        foreach ($agentConnections->getElements() as $agentConnection) {
            $mayChange = $mayChangeByConnectionId[(int)$agentConnection->id] ?? false;
            $profile = $this->buildProfile($agentConnection, $viewerAccountId, false);
            foreach ($profile->rows->getElements() as $permissionRow) {
                if ($permissionRow->connectionLevel === AgentConnectionPermission::LEVEL_OFF) {
                    continue;
                }
                $permissionCell = null;
                foreach ($permissionRow->cells->getElements() as $candidateCell) {
                    if ($candidateCell->placeKey === $placeKey) {
                        $permissionCell = $candidateCell;
                    }
                }
                $choiceEntry = AgentConnectionChoiceEntry::newInstance();
                $choiceEntry->agentConnectionId = (int)$agentConnection->id;
                $choiceEntry->label = $profile->label;
                $choiceEntry->provider = $profile->provider;
                $choiceEntry->externalAddress = $profile->externalAddress;
                $choiceEntry->purpose = $profile->purpose;
                $choiceEntry->ownerLabel = $profile->ownerLabel;
                $choiceEntry->mayChange = $mayChange;
                $choiceEntry->effectiveLevel = $permissionCell?->effectiveLevel ?? AgentConnectionPermission::LEVEL_OFF;
                $choiceEntry->limitKind = $permissionCell?->limitKind ?? AgentConnectionPermissionCell::LIMIT_NOT_RELEASED;
                $choiceEntry->isMain = $permissionCell?->isMain ?? false;
                $choiceRow = $rowsByCapability[$permissionRow->capability] ??= $this->buildChoiceRow($permissionRow->capability);
                if (AgentConnectionPermission::rankOfLevel($choiceEntry->effectiveLevel) > AgentConnectionPermission::rankOfLevel(AgentConnectionPermission::LEVEL_OFF)) {
                    if ($choiceEntry->isMain && $choiceRow->mainConnection === null) {
                        $choiceRow->mainConnection = $choiceEntry;
                    } else {
                        $choiceRow->allowedConnections->add($choiceEntry);
                    }
                    continue;
                }
                $choiceEntry->isOwnerRequestOnly = $profile->isOwnerRequestAvailable && $profile->isOwnerRequestAllowed
                    && AgentConnectionPermission::rankOfLevel($permissionRow->ownLevel) >= AgentConnectionPermission::rankOfLevel(AgentConnectionPermission::LEVEL_DRAFT);
                $choiceRow->notAllowedConnections->add($choiceEntry);
            }
        }
        foreach (AgentConnectionPermission::CAPABILITIES as $capability) {
            if (isset($rowsByCapability[$capability])) {
                $choiceTable->rows->add($rowsByCapability[$capability]);
            }
        }
        return $choiceTable;
    }

    protected function buildChoiceRow(string $capability): AgentConnectionChoiceRow
    {
        $choiceRow = AgentConnectionChoiceRow::newInstance();
        $choiceRow->capability = $capability;
        return $choiceRow;
    }

    /**
     * The active release of the whole connection that holds in the space (not drive roots only): the space's own, else
     * the projection of the release to every space of an account that covers it
     * ({@see AgentConnectionRelease::isProjection()}, read only); null when there is none
     */
    public function findWholeReleaseToSpace(AgentConnection $agentConnection, int $agentSpaceId): ?AgentConnectionRelease
    {
        foreach ($this->getAgentConnectionsService()->findEffectiveReleasesOfConnection($agentConnection, $agentSpaceId)->getElements() as $agentConnectionRelease) {
            if ((int)$agentConnectionRelease->agentSpaceId === $agentSpaceId && !$agentConnectionRelease->isDriveRootsOnly()) {
                return $agentConnectionRelease;
            }
        }
        return null;
    }

    protected function hasDriveRootsOnlyReleaseToSpace(AgentConnection $agentConnection, int $agentSpaceId): bool
    {
        foreach ($this->getAgentConnectionsService()->findActiveReleasesOfConnection($agentConnection)->getElements() as $agentConnectionRelease) {
            if ((int)$agentConnectionRelease->agentSpaceId === $agentSpaceId && $agentConnectionRelease->isDriveRootsOnly()) {
                return true;
            }
        }
        return false;
    }

    /** Whether every capability the release names follows the connection (no own ceiling below it) */
    protected function isReleaseFollowingEverywhere(AgentConnectionRelease $agentConnectionRelease): bool
    {
        foreach (($agentConnectionRelease->capabilityCeilings ?? null)?->getElements() ?? [] as $capabilityCeiling) {
            if ($capabilityCeiling->level !== AgentConnectionRelease::CEILING_AS_CONNECTION) {
                return false;
            }
        }
        return true;
    }

    protected function getAgentConnectionsService(): AgentConnectionsService
    {
        /** @var AgentConnectionsService $agentConnectionsService */
        $agentConnectionsService = DDDService::instance()->getService(AgentConnectionsService::class);
        return $agentConnectionsService;
    }

    protected function getDriveReleasesService(): AgentConnectionDriveReleasesService
    {
        /** @var AgentConnectionDriveReleasesService $driveReleasesService */
        $driveReleasesService = DDDService::instance()->getService(AgentConnectionDriveReleasesService::class);
        return $driveReleasesService;
    }

    protected function getAdaptersService(): AgentConnectionAdaptersService
    {
        /** @var AgentConnectionAdaptersService $adaptersService */
        $adaptersService = DDDService::instance()->getService(AgentConnectionAdaptersService::class);
        return $adaptersService;
    }

    protected function getPermissionChangesService(): AgentConnectionPermissionChangesService
    {
        /** @var AgentConnectionPermissionChangesService $permissionChangesService */
        $permissionChangesService = DDDService::instance()->getService(AgentConnectionPermissionChangesService::class);
        return $permissionChangesService;
    }
}
